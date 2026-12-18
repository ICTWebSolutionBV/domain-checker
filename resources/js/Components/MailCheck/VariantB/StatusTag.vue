<script setup>
import { computed } from 'vue'
import { LoaderCircle } from '@lucide/vue'
import { icons, statusMeta, toneClasses } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'

// Status of one check as icon + label, never colour alone. `na` = niet van toepassing (parked domain).
const props = defineProps({
    status: { type: String, required: true },
    scanning: { type: Boolean, default: false },
    na: { type: Boolean, default: false },
})

const meta = computed(() => statusMeta(props.status))
const tone = computed(() => toneClasses(meta.value.tone))
</script>

<template>
    <span
        v-if="scanning"
        class="inline-flex items-center gap-1 whitespace-nowrap shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-gray-800"
    >
        <LoaderCircle class="w-3 h-3 animate-spin" aria-hidden="true" /> {{ t('scannen…', 'scanning…') }}
    </span>
    <span
        v-else-if="na"
        class="inline-flex items-center gap-1 whitespace-nowrap shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-gray-800"
    >
        <component :is="icons.CircleDashed" class="w-3 h-3" aria-hidden="true" /> {{ t('n.v.t.', 'n/a') }}
    </span>
    <span
        v-else
        :class="[
            'inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-semibold whitespace-nowrap shrink-0',
            tone.bg,
            tone.text,
        ]"
    >
        <component :is="icons[meta.icon]" class="w-3 h-3" aria-hidden="true" /> {{ meta.label }}
    </span>
</template>
