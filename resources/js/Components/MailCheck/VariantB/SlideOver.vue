<script setup>
import { X } from '@lucide/vue'
import Dialog from '@/Components/Dialog.vue'
import { t } from '@/composables/useMailCheckI18n'

// Slide-over from the right (full screen on mobile). Dialog.vue brings the focus trap,
// Escape, scroll lock and focus return; this adds the backdrop, motion and header.
defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
})
const emit = defineEmits(['close'])
</script>

<template>
    <Teleport to="body">
        <Transition name="vb-over">
            <div v-if="open" class="fixed inset-0 z-50 print:hidden">
                <div
                    class="vb-over-backdrop absolute inset-0 bg-gray-950/40"
                    aria-hidden="true"
                    @click="emit('close')"
                />
                <Dialog
                    labelledby="vb-over-title"
                    class="vb-over-panel absolute inset-y-0 right-0 w-full sm:max-w-xl flex flex-col bg-canvas shadow-overlay outline-none sm:border-l sm:border-hairline"
                    @close="emit('close')"
                >
                    <header class="flex items-start gap-3 px-5 py-4 bg-surface border-b border-hairline">
                        <div class="min-w-0 flex-1">
                            <h2
                                id="vb-over-title"
                                class="text-lg font-bold tracking-tight text-gray-900 dark:text-white"
                            >
                                {{ title }}
                            </h2>
                            <p v-if="subtitle" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                {{ subtitle }}
                            </p>
                        </div>
                        <slot name="status" />
                        <button type="button" class="ui-icon-btn -mr-1.5" @click="emit('close')">
                            <X class="w-5 h-5" aria-hidden="true" />
                            <span class="sr-only">{{ t('Sluiten', 'Close') }}</span>
                        </button>
                    </header>
                    <div class="flex-1 overflow-y-auto px-5 py-5 space-y-6">
                        <slot />
                    </div>
                </Dialog>
            </div>
        </Transition>
    </Teleport>
</template>

<style>
.vb-over-enter-active,
.vb-over-leave-active {
    transition: opacity 0.2s ease;
}

.vb-over-enter-active .vb-over-panel,
.vb-over-leave-active .vb-over-panel {
    transition: transform 0.25s cubic-bezier(0.32, 0.72, 0, 1);
}

.vb-over-enter-from,
.vb-over-leave-to {
    opacity: 0;
}

.vb-over-enter-from .vb-over-panel,
.vb-over-leave-to .vb-over-panel {
    transform: translateX(100%);
}
</style>
