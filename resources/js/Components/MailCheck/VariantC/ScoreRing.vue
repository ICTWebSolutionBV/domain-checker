<script setup>
import { computed } from 'vue'
import { t } from '@/composables/useMailCheckI18n'

// Score 0-10 as a ring, red -> orange -> green. While `progress` is set (0..1) it shows scan progress instead.
const props = defineProps({
    score: { type: Number, required: true },
    size: { type: Number, default: 56 },
    progress: { type: Number, default: null },
    print: { type: Boolean, default: false },
})

const R = 15.9155 // circumference 100, so the dash array is a percentage
const scanning = computed(() => props.progress !== null)
const pct = computed(() => (scanning.value ? props.progress * 100 : props.score * 10))
const colour = computed(() => {
    if (scanning.value) return '#6366f1'
    if (props.score >= 8) return '#10b981'
    if (props.score >= 5) return '#f59e0b'
    return '#ef4444'
})
</script>

<template>
    <div
        class="relative shrink-0"
        :style="{ width: `${size}px`, height: `${size}px` }"
        role="img"
        :aria-label="
            scanning
                ? t('Scan bezig', 'Scan in progress')
                : t(`Score ${score.toFixed(1)} van 10`, `Score ${score.toFixed(1)} out of 10`)
        "
    >
        <svg viewBox="0 0 36 36" class="w-full h-full -rotate-90">
            <circle
                cx="18"
                cy="18"
                :r="R"
                fill="none"
                stroke-width="3.2"
                :class="print ? 'stroke-gray-200' : 'stroke-gray-200 dark:stroke-gray-700'"
            />
            <circle
                cx="18"
                cy="18"
                :r="R"
                fill="none"
                stroke-width="3.2"
                stroke-linecap="round"
                :stroke="colour"
                :stroke-dasharray="`${pct} ${100 - pct}`"
                class="transition-all duration-500"
            />
        </svg>
        <span
            class="absolute inset-0 flex items-center justify-center font-bold tracking-tight tabular-nums leading-none"
            :class="print ? 'text-gray-900' : 'text-gray-900 dark:text-white'"
            :style="{ fontSize: `${Math.round(size * 0.3)}px` }"
            aria-hidden="true"
        >
            {{ scanning ? '…' : score.toFixed(1) }}
        </span>
    </div>
</template>
