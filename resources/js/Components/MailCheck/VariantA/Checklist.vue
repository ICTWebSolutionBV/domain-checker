<script setup>
import { computed, ref, watch } from 'vue'
import { t } from '@/composables/useMailCheckI18n.js'

const props = defineProps({
    items: { type: Array, required: true },
})

// Demo: ticks live in the page only; the real thing stores them with the scan.
const local = ref([])
watch(
    () => props.items,
    (items) => (local.value = items.map((i) => ({ ...i }))),
    { immediate: true },
)
const doneCount = computed(() => local.value.filter((i) => i.done).length)
</script>

<template>
    <section class="ui-card p-5" aria-labelledby="checklist-title">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 id="checklist-title" class="font-bold tracking-tight text-xl text-gray-900 dark:text-white">
                    {{ t('Overname-checklist', 'Handover checklist') }}
                </h2>
                <p class="ui-help mt-0.5">
                    {{
                        t(
                            'Samengesteld uit de provider, de diensten en de bevindingen.',
                            'Put together from the provider, the services and the findings.',
                        )
                    }}
                </p>
            </div>
            <span class="ui-chip tabular-nums shrink-0">{{ doneCount }} / {{ local.length }}</span>
        </div>
        <div
            class="mt-3 h-1.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden"
            role="progressbar"
            :aria-valuenow="doneCount"
            aria-valuemin="0"
            :aria-valuemax="local.length"
            :aria-label="t('Afgevinkt', 'Ticked off')"
        >
            <div
                class="h-full bg-emerald-500 transition-[width] duration-300"
                :style="{ width: `${(doneCount / local.length) * 100}%` }"
            />
        </div>
        <ul class="mt-4 space-y-1">
            <li v-for="item in local" :key="item.id">
                <label
                    class="flex items-start gap-3 rounded-lg px-2 py-2 -mx-2 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/60"
                >
                    <input
                        v-model="item.done"
                        type="checkbox"
                        class="mt-0.5 w-4 h-4 rounded accent-emerald-600 shrink-0"
                    />
                    <span
                        :class="[
                            'text-sm',
                            item.done
                                ? 'text-gray-500 dark:text-gray-400 line-through decoration-gray-400/60'
                                : 'text-gray-800 dark:text-gray-100',
                        ]"
                        >{{ item.label }}</span
                    >
                </label>
            </li>
        </ul>
    </section>
</template>
