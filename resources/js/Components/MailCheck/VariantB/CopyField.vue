<script setup>
import { Check, Copy } from '@lucide/vue'
import { useClipboard } from '@/composables/useClipboard'
import { t } from '@/composables/useMailCheckI18n'

// A DNS record in a monospace block with a copy button. `host`/`type` are shown above the value.
defineProps({
    value: { type: String, required: true },
    host: { type: String, default: '' },
    type: { type: String, default: '' },
})

const { copy, copied, error } = useClipboard()
</script>

<template>
    <div class="rounded-xl border border-hairline bg-surface-muted overflow-hidden">
        <div v-if="host || type" class="flex items-center gap-2 px-3 pt-2 text-[11px] text-gray-500 dark:text-gray-400">
            <span v-if="host" class="font-mono truncate">{{ host }}</span>
            <span v-if="type" class="ui-chip py-0 px-1.5 text-[10px]">{{ type }}</span>
        </div>
        <div class="flex items-start gap-2 px-3 py-2">
            <code class="flex-1 min-w-0 font-mono text-xs leading-5 text-gray-900 dark:text-gray-100 break-all">{{
                value
            }}</code>
            <button type="button" class="ui-icon-btn -my-0.5 shrink-0" @click="copy(value)">
                <Check v-if="copied" class="w-4 h-4 text-emerald-600" aria-hidden="true" />
                <Copy v-else class="w-4 h-4" aria-hidden="true" />
                <span class="sr-only">{{ copied ? t('Gekopieerd', 'Copied') : t('Kopieer', 'Copy') }}</span>
            </button>
        </div>
        <p v-if="error" class="px-3 pb-2 text-[11px] text-red-700 dark:text-red-300" role="alert">
            {{
                t(
                    'Kopiëren lukte niet: selecteer de tekst en kopieer met de hand.',
                    'Copying failed: select the text and copy it by hand.',
                )
            }}
        </p>
    </div>
</template>
