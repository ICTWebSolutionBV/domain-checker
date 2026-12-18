<script setup>
import { computed } from 'vue'
import { LoaderCircle } from '@lucide/vue'
import { icons, statusMeta, toneClasses } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'

// Status of one check as icon + label (never colour alone).
const props = defineProps({
    status: { type: String, default: null },
    scanning: { type: Boolean, default: false },
    label: { type: String, default: null },
})

const meta = computed(() => statusMeta(props.status))
const tone = computed(() => toneClasses(meta.value.tone))
</script>

<template>
    <span
        v-if="scanning"
        class="inline-flex items-center gap-1 rounded-md border border-hairline px-1.5 py-0.5 text-[11px] font-medium text-gray-500 dark:text-gray-400 whitespace-nowrap"
    >
        <LoaderCircle class="w-3 h-3 animate-spin" aria-hidden="true" />
        {{ t('scannen…', 'scanning…') }}
    </span>
    <span
        v-else
        :class="[
            'inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-[11px] font-medium whitespace-nowrap',
            tone.bg,
            tone.border,
            tone.text,
        ]"
    >
        <component :is="icons[meta.icon]" class="w-3 h-3" aria-hidden="true" />
        {{ label ?? meta.label }}
    </span>
</template>
