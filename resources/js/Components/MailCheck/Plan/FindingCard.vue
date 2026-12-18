<script setup>
import { computed } from 'vue'
import { Copy, Check } from '@lucide/vue'
import { checkMeta, icons, severityMeta, toneClasses } from '@/composables/useMailCheckMeta'
import { useClipboard } from '@/composables/useClipboard'
import { t } from '@/composables/useMailCheckI18n'
import { textFor } from './route.js'

const props = defineProps({
    finding: { type: Object, required: true },
    mode: { type: String, required: true },
    step: { type: String, default: null },
})

const sev = computed(() => severityMeta(props.finding.severity))
const tone = computed(() => toneClasses(sev.value.tone))
const text = computed(() => textFor(props.finding, props.mode))
const record = computed(() => props.finding.suggested_record)
const { copy, copied, error } = useClipboard()
</script>

<template>
    <article :class="['ui-card border-l-4 p-4 sm:p-5', tone.edge]">
        <div class="flex flex-wrap items-center gap-1.5 mb-2">
            <span
                :class="[
                    'inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-[11px] font-semibold',
                    tone.bg,
                    tone.border,
                    tone.text,
                ]"
            >
                <component :is="icons[sev.icon]" class="w-3 h-3" aria-hidden="true" />
                {{ sev.label }}
            </span>
            <span class="ui-chip py-0.5 text-[11px]">{{ checkMeta(finding.check).label }}</span>
            <span v-if="step" class="text-[11px] text-gray-500 dark:text-gray-400">{{ step }}</span>
            <span v-if="finding.is_minor" class="text-[11px] text-gray-500 dark:text-gray-400">{{
                t('· klein punt', '· minor point')
            }}</span>
        </div>
        <h4 class="text-sm sm:text-base font-semibold text-gray-900 dark:text-white">{{ finding.title }}</h4>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ text.explanation }}</p>
        <p v-if="text.advice" class="mt-2 text-sm text-gray-800 dark:text-gray-100">
            <span class="font-semibold">{{
                mode === 'klant' ? t('Wat wij doen:', 'What we do:') : t('Advies:', 'Advice:')
            }}</span>
            {{ text.advice }}
        </p>

        <div v-if="mode === 'technisch' && record" class="mt-3 space-y-2">
            <div
                v-if="finding.current_record"
                class="rounded-lg border border-hairline overflow-hidden font-mono text-xs"
            >
                <p class="px-3 py-1.5 bg-red-50 dark:bg-red-950/30 text-red-800 dark:text-red-200 break-all">
                    <span class="select-none mr-2 text-red-500" :aria-label="t('huidig', 'current')">−</span
                    >{{ finding.current_record }}
                </p>
                <p
                    class="px-3 py-1.5 bg-emerald-50 dark:bg-emerald-950/30 text-emerald-800 dark:text-emerald-200 break-all"
                >
                    <span class="select-none mr-2 text-emerald-600" :aria-label="t('voorstel', 'proposed')">+</span
                    >{{ record.value }}
                </p>
            </div>
            <div class="ui-panel-muted flex items-start gap-3 px-3 py-2">
                <div class="min-w-0 flex-1 font-mono text-xs text-gray-800 dark:text-gray-100">
                    <p class="text-[11px] text-gray-500 dark:text-gray-400 mb-0.5">
                        {{ t('Voorstel', 'Proposed') }} · {{ record.host }} · {{ record.type }}
                    </p>
                    <p class="break-all">{{ record.value }}</p>
                </div>
                <button
                    type="button"
                    class="ui-icon-btn shrink-0"
                    :aria-label="t(`Kopieer record voor ${record.host}`, `Copy record for ${record.host}`)"
                    @click="copy(record.value, finding.id)"
                >
                    <Check v-if="copied === finding.id" class="w-4 h-4 text-emerald-600" aria-hidden="true" />
                    <Copy v-else class="w-4 h-4" aria-hidden="true" />
                </button>
            </div>
            <p v-if="error" class="ui-help text-red-600" role="alert">
                {{
                    t(
                        'Kopiëren lukte niet: selecteer de tekst en kopieer hem handmatig.',
                        'Copying failed: select the text and copy it by hand.',
                    )
                }}
            </p>
        </div>
    </article>
</template>
