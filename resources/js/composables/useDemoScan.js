import { computed, reactive, ref, toValue, watch, onScopeDispose } from 'vue'

/**
 * Simulates the live scan on the demo pages: the eight checks go from
 * "scanning" to "done" one by one, DKIM and MTA-STS last, like the real thing
 * will. Nothing is fetched; `scan` is already complete and only revealed.
 *
 *   const { state, progress, isScanning, rescan, isDone } = useDemoScan(() => props.scan)
 *
 * - `state[checkKey]` is 'scanning' | 'done'. Read the result from
 *   `scan.checks[key]` once it is 'done' (for a check that ends as `error`,
 *   such as MTA-STS in the oranje scenario, that is the grey state).
 * - `progress` runs 0..1 (share of checks finished), `isScanning` while any runs.
 * - `autoStart: false` starts everything as 'done' (static render, for the
 *   report view); call `rescan()` to play the animation anyway.
 * - Restarts when the scan itself changes (another scenario), and clears all
 *   timers when the owning component goes away.
 */

const CHECK_KEYS = ['spf', 'dmarc', 'dkim', 'mx', 'mta_sts', 'tls_rpt', 'bimi', 'dnssec']

// Milliseconds until each check reports. DKIM probes ~30 selectors and MTA-STS
// fetches a policy over HTTPS, so those are the slow ones.
const BASE_DELAYS = {
    mx: 450,
    dmarc: 650,
    spf: 800,
    tls_rpt: 950,
    dnssec: 1250,
    bimi: 1500,
    mta_sts: 2400,
    dkim: 3000,
}

// A check that timed out takes as long as the timeout: no jitter, no early finish.
const TIMEOUT_MS = 3500

export function useDemoScan(scan, { autoStart = true } = {}) {
    const state = reactive(Object.fromEntries(CHECK_KEYS.map((key) => [key, autoStart ? 'scanning' : 'done'])))
    const isScanning = computed(() => CHECK_KEYS.some((key) => state[key] === 'scanning'))
    const progress = computed(() => CHECK_KEYS.filter((key) => state[key] === 'done').length / CHECK_KEYS.length)
    const runs = ref(0)

    let timers = []
    const clear = () => {
        timers.forEach(clearTimeout)
        timers = []
    }
    onScopeDispose(clear)

    function delayFor(key, data) {
        if (data?.checks?.[key]?.status === 'error') return TIMEOUT_MS
        return BASE_DELAYS[key]
    }

    function start() {
        clear()
        runs.value++
        const data = toValue(scan)
        CHECK_KEYS.forEach((key) => {
            state[key] = 'scanning'
            timers.push(
                setTimeout(
                    () => {
                        state[key] = 'done'
                    },
                    delayFor(key, data),
                ),
            )
        })
    }

    function finishAll() {
        clear()
        CHECK_KEYS.forEach((key) => {
            state[key] = 'done'
        })
    }

    // Another scenario means a fresh scan; without autoStart just show it finished.
    watch(
        () => toValue(scan)?.domain,
        () => (autoStart ? start() : finishAll()),
    )

    if (autoStart) start()

    return {
        state,
        progress,
        isScanning,
        runs,
        isDone: (key) => state[key] === 'done',
        rescan: start,
    }
}
