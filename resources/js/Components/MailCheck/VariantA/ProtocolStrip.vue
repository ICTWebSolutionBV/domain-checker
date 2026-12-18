<script setup>
import { checks, icons, statusMeta, toneClasses } from '@/composables/useMailCheckMeta.js'
import { t } from '@/composables/useMailCheckI18n.js'
import StatusBadge from './StatusBadge.vue'
import { statusLabel } from './helpers.js'

defineProps({
    scan: { type: Object, required: true },
    state: { type: Object, required: true },
})
defineEmits(['select'])

const glyphTone = (status) => toneClasses(statusMeta(status).tone)
</script>

<template>
    <nav :aria-label="t('Protocollen', 'Protocols')" class="-mx-4 px-4 sm:mx-0 sm:px-0 overflow-x-auto">
        <ul class="flex lg:grid lg:grid-cols-8 gap-2 min-w-max lg:min-w-0 pb-1 lg:pb-0">
            <li v-for="c in checks" :key="c.key" class="w-36 lg:w-auto">
                <button
                    type="button"
                    :title="
                        state[c.key] === 'done' ? scan.checks[c.key].summary : t('Wordt gecontroleerd', 'Being checked')
                    "
                    :aria-label="`${c.label}: ${state[c.key] === 'done' ? statusLabel(scan, c.key) : t('scannen', 'scanning')}. ${t('Naar details.', 'Go to details.')}`"
                    :class="[
                        'w-full h-full text-left rounded-xl border px-3 py-2.5 transition-all hover:-translate-y-px hover:shadow-card-hover',
                        state[c.key] === 'done'
                            ? [glyphTone(scan.checks[c.key].status).bg, glyphTone(scan.checks[c.key].status).border]
                            : 'bg-surface border-hairline',
                    ]"
                    @click="$emit('select', c.key)"
                >
                    <span class="flex items-center gap-2">
                        <component
                            :is="icons[c.icon]"
                            class="w-3.5 h-3.5 text-gray-500 dark:text-gray-400"
                            aria-hidden="true"
                        />
                        <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ c.label }}</span>
                        <span
                            v-if="state[c.key] === 'done'"
                            :class="['ml-auto text-sm leading-none', glyphTone(scan.checks[c.key].status).text]"
                            aria-hidden="true"
                            >{{ statusMeta(scan.checks[c.key].status).glyph }}</span
                        >
                    </span>
                    <span class="mt-1.5 block text-xs font-medium">
                        <StatusBadge
                            :status="scan.checks[c.key].status"
                            :scanning="state[c.key] !== 'done'"
                            :label="statusLabel(scan, c.key)"
                        />
                    </span>
                </button>
            </li>
        </ul>
    </nav>
</template>
