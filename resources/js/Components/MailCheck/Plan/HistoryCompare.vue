<script setup>
import { computed } from 'vue'
import { ArrowRight, TrendingUp, TrendingDown, Minus } from '@lucide/vue'
import { checkMeta, formatScanDate, verdictMeta, toneClasses } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'
import StatusBadge from './StatusBadge.vue'
import { fmtScore as fmt } from './route.js'

// Before/after of two scans: score delta, protocols that changed and the change notes.
const props = defineProps({
    cmp: { type: Object, required: true },
    allRows: { type: Boolean, default: false },
})

const rows = computed(() => (props.allRows ? props.cmp.rows : props.cmp.rows.filter((r) => r.changed)))
const trend = computed(() => {
    if (props.cmp.delta > 0) return { icon: TrendingUp, cls: toneClasses('emerald'), sign: '+' }
    if (props.cmp.delta < 0) return { icon: TrendingDown, cls: toneClasses('red'), sign: '−' }
    return { icon: Minus, cls: toneClasses('gray'), sign: '±' }
})
</script>

<template>
    <div class="grid gap-5 md:grid-cols-[minmax(0,12rem)_minmax(0,1fr)]">
        <div>
            <div class="flex items-end gap-3">
                <div>
                    <p class="text-[11px] text-gray-500 dark:text-gray-400 whitespace-nowrap">
                        {{ formatScanDate(cmp.from.scanned_at) }}
                    </p>
                    <p class="font-bold tracking-tight text-3xl text-gray-400 dark:text-gray-500 leading-none mt-1">
                        {{ fmt(cmp.from.score) }}
                    </p>
                </div>
                <ArrowRight class="w-5 h-5 text-gray-400 mb-1" aria-hidden="true" />
                <div>
                    <p class="text-[11px] text-gray-500 dark:text-gray-400 whitespace-nowrap">
                        {{ formatScanDate(cmp.to.scanned_at) }}
                    </p>
                    <p class="font-bold tracking-tight text-3xl text-gray-900 dark:text-white leading-none mt-1">
                        {{ fmt(cmp.to.score) }}
                    </p>
                </div>
            </div>
            <p
                :class="[
                    'mt-3 inline-flex items-center gap-1.5 rounded-lg border px-2 py-1 text-sm font-semibold',
                    trend.cls.bg,
                    trend.cls.border,
                    trend.cls.text,
                ]"
            >
                <component :is="trend.icon" class="w-4 h-4" aria-hidden="true" />
                {{ trend.sign }}{{ fmt(Math.abs(cmp.delta)) }} {{ t('punten', 'points') }}
            </p>
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                {{ verdictMeta(cmp.from.verdict).label }} → {{ verdictMeta(cmp.to.verdict).label }}
            </p>
        </div>

        <div class="grid gap-x-8 gap-y-4 sm:grid-cols-[auto_minmax(0,1fr)]">
            <div>
                <p class="ui-section-title mb-2">Status per protocol</p>
                <p v-if="!rows.length" class="text-sm text-gray-500 dark:text-gray-400">
                    {{ t('Geen statuswijzigingen.', 'No status changes.') }}
                </p>
                <ul class="space-y-1.5">
                    <li v-for="r in rows" :key="r.key" class="flex items-center gap-1.5 text-xs">
                        <span class="w-16 font-semibold text-gray-700 dark:text-gray-200">{{
                            checkMeta(r.key).label
                        }}</span>
                        <StatusBadge :status="r.from" :class="r.changed ? 'opacity-70' : ''" />
                        <template v-if="r.changed">
                            <ArrowRight class="w-3 h-3 text-gray-400" :aria-label="t('werd', 'became')" />
                            <StatusBadge :status="r.to" />
                        </template>
                    </li>
                </ul>
            </div>
            <div>
                <p class="ui-section-title mb-2">{{ t('Wat is er veranderd', 'What has changed') }}</p>
                <ul class="space-y-1.5 text-sm text-gray-700 dark:text-gray-200 list-disc pl-4 marker:text-gray-400">
                    <li v-for="(c, i) in cmp.changes" :key="i">{{ c }}</li>
                </ul>
            </div>
        </div>
    </div>
</template>
