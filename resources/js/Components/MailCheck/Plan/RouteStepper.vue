<script setup>
import { computed } from 'vue'
import { LoaderCircle, MailX, Flag } from '@lucide/vue'
import { checkMeta, icons, toneClasses } from '@/composables/useMailCheckMeta'
import { t } from '@/composables/useMailCheckI18n'
import StatusBadge from './StatusBadge.vue'
import { EXTRA_CHECKS, routeFor, stateMeta } from './route.js'

const props = defineProps({
    scan: { type: Object, required: true },
    isDone: { type: Function, required: true },
    mode: { type: String, required: true },
})

const route = computed(() => routeFor(props.scan))
const steps = computed(() =>
    route.value.steps.map((step, i) => ({
        ...step,
        pending: !props.isDone(step.check),
        meta: stateMeta[step.state],
        tone: toneClasses(stateMeta[step.state].tone),
        isCurrent: i === route.value.current,
    })),
)
const anyPending = computed(() => steps.value.some((s) => s.pending))
const current = computed(() => steps.value[route.value.current] ?? null)
// A scan with only some checks (phase 1) has no optional extras to show yet.
const extras = computed(() => (props.scan.is_parked ? [] : EXTRA_CHECKS.filter((key) => props.scan.checks[key])))

const circle = (s) => {
    if (s.pending) return 'border-hairline bg-surface text-gray-400'
    if (s.state === 'done') return 'border-emerald-500 bg-emerald-500 text-white'
    if (s.isCurrent) return 'border-indigo-500 bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300'
    return [s.tone.border, s.tone.bg, s.tone.text]
}
</script>

<template>
    <section class="ui-card p-5 sm:p-6" aria-labelledby="vd-route-title">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
            <div>
                <p class="ui-section-title flex items-center gap-1.5">
                    <MailX v-if="scan.is_parked" class="w-3.5 h-3.5" aria-hidden="true" />
                    {{ scan.is_parked ? t('Afsluiten', 'Shutting down') : t('Adviesroute', 'Advice route') }}
                </p>
                <h2
                    id="vd-route-title"
                    class="font-bold tracking-tight text-xl sm:text-2xl text-gray-900 dark:text-white mt-1"
                >
                    <template v-if="scan.is_parked">{{
                        t(
                            'Dit domein mailt niet: zo sluit je het af',
                            'This domain sends no mail: here is how to lock it down',
                        )
                    }}</template>
                    <template v-else>{{
                        t(`Waar staat ${scan.domain} nu?`, `Where does ${scan.domain} stand now?`)
                    }}</template>
                </h2>
            </div>
            <p
                v-if="!anyPending"
                class="text-sm text-gray-600 dark:text-gray-300 flex items-center gap-1.5"
                role="status"
            >
                <template v-if="current">
                    {{ t('Volgende stap:', 'Next step:') }}
                    <strong class="text-gray-900 dark:text-white">{{
                        mode === 'klant' ? current.customer : current.label
                    }}</strong>
                </template>
                <template v-else>
                    <Flag class="w-4 h-4 text-emerald-600" aria-hidden="true" />
                    <strong class="text-emerald-700 dark:text-emerald-300">{{
                        t('Route afgerond', 'Route completed')
                    }}</strong>
                </template>
            </p>
        </div>

        <ol
            class="flex overflow-x-auto -mx-1 px-1 pb-1 snap-x"
            :aria-label="scan.is_parked ? t('Afsluitstappen', 'Shutdown steps') : t('Stappen', 'Steps')"
        >
            <li
                v-for="(s, i) in steps"
                :key="s.key"
                class="relative flex-1 min-w-[9.5rem] snap-start pr-3"
                :aria-current="s.isCurrent ? 'step' : undefined"
            >
                <div class="flex items-center">
                    <span
                        :class="[
                            'relative z-10 flex h-9 w-9 shrink-0 items-center justify-center rounded-full border-2 text-sm font-semibold transition-colors',
                            circle(s),
                            s.isCurrent && !s.pending
                                ? 'ring-4 ring-indigo-500/15 dark:ring-indigo-400/20 shadow-sm shadow-indigo-500/20'
                                : '',
                        ]"
                    >
                        <LoaderCircle v-if="s.pending" class="w-4 h-4 animate-spin" aria-hidden="true" />
                        <component
                            :is="icons[s.meta.icon]"
                            v-else-if="s.state !== 'todo' || !s.isCurrent"
                            class="w-4 h-4"
                            aria-hidden="true"
                        />
                        <span v-else>{{ i + 1 }}</span>
                    </span>
                    <span
                        v-if="i < steps.length - 1"
                        :class="[
                            'h-0.5 flex-1 ml-2 rounded-full',
                            !s.pending && ['done', 'attention'].includes(s.state)
                                ? 'bg-emerald-400/70'
                                : 'bg-gray-200 dark:bg-gray-800',
                        ]"
                        aria-hidden="true"
                    />
                </div>
                <p class="mt-3 text-[11px] font-medium text-gray-500 dark:text-gray-400">
                    {{ t('Stap', 'Step') }} {{ i + 1 }}
                </p>
                <p class="text-sm font-semibold text-gray-900 dark:text-white leading-snug">
                    {{ mode === 'klant' ? s.customer : s.label }}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 leading-snug">
                    {{ mode === 'klant' ? s.label : s.customer }}
                </p>
                <p v-if="s.wait" class="text-[11px] text-gray-500 dark:text-gray-400 italic mt-0.5">{{ s.wait }}</p>
                <p class="mt-2">
                    <span
                        v-if="s.isCurrent && !s.pending"
                        class="inline-flex items-center rounded-md bg-indigo-600 px-1.5 py-0.5 text-[11px] font-semibold text-white"
                        >{{ t('U bent hier', 'You are here') }}</span
                    >
                    <span v-else-if="!s.pending" :class="['text-[11px] font-medium', s.tone.text]">
                        {{ s.meta.label }}
                    </span>
                </p>
            </li>
        </ol>

        <div v-if="extras.length" class="mt-5 pt-4 border-t border-hairline">
            <p class="ui-section-title mb-2">{{ t('Extra, optioneel', 'Extra, optional') }}</p>
            <ul class="flex flex-wrap gap-2">
                <li v-for="key in extras" :key="key" class="ui-chip gap-2 py-1.5">
                    <component :is="icons[checkMeta(key).icon]" class="w-3.5 h-3.5 text-gray-400" aria-hidden="true" />
                    {{ checkMeta(key).label }}
                    <StatusBadge :status="scan.checks[key].status" :scanning="!isDone(key)" />
                </li>
            </ul>
        </div>
        <p
            v-else-if="scan.is_parked"
            class="mt-5 pt-4 border-t border-hairline text-xs text-gray-500 dark:text-gray-400"
        >
            {{
                t(
                    'DKIM, MTA-STS, TLS-RPT en BIMI zijn hier niet van toepassing: er gaat geen mail in of uit.',
                    'DKIM, MTA-STS, TLS-RPT and BIMI do not apply here: no mail goes in or out.',
                )
            }}
        </p>
    </section>
</template>
