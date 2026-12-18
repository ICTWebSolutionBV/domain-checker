<script setup>
import { computed } from 'vue'
import { Mail, Server, Fingerprint, Building2 } from '@lucide/vue'
import { serviceFor } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'

// Where the mail goes and who sends on behalf of the domain.
const props = defineProps({
    scan: { type: Object, required: true },
    mode: { type: String, required: true },
    // The "add to knowledge table" link is a design-demo affordance; the live page turns it off.
    showAdd: { type: Boolean, default: true },
})

const rows = computed(() => {
    const { mail_provider, dns_provider, checks, registrar } = props.scan
    return [
        mail_provider && {
            icon: Mail,
            label: 'Mail',
            value: mail_provider.name,
            key: mail_provider.key,
            src: mail_provider,
        },
        dns_provider && { icon: Server, label: 'DNS', value: dns_provider.name, key: dns_provider.key },
        checks.dnssec && {
            icon: Fingerprint,
            label: 'DNSSEC',
            value: checks.dnssec.enabled ? t('Aan', 'On') : t('Uit', 'Off'),
            tone: checks.dnssec.enabled
                ? 'text-emerald-700 dark:text-emerald-300'
                : 'text-amber-700 dark:text-amber-300',
        },
        registrar && { icon: Building2, label: 'Registrar', value: registrar },
    ].filter(Boolean)
})

const via = { mx: 'via MX', spf_include: 'via SPF', dkim: 'via DKIM' }

// The scan carries name, initials and colour from the server's knowledge table; the local map only covers demo fixtures.
const badge = (key, src) => ({
    color: src?.color ?? serviceFor(key).color,
    initials: src?.initials ?? serviceFor(key).initials,
})
</script>

<template>
    <section class="ui-card p-5" aria-labelledby="vd-flow-title">
        <h2 id="vd-flow-title" class="ui-section-title mb-3">
            {{ t('Waar loopt de mail?', 'Where does the mail go?') }}
        </h2>
        <dl v-if="rows.length" class="space-y-2.5">
            <div v-for="row in rows" :key="row.label" class="flex items-center gap-3 text-sm">
                <dt class="flex items-center gap-2 w-24 shrink-0 text-gray-500 dark:text-gray-400">
                    <component :is="row.icon" class="w-4 h-4" aria-hidden="true" />
                    {{ row.label }}
                </dt>
                <dd
                    :class="[
                        'font-medium min-w-0 flex items-center gap-2',
                        row.tone ?? 'text-gray-900 dark:text-white',
                    ]"
                >
                    <span
                        v-if="row.key && row.key !== 'none'"
                        class="inline-flex h-5 min-w-5 px-1 items-center justify-center rounded text-[9px] font-bold text-white"
                        :style="{ backgroundColor: badge(row.key, row.src).color }"
                        aria-hidden="true"
                        >{{ badge(row.key, row.src).initials }}</span
                    >
                    <span class="truncate">{{ row.value }}</span>
                </dd>
            </div>
        </dl>

        <h2 :class="['ui-section-title mb-3', rows.length && 'mt-5']">
            {{ t('Wie mailt namens dit domein?', 'Who sends mail for this domain?') }}
        </h2>
        <p v-if="!scan.senders.length" class="text-sm text-gray-600 dark:text-gray-300">
            {{ t('Niemand: dit domein verstuurt geen mail.', 'Nobody: this domain sends no mail.') }}
        </p>
        <ul v-else class="flex flex-wrap gap-2">
            <li
                v-for="s in scan.senders"
                :key="s.include ?? s.name"
                :class="[
                    'ui-chip py-1.5 gap-2',
                    !s.known && 'border-dashed bg-transparent dark:bg-transparent flex-col items-start gap-1',
                ]"
            >
                <span class="inline-flex items-center gap-2">
                    <span
                        class="inline-flex h-5 min-w-5 px-1 items-center justify-center rounded text-[9px] font-bold text-white"
                        :style="{ backgroundColor: badge(s.service_key, s).color }"
                        aria-hidden="true"
                        >{{ badge(s.service_key, s).initials }}</span
                    >
                    <span :class="!s.known && 'font-mono text-[11px]'">{{ s.known ? s.name : s.include }}</span>
                    <span class="text-[10px] text-gray-500 dark:text-gray-400">{{
                        s.known ? via[s.via] : t('onbekend', 'unknown')
                    }}</span>
                </span>
                <a
                    v-if="showAdd && !s.known && mode === 'technisch'"
                    href="#"
                    class="text-[11px] font-medium text-indigo-600 dark:text-indigo-400 hover:underline"
                    @click.prevent
                    >{{ t('Toevoegen aan kennistabel', 'Add to knowledge table') }}
                    <span class="text-gray-500 dark:text-gray-400">{{ t('(alleen admins)', '(admins only)') }}</span></a
                >
            </li>
        </ul>
        <p v-if="scan.senders.length" class="ui-help mt-2">
            {{ t('Afgeleid uit SPF, MX en DKIM-selectors.', 'Derived from SPF, MX and DKIM selectors.') }}
        </p>
    </section>
</template>
