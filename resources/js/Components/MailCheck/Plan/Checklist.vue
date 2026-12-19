<script setup>
import { computed } from 'vue'
import { CircleAlert, ListChecks } from '@lucide/vue'
import { t } from '@/composables/useMailCheckI18n'

// Overname-checklist. Items ({ id, label, detail?, done }) are owned by the page, so the report shows the same ticks.
const props = defineProps({
    items: { type: Array, required: true },
    note: { type: String, default: '' },
    error: { type: String, default: '' },
    empty: { type: String, default: '' },
})

const emit = defineEmits(['toggle'])

const done = computed(() => props.items.filter((i) => i.done).length)
</script>

<template>
    <section class="ui-card overflow-hidden" aria-labelledby="vd-checklist-title">
        <div class="ui-card-header px-5 py-4">
            <div class="flex items-center justify-between gap-3">
                <h2
                    id="vd-checklist-title"
                    class="font-bold tracking-tight text-lg text-gray-900 dark:text-white flex items-center gap-2"
                >
                    <ListChecks class="w-5 h-5 text-indigo-500" aria-hidden="true" />
                    {{ t('Overname-checklist', 'Handover checklist') }}
                </h2>
                <span v-if="items.length" class="text-xs font-medium text-gray-500 dark:text-gray-400 tabular-nums"
                    >{{ done }}/{{ items.length }}</span
                >
            </div>
            <div
                class="mt-3 h-1.5 rounded-full bg-gray-200 dark:bg-gray-800 overflow-hidden"
                role="progressbar"
                :aria-valuenow="done"
                aria-valuemin="0"
                :aria-valuemax="items.length"
                :aria-label="t('Afgerond', 'Completed')"
            >
                <div
                    class="h-full rounded-full bg-emerald-500 transition-[width] duration-300"
                    :style="{ width: `${items.length ? (done / items.length) * 100 : 0}%` }"
                />
            </div>
        </div>
        <p v-if="!items.length" class="px-5 py-4 text-sm text-gray-600 dark:text-gray-300">
            {{ empty || t('Geen taken voor de overname.', 'No tasks for the handover.') }}
        </p>
        <ul class="divide-y divide-hairline">
            <li v-for="item in items" :key="item.id">
                <label
                    class="flex items-start gap-3 px-5 py-3 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/40 transition-colors"
                >
                    <input
                        :checked="item.done"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 shrink-0 rounded border-field-line text-indigo-600 accent-indigo-600 focus-visible:outline-2 focus-visible:outline-indigo-500"
                        @change="emit('toggle', item.id)"
                    />
                    <span class="min-w-0">
                        <span
                            :class="[
                                'block text-sm leading-snug',
                                item.done
                                    ? 'text-gray-400 dark:text-gray-500 line-through'
                                    : 'text-gray-800 dark:text-gray-100',
                            ]"
                            >{{ item.label }}</span
                        >
                        <span v-if="item.detail" class="block mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{
                            item.detail
                        }}</span>
                    </span>
                </label>
            </li>
        </ul>
        <p
            v-if="error"
            role="alert"
            class="flex items-center gap-2 px-5 py-3 border-t border-hairline text-sm text-red-700 dark:text-red-300"
        >
            <CircleAlert class="w-4 h-4 shrink-0" aria-hidden="true" />
            {{ error }}
        </p>
        <p v-if="note" class="ui-help px-5 py-3 border-t border-hairline">{{ note }}</p>
    </section>
</template>
