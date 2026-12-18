<script setup>
import { computed, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import { ArrowLeft, Printer, Square, SquareCheck } from '@lucide/vue'
import { checks, icons, severityMeta, statusMeta, toneClasses, verdictMeta } from '@/composables/useMailCheckMeta'
import { intlLocale, t } from '@/composables/useMailCheckI18n'
import logo from '../../../../images/logo-ictwebsolution.png'
import ScoreRing from './ScoreRing.vue'

// The client summary on A4: deliberately plain next to the dense workbench. Always light, like paper.
const props = defineProps({
    scan: { type: Object, required: true },
    backHref: { type: String, required: true },
})

const appendix = ref(false)
const print = () => window.print()
const verdict = computed(() => verdictMeta(props.scan.verdict))
const vTone = computed(() => toneClasses(verdict.value.tone))
const date = computed(() =>
    new Intl.DateTimeFormat(intlLocale(), {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'Europe/Amsterdam',
    }).format(new Date(props.scan.scanned_at)),
)
const top = computed(() =>
    props.scan.findings.filter((f) => f.severity !== 'ok' && !f.is_minor && f.advice_customer).slice(0, 6),
)
const label = (key) => checks.find((c) => c.key === key)?.label

// Raw records for the technical appendix, one line per record.
const raw = computed(() => {
    const c = props.scan.checks
    const d = props.scan.domain
    const rows = []
    c.spf.records?.forEach((v) => rows.push([`${d} TXT`, v]))
    if (c.dmarc.record) rows.push([`${c.dmarc.host} TXT`, c.dmarc.record])
    c.dkim.selectors
        ?.filter((s) => s.found)
        .forEach((s) =>
            rows.push([
                `${s.selector}._domainkey CNAME/TXT`,
                `${s.cname_chain.at(-1)} (${s.key_type?.toUpperCase()} ${s.key_bits})`,
            ]),
        )
    c.mx.records?.forEach((r) => rows.push([`${d} MX`, `${r.priority} ${r.host}`]))
    if (c.mta_sts.txt) rows.push([`_mta-sts.${d} TXT`, c.mta_sts.txt])
    if (c.tls_rpt.record) rows.push([`_smtp._tls.${d} TXT`, c.tls_rpt.record])
    if (c.bimi.record) rows.push([`default._bimi.${d} TXT`, c.bimi.record])
    c.dnssec.ds?.forEach((v) => rows.push([`${d} DS`, v]))
    rows.push([`${d} NS`, c.dnssec.nameservers?.join(', ')])
    return rows
})
</script>

<template>
    <div class="vc-report">
        <div class="print:hidden max-w-[210mm] mx-auto mb-4 flex flex-wrap items-center gap-3">
            <Link :href="backHref" class="ui-btn ui-btn-ghost ui-btn-sm">
                <ArrowLeft class="w-3.5 h-3.5" /> {{ t('Terug naar werkbank', 'Back to workbench') }}
            </Link>
            <label class="ml-auto inline-flex items-center gap-2 text-xs font-medium text-gray-700 dark:text-gray-300">
                <input v-model="appendix" type="checkbox" class="w-3.5 h-3.5 accent-indigo-600" />
                {{ t('Technische bijlage', 'Technical appendix') }}
            </label>
            <button type="button" class="ui-btn ui-btn-primary ui-btn-sm" @click="print">
                <Printer class="w-3.5 h-3.5" /> {{ t('Afdrukken / PDF', 'Print / PDF') }}
            </button>
        </div>

        <!-- Sheet 1: verdict, overview, advice -->
        <section class="vc-sheet">
            <header class="flex items-start justify-between gap-6 pb-5 border-b border-gray-200">
                <img :src="logo" alt="ICTWebSolution" class="h-9 w-auto" />
                <div class="text-right">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-gray-500">
                        {{ t('Mailbeveiliging', 'Email security') }}
                    </p>
                    <p class="font-bold tracking-tight text-xl text-gray-900 leading-tight">{{ scan.domain }}</p>
                    <p class="text-xs text-gray-500">{{ date }}</p>
                </div>
            </header>

            <div class="flex items-center gap-6 py-5">
                <ScoreRing :score="scan.score" :size="104" print />
                <div class="min-w-0">
                    <p :class="['font-bold tracking-tight text-[34px] leading-none', vTone.text.split(' ')[0]]">
                        {{ verdict.label }}
                    </p>
                    <p class="mt-2.5 text-[15px] leading-snug text-gray-800 max-w-[115mm]">
                        {{ scan.verdict_sentence }}
                    </p>
                    <p class="mt-2 text-xs text-gray-500">
                        {{ t(`Score ${scan.score.toFixed(1)} van 10`, `Score ${scan.score.toFixed(1)} out of 10`) }}
                    </p>
                </div>
            </div>

            <h2 class="text-[11px] font-semibold uppercase tracking-[0.12em] text-gray-500 mb-2">
                {{ t('Overzicht', 'Overview') }}
            </h2>
            <ul
                class="grid grid-cols-2 sm:grid-cols-4 gap-px bg-gray-200 border border-gray-200 rounded-lg overflow-hidden"
            >
                <li v-for="c in checks" :key="c.key" class="bg-white px-3 py-2.5">
                    <p class="flex items-center gap-1.5 text-[13px] font-semibold text-gray-900">
                        <component
                            :is="icons[statusMeta(scan.checks[c.key].status).icon]"
                            :class="[
                                'w-4 h-4',
                                toneClasses(statusMeta(scan.checks[c.key].status).tone).text.split(' ')[0],
                            ]"
                            aria-hidden="true"
                        />
                        {{ c.label }}
                    </p>
                    <p class="text-[11px] text-gray-600 mt-0.5">{{ statusMeta(scan.checks[c.key].status).label }}</p>
                </li>
            </ul>

            <h2 class="text-[11px] font-semibold uppercase tracking-[0.12em] text-gray-500 mt-5 mb-2">
                {{ t('Wat wij adviseren', 'What we advise') }}
            </h2>
            <ol v-if="top.length" class="space-y-2.5">
                <li
                    v-for="f in top"
                    :key="f.id"
                    :class="['border-l-[3px] pl-3.5 py-0.5', toneClasses(severityMeta(f.severity).tone).edge]"
                >
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">
                        {{ label(f.check) }} · {{ severityMeta(f.severity).label }}
                    </p>
                    <p class="text-[13px] leading-snug text-gray-900 mt-0.5">{{ f.explanation_customer }}</p>
                    <p class="text-[13px] leading-snug text-gray-700 mt-1">
                        <span class="font-semibold text-gray-900">{{ t('Ons advies:', 'Our advice:') }}</span>
                        {{ f.advice_customer }}
                    </p>
                </li>
            </ol>
            <p v-else class="text-[13px] text-gray-700">
                {{
                    t(
                        'Er zijn geen verbeterpunten. Wij blijven het domein controleren.',
                        'There is nothing to improve. We will keep checking the domain.',
                    )
                }}
            </p>

            <footer class="vc-sheet-foot">
                <span>ICTWebSolution B.V. · {{ t('Mailbeveiliging', 'Email security') }} {{ scan.domain }}</span
                ><span>1 / 2</span>
            </footer>
        </section>

        <!-- Sheet 2: plan of action, optional raw records -->
        <section class="vc-sheet">
            <h2 class="text-[11px] font-semibold uppercase tracking-[0.12em] text-gray-500 mb-3">
                {{ t('Stappenplan', 'Action plan') }}
            </h2>
            <ul class="space-y-2">
                <li
                    v-for="item in scan.checklist"
                    :key="item.id"
                    class="flex items-start gap-2.5 text-[13px] text-gray-900"
                >
                    <SquareCheck
                        v-if="item.done"
                        class="w-4 h-4 mt-px text-emerald-600 shrink-0"
                        :aria-label="t('Gedaan', 'Done')"
                    />
                    <Square v-else class="w-4 h-4 mt-px text-gray-400 shrink-0" :aria-label="t('Open', 'Open')" />
                    <span :class="item.done && 'text-gray-500'">{{ item.label }}</span>
                </li>
            </ul>
            <p class="mt-4 text-[13px] text-gray-700 leading-snug max-w-[150mm]">
                {{
                    t(
                        'Wij voeren de wijzigingen stap voor stap door, zodat uw mail blijft aankomen. DMARC zetten we eerst op meekijken en pas na een paar weken op weigeren.',
                        'We make the changes step by step, so your email keeps arriving. We first set DMARC to monitor only, and switch to reject after a few weeks.',
                    )
                }}
            </p>

            <template v-if="appendix">
                <h2 class="text-[11px] font-semibold uppercase tracking-[0.12em] text-gray-500 mt-8 mb-2">
                    {{ t('Technische bijlage', 'Technical appendix') }}
                </h2>
                <table class="w-full text-[10.5px] leading-snug">
                    <tbody>
                        <tr v-for="(r, i) in raw" :key="i" class="border-t border-gray-200 align-top">
                            <td class="py-1 pr-3 font-mono text-gray-500 whitespace-nowrap">{{ r[0] }}</td>
                            <td class="py-1 font-mono text-gray-900 break-all">{{ r[1] }}</td>
                        </tr>
                    </tbody>
                </table>
            </template>

            <footer class="vc-sheet-foot">
                <span>
                    {{
                        t(
                            `Gecontroleerd door ICTWebSolution B.V. op ${date}. Vragen? help@ictwebsolution.nl`,
                            `Checked by ICTWebSolution B.V. on ${date}. Questions? help@ictwebsolution.nl`,
                        )
                    }}
                </span>
                <span>2 / 2</span>
            </footer>
        </section>
    </div>
</template>

<style>
.vc-sheet {
    position: relative;
    width: 210mm;
    min-height: 297mm;
    margin: 0 auto 24px;
    padding: 16mm 18mm 20mm;
    background: #fff;
    color: #111827;
    box-shadow:
        0 1px 3px rgb(15 23 42 / 0.08),
        0 12px 32px rgb(15 23 42 / 0.12);
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
}

.vc-sheet-foot {
    position: absolute;
    left: 18mm;
    right: 18mm;
    bottom: 8mm;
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
    /* Only the sheets: drop the app chrome around the report. */
    body:has(.vc-report) nav,
    body:has(.vc-report) footer:not(.vc-sheet-foot),
    body:has(.vc-report) div:has(> .dot-grid) {
        display: none !important;
    }

    html:has(.vc-report),
    body:has(.vc-report) {
        background: #fff !important;
    }

    .vc-sheet {
        margin: 0;
        box-shadow: none;
        min-height: 296mm;
        break-after: page;
    }

    .vc-sheet:last-child {
        break-after: auto;
    }
}

@media screen and (max-width: 860px) {
    /* A4 does not fit a phone: let the sheet flow at screen width. */
    .vc-sheet {
        width: auto;
        min-height: 0;
        padding: 20px 20px 56px;
    }

    .vc-sheet-foot {
        left: 20px;
        right: 20px;
        bottom: 14px;
    }
}
</style>
