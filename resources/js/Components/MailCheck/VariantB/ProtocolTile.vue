<script setup>
import { computed } from 'vue'
import { ArrowRight, Check, TimerOff, X } from '@lucide/vue'
import { checkMeta, icons, serviceFor, statusMeta } from '@/composables/useMailCheckMeta'
import StatusTag from './StatusTag.vue'
import { t } from '@/composables/useMailCheckI18n'
import { dmarcPolicy, goal, statusTone } from './helpers'

// One bento tile per protocol: status, a small visual of the key value and "Nu → Doel".
// The whole tile is clickable through a stretched button in the heading (inner links stay usable).
const props = defineProps({
    scan: { type: Object, required: true },
    checkKey: { type: String, required: true },
    scanning: { type: Boolean, default: false },
})
const emit = defineEmits(['open'])

const meta = computed(() => checkMeta(props.checkKey))
const c = computed(() => props.scan.checks[props.checkKey])
const g = computed(() => goal(props.scan, props.checkKey))
const tone = computed(() => statusTone(c.value.status))

const DMARC_STEPS = ['none', 'quarantine', 'reject']
const policy = computed(() => (props.checkKey === 'dmarc' ? dmarcPolicy(c.value) : null))
const MTA_STEPS = ['none', 'testing', 'enforce']
const foundSelectors = computed(() => (props.checkKey === 'dkim' ? c.value.selectors.filter((s) => s.found) : []))
const ruaHost = computed(() => c.value.record?.match(/rua=mailto:[^@]+@([^;\s]+)/)?.[1])
</script>

<template>
    <article
        :class="[
            'ui-card relative flex flex-col p-4 sm:p-5 transition-[box-shadow,border-color] hover:shadow-card-hover hover:border-gray-300 dark:hover:border-gray-700',
            'has-[button:focus-visible]:ring-2 has-[button:focus-visible]:ring-indigo-500',
            g.na && !scanning && 'bg-surface-muted shadow-none',
        ]"
        :title="scanning ? undefined : c.summary"
    >
        <header class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h3 class="flex items-center gap-2 text-sm font-bold tracking-tight text-gray-900 dark:text-white">
                    <component :is="icons[meta.icon]" class="w-4 h-4 text-gray-400" aria-hidden="true" />
                    <button
                        type="button"
                        class="text-left after:absolute after:inset-0 after:rounded-2xl after:content-[''] focus-visible:outline-none"
                        @click="emit('open', checkKey, $event)"
                    >
                        {{ meta.label }}
                        <span class="sr-only"
                            >:
                            {{
                                scanning
                                    ? t('wordt gescand', 'scanning')
                                    : g.na
                                      ? t('niet van toepassing', 'not applicable')
                                      : statusMeta(c.status).label
                            }}. {{ t('Open details', 'Open details') }}.</span
                        >
                    </button>
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 truncate">{{ meta.title }}</p>
            </div>
            <StatusTag :status="c.status" :scanning="scanning" :na="g.na" />
        </header>

        <!-- Scanning: skeleton -->
        <div v-if="scanning" class="flex-1 mt-4 space-y-2.5 animate-pulse" aria-hidden="true">
            <div class="h-6 w-1/2 rounded-md bg-gray-200 dark:bg-gray-800" />
            <div class="h-2.5 w-full rounded bg-gray-100 dark:bg-gray-800/70" />
        </div>

        <div v-else-if="g.na" class="flex-1 mt-4 text-xs text-gray-500 dark:text-gray-400">
            {{ t('Niet van toepassing: dit domein mailt niet.', 'Not applicable: this domain does not send mail.') }}
        </div>

        <div v-else class="flex-1 mt-4 vb-fill">
            <!-- SPF: lookups as an x/10 gauge -->
            <template v-if="checkKey === 'spf' && scan.is_parked">
                <code class="ui-chip font-mono text-sm">{{ c.records[0] ?? t('geen record', 'no record') }}</code>
                <p class="mt-2 text-xs text-gray-600 dark:text-gray-300">
                    {{ t('Niemand mag namens dit domein mailen.', 'Nobody may send mail on behalf of this domain.') }}
                </p>
            </template>
            <template v-else-if="checkKey === 'spf'">
                <p class="flex items-baseline gap-1.5">
                    <span class="text-3xl font-bold tracking-tight tabular-nums text-gray-900 dark:text-white">{{
                        c.lookups
                    }}</span>
                    <span class="text-sm text-gray-500">/ {{ c.lookup_limit }} lookups</span>
                    <span v-if="c.all" class="ml-auto font-mono text-xs ui-chip py-0.5">{{ c.all }}</span>
                </p>
                <div
                    class="mt-2.5 grid grid-cols-10 gap-1"
                    role="img"
                    :aria-label="
                        t(
                            `${c.lookups} van ${c.lookup_limit} DNS-lookups gebruikt`,
                            `${c.lookups} of ${c.lookup_limit} DNS lookups used`,
                        )
                    "
                >
                    <span
                        v-for="i in c.lookup_limit"
                        :key="i"
                        :class="[
                            'h-2.5 rounded-sm',
                            i <= c.lookups
                                ? tone.dot
                                : i >= 8
                                  ? 'bg-amber-100 dark:bg-amber-950/50'
                                  : 'bg-gray-100 dark:bg-gray-800',
                        ]"
                    />
                </div>
                <p class="mt-1.5 grid grid-cols-10 gap-1 text-[10px] text-gray-400" aria-hidden="true">
                    <span class="col-span-7">0</span>
                    <span class="col-span-3 border-t border-amber-300 dark:border-amber-800 pt-0.5 text-center">
                        {{ t('tegen de grens', 'near the limit') }}
                    </span>
                </p>
                <p v-if="c.records.length > 1" class="mt-2 text-xs font-medium text-red-700 dark:text-red-300">
                    {{
                        t(
                            `${c.records.length} SPF-records: ontvangers negeren beide.`,
                            `${c.records.length} SPF records: receivers ignore both.`,
                        )
                    }}
                </p>
            </template>

            <!-- DMARC: none → quarantine → reject track -->
            <template v-else-if="checkKey === 'dmarc'">
                <p :class="['text-2xl font-bold tracking-tight text-gray-900 dark:text-white', policy && 'font-mono']">
                    {{ policy ? `p=${policy}` : t('Geen record', 'No record') }}
                </p>
                <div
                    class="relative mt-4 mx-2"
                    role="img"
                    :aria-label="
                        t(
                            `Beleid: ${policy ?? 'geen record'}, doel: reject`,
                            `Policy: ${policy ?? 'no record'}, target: reject`,
                        )
                    "
                >
                    <div class="h-1 rounded-full bg-gray-200 dark:bg-gray-800" />
                    <div
                        v-for="(step, i) in DMARC_STEPS"
                        :key="step"
                        class="absolute top-1/2 -translate-x-1/2 -translate-y-1/2"
                        :style="{ left: `${i * 50}%` }"
                    >
                        <span
                            v-if="policy === step"
                            :class="['block w-4 h-4 rounded-full ring-4 ring-surface', tone.dot]"
                        />
                        <span
                            v-else-if="step === 'reject'"
                            class="block w-3.5 h-3.5 rounded-full border-2 border-dashed border-emerald-500 bg-surface"
                        />
                        <span v-else class="block w-2.5 h-2.5 rounded-full bg-gray-300 dark:bg-gray-700" />
                    </div>
                </div>
                <div class="mt-3 flex justify-between text-[11px] text-gray-500 dark:text-gray-400">
                    <span
                        v-for="step in DMARC_STEPS"
                        :key="step"
                        :class="policy === step && 'font-semibold text-gray-900 dark:text-white'"
                        >{{ step }}</span
                    >
                </div>
            </template>

            <!-- DKIM: selectors found + key strength -->
            <template v-else-if="checkKey === 'dkim'">
                <p class="flex items-baseline gap-1.5">
                    <span class="text-3xl font-bold tracking-tight tabular-nums text-gray-900 dark:text-white">{{
                        foundSelectors.length
                    }}</span>
                    <span class="text-sm text-gray-500">{{
                        t(`van ${c.tried} selectors gevonden`, `of ${c.tried} selectors found`)
                    }}</span>
                </p>
                <ul v-if="foundSelectors.length" class="mt-2.5 flex flex-wrap gap-1.5">
                    <li v-for="s in foundSelectors" :key="s.selector" class="ui-chip py-0.5 font-mono">
                        {{ s.selector }}
                        <span
                            :class="[
                                'font-sans font-semibold',
                                s.key_bits < 2048
                                    ? 'text-amber-700 dark:text-amber-300'
                                    : 'text-emerald-700 dark:text-emerald-300',
                            ]"
                            >{{ s.key_type === 'ed25519' ? 'Ed25519' : s.key_bits }}</span
                        >
                    </li>
                </ul>
                <p v-else class="mt-2 text-xs text-gray-600 dark:text-gray-300">
                    {{
                        t(
                            'Kan bestaan onder een selector die we niet kennen.',
                            'It may exist under a selector we do not know.',
                        )
                    }}
                </p>
            </template>

            <!-- MX: provider -->
            <template v-else-if="checkKey === 'mx'">
                <div v-if="c.records.length" class="flex items-center gap-3">
                    <span
                        class="w-10 h-10 rounded-xl flex items-center justify-center text-[11px] font-bold text-white shrink-0"
                        :style="{ backgroundColor: serviceFor(scan.mail_provider.key).color }"
                        aria-hidden="true"
                        >{{ serviceFor(scan.mail_provider.key).initials }}</span
                    >
                    <div class="min-w-0">
                        <p class="font-semibold text-gray-900 dark:text-white">{{ scan.mail_provider.name }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 truncate font-mono">
                            {{ c.records[0].host }}
                        </p>
                    </div>
                </div>
                <div v-else>
                    <p class="font-semibold text-gray-900 dark:text-white">{{ t('Geen MX-record', 'No MX record') }}</p>
                    <p v-if="c.a_records?.length" class="text-xs text-gray-600 dark:text-gray-300 mt-1">
                        {{
                            t(
                                `Wel een A-record (${c.a_records[0]}): afzenders proberen daar af te leveren.`,
                                `There is an A record (${c.a_records[0]}): senders will try to deliver there.`,
                            )
                        }}
                    </p>
                </div>
            </template>

            <!-- MTA-STS: mode as three steps, or the grey error -->
            <template v-else-if="checkKey === 'mta_sts'">
                <p
                    v-if="c.status === 'error'"
                    class="flex items-center gap-2 rounded-lg bg-gray-100 dark:bg-gray-800/60 px-2.5 py-2 text-xs text-gray-600 dark:text-gray-300"
                >
                    <TimerOff class="w-4 h-4 shrink-0" aria-hidden="true" /> {{ c.error }}
                </p>
                <div
                    v-else
                    class="grid grid-cols-3 gap-1"
                    role="img"
                    :aria-label="
                        t(`Modus: ${c.policy?.mode ?? 'niet ingesteld'}`, `Mode: ${c.policy?.mode ?? 'not set'}`)
                    "
                >
                    <span
                        v-for="m in MTA_STEPS"
                        :key="m"
                        :class="[
                            'rounded-md py-1 text-center text-[11px] font-medium',
                            c.policy?.mode === m
                                ? [tone.bg, tone.text, 'font-semibold']
                                : 'bg-gray-100 dark:bg-gray-800 text-gray-400',
                        ]"
                        >{{ m }}</span
                    >
                </div>
            </template>

            <!-- TLS-RPT -->
            <template v-else-if="checkKey === 'tls_rpt'">
                <p class="text-sm text-gray-700 dark:text-gray-300">
                    <template v-if="c.record">
                        {{ t('Rapporten naar', 'Reports go to') }} <span class="font-mono text-xs">{{ ruaHost }}</span>
                    </template>
                    <template v-else>{{
                        t('Geen rapporten over versleutelde aflevering.', 'No reports on encrypted delivery.')
                    }}</template>
                </p>
            </template>

            <!-- BIMI -->
            <template v-else-if="checkKey === 'bimi'">
                <ul class="flex gap-3 text-xs text-gray-700 dark:text-gray-300">
                    <li
                        v-for="(ok, label) in { [t('SVG-logo', 'SVG logo')]: !!c.svg_url, VMC: c.vmc }"
                        :key="label"
                        class="flex items-center gap-1"
                    >
                        <Check
                            v-if="ok"
                            class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400"
                            :aria-label="t('ja', 'yes')"
                        />
                        <X v-else class="w-3.5 h-3.5 text-gray-400" :aria-label="t('nee', 'no')" />
                        {{ label }}
                    </li>
                </ul>
            </template>

            <!-- DNSSEC -->
            <template v-else-if="checkKey === 'dnssec'">
                <p class="text-sm text-gray-700 dark:text-gray-300">
                    {{
                        c.enabled
                            ? t('Ondertekend, DS-record bij de parent.', 'Signed, DS record at the parent.')
                            : t('Geen DS-record bij de parent.', 'No DS record at the parent.')
                    }}
                </p>
            </template>
        </div>

        <!-- Nu → Doel -->
        <dl
            v-if="!scanning && !g.na"
            class="vb-fill mt-4 pt-3 border-t border-hairline grid grid-cols-[1fr_auto_1fr] items-start gap-x-2 text-xs"
        >
            <div class="min-w-0">
                <dt class="text-[10px] uppercase tracking-wider text-gray-400">{{ t('Nu', 'Now') }}</dt>
                <dd
                    :class="[
                        'mt-0.5 font-semibold leading-snug',
                        g.error
                            ? 'text-gray-500 dark:text-gray-400'
                            : g.met
                              ? 'text-gray-900 dark:text-white'
                              : tone.text,
                    ]"
                >
                    {{ g.now }}
                </dd>
            </div>
            <ArrowRight class="w-3.5 h-3.5 mt-3 text-gray-300 dark:text-gray-600" aria-hidden="true" />
            <div class="min-w-0">
                <dt class="text-[10px] uppercase tracking-wider text-gray-400">{{ t('Doel', 'Target') }}</dt>
                <dd
                    v-if="g.met"
                    class="mt-0.5 font-semibold leading-snug inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300"
                >
                    <Check class="w-3.5 h-3.5" aria-hidden="true" />
                    {{ g.target ? t('Bereikt', 'Reached') : t('Geen actie', 'No action') }}
                </dd>
                <dd v-else class="mt-0.5 font-semibold leading-snug text-gray-900 dark:text-white">{{ g.target }}</dd>
            </div>
        </dl>
    </article>
</template>

<style>
@keyframes vb-fill {
    from {
        opacity: 0;
        transform: translateY(4px);
    }
}

.vb-fill {
    animation: vb-fill 0.35s ease-out;
}
</style>
