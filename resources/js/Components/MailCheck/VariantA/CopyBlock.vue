<script setup>
import { ref } from 'vue'
import { Check, Copy } from '@lucide/vue'
import { useClipboard } from '@/composables/useClipboard.js'
import { t } from '@/composables/useMailCheckI18n.js'

const props = defineProps({
    value: { type: String, required: true },
    host: { type: String, default: null },
    type: { type: String, default: null },
    label: { type: String, default: null },
})

const { copy, copied } = useClipboard()
const code = ref(null)
const fallbackOk = ref(false)
const failed = ref(false)

// The demo is reached over plain HTTP (tailnet), where navigator.clipboard
// does not exist. Fall back to selecting the text and execCommand.
async function onCopy() {
    failed.value = false
    if (await copy(props.value)) return
    const range = document.createRange()
    range.selectNodeContents(code.value)
    const selection = window.getSelection()
    selection.removeAllRanges()
    selection.addRange(range)
    fallbackOk.value = document.execCommand('copy')
    failed.value = !fallbackOk.value
    if (fallbackOk.value) setTimeout(() => (fallbackOk.value = false), 2000)
}
</script>

<template>
    <div class="rounded-xl border border-hairline bg-surface-muted overflow-hidden">
        <div class="flex items-center gap-2 px-3 py-1.5 border-b border-hairline text-[11px]">
            <span v-if="label" class="ui-section-title">{{ label }}</span>
            <span v-if="host" class="font-mono text-gray-600 dark:text-gray-300">{{ host }}</span>
            <span
                v-if="type"
                class="font-mono font-semibold px-1.5 py-0.5 rounded bg-gray-200/70 dark:bg-gray-700 text-gray-700 dark:text-gray-200"
                >{{ type }}</span
            >
            <button
                type="button"
                class="ml-auto ui-icon-btn gap-1 text-[11px] font-medium px-2 py-1"
                :aria-label="t(`Kopieer ${host ?? 'record'}`, `Copy ${host ?? 'record'}`)"
                @click="onCopy"
            >
                <Check v-if="copied || fallbackOk" class="w-3.5 h-3.5 text-emerald-600" aria-hidden="true" />
                <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                <span>{{ copied || fallbackOk ? t('Gekopieerd', 'Copied') : t('Kopieer', 'Copy') }}</span>
            </button>
        </div>
        <code ref="code" class="block px-3 py-2.5 font-mono text-xs text-gray-800 dark:text-gray-100 break-all">{{
            value
        }}</code>
        <p v-if="failed" role="status" class="px-3 pb-2 text-[11px] text-amber-700 dark:text-amber-300">
            {{
                t(
                    'Kopiëren lukte niet. De tekst is geselecteerd: kopieer met Ctrl+C.',
                    'Copying failed. The text is selected: copy it with Ctrl+C.',
                )
            }}
        </p>
    </div>
</template>
