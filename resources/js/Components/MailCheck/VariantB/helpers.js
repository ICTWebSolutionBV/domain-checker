import { statusMeta, toneClasses } from '@/composables/useMailCheckMeta'
import { intlLocale, t } from '@/composables/useMailCheckI18n'

/** Light-mode half of a tone class pair, for the always-white report sheet. */
export const light = (cls) => cls.split(' ')[0]

export const statusTone = (status) => toneClasses(statusMeta(status).tone)

/** A parked domain does not mail, so its mail-only checks are "niet van toepassing". */
export const notApplicable = (scan, key) =>
    scan.is_parked && !scan.checks[key].weight && scan.checks[key].status === 'not_set'

/** Score colour along red (0) → amber (5) → emerald (10). */
export function scoreColor(score) {
    const stops = [
        [0, [239, 68, 68]],
        [5, [245, 158, 11]],
        [10, [16, 185, 129]],
    ]
    const s = Math.min(10, Math.max(0, score))
    const [a, b] = s <= 5 ? [stops[0], stops[1]] : [stops[1], stops[2]]
    const f = (s - a[0]) / (b[0] - a[0])
    const rgb = a[1].map((v, i) => Math.round(v + (b[1][i] - v) * f))
    return `rgb(${rgb.join(' ')})`
}

export const dmarcPolicy = (dmarc) => dmarc.tags?.find((t) => t.tag === 'p')?.value ?? null

/**
 * "Nu → Doel" per protocol: the current state in a few words and the target we
 * advise. `met` means the target is reached; `na` means the check does not apply.
 */
export function goal(scan, key) {
    const c = scan.checks[key]
    if (notApplicable(scan, key))
        return { na: true, now: t('Niet van toepassing', 'Not applicable'), target: null, met: true }

    switch (key) {
        case 'spf': {
            if (c.records.length > 1)
                return { now: `${c.records.length} records`, target: t('Eén record', 'One record'), met: false }
            if (!c.records.length)
                return {
                    now: t('Geen record', 'No record'),
                    target: t('Eén record met -all', 'One record with -all'),
                    met: false,
                }
            if (scan.is_parked) return { now: c.all, target: '-all', met: c.all === '-all' }
            const met = c.lookups <= 7 && c.all === '-all'
            return { now: `${c.lookups}/10 · ${c.all}`, target: '≤ 7 · -all', met }
        }
        case 'dmarc': {
            const p = dmarcPolicy(c)
            return { now: p ? `p=${p}` : t('Geen record', 'No record'), target: 'p=reject', met: p === 'reject' }
        }
        case 'dkim': {
            const found = c.selectors.filter((s) => s.found)
            if (!found.length)
                return {
                    now: t('Niet gevonden', 'Not found'),
                    target: t('Sleutel 2048-bit', '2048-bit key'),
                    met: false,
                }
            const min = Math.min(...found.map((s) => (s.key_type === 'ed25519' ? 4096 : s.key_bits)))
            const bits = min >= 4096 ? 'Ed25519' : `${min}-bit`
            return { now: t(`Zwakste ${bits}`, `Weakest ${bits}`), target: '2048-bit', met: min >= 2048 }
        }
        case 'mx': {
            if (c.null_mx) return { now: 'Null MX', target: 'Null MX', met: true }
            if (scan.is_parked || !c.records.length)
                return {
                    now: c.implicit ? t('Impliciet (A)', 'Implicit (A)') : t('Geen MX', 'No MX'),
                    target: 'Null MX (0 .)',
                    met: false,
                }
            return { now: `${c.records.length} × ${scan.mail_provider.name}`, target: null, met: true }
        }
        case 'mta_sts': {
            if (c.status === 'error')
                return { now: t('Kon niet controleren', 'Could not check'), target: 'enforce', met: false, error: true }
            const mode = c.policy?.mode
            return { now: mode ?? t('Niet ingesteld', 'Not set'), target: 'enforce', met: mode === 'enforce' }
        }
        case 'tls_rpt':
            return {
                now: c.record ? t('Rapporten aan', 'Reports on') : t('Niet ingesteld', 'Not set'),
                target: t('Rapporten aan', 'Reports on'),
                met: !!c.record,
            }
        case 'bimi':
            return {
                now: c.record
                    ? c.vmc
                        ? 'Logo + VMC'
                        : t('Logo, geen VMC', 'Logo, no VMC')
                    : t('Niet ingesteld', 'Not set'),
                target: t('Logo (optioneel)', 'Logo (optional)'),
                met: !!c.record,
            }
        case 'dnssec':
            return { now: c.enabled ? t('Aan', 'On') : t('Uit', 'Off'), target: t('Aan', 'On'), met: c.enabled }
    }
    return { now: '', target: null, met: true }
}

/** Every raw record of the scan, one [host type, value] row each (technical appendix). */
export function rawRecords(scan) {
    const c = scan.checks
    const d = scan.domain
    const rows = []
    c.spf.records.forEach((v) => rows.push([`${d} TXT`, v]))
    if (c.dmarc.record) rows.push([`${c.dmarc.host} TXT`, c.dmarc.record])
    c.dkim.selectors
        .filter((s) => s.found)
        .forEach((s) =>
            rows.push([
                `${s.selector}._domainkey.${d}`,
                [...s.cname_chain.slice(1), `${s.key_type.toUpperCase()} ${s.key_bits}-bit`].join(' → '),
            ]),
        )
    c.mx.records.forEach((r) => rows.push([`${d} MX`, `${r.priority} ${r.host}`]))
    c.mx.a_records?.forEach((ip) => rows.push([`${d} A`, ip]))
    if (c.mta_sts.txt) rows.push([`_mta-sts.${d} TXT`, c.mta_sts.txt])
    if (c.mta_sts.policy)
        rows.push(['mta-sts.txt', `mode: ${c.mta_sts.policy.mode}; mx: ${c.mta_sts.policy.mx.join(', ')}`])
    if (c.tls_rpt.record) rows.push([`_smtp._tls.${d} TXT`, c.tls_rpt.record])
    if (c.bimi.record) rows.push([`default._bimi.${d} TXT`, c.bimi.record])
    c.dnssec.ds.forEach((v) => rows.push([`${d} DS`, v]))
    rows.push([`${d} NS`, c.dnssec.nameservers.join(', ')])
    return rows
}

/** Word-level diff: marks the parts of `b` that do not occur in `a`. */
export function diffWords(a, b) {
    const seen = new Set((a ?? '').split(/[\s;]+/))
    return b.split(/(\s+)/).map((part) => ({ part, changed: part.trim() !== '' && !seen.has(part.replace(/;$/, '')) }))
}

/** Date (and time) in the module language. */
export const formatDate = (iso, withTime = true) =>
    new Intl.DateTimeFormat(intlLocale(), {
        day: 'numeric',
        month: withTime ? 'short' : 'long',
        year: 'numeric',
        ...(withTime && { hour: '2-digit', minute: '2-digit' }),
        timeZone: 'Europe/Amsterdam',
    })
        .format(new Date(iso))
        .replace(',', '')

/** Score with the decimal mark of the module language. */
export const formatScore = (n) => n.toFixed(1).replace('.', intlLocale() === 'nl-NL' ? ',' : '.')
