<script setup>
import { computed } from 'vue'
import { serviceFor } from '@/composables/useMailCheckMeta.js'

// Monogram square in the service's colour; unknown services get a neutral "?".
const props = defineProps({
    serviceKey: { type: String, default: null },
    small: { type: Boolean, default: false },
})

const service = computed(() => serviceFor(props.serviceKey))
</script>

<template>
    <span
        :class="[
            'inline-flex items-center justify-center shrink-0 rounded-md font-bold text-white leading-none print:[print-color-adjust:exact]',
            small ? 'h-4 min-w-4 px-0.5 text-[8px]' : 'h-6 min-w-6 px-1 text-[10px]',
            serviceKey ? '' : 'bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-200',
        ]"
        :style="serviceKey ? { backgroundColor: service.color } : null"
        aria-hidden="true"
        >{{ service.initials }}</span
    >
</template>
