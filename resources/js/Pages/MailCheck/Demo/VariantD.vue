<script setup>
import { computed, ref, watch } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { RotateCw, FileText, MessageSquareText, Wrench, TrendingUp, CircleCheck } from '@lucide/vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import DemoSwitcher from '@/Components/MailCheck/DemoSwitcher.vue'
import {
    checks,
    icons,
    severityMeta,
    statusMeta,
    toneClasses,
    verdictMeta,
    formatScanDate,
} from '@/composables/useMailCheckMeta'
import { useDemoScan } from '@/composables/useDemoScan'
import { setMailCheckLocale, t } from '@/composables/useMailCheckI18n'
import ScoreRing from '@/Components/MailCheck/VariantD/ScoreRing.vue'
import RouteStepper from '@/Components/MailCheck/VariantD/RouteStepper.vue'
import FindingCard from '@/Components/MailCheck/VariantD/FindingCard.vue'
import MailFlow from '@/Components/MailCheck/VariantD/MailFlow.vue'
import ProtocolDetails from '@/Components/MailCheck/VariantD/ProtocolDetails.vue'
import Checklist from '@/Components/MailCheck/VariantD/Checklist.vue'
import HistoryCompare from '@/Components/MailCheck/VariantD/HistoryCompare.vue'
import HistoryPanel from '@/Components/MailCheck/VariantD/HistoryPanel.vue'
import ReportLetter from '@/Components/MailCheck/VariantD/ReportLetter.vue'
import ShareImageButton from '@/Components/MailCheck/ShareImageButton.vue'
import {
    bucketsFor,
    bucketFindings,
    compareScans,
    routeFor,
    stepKeyFor,
} from '@/Components/MailCheck/VariantD/route.js'

// Variant D, "Stappenplan": the scan told as the advice route of spec §8, for the conversation with a client.
const props = defineProps({
    scan: { type: Object, required: true },
    history: { type: Array, required: true },
    variant: { type: String, required: true },
    scenario: { type: String, required: true },
    view: { type: String, required: true },
    variants: { type: Array, required: true },
    scenarios: { type: Array, required: true },
    lang: { type: String, default: 'nl' },
})
setMailCheckLocale(props.lang)

const isReport = computed(() => props.view === 'rapport')
const { isScanning, progress, isDone, rescan } = useDemoScan(() => props.scan, { autoStart: !isReport.value })

// Customer language or technical: one switch for every text on the page.
const MODE_KEY = 'mailcheck-d-mode'
const mode = ref(localStorage.getItem(MODE_KEY) === 'technisch' ? 'technisch' : 'klant')
watch(mode, (m) => localStorage.setItem(MODE_KEY, m))

const showMinor = ref(false)
const checklist = ref([])
watch(
    () => props.scan,
    (s) => (checklist.value = s.checklist.map((item) => ({ ...item }))),
    { immediate: true },
)
const toggleItem = (id) => {
    const item = checklist.value.find((i) => i.id === id)
    item.done = !item.done
}

const verdict = computed(() => verdictMeta(props.scan.verdict))
const verdictTone = computed(() => toneClasses(verdict.value.tone))
const advice = computed(() => routeFor(props.scan))
const buckets = computed(() => {
    const all = bucketFindings(props.scan, { showMinor: showMinor.value })
    return Object.fromEntries(Object.entries(all).map(([k, list]) => [k, list.filter((f) => isDone(f.check))]))
})
const okFindings = computed(() => props.scan.findings.filter((f) => f.severity === 'ok' && isDone(f.check)))

function stepLabel(f) {
    const key = stepKeyFor(f, props.scan)
    const i = advice.value.steps.findIndex((s) => s.key === key)
    if (i < 0) return t('Extra, optioneel', 'Extra, optional')
    const s = advice.value.steps[i]
    return `${t('Stap', 'Step')} ${i + 1} · ${mode.value === 'klant' ? s.customer : s.label}`
}

const first = computed(() => (props.history.length > 1 ? props.history[0] : null))
const sinceFirst = computed(() =>
    first.value ? compareScans(props.history, first.value.id, props.history.at(-1).id) : null,
)
const previousScan = computed(() => {
    if (props.history.length < 2) return null
    const days = Math.round((new Date(props.scan.scanned_at) - new Date(props.history.at(-2).scanned_at)) / 86400000)
    if (days === 0) return t('vorige scan eerder vandaag', 'previous scan earlier today')
    return t(`vorige scan ${days} dagen eerder`, `previous scan ${days} ${days === 1 ? 'day' : 'days'} earlier`)
})

const counts = computed(() =>
    ['critical', 'warning', 'info', 'ok']
        .map((k) => ({ key: k, n: props.scan.counts[k], meta: severityMeta(k) }))
        .filter((c) => c.n > 0),
)

const notApplicable = (key) => /^(Niet van toepassing|Not applicable)/.test(props.scan.checks[key].summary)
const href = (view) => route('mail-check.demo', { variant: props.variant, scenario: props.scenario, view })
</script>

<template>
    <AppLayout>
        <Head :title="t(`Mailpaspoort ${scan.domain}`, `Mail passport ${scan.domain}`)" />

        <div v-if="isReport" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 pb-32 print:p-0">
            <ReportLetter :scan="scan" :history="history" :checklist="checklist" :page-href="href('pagina')" />
        </div>

        <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 pb-32">
            <!-- Title row -->
            <div class="flex flex-wrap items-end justify-between gap-4 mb-5">
                <div class="min-w-0">
                    <p class="ui-section-title">{{ t('Mailpaspoort', 'Mail passport') }}</p>
                    <h1
                        class="font-bold tracking-tight text-3xl sm:text-4xl text-gray-900 dark:text-white mt-1 break-all"
                    >
                        {{ scan.domain }}
                    </h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ t('Gescand', 'Scanned') }} {{ formatScanDate(scan.scanned_at) }}
                        <template v-if="previousScan"> · {{ previousScan }}</template>
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" class="ui-btn ui-btn-secondary" :disabled="isScanning" @click="rescan">
                        <RotateCw :class="['w-4 h-4', isScanning && 'animate-spin']" aria-hidden="true" />
                        {{ t('Opnieuw scannen', 'Scan again') }}
                    </button>
                    <ShareImageButton :scan="scan" :disabled="isScanning" />
                    <Link :href="href('rapport')" class="ui-btn ui-btn-primary">
                        <FileText class="w-4 h-4" aria-hidden="true" />
                        {{ t('Adviesbrief', 'Advice letter') }}
                    </Link>
                </div>
            </div>

            <!-- Verdict + mode switch -->
            <section class="ui-card overflow-hidden" aria-labelledby="vd-verdict">
                <div class="p-5 sm:p-6 grid gap-6 lg:grid-cols-[auto_minmax(0,1fr)_auto] items-center">
                    <ScoreRing :score="scan.score" :scanning="isScanning" :progress="progress" />
                    <div class="min-w-0" aria-live="polite">
                        <template v-if="isScanning">
                            <p id="vd-verdict" class="font-bold tracking-tight text-2xl sm:text-3xl text-gray-400">
                                {{ t('Bezig met scannen…', 'Scanning…') }}
                            </p>
                            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                                {{
                                    t(
                                        'SPF, DMARC, DKIM, MX, MTA-STS, TLS-RPT, BIMI en DNSSEC tegelijk.',
                                        'SPF, DMARC, DKIM, MX, MTA-STS, TLS-RPT, BIMI and DNSSEC at the same time.',
                                    )
                                }}
                            </p>
                        </template>
                        <template v-else>
                            <p
                                id="vd-verdict"
                                :class="[
                                    'font-bold tracking-tight text-3xl sm:text-4xl leading-tight flex items-center gap-2.5',
                                    verdictTone.text,
                                ]"
                            >
                                <component :is="icons[verdict.icon]" class="w-8 h-8 shrink-0" aria-hidden="true" />
                                {{ verdict.label }}
                            </p>
                            <p class="mt-2 text-base sm:text-lg text-gray-800 dark:text-gray-100">
                                {{ scan.verdict_sentence }}
                            </p>
                            <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                                <li
                                    v-for="c in counts"
                                    :key="c.key"
                                    :class="['flex items-center gap-1.5', toneClasses(c.meta.tone).text]"
                                >
                                    <component :is="icons[c.meta.icon]" class="w-4 h-4" aria-hidden="true" />
                                    <span class="font-semibold tabular-nums">{{ c.n }}</span> {{ c.meta.short }}
                                </li>
                            </ul>
                        </template>
                    </div>

                    <fieldset class="ui-accent-panel p-3 lg:w-64">
                        <legend class="sr-only">{{ t('Uitleg tonen in', 'Show explanations in') }}</legend>
                        <p class="ui-accent-title mb-2 text-xs">{{ t('Uitleg in', 'Explain in') }}</p>
                        <div
                            class="grid grid-cols-2 gap-1.5"
                            role="radiogroup"
                            :aria-label="t('Uitleg tonen in', 'Show explanations in')"
                        >
                            <button
                                v-for="m in [
                                    { key: 'klant', label: t('Klanttaal', 'Plain language'), icon: MessageSquareText },
                                    { key: 'technisch', label: t('Technisch', 'Technical'), icon: Wrench },
                                ]"
                                :key="m.key"
                                type="button"
                                role="radio"
                                :aria-checked="mode === m.key"
                                :class="[
                                    'flex items-center justify-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-indigo-500',
                                    mode === m.key
                                        ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/30'
                                        : 'bg-surface text-indigo-800 dark:text-indigo-200 hover:bg-indigo-100 dark:hover:bg-indigo-950/60',
                                ]"
                                @click="mode = m.key"
                            >
                                <component :is="m.icon" class="w-4 h-4" aria-hidden="true" />
                                {{ m.label }}
                            </button>
                        </div>
                        <p class="ui-accent-help mt-2">
                            {{
                                mode === 'klant'
                                    ? t(
                                          'Uitleg zonder jargon, voor het gesprek met de klant.',
                                          'Explanations without jargon, for the conversation with the client.',
                                      )
                                    : t(
                                          'Exacte records, lookups en voorstellen om te kopiëren.',
                                          'Exact records, lookups and proposals to copy.',
                                      )
                            }}
                        </p>
                    </fieldset>
                </div>

                <!-- Compact protocol overview -->
                <nav
                    class="border-t border-hairline bg-surface-muted px-3 sm:px-5 py-2.5 overflow-x-auto"
                    :aria-label="t('Protocollen', 'Protocols')"
                >
                    <ul class="flex gap-1.5 min-w-max lg:min-w-0 lg:flex-wrap">
                        <li v-for="ch in checks" :key="ch.key">
                            <a
                                :href="`#vd-${ch.key}`"
                                :title="
                                    isDone(ch.key)
                                        ? scan.checks[ch.key].summary
                                        : t('Wordt gecontroleerd', 'Being checked')
                                "
                                class="flex items-center gap-1.5 rounded-lg border border-hairline bg-surface px-2.5 py-1.5 text-xs font-semibold text-gray-800 dark:text-gray-100 hover:border-gray-400 dark:hover:border-gray-600 transition-colors"
                            >
                                <template v-if="!isDone(ch.key)">
                                    <span
                                        class="w-3.5 h-3.5 rounded-full border-2 border-gray-300 dark:border-gray-600 border-t-indigo-500 animate-spin"
                                        aria-hidden="true"
                                    />
                                    {{ ch.label }}
                                    <span class="font-normal text-gray-500 dark:text-gray-400">{{
                                        t('scannen…', 'scanning…')
                                    }}</span>
                                </template>
                                <template v-else>
                                    <component
                                        :is="icons[statusMeta(scan.checks[ch.key].status).icon]"
                                        :class="[
                                            'w-3.5 h-3.5',
                                            toneClasses(statusMeta(scan.checks[ch.key].status).tone).text,
                                        ]"
                                        aria-hidden="true"
                                    />
                                    {{ ch.label }}
                                    <span
                                        :class="[
                                            'font-normal',
                                            toneClasses(statusMeta(scan.checks[ch.key].status).tone).text,
                                        ]"
                                        >{{
                                            notApplicable(ch.key)
                                                ? t('n.v.t.', 'n/a')
                                                : statusMeta(scan.checks[ch.key].status).label.toLowerCase()
                                        }}</span
                                    >
                                </template>
                            </a>
                        </li>
                    </ul>
                </nav>
            </section>

            <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem] items-start">
                <div class="space-y-6 min-w-0">
                    <!-- Before / after, up front -->
                    <section
                        v-if="sinceFirst && !isScanning"
                        class="ui-card p-5 sm:p-6 border-emerald-200 dark:border-emerald-900"
                        aria-labelledby="vd-since"
                    >
                        <div class="flex flex-wrap items-baseline justify-between gap-2 mb-4">
                            <h2
                                id="vd-since"
                                class="font-bold tracking-tight text-xl text-gray-900 dark:text-white flex items-center gap-2"
                            >
                                <TrendingUp class="w-5 h-5 text-emerald-600" aria-hidden="true" />
                                {{ t('Sinds de eerste scan', 'Since the first scan') }}
                            </h2>
                            <a
                                href="#vd-history"
                                class="text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline"
                                >{{ t('Alle scans vergelijken', 'Compare all scans') }}</a
                            >
                        </div>
                        <HistoryCompare :cmp="sinceFirst" />
                    </section>

                    <RouteStepper :scan="scan" :is-done="isDone" :mode="mode" />

                    <!-- Findings by step -->
                    <section aria-labelledby="vd-todo">
                        <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                            <h2 id="vd-todo" class="font-bold tracking-tight text-xl text-gray-900 dark:text-white">
                                {{ t('Wat moet er gebeuren', 'What needs to happen') }}
                            </h2>
                            <label
                                v-if="scan.minor_count"
                                class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300 cursor-pointer"
                            >
                                <input v-model="showMinor" type="checkbox" class="h-4 w-4 accent-indigo-600" />
                                {{ t('Toon ook kleine punten', 'Also show minor points') }} ({{ scan.minor_count }})
                            </label>
                        </div>

                        <p v-if="isScanning" class="ui-panel-muted px-4 py-3 text-sm text-gray-500 dark:text-gray-400">
                            {{
                                t(
                                    'Bevindingen verschijnen zodra de controles klaar zijn…',
                                    'Findings appear as soon as the checks are done…',
                                )
                            }}
                        </p>

                        <div class="space-y-6">
                            <div v-for="(b, bi) in bucketsFor(scan)" :key="b.key">
                                <div class="flex items-center gap-2 mb-2">
                                    <span
                                        :class="[
                                            'flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold',
                                            bi === 0
                                                ? 'bg-indigo-600 text-white'
                                                : 'bg-gray-200 dark:bg-gray-800 text-gray-700 dark:text-gray-200',
                                        ]"
                                        aria-hidden="true"
                                        >{{ bi + 1 }}</span
                                    >
                                    <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ b.label }}</h3>
                                    <span class="text-xs text-gray-500 dark:text-gray-400">
                                        {{ buckets[b.key].length }} · {{ b.hint }}
                                    </span>
                                </div>
                                <div v-if="buckets[b.key].length" class="space-y-3">
                                    <FindingCard
                                        v-for="f in buckets[b.key]"
                                        :key="f.id"
                                        :finding="f"
                                        :mode="mode"
                                        :step="stepLabel(f)"
                                    />
                                </div>
                                <p
                                    v-else-if="!isScanning"
                                    class="rounded-xl border border-dashed border-hairline px-4 py-3 text-sm text-gray-500 dark:text-gray-400"
                                >
                                    {{
                                        bi === 0
                                            ? t(
                                                  'Niets dat nu direct moet gebeuren.',
                                                  'Nothing needs to be done right away.',
                                              )
                                            : t('Geen punten.', 'No points.')
                                    }}
                                </p>
                            </div>
                        </div>

                        <details v-if="okFindings.length" class="mt-6 ui-card px-5 py-3 group">
                            <summary
                                class="cursor-pointer text-sm font-semibold text-emerald-700 dark:text-emerald-300 flex items-center gap-2"
                            >
                                <CircleCheck class="w-4 h-4" aria-hidden="true" />
                                {{ t('Wat al goed is', 'Already in good shape') }} ({{ okFindings.length }})
                            </summary>
                            <ul class="mt-2 space-y-1.5 pb-1">
                                <li
                                    v-for="f in okFindings"
                                    :key="f.id"
                                    class="text-sm text-gray-700 dark:text-gray-200"
                                >
                                    <span class="font-medium">{{ f.title }}</span>
                                    <span class="text-gray-500 dark:text-gray-400">
                                        · {{ mode === 'klant' ? f.explanation_customer : f.explanation }}</span
                                    >
                                </li>
                            </ul>
                        </details>
                    </section>

                    <MailFlow :scan="scan" :mode="mode" />

                    <ProtocolDetails :scan="scan" :mode="mode" :is-done="isDone" />

                    <HistoryPanel :history="history" />
                </div>

                <aside class="lg:sticky lg:top-20" :aria-label="t('Overname', 'Handover')">
                    <Checklist :items="checklist" @toggle="toggleItem" />
                </aside>
            </div>
        </div>

        <DemoSwitcher
            :variant="variant"
            :scenario="scenario"
            :view="view"
            :variants="variants"
            :scenarios="scenarios"
        />
    </AppLayout>
</template>
