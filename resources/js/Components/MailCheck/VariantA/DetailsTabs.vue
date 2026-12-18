<script setup>
import { computed, nextTick, ref } from 'vue'
import { ArrowRight, RefreshCw, TimerOff } from '@lucide/vue'
import { checks, icons, serviceFor, statusMeta, toneClasses } from '@/composables/useMailCheckMeta.js'
import CopyBlock from './CopyBlock.vue'
import DkimDetail from './DkimDetail.vue'
import SpfDetail from './SpfDetail.vue'
import StatusBadge from './StatusBadge.vue'
import ServiceMark from './ServiceMark.vue'
import { t } from '@/composables/useMailCheckI18n.js'
import { explanation, statusLabel } from './helpers.js'

const props = defineProps({
    scan: { type: Object, required: true },
    state: { type: Object, required: true },
})
const active = defineModel('active', { type: String, default: 'spf' })
defineEmits(['rescan'])

const c = computed(() => props.scan.checks)
const current = computed(() => checks.find((x) => x.key === active.value))
const tabRefs = ref([])

// Roving focus: arrow keys move between tabs (WAI-ARIA tabs pattern).
function onKey(event, index) {
    const last = checks.length - 1
    const next = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: last }[event.key]
    if (next === undefined) return
    event.preventDefault()
    const i = next < 0 ? last : next > last ? 0 : next
    active.value = checks[i].key
    nextTick(() => tabRefs.value[i]?.focus())
}

const days = (seconds) => Math.round(seconds / 86400)
</script>

<template>
    <section class="ui-card overflow-hidden" aria-labelledby="details-title">
        <div class="px-5 pt-5">
            <h2 id="details-title" class="font-bold tracking-tight text-xl text-gray-900 dark:text-white">
                {{ t('Details per protocol', 'Details per protocol') }}
            </h2>
            <p class="ui-help mt-0.5">
                {{ t('De ruwe records en wat ze betekenen.', 'The raw records and what they mean.') }}
            </p>
        </div>
        <div
            role="tablist"
            :aria-label="t('Protocollen', 'Protocols')"
            class="mt-4 flex overflow-x-auto border-b border-hairline px-3 gap-1"
        >
            <button
                v-for="(tab, i) in checks"
                :id="`tab-${tab.key}`"
                :key="tab.key"
                :ref="(el) => (tabRefs[i] = el)"
                type="button"
                role="tab"
                :aria-selected="active === tab.key"
                :aria-controls="`panel-${tab.key}`"
                :tabindex="active === tab.key ? 0 : -1"
                :class="[
                    'relative shrink-0 inline-flex items-center gap-1.5 px-3 py-2.5 text-sm font-medium whitespace-nowrap rounded-t-lg transition-colors',
                    active === tab.key
                        ? 'text-indigo-700 dark:text-indigo-300 after:absolute after:inset-x-2 after:-bottom-px after:h-0.5 after:bg-indigo-600 after:rounded-full'
                        : 'text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-gray-800',
                ]"
                @click="active = tab.key"
                @keydown="onKey($event, i)"
            >
                <component
                    :is="state[tab.key] === 'done' ? icons[statusMeta(c[tab.key].status).icon] : icons.CircleDashed"
                    :class="[
                        'w-3.5 h-3.5',
                        state[tab.key] === 'done'
                            ? toneClasses(statusMeta(c[tab.key].status).tone).text
                            : 'text-gray-400',
                    ]"
                    aria-hidden="true"
                />
                {{ tab.label }}
            </button>
        </div>

        <div
            :id="`panel-${active}`"
            role="tabpanel"
            :aria-labelledby="`tab-${active}`"
            tabindex="0"
            class="p-5 focus-visible:outline-none"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold text-gray-900 dark:text-white">
                        {{ current.label }}
                        <span class="font-normal text-gray-500 dark:text-gray-400">· {{ current.title }}</span>
                    </h3>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300 max-w-3xl">{{ explanation(active) }}</p>
                </div>
                <span
                    :class="[
                        'text-xs font-semibold px-2.5 py-1 rounded-lg border',
                        state[active] === 'done'
                            ? [
                                  toneClasses(statusMeta(c[active].status).tone).bg,
                                  toneClasses(statusMeta(c[active].status).tone).border,
                              ]
                            : 'border-hairline',
                    ]"
                >
                    <StatusBadge
                        :status="c[active].status"
                        :scanning="state[active] !== 'done'"
                        :label="statusLabel(scan, active)"
                    />
                </span>
            </div>

            <p v-if="state[active] !== 'done'" class="mt-5 text-sm text-gray-500 dark:text-gray-400">
                {{ t('Deze controle loopt nog…', 'This check is still running…') }}
            </p>

            <div v-else class="mt-5">
                <p
                    v-if="c[active].status !== 'error'"
                    class="mb-5 text-sm text-gray-800 dark:text-gray-100 ui-panel-muted px-4 py-2.5"
                >
                    {{ c[active].summary }}
                </p>

                <!-- Grey, never red: a failed check says nothing about the record. -->
                <div
                    v-if="c[active].status === 'error'"
                    class="rounded-xl border border-dashed border-gray-300 dark:border-gray-600 bg-gray-50 dark:bg-gray-800/40 p-4 flex gap-3"
                >
                    <TimerOff class="w-5 h-5 text-gray-500 dark:text-gray-400 shrink-0" aria-hidden="true" />
                    <div class="text-sm">
                        <p class="font-semibold text-gray-800 dark:text-gray-100">
                            {{ t('Kon niet controleren', 'Could not check')
                            }}{{ c[active].error ? ` (${c[active].error})` : '' }}
                        </p>
                        <p class="mt-1 text-gray-600 dark:text-gray-300">
                            {{ c[active].summary }}
                            {{
                                t(
                                    `Dit zegt niets over of ${current.label} wel of niet is ingesteld.`,
                                    `This says nothing about whether ${current.label} is set up or not.`,
                                )
                            }}
                        </p>
                        <p
                            v-if="c[active].policy_url"
                            class="mt-2 font-mono text-xs text-gray-500 dark:text-gray-400 break-all"
                        >
                            {{ c[active].policy_url }}
                        </p>
                        <button type="button" class="mt-3 ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('rescan')">
                            <RefreshCw class="w-3.5 h-3.5" aria-hidden="true" />
                            {{ t('Opnieuw proberen', 'Try again') }}
                        </button>
                    </div>
                </div>

                <SpfDetail v-else-if="active === 'spf'" :spf="c.spf" />

                <template v-else-if="active === 'dmarc'">
                    <div v-if="c.dmarc.record" class="space-y-4">
                        <CopyBlock label="Record" :host="c.dmarc.host" type="TXT" :value="c.dmarc.record" />
                        <p v-if="c.dmarc.via_org_domain" class="text-sm text-gray-600 dark:text-gray-300">
                            {{
                                t(
                                    `Gevonden op het organisatiedomein ${scan.org_domain}; geldt ook voor dit subdomein.`,
                                    `Found on the organisation domain ${scan.org_domain}; it applies to this subdomain too.`,
                                )
                            }}
                        </p>
                        <p
                            v-if="c.dmarc.cname_chain.length"
                            class="flex flex-wrap items-center gap-1.5 font-mono text-xs text-gray-600 dark:text-gray-300"
                        >
                            <template v-for="(hop, i) in c.dmarc.cname_chain" :key="hop">
                                <ArrowRight
                                    v-if="i"
                                    class="w-3 h-3 text-gray-400"
                                    :aria-label="t('CNAME naar', 'CNAME to')"
                                />{{ hop }}
                            </template>
                        </p>
                        <div class="overflow-x-auto rounded-xl border border-hairline">
                            <table class="w-full text-sm">
                                <thead class="ui-card-header">
                                    <tr>
                                        <th class="ui-section-title text-left px-4 py-2.5 w-16">
                                            {{ t('Tag', 'Tag') }}
                                        </th>
                                        <th class="ui-section-title text-left px-4 py-2.5">
                                            {{ t('Waarde', 'Value') }}
                                        </th>
                                        <th class="ui-section-title text-left px-4 py-2.5">
                                            {{ t('Betekenis', 'Meaning') }}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-hairline">
                                    <tr v-for="row in c.dmarc.tags" :key="row.tag">
                                        <td class="px-4 py-2.5 font-mono font-semibold text-gray-900 dark:text-white">
                                            {{ row.tag }}
                                        </td>
                                        <td
                                            class="px-4 py-2.5 font-mono text-xs text-gray-800 dark:text-gray-100 break-all"
                                        >
                                            {{ row.value }}
                                        </td>
                                        <td class="px-4 py-2.5 text-gray-600 dark:text-gray-300">
                                            {{ row.explanation }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <p v-else class="text-sm text-gray-600 dark:text-gray-300">
                        {{
                            t(
                                `Geen record op ${c.dmarc.host} en ook niet op het organisatiedomein. Het voorstel staat bij de bevindingen.`,
                                `No record on ${c.dmarc.host} and none on the organisation domain either. The suggestion is under the findings.`,
                            )
                        }}
                    </p>
                </template>

                <DkimDetail v-else-if="active === 'dkim'" :dkim="c.dkim" :domain="scan.domain" />

                <template v-else-if="active === 'mx'">
                    <div v-if="c.mx.records.length" class="overflow-x-auto rounded-xl border border-hairline">
                        <table class="w-full text-sm">
                            <thead class="ui-card-header">
                                <tr>
                                    <th class="ui-section-title text-left px-4 py-2.5 w-20">Prio</th>
                                    <th class="ui-section-title text-left px-4 py-2.5">{{ t('Server', 'Server') }}</th>
                                    <th class="ui-section-title text-left px-4 py-2.5">
                                        {{ t('IP-adressen', 'IP addresses') }}
                                    </th>
                                    <th class="ui-section-title text-left px-4 py-2.5">
                                        {{ t('Provider', 'Provider') }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-hairline">
                                <tr v-for="r in c.mx.records" :key="r.host">
                                    <td class="px-4 py-2.5 tabular-nums">{{ r.priority }}</td>
                                    <td class="px-4 py-2.5 font-mono text-xs break-all">{{ r.host }}</td>
                                    <td class="px-4 py-2.5 font-mono text-xs text-gray-600 dark:text-gray-300">
                                        <span v-for="ip in r.ips" :key="ip" class="block">{{ ip }}</span>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap">
                                            <ServiceMark :service-key="r.provider_key" small />
                                            {{ serviceFor(r.provider_key).name }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else-if="c.mx.implicit" class="text-sm text-gray-600 dark:text-gray-300">
                        {{
                            t(
                                `Geen MX-record. Afzenders vallen dan terug op het A-record ${c.mx.a_records?.join(', ')} en proberen daar af te leveren. Een null MX (0 .) maakt duidelijk dat hier geen mail komt.`,
                                `No MX record. Senders then fall back to the A record ${c.mx.a_records?.join(', ')} and try to deliver there. A null MX (0 .) makes it clear that no mail arrives here.`,
                            )
                        }}
                    </p>
                    <p v-if="c.mx.null_mx" class="text-sm text-gray-600 dark:text-gray-300">
                        {{
                            t(
                                'Null MX aanwezig: dit domein ontvangt geen mail.',
                                'Null MX present: this domain does not receive mail.',
                            )
                        }}
                    </p>
                    <p class="mt-3 ui-help">
                        {{
                            t(
                                'STARTTLS-controle: nog niet uitgevoerd in deze versie.',
                                'STARTTLS check: not done yet in this version.',
                            )
                        }}
                    </p>
                </template>

                <template v-else-if="active === 'mta_sts'">
                    <div v-if="c.mta_sts.txt" class="space-y-4">
                        <CopyBlock label="Record" host="_mta-sts" type="TXT" :value="c.mta_sts.txt" />
                        <dl v-if="c.mta_sts.policy" class="grid sm:grid-cols-3 gap-3 text-sm">
                            <div class="ui-panel-muted px-4 py-3">
                                <dt class="ui-section-title">{{ t('Modus', 'Mode') }}</dt>
                                <dd class="mt-1 font-mono">{{ c.mta_sts.policy.mode }}</dd>
                            </div>
                            <div class="ui-panel-muted px-4 py-3">
                                <dt class="ui-section-title">{{ t('MX-patronen', 'MX patterns') }}</dt>
                                <dd class="mt-1 font-mono text-xs">
                                    <span v-for="m in c.mta_sts.policy.mx" :key="m" class="block">{{ m }}</span>
                                </dd>
                            </div>
                            <div class="ui-panel-muted px-4 py-3">
                                <dt class="ui-section-title">Max-age</dt>
                                <dd class="mt-1">{{ days(c.mta_sts.policy.max_age) }} {{ t('dagen', 'days') }}</dd>
                            </div>
                        </dl>
                        <p class="font-mono text-xs text-gray-500 dark:text-gray-400 break-all">
                            {{ c.mta_sts.policy_url }}
                        </p>
                    </div>
                    <p v-else-if="!scan.is_parked" class="text-sm text-gray-600 dark:text-gray-300">
                        {{
                            t(
                                'Geen _mta-sts-record gevonden. Optioneel, maar een aanrader zodra SPF, DKIM en DMARC op orde zijn.',
                                'No _mta-sts record found. Optional, but a good idea once SPF, DKIM and DMARC are in order.',
                            )
                        }}
                    </p>
                </template>

                <template v-else-if="active === 'tls_rpt'">
                    <CopyBlock
                        v-if="c.tls_rpt.record"
                        label="Record"
                        host="_smtp._tls"
                        type="TXT"
                        :value="c.tls_rpt.record"
                    />
                    <p v-else-if="!scan.is_parked" class="text-sm text-gray-600 dark:text-gray-300">
                        {{
                            t(
                                'Geen _smtp._tls-record. Pas zinvol samen met MTA-STS.',
                                'No _smtp._tls record. Only useful together with MTA-STS.',
                            )
                        }}
                    </p>
                </template>

                <template v-else-if="active === 'bimi'">
                    <div v-if="c.bimi.record" class="space-y-3">
                        <CopyBlock label="Record" host="default._bimi" type="TXT" :value="c.bimi.record" />
                        <dl class="grid sm:grid-cols-2 gap-3 text-sm">
                            <div class="ui-panel-muted px-4 py-3">
                                <dt class="ui-section-title">Logo (SVG)</dt>
                                <dd class="mt-1 font-mono text-xs break-all">{{ c.bimi.svg_url }}</dd>
                            </div>
                            <div class="ui-panel-muted px-4 py-3">
                                <dt class="ui-section-title">{{ t('VMC-certificaat', 'VMC certificate') }}</dt>
                                <dd class="mt-1">
                                    {{
                                        c.bimi.vmc
                                            ? t('Aanwezig', 'Present')
                                            : t(
                                                  'Geen: Gmail en Apple tonen het logo dan niet',
                                                  'None: Gmail and Apple will not show the logo',
                                              )
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <p v-else-if="!scan.is_parked" class="text-sm text-gray-600 dark:text-gray-300">
                        {{
                            t(
                                'Geen default._bimi-record. Puur uitstraling; geen beveiliging.',
                                'No default._bimi record. Purely for looks; not security.',
                            )
                        }}
                    </p>
                </template>

                <template v-else-if="active === 'dnssec'">
                    <dl class="grid sm:grid-cols-2 gap-3 text-sm">
                        <div class="ui-panel-muted px-4 py-3">
                            <dt class="ui-section-title">
                                {{ t('DS-record bij de parent', 'DS record at the parent') }}
                            </dt>
                            <dd class="mt-1 font-mono text-xs break-all">
                                <span v-for="ds in c.dnssec.ds" :key="ds" class="block">{{ ds }}</span>
                                <span v-if="!c.dnssec.ds.length" class="font-sans text-sm">{{
                                    t('Geen', 'None')
                                }}</span>
                            </dd>
                        </div>
                        <div class="ui-panel-muted px-4 py-3">
                            <dt class="ui-section-title">Nameservers</dt>
                            <dd class="mt-1 font-mono text-xs">
                                <span v-for="ns in c.dnssec.nameservers" :key="ns" class="block">{{ ns }}</span>
                            </dd>
                        </div>
                    </dl>
                </template>
            </div>
        </div>
    </section>
</template>
