<script setup>
import { computed, ref, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { CircleAlert, CircleCheck, RotateCw, Search, X } from '@lucide/vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import {
    checkKeys,
    checks,
    formatScanDate,
    icons,
    severityMeta,
    toneClasses,
    verdictMeta,
} from '@/composables/useMailCheckMeta'
import { useMailCheckScan } from '@/composables/useMailCheckScan'
import { setMailCheckLocale, t } from '@/composables/useMailCheckI18n'
import ScoreRing from '@/Components/MailCheck/Plan/ScoreRing.vue'
import ModeSwitch from '@/Components/MailCheck/Plan/ModeSwitch.vue'
import ProtocolPills from '@/Components/MailCheck/Plan/ProtocolPills.vue'
import RouteStepper from '@/Components/MailCheck/Plan/RouteStepper.vue'
import FindingCard from '@/Components/MailCheck/Plan/FindingCard.vue'
import MailFlow from '@/Components/MailCheck/Plan/MailFlow.vue'
import ProtocolDetails from '@/Components/MailCheck/Plan/ProtocolDetails.vue'
import { bucketsFor, bucketFindings, routeFor, stepKeyFor } from '@/Components/MailCheck/Plan/route.js'

// The mail check: variant D's advice route on live data (checklist, history and report follow in phase 3).
const props = defineProps({
    domain: { type: String, default: null },
    lang: { type: String, default: 'en' },
})

const MAX_SELECTORS = 5
setMailCheckLocale(props.lang)

const { scan, status, message, start, stop, isDone } = useMailCheckScan()
const isScanning = computed(() => status.value === 'scanning')

// ── The URL is the state: ?domain=…&lang=…&selectors[]=…  (shareable, back button rescans) ──

const page = usePage()
const urlParams = computed(() => new URL(page.url, 'http://localhost').searchParams)
const request = computed(() => ({
    // The server normalises the domain; when it rejects it we still send the raw text to get its message.
    domain: props.domain ?? urlParams.value.get('domain')?.trim() ?? '',
    lang: props.lang,
    selectors: [...urlParams.value].filter(([k]) => /^selectors(\[\d*\])?$/.test(k)).map(([, v]) => v),
}))
const requestKey = computed(() => JSON.stringify(request.value))

const domainInput = ref(request.value.domain)

watch(
    requestKey,
    () => {
        setMailCheckLocale(props.lang)
        domainInput.value = request.value.domain
        if (request.value.domain) start(request.value)
        else stop()
    },
    { immediate: true },
)

function go(changes = {}) {
    const next = { ...request.value, ...changes }
    const before = requestKey.value
    router.get(
        route('mail-check'),
        {
            domain: next.domain || undefined,
            lang: next.lang,
            selectors: next.selectors.length ? next.selectors : undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            queryStringArrayFormat: 'brackets',
            // Same request again (rescan, or the same domain typed in another way): the watcher stays quiet.
            onSuccess: () => before === requestKey.value && next.domain && start(request.value),
        },
    )
}

function submit() {
    const domain = domainInput.value.trim()
    if (domain && !isScanning.value)
        go({ domain, selectors: domain === request.value.domain ? request.value.selectors : [] })
}

const rescan = () => start(request.value)
const setLang = (lang) => lang !== props.lang && go({ lang })

const SELECTOR = /^[a-z0-9_]([a-z0-9_.-]{0,61}[a-z0-9_])?$/
function addSelector(name) {
    const { selectors } = request.value
    if (SELECTOR.test(name) && !selectors.includes(name) && selectors.length < MAX_SELECTORS) {
        go({ selectors: [...selectors, name] })
    }
}
const removeSelector = (name) => go({ selectors: request.value.selectors.filter((s) => s !== name) })

// ── Presentation (same as variant D) ──

const MODE_KEY = 'mailcheck-mode'
const mode = ref(localStorage.getItem(MODE_KEY) === 'technisch' ? 'technisch' : 'klant')
watch(mode, (m) => localStorage.setItem(MODE_KEY, m))

const showMinor = ref(false)
const advice = computed(() => routeFor(scan.value))
const buckets = computed(() => {
    const all = bucketFindings(scan.value, { showMinor: showMinor.value })
    return Object.fromEntries(Object.entries(all).map(([k, list]) => [k, list.filter((f) => isDone(f.check))]))
})
const shownBuckets = computed(() => bucketsFor(scan.value))
const okFindings = computed(() => scan.value.findings.filter((f) => f.severity === 'ok' && isDone(f.check)))
const counts = computed(() =>
    ['critical', 'warning', 'info', 'ok']
        .map((k) => ({ key: k, n: scan.value.counts[k], meta: severityMeta(k) }))
        .filter((c) => c.n > 0),
)

function stepLabel(f) {
    const key = stepKeyFor(f, scan.value)
    const i = advice.value.steps.findIndex((s) => s.key === key)
    if (i < 0) return t('Extra, optioneel', 'Extra, optional')
    const s = advice.value.steps[i]
    return `${t('Stap', 'Step')} ${i + 1} · ${mode.value === 'klant' ? s.customer : s.label}`
}

const verdict = computed(() => (scan.value?.verdict ? verdictMeta(scan.value.verdict) : null))
const verdictTone = computed(() => toneClasses(verdict.value?.tone))
const showRing = computed(() => isScanning.value || scan.value?.score != null)
const progress = computed(() => checkKeys.filter(isDone).length / checkKeys.length)
const seconds = computed(() => (scan.value?.duration_ms ? (scan.value.duration_ms / 1000).toFixed(1) : null))
const problem = computed(() => {
    const m = message.value
    return {
        invalid: m || t('Dit is geen geldige domeinnaam.', 'This is not a valid domain name.'),
        limited: t(
            'Te veel controles achter elkaar. Probeer het over een paar minuten opnieuw.',
            'Too many checks in a row. Please try again in a few minutes.',
        ),
        failed:
            m || t('De controle is onderbroken. Probeer het opnieuw.', 'The check was interrupted. Please try again.'),
        stopped: t(
            'De controle is gestopt; dit is het deelresultaat.',
            'The check was stopped; this is the partial result.',
        ),
    }[status.value]
})
</script>

<template>
    <AppLayout>
        <Head
            :title="scan ? t(`Mailcheck ${scan.domain}`, `Mail check ${scan.domain}`) : t('Mailcheck', 'Mail check')"
        />

        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8 pb-16">
            <!-- Intro, language and search -->
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="ui-section-title">{{ t('Mailbeveiliging', 'Email security') }}</p>
                    <h1 class="font-bold tracking-tight text-2xl sm:text-3xl text-gray-900 dark:text-white mt-1">
                        {{ t('Is uw mail goed beveiligd?', 'Is your email well protected?') }}
                    </h1>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300 max-w-2xl">
                        {{
                            t(
                                'Controleer de mailbeveiliging van een domein en zie in een oogopslag wat er beter kan.',
                                'Check the email security of a domain and see at a glance what can be improved.',
                            )
                        }}
                    </p>
                </div>
                <div
                    class="flex shrink-0 rounded-lg border border-hairline p-0.5 text-xs font-semibold"
                    role="group"
                    :aria-label="t('Taal', 'Language')"
                >
                    <button
                        v-for="l in ['en', 'nl']"
                        :key="l"
                        type="button"
                        :aria-pressed="lang === l"
                        :class="[
                            'rounded-md px-2.5 py-1 uppercase transition-colors focus-visible:outline-2 focus-visible:outline-indigo-500',
                            lang === l
                                ? 'bg-indigo-600 text-white'
                                : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800',
                        ]"
                        @click="setLang(l)"
                    >
                        {{ l }}
                    </button>
                </div>
            </div>

            <form class="flex gap-2 mt-6" @submit.prevent="submit">
                <div class="flex-1 relative">
                    <label for="mail-domain" class="sr-only">{{
                        t('Domeinnaam om te controleren', 'Domain name to check')
                    }}</label>
                    <Search class="absolute left-4 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" aria-hidden="true" />
                    <input
                        id="mail-domain"
                        v-model="domainInput"
                        type="text"
                        inputmode="url"
                        :placeholder="t('voorbeeld.nl', 'example.com')"
                        autocomplete="off"
                        autocapitalize="off"
                        spellcheck="false"
                        class="ui-input pl-10 pr-4 py-3.5 rounded-2xl text-base shadow-card dark:bg-gray-900"
                    />
                </div>
                <button
                    v-if="isScanning"
                    type="button"
                    class="ui-btn ui-btn-secondary px-6 py-3.5 rounded-2xl"
                    @click="stop"
                >
                    <X class="w-4 h-4" aria-hidden="true" />
                    Stop
                </button>
                <button
                    v-else
                    type="submit"
                    :disabled="!domainInput.trim()"
                    class="ui-btn ui-btn-primary px-6 py-3.5 rounded-2xl"
                >
                    <Search class="w-4 h-4" aria-hidden="true" />
                    {{ t('Mail checken', 'Check mail') }}
                </button>
            </form>

            <!-- Problem with the request or the stream -->
            <div
                v-if="problem && ['invalid', 'limited', 'failed', 'stopped'].includes(status)"
                role="alert"
                :class="[
                    'mt-4 flex items-center gap-3 px-4 py-3 rounded-2xl text-sm font-medium border',
                    status === 'stopped'
                        ? 'bg-gray-50 dark:bg-gray-900 border-hairline text-gray-700 dark:text-gray-200'
                        : 'bg-amber-50 dark:bg-amber-950/40 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300',
                ]"
            >
                <CircleAlert class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>{{ problem }}</span>
            </div>

            <!-- Empty state -->
            <section v-if="!scan && status === 'idle'" class="mt-8" aria-labelledby="mc-what">
                <h2 id="mc-what" class="ui-section-title mb-3">{{ t('Wat we controleren', 'What we check') }}</h2>
                <ul class="grid gap-3 sm:grid-cols-2">
                    <li v-for="ch in checks" :key="ch.key" class="ui-card p-4 flex gap-3">
                        <component
                            :is="icons[ch.icon]"
                            class="w-5 h-5 text-indigo-500 shrink-0 mt-0.5"
                            aria-hidden="true"
                        />
                        <div>
                            <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ ch.label }}</p>
                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ ch.title }}</p>
                        </div>
                    </li>
                </ul>
            </section>

            <div v-if="scan" class="mt-8">
                <!-- Title row -->
                <div class="flex flex-wrap items-end justify-between gap-4 mb-5">
                    <div class="min-w-0">
                        <h2
                            class="font-bold tracking-tight text-3xl sm:text-4xl text-gray-900 dark:text-white break-all"
                        >
                            {{ scan.domain }}
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ t('Gescand', 'Scanned') }} {{ formatScanDate(scan.scanned_at) }}
                            <template v-if="seconds"> · {{ seconds }} s</template>
                        </p>
                    </div>
                    <button type="button" class="ui-btn ui-btn-secondary" :disabled="isScanning" @click="rescan">
                        <RotateCw :class="['w-4 h-4', isScanning && 'animate-spin']" aria-hidden="true" />
                        {{ t('Opnieuw scannen', 'Scan again') }}
                    </button>
                </div>

                <!-- Overview + mode switch -->
                <section class="ui-card overflow-hidden" aria-labelledby="mc-summary">
                    <div
                        :class="[
                            'p-5 sm:p-6 grid gap-6 items-center',
                            showRing ? 'lg:grid-cols-[auto_minmax(0,1fr)_auto]' : 'lg:grid-cols-[minmax(0,1fr)_auto]',
                        ]"
                    >
                        <ScoreRing
                            v-if="showRing"
                            :score="scan.score ?? 0"
                            :scanning="isScanning"
                            :progress="progress"
                        />
                        <div class="min-w-0" aria-live="polite">
                            <template v-if="isScanning">
                                <p id="mc-summary" class="font-bold tracking-tight text-2xl sm:text-3xl text-gray-400">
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
                                    id="mc-summary"
                                    :class="[
                                        'font-bold tracking-tight text-3xl sm:text-4xl leading-tight flex items-center gap-2.5',
                                        verdict ? verdictTone.text : 'text-gray-900 dark:text-white',
                                    ]"
                                >
                                    <component
                                        :is="icons[verdict.icon]"
                                        v-if="verdict"
                                        class="w-8 h-8 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {{ verdict ? verdict.label : t('Dit kwam eruit', 'The result') }}
                                </p>
                                <p
                                    v-if="scan.verdict_sentence"
                                    class="mt-2 text-base sm:text-lg text-gray-800 dark:text-gray-100"
                                >
                                    {{ scan.verdict_sentence }}
                                </p>
                                <ul v-if="counts.length" class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                                    <li
                                        v-for="c in counts"
                                        :key="c.key"
                                        :class="['flex items-center gap-1.5', toneClasses(c.meta.tone).text]"
                                    >
                                        <component :is="icons[c.meta.icon]" class="w-4 h-4" aria-hidden="true" />
                                        <span class="font-semibold tabular-nums">{{ c.n }}</span> {{ c.meta.short }}
                                    </li>
                                </ul>
                                <p v-else class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                                    {{ t('Geen punten gevonden.', 'No points found.') }}
                                </p>
                            </template>
                        </div>
                        <ModeSwitch v-model="mode" />
                    </div>
                    <ProtocolPills :scan="scan" :is-done="isDone" anchor-prefix="mc" />
                </section>

                <div class="mt-6 space-y-6 min-w-0">
                    <RouteStepper :scan="scan" :is-done="isDone" :mode="mode" />

                    <!-- Findings by step -->
                    <section aria-labelledby="mc-todo">
                        <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                            <h2 id="mc-todo" class="font-bold tracking-tight text-xl text-gray-900 dark:text-white">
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

                        <p
                            v-if="isScanning"
                            class="ui-panel-muted px-4 py-3 text-sm text-gray-500 dark:text-gray-400 mb-4"
                        >
                            {{
                                t(
                                    'Bevindingen verschijnen zodra de controles klaar zijn…',
                                    'Findings appear as soon as the checks are done…',
                                )
                            }}
                        </p>

                        <div class="space-y-6">
                            <div v-for="(b, bi) in shownBuckets" :key="b.key">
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
                                        ·
                                        {{
                                            mode === 'klant' ? f.explanation_customer || f.explanation : f.explanation
                                        }}</span
                                    >
                                </li>
                            </ul>
                        </details>
                    </section>

                    <MailFlow v-if="status === 'done'" :scan="scan" :mode="mode" :show-add="false" />

                    <ProtocolDetails
                        :scan="scan"
                        :mode="mode"
                        :is-done="isDone"
                        :selectors="request.selectors"
                        @add-selector="addSelector"
                        @remove-selector="removeSelector"
                    />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
