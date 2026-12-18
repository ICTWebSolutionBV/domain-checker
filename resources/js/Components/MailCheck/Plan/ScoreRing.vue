<script setup>
import { computed } from 'vue'
import { tones } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'
import { fmtScore } from './route.js'

// Score ring, red -> orange -> green. While scanning it shows the progress in indigo.
const props = defineProps({
    score: { type: Number, default: 0 },
    progress: { type: Number, default: 1 },
    scanning: { type: Boolean, default: false },
    size: { type: Number, default: 132 },
    paper: { type: Boolean, default: false },
})

const R = 52
const CIRC = 2 * Math.PI * R

function mix(a, b, t) {
    const pa = a.match(/\w\w/g).map((h) => parseInt(h, 16))
    const pb = b.match(/\w\w/g).map((h) => parseInt(h, 16))
    return `rgb(${pa.map((v, i) => Math.round(v + (pb[i] - v) * t)).join(' ')})`
}

const color = computed(() => {
    if (props.scanning) return '#6366f1'
    const s = Math.min(Math.max(props.score, 0), 10) / 10
    return s < 0.5 ? mix(tones.red.hex, tones.amber.hex, s * 2) : mix(tones.amber.hex, tones.emerald.hex, (s - 0.5) * 2)
})

const offset = computed(() => CIRC * (1 - (props.scanning ? props.progress : props.score / 10)))
</script>

<template>
    <div
        class="relative shrink-0"
        :style="{ width: `${size}px`, height: `${size}px` }"
        role="img"
        :aria-label="
            scanning
                ? t('Scan loopt', 'Scan in progress')
                : t(`Score ${score.toFixed(1)} van 10`, `Score ${score.toFixed(1)} out of 10`)
        "
    >
        <svg viewBox="0 0 120 120" class="w-full h-full -rotate-90">
            <circle
                cx="60"
                cy="60"
                :r="R"
                fill="none"
                stroke-width="10"
                :class="paper ? 'stroke-gray-200' : 'stroke-gray-200 dark:stroke-gray-800'"
            />
            <circle
                cx="60"
                cy="60"
                :r="R"
                fill="none"
                stroke-width="10"
                stroke-linecap="round"
                :stroke="color"
                :stroke-dasharray="CIRC"
                :stroke-dashoffset="offset"
                class="transition-[stroke-dashoffset,stroke] duration-700 ease-out"
            />
        </svg>
        <div class="absolute inset-0 flex flex-col items-center justify-center">
            <template v-if="scanning">
                <span class="text-xs font-medium text-gray-500">{{ t('scannen…', 'scanning…') }}</span>
            </template>
            <template v-else>
                <span
                    :class="[
                        'font-bold tracking-tight leading-none',
                        size > 100 ? 'text-4xl' : 'text-2xl',
                        paper ? 'text-gray-900' : 'text-gray-900 dark:text-white',
                    ]"
                    >{{ fmtScore(score) }}</span
                >
                <span :class="['text-[11px] mt-0.5', paper ? 'text-gray-500' : 'text-gray-500 dark:text-gray-400']">{{
                    t('van 10', 'out of 10')
                }}</span>
            </template>
        </div>
    </div>
</template>
