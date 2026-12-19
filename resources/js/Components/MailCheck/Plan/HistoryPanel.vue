<script setup>
import { computed, ref, watch } from 'vue'
import { CircleAlert, History, X } from '@lucide/vue'
import { formatScanDate, verdictMeta, toneClasses } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'
import HistoryCompare from './HistoryCompare.vue'
import { compareScans, fmtScore } from './route.js'

// Score sparkline plus a two-scan selector with the comparison below; `removable` adds a cross per scan.
const props = defineProps({
    history: { type: Array, required: true },
    removable: { type: Boolean, default: false },
    note: { type: String, default: '' },
    error: { type: String, default: '' },
})
const emit = defineEmits(['remove'])

const selected = ref([])
watch(
    () => props.history,
    (h) => (selected.value = h.length > 1 ? [h[0].id, h[h.length - 1].id] : []),
    { immediate: true },
)

function toggle(id) {
    if (selected.value.includes(id)) selected.value = selected.value.filter((s) => s !== id)
    else selected.value = [...selected.value, id].slice(-2)
}

const cmp = computed(() =>
    selected.value.length === 2 ? compareScans(props.history, selected.value[0], selected.value[1]) : null,
)

// Sparkline geometry: 0..10 on a 300x60 box.
const W = 300
const H = 60
const points = computed(() =>
    props.history.map((h, i) => ({
        id: h.id,
        x: props.history.length === 1 ? W / 2 : 8 + (i * (W - 16)) / (props.history.length - 1),
        y: H - 6 - (h.score / 10) * (H - 12),
        tone: toneClasses(verdictMeta(h.verdict).tone),
    })),
)
const line = computed(() => points.value.map((p) => `${p.x},${p.y}`).join(' '))
</script>

<template>
    <section id="vd-history" class="ui-card p-5 sm:p-6 scroll-mt-20" aria-labelledby="vd-history-title">
        <h2
            id="vd-history-title"
            class="font-bold tracking-tight text-lg text-gray-900 dark:text-white flex items-center gap-2"
        >
            <History class="w-5 h-5 text-indigo-500" aria-hidden="true" />
            {{ t('Historie', 'History') }}
        </h2>
        <p v-if="note" class="ui-help mt-1">{{ note }}</p>
        <p v-if="history.length > 1" class="ui-help mt-1">
            {{ t('Kies twee scans om ze te vergelijken.', 'Pick two scans to compare them.') }}
        </p>

        <svg v-if="history.length > 1" :viewBox="`0 0 ${W} ${H}`" class="w-full max-w-md h-16 mt-4" aria-hidden="true">
            <polyline :points="line" fill="none" stroke-width="2" class="stroke-indigo-500" stroke-linejoin="round" />
            <circle
                v-for="p in points"
                :key="p.id"
                :cx="p.x"
                :cy="p.y"
                :r="selected.includes(p.id) ? 5 : 3.5"
                :fill="p.tone.hex"
                class="stroke-surface"
                stroke-width="2"
            />
        </svg>

        <ul class="mt-3 flex gap-2 overflow-x-auto pb-1" aria-label="Scans">
            <li v-for="h in history" :key="h.id" class="shrink-0 relative">
                <button
                    type="button"
                    :aria-pressed="selected.includes(h.id)"
                    :class="[
                        'text-left rounded-xl border px-3 py-2 transition-colors focus-visible:outline-2 focus-visible:outline-indigo-500',
                        removable && 'pr-8',
                        selected.includes(h.id)
                            ? 'border-indigo-400 bg-indigo-50 dark:bg-indigo-950/40 dark:border-indigo-700'
                            : 'border-hairline hover:bg-gray-50 dark:hover:bg-gray-800/50',
                    ]"
                    @click="toggle(h.id)"
                >
                    <span class="block text-[11px] text-gray-500 dark:text-gray-400">{{
                        formatScanDate(h.scanned_at)
                    }}</span>
                    <span class="flex items-center gap-2 mt-0.5">
                        <span class="font-bold tracking-tight text-lg text-gray-900 dark:text-white">{{
                            fmtScore(h.score)
                        }}</span>
                        <span :class="['text-[11px] font-medium', toneClasses(verdictMeta(h.verdict).tone).text]">{{
                            verdictMeta(h.verdict).label
                        }}</span>
                    </span>
                </button>
                <button
                    v-if="removable"
                    type="button"
                    :aria-label="`${t('Deze scan verwijderen', 'Remove this scan')}: ${formatScanDate(h.scanned_at)}`"
                    :title="t('Deze scan verwijderen', 'Remove this scan')"
                    class="absolute top-1.5 right-1.5 rounded-md p-1 text-gray-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40 dark:hover:text-red-400 focus-visible:outline-2 focus-visible:outline-indigo-500 focus-visible:text-red-600"
                    @click="emit('remove', h.id)"
                >
                    <X class="w-3.5 h-3.5" aria-hidden="true" />
                </button>
            </li>
        </ul>
        <p v-if="error" role="alert" class="mt-2 flex items-center gap-2 text-sm text-red-700 dark:text-red-300">
            <CircleAlert class="w-4 h-4 shrink-0" aria-hidden="true" />
            {{ error }}
        </p>

        <div class="mt-5 pt-5 border-t border-hairline">
            <HistoryCompare v-if="cmp" :cmp="cmp" all-rows />
            <p v-else-if="history.length === 1" class="text-sm text-gray-600 dark:text-gray-300">
                {{
                    t(
                        'Zodra de uitkomst verandert, ziet u hier de vergelijking.',
                        'Once the result changes, the comparison appears here.',
                    )
                }}
            </p>
            <p v-else class="text-sm text-gray-600 dark:text-gray-300">
                {{ t('Kies nog een scan om te vergelijken.', 'Pick another scan to compare.') }}
            </p>
        </div>
    </section>
</template>
