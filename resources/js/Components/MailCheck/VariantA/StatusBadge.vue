<script setup>
import { computed } from 'vue'
import { LoaderCircle } from '@lucide/vue'
import { icons, statusMeta, toneClasses } from '@/composables/useMailCheckMeta.js'
import { t } from '@/composables/useMailCheckI18n.js'

// Status as icon + label, never colour alone. `paper` drops the dark-mode
// variants so it stays legible on the white report sheet.
const props = defineProps({
    status: { type: String, default: null },
    scanning: { type: Boolean, default: false },
    label: { type: String, default: null },
    paper: { type: Boolean, default: false },
})

const meta = computed(() => statusMeta(props.status))
const paperText = {
    emerald: 'text-emerald-700',
    amber: 'text-amber-700',
    red: 'text-red-700',
    sky: 'text-sky-700',
    gray: 'text-gray-600',
}
const textClass = computed(() => (props.paper ? paperText[meta.value.tone] : toneClasses(meta.value.tone).text))
</script>

<template>
    <span v-if="scanning" class="inline-flex items-center gap-1.5 text-gray-500 dark:text-gray-400">
        <LoaderCircle class="w-3.5 h-3.5 animate-spin shrink-0" aria-hidden="true" />
        <span>{{ t('Scannen…', 'Scanning…') }}</span>
    </span>
    <span v-else :class="['inline-flex items-center gap-1.5', textClass]">
        <component :is="icons[meta.icon]" class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
        <span>{{ label ?? meta.label }}</span>
    </span>
</template>
