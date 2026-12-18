import { statusMeta } from '@/composables/useMailCheckMeta.js'
import { intlLocale, t } from '@/composables/useMailCheckI18n.js'

/** On a parked domain the optional protocols are not missing, they do not apply. */
export function statusLabel(scan, key) {
    const status = scan.checks[key]?.status
    if (scan.is_parked && status === 'not_set') return t('Niet van toepassing', 'Not applicable')
    return statusMeta(status).label
}

/** "18 december 2026", for the report. */
export function formatLongDate(iso) {
    return new Intl.DateTimeFormat(intlLocale(), {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'Europe/Amsterdam',
    }).format(new Date(iso))
}

/** "earlier today", "yesterday", "11 days ago" between two ISO timestamps. */
export function daysAgo(fromIso, toIso) {
    const days = Math.round((new Date(toIso) - new Date(fromIso)) / 86_400_000)
    if (days <= 0) return t('eerder vandaag', 'earlier today')
    if (days === 1) return t('gisteren', 'yesterday')
    return t(`${days} dagen geleden`, `${days} days ago`)
}

export const formatScore = (score) =>
    Number.isInteger(score)
        ? String(score)
        : score.toLocaleString(intlLocale(), { minimumFractionDigits: 1, maximumFractionDigits: 1 })

/**
 * Word diff between the current record (may hold several lines) and the
 * suggestion: marks the tokens that are not in the other side.
 */
export function diffRecords(current, suggested) {
    const split = (s) => s.split(/(\s+)/).filter(Boolean)
    const sugTokens = new Set(split(suggested))
    const curTokens = new Set(current.split('\n').flatMap(split))
    return {
        removed: current
            .split('\n')
            .map((line) => split(line).map((w) => ({ t: w, changed: !/^\s+$/.test(w) && !sugTokens.has(w) }))),
        added: split(suggested).map((w) => ({ t: w, changed: !/^\s+$/.test(w) && !curTokens.has(w) })),
    }
}

/** One plain line per protocol: what it is for. */
export const explanation = (key) =>
    ({
        spf: t(
            'SPF is de lijst met servers en diensten die mail mogen versturen namens dit domein. Elke include kost DNS-lookups; boven de 10 is het record ongeldig.',
            'SPF is the list of servers and services allowed to send mail for this domain. Every include costs DNS lookups; above 10 the record is invalid.',
        ),
        dmarc: t(
            'DMARC vertelt ontvangers wat ze moeten doen met mail die SPF en DKIM niet doorstaat, en waar ze rapporten heen sturen.',
            'DMARC tells receivers what to do with mail that fails SPF and DKIM, and where to send reports.',
        ),
        dkim: t(
            'DKIM zet een digitale handtekening op uitgaande mail. De sleutel staat in DNS onder een selector; die naam kiest de provider, dus we proberen de gangbare.',
            'DKIM puts a digital signature on outgoing mail. The key sits in DNS under a selector; the provider picks that name, so we try the common ones.',
        ),
        mx: t(
            'MX-records wijzen de servers aan die de inkomende mail van dit domein ontvangen.',
            'MX records point to the servers that receive incoming mail for this domain.',
        ),
        mta_sts: t(
            'MTA-STS dwingt af dat andere mailservers alleen versleuteld afleveren, met een geldig certificaat.',
            'MTA-STS makes other mail servers deliver over an encrypted connection only, with a valid certificate.',
        ),
        tls_rpt: t(
            'TLS-RPT laat andere mailservers rapporteren wanneer versleuteld afleveren mislukt.',
            'TLS-RPT lets other mail servers report when encrypted delivery fails.',
        ),
        bimi: t(
            'BIMI toont het logo van de organisatie naast de mail in ondersteunde mailprogramma’s. Alleen zinvol met DMARC op quarantine of reject.',
            'BIMI shows the organisation’s logo next to the mail in supported mail apps. Only useful with DMARC on quarantine or reject.',
        ),
        dnssec: t(
            'DNSSEC ondertekent de DNS-gegevens, zodat niemand onderweg valse antwoorden kan geven.',
            'DNSSEC signs the DNS data, so nobody can give false answers along the way.',
        ),
    })[key]

/** Recommended order of work, from the spec (par. 8). */
export const roadmap = () => [
    t('SPF op orde', 'SPF in order'),
    t('DKIM aan', 'DKIM on'),
    t('DMARC p=none met rapporten', 'DMARC p=none with reports'),
    t('2–4 weken monitoren', 'Monitor for 2–4 weeks'),
    'p=quarantine',
    'p=reject',
]
