<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { Plus, RotateCw, X } from '@lucide/vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import { formatScanDate, icons, toneClasses, verdictMeta } from '@/composables/useMailCheckMeta'
import { setMailCheckLocale, t } from '@/composables/useMailCheckI18n'

// Nightly monitoring of client domains (staff only): add domains, see the last result, remove them.
const props = defineProps({
    monitors: { type: Array, default: () => [] },
    // eslint-disable-next-line vue/prop-name-casing -- name fixed by the server contract
    alert_to: { type: String, default: null },
    lang: { type: String, default: 'en' },
})
setMailCheckLocale(props.lang)

const page = usePage()
const form = useForm({ domains: '' })
// ponytail: the flash key is not fixed in the contract; accept a `monitoring` object or flat added/skipped.
const result = computed(() => {
    const f = page.props.flash ?? {}
    const r = f.monitoring ?? (f.added != null ? f : null)
    return r ? { added: r.added ?? 0, skipped: r.skipped ?? [] } : null
})

const setLang = (lang) =>
    lang !== props.lang && router.get(route('mail-monitoring'), { lang }, { preserveScroll: true })
const add = () =>
    form.post(route('mail-monitoring.store', { lang: props.lang }), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    })
function remove(m) {
    if (!confirm(t(`${m.domain} niet meer bewaken?`, `Stop monitoring ${m.domain}?`))) return
    router.delete(route('mail-monitoring.destroy', { monitor: m.id, lang: props.lang }), { preserveScroll: true })
}
const scanning = ref(null)
const scanNow = (m) =>
    router.post(
        route('mail-monitoring.scan', { monitor: m.id, lang: props.lang }),
        {},
        { preserveScroll: true, onStart: () => (scanning.value = m.id), onFinish: () => (scanning.value = null) },
    )
const checkUrl = (domain) => route('mail-check', { domain, lang: props.lang })
</script>

<template>
    <AppLayout>
        <Head :title="t('Monitoring', 'Monitoring')" />
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 pb-16">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <Link :href="route('mail-check', { lang })" class="ui-section-title hover:underline">
                        {{ t('Mailbeveiliging', 'Email security') }}
                    </Link>
                    <h1 class="font-bold tracking-tight text-2xl sm:text-3xl text-gray-900 dark:text-white mt-1">
                        {{ t('Monitoring', 'Monitoring') }}
                    </h1>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300 max-w-2xl">
                        {{
                            t(
                                'Deze domeinen worden elke nacht gecontroleerd. Bij een nieuw probleem ontvangt u een mail.',
                                'These domains are checked every night. You get an email when a new problem appears.',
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

            <form class="ui-card p-4 sm:p-5 mt-6" @submit.prevent="add">
                <label for="monitor-domains" class="ui-section-title">{{
                    t('Domeinen toevoegen', 'Add domains')
                }}</label>
                <textarea
                    id="monitor-domains"
                    v-model="form.domains"
                    rows="3"
                    class="ui-input mt-2 font-mono"
                    :placeholder="
                        t(
                            'Eén domein per regel, of gescheiden door komma\'s',
                            'One domain per line, or separated by commas',
                        )
                    "
                    :aria-invalid="!!form.errors.domains"
                />
                <p v-if="form.errors.domains" class="mt-1 text-sm text-red-600 dark:text-red-400" role="alert">
                    {{ form.errors.domains }}
                </p>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        class="ui-btn ui-btn-primary px-4 py-2"
                        :disabled="form.processing || !form.domains.trim()"
                    >
                        <Plus class="w-4 h-4" aria-hidden="true" />
                        {{ t('Toevoegen', 'Add') }}
                    </button>
                    <p v-if="result" class="text-sm text-gray-700 dark:text-gray-300" role="status">
                        {{ t(`${result.added} toegevoegd`, `${result.added} added`) }}
                        <template v-if="result.skipped.length">
                            · {{ t('overgeslagen', 'skipped') }}: {{ result.skipped.join(', ') }}
                        </template>
                    </p>
                </div>
            </form>

            <p class="mt-4 text-sm text-gray-600 dark:text-gray-300">
                <template v-if="alert_to">
                    {{ t('Meldingen gaan naar', 'Alerts go to') }} <strong>{{ alert_to }}</strong>.
                </template>
                <template v-else>
                    {{
                        t(
                            'Meldingen gaan naar wie het domein heeft toegevoegd.',
                            'Alerts go to whoever added the domain.',
                        )
                    }}
                </template>
            </p>

            <div v-if="!monitors.length" class="ui-card mt-4 p-8 text-center text-sm text-gray-600 dark:text-gray-300">
                {{
                    t('Nog geen domeinen. Voeg er hierboven een of meer toe.', 'No domains yet. Add one or more above.')
                }}
            </div>

            <ul v-else class="ui-card mt-4 divide-y divide-gray-100 dark:divide-gray-800">
                <li
                    v-for="m in monitors"
                    :key="m.id"
                    class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:gap-4"
                >
                    <div class="min-w-0 sm:w-1/4">
                        <Link
                            :href="checkUrl(m.domain)"
                            class="font-semibold text-indigo-700 dark:text-indigo-400 hover:underline break-all"
                        >
                            {{ m.domain }}
                        </Link>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ t('Toegevoegd door', 'Added by') }} {{ m.added_by ?? '–' }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 sm:flex-1">
                        <template v-if="m.score != null">
                            <span class="font-semibold tabular-nums text-gray-900 dark:text-white"
                                >{{ m.score }}/10</span
                            >
                            <span
                                :class="[
                                    'inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-[11px] font-medium whitespace-nowrap',
                                    toneClasses(verdictMeta(m.verdict).tone).bg,
                                    toneClasses(verdictMeta(m.verdict).tone).border,
                                    toneClasses(verdictMeta(m.verdict).tone).text,
                                ]"
                            >
                                <component
                                    :is="icons[verdictMeta(m.verdict).icon]"
                                    class="w-3 h-3"
                                    aria-hidden="true"
                                />
                                {{ verdictMeta(m.verdict).label }}
                            </span>
                            <span class="text-sm text-gray-700 dark:text-gray-300">
                                {{
                                    m.open_issues
                                        ? t(`${m.open_issues} open punten`, `${m.open_issues} open issues`)
                                        : t('Geen open punten', 'No open issues')
                                }}
                            </span>
                        </template>
                        <span v-else class="text-sm text-gray-500 dark:text-gray-400">
                            {{
                                t(
                                    'Nog niet gescand: vannacht, of nu met de knop',
                                    'Not scanned yet: tonight, or now with the button',
                                )
                            }}
                        </span>
                    </div>
                    <p v-if="m.last_checked_at" class="text-xs text-gray-500 dark:text-gray-400 sm:w-40">
                        {{ t('Gecontroleerd', 'Checked') }} {{ formatScanDate(m.last_checked_at) }}
                    </p>
                    <div class="flex items-center gap-1 self-start sm:self-center shrink-0">
                        <button
                            type="button"
                            class="ui-btn ui-btn-secondary ui-btn-sm"
                            :disabled="scanning !== null"
                            :aria-label="t(`${m.domain} nu scannen`, `Scan ${m.domain} now`)"
                            @click="scanNow(m)"
                        >
                            <RotateCw
                                :class="['w-3.5 h-3.5', scanning === m.id && 'animate-spin']"
                                aria-hidden="true"
                            />
                            {{ scanning === m.id ? t('Bezig…', 'Scanning…') : t('Nu scannen', 'Scan now') }}
                        </button>
                        <button
                            type="button"
                            class="self-start sm:self-center shrink-0 rounded-md p-1.5 text-gray-500 hover:bg-gray-100 hover:text-red-600 dark:hover:bg-gray-800 focus-visible:outline-2 focus-visible:outline-indigo-500"
                            :aria-label="t(`${m.domain} verwijderen`, `Remove ${m.domain}`)"
                            @click="remove(m)"
                        >
                            <X class="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
