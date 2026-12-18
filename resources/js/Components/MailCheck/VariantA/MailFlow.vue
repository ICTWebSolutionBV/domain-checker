<script setup>
import { computed } from 'vue'
import { BookPlus, Fingerprint, Landmark, Mail, MailX, Send, Server } from '@lucide/vue'
import { t } from '@/composables/useMailCheckI18n.js'
import ServiceMark from './ServiceMark.vue'

const props = defineProps({
    scan: { type: Object, required: true },
    state: { type: Object, required: true },
})

const mx = computed(() => props.scan.checks.mx)
const dnssec = computed(() => props.scan.checks.dnssec)
const noMail = computed(() => props.scan.mail_provider.key === 'none')
const viaLabel = () => ({
    mx: t('ontvangt de mail (MX)', 'receives the mail (MX)'),
    spf_include: 'SPF include',
    dkim: 'DKIM selector',
})
</script>

<template>
    <div class="grid md:grid-cols-2 gap-4">
        <!-- Where does the mail go -->
        <section class="ui-card p-5" aria-labelledby="flow-where">
            <h2 id="flow-where" class="font-bold tracking-tight text-lg text-gray-900 dark:text-white">
                {{ t('Waar loopt de mail?', 'Where does the mail go?') }}
            </h2>
            <dl class="mt-4 divide-y divide-hairline text-sm">
                <div class="flex gap-3 py-2.5 first:pt-0">
                    <dt class="w-28 shrink-0 flex items-center gap-2 text-gray-500 dark:text-gray-400">
                        <Mail class="w-4 h-4" aria-hidden="true" /> {{ t('Mail', 'Mail') }}
                    </dt>
                    <dd class="min-w-0">
                        <span v-if="state.mx !== 'done'" class="text-gray-400">{{ t('Scannen…', 'Scanning…') }}</span>
                        <template v-else-if="noMail">
                            <span class="inline-flex items-center gap-2 font-medium text-gray-900 dark:text-white">
                                <MailX class="w-4 h-4 text-gray-400" aria-hidden="true" />
                                {{ t('Geen: dit domein mailt niet', 'None: this domain does not send mail') }}
                            </span>
                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                {{
                                    mx.a_records?.length
                                        ? t(
                                              `Geen MX-record; mail zou naar het A-record ${mx.a_records.join(', ')} gaan.`,
                                              `No MX record; mail would go to the A record ${mx.a_records.join(', ')}.`,
                                          )
                                        : t('Geen MX-record.', 'No MX record.')
                                }}
                            </p>
                        </template>
                        <template v-else>
                            <span class="inline-flex items-center gap-2 font-medium text-gray-900 dark:text-white">
                                <ServiceMark :service-key="scan.mail_provider.key" />
                                {{ scan.mail_provider.name }}
                            </span>
                            <p class="mt-1 font-mono text-xs text-gray-500 dark:text-gray-400 break-all">
                                {{ mx.records[0].host
                                }}<template v-if="mx.records.length > 1"> +{{ mx.records.length - 1 }}</template>
                            </p>
                        </template>
                    </dd>
                </div>
                <div class="flex gap-3 py-2.5">
                    <dt class="w-28 shrink-0 flex items-center gap-2 text-gray-500 dark:text-gray-400">
                        <Server class="w-4 h-4" aria-hidden="true" /> DNS
                    </dt>
                    <dd class="min-w-0">
                        <span class="inline-flex items-center gap-2 font-medium text-gray-900 dark:text-white">
                            <ServiceMark :service-key="scan.dns_provider.key" />
                            {{ scan.dns_provider.name }}
                        </span>
                        <p class="mt-1 font-mono text-xs text-gray-500 dark:text-gray-400 break-all">
                            {{ dnssec.nameservers.join(' · ') }}
                        </p>
                    </dd>
                </div>
                <div class="flex gap-3 py-2.5">
                    <dt class="w-28 shrink-0 flex items-center gap-2 text-gray-500 dark:text-gray-400">
                        <Fingerprint class="w-4 h-4" aria-hidden="true" /> DNSSEC
                    </dt>
                    <dd>
                        <span v-if="state.dnssec !== 'done'" class="text-gray-400">{{
                            t('Scannen…', 'Scanning…')
                        }}</span>
                        <span v-else-if="dnssec.enabled" class="font-medium text-emerald-700 dark:text-emerald-300"
                            >● {{ t('Aan', 'On') }}</span
                        >
                        <span v-else class="font-medium text-amber-700 dark:text-amber-300"
                            >● {{ t('Uit', 'Off') }}</span
                        >
                    </dd>
                </div>
                <div class="flex gap-3 py-2.5 last:pb-0">
                    <dt class="w-28 shrink-0 flex items-center gap-2 text-gray-500 dark:text-gray-400">
                        <Landmark class="w-4 h-4" aria-hidden="true" /> Registrar
                    </dt>
                    <dd class="font-medium text-gray-900 dark:text-white">{{ scan.registrar }}</dd>
                </div>
            </dl>
        </section>

        <!-- Who sends for this domain -->
        <section class="ui-card p-5 flex flex-col" aria-labelledby="flow-who">
            <h2 id="flow-who" class="font-bold tracking-tight text-lg text-gray-900 dark:text-white">
                {{ t('Wie mailt namens dit domein?', 'Who sends mail for this domain?') }}
            </h2>
            <p v-if="state.spf !== 'done'" class="mt-4 text-sm text-gray-400">{{ t('Scannen…', 'Scanning…') }}</p>
            <div
                v-else-if="!scan.senders.length"
                class="mt-4 ui-panel-muted px-4 py-3 text-sm text-gray-600 dark:text-gray-300 flex gap-3"
            >
                <Send class="w-4 h-4 mt-0.5 text-gray-400 shrink-0" aria-hidden="true" />
                <span>{{
                    t(
                        'Niemand. SPF staat op -all: geen enkele server mag mailen namens dit domein.',
                        'Nobody. SPF is set to -all: no server may send mail for this domain.',
                    )
                }}</span>
            </div>
            <ul v-else class="mt-4 flex flex-wrap gap-2">
                <li v-for="s in scan.senders" :key="s.include">
                    <span v-if="s.known" class="ui-chip py-1.5 pr-3">
                        <ServiceMark :service-key="s.service_key" />
                        <span>
                            <span class="block text-sm font-semibold">{{ s.name }}</span>
                            <span class="block text-[11px] font-normal text-gray-500 dark:text-gray-400">{{
                                viaLabel()[s.via] ?? s.via
                            }}</span>
                        </span>
                    </span>
                    <span
                        v-else
                        class="inline-flex items-center gap-2 rounded-lg border border-dashed border-gray-300 dark:border-gray-600 px-2 py-1.5"
                    >
                        <ServiceMark :service-key="null" />
                        <span>
                            <span class="block font-mono text-xs text-gray-800 dark:text-gray-100"
                                >include:{{ s.include }}</span
                            >
                            <span class="flex items-center gap-1.5 text-[11px] text-gray-500 dark:text-gray-400">
                                {{ t('Onbekende dienst', 'Unknown service') }} ·
                                <a
                                    href="#"
                                    class="inline-flex items-center gap-1 font-medium text-indigo-600 dark:text-indigo-400 hover:underline"
                                    @click.prevent
                                >
                                    <BookPlus class="w-3 h-3" aria-hidden="true" />
                                    {{ t('toevoegen aan kennistabel', 'add to knowledge table') }}
                                </a>
                                <span
                                    class="px-1 rounded bg-gray-200 dark:bg-gray-700 text-[9px] font-semibold uppercase tracking-wide"
                                    :title="t('Alleen zichtbaar voor beheerders', 'Only visible to admins')"
                                    >admin</span
                                >
                            </span>
                        </span>
                    </span>
                </li>
            </ul>
            <p class="mt-auto pt-4 ui-help">
                {{
                    t(
                        'Afgeleid uit de SPF-includes, de MX-records en de gevonden DKIM-selectors.',
                        'Derived from the SPF includes, the MX records and the DKIM selectors found.',
                    )
                }}
            </p>
        </section>
    </div>
</template>
