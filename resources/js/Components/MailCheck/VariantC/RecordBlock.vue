<script setup>
import { ref } from 'vue'
import { Check, Copy } from '@lucide/vue'
import { useClipboard } from '@/composables/useClipboard'
import { t } from '@/composables/useMailCheckI18n'

// One DNS record in monospace with a copy button. Copies `value` only.
const props = defineProps({
    value: { type: String, required: true },
    host: { type: String, default: null },
    type: { type: String, default: null },
    label: { type: String, default: null },
})

const { copy } = useClipboard()
const code = ref(null)
const state = ref('') // '' | 'copied' | 'selected'
let timer = null

async function onCopy() {
    clearTimeout(timer)
    if (await copy(props.value)) {
        state.value = 'copied'
    } else {
        // navigator.clipboard needs a secure origin; the demo runs on plain HTTP, so select the text and try the old way.
        const range = document.createRange()
        range.selectNodeContents(code.value)
        const selection = window.getSelection()
        selection.removeAllRanges()
        selection.addRange(range)
        state.value = document.execCommand('copy') ? 'copied' : 'selected'
    }
    timer = setTimeout(() => (state.value = ''), 2000)
}
</script>

<template>
    <div class="rounded-lg border border-hairline bg-gray-50 dark:bg-gray-950/50 text-xs">
        <div
            v-if="label || host || type"
            class="flex items-center gap-2 px-2.5 pt-1.5 text-[10px] uppercase tracking-wide text-gray-500 dark:text-gray-400"
        >
            <span v-if="label" class="font-semibold">{{ label }}</span>
            <span v-if="host" class="font-mono normal-case tracking-normal">{{ host }}</span>
            <span v-if="type" class="font-mono font-semibold">{{ type }}</span>
        </div>
        <div class="flex items-start gap-2 px-2.5 py-1.5">
            <code
                ref="code"
                class="flex-1 min-w-0 font-mono text-gray-900 dark:text-gray-100 whitespace-pre-wrap break-all leading-5"
                >{{ value }}</code
            >
            <button
                type="button"
                class="ui-icon-btn -my-0.5 shrink-0"
                :aria-label="state === 'copied' ? t('Gekopieerd', 'Copied') : t('Kopieer record', 'Copy record')"
                :title="
                    state === 'selected'
                        ? t('Geselecteerd: druk Ctrl+C', 'Selected: press Ctrl+C')
                        : t('Kopieer', 'Copy')
                "
                @click="onCopy"
            >
                <Check v-if="state === 'copied'" class="w-3.5 h-3.5 text-emerald-600" />
                <Copy v-else class="w-3.5 h-3.5" />
            </button>
        </div>
        <p v-if="state === 'selected'" class="px-2.5 pb-1.5 text-[11px] text-amber-700 dark:text-amber-300">
            {{
                t(
                    'Kopiëren lukte niet automatisch. De tekst is geselecteerd: druk Ctrl+C.',
                    'Copying did not work automatically. The text is selected: press Ctrl+C.',
                )
            }}
        </p>
        <span class="sr-only" aria-live="polite">{{ state === 'copied' ? t('Gekopieerd', 'Copied') : '' }}</span>
    </div>
</template>
