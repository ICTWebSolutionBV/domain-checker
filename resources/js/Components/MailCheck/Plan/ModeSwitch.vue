<script setup>
import { MessageSquareText, Wrench } from '@lucide/vue'
import { t } from '@/composables/useMailCheckI18n'

// Customer language or technical: one switch for every text on the page.
const mode = defineModel({ type: String, required: true })
</script>

<template>
    <fieldset class="ui-accent-panel p-3 w-full lg:w-fit">
        <legend class="sr-only">{{ t('Uitleg tonen in', 'Show explanations in') }}</legend>
        <p class="ui-accent-title mb-2 text-xs">{{ t('Uitleg in', 'Explain in') }}</p>
        <div
            class="grid grid-cols-2 gap-1.5"
            role="radiogroup"
            :aria-label="t('Uitleg tonen in', 'Show explanations in')"
        >
            <button
                v-for="m in [
                    { key: 'klant', label: t('Klanttaal', 'Plain language'), icon: MessageSquareText },
                    { key: 'technisch', label: t('Technisch', 'Technical'), icon: Wrench },
                ]"
                :key="m.key"
                type="button"
                role="radio"
                :aria-checked="mode === m.key"
                :class="[
                    'flex min-h-10 items-center justify-center gap-1.5 whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-indigo-500',
                    mode === m.key
                        ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/30'
                        : 'bg-surface text-indigo-800 dark:text-indigo-200 hover:bg-indigo-100 dark:hover:bg-indigo-950/60',
                ]"
                @click="mode = m.key"
            >
                <component :is="m.icon" class="w-4 h-4 shrink-0" aria-hidden="true" />
                {{ m.label }}
            </button>
        </div>
        <p class="ui-accent-help mt-2 lg:max-w-72">
            {{
                mode === 'klant'
                    ? t(
                          'Uitleg zonder jargon, voor het gesprek met de klant.',
                          'Explanations without jargon, for the conversation with the client.',
                      )
                    : t(
                          'Exacte records, lookups en voorstellen om te kopiëren.',
                          'Exact records, lookups and proposals to copy.',
                      )
            }}
        </p>
    </fieldset>
</template>
