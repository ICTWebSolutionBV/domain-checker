<script setup>
import { computed, ref, watch } from 'vue'
import { ArrowRight } from '@lucide/vue'
import { checks, formatScanDate, verdictMeta, toneClasses } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'
import StatusBadge from './StatusBadge.vue'

// Score sparkline plus a before/after comparison of two selected scans.
const props = defineProps({
    history: { type: Array, required: true },
})

const selected = ref([])
watch(
    () => props.history,
    (h) => (selected.value = h.length > 1 ? [h[0].id, h[h.length - 1].id] : []),
    { immediate: true },
)

function toggle(id) {
    if (selected.value.includes(id)) selected.value = selected.value.filter((s) => s !== id)
    else selected.value = [...selected.value, id].slice(-2) // keep the two most recently picked
}

const W = 240
const H = 48
const points = computed(() => {
    const n = props.history.length
    return props.history.map((h, i) => ({
        id: h.id,
        x: n > 1 ? 6 + (i * (W - 12)) / (n - 1) : W / 2,
        y: H - 6 - (h.score / 10) * (H - 12),
    }))
})
const path = computed(() => points.value.map((p, i) => `${i ? 'L' : 'M'}${p.x},${p.y}`).join(' '))

const pair = computed(() => {
    if (selected.value.length !== 2) return null
    const idx = selected.value.map((id) => props.history.findIndex((h) => h.id === id)).sort((a, b) => a - b)
    const [before, after] = idx.map((i) => props.history[i])
    return {
        before,
        after,
        delta: Math.round((after.score - before.score) * 10) / 10,
        changes: props.history.slice(idx[0] + 1, idx[1] + 1).flatMap((h) => h.changes),
    }
})
</script>

<template>
    <div class="grid gap-4 md:grid-cols-[minmax(0,300px)_minmax(0,1fr)]">
        <div class="space-y-2">
            <svg
                :viewBox="`0 0 ${W} ${H}`"
                class="w-full h-12 overflow-visible"
                role="img"
                :aria-label="`${t('Score per scan', 'Score per scan')}: ${history.map((h) => h.score.toFixed(1)).join(', ')}`"
            >
                <path :d="path" fill="none" stroke-width="1.5" class="stroke-indigo-500" />
                <circle
                    v-for="p in points"
                    :key="p.id"
                    :cx="p.x"
                    :cy="p.y"
                    :r="selected.includes(p.id) ? 3.5 : 2.5"
                    :class="selected.includes(p.id) ? 'fill-indigo-600' : 'fill-gray-400'"
                />
            </svg>
            <ul class="divide-y divide-hairline border border-hairline rounded-lg text-xs">
                <li v-for="h in [...history].reverse()" :key="h.id">
                    <label
                        class="flex items-center gap-2 px-2.5 py-1.5 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/40"
                    >
                        <input
                            type="checkbox"
                            class="w-3.5 h-3.5 accent-indigo-600"
                            :checked="selected.includes(h.id)"
                            @change="toggle(h.id)"
                        />
                        <span class="font-mono tabular-nums text-gray-700 dark:text-gray-300">{{
                            formatScanDate(h.scanned_at)
                        }}</span>
                        <span
                            :class="[
                                'ml-auto font-semibold tabular-nums',
                                toneClasses(verdictMeta(h.verdict).tone).text,
                            ]"
                        >
                            {{ h.score.toFixed(1) }}
                        </span>
                    </label>
                </li>
            </ul>
            <p class="ui-help">
                {{ t('Vink twee scans aan om ze te vergelijken.', 'Tick two scans to compare them.') }}
            </p>
        </div>

        <div v-if="pair" class="min-w-0">
            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 mb-2 text-xs">
                <span class="font-mono">{{ formatScanDate(pair.before.scanned_at) }}</span>
                <ArrowRight class="w-3.5 h-3.5 self-center text-gray-400" aria-hidden="true" />
                <span class="font-mono">{{ formatScanDate(pair.after.scanned_at) }}</span>
                <span
                    :class="[
                        'font-semibold tabular-nums',
                        pair.delta > 0
                            ? 'text-emerald-700 dark:text-emerald-300'
                            : pair.delta < 0
                              ? 'text-red-700 dark:text-red-300'
                              : 'text-gray-500',
                    ]"
                >
                    {{ pair.before.score.toFixed(1) }} → {{ pair.after.score.toFixed(1) }} ({{
                        pair.delta > 0 ? '+' : ''
                    }}{{ pair.delta.toFixed(1) }})
                </span>
            </div>
            <div class="rounded-lg border border-hairline overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-gray-50 dark:bg-gray-950/50 border-b border-hairline">
                        <tr class="text-left text-[10px] uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <th class="px-2.5 py-1.5 font-semibold">{{ t('Protocol', 'Protocol') }}</th>
                            <th class="px-2.5 py-1.5 font-semibold">{{ t('Voor', 'Before') }}</th>
                            <th class="px-2.5 py-1.5 font-semibold">{{ t('Na', 'After') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-hairline">
                        <tr
                            v-for="c in checks"
                            :key="c.key"
                            :class="
                                pair.before.statuses[c.key] !== pair.after.statuses[c.key] &&
                                'bg-indigo-50/60 dark:bg-indigo-950/20'
                            "
                        >
                            <td class="px-2.5 py-1 font-semibold text-gray-900 dark:text-white">
                                {{ c.label }}
                                <span
                                    v-if="pair.before.statuses[c.key] !== pair.after.statuses[c.key]"
                                    class="ml-1 text-[10px] font-normal text-indigo-600 dark:text-indigo-400"
                                    >{{ t('gewijzigd', 'changed') }}</span
                                >
                            </td>
                            <td class="px-2.5 py-1"><StatusBadge :status="pair.before.statuses[c.key]" /></td>
                            <td class="px-2.5 py-1"><StatusBadge :status="pair.after.statuses[c.key]" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="ui-section-title mt-3 mb-1">{{ t('Wat is veranderd', 'What changed') }}</p>
            <ul class="list-disc pl-5 space-y-0.5 text-[13px] text-gray-700 dark:text-gray-300">
                <li v-for="(c, i) in pair.changes" :key="i">{{ c }}</li>
            </ul>
        </div>
        <p v-else-if="history.length < 2" class="text-[13px] text-gray-500 self-center">
            {{
                t(
                    'Dit is de eerste scan van dit domein. Na een volgende scan zie je hier wat er veranderd is.',
                    'This is the first scan of this domain. After the next scan you will see what changed here.',
                )
            }}
        </p>
        <p v-else class="text-[13px] text-gray-500 self-center">
            {{ t('Kies twee scans om te vergelijken.', 'Pick two scans to compare.') }}
        </p>
    </div>
</template>
