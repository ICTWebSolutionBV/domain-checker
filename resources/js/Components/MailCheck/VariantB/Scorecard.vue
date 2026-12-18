<script setup>
import { computed, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import { ArrowLeft, ArrowRight, Check, Printer, Square, SquareCheck } from '@lucide/vue'
import {
    checks,
    icons,
    serviceFor,
    severityMeta,
    statusMeta,
    toneClasses,
    verdictMeta,
} from '@/composables/useMailCheckMeta'
import logo from '../../../../images/logo-ictwebsolution.png'
import ScoreRing from './ScoreRing.vue'
import { t } from '@/composables/useMailCheckI18n'
import { formatDate, goal, light, rawRecords } from './helpers'

// The client report as a one-page A4 "scorekaart": the tiles in print form, the advice and the checklist.
// An optional second sheet carries the technical appendix. Always light, like paper.
const props = defineProps({
    scan: { type: Object, required: true },
    backHref: { type: String, required: true },
})

const appendix = ref(false)
const print = () => window.print()

const verdict = computed(() => verdictMeta(props.scan.verdict))
const vText = computed(() => light(toneClasses(verdict.value.tone).text))
const date = computed(() => formatDate(props.scan.scanned_at, false))
const tiles = computed(() =>
    checks.map((c) => {
        const status = props.scan.checks[c.key].status
        const meta = statusMeta(status)
        return { ...c, meta, tone: toneClasses(meta.tone), g: goal(props.scan, c.key) }
    }),
)
const actions = computed(() =>
    props.scan.findings.filter((f) => f.severity !== 'ok' && !f.is_minor && f.advice_customer).slice(0, 5),
)
const counts = computed(() =>
    [
        ['critical', t('kritiek', 'critical')],
        ['warning', t('aandacht', 'attention')],
        ['ok', t('in orde', 'OK')],
    ].map(([k, label]) => ({ k, label, n: props.scan.counts[k], tone: toneClasses(severityMeta(k).tone) })),
)
const done = computed(() => props.scan.checklist.filter((c) => c.done).length)
const raw = computed(() => rawRecords(props.scan))
const senders = computed(() =>
    props.scan.senders.map((s) =>
        s.known ? serviceFor(s.service_key).name : `${s.name} (${t('onbekend', 'unknown')})`,
    ),
)
const pages = computed(() => (appendix.value ? 2 : 1))
</script>

<template>
    <div class="vb-report">
        <div class="print:hidden max-w-[210mm] mx-auto mb-4 flex flex-wrap items-center gap-3">
            <Link :href="backHref" class="ui-btn ui-btn-ghost ui-btn-sm">
                <ArrowLeft class="w-3.5 h-3.5" aria-hidden="true" />
                {{ t('Terug naar het overzicht', 'Back to the overview') }}
            </Link>
            <label class="ml-auto inline-flex items-center gap-2 text-xs font-medium text-gray-700 dark:text-gray-300">
                <input v-model="appendix" type="checkbox" class="w-4 h-4 accent-indigo-600" />
                {{ t('Technische bijlage', 'Technical appendix') }}
            </label>
            <button type="button" class="ui-btn ui-btn-primary ui-btn-sm" @click="print">
                <Printer class="w-3.5 h-3.5" aria-hidden="true" /> {{ t('Afdrukken / PDF', 'Print / PDF') }}
            </button>
        </div>

        <!-- Sheet 1: the scorecard -->
        <section class="vb-sheet" :aria-label="t('Scorekaart', 'Scorecard')">
            <header class="flex items-center justify-between gap-6 pb-4 border-b border-gray-200">
                <img :src="logo" alt="ICTWebSolution" class="h-8 w-auto" />
                <p class="text-right text-[11px] leading-4 text-gray-500">
                    <span class="block font-semibold uppercase tracking-[0.12em]">{{
                        t('Scorekaart mailbeveiliging', 'Email security scorecard')
                    }}</span>
                    {{ date }}
                </p>
            </header>

            <!-- Verdict -->
            <div class="flex items-center gap-6 py-5">
                <ScoreRing :score="scan.score" :size="104" paper />
                <div class="min-w-0 flex-1">
                    <p class="font-mono text-[13px] text-gray-500">{{ scan.domain }}</p>
                    <p :class="['font-bold tracking-tight text-[30px] leading-tight', vText]">{{ verdict.label }}</p>
                    <p class="mt-1 text-[14px] leading-snug text-gray-800">{{ scan.verdict_sentence }}</p>
                    <p class="mt-2 flex gap-3 text-[11px] text-gray-600">
                        <span v-for="c in counts" :key="c.k" class="inline-flex items-center gap-1">
                            <span :class="['w-2 h-2 rounded-full', c.n ? c.tone.dot : 'bg-gray-300']" />
                            <strong class="tabular-nums text-gray-900">{{ c.n }}</strong> {{ c.label }}
                        </span>
                    </p>
                </div>
            </div>

            <!-- Tiles in print form -->
            <div class="vb-sheet-tiles grid grid-cols-4 gap-2">
                <div
                    v-for="tile in tiles"
                    :key="tile.key"
                    :class="['rounded-lg border border-gray-200 border-t-[3px] px-2.5 py-2', tile.g.na && 'bg-gray-50']"
                    :style="{ borderTopColor: tile.g.na ? '#e5e7eb' : tile.tone.hex }"
                >
                    <p class="flex items-center justify-between gap-1">
                        <span class="text-[12px] font-bold text-gray-900">{{ tile.label }}</span>
                        <component
                            :is="icons[tile.g.na ? 'CircleDashed' : tile.meta.icon]"
                            :class="['w-3.5 h-3.5', tile.g.na ? 'text-gray-400' : light(tile.tone.text)]"
                            aria-hidden="true"
                        />
                    </p>
                    <p :class="['text-[10.5px] font-semibold', tile.g.na ? 'text-gray-500' : light(tile.tone.text)]">
                        {{ tile.g.na ? t('Niet van toepassing', 'Not applicable') : tile.meta.label }}
                    </p>
                    <p
                        v-if="!tile.g.na"
                        class="mt-1 pt-1 border-t border-gray-100 text-[10px] leading-[14px] text-gray-600"
                    >
                        <span class="font-semibold text-gray-800">{{ tile.g.now }}</span>
                        <template v-if="tile.g.met">
                            <Check
                                class="inline w-3 h-3 -mt-px text-emerald-600"
                                :aria-label="t('op doel', 'on target')"
                            />
                        </template>
                        <template v-else>
                            <ArrowRight class="inline w-3 h-3 -mt-px text-gray-400" :aria-label="t('doel', 'target')" />
                            {{ tile.g.target }}
                        </template>
                    </p>
                </div>
            </div>

            <!-- Where the mail goes, one line -->
            <p class="mt-3 text-[11px] text-gray-600 leading-snug">
                <span class="font-semibold text-gray-800">{{ t('Mail:', 'Email:') }}</span>
                {{ scan.mail_provider.name }} · <span class="font-semibold text-gray-800">DNS:</span>
                {{ scan.dns_provider.name }} · <span class="font-semibold text-gray-800">Registrar:</span>
                {{ scan.registrar }}
                <template v-if="senders.length">
                    ·
                    <span class="font-semibold text-gray-800">{{ t('Mailt namens u:', 'Sends on your behalf:') }}</span>
                    {{ senders.join(', ') }}
                </template>
            </p>

            <!-- Advice -->
            <h2 class="text-[11px] font-semibold uppercase tracking-[0.12em] text-gray-500 mt-5 mb-2">
                {{ t('Wat wij gaan doen', 'What we will do') }}
            </h2>
            <ol v-if="actions.length" class="space-y-2">
                <li
                    v-for="(f, i) in actions"
                    :key="f.id"
                    :class="['flex gap-3 border-l-[3px] pl-3', toneClasses(severityMeta(f.severity).tone).edge]"
                >
                    <span class="text-[12px] font-bold tabular-nums text-gray-400 w-3 shrink-0">{{ i + 1 }}</span>
                    <p class="text-[12px] leading-snug text-gray-800">
                        <span class="font-semibold text-gray-900">{{ f.title }}.</span> {{ f.advice_customer }}
                    </p>
                </li>
            </ol>
            <p v-else class="text-[12px] text-gray-700">
                {{
                    t(
                        'Er zijn geen verbeterpunten. Wij blijven het domein controleren.',
                        'There is nothing to improve. We will keep checking the domain.',
                    )
                }}
            </p>

            <!-- Checklist -->
            <h2 class="text-[11px] font-semibold uppercase tracking-[0.12em] text-gray-500 mt-5 mb-2">
                {{
                    t(
                        `Overname-checklist · ${done} van ${scan.checklist.length} gedaan`,
                        `Takeover checklist · ${done} of ${scan.checklist.length} done`,
                    )
                }}
            </h2>
            <ul class="grid grid-cols-2 gap-x-6 gap-y-1">
                <li
                    v-for="item in scan.checklist"
                    :key="item.id"
                    class="flex items-start gap-2 text-[11px] leading-snug"
                >
                    <SquareCheck
                        v-if="item.done"
                        class="w-3.5 h-3.5 mt-px text-emerald-600 shrink-0"
                        :aria-label="t('Gedaan', 'Done')"
                    />
                    <Square v-else class="w-3.5 h-3.5 mt-px text-gray-400 shrink-0" :aria-label="t('Open', 'Open')" />
                    <span :class="item.done ? 'text-gray-500' : 'text-gray-900'">{{ item.label }}</span>
                </li>
            </ul>

            <footer class="vb-sheet-foot">
                <span>{{
                    t(
                        `Gecontroleerd door ICTWebSolution B.V. op ${date}. Vragen? help@ictwebsolution.nl`,
                        `Checked by ICTWebSolution B.V. on ${date}. Questions? help@ictwebsolution.nl`,
                    )
                }}</span>
                <span>1 / {{ pages }}</span>
            </footer>
        </section>

        <!-- Sheet 2: technical appendix -->
        <section v-if="appendix" class="vb-sheet" :aria-label="t('Technische bijlage', 'Technical appendix')">
            <header class="flex items-baseline justify-between gap-6 pb-3 border-b border-gray-200">
                <h2 class="font-bold tracking-tight text-[18px] text-gray-900">
                    {{ t('Technische bijlage', 'Technical appendix') }}
                </h2>
                <p class="font-mono text-[12px] text-gray-500">{{ scan.domain }}</p>
            </header>
            <table class="w-full mt-3 text-[10px] leading-snug">
                <tbody>
                    <tr v-for="(r, i) in raw" :key="i" class="border-t border-gray-100 first:border-t-0 align-top">
                        <td class="py-1 pr-3 font-mono text-gray-500 w-[62mm] break-all">{{ r[0] }}</td>
                        <td class="py-1 font-mono text-gray-900 break-all">{{ r[1] }}</td>
                    </tr>
                </tbody>
            </table>
            <template v-if="scan.checks.spf.tree.length">
                <h3 class="text-[11px] font-semibold uppercase tracking-[0.12em] text-gray-500 mt-5 mb-1.5">
                    {{ t('SPF-lookups', 'SPF lookups') }} · {{ scan.checks.spf.lookups }} {{ t('van', 'of') }}
                    {{ scan.checks.spf.lookup_limit }}
                </h3>
                <ul class="font-mono text-[10px] leading-[15px] text-gray-800">
                    <template v-for="(n, i) in scan.checks.spf.tree" :key="i">
                        <li class="flex justify-between">
                            <span>{{ n.term }}</span><span class="text-gray-500">{{ n.lookups }}</span>
                        </li>
                        <li v-for="ch in n.children" :key="ch.term" class="flex justify-between pl-5 text-gray-600">
                            <span>└ {{ ch.term }}</span
                            ><span class="text-gray-500">{{ ch.lookups }}</span>
                        </li>
                    </template>
                </ul>
            </template>
            <footer class="vb-sheet-foot">
                <span>{{
                    t(
                        `Gecontroleerd door ICTWebSolution B.V. op ${date}. Vragen? help@ictwebsolution.nl`,
                        `Checked by ICTWebSolution B.V. on ${date}. Questions? help@ictwebsolution.nl`,
                    )
                }}</span>
                <span>2 / 2</span>
            </footer>
        </section>
    </div>
</template>

<style>
.vb-sheet {
    position: relative;
    width: 210mm;
    min-height: 297mm;
    margin: 0 auto 24px;
    padding: 14mm 16mm 22mm;
    background: #fff;
    color: #111827;
    box-shadow:
        0 1px 3px rgb(15 23 42 / 0.08),
        0 12px 32px rgb(15 23 42 / 0.12);
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
}

.vb-sheet-foot {
    position: absolute;
    left: 16mm;
    right: 16mm;
    bottom: 9mm;
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding-top: 8px;
    border-top: 1px solid #e5e7eb;
    font-size: 10px;
    color: #6b7280;
}

@page {
    size: A4;
    margin: 0;
}

@media print {
    body:has(.vb-report) nav,
    body:has(.vb-report) footer:not(.vb-sheet-foot),
    body:has(.vb-report) div:has(> .dot-grid) {
        display: none !important;
    }

    html:has(.vb-report),
    body:has(.vb-report) {
        background: #fff !important;
    }

    .vb-sheet {
        margin: 0;
        box-shadow: none;
        height: 296mm;
        min-height: 0;
        overflow: hidden;
        break-after: page;
    }

    .vb-sheet:last-child {
        break-after: auto;
    }
}

@media screen and (max-width: 860px) {
    /* A4 does not fit a phone: the sheet flows at screen width. */
    .vb-sheet {
        width: auto;
        min-height: 0;
        padding: 20px 18px 64px;
    }

    .vb-sheet-tiles {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .vb-sheet-foot {
        left: 18px;
        right: 18px;
        bottom: 14px;
    }
}
</style>
