<script setup>
import { computed } from 'vue'
import { icons, severityMeta, toneClasses } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'
import RecordBlock from './RecordBlock.vue'

const props = defineProps({
    finding: { type: Object, required: true },
})

const sev = computed(() => severityMeta(props.finding.severity))
const tone = computed(() => toneClasses(sev.value.tone))

// Line diff current -> suggested; inside a changed line, tokens missing on the other side are marked.
const diff = computed(() => {
    const current = props.finding.current_record
    const suggested = props.finding.suggested_record?.value
    if (!current || !suggested) return null
    const before = current.split('\n')
    const after = suggested.split('\n')
    const tokens = (text) => text.split(/(\s+)/)
    const mark = (line, other) => {
        const pool = new Set(other.flatMap(tokens))
        return tokens(line).map((t) => ({ t, changed: t.trim() !== '' && !pool.has(t) }))
    }
    return [
        ...before.map((line) =>
            after.includes(line) ? { op: ' ', parts: [{ t: line }] } : { op: '-', parts: mark(line, after) },
        ),
        ...after.filter((line) => !before.includes(line)).map((line) => ({ op: '+', parts: mark(line, before) })),
    ]
})
</script>

<template>
    <div
        v-if="finding.severity === 'ok'"
        class="flex items-center gap-2 text-[13px] text-gray-700 dark:text-gray-300 px-3 py-1"
    >
        <component :is="icons[sev.icon]" :class="['w-3.5 h-3.5 shrink-0', tone.text]" aria-hidden="true" />
        <span class="sr-only">{{ sev.label }}:</span>
        {{ finding.title }}
    </div>
    <article
        v-else
        :class="['border border-hairline border-l-4 rounded-lg bg-surface px-3 py-2.5 space-y-2', tone.edge]"
    >
        <header class="flex items-start gap-2">
            <component :is="icons[sev.icon]" :class="['w-4 h-4 shrink-0 mt-px', tone.text]" aria-hidden="true" />
            <h3 class="text-[13px] font-semibold text-gray-900 dark:text-white leading-5 flex-1">
                {{ finding.title }}
            </h3>
            <span :class="['text-[10px] font-semibold uppercase tracking-wide shrink-0 mt-0.5', tone.text]">
                {{ sev.label }}<template v-if="finding.is_minor"> · {{ t('klein', 'minor') }}</template>
            </span>
        </header>
        <p class="text-[13px] leading-5 text-gray-600 dark:text-gray-400 pl-6">{{ finding.explanation }}</p>
        <p v-if="finding.advice" class="text-[13px] leading-5 text-gray-800 dark:text-gray-200 pl-6">
            <span class="font-semibold">{{ t('Advies:', 'Advice:') }}</span> {{ finding.advice }}
        </p>
        <div v-if="diff" class="pl-6">
            <div class="rounded-lg border border-hairline overflow-hidden font-mono text-xs leading-5">
                <div
                    class="flex items-center gap-2 px-2.5 py-1 text-[10px] uppercase tracking-wide text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-950/50 border-b border-hairline font-sans"
                >
                    <span class="font-semibold">{{ t('Huidig → voorstel', 'Current → proposed') }}</span>
                    <span class="normal-case tracking-normal font-mono">
                        {{ finding.suggested_record.host }} {{ finding.suggested_record.type }}
                    </span>
                </div>
                <div
                    v-for="(line, i) in diff"
                    :key="i"
                    :class="[
                        'flex gap-2 px-2.5 py-0.5',
                        line.op === '-' && 'bg-red-50 dark:bg-red-950/30 text-red-900 dark:text-red-200',
                        line.op === '+' &&
                            'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-900 dark:text-emerald-200',
                        line.op === ' ' && 'text-gray-600 dark:text-gray-400',
                    ]"
                >
                    <span class="select-none w-3 shrink-0" aria-hidden="true">{{ line.op }}</span>
                    <span class="sr-only">{{
                        line.op === '-'
                            ? t('Verwijderen:', 'Remove:')
                            : line.op === '+'
                              ? t('Toevoegen:', 'Add:')
                              : t('Blijft:', 'Unchanged:')
                    }}</span>
                    <span class="whitespace-pre-wrap break-all"
                        ><template v-for="(p, j) in line.parts" :key="j"
                            ><mark
                                v-if="p.changed"
                                :class="[
                                    'rounded-sm px-0.5 text-inherit',
                                    line.op === '-'
                                        ? 'bg-red-200/80 dark:bg-red-800/60 line-through'
                                        : 'bg-emerald-200/80 dark:bg-emerald-800/60',
                                ]"
                                >{{ p.t }}</mark
                            ><template v-else>{{ p.t }}</template></template
                        ></span
                    >
                </div>
            </div>
            <RecordBlock
                class="mt-1.5"
                :label="t('Nieuw record', 'New record')"
                :host="finding.suggested_record.host"
                :type="finding.suggested_record.type"
                :value="finding.suggested_record.value"
            />
        </div>
        <div v-else-if="finding.suggested_record" class="pl-6">
            <RecordBlock
                :label="t('Voorstel', 'Proposal')"
                :host="finding.suggested_record.host"
                :type="finding.suggested_record.type"
                :value="finding.suggested_record.value"
            />
        </div>
    </article>
</template>
