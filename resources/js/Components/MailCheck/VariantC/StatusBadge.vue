<script setup>
import { computed } from 'vue'
import { LoaderCircle } from '@lucide/vue'
import { icons, statusMeta, toneClasses } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'

// Status of one check as icon + label, never colour alone. `scanning` wins over the status.
const props = defineProps({
    status: { type: String, default: null },
    scanning: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
})

const meta = computed(() => statusMeta(props.status))
const tone = computed(() => toneClasses(meta.value.tone))
</script>

<template>
    <span
        v-if="scanning"
        class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950/40 whitespace-nowrap"
    >
        <LoaderCircle class="w-3 h-3 animate-spin" aria-hidden="true" />
        <span :class="compact ? 'sr-only' : ''">{{ t('scannen…', 'scanning…') }}</span>
    </span>
    <span
        v-else
        :class="[
            'inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-[11px] font-medium whitespace-nowrap',
            tone.text,
            tone.bg,
            tone.border,
        ]"
        :title="meta.description"
    >
        <component :is="icons[meta.icon]" class="w-3 h-3 shrink-0" aria-hidden="true" />
        <span :class="compact ? 'sr-only' : ''">{{ meta.label }}</span>
    </span>
</template>
