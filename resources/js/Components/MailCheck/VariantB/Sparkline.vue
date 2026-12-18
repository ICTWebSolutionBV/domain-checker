<script setup>
import { computed } from 'vue'
import { scoreColor } from './helpers'

// Score per scan (0–10) as a small line; the last point carries the score colour.
const props = defineProps({
    scores: { type: Array, required: true },
    width: { type: Number, default: 220 },
    height: { type: Number, default: 56 },
})

const pad = 5
const pts = computed(() => {
    const n = props.scores.length
    return props.scores.map((s, i) => [
        n === 1 ? props.width / 2 : pad + (i * (props.width - 2 * pad)) / (n - 1),
        pad + (1 - s / 10) * (props.height - 2 * pad),
    ])
})
const last = computed(() => pts.value.at(-1))
</script>

<template>
    <svg :viewBox="`0 0 ${width} ${height}`" class="w-full overflow-visible" :height="height" aria-hidden="true">
        <line
            :x1="0"
            :x2="width"
            :y1="pad"
            :y2="pad"
            class="stroke-gray-200 dark:stroke-gray-800"
            stroke-dasharray="3 3"
        />
        <line :x1="0" :x2="width" :y1="height - pad" :y2="height - pad" class="stroke-gray-200 dark:stroke-gray-800" />
        <polyline
            v-if="pts.length > 1"
            :points="pts.map((p) => p.join(',')).join(' ')"
            fill="none"
            class="stroke-gray-400 dark:stroke-gray-500"
            stroke-width="2"
            stroke-linejoin="round"
            stroke-linecap="round"
        />
        <circle
            v-for="(p, i) in pts.slice(0, -1)"
            :key="i"
            :cx="p[0]"
            :cy="p[1]"
            r="2.5"
            class="fill-gray-400 dark:fill-gray-500"
        />
        <circle
            :cx="last[0]"
            :cy="last[1]"
            r="4.5"
            :fill="scoreColor(scores.at(-1))"
            class="stroke-surface"
            stroke-width="2"
        />
    </svg>
</template>
