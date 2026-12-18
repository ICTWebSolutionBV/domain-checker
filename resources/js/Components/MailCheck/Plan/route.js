import { checkKeys } from '@/composables/useMailCheckMeta'
import { locale, t } from '@/composables/useMailCheckI18n'

/**
 * The advice route of spec §8 and how a scan maps onto it. Pure functions so
 * the page and the report letter tell exactly the same story.
 *
 * Step states: done · attention (in place, with a point to fix) · unsure
 * (DKIM not found: may exist under an unknown selector) · error (could not
 * check) · todo.
 */

// Labels are getters so they follow the page language; they are read inside computeds, never at import time.
export const ROUTE_STEPS = [
    {
        key: 'spf',
        get label() {
            return t('SPF op orde', 'SPF in place')
        },
        get customer() {
            return t('Vastleggen wie namens u mag mailen', 'Define who may send mail on your behalf')
        },
        check: 'spf',
    },
    {
        key: 'dkim',
        get label() {
            return t('DKIM aan', 'DKIM on')
        },
        get customer() {
            return t('Een handtekening op uw uitgaande mail', 'A signature on your outgoing mail')
        },
        check: 'dkim',
    },
    {
        key: 'dmarc',
        label: 'DMARC p=none + rua',
        get customer() {
            return t('Meekijken via rapporten', 'Watch along through reports')
        },
        check: 'dmarc',
    },
    {
        key: 'quarantine',
        label: 'p=quarantine',
        get customer() {
            return t('Vervalste mail naar de spammap', 'Forged mail goes to the spam folder')
        },
        check: 'dmarc',
        get wait() {
            return t('na 2–4 weken meekijken', 'after 2–4 weeks of watching')
        },
    },
    {
        key: 'reject',
        label: 'p=reject',
        get customer() {
            return t('Vervalste mail weigeren', 'Reject forged mail')
        },
        check: 'dmarc',
    },
]

export const PARKED_STEPS = [
    {
        key: 'spf',
        label: 'SPF v=spf1 -all',
        get customer() {
            return t('Verklaren dat dit domein niet mailt', 'State that this domain sends no mail')
        },
        check: 'spf',
    },
    {
        key: 'mx',
        label: 'Null MX (0 .)',
        get customer() {
            return t('Verklaren dat er geen mail binnenkomt', 'State that no mail comes in')
        },
        check: 'mx',
    },
    {
        key: 'dmarc',
        label: 'DMARC p=reject',
        get customer() {
            return t('Vervalste mail laten weigeren', 'Have forged mail rejected')
        },
        check: 'dmarc',
    },
]

/** One decimal; comma in Dutch, point in English. */
export const fmtScore = (n) => (locale.value === 'en' ? n.toFixed(1) : n.toFixed(1).replace('.', ','))

export const EXTRA_CHECKS = ['mta_sts', 'tls_rpt', 'bimi', 'dnssec']

export const BUCKETS = [
    {
        key: 'now',
        get label() {
            return t('Nu doen', 'Do now')
        },
        get hint() {
            return t('Dit lost het grootste risico op.', 'This fixes the biggest risk.')
        },
    },
    {
        key: 'next',
        get label() {
            return t('Daarna', 'Next')
        },
        get hint() {
            return t('Als de eerste stappen staan.', 'Once the first steps are in place.')
        },
    },
    {
        key: 'later',
        get label() {
            return t('Later (optioneel)', 'Later (optional)')
        },
        get hint() {
            return t('Extra bescherming, geen haast.', 'Extra protection, no rush.')
        },
    },
]

/** Buckets to show: a parked domain has no optional extras, so no "Later". */
export function bucketsFor(scan) {
    return scan.is_parked ? BUCKETS.slice(0, 2) : BUCKETS
}

export function dmarcPolicy(scan) {
    const dmarc = scan.checks.dmarc
    if (!dmarc?.record) return null
    return dmarc.tags?.find((x) => x.tag === 'p')?.value ?? null
}

export function stepsFor(scan) {
    return scan.is_parked ? PARKED_STEPS : ROUTE_STEPS
}

export function stepState(step, scan) {
    const check = scan.checks[step.check]
    if (!check) return 'todo' // not reported yet (live scan)
    if (check.status === 'error') return 'error'
    const policy = dmarcPolicy(scan)

    if (scan.is_parked) {
        if (step.key === 'mx') return check.null_mx ? 'done' : 'todo'
        if (step.key === 'dmarc') return policy === 'reject' ? 'done' : 'todo'
    }

    switch (step.key) {
        case 'spf':
        case 'dkim':
            if (check.status === 'ok') return 'done'
            if (check.status === 'warning') return 'attention'
            if (check.status === 'not_found') return 'unsure'
            return 'todo'
        case 'dmarc': {
            if (!policy) return 'todo'
            const open = scan.findings.some(
                (f) => f.check === 'dmarc' && !f.is_minor && f.severity !== 'ok' && stepKeyFor(f, scan) === 'dmarc',
            )
            return open ? 'attention' : 'done'
        }
        case 'quarantine':
            return ['quarantine', 'reject'].includes(policy) ? 'done' : 'todo'
        case 'reject':
            return policy === 'reject' ? 'done' : 'todo'
    }
    return 'todo'
}

/** Steps with their state and the index of the step this domain is at (-1 = route finished). */
export function routeFor(scan) {
    const steps = stepsFor(scan).map((step) => ({ ...step, state: stepState(step, scan) }))
    const current = steps.findIndex((s) => !['done', 'attention'].includes(s.state))
    return { steps, current }
}

export function stepKeyFor(finding, scan) {
    const { check, code } = finding
    if (EXTRA_CHECKS.includes(check)) return 'extra'
    if (scan.is_parked) return check
    if (check === 'spf' || check === 'mx') return 'spf'
    if (check === 'dkim') return 'dkim'
    if (code === 'dmarc_policy_none') return 'quarantine'
    if (code === 'dmarc_policy_quarantine') return 'reject'
    return 'dmarc'
}

/**
 * Sort the open findings into Do now / Next / Later. Critical is always now;
 * a warning is now when its step is at or before where the domain stands;
 * optional extras (MTA-STS, TLS-RPT, BIMI, DNSSEC) never come before "Daarna".
 */
export function bucketFindings(scan, { showMinor = false } = {}) {
    const { steps, current } = routeFor(scan)
    const result = { now: [], next: [], later: [] }

    for (const f of scan.findings) {
        if (f.severity === 'ok' || (f.is_minor && !showMinor)) continue
        const stepKey = stepKeyFor(f, scan)
        const stepIndex = steps.findIndex((s) => s.key === stepKey)
        let bucket
        if (f.severity === 'critical') bucket = 'now'
        else if (stepKey === 'extra') bucket = f.severity === 'warning' ? 'next' : 'later'
        else if (f.severity === 'warning' && (scan.is_parked || current < 0 || stepIndex <= current)) bucket = 'now'
        else bucket = 'next'
        result[bucket].push({ ...f, stepIndex })
    }
    return result
}

/** Status per protocol and the change notes between two history entries (a older than b). */
export function compareScans(history, aId, bId) {
    const ia = history.findIndex((h) => h.id === aId)
    const ib = history.findIndex((h) => h.id === bId)
    const [from, to] = ia <= ib ? [history[ia], history[ib]] : [history[ib], history[ia]]
    const lo = Math.min(ia, ib)
    const hi = Math.max(ia, ib)
    return {
        from,
        to,
        delta: Math.round((to.score - from.score) * 10) / 10,
        rows: checkKeys.map((key) => ({
            key,
            from: from.statuses[key],
            to: to.statuses[key],
            changed: from.statuses[key] !== to.statuses[key],
        })),
        changes: history.slice(lo + 1, hi + 1).flatMap((h) => h.changes),
    }
}

/** Customer or technical wording of a finding. */
export function textFor(finding, mode) {
    const customer = mode === 'klant'
    return {
        explanation: (customer && finding.explanation_customer) || finding.explanation,
        advice: (customer && finding.advice_customer) || finding.advice,
    }
}

export const stateMeta = {
    done: {
        get label() {
            return t('Gedaan', 'Done')
        },
        tone: 'emerald',
        icon: 'CircleCheck',
    },
    attention: {
        get label() {
            return t('Met aandachtspunt', 'With a point to fix')
        },
        tone: 'amber',
        icon: 'TriangleAlert',
    },
    unsure: {
        get label() {
            return t('Niet gevonden', 'Not found')
        },
        tone: 'amber',
        icon: 'Contrast',
    },
    error: {
        get label() {
            return t('Kon niet controleren', 'Could not check')
        },
        tone: 'gray',
        icon: 'TimerOff',
    },
    todo: {
        get label() {
            return t('Nog te doen', 'Still to do')
        },
        tone: 'gray',
        icon: 'CircleDashed',
    },
}
