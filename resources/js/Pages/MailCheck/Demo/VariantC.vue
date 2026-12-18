<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { FileText, History, ListChecks, MailX, RotateCw, ShieldCheck, ShieldOff } from '@lucide/vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import DemoSwitcher from '@/Components/MailCheck/DemoSwitcher.vue'
import { useDemoScan } from '@/composables/useDemoScan'
import { setMailCheckLocale, t } from '@/composables/useMailCheckI18n'
import {
    checks,
    formatScanDate,
    icons,
    serviceFor,
    statusMeta,
    toneClasses,
    verdictMeta,
} from '@/composables/useMailCheckMeta'
import ScoreRing from '@/Components/MailCheck/VariantC/ScoreRing.vue'
import StatusBadge from '@/Components/MailCheck/VariantC/StatusBadge.vue'
import FindingRow from '@/Components/MailCheck/VariantC/FindingRow.vue'
import ProtocolDetails from '@/Components/MailCheck/VariantC/ProtocolDetails.vue'
import HistoryPanel from '@/Components/MailCheck/VariantC/HistoryPanel.vue'
import Report from '@/Components/MailCheck/VariantC/Report.vue'
import ShareImageButton from '@/Components/MailCheck/ShareImageButton.vue'

// Variant C, "Werkbank": dense two-pane screen for the ICT team doing a takeover,
// next to a deliberately plain A4 client report (view=rapport).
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
watch(() => props.lang, setMailCheckLocale)

const isReport = computed(() => props.view === 'rapport')
const href = (view) => route('mail-check.demo', { variant: props.variant, scenario: props.scenario, view })

const { state, progress, isScanning, rescan } = useDemoScan(() => props.scan, { autoStart: !isReport.value })
const scanning = (key) => state[key] === 'scanning'

const verdict = computed(() => verdictMeta(props.scan.verdict))
const vTone = computed(() => toneClasses(verdict.value.tone))
const previous = computed(() => {
    const h = props.history
    if (h.length < 2) return null
    const days = Math.round((new Date(props.scan.scanned_at) - new Date(h[h.length - 2].scanned_at)) / 86400000)
    return days === 0
        ? t('vandaag', 'today')
        : days === 1
          ? t('gisteren', 'yesterday')
          : t(`${days} dagen geleden`, `${days} days ago`)
})
const counts = computed(() =>
    [
        { key: 'critical', n: props.scan.counts.critical, label: t('kritiek', 'critical'), tone: 'red' },
        { key: 'warning', n: props.scan.counts.warning, label: t('aandacht', 'attention'), tone: 'amber' },
        { key: 'info', n: props.scan.counts.info, label: 'info', tone: 'sky' },
        { key: 'ok', n: props.scan.counts.ok, label: 'ok', tone: 'emerald' },
    ].map((c) => ({ ...c, cls: toneClasses(c.tone) })),
)

// ── Findings per protocol ──
const showMinor = ref(false)
const findingsFor = (key) => props.scan.findings.filter((f) => f.check === key && (showMinor.value || !f.is_minor))
const hiddenMinor = (key) =>
    showMinor.value ? 0 : props.scan.findings.filter((f) => f.check === key && f.is_minor).length
const notApplicable = (key) => props.scan.is_parked && props.scan.checks[key].status === 'not_set'

// ── Where the mail goes / who sends ──
const mail = computed(() => props.scan.mail_provider)
const viaLabel = { mx: 'MX', spf_include: 'SPF', dkim: 'DKIM' }

// ── Checklist (client-side only in the demo) ──
const checklist = ref([])
watch(
    () => props.scan.domain,
    () => (checklist.value = props.scan.checklist.map((c) => ({ ...c }))),
    { immediate: true },
)
const doneCount = computed(() => checklist.value.filter((c) => c.done).length)

// ── Scroll-spy for the rail ──
const navIds = [...checks.map((c) => c.key), 'checklist', 'historie']
const active = ref('spf')
function onScroll() {
    let current = navIds[0]
    for (const id of navIds) {
        const el = document.getElementById(`vc-${id}`)
        if (el && el.getBoundingClientRect().top <= 150) current = id
    }
    active.value = current
}
onMounted(() => {
    window.addEventListener('scroll', onScroll, { passive: true })
    onScroll()
})
onUnmounted(() => window.removeEventListener('scroll', onScroll))

const adminNotice = ref('')
</script>

<template>
    <AppLayout>
        <Head :title="`${t('Mailpaspoort', 'Mail passport')} ${scan.domain}`" />

        <!-- ── Client report ─────────────────────────────────────────── -->
        <div v-if="isReport" class="px-4 py-8 pb-32 print:p-0">
            <Report :scan="scan" :back-href="href('pagina')" />
        </div>

        <!-- ── Workbench ─────────────────────────────────────────────── -->
        <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 pb-32">
            <!-- Verdict bar -->
            <header class="ui-card relative overflow-hidden px-4 py-3.5 sm:px-5">
                <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                    <ScoreRing :score="scan.score" :size="60" :progress="isScanning ? progress : null" />
                    <div class="min-w-0 flex-1 basis-[420px]">
                        <p class="flex flex-wrap items-baseline gap-x-2 text-xs text-gray-500 dark:text-gray-400">
                            <span class="font-mono font-semibold text-gray-900 dark:text-white text-[13px]">{{
                                scan.domain
                            }}</span>
                            <span>
                                {{ t('Gescand', 'Scanned') }} {{ formatScanDate(scan.scanned_at) }}
                                <template v-if="previous">
                                    · {{ t('vorige scan', 'previous scan') }} {{ previous }}</template
                                >
                            </span>
                        </p>
                        <h1
                            :class="[
                                'font-bold tracking-tight text-2xl leading-tight mt-0.5',
                                isScanning ? 'text-gray-400 dark:text-gray-500' : vTone.text,
                            ]"
                        >
                            {{ isScanning ? t('Scannen…', 'Scanning…') : verdict.label }}
                        </h1>
                        <p class="text-[13px] text-gray-700 dark:text-gray-300 leading-5">
                            {{
                                isScanning
                                    ? t(
                                          `${Math.round(progress * 8)} van 8 controles klaar`,
                                          `${Math.round(progress * 8)} of 8 checks done`,
                                      )
                                    : scan.verdict_sentence
                            }}
                        </p>
                    </div>
                    <ul
                        :class="['flex flex-wrap gap-1.5 transition-opacity', isScanning && 'opacity-30']"
                        :aria-label="t('Aantal bevindingen', 'Number of findings')"
                    >
                        <li
                            v-for="c in counts"
                            :key="c.key"
                            :class="[
                                'inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-xs',
                                c.n ? [c.cls.bg, c.cls.border, c.cls.text] : 'border-hairline text-gray-400',
                            ]"
                        >
                            <span
                                :class="['w-1.5 h-1.5 rounded-full', c.n ? c.cls.dot : 'bg-gray-300 dark:bg-gray-600']"
                            />
                            <span class="font-semibold tabular-nums">{{ c.n }}</span> {{ c.label }}
                        </li>
                    </ul>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="ui-btn ui-btn-secondary ui-btn-sm"
                            :disabled="isScanning"
                            @click="rescan"
                        >
                            <RotateCw :class="['w-3.5 h-3.5', isScanning && 'animate-spin']" />
                            {{ t('Opnieuw scannen', 'Scan again') }}
                        </button>
                        <ShareImageButton :scan="scan" :disabled="isScanning" class="ui-btn-sm" />
                        <Link :href="href('rapport')" class="ui-btn ui-btn-primary ui-btn-sm">
                            <FileText class="w-3.5 h-3.5" />
                            {{ t('Klantrapport', 'Client report') }}
                        </Link>
                    </div>
                </div>
                <div
                    v-if="isScanning"
                    class="absolute inset-x-0 bottom-0 h-0.5 bg-indigo-500 origin-left transition-transform duration-300"
                    :style="{ transform: `scaleX(${progress})` }"
                />
            </header>

            <!-- Protocol strip, mobile -->
            <nav
                class="lg:hidden sticky top-14 z-30 -mx-4 sm:-mx-6 px-4 sm:px-6 py-2 mt-3 bg-canvas/90 backdrop-blur-md border-b border-hairline flex gap-1.5 overflow-x-auto"
                :aria-label="t('Protocollen', 'Protocols')"
            >
                <a
                    v-for="c in checks"
                    :key="c.key"
                    :href="`#vc-${c.key}`"
                    :title="scan.checks[c.key].summary"
                    :aria-current="active === c.key ? 'location' : undefined"
                    :class="[
                        'shrink-0 inline-flex items-center gap-1.5 rounded-lg border px-2 py-1 text-xs font-semibold',
                        active === c.key
                            ? 'border-indigo-300 dark:border-indigo-700 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-800 dark:text-indigo-200'
                            : 'border-hairline bg-surface text-gray-800 dark:text-gray-200',
                    ]"
                >
                    <StatusBadge :status="scan.checks[c.key].status" :scanning="scanning(c.key)" compact />
                    {{ c.label }}
                    <span class="sr-only">: {{ statusMeta(scan.checks[c.key].status).label }}</span>
                </a>
            </nav>

            <div class="mt-4 lg:grid lg:grid-cols-[270px_minmax(0,1fr)] lg:gap-6 lg:items-start">
                <!-- Rail -->
                <aside class="hidden lg:block sticky top-20">
                    <nav class="ui-card p-1.5" :aria-label="t('Protocollen', 'Protocols')">
                        <p class="ui-section-title px-2.5 pt-1.5 pb-1">{{ t('Protocollen', 'Protocols') }}</p>
                        <a
                            v-for="c in checks"
                            :key="c.key"
                            :href="`#vc-${c.key}`"
                            :title="scan.checks[c.key].summary"
                            :aria-current="active === c.key ? 'location' : undefined"
                            :class="[
                                'flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-[13px] transition-colors',
                                active === c.key
                                    ? 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-800 dark:text-indigo-200'
                                    : 'text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800',
                            ]"
                        >
                            <component
                                :is="icons[c.icon]"
                                class="w-3.5 h-3.5 text-gray-400 shrink-0"
                                aria-hidden="true"
                            />
                            <span class="font-semibold whitespace-nowrap">{{ c.label }}</span>
                            <StatusBadge
                                class="ml-auto"
                                :status="scan.checks[c.key].status"
                                :scanning="scanning(c.key)"
                            />
                        </a>
                        <div class="border-t border-hairline mt-1.5 pt-1.5">
                            <a
                                v-for="item in [
                                    {
                                        id: 'checklist',
                                        label: t('Overname-checklist', 'Takeover checklist'),
                                        icon: ListChecks,
                                        meta: `${doneCount}/${checklist.length}`,
                                    },
                                    {
                                        id: 'historie',
                                        label: t('Historie', 'History'),
                                        icon: History,
                                        meta: t(`${history.length} scans`, `${history.length} scans`),
                                    },
                                ]"
                                :key="item.id"
                                :href="`#vc-${item.id}`"
                                :aria-current="active === item.id ? 'location' : undefined"
                                :class="[
                                    'flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-[13px] transition-colors',
                                    active === item.id
                                        ? 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-800 dark:text-indigo-200'
                                        : 'text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800',
                                ]"
                            >
                                <component :is="item.icon" class="w-3.5 h-3.5 text-gray-400" aria-hidden="true" />
                                {{ item.label }}
                                <span class="ml-auto text-[11px] tabular-nums text-gray-500">{{ item.meta }}</span>
                            </a>
                        </div>
                    </nav>
                </aside>

                <!-- Main pane -->
                <div class="space-y-4 min-w-0">
                    <!-- Mail route and senders -->
                    <section
                        class="ui-card grid md:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] md:divide-x divide-hairline"
                    >
                        <div class="px-4 py-3">
                            <h2 class="ui-section-title mb-2">{{ t('Waar loopt de mail', 'Where the mail goes') }}</h2>
                            <dl class="grid grid-cols-[72px_minmax(0,1fr)] gap-y-1.5 text-[13px] items-center">
                                <dt class="text-gray-500 text-xs">{{ t('Mail', 'Mail') }}</dt>
                                <dd class="flex items-center gap-1.5 min-w-0">
                                    <template v-if="mail.key === 'none'">
                                        <MailX class="w-4 h-4 text-gray-400" aria-hidden="true" />
                                        <span class="text-gray-700 dark:text-gray-300">{{ mail.name }}</span>
                                    </template>
                                    <template v-else>
                                        <span
                                            class="inline-flex items-center justify-center min-w-5 h-5 px-0.5 rounded text-[8px] font-bold text-white"
                                            :style="{ background: serviceFor(mail.key).color }"
                                            aria-hidden="true"
                                            >{{ serviceFor(mail.key).initials }}</span
                                        >
                                        <span class="font-medium text-gray-900 dark:text-white">{{ mail.name }}</span>
                                    </template>
                                </dd>
                                <dt class="text-gray-500 text-xs">DNS</dt>
                                <dd class="flex items-center gap-1.5">
                                    <span
                                        class="inline-flex items-center justify-center min-w-5 h-5 px-0.5 rounded text-[8px] font-bold text-white"
                                        :style="{ background: serviceFor(scan.dns_provider.key).color }"
                                        aria-hidden="true"
                                        >{{ serviceFor(scan.dns_provider.key).initials }}</span
                                    >
                                    <span class="font-medium text-gray-900 dark:text-white">{{
                                        scan.dns_provider.name
                                    }}</span>
                                    <span class="font-mono text-[11px] text-gray-500 truncate">{{
                                        scan.checks.dnssec.nameservers?.[0]
                                    }}</span>
                                </dd>
                                <dt class="text-gray-500 text-xs">DNSSEC</dt>
                                <dd class="flex items-center gap-1.5">
                                    <ShieldCheck
                                        v-if="scan.checks.dnssec.enabled"
                                        class="w-4 h-4 text-emerald-600"
                                        aria-hidden="true"
                                    />
                                    <ShieldOff v-else class="w-4 h-4 text-amber-600" aria-hidden="true" />
                                    {{ scan.checks.dnssec.enabled ? t('Aan', 'On') : t('Uit', 'Off') }}
                                </dd>
                                <dt class="text-gray-500 text-xs">Registrar</dt>
                                <dd class="text-gray-900 dark:text-white">{{ scan.registrar }}</dd>
                            </dl>
                        </div>
                        <div class="px-4 py-3 border-t md:border-t-0 border-hairline">
                            <h2 class="ui-section-title mb-2">
                                {{ t('Wie mailt namens dit domein', 'Who sends mail for this domain') }}
                            </h2>
                            <ul v-if="scan.senders.length" class="flex flex-wrap gap-1.5">
                                <li
                                    v-for="s in scan.senders"
                                    :key="s.include"
                                    class="flex flex-wrap items-center gap-1.5"
                                >
                                    <span
                                        :class="['ui-chip', !s.known && 'border-dashed']"
                                        :title="`include:${s.include}`"
                                    >
                                        <span
                                            class="inline-flex items-center justify-center min-w-5 h-5 px-0.5 rounded text-[8px] font-bold text-white"
                                            :style="{ background: serviceFor(s.service_key).color }"
                                            aria-hidden="true"
                                            >{{ serviceFor(s.service_key).initials }}</span
                                        >
                                        <span :class="!s.known && 'font-mono'">{{
                                            s.known ? s.name : `include:${s.include}`
                                        }}</span>
                                        <span class="text-[10px] text-gray-500 font-normal">{{
                                            viaLabel[s.via] ?? s.via
                                        }}</span>
                                    </span>
                                    <button
                                        v-if="!s.known"
                                        type="button"
                                        class="text-[11px] text-indigo-600 dark:text-indigo-400 hover:underline"
                                        @click="
                                            adminNotice = t(
                                                `Demo: hier voegt een beheerder ${s.include} toe aan de kennistabel.`,
                                                `Demo: this is where an admin adds ${s.include} to the knowledge table.`,
                                            )
                                        "
                                    >
                                        {{ t('toevoegen aan kennistabel', 'add to knowledge table') }}
                                        <span
                                            class="ml-0.5 rounded bg-gray-100 dark:bg-gray-800 px-1 text-[9px] font-semibold uppercase text-gray-500"
                                            >admin</span
                                        >
                                    </button>
                                </li>
                            </ul>
                            <p v-else class="text-[13px] text-gray-600 dark:text-gray-400">
                                {{
                                    t('Niemand: SPF staat geen enkele afzender toe.', 'Nobody: SPF allows no senders.')
                                }}
                            </p>
                            <p class="ui-help mt-2" aria-live="polite">
                                {{
                                    adminNotice ||
                                    t(
                                        'Afgeleid uit MX, SPF-includes en gevonden DKIM-selectors.',
                                        'Derived from MX, SPF includes and the DKIM selectors found.',
                                    )
                                }}
                            </p>
                        </div>
                    </section>

                    <!-- Toolbar -->
                    <div class="flex flex-wrap items-center gap-3 px-1">
                        <h2 class="ui-section-title">
                            {{ t('Protocollen en bevindingen', 'Protocols and findings') }}
                        </h2>
                        <button
                            v-if="scan.minor_count"
                            type="button"
                            role="switch"
                            :aria-checked="showMinor"
                            class="ml-auto inline-flex items-center gap-2 text-xs text-gray-700 dark:text-gray-300"
                            @click="showMinor = !showMinor"
                        >
                            <span
                                :class="[
                                    'relative w-7 h-4 rounded-full transition-colors',
                                    showMinor ? 'bg-indigo-600' : 'bg-gray-300 dark:bg-gray-700',
                                ]"
                            >
                                <span
                                    :class="[
                                        'absolute top-0.5 left-0.5 w-3 h-3 rounded-full bg-white shadow transition-transform',
                                        showMinor && 'translate-x-3',
                                    ]"
                                />
                            </span>
                            {{ t('Toon ook kleine punten', 'Also show minor points') }} ({{ scan.minor_count }})
                        </button>
                    </div>

                    <!-- One section per protocol -->
                    <section
                        v-for="c in checks"
                        :id="`vc-${c.key}`"
                        :key="c.key"
                        class="ui-card overflow-hidden scroll-mt-32 lg:scroll-mt-20"
                        :aria-labelledby="`vc-${c.key}-h`"
                    >
                        <header class="ui-card-header flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5">
                            <component :is="icons[c.icon]" class="w-4 h-4 text-gray-400" aria-hidden="true" />
                            <h2 :id="`vc-${c.key}-h`" class="text-sm font-semibold text-gray-900 dark:text-white">
                                {{ c.label }}
                            </h2>
                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ c.title }}</span>
                            <span class="ml-auto flex items-center gap-2">
                                <span
                                    v-if="!scanning(c.key) && scan.checks[c.key].weight"
                                    class="font-mono text-[11px] tabular-nums text-gray-500"
                                >
                                    <template v-if="scan.checks[c.key].status === 'error'">{{
                                        t('telt niet mee', 'not counted')
                                    }}</template>
                                    <template v-else
                                        >{{ scan.checks[c.key].points }}/{{ scan.checks[c.key].weight }}
                                        {{ t('pt', 'pts') }}</template
                                    >
                                </span>
                                <StatusBadge :status="scan.checks[c.key].status" :scanning="scanning(c.key)" />
                            </span>
                        </header>

                        <div v-if="scanning(c.key)" class="px-4 py-4 space-y-2" aria-busy="true">
                            <div class="h-3 w-2/3 rounded bg-gray-100 dark:bg-gray-800 animate-pulse" />
                            <div class="h-3 w-1/2 rounded bg-gray-100 dark:bg-gray-800 animate-pulse" />
                            <span class="sr-only">{{
                                t(`${c.label} wordt gecontroleerd`, `Checking ${c.label}`)
                            }}</span>
                        </div>
                        <div v-else-if="notApplicable(c.key)" class="px-4 py-2.5 text-[13px] text-gray-500">
                            {{ scan.checks[c.key].summary }}
                        </div>
                        <div v-else class="px-4 py-3 space-y-3">
                            <p class="text-[13px] text-gray-800 dark:text-gray-200">{{ scan.checks[c.key].summary }}</p>
                            <div v-if="findingsFor(c.key).length || hiddenMinor(c.key)" class="space-y-1.5">
                                <FindingRow v-for="f in findingsFor(c.key)" :key="f.id" :finding="f" />
                                <button
                                    v-if="hiddenMinor(c.key)"
                                    type="button"
                                    class="text-xs text-gray-500 hover:text-gray-800 dark:hover:text-gray-200 px-3"
                                    @click="showMinor = true"
                                >
                                    {{
                                        t(
                                            `+ ${hiddenMinor(c.key)} klein punt${hiddenMinor(c.key) === 1 ? '' : 'en'} verborgen`,
                                            `+ ${hiddenMinor(c.key)} minor point${hiddenMinor(c.key) === 1 ? '' : 's'} hidden`,
                                        )
                                    }}
                                </button>
                            </div>
                            <ProtocolDetails :check-key="c.key" :check="scan.checks[c.key]" :domain="scan.domain" />
                        </div>
                    </section>

                    <!-- Takeover checklist -->
                    <section
                        id="vc-checklist"
                        class="ui-card scroll-mt-32 lg:scroll-mt-20"
                        aria-labelledby="vc-checklist-h"
                    >
                        <header class="ui-card-header flex items-center gap-3 px-4 py-2.5">
                            <ListChecks class="w-4 h-4 text-gray-400" aria-hidden="true" />
                            <h2 id="vc-checklist-h" class="text-sm font-semibold text-gray-900 dark:text-white">
                                {{ t('Overname-checklist', 'Takeover checklist') }}
                            </h2>
                            <span class="ml-auto text-xs tabular-nums text-gray-500">
                                {{
                                    t(
                                        `${doneCount} van ${checklist.length} gedaan`,
                                        `${doneCount} of ${checklist.length} done`,
                                    )
                                }}
                            </span>
                        </header>
                        <ul class="divide-y divide-hairline">
                            <li v-for="item in checklist" :key="item.id">
                                <label
                                    class="flex items-start gap-2.5 px-4 py-2 text-[13px] cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/40"
                                >
                                    <input
                                        v-model="item.done"
                                        type="checkbox"
                                        class="mt-0.5 w-3.5 h-3.5 accent-indigo-600"
                                    />
                                    <span
                                        :class="
                                            item.done
                                                ? 'text-gray-400 line-through'
                                                : 'text-gray-800 dark:text-gray-200'
                                        "
                                        >{{ item.label }}</span
                                    >
                                </label>
                            </li>
                        </ul>
                    </section>

                    <!-- History -->
                    <section
                        id="vc-historie"
                        class="ui-card scroll-mt-32 lg:scroll-mt-20"
                        aria-labelledby="vc-historie-h"
                    >
                        <header class="ui-card-header flex items-center gap-3 px-4 py-2.5">
                            <History class="w-4 h-4 text-gray-400" aria-hidden="true" />
                            <h2 id="vc-historie-h" class="text-sm font-semibold text-gray-900 dark:text-white">
                                {{ t('Historie', 'History') }}
                            </h2>
                            <span class="ml-auto text-xs text-gray-500"
                                >{{ history.length }} scan{{ history.length === 1 ? '' : 's' }}</span
                            >
                        </header>
                        <div class="px-4 py-3">
                            <HistoryPanel :history="history" />
                        </div>
                    </section>
                </div>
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
