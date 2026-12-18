<script setup>
import { computed, ref } from 'vue'
import { ArrowRight, Check, LoaderCircle, Plus, TimerOff } from '@lucide/vue'
import { serviceFor, statusMeta } from '@/composables/useMailCheckMeta'
import CopyField from './CopyField.vue'
import FindingCard from './FindingCard.vue'
import SpfNode from './SpfNode.vue'
import { t } from '@/composables/useMailCheckI18n'
import { goal, statusTone } from './helpers'

// Slide-over content for one protocol: Nu → Doel, all its findings, then records and the technical detail.
const props = defineProps({
    scan: { type: Object, required: true },
    checkKey: { type: String, required: true },
})

const c = computed(() => props.scan.checks[props.checkKey])
const g = computed(() => goal(props.scan, props.checkKey))
const tone = computed(() => statusTone(c.value.status))
const d = computed(() => props.scan.domain)
const findings = computed(() => props.scan.findings.filter((f) => f.check === props.checkKey))

// ── DKIM: own selector (demo: fake lookup, found only if the scan already had it) ──
const source = (key) => ({ mx: 'MX', spf: 'SPF', list: t('lijst', 'list'), eigen: t('eigen', 'own') })[key]
const found = computed(() => c.value.selectors?.filter((s) => s.found) ?? [])
const missed = computed(() => c.value.selectors?.filter((s) => !s.found) ?? [])
const own = ref([])
const selector = ref('')
const looking = ref(false)
function addSelector() {
    const name = selector.value.trim().toLowerCase()
    if (!name || looking.value) return
    looking.value = true
    setTimeout(() => {
        const known = c.value.selectors.find((s) => s.selector === name)
        own.value.unshift(known ? { ...known, source: 'eigen' } : { selector: name, found: false, source: 'eigen' })
        selector.value = ''
        looking.value = false
    }, 800)
}

const maxAge = (s) => t(`${Math.round(s / 86400)} dagen`, `${Math.round(s / 86400)} days`)
</script>

<template>
    <!-- Nu → Doel -->
    <section class="ui-card p-4">
        <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">{{ c.summary }}</p>
        <div v-if="!g.na" class="mt-3 grid grid-cols-[1fr_auto_1fr] items-center gap-3">
            <div :class="['rounded-xl px-3 py-2', g.met ? 'bg-emerald-50 dark:bg-emerald-950/30' : tone.bg]">
                <p class="ui-section-title">{{ t('Nu', 'Now') }}</p>
                <p :class="['font-semibold text-sm mt-0.5', g.met ? 'text-gray-900 dark:text-white' : tone.text]">
                    {{ g.now }}
                </p>
            </div>
            <ArrowRight class="w-4 h-4 text-gray-400" aria-hidden="true" />
            <div class="rounded-xl px-3 py-2 border border-dashed border-emerald-300 dark:border-emerald-800">
                <p class="ui-section-title">{{ t('Doel', 'Target') }}</p>
                <p class="font-semibold text-sm mt-0.5 text-gray-900 dark:text-white flex items-center gap-1">
                    <Check v-if="g.met" class="w-3.5 h-3.5 text-emerald-600" :aria-label="t('bereikt', 'reached')" />
                    {{ g.target ?? t('Geen actie nodig', 'No action needed') }}
                </p>
            </div>
        </div>
    </section>

    <!-- Findings -->
    <section v-if="findings.length">
        <h3 class="ui-section-title mb-2">{{ t('Bevindingen', 'Findings') }}</h3>
        <div class="space-y-3">
            <FindingCard v-for="f in findings" :key="f.id" :finding="f" />
        </div>
    </section>

    <!-- ── SPF ── -->
    <template v-if="checkKey === 'spf'">
        <section>
            <h3 class="ui-section-title mb-2">
                {{
                    c.records.length > 1
                        ? t(`${c.records.length} records op ${d}`, `${c.records.length} records on ${d}`)
                        : t(`Record op ${d}`, `Record on ${d}`)
                }}
            </h3>
            <div class="space-y-2">
                <CopyField
                    v-for="(r, i) in c.records"
                    :key="i"
                    :value="r"
                    type="TXT"
                    :host="c.records.length > 1 ? `record ${i + 1}` : '@'"
                />
            </div>
        </section>
        <section v-if="c.tree.length">
            <div class="flex items-baseline justify-between mb-2">
                <h3 class="ui-section-title">{{ t('Lookup-boom', 'Lookup tree') }}</h3>
                <span class="text-xs tabular-nums text-gray-600 dark:text-gray-300">
                    <strong>{{ c.lookups }}</strong> {{ t('van', 'of') }} {{ c.lookup_limit }}
                </span>
            </div>
            <div
                class="h-2 rounded-full bg-gray-100 dark:bg-gray-800 overflow-hidden mb-3"
                role="progressbar"
                :aria-valuenow="c.lookups"
                :aria-valuemax="c.lookup_limit"
                :aria-label="t('DNS-lookups', 'DNS lookups')"
            >
                <div
                    :class="['h-full rounded-full', tone.dot]"
                    :style="{ width: `${Math.min(100, (c.lookups / c.lookup_limit) * 100)}%` }"
                />
            </div>
            <ul class="ui-card px-3 py-1.5">
                <template v-for="(node, i) in c.tree" :key="i">
                    <li v-if="node.record && node.record !== c.tree[i - 1]?.record" class="ui-section-title pt-2">
                        Record {{ node.record }}
                    </li>
                    <SpfNode :node="node" />
                </template>
            </ul>
            <p class="ui-help mt-2">
                {{
                    t(
                        'Elke include, a, mx, ptr, exists en redirect telt mee, ook in de onderliggende records.',
                        'Every include, a, mx, ptr, exists and redirect counts, including those in nested records.',
                    )
                }}
            </p>
        </section>
    </template>

    <!-- ── DMARC ── -->
    <template v-else-if="checkKey === 'dmarc'">
        <section>
            <h3 class="ui-section-title mb-2">{{ t('Record op', 'Record on') }} {{ c.host }}</h3>
            <CopyField v-if="c.record" :value="c.record" type="TXT" host="_dmarc" />
            <p v-else class="ui-panel-muted px-3 py-2.5 text-sm text-gray-600 dark:text-gray-300">
                {{ t('Geen record gevonden', 'No record found')
                }}{{
                    c.via_org_domain
                        ? ''
                        : t(', ook niet op het organisatiedomein', ', not on the organisational domain either')
                }}.
            </p>
        </section>
        <section v-if="c.tags.length">
            <h3 class="ui-section-title mb-2">{{ t('Tags uitgelegd', 'Tags explained') }}</h3>
            <table class="w-full text-sm ui-card overflow-hidden">
                <tbody>
                    <tr
                        v-for="tag in c.tags"
                        :key="tag.tag"
                        class="border-t border-hairline first:border-t-0 align-top"
                    >
                        <th scope="row" class="px-3 py-2 text-left font-mono text-xs text-gray-500 w-14">
                            {{ tag.tag }}
                        </th>
                        <td class="px-3 py-2">
                            <code class="font-mono text-xs text-gray-900 dark:text-gray-100 break-all">{{
                                tag.value
                            }}</code>
                            <p class="text-xs text-gray-600 dark:text-gray-400 mt-0.5">{{ tag.explanation }}</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
    </template>

    <!-- ── DKIM ── -->
    <template v-else-if="checkKey === 'dkim' && !g.na">
        <section>
            <h3 class="ui-section-title mb-2">
                {{
                    t(
                        `Selectors (${found.length} van ${c.tried + own.length} gevonden)`,
                        `Selectors (${found.length} of ${c.tried + own.length} found)`,
                    )
                }}
            </h3>
            <div class="ui-card overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="ui-card-header text-left text-gray-500">
                        <tr>
                            <th class="px-3 py-2 font-medium">Selector</th>
                            <th class="px-3 py-2 font-medium">{{ t('Bron', 'Source') }}</th>
                            <th class="px-3 py-2 font-medium">{{ t('Sleutel', 'Key') }}</th>
                            <th class="px-3 py-2 font-medium">{{ t('CNAME-keten', 'CNAME chain') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="s in [...own, ...found]"
                            :key="`${s.source}-${s.selector}`"
                            class="border-t border-hairline align-top"
                        >
                            <td class="px-3 py-2 font-mono font-semibold text-gray-900 dark:text-white">
                                {{ s.selector }}
                            </td>
                            <td class="px-3 py-2 text-gray-600 dark:text-gray-300">{{ source(s.source) }}</td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <template v-if="s.found">
                                    <span
                                        :class="
                                            s.key_bits < 2048
                                                ? 'text-amber-700 dark:text-amber-300 font-semibold'
                                                : 'text-gray-900 dark:text-gray-100'
                                        "
                                    >
                                        {{ s.key_type.toUpperCase() }} {{ s.key_bits }}
                                    </span>
                                    <span v-if="s.testing" class="block text-amber-700 dark:text-amber-300"
                                        >t=y (test)</span
                                    >
                                    <span v-if="s.revoked" class="block text-gray-500">{{
                                        t('ingetrokken', 'revoked')
                                    }}</span>
                                </template>
                                <span v-else class="text-gray-500">{{ t('niet gevonden', 'not found') }}</span>
                            </td>
                            <td class="px-3 py-2 font-mono text-[11px] text-gray-600 dark:text-gray-400 break-all">
                                <template v-if="s.cname_chain?.length > 1">
                                    <span v-for="(h, i) in s.cname_chain.slice(1)" :key="h" class="block"
                                        >{{ i ? '→ ' : '' }}{{ h }}</span
                                    >
                                </template>
                                <template v-else-if="s.found">{{ t('TXT direct', 'TXT, direct') }}</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <details class="mt-2 text-xs text-gray-600 dark:text-gray-400">
                <summary class="cursor-pointer py-1 font-medium">
                    {{ t(`${missed.length} selectors niet gevonden`, `${missed.length} selectors not found`) }}
                </summary>
                <p class="font-mono leading-6 mt-1">
                    <span v-for="s in missed" :key="s.selector" class="mr-2">{{ s.selector }}</span>
                </p>
            </details>
        </section>
        <section>
            <h3 class="ui-section-title mb-2">{{ t('Eigen selector proberen', 'Try your own selector') }}</h3>
            <form class="flex gap-2" @submit.prevent="addSelector">
                <label for="vb-selector" class="sr-only">Selector</label>
                <input
                    id="vb-selector"
                    v-model="selector"
                    class="ui-input py-2 font-mono"
                    :placeholder="t('bijv. s1 of mail2026', 'e.g. s1 or mail2026')"
                    autocomplete="off"
                />
                <button type="submit" class="ui-btn ui-btn-secondary ui-btn-sm" :aria-busy="looking">
                    <LoaderCircle v-if="looking" class="w-3.5 h-3.5 animate-spin" aria-hidden="true" />
                    <Plus v-else class="w-3.5 h-3.5" aria-hidden="true" />
                    {{ t('Controleren', 'Check') }}
                </button>
            </form>
            <p class="ui-help mt-1.5">
                {{ t('We vragen', 'We look up') }} <span class="font-mono">&lt;selector&gt;._domainkey.{{ d }}</span
                >{{ t(' op.', '.') }}
            </p>
        </section>
    </template>

    <!-- ── MX ── -->
    <template v-else-if="checkKey === 'mx'">
        <section v-if="c.records.length">
            <h3 class="ui-section-title mb-2">MX-records</h3>
            <div class="ui-card overflow-x-auto">
                <table class="w-full text-xs">
                    <tbody>
                        <tr
                            v-for="r in c.records"
                            :key="r.host"
                            class="border-t border-hairline first:border-t-0 align-top"
                        >
                            <td class="px-3 py-2 tabular-nums text-gray-500 w-10">{{ r.priority }}</td>
                            <td class="px-3 py-2">
                                <span class="font-mono text-gray-900 dark:text-gray-100 break-all">{{ r.host }}</span>
                                <span class="block font-mono text-[11px] text-gray-500 mt-0.5">{{
                                    r.ips.join(' · ')
                                }}</span>
                            </td>
                            <td class="px-3 py-2 text-right text-gray-600 dark:text-gray-300 whitespace-nowrap">
                                {{ serviceFor(r.provider_key).name }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <section v-else>
            <h3 class="ui-section-title mb-2">{{ t('Geen MX-record', 'No MX record') }}</h3>
            <p class="ui-panel-muted px-3 py-2.5 text-sm text-gray-600 dark:text-gray-300">
                <template v-if="c.a_records?.length">
                    {{ t('Wel een A-record:', 'There is an A record:') }}
                    <span class="font-mono">{{ c.a_records.join(', ') }}</span>.
                    {{ t('Afzenders gebruiken dat als impliciete MX.', 'Senders use it as an implicit MX.') }}
                </template>
                <template v-else>{{ t('Ook geen A-record.', 'No A record either.') }}</template>
            </p>
        </section>
        <p class="ui-help">
            {{
                t(
                    'STARTTLS-test op poort 25: overgeslagen (deze server mag poort 25 niet uitgaand openen).',
                    'STARTTLS test on port 25: skipped (this server may not open outbound port 25).',
                )
            }}
        </p>
    </template>

    <!-- ── MTA-STS ── -->
    <template v-else-if="checkKey === 'mta_sts' && !g.na">
        <section v-if="c.status === 'error'">
            <p class="flex items-start gap-2 ui-panel-muted px-3 py-2.5 text-sm text-gray-600 dark:text-gray-300">
                <TimerOff class="w-4 h-4 mt-0.5 shrink-0" aria-hidden="true" />
                <span
                    >{{ c.error }}.
                    {{
                        t(
                            'Dit zegt niets over of het beleid bestaat; scan later opnieuw.',
                            'This says nothing about whether the policy exists; scan again later.',
                        )
                    }}</span
                >
            </p>
        </section>
        <section v-if="c.txt">
            <h3 class="ui-section-title mb-2">_mta-sts.{{ d }}</h3>
            <CopyField :value="c.txt" type="TXT" host="_mta-sts" />
        </section>
        <section v-if="c.policy">
            <h3 class="ui-section-title mb-2">{{ t('Beleid', 'Policy') }}</h3>
            <dl class="ui-card divide-y divide-hairline text-sm">
                <div class="flex gap-3 px-3 py-2">
                    <dt class="w-20 text-gray-500">mode</dt>
                    <dd class="font-mono">{{ c.policy.mode }}</dd>
                </div>
                <div class="flex gap-3 px-3 py-2">
                    <dt class="w-20 text-gray-500">mx</dt>
                    <dd class="font-mono text-xs break-all">{{ c.policy.mx.join(', ') }}</dd>
                </div>
                <div class="flex gap-3 px-3 py-2">
                    <dt class="w-20 text-gray-500">max_age</dt>
                    <dd>{{ maxAge(c.policy.max_age) }}</dd>
                </div>
            </dl>
        </section>
        <p class="ui-help font-mono break-all">{{ c.policy_url }}</p>
    </template>

    <!-- ── TLS-RPT ── -->
    <template v-else-if="checkKey === 'tls_rpt' && c.record">
        <section>
            <h3 class="ui-section-title mb-2">_smtp._tls.{{ d }}</h3>
            <CopyField :value="c.record" type="TXT" host="_smtp._tls" />
        </section>
    </template>

    <!-- ── BIMI ── -->
    <template v-else-if="checkKey === 'bimi' && c.record">
        <section>
            <h3 class="ui-section-title mb-2">default._bimi.{{ d }}</h3>
            <CopyField :value="c.record" type="TXT" host="default._bimi" />
            <p class="ui-help mt-2">
                {{
                    t(
                        'BIMI werkt alleen met DMARC op quarantine of reject. Gmail en Apple tonen het logo pas met een VMC-certificaat.',
                        'BIMI only works with DMARC on quarantine or reject. Gmail and Apple only show the logo with a VMC certificate.',
                    )
                }}
            </p>
        </section>
    </template>

    <!-- ── DNSSEC ── -->
    <template v-else-if="checkKey === 'dnssec'">
        <section v-if="c.ds.length">
            <h3 class="ui-section-title mb-2">{{ t('DS-record bij de parent', 'DS record at the parent') }}</h3>
            <CopyField v-for="ds in c.ds" :key="ds" :value="ds" type="DS" />
        </section>
        <section>
            <h3 class="ui-section-title mb-2">Nameservers · {{ scan.dns_provider.name }}</h3>
            <ul class="ui-card divide-y divide-hairline font-mono text-xs">
                <li v-for="ns in c.nameservers" :key="ns" class="px-3 py-2">{{ ns }}</li>
            </ul>
        </section>
    </template>

    <p v-if="!g.na" class="ui-help">Status: {{ statusMeta(c.status).label }}. {{ statusMeta(c.status).description }}</p>
</template>
