<script setup>
import { computed } from 'vue'
import { intlLocale, t } from '@/composables/useMailCheckI18n.js'

// Score ring: a conic gradient red -> orange -> green, revealed up to the score,
// so the colour at the tip of the arc says how good it is.
const props = defineProps({
    score: { type: Number, default: null },
    size: { type: Number, default: 128 },
    scanning: { type: Boolean, default: false },
    paper: { type: Boolean, default: false },
})

const label = computed(() => {
    if (props.scanning || props.score === null) return '…'
    return Number.isInteger(props.score)
        ? String(props.score)
        : props.score.toLocaleString(intlLocale(), { minimumFractionDigits: 1, maximumFractionDigits: 1 })
})

const ringStyle = computed(() => ({
    width: `${props.size}px`,
    height: `${props.size}px`,
    '--score': props.scanning ? 0 : (props.score ?? 0),
    '--ring-width': `${Math.round(props.size * 0.09)}px`,
}))
</script>

<template>
    <div
        :class="['score-ring relative shrink-0 rounded-full', paper ? 'score-ring--paper' : '']"
        :style="ringStyle"
        role="img"
        :aria-label="
            scanning
                ? t('Score wordt berekend', 'Score is being calculated')
                : t(`Score ${label} van 10`, `Score ${label} out of 10`)
        "
    >
        <div :class="['score-ring__arc absolute inset-0 rounded-full', scanning ? 'animate-pulse' : '']" />
        <div class="absolute inset-0 flex flex-col items-center justify-center leading-none">
            <span
                :class="[
                    'font-bold tracking-tight tabular-nums',
                    size >= 110 ? 'text-4xl' : 'text-2xl',
                    paper ? 'text-gray-900' : 'text-gray-900 dark:text-white',
                ]"
                >{{ label }}</span
            >
            <span
                :class="['mt-1 text-[11px] font-medium', paper ? 'text-gray-500' : 'text-gray-500 dark:text-gray-400']"
                >{{ t('van 10', 'out of 10') }}</span
            >
        </div>
    </div>
</template>

<style scoped>
@property --score {
    syntax: '<number>';
    inherits: true;
    initial-value: 0;
}

.score-ring {
    --ring-track: var(--color-hairline);
    transition: --score 900ms cubic-bezier(0.2, 0.7, 0.2, 1);
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
}

.score-ring--paper {
    --ring-track: #e5e7eb;
}

.score-ring__arc {
    background:
        conic-gradient(transparent calc(var(--score) * 10%), var(--ring-track) 0),
        conic-gradient(#ef4444, #f97316 30%, #f59e0b 50%, #84cc16 75%, #10b981);
    mask: radial-gradient(
        farthest-side,
        transparent calc(100% - var(--ring-width)),
        #000 calc(100% - var(--ring-width) + 1px)
    );
}
</style>
