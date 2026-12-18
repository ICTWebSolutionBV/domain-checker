<script setup>
import { computed, ref } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { ArrowLeft, Printer } from '@lucide/vue'
import { checks, icons, severityMeta, verdictMeta } from '@/composables/useMailCheckMeta.js'
import logo from '../../../../images/logo-ictwebsolution.png'
import { t } from '@/composables/useMailCheckI18n.js'
import ScoreRing from './ScoreRing.vue'
import StatusBadge from './StatusBadge.vue'
import { formatLongDate, roadmap, statusLabel } from './helpers.js'

const props = defineProps({
    scan: { type: Object, required: true },
    pageHref: { type: String, required: true },
})

const appendix = ref(new URLSearchParams(usePage().url.split('?')[1] ?? '').get('bijlage') === '1')

// The sheet is paper: fixed light colours, no dark: variants.
const paper = {
    emerald: {
        text: 'text-emerald-700',
        bg: 'bg-emerald-50',
        border: 'border-emerald-200',
        edge: 'border-l-emerald-500',
    },
    amber: { text: 'text-amber-700', bg: 'bg-amber-50', border: 'border-amber-200', edge: 'border-l-amber-500' },
    red: { text: 'text-red-700', bg: 'bg-red-50', border: 'border-red-200', edge: 'border-l-red-500' },
    sky: { text: 'text-sky-700', bg: 'bg-sky-50', border: 'border-sky-200', edge: 'border-l-sky-500' },
    gray: { text: 'text-gray-600', bg: 'bg-gray-50', border: 'border-gray-200', edge: 'border-l-gray-400' },
}

const verdict = computed(() => verdictMeta(props.scan.verdict))
const date = computed(() => formatLongDate(props.scan.scanned_at))
const advice = computed(() => props.scan.findings.filter((f) => f.severity !== 'ok' && !f.is_minor))
const minor = computed(() => props.scan.findings.filter((f) => f.severity !== 'ok' && f.is_minor))
const okOnes = computed(() => props.scan.findings.filter((f) => f.severity === 'ok'))
const senders = computed(() =>
    props.scan.senders.map((s) => (s.known ? s.name : t(`onbekend (${s.include})`, `unknown (${s.include})`))),
)

const raw = computed(() => {
    const c = props.scan.checks
    const rows = [
        ...c.spf.records.map((r) => ['SPF', '@ TXT', r]),
        ['DMARC', `${c.dmarc.host} TXT`, c.dmarc.record ?? t('(geen)', '(none)')],
        ...c.dkim.selectors
            .filter((s) => s.found)
            .map((s) => ['DKIM', `${s.selector}._domainkey CNAME`, s.cname_chain.at(-1)]),
        ...c.mx.records.map((r) => ['MX', `@ MX ${r.priority}`, r.host]),
        [
            'MTA-STS',
            '_mta-sts TXT',
            c.mta_sts.txt ??
                (c.mta_sts.error
                    ? t(`(kon niet controleren: ${c.mta_sts.error})`, `(could not check: ${c.mta_sts.error})`)
                    : t('(geen)', '(none)')),
        ],
        ['TLS-RPT', '_smtp._tls TXT', c.tls_rpt.record ?? t('(geen)', '(none)')],
        ['BIMI', 'default._bimi TXT', c.bimi.record ?? t('(geen)', '(none)')],
        ['DNSSEC', 'DS', c.dnssec.ds.join(' ') || t('(geen)', '(none)')],
        ['NS', '@ NS', c.dnssec.nameservers.join(', ')],
    ]
    return rows
})

const print = () => window.print()
</script>

<template>
    <div class="report">
        <!-- Toolbar, screen only -->
        <div class="print:hidden max-w-[210mm] mx-auto mb-4 flex flex-wrap items-center gap-3">
            <Link :href="pageHref" class="ui-btn ui-btn-ghost ui-btn-sm -ml-3">
                <ArrowLeft class="w-3.5 h-3.5" aria-hidden="true" />
                {{ t('Terug naar het paspoort', 'Back to the passport') }}
            </Link>
            <label
                class="ml-auto inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer"
            >
                <input v-model="appendix" type="checkbox" class="w-4 h-4 rounded accent-indigo-600" />
                {{ t('Technische bijlage', 'Technical appendix') }}
            </label>
            <button type="button" class="ui-btn ui-btn-primary ui-btn-sm" @click="print">
                <Printer class="w-3.5 h-3.5" aria-hidden="true" /> {{ t('Afdrukken / PDF', 'Print / PDF') }}
            </button>
        </div>

        <div class="overflow-x-auto pb-4 print:overflow-visible print:p-0">
            <!-- Sheet 1 -->
            <article class="a4-sheet">
                <header class="flex items-center justify-between pb-4 border-b border-gray-200">
                    <img :src="logo" alt="ICTWebSolution" class="h-8 w-auto" />
                    <div class="text-right">
                        <p class="font-bold tracking-tight text-lg text-gray-900 leading-none">
                            {{ t('Mailpaspoort', 'Mail passport') }}
                        </p>
                        <p class="mt-1 text-[10px] uppercase tracking-[0.12em] text-gray-500">
                            {{ t('E-mailbeveiliging', 'Email security') }}
                        </p>
                    </div>
                </header>

                <div class="mt-5 flex items-end justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-[10px] uppercase tracking-[0.12em] text-gray-500">{{ t('Domein', 'Domain') }}</p>
                        <h1 class="font-bold tracking-tight text-3xl text-gray-900 break-all leading-tight">
                            {{ scan.domain }}
                        </h1>
                    </div>
                    <p class="text-xs text-gray-500 shrink-0">
                        {{ t(`Gecontroleerd op ${date}`, `Checked on ${date}`) }}
                    </p>
                </div>

                <div
                    :class="[
                        'mt-4 rounded-xl border p-4 flex items-center gap-5',
                        paper[verdict.tone].bg,
                        paper[verdict.tone].border,
                    ]"
                >
                    <ScoreRing :score="scan.score" :size="96" paper />
                    <div class="min-w-0">
                        <p
                            :class="[
                                'flex items-center gap-2 font-bold tracking-tight text-2xl',
                                paper[verdict.tone].text,
                            ]"
                        >
                            <component :is="icons[verdict.icon]" class="w-6 h-6 shrink-0" aria-hidden="true" />
                            {{ verdict.label }}
                        </p>
                        <p class="mt-1.5 text-sm text-gray-800">{{ scan.verdict_sentence }}</p>
                        <p class="mt-2 text-xs text-gray-600">
                            {{
                                t(
                                    `${scan.counts.critical} kritiek · ${scan.counts.warning} aandacht · ${scan.counts.info} info · ${scan.counts.ok} in orde`,
                                    `${scan.counts.critical} critical · ${scan.counts.warning} attention · ${scan.counts.info} info · ${scan.counts.ok} OK`,
                                )
                            }}
                        </p>
                    </div>
                </div>

                <h2 class="report-h2">{{ t('Overzicht per onderdeel', 'Overview per part') }}</h2>
                <ul class="grid grid-cols-4 gap-2">
                    <li v-for="c in checks" :key="c.key" class="rounded-lg border border-gray-200 px-2.5 py-2">
                        <p class="text-xs font-semibold text-gray-900">{{ c.label }}</p>
                        <p class="mt-0.5 text-[11px] font-medium">
                            <StatusBadge :status="scan.checks[c.key].status" :label="statusLabel(scan, c.key)" paper />
                        </p>
                    </li>
                </ul>

                <h2 class="report-h2">{{ t('Hoe uw mail loopt', 'How your mail flows') }}</h2>
                <dl class="grid grid-cols-3 gap-x-4 text-xs">
                    <div>
                        <dt class="text-gray-500">{{ t('Mail ontvangen via', 'Mail received via') }}</dt>
                        <dd class="mt-0.5 font-medium text-gray-900">{{ scan.mail_provider.name }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ t('DNS beheerd bij', 'DNS managed at') }}</dt>
                        <dd class="mt-0.5 font-medium text-gray-900">
                            {{ scan.dns_provider.name }} · DNSSEC
                            {{ scan.checks.dnssec.enabled ? t('aan', 'on') : t('uit', 'off') }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ t('Mailen namens u', 'Sending mail for you') }}</dt>
                        <dd class="mt-0.5 font-medium text-gray-900">
                            {{ senders.join(', ') || t('Niemand', 'Nobody') }}
                        </dd>
                    </div>
                </dl>

                <h2 class="report-h2">{{ t('Wat wij adviseren', 'What we advise') }}</h2>
                <ol v-if="advice.length" class="space-y-2">
                    <li
                        v-for="f in advice"
                        :key="f.id"
                        :class="['border-l-[3px] pl-3 py-0.5', paper[severityMeta(f.severity).tone].edge]"
                    >
                        <p class="text-sm font-semibold text-gray-900 flex items-center gap-1.5">
                            <component
                                :is="icons[severityMeta(f.severity).icon]"
                                :class="['w-3.5 h-3.5 shrink-0', paper[severityMeta(f.severity).tone].text]"
                                aria-hidden="true"
                            />
                            {{ f.title }}
                        </p>
                        <p class="text-xs text-gray-700 mt-0.5">
                            {{ f.explanation_customer }}
                            <span class="text-gray-900 font-medium">{{ f.advice_customer }}</span>
                        </p>
                    </li>
                </ol>
                <p v-else class="text-sm text-gray-700">
                    {{ t('Er is niets dat aandacht nodig heeft.', 'Nothing needs attention.') }}
                </p>

                <footer class="report-footer">
                    <span>{{
                        t(
                            `Gecontroleerd door ICTWebSolution B.V. op ${date}. Vragen? help@ictwebsolution.nl`,
                            `Checked by ICTWebSolution B.V. on ${date}. Questions? help@ictwebsolution.nl`,
                        )
                    }}</span>
                    <span>1 / 2</span>
                </footer>
            </article>

            <!-- Sheet 2 -->
            <article class="a4-sheet">
                <header class="flex items-center justify-between pb-3 border-b border-gray-200">
                    <img :src="logo" alt="" class="h-6 w-auto" />
                    <p class="text-xs text-gray-500">{{ t('Mailpaspoort', 'Mail passport') }} · {{ scan.domain }}</p>
                </header>

                <template v-if="minor.length">
                    <h2 class="report-h2">{{ t('Kleine punten, voor later', 'Minor points, for later') }}</h2>
                    <ul class="space-y-1 text-xs text-gray-700">
                        <li v-for="f in minor" :key="f.id">
                            <span class="font-medium text-gray-900">{{ f.title }}.</span> {{ f.advice_customer }}
                        </li>
                    </ul>
                </template>

                <h2 class="report-h2">{{ t('Al in orde', 'Already fine') }}</h2>
                <ul class="grid grid-cols-2 gap-x-4 gap-y-1 text-xs text-gray-700">
                    <li v-for="f in okOnes" :key="f.id" class="flex items-center gap-1.5">
                        <icons.CircleCheck class="w-3.5 h-3.5 text-emerald-600 shrink-0" aria-hidden="true" />
                        {{ f.title }}
                    </li>
                </ul>

                <h2 class="report-h2">{{ t('Stappenplan', 'Step-by-step plan') }}</h2>
                <ul class="space-y-1.5 text-xs text-gray-800">
                    <li v-for="item in scan.checklist" :key="item.id" class="flex items-start gap-2">
                        <span
                            :class="[
                                'mt-px w-3.5 h-3.5 shrink-0 rounded-[3px] border flex items-center justify-center text-[9px] leading-none',
                                item.done ? 'bg-emerald-600 border-emerald-600 text-white' : 'border-gray-400',
                            ]"
                            aria-hidden="true"
                            >{{ item.done ? '✓' : '' }}</span
                        >
                        <span :class="item.done ? 'text-gray-500' : ''">{{ item.label }}</span>
                    </li>
                </ul>

                <template v-if="!scan.is_parked">
                    <h2 class="report-h2">{{ t('De vaste volgorde', 'The usual order') }}</h2>
                    <ol class="flex flex-wrap items-center gap-1 text-[11px] text-gray-700">
                        <template v-for="(step, i) in roadmap()" :key="step">
                            <li class="rounded-md border border-gray-200 px-2 py-1">{{ step }}</li>
                            <li v-if="i < roadmap().length - 1" aria-hidden="true" class="text-gray-400">→</li>
                        </template>
                    </ol>
                    <p class="mt-1.5 text-[11px] text-gray-500">
                        {{
                            t(
                                'Zo blijft gewone mail altijd aankomen terwijl misbruik stap voor stap wordt dichtgezet.',
                                'This way normal mail keeps arriving while abuse is closed off step by step.',
                            )
                        }}
                    </p>
                </template>

                <template v-if="appendix">
                    <h2 class="report-h2">{{ t('Technische bijlage', 'Technical appendix') }}</h2>
                    <table class="w-full text-[9.5px] leading-snug">
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="(r, i) in raw" :key="i" class="align-top">
                                <th scope="row" class="text-left font-semibold text-gray-900 py-1 pr-2 w-14">
                                    {{ r[0] }}
                                </th>
                                <td class="py-1 pr-2 font-mono text-gray-500 whitespace-nowrap">{{ r[1] }}</td>
                                <td class="py-1 font-mono text-gray-800 break-all">{{ r[2] }}</td>
                            </tr>
                        </tbody>
                    </table>
                </template>

                <footer class="report-footer">
                    <span>{{
                        t(
                            `Gecontroleerd door ICTWebSolution B.V. op ${date}. Vragen? help@ictwebsolution.nl`,
                            `Checked by ICTWebSolution B.V. on ${date}. Questions? help@ictwebsolution.nl`,
                        )
                    }}</span>
                    <span>2 / 2</span>
                </footer>
            </article>
        </div>
    </div>
</template>

<style scoped>
@reference '../../../../css/app.css';

.a4-sheet {
    @apply relative mx-auto mb-6 flex flex-col bg-white text-gray-900 shadow-overlay rounded-sm;
    width: 210mm;
    min-height: 297mm;
    padding: 14mm 16mm 12mm;
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
}

.report-h2 {
    @apply mt-5 mb-2 text-[10px] font-semibold uppercase tracking-[0.12em] text-gray-500;
}

.report-footer {
    @apply mt-auto pt-3 border-t border-gray-200 flex justify-between gap-4 text-[10px] text-gray-500;
}

@media print {
    .a4-sheet {
        margin: 0;
        box-shadow: none;
        border-radius: 0;
        height: 297mm;
        min-height: 0;
        overflow: hidden;
        break-after: page;
    }

    .a4-sheet:last-child {
        break-after: auto;
    }
}
</style>

<style>
/* Print only the sheets: hide the app chrome while the report is on screen. */
@media print {
    @page {
        size: A4;
        margin: 0;
    }

    html:has(.a4-sheet),
    html:has(.a4-sheet) body {
        background: #fff !important;
    }

    body:has(.a4-sheet) nav[aria-label='Main'],
    body:has(.a4-sheet) #main ~ footer,
    body:has(.a4-sheet) div:has(> .dot-grid),
    body:has(.a4-sheet) a[href='#main'] {
        display: none !important;
    }

    body:has(.a4-sheet) #main > div {
        padding: 0 !important;
        max-width: none !important;
    }
}
</style>
