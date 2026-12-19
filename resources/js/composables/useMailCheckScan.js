import { ref, onScopeDispose } from 'vue'

/**
 * Runs one mail scan against GET /mail/check (server-sent events, see MailCheckController) and
 * builds up a `scan` object shaped like the demo fixtures while the checks arrive.
 *
 *   const { scan, status, message, saved, start, stop, isDone } = useMailCheckScan()
 *   start({ domain, lang, selectors })
 *
 * status: idle | scanning | done | invalid (422) | limited (429) | failed (stream or server error) | stopped (by the user, partial result).
 * `scan` stays set after a failure, so whatever arrived can still be shown.
 * `saved` is the `saved` event that follows `done` when the scan was stored ({ scan_id, scope, checklist_done, history };
 * scope "team" when logged in, "visitor" for a browser's own history), null until it arrives.
 *
 * fetch() instead of EventSource: only fetch exposes the HTTP status, and the page needs to tell a
 * rejected domain (422) and a rate limit (429) from a dropped connection.
 */

const RANK = { critical: 0, warning: 1, info: 2, ok: 3 }

function sortFindings(list) {
    return [...list].sort((a, b) => RANK[a.severity] - RANK[b.severity] || a.is_minor - b.is_minor)
}

// counts excludes minor findings; minor_count is their number (same as the server's scan).
function tally(list) {
    const counts = { critical: 0, warning: 0, info: 0, ok: 0 }
    let minor = 0
    for (const f of list) f.is_minor ? minor++ : counts[f.severity]++
    return { counts, minor_count: minor }
}

export function useMailCheckScan() {
    const scan = ref(null)
    const status = ref('idle')
    const message = ref('')
    const saved = ref(null)
    let controller = null

    onScopeDispose(() => controller?.abort())

    function handle(ev) {
        if (ev.type === 'start') {
            scan.value = {
                domain: ev.domain,
                org_domain: ev.org_domain,
                scanned_at: ev.scanned_at,
                duration_ms: null,
                score: null,
                verdict: null,
                verdict_sentence: null,
                is_parked: false,
                ...tally([]),
                mail_provider: null,
                dns_provider: null,
                registrar: null,
                checks: {},
                findings: [],
                senders: [],
            }
        } else if (ev.type === 'check' && scan.value) {
            const findings = sortFindings([...scan.value.findings.filter((f) => f.check !== ev.key), ...ev.findings])
            scan.value = {
                ...scan.value,
                // Every check event carries the parked decision, so a parked domain never shows the normal route.
                is_parked: ev.is_parked ?? scan.value.is_parked,
                checks: { ...scan.value.checks, [ev.key]: ev.check },
                findings,
                ...tally(findings),
            }
        } else if (ev.type === 'done') {
            scan.value = { ...scan.value, ...ev.scan }
            status.value = 'done'
        } else if (ev.type === 'saved') {
            saved.value = ev
        } else if (ev.type === 'error') {
            message.value = ev.message ?? ''
            status.value = 'failed'
        }
    }

    async function start({ domain, lang, selectors = [] }) {
        controller?.abort()
        controller = new AbortController()
        const { signal } = controller

        scan.value = null
        saved.value = null
        message.value = ''
        status.value = 'scanning'

        const params = new URLSearchParams({ domain, lang })
        selectors.forEach((s) => params.append('selectors[]', s))

        try {
            const response = await fetch(`${route('mail-check.run')}?${params}`, {
                signal,
                headers: { Accept: 'text/event-stream' },
            })

            if (!response.ok) {
                status.value = { 422: 'invalid', 429: 'limited' }[response.status] ?? 'failed'
                const body = await response.json().catch(() => null)
                message.value = body?.message ?? ''
                return
            }

            const reader = response.body.getReader()
            const decoder = new TextDecoder()
            let buffer = ''

            while (true) {
                const { done, value } = await reader.read()
                if (done) break
                buffer += decoder.decode(value, { stream: true })
                const parts = buffer.split('\n\n')
                buffer = parts.pop()
                for (const part of parts) {
                    const line = part.split('\n').find((l) => l.startsWith('data: '))
                    if (!line) continue
                    try {
                        handle(JSON.parse(line.slice(6)))
                    } catch {
                        // a malformed event is skipped; the stream goes on
                    }
                }
            }
            // The stream ended without a result: the connection dropped.
            if (status.value === 'scanning') status.value = 'failed'
        } catch (err) {
            if (err.name !== 'AbortError') status.value = 'failed'
        }
    }

    function stop() {
        controller?.abort()
        if (status.value === 'scanning') status.value = scan.value ? 'stopped' : 'idle'
    }

    return { scan, status, message, saved, start, stop, isDone: (key) => !!scan.value?.checks[key] }
}
