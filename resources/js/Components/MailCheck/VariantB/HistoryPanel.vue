<script setup>
import { computed, ref, watch } from 'vue'
import { ArrowRight } from '@lucide/vue'
import { checks, icons, statusMeta, toneClasses, verdictMeta } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'
import Sparkline from './Sparkline.vue'
import { formatDate as formatScanDate, formatScore } from './helpers'

// History in the slide-over: sparkline, pick two scans, compare status per protocol and list what changed.
const props = defineProps({
    history: { type: Array, required: true },
})

const picked = ref([])
watch(
    () => props.history,
    (h) => (picked.value = h.slice(-2).map((s) => s.id)),
    { immediate: true },
)

function toggle(id) {
    if (picked.value.includes(id)) picked.value = picked.value.filter((p) => p !== id)
    else picked.value = [...picked.value, id].slice(-2)
}

const pair = computed(() => {
    const idx = props.history.map((s, i) => (picked.value.includes(s.id) ? i : -1)).filter((i) => i >= 0)
    return idx.length === 2 ? idx : null
})
const before = computed(() => pair.value && props.history[pair.value[0]])
const after = computed(() => pair.value && props.history[pair.value[1]])
const changes = computed(() =>
    pair.value ? props.history.slice(pair.value[0] + 1, pair.value[1] + 1).flatMap((s) => s.changes) : [],
)
const st = (key) => statusMeta(key)
const tone = (key) => toneClasses(statusMeta(key).tone)
</script>

<template>
    <section class="ui-card p-4">
        <Sparkline :scores="history.map((s) => s.score)" :height="72" />
        <p class="ui-help mt-2">
            {{
                t(
                    'Score per scan. Kies hieronder twee scans om ze te vergelijken.',
                    'Score per scan. Pick two scans below to compare them.',
                )
            }}
        </p>
    </section>

    <section>
        <h3 class="ui-section-title mb-2">Scans</h3>
        <ul class="ui-card divide-y divide-hairline">
            <li v-for="s in history" :key="s.id">
                <label
                    class="flex items-center gap-3 px-3 py-2.5 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                >
                    <input
                        type="checkbox"
                        class="w-4 h-4 accent-indigo-600"
                        :checked="picked.includes(s.id)"
                        @change="toggle(s.id)"
                    />
                    <span class="flex-1 text-sm text-gray-900 dark:text-white">{{ formatScanDate(s.scanned_at) }}</span>
                    <span :class="['text-xs font-medium', toneClasses(verdictMeta(s.verdict).tone).text]">{{
                        verdictMeta(s.verdict).label
                    }}</span>
                    <span class="w-10 text-right text-sm font-bold tabular-nums text-gray-900 dark:text-white">{{
                        formatScore(s.score)
                    }}</span>
                </label>
            </li>
        </ul>
    </section>

    <section v-if="pair">
        <h3 class="ui-section-title mb-2">{{ t('Voor en na', 'Before and after') }}</h3>
        <div class="ui-card overflow-hidden">
            <div
                class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 px-3 py-2 ui-card-header text-xs text-gray-500"
            >
                <span
                    >{{ formatScanDate(before.scanned_at) }} ·
                    <strong class="tabular-nums">{{ before.score }}</strong></span
                >
                <ArrowRight class="w-3.5 h-3.5" aria-hidden="true" />
                <span
                    >{{ formatScanDate(after.scanned_at) }} ·
                    <strong class="tabular-nums">{{ after.score }}</strong></span
                >
            </div>
            <table class="w-full text-xs">
                <tbody>
                    <tr
                        v-for="c in checks"
                        :key="c.key"
                        :class="[
                            'border-t border-hairline',
                            before.statuses[c.key] !== after.statuses[c.key] && 'bg-indigo-50/60 dark:bg-indigo-950/20',
                        ]"
                    >
                        <th scope="row" class="px-3 py-1.5 text-left font-semibold text-gray-900 dark:text-white w-20">
                            {{ c.label }}
                        </th>
                        <td v-for="s in [before, after]" :key="s.id" class="px-3 py-1.5">
                            <span :class="['inline-flex items-center gap-1', tone(s.statuses[c.key]).text]">
                                <component
                                    :is="icons[st(s.statuses[c.key]).icon]"
                                    class="w-3.5 h-3.5"
                                    aria-hidden="true"
                                />
                                {{ st(s.statuses[c.key]).label }}
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <h3 class="ui-section-title mt-4 mb-2">{{ t('Wat er veranderde', 'What changed') }}</h3>
        <ul class="space-y-1.5 text-sm text-gray-700 dark:text-gray-300 list-disc pl-5">
            <li v-for="(ch, i) in changes" :key="i">{{ ch }}</li>
        </ul>
    </section>
    <p v-else class="ui-panel-muted px-3 py-2.5 text-sm text-gray-600 dark:text-gray-300">
        {{
            history.length < 2
                ? t(
                      'Er is nog maar één scan. Na de volgende scan kunt u vergelijken.',
                      'There is only one scan so far. You can compare after the next one.',
                  )
                : t('Kies twee scans.', 'Pick two scans.')
        }}
    </p>
</template>
