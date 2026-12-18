<script setup>
import { computed, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import { ChevronDown, Download, FileText, MailCheck, RefreshCw, ScrollText } from '@lucide/vue'
import { intlLocale, t } from '@/composables/useMailCheckI18n.js'
import ScoreRing from './ScoreRing.vue'
import ShareImageButton from '../ShareImageButton.vue'
import { formatScanDate, icons, severities, toneClasses, verdictMeta } from '@/composables/useMailCheckMeta.js'
import { daysAgo } from './helpers.js'

const props = defineProps({
    scan: { type: Object, required: true },
    history: { type: Array, required: true },
    scanning: { type: Boolean, default: false },
    progress: { type: Number, default: 1 },
    reportHref: { type: Function, required: true },
})
defineEmits(['rescan'])

const verdict = computed(() => verdictMeta(props.scan.verdict))
const tone = computed(() => toneClasses(verdict.value.tone))
const previous = computed(() => props.history.at(-2) ?? null)
const doneCount = computed(() => Math.round(props.progress * 8))

const counts = computed(() =>
    ['critical', 'warning', 'info', 'ok'].map((key) => ({
        ...severities[key],
        label: {
            critical: t('kritiek', 'critical'),
            warning: t('aandacht', 'attention'),
            info: 'info',
            ok: t('in orde', 'OK'),
        }[key],
        n: props.scan.counts[key] ?? 0,
    })),
)

const exportOpen = ref(false)
function closeOnFocusOut(event) {
    if (!event.currentTarget.contains(event.relatedTarget)) exportOpen.value = false
}
</script>

<template>
    <section class="ui-card overflow-hidden" aria-labelledby="passport-domain">
        <!-- Passport band -->
        <div class="ui-card-header flex items-center gap-3 px-5 sm:px-6 py-2.5">
            <MailCheck class="w-4 h-4 text-indigo-500" aria-hidden="true" />
            <span class="ui-section-title">{{ t('Mailpaspoort', 'Mail passport') }}</span>
            <span class="hidden sm:inline text-[11px] text-gray-400 dark:text-gray-500">·</span>
            <span class="hidden sm:inline text-[11px] text-gray-500 dark:text-gray-400"
                >SPF · DMARC · DKIM · MX · MTA-STS · TLS-RPT · BIMI · DNSSEC</span
            >
            <span
                v-if="scanning"
                class="ml-auto inline-flex items-center gap-2 text-[11px] font-medium text-indigo-700 dark:text-indigo-300"
                role="status"
            >
                {{ t(`${doneCount} van 8 klaar`, `${doneCount} of 8 done`) }}
                <span class="w-20 h-1.5 rounded-full bg-indigo-100 dark:bg-indigo-950 overflow-hidden">
                    <span
                        class="block h-full bg-indigo-500 transition-[width] duration-300"
                        :style="{ width: `${progress * 100}%` }"
                    />
                </span>
            </span>
        </div>

        <div class="px-5 sm:px-6 pt-5 pb-6">
            <!-- Domain + actions -->
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="ui-section-title mb-1">{{ t('Domein', 'Domain') }}</p>
                    <h1
                        id="passport-domain"
                        class="font-bold tracking-tight text-2xl sm:text-4xl text-gray-900 dark:text-white break-all leading-tight"
                    >
                        {{ scan.domain }}
                    </h1>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="ui-btn ui-btn-secondary ui-btn-sm"
                        :disabled="scanning"
                        @click="$emit('rescan')"
                    >
                        <RefreshCw :class="['w-3.5 h-3.5', scanning ? 'animate-spin' : '']" aria-hidden="true" />
                        {{ t('Opnieuw scannen', 'Scan again') }}
                    </button>
                    <ShareImageButton :scan="scan" :disabled="scanning" class="ui-btn-sm" />
                    <div class="relative" @focusout="closeOnFocusOut" @keydown.escape="exportOpen = false">
                        <button
                            type="button"
                            class="ui-btn ui-btn-primary ui-btn-sm"
                            aria-haspopup="menu"
                            :aria-expanded="exportOpen"
                            @click="exportOpen = !exportOpen"
                        >
                            <Download class="w-3.5 h-3.5" aria-hidden="true" />
                            {{ t('Exporteren', 'Export') }}
                            <ChevronDown class="w-3.5 h-3.5" aria-hidden="true" />
                        </button>
                        <div
                            v-if="exportOpen"
                            role="menu"
                            class="absolute right-0 z-30 mt-2 w-72 ui-card p-1.5 shadow-overlay"
                        >
                            <Link
                                :href="reportHref(false)"
                                role="menuitem"
                                class="flex items-start gap-3 rounded-xl px-3 py-2.5 hover:bg-gray-100 dark:hover:bg-gray-800"
                            >
                                <FileText class="w-4 h-4 mt-0.5 text-indigo-500 shrink-0" aria-hidden="true" />
                                <span>
                                    <span class="block text-sm font-medium text-gray-900 dark:text-white">{{
                                        t('Klantrapport', 'Customer report')
                                    }}</span>
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{
                                        t(
                                            "2 A4'tjes met advies in gewone taal, als PDF of print",
                                            '2 A4 pages with advice in plain language, as PDF or print',
                                        )
                                    }}</span>
                                </span>
                            </Link>
                            <Link
                                :href="reportHref(true)"
                                role="menuitem"
                                class="flex items-start gap-3 rounded-xl px-3 py-2.5 hover:bg-gray-100 dark:hover:bg-gray-800"
                            >
                                <ScrollText class="w-4 h-4 mt-0.5 text-indigo-500 shrink-0" aria-hidden="true" />
                                <span>
                                    <span class="block text-sm font-medium text-gray-900 dark:text-white">{{
                                        t('Met technische bijlage', 'With technical appendix')
                                    }}</span>
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{
                                        t(
                                            'Inclusief de ruwe DNS-records, voor de IT-partij',
                                            'Includes the raw DNS records, for the IT partner',
                                        )
                                    }}</span>
                                </span>
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Passport fields -->
            <dl class="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-x-6 gap-y-3 text-sm">
                <div>
                    <dt class="ui-section-title">{{ t('Gescand', 'Scanned') }}</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-gray-100 tabular-nums">
                        {{ formatScanDate(scan.scanned_at) }}
                    </dd>
                </div>
                <div>
                    <dt class="ui-section-title">{{ t('Scanduur', 'Scan time') }}</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-gray-100 tabular-nums">
                        {{ (scan.duration_ms / 1000).toLocaleString(intlLocale(), { maximumFractionDigits: 1 }) }} s
                    </dd>
                </div>
                <div>
                    <dt class="ui-section-title">{{ t('Vorige scan', 'Previous scan') }}</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-gray-100">
                        {{ previous ? daysAgo(previous.scanned_at, scan.scanned_at) : t('Eerste scan', 'First scan') }}
                    </dd>
                </div>
                <div>
                    <dt class="ui-section-title">{{ t('Mailprovider', 'Mail provider') }}</dt>
                    <dd class="mt-0.5 text-gray-900 dark:text-gray-100 truncate">{{ scan.mail_provider.name }}</dd>
                </div>
            </dl>

            <!-- Verdict -->
            <div class="mt-5 pt-5 border-t border-hairline flex flex-col sm:flex-row sm:items-center gap-5 sm:gap-7">
                <ScoreRing :score="scan.score" :scanning="scanning" :size="132" />
                <div class="min-w-0" aria-live="polite">
                    <template v-if="scanning">
                        <p class="font-bold tracking-tight text-2xl sm:text-3xl text-gray-400 dark:text-gray-500">
                            {{ t('Bezig met scannen…', 'Scanning…') }}
                        </p>
                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                            {{
                                t(
                                    'Alle controles lopen tegelijk. DKIM en MTA-STS duren het langst.',
                                    'All checks run at the same time. DKIM and MTA-STS take the longest.',
                                )
                            }}
                        </p>
                    </template>
                    <template v-else>
                        <p
                            :class="[
                                'flex items-center gap-2.5 font-bold tracking-tight text-2xl sm:text-4xl',
                                tone.text,
                            ]"
                        >
                            <component :is="icons[verdict.icon]" class="w-7 h-7 sm:w-8 sm:h-8 shrink-0" />
                            {{ verdict.label }}
                        </p>
                        <p class="mt-2 text-base sm:text-lg text-gray-700 dark:text-gray-200 max-w-2xl">
                            {{ scan.verdict_sentence }}
                        </p>
                        <ul
                            class="mt-3 flex flex-wrap gap-2"
                            :aria-label="t('Aantal bevindingen', 'Number of findings')"
                        >
                            <li
                                v-for="c in counts"
                                :key="c.key"
                                :class="[
                                    'ui-chip',
                                    c.n ? toneClasses(c.tone).bg + ' ' + toneClasses(c.tone).border : 'opacity-60',
                                ]"
                            >
                                <component
                                    :is="icons[c.icon]"
                                    :class="['w-3.5 h-3.5', c.n ? toneClasses(c.tone).text : 'text-gray-400']"
                                    aria-hidden="true"
                                />
                                <span class="tabular-nums font-semibold">{{ c.n }}</span> {{ c.label }}
                            </li>
                            <li v-if="scan.minor_count" class="ui-chip opacity-70">
                                {{ t(`+ ${scan.minor_count} kleine punten`, `+ ${scan.minor_count} minor points`) }}
                            </li>
                        </ul>
                    </template>
                </div>
            </div>
        </div>
    </section>
</template>
