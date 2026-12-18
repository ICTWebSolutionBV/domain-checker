<script setup>
import { computed, ref, watch } from 'vue'
import { ChevronDown, Copy, Check, LoaderCircle, Plus } from '@lucide/vue'
import { checks, icons, serviceFor } from '@/composables/useMailCheckMeta'
import { useClipboard } from '@/composables/useClipboard'
import { t } from '@/composables/useMailCheckI18n'
import StatusBadge from './StatusBadge.vue'

// Details per protocol. In "klant" mode only the one-line summary is shown; raw records only in "technisch".
const props = defineProps({
    scan: { type: Object, required: true },
    mode: { type: String, required: true },
    isDone: { type: Function, required: true },
    // Which checks to list (default: all eight); the live page passes the ones it runs.
    keys: { type: Array, default: null },
    // Custom DKIM selectors of a live scan. null = demo page, where "own selector" is a simulated probe.
    selectors: { type: Array, default: null },
})

// Names come from the server's knowledge table via the scan; the local map only covers demo fixtures.
const serviceName = (key) =>
    !key
        ? serviceFor(key).name
        : (props.scan.senders?.find((s) => s.service_key === key)?.name ??
          (props.scan.mail_provider?.key === key ? props.scan.mail_provider.name : serviceFor(key).name))
const emit = defineEmits(['add-selector', 'remove-selector'])

const shown = computed(() => (props.keys ? checks.filter((x) => props.keys.includes(x.key)) : checks))
const live = computed(() => props.selectors !== null)

const tech = computed(() => props.mode === 'technisch')
const c = computed(() => props.scan.checks)
const { copy, copied } = useClipboard()
const notApplicable = (key) => c.value[key]?.summary?.match(/^(Niet van toepassing|Not applicable)/)

// SPF lookup tree, flattened with depth so it renders without a recursive component.
const showTree = ref(true)
const spfRows = computed(() => {
    const out = []
    const walk = (nodes, depth) =>
        nodes.forEach((n) => {
            out.push({ ...n, depth })
            walk(n.children ?? [], depth + 1)
        })
    walk(c.value.spf?.tree ?? [], 0)
    return out
})
const lookupPct = computed(() => Math.min(((c.value.spf?.lookups ?? 0) / (c.value.spf?.lookup_limit ?? 10)) * 100, 100))
const lookupBar = computed(() => {
    const n = c.value.spf?.lookups ?? 0
    if (n > (c.value.spf?.lookup_limit ?? 10)) return 'bg-red-500'
    if (n >= 9) return 'bg-amber-500'
    return 'bg-emerald-500'
})

// DKIM: found selectors first, the full tried list on request, plus a demo "own selector" probe.
const dkimFound = computed(() => (c.value.dkim?.selectors ?? []).filter((s) => s.found))
const showTried = ref(false)
const customSelector = ref('')
const probing = ref(false)
const probes = ref([])
watch(
    () => props.scan.domain,
    () => {
        probes.value = []
        customSelector.value = ''
    },
)

function probe() {
    const name = customSelector.value.trim().toLowerCase()
    if (!name || probing.value) return
    if (live.value) {
        emit('add-selector', name)
        customSelector.value = ''
        return
    }
    probing.value = true
    setTimeout(() => {
        const hit = (c.value.dkim.selectors ?? []).find((s) => s.selector === name && s.found)
        probes.value = [{ selector: name, found: !!hit, hit }, ...probes.value.filter((p) => p.selector !== name)]
        probing.value = false
        customSelector.value = ''
    }, 800)
}

// MTA-STS mx patterns: "*.example.com" matches exactly one label in front of the rest (RFC 8461).
const stsMatches = (host) =>
    (c.value.mta_sts?.policy?.mx ?? []).some((pattern) =>
        pattern.startsWith('*.')
            ? host.endsWith(pattern.slice(1)) && !host.slice(0, -pattern.length + 1).includes('.')
            : host === pattern,
    )
const mxHosts = computed(() => (c.value.mx?.records ?? []).map((r) => r.host))

const via = (s) =>
    ({
        mx: 'via MX',
        spf: 'via SPF',
        list: t('standaardlijst', 'default list'),
        custom: t('eigen selector', 'custom selector'),
    })[s] ?? s
</script>

<template>
    <section aria-labelledby="vd-details-title">
        <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
            <h2 id="vd-details-title" class="font-bold tracking-tight text-xl text-gray-900 dark:text-white">
                Per protocol
            </h2>
            <p v-if="!tech" class="ui-help">
                {{
                    t(
                        'Ruwe records en lookups staan in de weergave Technisch.',
                        'Raw records and lookups are in the Technical view.',
                    )
                }}
            </p>
        </div>

        <div class="space-y-3">
            <article
                v-for="check in shown"
                :id="`vd-${check.key}`"
                :key="check.key"
                class="ui-card p-4 sm:p-5 scroll-mt-20"
            >
                <header class="flex items-start gap-3">
                    <component
                        :is="icons[check.icon]"
                        class="w-4 h-4 mt-0.5 shrink-0 text-gray-400 dark:text-gray-500"
                        aria-hidden="true"
                    />
                    <h3 class="min-w-0 flex-1 text-sm font-semibold text-gray-900 dark:text-white">
                        {{ check.label }}
                        <span class="font-normal text-gray-500 dark:text-gray-400">· {{ check.title }}</span>
                    </h3>
                    <StatusBadge
                        :status="c[check.key]?.status"
                        :scanning="!isDone(check.key)"
                        :label="notApplicable(check.key) ? t('Niet van toepassing', 'Not applicable') : null"
                        class="shrink-0"
                    />
                </header>
                <p v-if="isDone(check.key)" class="mt-1.5 text-sm text-gray-600 dark:text-gray-300">
                    {{ c[check.key].summary }}
                </p>

                <div
                    v-if="
                        tech &&
                        isDone(check.key) &&
                        !notApplicable(check.key) &&
                        (c[check.key].status !== 'error' || check.key === 'mta_sts')
                    "
                    class="mt-3 space-y-3 text-sm"
                >
                    <!-- SPF -->
                    <template v-if="check.key === 'spf'">
                        <div
                            v-for="(r, i) in c.spf.records ?? []"
                            :key="i"
                            class="ui-panel-muted flex items-start gap-2 px-3 py-2 font-mono text-xs"
                        >
                            <span v-if="c.spf.records?.length > 1" class="ui-chip py-0 text-[10px] shrink-0"
                                >{{ t('record', 'record') }} {{ i + 1 }}</span
                            >
                            <span class="break-all flex-1 text-gray-800 dark:text-gray-100">{{ r }}</span>
                            <button
                                type="button"
                                class="ui-icon-btn -my-1"
                                :aria-label="t('Kopieer SPF-record', 'Copy SPF record')"
                                @click="copy(r, `spf${i}`)"
                            >
                                <Check v-if="copied === `spf${i}`" class="w-3.5 h-3.5 text-emerald-600" />
                                <Copy v-else class="w-3.5 h-3.5" />
                            </button>
                        </div>
                        <div v-if="c.spf.records?.length">
                            <div class="flex items-center justify-between text-xs mb-1">
                                <span class="text-gray-600 dark:text-gray-300">{{
                                    t('DNS-lookups', 'DNS lookups')
                                }}</span>
                                <span class="font-semibold tabular-nums text-gray-900 dark:text-white"
                                    >{{ c.spf.lookups ?? 0 }}/{{ c.spf.lookup_limit ?? 10 }}</span
                                >
                            </div>
                            <div
                                class="h-2 rounded-full bg-gray-200 dark:bg-gray-800 overflow-hidden"
                                role="progressbar"
                                :aria-valuenow="c.spf.lookups ?? 0"
                                aria-valuemin="0"
                                :aria-valuemax="c.spf.lookup_limit ?? 10"
                                :aria-label="t('SPF-lookups', 'SPF lookups')"
                            >
                                <div :class="['h-full rounded-full', lookupBar]" :style="{ width: `${lookupPct}%` }" />
                            </div>
                            <p class="ui-help mt-1">
                                Void lookups: {{ c.spf.void_lookups ?? 0 }}/2 ·
                                {{ t('all-mechanisme', 'all mechanism') }}:
                                <code class="font-mono">{{ c.spf.all ?? t('geen (ongeldig)', 'none (invalid)') }}</code>
                            </p>
                        </div>
                        <div v-if="spfRows.length">
                            <button
                                type="button"
                                class="ui-btn ui-btn-ghost ui-btn-sm -ml-3"
                                :aria-expanded="showTree"
                                @click="showTree = !showTree"
                            >
                                <ChevronDown
                                    :class="['w-3.5 h-3.5 transition-transform', !showTree && '-rotate-90']"
                                    aria-hidden="true"
                                />
                                {{ t('Lookup-boom', 'Lookup tree') }}
                            </button>
                            <ul v-if="showTree" class="mt-1 rounded-lg border border-hairline divide-y divide-hairline">
                                <li
                                    v-for="(row, i) in spfRows"
                                    :key="i"
                                    class="flex items-center gap-2 py-1.5 pr-3 font-mono text-xs"
                                    :style="{ paddingLeft: `${0.75 + row.depth * 1.25}rem` }"
                                >
                                    <span v-if="row.depth" class="text-gray-400" aria-hidden="true">└</span>
                                    <span class="break-all text-gray-800 dark:text-gray-100">{{ row.term }}</span>
                                    <span v-if="row.record" class="ui-chip py-0 text-[10px]"
                                        >{{ t('record', 'record') }} {{ row.record }}</span
                                    >
                                    <span
                                        v-if="row.depth === 0"
                                        class="font-sans text-[11px] text-gray-500 dark:text-gray-400"
                                        >{{
                                            row.service_key ? serviceName(row.service_key) : t('onbekend', 'unknown')
                                        }}</span
                                    >
                                    <span
                                        class="ml-auto font-sans text-[11px] tabular-nums text-gray-600 dark:text-gray-300"
                                        >{{ row.lookups }} lookup{{ row.lookups === 1 ? '' : 's' }}</span
                                    >
                                </li>
                            </ul>
                        </div>
                        <div v-if="c.spf.terms?.length" class="overflow-x-auto">
                            <table class="w-full text-xs">
                                <thead>
                                    <tr class="text-left text-gray-500 dark:text-gray-400">
                                        <th class="py-1.5 pr-3 font-medium">{{ t('Onderdeel', 'Term') }}</th>
                                        <th class="py-1.5 font-medium">{{ t('Betekenis', 'Meaning') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-hairline border-t border-hairline">
                                    <tr v-for="(tm, i) in c.spf.terms" :key="i">
                                        <td class="py-1.5 pr-3 font-mono break-all text-gray-900 dark:text-white">
                                            {{ tm.term }}
                                        </td>
                                        <td class="py-1.5 text-gray-600 dark:text-gray-300">{{ tm.explanation }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>

                    <!-- DMARC -->
                    <template v-else-if="check.key === 'dmarc'">
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ t('Gezocht op', 'Looked up at') }} <code class="font-mono">{{ c.dmarc.host }}</code>
                            <template v-if="c.dmarc.via_org_domain">
                                ·
                                {{
                                    t('gevonden via het organisatiedomein', 'found via the organisational domain')
                                }}</template
                            >
                        </p>
                        <p
                            v-if="c.dmarc.cname_chain?.length"
                            class="font-mono text-xs text-gray-600 dark:text-gray-300"
                        >
                            {{ c.dmarc.cname_chain.join(' → ') }}
                        </p>
                        <p
                            v-if="c.dmarc.record"
                            class="ui-panel-muted px-3 py-2 font-mono text-xs break-all text-gray-800 dark:text-gray-100"
                        >
                            {{ c.dmarc.record }}
                        </p>
                        <p v-else class="text-xs text-gray-500 dark:text-gray-400">
                            {{ t('Geen record.', 'No record.') }}
                        </p>
                        <div v-if="c.dmarc.tags?.length" class="overflow-x-auto">
                            <table class="w-full text-xs">
                                <thead>
                                    <tr class="text-left text-gray-500 dark:text-gray-400">
                                        <th class="py-1.5 pr-3 font-medium">Tag</th>
                                        <th class="py-1.5 pr-3 font-medium">{{ t('Waarde', 'Value') }}</th>
                                        <th class="py-1.5 font-medium">{{ t('Betekenis', 'Meaning') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-hairline border-t border-hairline">
                                    <tr v-for="tg in c.dmarc.tags" :key="tg.tag">
                                        <td class="py-1.5 pr-3 font-mono font-semibold text-gray-900 dark:text-white">
                                            {{ tg.tag }}
                                        </td>
                                        <td class="py-1.5 pr-3 font-mono break-all text-gray-800 dark:text-gray-100">
                                            {{ tg.value }}
                                        </td>
                                        <td class="py-1.5 text-gray-600 dark:text-gray-300">{{ tg.explanation }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>

                    <!-- DKIM -->
                    <template v-else-if="check.key === 'dkim'">
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{
                                t(
                                    `${c.dkim.tried ?? c.dkim.selectors?.length ?? 0} selectors geprobeerd, ${dkimFound.length} gevonden.`,
                                    `${c.dkim.tried ?? c.dkim.selectors?.length ?? 0} selectors tried, ${dkimFound.length} found.`,
                                )
                            }}
                        </p>
                        <ul v-if="dkimFound.length" class="space-y-2">
                            <li v-for="s in dkimFound" :key="s.selector" class="ui-panel-muted px-3 py-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-semibold text-gray-900 dark:text-white">{{
                                        s.selector
                                    }}</span>
                                    <span class="text-[11px] text-gray-500 dark:text-gray-400">{{
                                        via(s.source)
                                    }}</span>
                                    <span class="ui-chip py-0 text-[10px] uppercase"
                                        >{{ s.key_type }} {{ s.key_bits }}-bit</span
                                    >
                                    <span
                                        v-if="s.key_bits && s.key_bits < 2048"
                                        class="text-[11px] font-medium text-amber-700 dark:text-amber-300"
                                        >{{ t('zwakke sleutel', 'weak key') }}</span
                                    >
                                    <span
                                        v-if="s.testing"
                                        class="text-[11px] font-medium text-sky-700 dark:text-sky-300"
                                        >{{ t('testmodus (t=y)', 'test mode (t=y)') }}</span
                                    >
                                    <span
                                        v-if="s.revoked"
                                        class="text-[11px] font-medium text-red-700 dark:text-red-300"
                                        >{{ t('ingetrokken', 'revoked') }}</span
                                    >
                                </div>
                                <p
                                    v-if="s.cname_chain?.length"
                                    class="mt-1 font-mono text-[11px] break-all text-gray-600 dark:text-gray-300"
                                >
                                    {{ s.cname_chain.join(' → ') }}
                                </p>
                            </li>
                        </ul>
                        <div>
                            <button
                                type="button"
                                class="ui-btn ui-btn-ghost ui-btn-sm -ml-3"
                                :aria-expanded="showTried"
                                @click="showTried = !showTried"
                            >
                                <ChevronDown
                                    :class="['w-3.5 h-3.5 transition-transform', !showTried && '-rotate-90']"
                                    aria-hidden="true"
                                />
                                {{ t('Alle geprobeerde selectors', 'All selectors tried') }}
                            </button>
                            <ul v-if="showTried" class="mt-1 flex flex-wrap gap-1.5">
                                <li
                                    v-for="s in c.dkim.selectors ?? []"
                                    :key="s.selector"
                                    :class="[
                                        'ui-chip py-0.5 font-mono text-[11px]',
                                        s.found
                                            ? 'border-emerald-300 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200'
                                            : 'text-gray-500 dark:text-gray-400',
                                    ]"
                                >
                                    {{ s.selector }}
                                    <span class="font-sans">{{ s.found ? '✓' : '–' }}</span>
                                </li>
                            </ul>
                        </div>
                        <form class="flex gap-2 items-end max-w-md" @submit.prevent="probe">
                            <div class="flex-1">
                                <label for="vd-selector" class="ui-label">{{
                                    t('Eigen selector toevoegen', 'Add your own selector')
                                }}</label>
                                <input
                                    id="vd-selector"
                                    v-model="customSelector"
                                    class="ui-input py-2 font-mono text-xs"
                                    :placeholder="t('bijv. s1 of mail2024', 'e.g. s1 or mail2024')"
                                    autocomplete="off"
                                />
                            </div>
                            <button type="submit" class="ui-btn ui-btn-secondary ui-btn-sm" :disabled="probing">
                                <LoaderCircle v-if="probing" class="w-3.5 h-3.5 animate-spin" aria-hidden="true" />
                                <Plus v-else class="w-3.5 h-3.5" aria-hidden="true" />
                                {{ live ? t('Toevoegen', 'Add') : t('Zoeken', 'Look up') }}
                            </button>
                        </form>
                        <ul v-if="live && selectors.length" class="flex flex-wrap gap-1.5">
                            <li
                                v-for="sel in selectors"
                                :key="sel"
                                class="ui-chip py-0.5 gap-1.5 font-mono text-[11px]"
                            >
                                {{ sel }}
                                <button
                                    type="button"
                                    class="font-sans text-gray-500 hover:text-gray-900 dark:hover:text-white"
                                    :aria-label="t(`Selector ${sel} verwijderen`, `Remove selector ${sel}`)"
                                    @click="emit('remove-selector', sel)"
                                >
                                    ×
                                </button>
                            </li>
                        </ul>
                        <ul v-if="probes.length" class="space-y-1" aria-live="polite">
                            <li v-for="p in probes" :key="p.selector" class="flex items-center gap-2 text-xs">
                                <span class="font-mono">{{ p.selector }}._domainkey.{{ scan.domain }}</span>
                                <StatusBadge :status="p.found ? 'ok' : 'not_found'" />
                            </li>
                        </ul>
                    </template>

                    <!-- MX -->
                    <template v-else-if="check.key === 'mx'">
                        <div v-if="c.mx.records?.length" class="overflow-x-auto">
                            <table class="w-full text-xs">
                                <thead>
                                    <tr class="text-left text-gray-500 dark:text-gray-400">
                                        <th class="py-1.5 pr-3 font-medium">{{ t('Prio', 'Priority') }}</th>
                                        <th class="py-1.5 pr-3 font-medium">Server</th>
                                        <th class="py-1.5 pr-3 font-medium">{{ t('IP-adressen', 'IP addresses') }}</th>
                                        <th class="py-1.5 font-medium">Provider</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-hairline border-t border-hairline">
                                    <tr v-for="r in c.mx.records" :key="r.host">
                                        <td class="py-1.5 pr-3 tabular-nums">{{ r.priority }}</td>
                                        <td class="py-1.5 pr-3 font-mono break-all">{{ r.host }}</td>
                                        <td class="py-1.5 pr-3 font-mono text-gray-600 dark:text-gray-300">
                                            {{ (r.ips ?? []).join(', ') }}
                                        </td>
                                        <td class="py-1.5">{{ serviceName(r.provider_key) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-else class="text-xs text-gray-600 dark:text-gray-300">
                            {{ t('Geen MX-record', 'No MX record')
                            }}<template v-if="c.mx.implicit">
                                .
                                {{ t('Mail zou terugvallen op het A-record', 'Mail would fall back to the A record') }}
                                <code class="font-mono">{{ c.mx.a_records?.join(', ') }}</code></template
                            >. Null MX: {{ c.mx.null_mx ? t('ja', 'yes') : t('nee', 'no') }}.
                        </p>
                    </template>

                    <!-- MTA-STS -->
                    <template v-else-if="check.key === 'mta_sts'">
                        <p
                            v-if="c.mta_sts.error"
                            class="ui-panel-muted px-3 py-2 text-xs text-gray-600 dark:text-gray-300"
                        >
                            <span class="inline-block first-letter:uppercase">{{ c.mta_sts.error }}</span>
                            {{ t('bij', 'at') }}
                            <code class="font-mono break-all">{{ c.mta_sts.policy_url }}</code>.
                            <template v-if="c.mta_sts.status === 'error'">{{
                                t(
                                    'Dit zegt niets over of MTA-STS bestaat; scan later opnieuw.',
                                    'This says nothing about whether MTA-STS exists; scan again later.',
                                )
                            }}</template>
                        </p>
                        <p
                            v-if="c.mta_sts.txt"
                            class="ui-panel-muted px-3 py-2 font-mono text-xs break-all text-gray-800 dark:text-gray-100"
                        >
                            _mta-sts TXT {{ c.mta_sts.txt }}
                        </p>
                        <dl v-if="c.mta_sts.policy" class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-xs">
                            <dt class="text-gray-500 dark:text-gray-400">{{ t('Modus', 'Mode') }}</dt>
                            <dd class="font-mono">{{ c.mta_sts.policy.mode }}</dd>
                            <dt class="text-gray-500 dark:text-gray-400">{{ t('MX-patronen', 'MX patterns') }}</dt>
                            <dd class="font-mono break-all">{{ c.mta_sts.policy.mx.join(', ') }}</dd>
                            <dt class="text-gray-500 dark:text-gray-400">max_age</dt>
                            <dd class="font-mono">{{ c.mta_sts.policy.max_age }} s</dd>
                        </dl>
                        <ul v-if="c.mta_sts.policy && mxHosts.length" class="space-y-1 text-xs">
                            <li v-for="h in mxHosts" :key="h" class="flex flex-wrap items-center gap-2">
                                <span class="font-mono break-all">{{ h }}</span>
                                <StatusBadge
                                    :status="stsMatches(h) ? 'ok' : 'warning'"
                                    :label="
                                        stsMatches(h)
                                            ? t('past bij het beleid', 'matches the policy')
                                            : t('staat niet in het beleid', 'not in the policy')
                                    "
                                />
                            </li>
                        </ul>
                        <p v-if="!c.mta_sts.txt && !c.mta_sts.error" class="text-xs text-gray-500 dark:text-gray-400">
                            {{
                                t(
                                    'Afdwingen dat andere mailservers alleen versleuteld afleveren. Optioneel.',
                                    'Make other mail servers deliver over an encrypted connection only. Optional.',
                                )
                            }}
                        </p>
                    </template>

                    <!-- TLS-RPT -->
                    <template v-else-if="check.key === 'tls_rpt'">
                        <p
                            v-if="c.tls_rpt.record"
                            class="ui-panel-muted px-3 py-2 font-mono text-xs break-all text-gray-800 dark:text-gray-100"
                        >
                            _smtp._tls TXT {{ c.tls_rpt.record }}
                        </p>
                        <p v-else class="text-xs text-gray-500 dark:text-gray-400">
                            {{
                                t(
                                    'Rapporten over mislukte versleutelde aflevering. Optioneel, handig samen met MTA-STS.',
                                    'Reports about failed encrypted delivery. Optional, useful together with MTA-STS.',
                                )
                            }}
                        </p>
                    </template>

                    <!-- BIMI -->
                    <template v-else-if="check.key === 'bimi'">
                        <p
                            v-if="c.bimi.record"
                            class="ui-panel-muted px-3 py-2 font-mono text-xs break-all text-gray-800 dark:text-gray-100"
                        >
                            default._bimi TXT {{ c.bimi.record }}
                        </p>
                        <p v-if="c.bimi.record" class="text-xs text-gray-600 dark:text-gray-300">
                            Logo: <span class="font-mono break-all">{{ c.bimi.svg_url }}</span> ·
                            {{ t('VMC-certificaat', 'VMC certificate') }}:
                            {{ c.bimi.vmc ? t('ja', 'yes') : t('nee', 'no') }}
                        </p>
                        <p v-else class="text-xs text-gray-500 dark:text-gray-400">
                            {{
                                t(
                                    'Toont uw logo in de inbox van de ontvanger. Werkt alleen met DMARC op quarantine of reject.',
                                    "Shows your logo in the recipient's inbox. Only works with DMARC on quarantine or reject.",
                                )
                            }}
                        </p>
                    </template>

                    <!-- DNSSEC -->
                    <template v-else-if="check.key === 'dnssec'">
                        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-xs">
                            <dt class="text-gray-500 dark:text-gray-400">Nameservers</dt>
                            <dd class="font-mono break-all">{{ (c.dnssec.nameservers ?? []).join(', ') }}</dd>
                            <dt class="text-gray-500 dark:text-gray-400">DS-record</dt>
                            <dd class="font-mono break-all">
                                {{ (c.dnssec.ds ?? []).join(' · ') || t('geen', 'none') }}
                            </dd>
                        </dl>
                    </template>
                </div>
            </article>
        </div>
    </section>
</template>
