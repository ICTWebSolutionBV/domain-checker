<script setup>
import { computed, ref, watch } from 'vue'
import { ChevronRight, LoaderCircle, Search, ShieldCheck, ShieldOff } from '@lucide/vue'
import { serviceFor } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'
import RecordBlock from './RecordBlock.vue'

// The raw data of one protocol: records, SPF lookup tree, DMARC tags, DKIM selectors, ...
const props = defineProps({
    checkKey: { type: String, required: true },
    check: { type: Object, required: true },
    domain: { type: String, required: true },
})

const th = 'px-2.5 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400'
const td = 'px-2.5 py-1.5 align-top'

// ── SPF ──
const spfTreeOpen = ref(true)
const spfRows = computed(() => {
    const rows = []
    const walk = (nodes, depth) =>
        nodes.forEach((n) => {
            rows.push({ ...n, depth })
            walk(n.children ?? [], depth + 1)
        })
    walk(props.check.tree ?? [], 0)
    return rows
})
const spfMulti = computed(() => (props.check.records?.length ?? 0) > 1)
const spfBar = computed(() => {
    const { lookups = 0, lookup_limit: limit = 10 } = props.check
    const tone = lookups > limit ? 'bg-red-500' : lookups >= limit - 1 ? 'bg-amber-500' : 'bg-emerald-500'
    return { pct: Math.min(100, (lookups / limit) * 100), tone, lookups, limit }
})

// ── DKIM ──
const sourceLabel = computed(() => ({
    mx: t('via MX', 'via MX'),
    spf: t('via SPF', 'via SPF'),
    list: t('standaardlijst', 'default list'),
    custom: t('eigen selector', 'custom selector'),
}))
const found = computed(() => (props.check.selectors ?? []).filter((s) => s.found))
const showTried = ref(false)
const selectorInput = ref('')
const selectorError = ref('')
const lookingUp = ref(false)
const custom = ref([])
watch(
    () => props.domain,
    () => (custom.value = []),
)

function lookupSelector() {
    const name = selectorInput.value.trim().toLowerCase()
    selectorError.value = ''
    if (!/^[a-z0-9]([a-z0-9._-]{0,62})$/.test(name)) {
        selectorError.value = t(
            'Gebruik alleen letters, cijfers, punt, streepje of underscore.',
            'Use only letters, digits, dots, hyphens or underscores.',
        )
        return
    }
    lookingUp.value = true
    // Demo: a fake 800 ms DNS lookup. Only selectors that are already in the scan exist.
    setTimeout(() => {
        const hit = found.value.find((s) => s.selector === name)
        custom.value = [
            hit ? { ...hit, source: 'custom' } : { selector: name, found: false, source: 'custom' },
            ...custom.value.filter((c) => c.selector !== name),
        ]
        lookingUp.value = false
        selectorInput.value = ''
    }, 800)
}

// ── MTA-STS ──
const maxAgeDays = computed(() => (props.check.policy ? Math.round(props.check.policy.max_age / 86400) : null))
</script>

<template>
    <div class="space-y-3 text-[13px]">
        <!-- SPF -->
        <template v-if="checkKey === 'spf'">
            <div class="space-y-1.5">
                <p class="ui-section-title">
                    {{ t(spfMulti ? 'Ruwe records' : 'Ruwe record', spfMulti ? 'Raw records' : 'Raw record') }} · @ TXT
                </p>
                <RecordBlock
                    v-for="(r, i) in check.records"
                    :key="i"
                    :label="spfMulti ? t(`Record ${i + 1}`, `Record ${i + 1}`) : null"
                    :value="r"
                />
                <p v-if="!check.records?.length" class="text-xs italic text-gray-500">
                    {{ t('Geen SPF-record gevonden.', 'No SPF record found.') }}
                </p>
            </div>
            <div v-if="check.records?.length" class="rounded-lg border border-hairline">
                <div
                    :class="[
                        'flex flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2',
                        spfTreeOpen && spfRows.length && 'border-b border-hairline',
                    ]"
                >
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 text-xs font-semibold text-gray-800 dark:text-gray-200"
                        :aria-expanded="spfTreeOpen"
                        @click="spfTreeOpen = !spfTreeOpen"
                    >
                        <ChevronRight :class="['w-3.5 h-3.5 transition-transform', spfTreeOpen && 'rotate-90']" />
                        {{ t('Lookup-boom', 'Lookup tree') }}
                    </button>
                    <div class="flex items-center gap-2 flex-1 min-w-[180px]">
                        <div
                            class="h-2 flex-1 rounded-full bg-gray-200 dark:bg-gray-800 overflow-hidden"
                            role="progressbar"
                            :aria-valuenow="spfBar.lookups"
                            aria-valuemin="0"
                            :aria-valuemax="spfBar.limit"
                            :aria-label="t('DNS-lookups', 'DNS lookups')"
                        >
                            <div :class="['h-full rounded-full', spfBar.tone]" :style="{ width: `${spfBar.pct}%` }" />
                        </div>
                        <span class="font-mono text-xs tabular-nums text-gray-900 dark:text-white">
                            {{ spfBar.lookups }}/{{ spfBar.limit }}
                        </span>
                    </div>
                    <span class="text-xs text-gray-500 dark:text-gray-400">
                        void lookups <span class="font-mono">{{ check.void_lookups }}</span>/2 · all
                        <span class="font-mono">{{ check.all ?? '—' }}</span>
                    </span>
                </div>
                <ul v-if="spfTreeOpen && spfRows.length" class="font-mono text-xs py-1">
                    <li
                        v-for="(row, i) in spfRows"
                        :key="i"
                        class="flex items-center gap-2 px-3 py-1 hover:bg-gray-50 dark:hover:bg-gray-800/40"
                    >
                        <span :style="{ paddingLeft: `${row.depth * 18}px` }" class="flex items-center gap-1.5 min-w-0">
                            <span class="text-gray-400 select-none" aria-hidden="true">{{
                                row.depth ? '└─' : '├─'
                            }}</span>
                            <span v-if="spfMulti && row.record" class="text-[10px] text-gray-500"
                                >#{{ row.record }}</span
                            >
                            <span class="truncate text-gray-900 dark:text-gray-100">{{ row.term }}</span>
                        </span>
                        <span
                            v-if="row.depth === 0"
                            :class="[
                                'font-sans text-[10px] px-1.5 py-px rounded border',
                                row.service_key
                                    ? 'border-hairline text-gray-600 dark:text-gray-300'
                                    : 'border-dashed border-gray-400 text-gray-500',
                            ]"
                        >
                            {{ row.service_key ? serviceFor(row.service_key).name : t('onbekend', 'unknown') }}
                        </span>
                        <span class="ml-auto tabular-nums text-gray-500 dark:text-gray-400 whitespace-nowrap">
                            {{ row.lookups }} lookup{{ row.lookups === 1 ? '' : 's' }}
                        </span>
                    </li>
                </ul>
            </div>
        </template>

        <!-- DMARC -->
        <template v-else-if="checkKey === 'dmarc'">
            <div class="space-y-1.5">
                <p class="ui-section-title">
                    {{ t('Ruwe record', 'Raw record') }} ·
                    <span class="font-mono normal-case tracking-normal">{{ check.host }}</span> TXT
                </p>
                <RecordBlock v-if="check.record" :value="check.record" />
                <p v-else class="text-xs italic text-gray-500">
                    {{
                        t(
                            `Geen record op ${check.host}${check.via_org_domain ? '' : ' en niet op het organisatiedomein'}.`,
                            `No record at ${check.host}${check.via_org_domain ? '' : ' and none at the organisational domain'}.`,
                        )
                    }}
                </p>
                <p v-if="check.via_org_domain" class="text-xs text-gray-500">
                    {{ t('Gevonden via het organisatiedomein.', 'Found via the organisational domain.') }}
                </p>
                <p v-if="check.cname_chain?.length" class="font-mono text-xs text-gray-500">
                    CNAME: {{ check.cname_chain.join(' → ') }}
                </p>
            </div>
            <div v-if="check.tags?.length" class="rounded-lg border border-hairline overflow-x-auto">
                <table class="w-full min-w-[540px] text-xs">
                    <thead class="bg-gray-50 dark:bg-gray-950/50 border-b border-hairline">
                        <tr>
                            <th :class="th">Tag</th>
                            <th :class="th">{{ t('Waarde', 'Value') }}</th>
                            <th :class="th">{{ t('Betekenis', 'Meaning') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-hairline">
                        <tr v-for="tg in check.tags" :key="tg.tag">
                            <td :class="[td, 'font-mono font-semibold text-gray-900 dark:text-white']">{{ tg.tag }}</td>
                            <td :class="[td, 'font-mono text-gray-800 dark:text-gray-200 break-all']">
                                {{ tg.value }}
                            </td>
                            <td :class="[td, 'text-gray-600 dark:text-gray-400 min-w-[200px]']">
                                {{ tg.explanation }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- DKIM -->
        <template v-else-if="checkKey === 'dkim'">
            <template v-if="check.tried">
                <div class="rounded-lg border border-hairline overflow-x-auto">
                    <table class="w-full min-w-[540px] text-xs">
                        <thead class="bg-gray-50 dark:bg-gray-950/50 border-b border-hairline">
                            <tr>
                                <th :class="th">Selector</th>
                                <th :class="th">{{ t('Bron', 'Source') }}</th>
                                <th :class="th">{{ t('Sleutel', 'Key') }}</th>
                                <th :class="th">{{ t('Vlaggen', 'Flags') }}</th>
                                <th :class="th">{{ t('CNAME-keten', 'CNAME chain') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-hairline">
                            <tr v-for="s in [...custom, ...found]" :key="`${s.source}-${s.selector}`">
                                <td :class="[td, 'font-mono font-semibold text-gray-900 dark:text-white']">
                                    {{ s.selector }}
                                </td>
                                <td :class="[td, 'text-gray-500 whitespace-nowrap']">{{ sourceLabel[s.source] }}</td>
                                <template v-if="s.found">
                                    <td :class="[td, 'font-mono whitespace-nowrap']">
                                        {{ s.key_type?.toUpperCase() }} {{ s.key_bits }}
                                        <span
                                            v-if="s.key_bits && s.key_bits < 2048"
                                            class="text-amber-700 dark:text-amber-300"
                                        >
                                            {{ t('(zwak)', '(weak)') }}
                                        </span>
                                    </td>
                                    <td :class="[td, 'whitespace-nowrap']">
                                        <span v-if="s.revoked" class="text-red-700 dark:text-red-300">{{
                                            t('ingetrokken', 'revoked')
                                        }}</span>
                                        <span v-else-if="s.testing" class="text-amber-700 dark:text-amber-300"
                                            >t=y</span
                                        >
                                        <span v-else class="text-gray-400">—</span>
                                    </td>
                                    <td
                                        :class="[
                                            td,
                                            'font-mono text-gray-600 dark:text-gray-400 break-all min-w-[240px]',
                                        ]"
                                    >
                                        <template v-if="s.cname_chain?.length > 1">
                                            <span v-for="(hop, i) in s.cname_chain" :key="i" class="block">
                                                <span v-if="i" class="text-gray-400" aria-hidden="true">→ </span
                                                >{{ hop }}
                                            </span>
                                        </template>
                                        <span v-else class="text-gray-400">{{ t('direct TXT', 'direct TXT') }}</span>
                                    </td>
                                </template>
                                <td v-else :class="[td, 'text-amber-700 dark:text-amber-300']" colspan="3">
                                    {{ t('Niet gevonden op', 'Not found at') }}
                                    <span class="font-mono">{{ s.selector }}._domainkey.{{ domain }}</span>
                                </td>
                            </tr>
                            <tr v-if="!found.length && !custom.length">
                                <td :class="[td, 'text-gray-500 italic']" colspan="5">
                                    {{
                                        t(
                                            `Geen van de ${check.tried} geprobeerde selectors gaf een sleutel. Gebruikt de klant een eigen selector? Zoek die hieronder op.`,
                                            `None of the ${check.tried} selectors tried returned a key. Does the customer use a custom selector? Look it up below.`,
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <form class="flex flex-wrap items-start gap-2" @submit.prevent="lookupSelector">
                    <label for="vc-selector" class="sr-only">{{ t('Eigen selector', 'Custom selector') }}</label>
                    <div class="flex items-center gap-0 ui-field-shell px-2.5 flex-1 min-w-[220px] max-w-md">
                        <input
                            id="vc-selector"
                            v-model="selectorInput"
                            type="text"
                            :placeholder="t('eigen selector, bijv. s2024', 'custom selector, e.g. s2024')"
                            autocomplete="off"
                            spellcheck="false"
                            class="flex-1 min-w-0 bg-transparent py-1.5 font-mono text-xs outline-none text-gray-900 dark:text-white placeholder:text-gray-400"
                            :aria-invalid="!!selectorError"
                            aria-describedby="vc-selector-help"
                        />
                        <span class="font-mono text-xs text-gray-400 truncate">._domainkey.{{ domain }}</span>
                    </div>
                    <button
                        type="submit"
                        class="ui-btn ui-btn-secondary ui-btn-sm"
                        :disabled="lookingUp || !selectorInput"
                    >
                        <LoaderCircle v-if="lookingUp" class="w-3.5 h-3.5 animate-spin" />
                        <Search v-else class="w-3.5 h-3.5" />
                        {{ t('Selector toevoegen', 'Add selector') }}
                    </button>
                    <p
                        id="vc-selector-help"
                        :class="[
                            'basis-full text-xs',
                            selectorError ? 'text-red-700 dark:text-red-300' : 'text-gray-500',
                        ]"
                    >
                        {{
                            selectorError ||
                            t(
                                `${check.tried} selectors geprobeerd, ${found.length} gevonden.`,
                                `${check.tried} selectors tried, ${found.length} found.`,
                            )
                        }}
                        <button
                            v-if="!selectorError"
                            type="button"
                            class="text-indigo-600 dark:text-indigo-400 hover:underline"
                            :aria-expanded="showTried"
                            @click="showTried = !showTried"
                        >
                            {{
                                showTried
                                    ? t('Verberg geprobeerde selectors', 'Hide selectors tried')
                                    : t('Toon geprobeerde selectors', 'Show selectors tried')
                            }}
                        </button>
                    </p>
                </form>
                <ul v-if="showTried" class="flex flex-wrap gap-1">
                    <li
                        v-for="s in check.selectors"
                        :key="s.selector"
                        :title="sourceLabel[s.source]"
                        :class="[
                            'font-mono text-[11px] px-1.5 py-0.5 rounded border',
                            s.found
                                ? 'border-emerald-300 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300'
                                : 'border-hairline text-gray-500',
                        ]"
                    >
                        {{ s.selector
                        }}<span class="sr-only">{{
                            s.found ? t(' (gevonden)', ' (found)') : t(' (niet gevonden)', ' (not found)')
                        }}</span>
                    </li>
                </ul>
            </template>
        </template>

        <!-- MX -->
        <template v-else-if="checkKey === 'mx'">
            <div v-if="check.records?.length" class="rounded-lg border border-hairline overflow-x-auto">
                <table class="w-full min-w-[540px] text-xs">
                    <thead class="bg-gray-50 dark:bg-gray-950/50 border-b border-hairline">
                        <tr>
                            <th :class="th">Prio</th>
                            <th :class="th">Host</th>
                            <th :class="th">{{ t('IP-adressen', 'IP addresses') }}</th>
                            <th :class="th">{{ t('Provider', 'Provider') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-hairline font-mono">
                        <tr v-for="r in check.records" :key="r.host">
                            <td :class="[td, 'tabular-nums']">{{ r.priority }}</td>
                            <td :class="[td, 'text-gray-900 dark:text-white break-all']">{{ r.host }}</td>
                            <td :class="[td, 'text-gray-600 dark:text-gray-400']">
                                <span v-for="ip in r.ips" :key="ip" class="block">{{ ip }}</span>
                            </td>
                            <td :class="[td, 'font-sans whitespace-nowrap']">{{ serviceFor(r.provider_key).name }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="space-y-1 text-xs text-gray-600 dark:text-gray-400">
                <p>
                    {{
                        t(
                            `Geen MX-record${check.null_mx ? ' (null MX aanwezig)' : ''}.`,
                            `No MX record${check.null_mx ? ' (null MX present)' : ''}.`,
                        )
                    }}
                </p>
                <p v-if="check.implicit">
                    {{ t('Ontvangers vallen terug op het A-record:', 'Receivers fall back to the A record:') }}
                    <span class="font-mono text-gray-900 dark:text-white">{{ check.a_records?.join(', ') }}</span>
                </p>
            </div>
            <p class="text-xs text-gray-500">
                {{ t('STARTTLS-test:', 'STARTTLS test:') }}
                <span class="font-mono">{{
                    check.starttls === 'skipped' ? t('overgeslagen (alleen DNS)', 'skipped (DNS only)') : check.starttls
                }}</span>
            </p>
        </template>

        <!-- MTA-STS -->
        <template v-else-if="checkKey === 'mta_sts'">
            <div
                v-if="check.error"
                class="rounded-lg border border-dashed border-gray-300 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 px-3 py-2 text-xs text-gray-600 dark:text-gray-300"
            >
                <span class="font-semibold">{{ t('Kon niet controleren:', 'Could not check:') }}</span>
                {{ check.error }}
                {{ t('bij', 'at') }}
                <span class="font-mono break-all">{{ check.policy_url }}</span>.
                {{ t('Dit zegt niets over of MTA-STS bestaat.', 'This says nothing about whether MTA-STS exists.') }}
            </div>
            <RecordBlock v-if="check.txt" :host="`_mta-sts.${domain}`" type="TXT" :value="check.txt" />
            <p v-else-if="!check.error" class="text-xs italic text-gray-500">
                {{ t('Geen TXT-record op', 'No TXT record at') }} <span class="font-mono">_mta-sts.{{ domain }}</span
                >.
            </p>
            <dl v-if="check.policy" class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-xs">
                <dt class="text-gray-500">{{ t('Beleid', 'Policy') }}</dt>
                <dd class="font-mono break-all">{{ check.policy_url }}</dd>
                <dt class="text-gray-500">mode</dt>
                <dd class="font-mono">{{ check.policy.mode }}</dd>
                <dt class="text-gray-500">mx</dt>
                <dd class="font-mono">{{ check.policy.mx.join(', ') }}</dd>
                <dt class="text-gray-500">max_age</dt>
                <dd class="font-mono">{{ check.policy.max_age }} ({{ maxAgeDays }} {{ t('dagen', 'days') }})</dd>
            </dl>
        </template>

        <!-- TLS-RPT -->
        <template v-else-if="checkKey === 'tls_rpt'">
            <RecordBlock v-if="check.record" :host="`_smtp._tls.${domain}`" type="TXT" :value="check.record" />
            <p v-else class="text-xs italic text-gray-500">
                {{ t('Geen TXT-record op', 'No TXT record at') }} <span class="font-mono">_smtp._tls.{{ domain }}</span
                >.
            </p>
        </template>

        <!-- BIMI -->
        <template v-else-if="checkKey === 'bimi'">
            <RecordBlock v-if="check.record" :host="`default._bimi.${domain}`" type="TXT" :value="check.record" />
            <p v-else class="text-xs italic text-gray-500">
                {{ t('Geen TXT-record op', 'No TXT record at') }}
                <span class="font-mono">default._bimi.{{ domain }}</span
                >.
            </p>
            <dl v-if="check.record" class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-xs">
                <dt class="text-gray-500">Logo (SVG)</dt>
                <dd class="font-mono break-all">{{ check.svg_url ?? '—' }}</dd>
                <dt class="text-gray-500">VMC</dt>
                <dd>{{ check.vmc ? t('aanwezig', 'present') : t('geen certificaat', 'no certificate') }}</dd>
            </dl>
        </template>

        <!-- DNSSEC -->
        <template v-else-if="checkKey === 'dnssec'">
            <p class="flex items-center gap-1.5 text-xs">
                <ShieldCheck v-if="check.enabled" class="w-3.5 h-3.5 text-emerald-600" aria-hidden="true" />
                <ShieldOff v-else class="w-3.5 h-3.5 text-amber-600" aria-hidden="true" />
                {{
                    check.enabled
                        ? t('Ondertekend, DS-record bij de parent', 'Signed, DS record at the parent')
                        : t('Niet ondertekend: geen DS-record bij de parent', 'Not signed: no DS record at the parent')
                }}
            </p>
            <RecordBlock v-for="ds in check.ds" :key="ds" :host="domain" type="DS" :value="ds" />
            <p class="text-xs text-gray-500">
                {{ t('Nameservers:', 'Nameservers:') }}
                <span class="font-mono text-gray-800 dark:text-gray-200">{{ check.nameservers?.join(', ') }}</span>
            </p>
        </template>
    </div>
</template>
