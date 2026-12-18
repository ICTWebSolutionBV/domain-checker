<script setup>
import { computed } from 'vue'
import { t } from '@/composables/useMailCheckI18n'
import { formatScore } from './helpers'

// Score out of 10 as a ring whose arc runs red → amber → emerald (a conic gradient, masked to a ring).
// While scanning (`progress` set) it shows the scan progress in indigo instead.
const props = defineProps({
    score: { type: Number, required: true },
    size: { type: Number, default: 132 },
    progress: { type: Number, default: null },
    paper: { type: Boolean, default: false },
})

const scanning = computed(() => props.progress !== null)
const ring = computed(() => ({
    '--vb-a': `${(scanning.value ? props.progress : props.score / 10) * 360}deg`,
    background: [
        'conic-gradient(transparent 0deg var(--vb-a), var(--vb-track) var(--vb-a) 360deg)',
        scanning.value
            ? 'conic-gradient(var(--color-indigo-500), var(--color-indigo-500))'
            : 'conic-gradient(#ef4444, #f59e0b 50%, #10b981 95%)',
    ].join(', '),
    mask: `radial-gradient(farthest-side, transparent calc(100% - ${Math.round(props.size * 0.09)}px), #000 calc(100% - ${Math.round(props.size * 0.09) - 1}px))`,
}))
</script>

<template>
    <div class="relative shrink-0" :style="{ width: `${size}px`, height: `${size}px` }">
        <div
            :class="['vb-ring absolute inset-0 rounded-full', paper ? 'vb-ring-paper' : '']"
            :style="ring"
            aria-hidden="true"
        />
        <div class="absolute inset-0 flex flex-col items-center justify-center">
            <span v-if="scanning" class="text-sm font-semibold text-gray-400 tabular-nums"
                >{{ Math.round(progress * 100) }}%</span
            >
            <template v-else>
                <span
                    :class="[
                        'font-bold tracking-tight tabular-nums leading-none',
                        paper ? 'text-gray-900' : 'text-gray-900 dark:text-white',
                    ]"
                    :style="{ fontSize: `${Math.round(size * 0.27)}px` }"
                    >{{ formatScore(score) }}</span
                >
                <span class="text-[11px] text-gray-500 mt-1">{{ t('van 10', 'out of 10') }}</span>
            </template>
        </div>
    </div>
</template>

<style>
@property --vb-a {
    syntax: '<angle>';
    inherits: false;
    initial-value: 0deg;
}

.vb-ring {
    --vb-track: var(--color-gray-200);
    transition: --vb-a 0.8s ease-out;
}

.dark .vb-ring:not(.vb-ring-paper) {
    --vb-track: var(--color-gray-800);
}

.vb-ring-paper {
    --vb-track: #e5e7eb;
}
</style>
