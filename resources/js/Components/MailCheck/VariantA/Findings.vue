<script setup>
import { computed, ref } from 'vue'
import { CircleCheck, LoaderCircle } from '@lucide/vue'
import { checkMeta, icons, severityMeta, toneClasses } from '@/composables/useMailCheckMeta.js'
import { t } from '@/composables/useMailCheckI18n.js'
import CopyBlock from './CopyBlock.vue'
import { diffRecords } from './helpers.js'

const props = defineProps({
    scan: { type: Object, required: true },
    state: { type: Object, required: true },
})
defineEmits(['select'])

const showMinor = ref(false)

// Findings appear as their check finishes; the fixture order is already by severity.
const done = computed(() => props.scan.findings.filter((f) => props.state[f.check] === 'done'))
const open = computed(() => done.value.filter((f) => f.severity !== 'ok' && (showMinor.value || !f.is_minor)))
const okOnes = computed(() => done.value.filter((f) => f.severity === 'ok'))
const pending = computed(() => props.scan.findings.length - done.value.length)
</script>

<template>
    <section aria-labelledby="findings-title">
        <div class="flex flex-wrap items-end justify-between gap-3 mb-3">
            <div>
                <h2 id="findings-title" class="font-bold tracking-tight text-xl text-gray-900 dark:text-white">
                    {{ t('Wat moet er gebeuren', 'What needs to happen') }}
                </h2>
                <p class="ui-help mt-0.5">
                    {{
                        t(
                            'Gesorteerd op ernst. Elk punt heeft een advies en waar mogelijk een record.',
                            'Sorted by severity. Each point has advice and, where possible, a record.',
                        )
                    }}
                </p>
            </div>
            <label
                v-if="scan.minor_count"
                class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 cursor-pointer select-none"
            >
                <input v-model="showMinor" type="checkbox" class="w-4 h-4 rounded accent-indigo-600" />
                {{ t(`Toon ook kleine punten (${scan.minor_count})`, `Also show minor points (${scan.minor_count})`) }}
            </label>
        </div>

        <TransitionGroup
            tag="ol"
            class="space-y-3"
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="opacity-0 translate-y-1"
        >
            <li
                v-for="f in open"
                :key="f.id"
                :class="['ui-card border-l-4 p-4 sm:p-5', toneClasses(severityMeta(f.severity).tone).edge]"
            >
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span
                        :class="[
                            'inline-flex items-center gap-1 px-2 py-0.5 rounded-md font-semibold border',
                            toneClasses(severityMeta(f.severity).tone).bg,
                            toneClasses(severityMeta(f.severity).tone).border,
                            toneClasses(severityMeta(f.severity).tone).text,
                        ]"
                    >
                        <component :is="icons[severityMeta(f.severity).icon]" class="w-3.5 h-3.5" aria-hidden="true" />
                        {{ severityMeta(f.severity).label }}
                    </span>
                    <button
                        type="button"
                        class="ui-chip hover:border-indigo-300 dark:hover:border-indigo-700"
                        :title="
                            t(
                                `Naar de details van ${checkMeta(f.check).label}`,
                                `Go to the details of ${checkMeta(f.check).label}`,
                            )
                        "
                        @click="$emit('select', f.check)"
                    >
                        {{ checkMeta(f.check).label }}
                    </button>
                    <span v-if="f.is_minor" class="text-gray-500 dark:text-gray-400">{{
                        t('klein punt', 'minor point')
                    }}</span>
                </div>
                <h3 class="mt-2 text-base font-semibold text-gray-900 dark:text-white">{{ f.title }}</h3>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ f.explanation }}</p>
                <p v-if="f.advice" class="mt-2 text-sm text-gray-800 dark:text-gray-100">
                    <span class="font-semibold">{{ t('Advies:', 'Advice:') }}</span> {{ f.advice }}
                </p>

                <div v-if="f.suggested_record" class="mt-3 space-y-2">
                    <div
                        v-if="f.current_record"
                        class="rounded-xl border border-hairline overflow-hidden font-mono text-xs"
                        :aria-label="
                            t(
                                'Verschil tussen huidig en voorgesteld record',
                                'Difference between current and suggested record',
                            )
                        "
                    >
                        <p
                            v-for="(line, i) in diffRecords(f.current_record, f.suggested_record.value).removed"
                            :key="'r' + i"
                            class="flex gap-2 px-3 py-1.5 bg-red-50/70 dark:bg-red-950/20 text-gray-700 dark:text-gray-300 break-all"
                        >
                            <span
                                class="select-none text-red-600 dark:text-red-400"
                                :aria-label="t('huidig', 'current')"
                                >−</span
                            >
                            <span
                                ><span
                                    v-for="(tok, j) in line"
                                    :key="j"
                                    :class="
                                        tok.changed
                                            ? 'bg-red-200/80 dark:bg-red-900/60 rounded-sm line-through decoration-red-500/60'
                                            : ''
                                    "
                                    >{{ tok.t }}</span
                                ></span
                            >
                        </p>
                        <p
                            class="flex gap-2 px-3 py-1.5 bg-emerald-50/70 dark:bg-emerald-950/20 text-gray-800 dark:text-gray-100 break-all"
                        >
                            <span
                                class="select-none text-emerald-600 dark:text-emerald-400"
                                :aria-label="t('voorstel', 'suggestion')"
                                >+</span
                            >
                            <span
                                ><span
                                    v-for="(tok, j) in diffRecords(f.current_record, f.suggested_record.value).added"
                                    :key="j"
                                    :class="tok.changed ? 'bg-emerald-200/80 dark:bg-emerald-900/60 rounded-sm' : ''"
                                    >{{ tok.t }}</span
                                ></span
                            >
                        </p>
                    </div>
                    <CopyBlock
                        :label="t('Voorstel', 'Suggestion')"
                        :host="f.suggested_record.host"
                        :type="f.suggested_record.type"
                        :value="f.suggested_record.value"
                    />
                </div>
            </li>
        </TransitionGroup>

        <p v-if="pending" class="mt-3 flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400" role="status">
            <LoaderCircle class="w-4 h-4 animate-spin" aria-hidden="true" />
            {{
                t(
                    `Nog ${pending} ${pending === 1 ? 'bevinding' : 'bevindingen'} onderweg…`,
                    `${pending} more ${pending === 1 ? 'finding' : 'findings'} on the way…`,
                )
            }}
        </p>
        <p
            v-else-if="!open.length"
            class="ui-card px-5 py-4 text-sm text-emerald-700 dark:text-emerald-300 flex items-center gap-2"
        >
            <CircleCheck class="w-4 h-4" aria-hidden="true" />
            {{ t('Niets te doen. Alles wat telt staat goed.', 'Nothing to do. Everything that matters is fine.') }}
        </p>

        <div v-if="okOnes.length" class="mt-3 ui-panel-muted px-4 py-3">
            <p class="ui-section-title mb-2">{{ t('In orde', 'OK') }} ({{ okOnes.length }})</p>
            <ul class="flex flex-wrap gap-x-5 gap-y-1.5 text-sm text-gray-700 dark:text-gray-300">
                <li v-for="f in okOnes" :key="f.id" class="inline-flex items-center gap-1.5">
                    <CircleCheck class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                    {{ f.title }}
                </li>
            </ul>
        </div>
    </section>
</template>
