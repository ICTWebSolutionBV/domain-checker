import {
    BadgeCheck,
    CircleCheck,
    CircleDashed,
    CircleX,
    Contrast,
    Info,
    Lock,
    Mail,
    MailCheck,
    MailX,
    OctagonAlert,
    Send,
    ShieldAlert,
    ShieldCheck,
    ShieldX,
    TimerOff,
    TriangleAlert,
    FileCheck,
    KeyRound,
    Fingerprint,
    Radio,
    Stamp,
} from '@lucide/vue'
import { intlLocale, t } from './useMailCheckI18n'

/**
 * Shared vocabulary of the mail-security module: Dutch labels, icons and tones.
 * Every variant page takes its words and colours from here so the meaning of a
 * state is identical everywhere. Styling around it is up to the variant.
 *
 * Tones map onto Tailwind colour families. Class strings are written out in
 * full on purpose: Tailwind only generates classes it can find as literals.
 *
 *   ok = emerald, warning = amber, critical = red, info = sky,
 *   not_found = amber (half state), not_set / error = gray.
 *
 * `error` ("Kon niet controleren") is grey and must never be shown as red:
 * a failed check says nothing about whether the record exists.
 */

// ── Tones ────────────────────────────────────────────────────────────────

export const tones = {
    emerald: {
        text: 'text-emerald-700 dark:text-emerald-300',
        bg: 'bg-emerald-50 dark:bg-emerald-950/30',
        border: 'border-emerald-200 dark:border-emerald-800',
        edge: 'border-l-emerald-500',
        dot: 'bg-emerald-500',
        solid: 'bg-emerald-600 text-white',
        ring: 'text-emerald-500',
        hex: '#10b981',
    },
    amber: {
        text: 'text-amber-700 dark:text-amber-300',
        bg: 'bg-amber-50 dark:bg-amber-950/30',
        border: 'border-amber-200 dark:border-amber-800',
        edge: 'border-l-amber-500',
        dot: 'bg-amber-500',
        solid: 'bg-amber-500 text-white',
        ring: 'text-amber-500',
        hex: '#f59e0b',
    },
    red: {
        text: 'text-red-700 dark:text-red-300',
        bg: 'bg-red-50 dark:bg-red-950/30',
        border: 'border-red-200 dark:border-red-800',
        edge: 'border-l-red-500',
        dot: 'bg-red-500',
        solid: 'bg-red-600 text-white',
        ring: 'text-red-500',
        hex: '#ef4444',
    },
    sky: {
        text: 'text-sky-700 dark:text-sky-300',
        bg: 'bg-sky-50 dark:bg-sky-950/30',
        border: 'border-sky-200 dark:border-sky-800',
        edge: 'border-l-sky-500',
        dot: 'bg-sky-500',
        solid: 'bg-sky-600 text-white',
        ring: 'text-sky-500',
        hex: '#0ea5e9',
    },
    gray: {
        text: 'text-gray-600 dark:text-gray-300',
        bg: 'bg-gray-100 dark:bg-gray-800/60',
        border: 'border-gray-200 dark:border-gray-700',
        edge: 'border-l-gray-400',
        dot: 'bg-gray-400',
        solid: 'bg-gray-600 text-white',
        ring: 'text-gray-400',
        hex: '#9ca3af',
    },
}

// ── Severity of a finding ────────────────────────────────────────────────

export const severities = {
    critical: {
        key: 'critical',
        get label() {
            return t('Kritiek', 'Critical')
        },
        get short() {
            return t('kritiek', 'critical')
        },
        icon: 'OctagonAlert',
        tone: 'red',
        rank: 0,
    },
    warning: {
        key: 'warning',
        get label() {
            return t('Waarschuwing', 'Warning')
        },
        get short() {
            return t('aandacht', 'attention')
        },
        icon: 'TriangleAlert',
        tone: 'amber',
        rank: 1,
    },
    info: { key: 'info', label: 'Info', short: 'info', icon: 'Info', tone: 'sky', rank: 2 },
    ok: {
        key: 'ok',
        get label() {
            return t('In orde', 'OK')
        },
        short: 'ok',
        icon: 'CircleCheck',
        tone: 'emerald',
        rank: 3,
    },
}

// ── Status of a whole check (protocol strip) ─────────────────────────────

/** glyph: ● solid, ◐ half, ○ empty. Never rely on colour alone: show icon + label too. */
export const statuses = {
    ok: {
        key: 'ok',
        get label() {
            return t('In orde', 'OK')
        },
        icon: 'CircleCheck',
        glyph: '●',
        tone: 'emerald',
        get description() {
            return t('Correct ingesteld.', 'Set up correctly.')
        },
    },
    warning: {
        key: 'warning',
        get label() {
            return t('Aandacht nodig', 'Needs attention')
        },
        icon: 'TriangleAlert',
        glyph: '●',
        tone: 'amber',
        get description() {
            return t(
                'Aanwezig, maar met een punt dat verbeterd moet worden.',
                'Present, but with a point that needs improving.',
            )
        },
    },
    critical: {
        key: 'critical',
        get label() {
            return t('Kritiek', 'Critical')
        },
        icon: 'OctagonAlert',
        glyph: '●',
        tone: 'red',
        get description() {
            return t(
                'Fout of ontbrekend, waardoor het domein te misbruiken is.',
                'Wrong or missing, so the domain can be abused.',
            )
        },
    },
    not_found: {
        key: 'not_found',
        get label() {
            return t('Niet gevonden', 'Not found')
        },
        icon: 'Contrast',
        glyph: '◐',
        tone: 'amber',
        get description() {
            return t(
                'We vonden niets, maar het kan wel bestaan onder een naam die we niet kennen (zoals een DKIM-selector).',
                'We found nothing, but it may exist under a name we do not know (such as a DKIM selector).',
            )
        },
    },
    not_set: {
        key: 'not_set',
        get label() {
            return t('Niet ingesteld', 'Not set up')
        },
        icon: 'CircleDashed',
        glyph: '○',
        tone: 'gray',
        get description() {
            return t('Optioneel onderdeel dat niet is ingesteld.', 'Optional part that is not set up.')
        },
    },
    error: {
        key: 'error',
        get label() {
            return t('Kon niet controleren', 'Could not check')
        },
        icon: 'TimerOff',
        glyph: '○',
        tone: 'gray',
        get description() {
            return t(
                'De controle is mislukt (time-out of DNS-fout). Dit zegt niets over of het record bestaat.',
                'The check failed (timeout or DNS error). This says nothing about whether the record exists.',
            )
        },
    },
}

// ── Verdict ──────────────────────────────────────────────────────────────

export const verdicts = {
    good: {
        key: 'good',
        get label() {
            return t('Goed beschermd', 'Well protected')
        },
        icon: 'ShieldCheck',
        tone: 'emerald',
    },
    attention: {
        key: 'attention',
        get label() {
            return t('Aandacht nodig', 'Needs attention')
        },
        icon: 'ShieldAlert',
        tone: 'amber',
    },
    vulnerable: {
        key: 'vulnerable',
        get label() {
            return t('Kwetsbaar voor spoofing', 'Vulnerable to spoofing')
        },
        icon: 'ShieldX',
        tone: 'red',
    },
}

// ── Checks, in display order ─────────────────────────────────────────────

export const checks = [
    {
        key: 'spf',
        label: 'SPF',
        get title() {
            return t('Wie mag mailen namens dit domein', 'Who may send mail for this domain')
        },
        icon: 'Send',
        optional: false,
    },
    {
        key: 'dmarc',
        label: 'DMARC',
        get title() {
            return t('Wat ontvangers met vervalste mail doen', 'What receivers do with forged mail')
        },
        icon: 'ShieldCheck',
        optional: false,
    },
    {
        key: 'dkim',
        label: 'DKIM',
        get title() {
            return t('Handtekening op uitgaande mail', 'Signature on outgoing mail')
        },
        icon: 'KeyRound',
        optional: false,
    },
    {
        key: 'mx',
        label: 'MX',
        get title() {
            return t('Waar de inkomende mail naartoe gaat', 'Where incoming mail goes')
        },
        icon: 'Mail',
        optional: false,
    },
    {
        key: 'mta_sts',
        label: 'MTA-STS',
        get title() {
            return t('Versleutelde aflevering afdwingen', 'Enforce encrypted delivery')
        },
        icon: 'Lock',
        optional: true,
    },
    {
        key: 'tls_rpt',
        label: 'TLS-RPT',
        get title() {
            return t('Rapportage over versleutelde aflevering', 'Reports on encrypted delivery')
        },
        icon: 'Radio',
        optional: true,
    },
    {
        key: 'bimi',
        label: 'BIMI',
        get title() {
            return t('Merklogo bij ontvangers', 'Brand logo at receivers')
        },
        icon: 'Stamp',
        optional: true,
    },
    {
        key: 'dnssec',
        label: 'DNSSEC',
        get title() {
            return t('Ondertekende DNS-gegevens', 'Signed DNS data')
        },
        icon: 'Fingerprint',
        optional: true,
    },
]

export const checkKeys = checks.map((c) => c.key)

// ── Services (mail providers, senders, DNS providers) ────────────────────

/**
 * service_key -> display data. `color` is a brand-ish hex for the chip dot or
 * monogram background; `initials` is the monogram when no logo is available.
 * Unknown services fall back to `unknown` (neutral chip with a question mark).
 */
export const services = {
    m365: { name: 'Microsoft 365', initials: 'M365', color: '#0078d4', kind: 'mail' },
    google: { name: 'Google Workspace', initials: 'G', color: '#4285f4', kind: 'mail' },
    transip: { name: 'TransIP', initials: 'T', color: '#0a5ad4', kind: 'mail' },
    proofpoint: { name: 'Proofpoint', initials: 'PP', color: '#e0701b', kind: 'mail' },
    mimecast: { name: 'Mimecast', initials: 'MC', color: '#e84a2d', kind: 'mail' },
    spamexperts: { name: 'SpamExperts', initials: 'SE', color: '#2b8a3e', kind: 'mail' },
    proton: { name: 'Proton Mail', initials: 'P', color: '#6d4aff', kind: 'mail' },
    zoho: { name: 'Zoho Mail', initials: 'Z', color: '#d9342b', kind: 'mail' },
    siteground: { name: 'SiteGround', initials: 'SG', color: '#7d3cb5', kind: 'mail' },
    mailchimp: { name: 'Mailchimp', initials: 'MC', color: '#d9a400', kind: 'sender' },
    sendgrid: { name: 'SendGrid', initials: 'SG', color: '#1a82e2', kind: 'sender' },
    mailgun: { name: 'Mailgun', initials: 'MG', color: '#e5322d', kind: 'sender' },
    ses: { name: 'Amazon SES', initials: 'SES', color: '#ff9900', kind: 'sender' },
    flowmailer: { name: 'Flowmailer', initials: 'FM', color: '#00a1a1', kind: 'sender' },
    mailjet: { name: 'Mailjet', initials: 'MJ', color: '#ff8a1f', kind: 'sender' },
    salesforce: { name: 'Salesforce', initials: 'SF', color: '#00a1e0', kind: 'sender' },
    brevo: { name: 'Brevo', initials: 'B', color: '#0b996e', kind: 'sender' },
    exact: { name: 'Exact', initials: 'EX', color: '#e30613', kind: 'sender' },
    cloudflare: { name: 'Cloudflare', initials: 'CF', color: '#f38020', kind: 'dns' },
    antagonist: { name: 'Antagonist', initials: 'AN', color: '#1b4f8f', kind: 'dns' },
    hostnet: { name: 'Hostnet', initials: 'H', color: '#00a3e0', kind: 'dns' },
    unknown: {
        get name() {
            return t('Onbekende dienst', 'Unknown service')
        },
        initials: '?',
        color: '#9ca3af',
        kind: 'unknown',
    },
}

export function serviceFor(key) {
    return services[key] ?? services.unknown
}

// ── Icons ────────────────────────────────────────────────────────────────

/** Icon name (as used in the metas above) -> lucide component, for `<component :is>`. */
export const icons = {
    BadgeCheck,
    CircleCheck,
    CircleDashed,
    CircleX,
    Contrast,
    FileCheck,
    Fingerprint,
    Info,
    KeyRound,
    Lock,
    Mail,
    MailCheck,
    MailX,
    OctagonAlert,
    Radio,
    Send,
    ShieldAlert,
    ShieldCheck,
    ShieldX,
    Stamp,
    TimerOff,
    TriangleAlert,
}

// ── Helpers ──────────────────────────────────────────────────────────────

export const severityMeta = (key) => severities[key] ?? severities.info
export const statusMeta = (key) => statuses[key] ?? statuses.error
export const verdictMeta = (key) => verdicts[key] ?? verdicts.attention
export const checkMeta = (key) => checks.find((c) => c.key === key)
export const toneClasses = (tone) => tones[tone] ?? tones.gray

/** DD-MM-YYYY in both languages, for footers: "19-12-2026". */
export const formatShortDate = (iso) =>
    new Intl.DateTimeFormat('nl-NL', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        timeZone: 'Europe/Amsterdam',
    }).format(iso ? new Date(iso) : new Date())

/** Format an ISO timestamp the way the spec shows it: "18 dec 2026 20:14". */
export function formatScanDate(iso) {
    if (!iso) return ''
    return new Intl.DateTimeFormat(intlLocale(), {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Europe/Amsterdam',
    })
        .format(new Date(iso))
        .replace(',', '')
}

export function useMailCheckMeta() {
    return {
        tones,
        severities,
        statuses,
        verdicts,
        checks,
        checkKeys,
        services,
        icons,
        serviceFor,
        severityMeta,
        statusMeta,
        verdictMeta,
        checkMeta,
        toneClasses,
        formatScanDate,
    }
}
