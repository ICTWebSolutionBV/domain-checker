<script setup>
import { computed, ref, watch } from 'vue'
import { ArrowRight } from '@lucide/vue'
import { checks, formatScanDate, toneClasses, verdictMeta } from '@/composables/useMailCheckMeta.js'
import { t } from '@/composables/useMailCheckI18n.js'
import StatusBadge from './StatusBadge.vue'
import { formatScore } from './helpers.js'

const props = defineProps({
    history: { type: Array, required: true },
})

// Two scans selected at most; default: first against latest.
const selected = ref([])
watch(
    () => props.history,
    (h) => (selected.value = h.length > 1 ? [h[0].id, h.at(-1).id] : []),
    { immediate: true },
)

function toggle(id) {
    if (selected.value.includes(id)) selected.value = selected.value.filter((x) => x !== id)
    else selected.value = [...selected.value, id].slice(-2)
}

const pair = computed(() => {
    if (selected.value.length !== 2) return null
    const [a, b] = props.history.filter((h) => selected.value.includes(h.id))
    return { before: a, after: b }
})

// Everything that changed after "before", up to and including "after".
const changes = computed(() => {
    if (!pair.value) return []
    const from = props.history.indexOf(pair.value.before)
    const to = props.history.indexOf(pair.value.after)
    return props.history.slice(from + 1, to + 1).flatMap((h) => h.changes)
})

// Sparkline geometry, in viewBox units.
const W = 300
const H = 64
const points = computed(() =>
    props.history.map((h, i) => ({
        ...h,
        x: props.history.length === 1 ? W / 2 : 8 + (i * (W - 16)) / (props.history.length - 1),
        y: H - 6 - (h.score / 10) * (H - 12),
    })),
)
const delta = computed(() => (pair.value ? pair.value.after.score - pair.value.before.score : 0))
</script>

<template>
    <section class="ui-card p-5" aria-labelledby="history-title">
        <h2 id="history-title" class="font-bold tracking-tight text-xl text-gray-900 dark:text-white">
            {{ t('Historie', 'History') }}
        </h2>
        <p class="ui-help mt-0.5">
            {{
                t(
                    'Score per scan. Kies twee scans voor een voor/na-vergelijking.',
                    'Score per scan. Pick two scans for a before/after comparison.',
                )
            }}
        </p>

        <svg :viewBox="`0 0 ${W} ${H}`" class="mt-4 w-full h-16 overflow-visible" aria-hidden="true">
            <line
                v-for="v in [0, 5, 10]"
                :key="v"
                x1="0"
                :x2="W"
                :y1="H - 6 - (v / 10) * (H - 12)"
                :y2="H - 6 - (v / 10) * (H - 12)"
                class="stroke-gray-200 dark:stroke-gray-700"
                stroke-dasharray="2 4"
            />
            <polyline
                :points="points.map((p) => `${p.x},${p.y}`).join(' ')"
                fill="none"
                class="stroke-indigo-500"
                stroke-width="2"
                stroke-linejoin="round"
                stroke-linecap="round"
            />
            <circle
                v-for="p in points"
                :key="p.id"
                :cx="p.x"
                :cy="p.y"
                :r="selected.includes(p.id) ? 5 : 3.5"
                :fill="toneClasses(verdictMeta(p.verdict).tone).hex"
                class="stroke-surface"
                stroke-width="2"
            />
        </svg>

        <ol class="mt-3 divide-y divide-hairline">
            <li v-for="(h, i) in history" :key="h.id">
                <label class="flex items-center gap-3 py-2 cursor-pointer text-sm">
                    <input
                        type="checkbox"
                        class="w-4 h-4 rounded accent-indigo-600"
                        :checked="selected.includes(h.id)"
                        :disabled="history.length < 2"
                        @change="toggle(h.id)"
                    />
                    <span class="tabular-nums text-gray-700 dark:text-gray-200">{{
                        formatScanDate(h.scanned_at)
                    }}</span>
                    <span v-if="i === history.length - 1" class="ui-chip py-0 text-[10px]">{{
                        t('huidig', 'current')
                    }}</span>
                    <span class="ml-auto flex items-center gap-2">
                        <span :class="['text-xs', toneClasses(verdictMeta(h.verdict).tone).text]">{{
                            verdictMeta(h.verdict).label
                        }}</span>
                        <span
                            class="font-bold tracking-tight tabular-nums text-gray-900 dark:text-white w-9 text-right"
                            >{{ formatScore(h.score) }}</span
                        >
                    </span>
                </label>
            </li>
        </ol>

        <p v-if="history.length < 2" class="mt-3 ui-panel-muted px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
            {{
                t(
                    'Dit is de eerste scan. Na een volgende scan zie je hier wat er veranderd is.',
                    'This is the first scan. After the next scan you will see here what has changed.',
                )
            }}
        </p>

        <div v-else-if="pair" class="mt-4 rounded-xl border border-hairline overflow-hidden">
            <div class="ui-card-header px-4 py-2.5 flex flex-wrap items-center gap-2 text-sm">
                <span class="font-semibold text-gray-900 dark:text-white">{{ t('Voor / na', 'Before / after') }}</span>
                <span class="tabular-nums text-gray-600 dark:text-gray-300">
                    {{ formatScore(pair.before.score) }} → {{ formatScore(pair.after.score) }}
                </span>
                <span
                    :class="[
                        'ml-auto text-xs font-semibold tabular-nums px-2 py-0.5 rounded-md',
                        delta >= 0
                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300'
                            : 'bg-red-100 text-red-800 dark:bg-red-950/50 dark:text-red-300',
                    ]"
                    >{{ delta >= 0 ? '+' : '−' }}{{ formatScore(Math.abs(Math.round(delta * 10) / 10)) }}</span
                >
            </div>
            <table class="w-full text-xs">
                <caption class="sr-only">
                    {{
                        t('Status per protocol voor en na', 'Status per protocol before and after')
                    }}
                </caption>
                <tbody class="divide-y divide-hairline">
                    <tr
                        v-for="c in checks"
                        :key="c.key"
                        :class="
                            pair.before.statuses[c.key] !== pair.after.statuses[c.key]
                                ? 'bg-indigo-50/60 dark:bg-indigo-950/20'
                                : ''
                        "
                    >
                        <th
                            scope="row"
                            class="text-left font-semibold px-4 py-1.5 text-gray-900 dark:text-white w-24 whitespace-nowrap"
                        >
                            {{ c.label }}
                        </th>
                        <td class="py-1.5"><StatusBadge :status="pair.before.statuses[c.key]" /></td>
                        <td class="py-1.5 w-6">
                            <ArrowRight class="w-3 h-3 text-gray-400" :aria-label="t('wordt', 'becomes')" />
                        </td>
                        <td class="py-1.5 pr-4"><StatusBadge :status="pair.after.statuses[c.key]" /></td>
                    </tr>
                </tbody>
            </table>
            <div v-if="changes.length" class="px-4 py-3 border-t border-hairline">
                <p class="ui-section-title mb-1.5">{{ t('Wat is er veranderd', 'What has changed') }}</p>
                <ul class="space-y-1 text-sm text-gray-700 dark:text-gray-200 list-disc pl-4">
                    <li v-for="(ch, i) in changes" :key="i">{{ ch }}</li>
                </ul>
            </div>
        </div>
        <p v-else class="mt-3 ui-help">
            {{ t('Selecteer nog een scan om te vergelijken.', 'Select one more scan to compare.') }}
        </p>
    </section>
</template>
