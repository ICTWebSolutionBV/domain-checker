<script setup>
import { computed } from 'vue'
import { icons, severityMeta, toneClasses } from '@/composables/useMailCheckMeta'
import CopyField from './CopyField.vue'
import { t } from '@/composables/useMailCheckI18n'
import { diffWords } from './helpers'

// A finding in the slide-over: coloured edge, advice, current → suggested diff and the record to copy.
const props = defineProps({
    finding: { type: Object, required: true },
})

const sev = computed(() => severityMeta(props.finding.severity))
const tone = computed(() => toneClasses(sev.value.tone))
const rec = computed(() => props.finding.suggested_record)
const before = computed(() =>
    props.finding.current_record ? diffWords(rec.value.value, props.finding.current_record) : [],
)
const after = computed(() =>
    props.finding.current_record ? diffWords(props.finding.current_record, rec.value.value) : [],
)
</script>

<template>
    <article :class="['ui-card border-l-4 p-4', tone.edge]">
        <p :class="['flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wide', tone.text]">
            <component :is="icons[sev.icon]" class="w-3.5 h-3.5" aria-hidden="true" />
            {{ sev.label
            }}<span v-if="finding.is_minor" class="text-gray-500 dark:text-gray-400 normal-case font-medium">
                · {{ t('klein punt', 'minor') }}</span
            >
        </p>
        <h3 class="mt-1 font-semibold text-gray-900 dark:text-white leading-snug">{{ finding.title }}</h3>
        <p class="mt-1.5 text-sm text-gray-600 dark:text-gray-300 leading-relaxed">{{ finding.explanation }}</p>
        <p v-if="finding.advice" class="mt-2 text-sm text-gray-800 dark:text-gray-200 leading-relaxed">
            <span class="font-semibold">{{ t('Advies:', 'Advice:') }}</span> {{ finding.advice }}
        </p>

        <div v-if="rec" class="mt-3 space-y-2">
            <div
                v-if="finding.current_record"
                class="rounded-xl border border-hairline overflow-hidden font-mono text-xs leading-5"
            >
                <p class="flex gap-2 px-3 py-1.5 bg-red-50/70 dark:bg-red-950/20 text-gray-700 dark:text-gray-300">
                    <span class="text-red-600 dark:text-red-400 select-none" :aria-label="t('nu', 'now')">−</span>
                    <span class="break-all whitespace-pre-wrap"
                        ><span
                            v-for="(p, i) in before"
                            :key="i"
                            :class="p.changed && 'bg-red-200/70 dark:bg-red-900/50 rounded-sm'"
                            >{{ p.part }}</span
                        ></span
                    >
                </p>
                <p
                    class="flex gap-2 px-3 py-1.5 bg-emerald-50/70 dark:bg-emerald-950/20 text-gray-900 dark:text-gray-100"
                >
                    <span
                        class="text-emerald-600 dark:text-emerald-400 select-none"
                        :aria-label="t('voorstel', 'suggested')"
                        >+</span
                    >
                    <span class="break-all whitespace-pre-wrap"
                        ><span
                            v-for="(p, i) in after"
                            :key="i"
                            :class="p.changed && 'bg-emerald-200/70 dark:bg-emerald-900/50 rounded-sm'"
                            >{{ p.part }}</span
                        ></span
                    >
                </p>
            </div>
            <p class="ui-section-title">{{ t('Voorgesteld record', 'Suggested record') }}</p>
            <CopyField :value="rec.value" :host="rec.host" :type="rec.type" />
        </div>
    </article>
</template>
