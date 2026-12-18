<script setup>
import { computed } from 'vue'
import { checks, icons, statusMeta, toneClasses } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'

// Compact protocol overview: one pill per check, spinning until its result is in.
const props = defineProps({
    scan: { type: Object, required: true },
    isDone: { type: Function, required: true },
    // Which checks to show (default: all); the live page passes the ones it runs.
    keys: { type: Array, default: null },
    anchorPrefix: { type: String, default: 'vd' },
})

const shown = computed(() => (props.keys ? checks.filter((c) => props.keys.includes(c.key)) : checks))
const notApplicable = (key) => /^(Niet van toepassing|Not applicable)/.test(props.scan.checks[key].summary)
</script>

<template>
    <nav
        class="border-t border-hairline bg-surface-muted px-3 sm:px-5 py-2.5 overflow-x-auto"
        :aria-label="t('Protocollen', 'Protocols')"
    >
        <ul class="flex gap-1.5 min-w-max lg:min-w-0 lg:flex-wrap">
            <li v-for="ch in shown" :key="ch.key">
                <a
                    :href="`#${anchorPrefix}-${ch.key}`"
                    :title="isDone(ch.key) ? scan.checks[ch.key].summary : t('Wordt gecontroleerd', 'Being checked')"
                    class="flex items-center gap-1.5 rounded-lg border border-hairline bg-surface px-2.5 py-1.5 text-xs font-semibold text-gray-800 dark:text-gray-100 hover:border-gray-400 dark:hover:border-gray-600 transition-colors"
                >
                    <template v-if="!isDone(ch.key)">
                        <span
                            class="w-3.5 h-3.5 rounded-full border-2 border-gray-300 dark:border-gray-600 border-t-indigo-500 animate-spin"
                            aria-hidden="true"
                        />
                        {{ ch.label }}
                        <span class="font-normal text-gray-500 dark:text-gray-400">{{
                            t('scannen…', 'scanning…')
                        }}</span>
                    </template>
                    <template v-else>
                        <component
                            :is="icons[statusMeta(scan.checks[ch.key].status).icon]"
                            :class="['w-3.5 h-3.5', toneClasses(statusMeta(scan.checks[ch.key].status).tone).text]"
                            aria-hidden="true"
                        />
                        {{ ch.label }}
                        <span :class="['font-normal', toneClasses(statusMeta(scan.checks[ch.key].status).tone).text]">{{
                            notApplicable(ch.key)
                                ? t('n.v.t.', 'n/a')
                                : statusMeta(scan.checks[ch.key].status).label.toLowerCase()
                        }}</span>
                    </template>
                </a>
            </li>
        </ul>
    </nav>
</template>
