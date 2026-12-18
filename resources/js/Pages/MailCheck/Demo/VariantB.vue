<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { ChevronRight, FileText, History, ListChecks, LoaderCircle, MailX, RotateCw, Route } from '@lucide/vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import DemoSwitcher from '@/Components/MailCheck/DemoSwitcher.vue'
import { useDemoScan } from '@/composables/useDemoScan'
import {
    checkMeta,
    checks,
    icons,
    serviceFor,
    severityMeta,
    statusMeta,
    toneClasses,
    verdictMeta,
} from '@/composables/useMailCheckMeta'
import ScoreRing from '@/Components/MailCheck/VariantB/ScoreRing.vue'
import StatusTag from '@/Components/MailCheck/VariantB/StatusTag.vue'
import ProtocolTile from '@/Components/MailCheck/VariantB/ProtocolTile.vue'
import SlideOver from '@/Components/MailCheck/VariantB/SlideOver.vue'
import ProtocolDetail from '@/Components/MailCheck/VariantB/ProtocolDetail.vue'
import HistoryPanel from '@/Components/MailCheck/VariantB/HistoryPanel.vue'
import Sparkline from '@/Components/MailCheck/VariantB/Sparkline.vue'
import Scorecard from '@/Components/MailCheck/VariantB/Scorecard.vue'
import ShareImageButton from '@/Components/MailCheck/ShareImageButton.vue'
import { setMailCheckLocale, t } from '@/composables/useMailCheckI18n'
import { formatDate, formatScore, goal, notApplicable } from '@/Components/MailCheck/VariantB/helpers'

// Variant B, "Tegels": the scan as a dashboard of tiles. A tile opens a slide-over with the detail;
// the report is a one-page A4 scorecard (view=rapport).
const props = defineProps({
    scan: { type: Object, required: true },
    history: { type: Array, required: true },
    variant: { type: String, required: true },
    scenario: { type: String, required: true },
    view: { type: String, required: true },
    variants: { type: Array, required: true },
    scenarios: { type: Array, required: true },
    lang: { type: String, default: 'en' },
})
setMailCheckLocale(props.lang)

const isReport = computed(() => props.view === 'rapport')
const href = (view) => route('mail-check.demo', { variant: props.variant, scenario: props.scenario, view })

const { state, progress, isScanning, rescan } = useDemoScan(() => props.scan, { autoStart: !isReport.value })
const scanning = (key) => state[key] === 'scanning'

// ── Verdict ──
const verdict = computed(() => verdictMeta(props.scan.verdict))
const vTone = computed(() => toneClasses(verdict.value.tone))
const previous = computed(() => {
    const h = props.history
    if (h.length < 2) return null
    const days = Math.round((new Date(props.scan.scanned_at) - new Date(h.at(-2).scanned_at)) / 86400000)
    if (days === 0) return t('vandaag', 'today')
    if (days === 1) return t('gisteren', 'yesterday')
    return t(`${days} dagen geleden`, `${days} days ago`)
})
const counts = computed(() =>
    [
        ['critical', t('kritiek', 'critical')],
        ['warning', t('aandacht', 'attention')],
        ['info', 'info'],
        ['ok', t('in orde', 'OK')],
    ].map(([key, label]) => ({ key, label, n: props.scan.counts[key], tone: toneClasses(severityMeta(key).tone) })),
)

// ── Per-protocol overview in the verdict tile ──
const overview = computed(() =>
    checks.map((c) => {
        const meta = statusMeta(props.scan.checks[c.key].status)
        return { ...c, meta, tone: toneClasses(meta.tone), na: notApplicable(props.scan, c.key) }
    }),
)
const onTarget = computed(() => overview.value.filter((o) => !o.na && goal(props.scan, o.key).met).length)

// ── Findings list ──
const showMinor = ref(false)
const todo = computed(() => props.scan.findings.filter((f) => f.severity !== 'ok' && (showMinor.value || !f.is_minor)))

// ── Checklist (client-side in the demo) ──
const checklist = ref([])
watch(
    () => props.scan.domain,
    () => (checklist.value = props.scan.checklist.map((c) => ({ ...c }))),
    { immediate: true },
)
const doneCount = computed(() => checklist.value.filter((c) => c.done).length)
const nextItem = computed(() => checklist.value.find((c) => !c.done))

// ── History ──
const delta = computed(() => (props.history.length > 1 ? props.scan.score - props.history[0].score : null))

// ── Slide-over ──
const panel = ref(null)
let opener = null
function open(key, event) {
    opener = event?.currentTarget ?? null
    panel.value = key
}
function close() {
    panel.value = null
    nextTick(() => opener?.focus())
}
const panelTitle = computed(() => {
    const k = panel.value
    if (!k) return ''
    if (checkMeta(k)) return checkMeta(k).label
    return {
        flow: t('Waar loopt de mail', 'Where the mail goes'),
        checklist: t('Overname-checklist', 'Takeover checklist'),
        history: t('Historie', 'History'),
    }[k]
})
const panelSubtitle = computed(() => checkMeta(panel.value)?.title ?? props.scan.domain)

const adminNotice = ref(false)
const viaLabel = { mx: 'via MX', spf_include: 'via SPF', dkim: 'via DKIM' } // same in both languages
const liveMessage = computed(() =>
    isScanning.value
        ? ''
        : t(
              `Scan klaar: ${verdict.value.label}, score ${props.scan.score}`,
              `Scan done: ${verdict.value.label}, score ${props.scan.score}`,
          ),
)
</script>

<template>
    <AppLayout>
        <Head :title="`${t('Mailcheck', 'Mail check')} ${scan.domain}`" />
        <p class="sr-only" aria-live="polite">{{ liveMessage }}</p>

        <!-- ── Report: A4 scorecard ─────────────────────────────────── -->
        <div v-if="isReport" class="px-4 py-8 pb-32 print:p-0">
            <Scorecard :scan="scan" :back-href="href('pagina')" />
        </div>

        <!-- ── Dashboard ─────────────────────────────────────────────── -->
        <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 pb-36">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <!-- Verdict tile -->
                <section
                    class="ui-card relative overflow-hidden md:col-span-2 xl:row-span-2 p-5 sm:p-6 flex flex-col"
                    aria-labelledby="vb-verdict"
                >
                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <h1 class="text-xl font-bold tracking-tight text-gray-900 dark:text-white break-all">
                            {{ scan.domain }}
                        </h1>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ t('Gescand', 'Scanned') }} {{ formatDate(scan.scanned_at) }}
                            <template v-if="previous">
                                · {{ t('vorige scan', 'previous scan') }} {{ previous }}</template
                            >
                        </p>
                    </div>

                    <div class="flex-1 flex flex-col sm:flex-row sm:items-center gap-5 sm:gap-7 py-5">
                        <ScoreRing :score="scan.score" :size="144" :progress="isScanning ? progress : null" />
                        <div class="min-w-0">
                            <p
                                v-if="scan.is_parked && !isScanning"
                                class="inline-flex items-center gap-1.5 ui-chip mb-2 text-gray-600 dark:text-gray-300"
                            >
                                <MailX class="w-3.5 h-3.5" aria-hidden="true" />
                                {{ t('Domein mailt niet', 'Domain does not send mail') }}
                            </p>
                            <p
                                id="vb-verdict"
                                :class="[
                                    'text-3xl sm:text-4xl font-bold tracking-tight leading-[1.05]',
                                    isScanning ? 'text-gray-400 dark:text-gray-500' : vTone.text,
                                ]"
                            >
                                {{ isScanning ? t('Scannen…', 'Scanning…') : verdict.label }}
                            </p>
                            <p class="mt-3 text-[15px] leading-relaxed text-gray-700 dark:text-gray-300 max-w-md">
                                {{
                                    isScanning
                                        ? t(
                                              `${Math.round(progress * 8)} van 8 controles klaar. De tegels vullen zich zodra een controle klaar is.`,
                                              `${Math.round(progress * 8)} of 8 checks done. The tiles fill in as each check finishes.`,
                                          )
                                        : scan.verdict_sentence
                                }}
                            </p>
                            <ul
                                :class="['mt-4 flex flex-wrap gap-1.5 transition-opacity', isScanning && 'opacity-0']"
                                :aria-label="t('Aantal bevindingen', 'Number of findings')"
                            >
                                <li
                                    v-for="c in counts"
                                    :key="c.key"
                                    :class="[
                                        'inline-flex items-center gap-1.5 rounded-lg border px-2 py-1 text-xs',
                                        c.n ? [c.tone.bg, c.tone.border, c.tone.text] : 'border-hairline text-gray-400',
                                    ]"
                                >
                                    <span
                                        :class="[
                                            'w-1.5 h-1.5 rounded-full',
                                            c.n ? c.tone.dot : 'bg-gray-300 dark:bg-gray-600',
                                        ]"
                                    />
                                    <span class="font-semibold tabular-nums">{{ c.n }}</span> {{ c.label }}
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="pb-5">
                        <p class="flex items-baseline justify-between gap-3 mb-2">
                            <span class="ui-section-title">{{ t('Per onderdeel', 'Per check') }}</span>
                            <span v-if="!isScanning" class="text-xs text-gray-500 dark:text-gray-400">
                                <strong class="text-gray-900 dark:text-white tabular-nums">{{ onTarget }}</strong>
                                {{ t('van', 'of') }} {{ overview.filter((o) => !o.na).length }}
                                {{ t('op doel', 'on target') }}
                            </span>
                        </p>
                        <ul class="grid grid-cols-2 sm:grid-cols-4 gap-1.5">
                            <li v-for="o in overview" :key="o.key">
                                <button
                                    type="button"
                                    :title="scanning(o.key) ? undefined : scan.checks[o.key].summary"
                                    class="w-full flex items-center gap-1.5 rounded-lg border border-hairline px-2.5 py-1.5 text-xs font-semibold text-gray-800 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-800/60 transition-colors"
                                    @click="open(o.key, $event)"
                                >
                                    <LoaderCircle
                                        v-if="scanning(o.key)"
                                        class="w-3.5 h-3.5 shrink-0 animate-spin text-gray-400"
                                        aria-hidden="true"
                                    />
                                    <component
                                        :is="icons[o.na ? 'CircleDashed' : o.meta.icon]"
                                        v-else
                                        :class="['w-3.5 h-3.5 shrink-0', o.na ? 'text-gray-400' : o.tone.text]"
                                        aria-hidden="true"
                                    />
                                    {{ o.label }}
                                    <span class="sr-only"
                                        >:
                                        {{
                                            scanning(o.key)
                                                ? t('wordt gescand', 'scanning')
                                                : o.na
                                                  ? t('niet van toepassing', 'not applicable')
                                                  : o.meta.label
                                        }}</span
                                    >
                                </button>
                            </li>
                        </ul>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-4 border-t border-hairline">
                        <button
                            type="button"
                            class="ui-btn ui-btn-secondary ui-btn-sm"
                            :disabled="isScanning"
                            @click="rescan"
                        >
                            <RotateCw :class="['w-3.5 h-3.5', isScanning && 'animate-spin']" aria-hidden="true" />
                            {{ t('Opnieuw scannen', 'Scan again') }}
                        </button>
                        <Link :href="href('rapport')" class="ui-btn ui-btn-primary ui-btn-sm">
                            <FileText class="w-3.5 h-3.5" aria-hidden="true" />
                            {{ t('Scorekaart (A4)', 'Scorecard (A4)') }}
                        </Link>
                        <ShareImageButton :scan="scan" :disabled="isScanning" class="ui-btn-sm print:hidden" />
                    </div>

                    <div
                        v-if="isScanning"
                        class="absolute inset-x-0 bottom-0 h-1 bg-indigo-500 origin-left transition-transform duration-300"
                        :style="{ transform: `scaleX(${progress})` }"
                    />
                </section>

                <!-- Protocol tiles -->
                <ProtocolTile
                    v-for="c in checks"
                    :key="c.key"
                    :scan="scan"
                    :check-key="c.key"
                    :scanning="scanning(c.key)"
                    @open="open"
                />

                <!-- Where the mail goes / who sends -->
                <article
                    class="ui-card relative md:col-span-2 p-5 hover:shadow-card-hover hover:border-gray-300 dark:hover:border-gray-700 transition-[box-shadow,border-color] has-[button.vb-stretch:focus-visible]:ring-2 has-[button.vb-stretch:focus-visible]:ring-indigo-500"
                >
                    <h2 class="flex items-center gap-2 text-sm font-bold tracking-tight text-gray-900 dark:text-white">
                        <Route class="w-4 h-4 text-gray-400" aria-hidden="true" />
                        <button
                            type="button"
                            class="vb-stretch text-left after:absolute after:inset-0 after:rounded-2xl after:content-[''] focus-visible:outline-none"
                            @click="open('flow', $event)"
                        >
                            {{ t('Waar loopt de mail', 'Where the mail goes') }}
                        </button>
                    </h2>
                    <div
                        v-if="scanning('mx') || scanning('spf')"
                        class="mt-4 h-16 rounded-lg bg-gray-100 dark:bg-gray-800 animate-pulse"
                    />
                    <template v-else>
                        <dl class="vb-fill mt-4 grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                            <div>
                                <dt class="ui-section-title">{{ t('Mail', 'Email') }}</dt>
                                <dd class="mt-1 flex items-center gap-1.5 font-semibold text-gray-900 dark:text-white">
                                    <span
                                        v-if="scan.mail_provider.key !== 'none'"
                                        class="w-5 h-5 rounded-md flex items-center justify-center text-[8px] font-bold text-white shrink-0"
                                        :style="{ backgroundColor: serviceFor(scan.mail_provider.key).color }"
                                        aria-hidden="true"
                                        >{{ serviceFor(scan.mail_provider.key).initials }}</span
                                    >
                                    <span class="truncate">{{
                                        scan.mail_provider.key === 'none' ? t('Geen', 'None') : scan.mail_provider.name
                                    }}</span>
                                </dd>
                            </div>
                            <div>
                                <dt class="ui-section-title">DNS</dt>
                                <dd class="mt-1 font-semibold text-gray-900 dark:text-white">
                                    {{ scan.dns_provider.name }}
                                </dd>
                            </div>
                            <div>
                                <dt class="ui-section-title">DNSSEC</dt>
                                <dd class="mt-1 font-semibold text-gray-900 dark:text-white">
                                    {{ scan.checks.dnssec.enabled ? t('Aan', 'On') : t('Uit', 'Off') }}
                                </dd>
                            </div>
                            <div>
                                <dt class="ui-section-title">Registrar</dt>
                                <dd class="mt-1 font-semibold text-gray-900 dark:text-white truncate">
                                    {{ scan.registrar }}
                                </dd>
                            </div>
                        </dl>
                        <div class="vb-fill mt-4 pt-4 border-t border-hairline">
                            <p class="ui-section-title mb-2">
                                {{ t('Wie mailt namens dit domein', 'Who sends mail for this domain') }}
                            </p>
                            <ul v-if="scan.senders.length" class="flex flex-wrap items-center gap-1.5">
                                <li
                                    v-for="s in scan.senders"
                                    :key="s.include"
                                    :class="['ui-chip', !s.known && 'border-dashed']"
                                    :title="`${viaLabel[s.via]}: ${s.include}`"
                                >
                                    <span
                                        class="w-4 h-4 rounded flex items-center justify-center text-[7px] font-bold text-white"
                                        :style="{ backgroundColor: serviceFor(s.service_key).color }"
                                        aria-hidden="true"
                                        >{{ serviceFor(s.service_key).initials }}</span
                                    >
                                    <span :class="!s.known && 'font-mono'">{{ s.known ? s.name : s.include }}</span>
                                </li>
                                <li v-if="scan.senders.some((s) => !s.known)" class="relative z-10">
                                    <button
                                        type="button"
                                        class="text-xs font-medium text-indigo-700 dark:text-indigo-300 hover:underline"
                                        @click="adminNotice = !adminNotice"
                                    >
                                        {{ t('Toevoegen aan kennistabel', 'Add to the knowledge table') }}
                                    </button>
                                    <span class="ml-1 text-[10px] uppercase tracking-wide text-gray-400">admin</span>
                                </li>
                            </ul>
                            <p v-else class="text-sm text-gray-600 dark:text-gray-300">
                                {{ t('Niemand: SPF staat op', 'Nobody: SPF is set to') }}
                                <span class="font-mono">-all</span>.
                            </p>
                            <p v-if="adminNotice" class="relative z-10 mt-2 text-xs text-gray-500" role="status">
                                {{
                                    t(
                                        'Alleen beheerders kunnen een include aan de kennistabel koppelen (demo: geen actie).',
                                        'Only admins can link an include to the knowledge table (demo: no action).',
                                    )
                                }}
                            </p>
                        </div>
                    </template>
                </article>

                <!-- Checklist -->
                <article
                    class="ui-card relative p-5 flex flex-col hover:shadow-card-hover hover:border-gray-300 dark:hover:border-gray-700 transition-[box-shadow,border-color] has-[button:focus-visible]:ring-2 has-[button:focus-visible]:ring-indigo-500"
                >
                    <h2 class="flex items-center gap-2 text-sm font-bold tracking-tight text-gray-900 dark:text-white">
                        <ListChecks class="w-4 h-4 text-gray-400" aria-hidden="true" />
                        <button
                            type="button"
                            class="text-left after:absolute after:inset-0 after:rounded-2xl after:content-[''] focus-visible:outline-none"
                            @click="open('checklist', $event)"
                        >
                            {{ t('Overname-checklist', 'Takeover checklist') }}
                        </button>
                    </h2>
                    <div v-if="isScanning" class="mt-4 h-12 rounded-lg bg-gray-100 dark:bg-gray-800 animate-pulse" />
                    <div v-else class="vb-fill mt-4 flex-1 flex flex-col">
                        <p class="flex items-baseline gap-1.5">
                            <span
                                class="text-3xl font-bold tracking-tight tabular-nums text-gray-900 dark:text-white"
                                >{{ doneCount }}</span
                            >
                            <span class="text-sm text-gray-500">{{
                                t(`van ${checklist.length} gedaan`, `of ${checklist.length} done`)
                            }}</span>
                        </p>
                        <div
                            class="mt-2 h-2 rounded-full bg-gray-100 dark:bg-gray-800 overflow-hidden"
                            role="progressbar"
                            :aria-valuenow="doneCount"
                            :aria-valuemax="checklist.length"
                            aria-label="Checklist"
                        >
                            <div
                                class="h-full rounded-full bg-emerald-500 transition-[width] duration-300"
                                :style="{ width: `${(doneCount / checklist.length) * 100}%` }"
                            />
                        </div>
                        <p class="mt-auto pt-3 text-xs text-gray-600 dark:text-gray-300 line-clamp-2">
                            <template v-if="nextItem"
                                ><span class="text-gray-500">{{ t('Volgende:', 'Next:') }}</span>
                                {{ nextItem.label }}</template
                            >
                            <template v-else>{{ t('Alles afgevinkt.', 'All ticked off.') }}</template>
                        </p>
                    </div>
                </article>

                <!-- History -->
                <article
                    class="ui-card relative p-5 flex flex-col hover:shadow-card-hover hover:border-gray-300 dark:hover:border-gray-700 transition-[box-shadow,border-color] has-[button:focus-visible]:ring-2 has-[button:focus-visible]:ring-indigo-500"
                >
                    <h2 class="flex items-center gap-2 text-sm font-bold tracking-tight text-gray-900 dark:text-white">
                        <History class="w-4 h-4 text-gray-400" aria-hidden="true" />
                        <button
                            type="button"
                            class="text-left after:absolute after:inset-0 after:rounded-2xl after:content-[''] focus-visible:outline-none"
                            @click="open('history', $event)"
                        >
                            {{ t('Historie', 'History') }}
                        </button>
                    </h2>
                    <div v-if="isScanning" class="mt-4 h-12 rounded-lg bg-gray-100 dark:bg-gray-800 animate-pulse" />
                    <div v-else class="vb-fill mt-3 flex-1 flex flex-col">
                        <Sparkline v-if="history.length > 1" :scores="history.map((s) => s.score)" />
                        <p v-else class="text-sm text-gray-600 dark:text-gray-300">
                            {{
                                t(
                                    'Dit is de eerste scan. Na de volgende scan ziet u hier het verloop.',
                                    'This is the first scan. After the next one you will see the trend here.',
                                )
                            }}
                        </p>
                        <p class="mt-auto pt-2 text-xs text-gray-600 dark:text-gray-300">
                            {{ history.length }} {{ history.length === 1 ? 'scan' : 'scans' }}
                            <template v-if="delta !== null">
                                ·
                                <span
                                    :class="[
                                        'font-semibold',
                                        delta >= 0
                                            ? 'text-emerald-700 dark:text-emerald-300'
                                            : 'text-red-700 dark:text-red-300',
                                    ]"
                                    >{{ delta >= 0 ? '+' : '' }}{{ formatScore(delta) }}</span
                                >
                                {{ t('sinds de eerste', 'since the first') }}
                            </template>
                        </p>
                    </div>
                </article>
            </div>

            <!-- What needs to happen -->
            <section class="ui-card mt-6 overflow-hidden" aria-labelledby="vb-todo">
                <header class="flex flex-wrap items-center gap-3 px-5 py-3.5 ui-card-header">
                    <h2 id="vb-todo" class="text-sm font-bold tracking-tight text-gray-900 dark:text-white">
                        {{ t('Wat moet er gebeuren', 'What needs to happen') }}
                    </h2>
                    <span class="text-xs text-gray-500">{{ t('op volgorde van ernst', 'most serious first') }}</span>
                    <label
                        v-if="scan.minor_count"
                        class="ml-auto inline-flex items-center gap-2 text-xs font-medium text-gray-700 dark:text-gray-300 cursor-pointer"
                    >
                        <input v-model="showMinor" type="checkbox" class="w-4 h-4 accent-indigo-600" />
                        {{ t('Toon ook kleine punten', 'Also show minor points') }} ({{ scan.minor_count }})
                    </label>
                </header>
                <div v-if="isScanning" class="p-5 space-y-3 animate-pulse" aria-hidden="true">
                    <div v-for="i in 3" :key="i" class="h-5 rounded bg-gray-100 dark:bg-gray-800" />
                </div>
                <ol v-else-if="todo.length" class="divide-y divide-hairline">
                    <li v-for="f in todo" :key="f.id">
                        <button
                            type="button"
                            :class="[
                                'w-full flex items-center gap-3 px-5 py-3 text-left border-l-4 hover:bg-gray-50 dark:hover:bg-gray-800/40 transition-colors focus-visible:outline-none focus-visible:bg-indigo-50 dark:focus-visible:bg-indigo-950/30',
                                toneClasses(severityMeta(f.severity).tone).edge,
                            ]"
                            @click="open(f.check, $event)"
                        >
                            <component
                                :is="icons[severityMeta(f.severity).icon]"
                                :class="['w-4 h-4 shrink-0', toneClasses(severityMeta(f.severity).tone).text]"
                                aria-hidden="true"
                            />
                            <span
                                :class="[
                                    'hidden sm:inline w-24 shrink-0 text-xs font-semibold',
                                    toneClasses(severityMeta(f.severity).tone).text,
                                ]"
                                >{{ severityMeta(f.severity).label }}</span
                            >
                            <span class="sr-only sm:hidden">{{ severityMeta(f.severity).label }}: </span>
                            <span class="flex-1 min-w-0 text-sm text-gray-900 dark:text-white">
                                {{ f.title }}
                                <span v-if="f.is_minor" class="text-xs text-gray-500">
                                    · {{ t('klein punt', 'minor') }}</span
                                >
                            </span>
                            <span class="ui-chip py-0.5 shrink-0">{{ checkMeta(f.check).label }}</span>
                            <ChevronRight class="w-4 h-4 text-gray-400 shrink-0" aria-hidden="true" />
                        </button>
                    </li>
                </ol>
                <p v-else class="px-5 py-4 text-sm text-gray-600 dark:text-gray-300">
                    {{ t('Niets te doen: alles staat goed.', 'Nothing to do: everything is in order.') }}
                </p>
                <p v-if="!isScanning" class="px-5 py-2.5 border-t border-hairline text-xs text-gray-500">
                    {{
                        t(
                            `${scan.counts.ok} ${scan.counts.ok === 1 ? 'punt' : 'punten'} in orde · klik op een regel of tegel voor de records en de uitleg.`,
                            `${scan.counts.ok} ${scan.counts.ok === 1 ? 'point' : 'points'} OK · click a row or tile for the records and the explanation.`,
                        )
                    }}
                </p>
            </section>
        </div>

        <!-- Slide-over -->
        <SlideOver :open="!!panel" :title="panelTitle" :subtitle="panelSubtitle" @close="close">
            <template v-if="checkMeta(panel)" #status>
                <StatusTag :status="scan.checks[panel].status" :na="notApplicable(scan, panel)" class="mt-1" />
            </template>

            <ProtocolDetail v-if="checkMeta(panel)" :key="panel" :scan="scan" :check-key="panel" />

            <template v-else-if="panel === 'flow'">
                <section class="ui-card divide-y divide-hairline text-sm">
                    <div class="flex gap-3 px-4 py-2.5">
                        <span class="w-24 text-gray-500">{{ t('Mail', 'Email') }}</span>
                        <span class="font-semibold text-gray-900 dark:text-white">{{ scan.mail_provider.name }}</span>
                    </div>
                    <div class="flex gap-3 px-4 py-2.5">
                        <span class="w-24 text-gray-500">DNS</span>
                        <span class="font-semibold text-gray-900 dark:text-white">{{ scan.dns_provider.name }}</span>
                    </div>
                    <div class="flex gap-3 px-4 py-2.5">
                        <span class="w-24 text-gray-500">DNSSEC</span>
                        <span class="font-semibold text-gray-900 dark:text-white">{{
                            scan.checks.dnssec.enabled ? t('Aan', 'On') : t('Uit', 'Off')
                        }}</span>
                    </div>
                    <div class="flex gap-3 px-4 py-2.5">
                        <span class="w-24 text-gray-500">Registrar</span>
                        <span class="font-semibold text-gray-900 dark:text-white">{{ scan.registrar }}</span>
                    </div>
                </section>
                <section>
                    <h3 class="ui-section-title mb-2">
                        {{ t('Wie mailt namens dit domein', 'Who sends mail for this domain') }}
                    </h3>
                    <ul v-if="scan.senders.length" class="ui-card divide-y divide-hairline">
                        <li v-for="s in scan.senders" :key="s.include" class="flex items-center gap-3 px-4 py-2.5">
                            <span
                                :class="[
                                    'w-8 h-8 rounded-lg flex items-center justify-center text-[10px] font-bold text-white shrink-0',
                                ]"
                                :style="{ backgroundColor: serviceFor(s.service_key).color }"
                                aria-hidden="true"
                                >{{ serviceFor(s.service_key).initials }}</span
                            >
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                    {{ s.known ? s.name : t('Onbekende dienst', 'Unknown service') }}
                                </p>
                                <p class="text-xs font-mono text-gray-500 break-all">include:{{ s.include }}</p>
                            </div>
                            <span class="ui-chip py-0.5 shrink-0">{{ viaLabel[s.via] }}</span>
                        </li>
                    </ul>
                    <p v-else class="ui-panel-muted px-3 py-2.5 text-sm text-gray-600 dark:text-gray-300">
                        {{
                            t(
                                'Niemand: dit domein mailt niet en SPF staat op',
                                'Nobody: this domain does not send mail and SPF is set to',
                            )
                        }}
                        <span class="font-mono">-all</span>.
                    </p>
                    <p v-if="scan.senders.some((s) => !s.known)" class="ui-help mt-2">
                        {{
                            t(
                                'Een onbekende include kan een beheerder koppelen aan een dienst in de kennistabel.',
                                'An admin can link an unknown include to a service in the knowledge table.',
                            )
                        }}
                    </p>
                </section>
            </template>

            <template v-else-if="panel === 'checklist'">
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    {{
                        t(
                            'Samengesteld uit de mailprovider, de diensten en de bevindingen. Afvinken wordt bij de scan opgeslagen (demo: alleen in deze sessie).',
                            'Built from the mail provider, the services and the findings. Ticks are saved with the scan (demo: this session only).',
                        )
                    }}
                </p>
                <ul class="ui-card divide-y divide-hairline">
                    <li v-for="item in checklist" :key="item.id">
                        <label
                            class="flex items-start gap-3 px-4 py-3 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                        >
                            <input v-model="item.done" type="checkbox" class="w-4 h-4 mt-0.5 accent-emerald-600" />
                            <span
                                :class="[
                                    'text-sm',
                                    item.done ? 'text-gray-500 line-through' : 'text-gray-900 dark:text-white',
                                ]"
                                >{{ item.label }}</span
                            >
                        </label>
                    </li>
                </ul>
            </template>

            <HistoryPanel v-else-if="panel === 'history'" :history="history" />
        </SlideOver>

        <DemoSwitcher
            :variant="variant"
            :scenario="scenario"
            :view="view"
            :variants="variants"
            :scenarios="scenarios"
        />
    </AppLayout>
</template>
