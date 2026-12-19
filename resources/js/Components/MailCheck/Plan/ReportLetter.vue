<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Link } from '@inertiajs/vue3'
import { ArrowLeft, Download, Loader2 } from '@lucide/vue'
import logo from '@/../images/logo-ictwebsolution.png'
import { checks, formatShortDate, icons, statusMeta, verdictMeta, severityMeta } from '@/composables/useMailCheckMeta'
import { showLogo } from '@/composables/useScanImage'
import { intlLocale, t } from '@/composables/useMailCheckI18n'
import ScoreRing from './ScoreRing.vue'
import { bucketsFor, bucketFindings, compareScans, fmtScore as fmt, routeFor, stateMeta } from './route.js'

// The client report: an A4 advice letter of one or two sheets that follows the same step structure as the page.
// A sheet that holds more than a page runs on in print instead of being cut. Paper is always light, so no dark: variants.
const props = defineProps({
    scan: { type: Object, required: true },
    history: { type: Array, required: true },
    checklist: { type: Array, required: true },
    // Back to the page: a link (the demo) or, without one, a `back` event (the live page keeps its scan).
    pageHref: { type: String, default: null },
})
defineEmits(['back'])

const appendix = ref(false)

const paper = {
    emerald: 'text-emerald-700 bg-emerald-50 border-emerald-200',
    amber: 'text-amber-700 bg-amber-50 border-amber-200',
    red: 'text-red-700 bg-red-50 border-red-200',
    sky: 'text-sky-700 bg-sky-50 border-sky-200',
    gray: 'text-gray-600 bg-gray-50 border-gray-200',
}
const edge = {
    red: 'border-l-red-500',
    amber: 'border-l-amber-500',
    sky: 'border-l-sky-500',
    emerald: 'border-l-emerald-500',
}

const date = computed(() =>
    new Intl.DateTimeFormat(intlLocale(), {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'Europe/Amsterdam',
    }).format(new Date(props.scan.scanned_at)),
)
const verdict = computed(() => verdictMeta(props.scan.verdict))
const route = computed(() => routeFor(props.scan))
const buckets = computed(() => bucketFindings(props.scan))
const shown = computed(() => bucketsFor(props.scan))

// Page 1 takes as many steps as fit above its footer, measured because text lengths vary; the rest go to page 2.
// ~4 mm stays free, so print rounding never pushes the footer onto a page of its own.
const split = ref(1)
const sheet1 = ref(null)
async function fit() {
    await document.fonts.ready
    for (split.value = shown.value.length; split.value > 1; split.value--) {
        await nextTick()
        const footer = sheet1.value?.lastElementChild
        if (!footer) return
        if (footer.getBoundingClientRect().top - footer.previousElementSibling.getBoundingClientRect().bottom >= 16)
            break
    }
}
onMounted(fit)
watch([() => props.scan, showLogo], fit)
const visibleChecks = computed(() =>
    checks.filter(
        (c) =>
            !(props.scan.is_parked && props.scan.checks[c.key].summary.match(/^(Niet van toepassing|Not applicable)/)),
    ),
)
const progress = computed(() =>
    props.history.length > 1 ? compareScans(props.history, props.history[0].id, props.history.at(-1).id) : null,
)
const suggested = computed(() =>
    [...buckets.value.now, ...buckets.value.next, ...buckets.value.later].filter((f) => f.suggested_record),
)
const c = computed(() => props.scan.checks)
const counts = computed(() =>
    [
        [props.scan.counts.critical, t('kritiek', 'critical')],
        [props.scan.counts.warning, t('aandacht', 'attention')],
        [props.scan.counts.ok, t('in orde', 'ok')],
    ]
        .filter(([n]) => n)
        .map(([n, l]) => `${n} ${l}`)
        .join(' · '),
)
const footer = computed(() =>
    t(
        `Gecontroleerd door ICTWebSolution B.V. op ${formatShortDate(props.scan.scanned_at)}. Vragen? help@ictwebsolution.nl`,
        `Checked by ICTWebSolution B.V. on ${formatShortDate(props.scan.scanned_at)}. Questions? help@ictwebsolution.nl`,
    ),
)

// Downloads the sheets as an A4 PDF. The libraries load on the first click only, so the page itself stays light.
// ponytail: the pages are pictures (text cannot be selected); upgrade to a server-side PDF if that matters.
const making = ref(false)
async function download() {
    making.value = true
    try {
        const [{ jsPDF }, { domToCanvas }] = await Promise.all([import('jspdf'), import('modern-screenshot')])
        await document.fonts.ready
        // modern-screenshot would build a scratch <style> for the webfonts, which the CSP refuses. So the @font-face
        // rules are handed over with their files already inlined as data: URLs.
        const toDataUrl = async (url) => {
            const blob = await (await fetch(url)).blob()
            return new Promise((resolve) => {
                const reader = new window.FileReader()
                reader.onload = () => resolve(reader.result)
                reader.readAsDataURL(blob)
            })
        }
        const fontCss = (
            await Promise.all(
                [...document.styleSheets]
                    .flatMap((sheet) => [...sheet.cssRules])
                    .filter((rule) => rule instanceof window.CSSFontFaceRule)
                    .map(async (rule) => {
                        const url = rule.cssText.match(/url\("([^"]+)"\)/)[1]
                        return rule.cssText.replace(url, await toDataUrl(url))
                    }),
            )
        ).join('\n')
        const pdf = new jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' })
        const sheets = [...document.querySelectorAll('.vd-report .vd-sheet')]
        for (const sheet of sheets) {
            const canvas = await domToCanvas(sheet, {
                scale: 2,
                font: { cssText: fontCss },
                backgroundColor: '#ffffff',
                style: { margin: '0', borderRadius: '0', boxShadow: 'none' },
            })
            // A sheet that runs past one A4 page is cut into page-sized slices instead of being squashed; a sliver
            // under ~2 mm is rounding and is left off.
            const pageHeight = Math.round((canvas.width * 297) / 210)
            for (let y = 0; y < canvas.height - canvas.width / 100; y += pageHeight) {
                const part = document.createElement('canvas')
                part.width = canvas.width
                part.height = Math.min(pageHeight, canvas.height - y)
                part.getContext('2d').drawImage(canvas, 0, -y)
                if (y > 0 || sheet !== sheets[0]) pdf.addPage()
                pdf.addImage(part.toDataURL('image/jpeg', 0.9), 'JPEG', 0, 0, 210, (part.height * 210) / canvas.width)
            }
        }
        // Named like the share image: mailcheck-<domain>-<yyyymmdd>.
        const day = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Amsterdam' })
            .format(new Date(props.scan.scanned_at))
            .replaceAll('-', '')
        pdf.save(`mailcheck-${props.scan.domain}-${day}.pdf`)
    } catch (e) {
        console.error(e)
        window.print()
    } finally {
        making.value = false
    }
}
</script>

<template>
    <div class="vd-report">
        <div class="print:hidden max-w-[210mm] mx-auto mb-4 flex flex-wrap items-center justify-between gap-3 px-1">
            <Link v-if="pageHref" :href="pageHref" class="ui-btn ui-btn-ghost ui-btn-sm -ml-3">
                <ArrowLeft class="w-4 h-4" aria-hidden="true" />
                {{ t('Terug naar het overzicht', 'Back to the overview') }}
            </Link>
            <button v-else type="button" class="ui-btn ui-btn-ghost ui-btn-sm -ml-3" @click="$emit('back')">
                <ArrowLeft class="w-4 h-4" aria-hidden="true" />
                {{ t('Terug naar het overzicht', 'Back to the overview') }}
            </button>
            <div class="flex items-center gap-3">
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200 cursor-pointer">
                    <input v-model="showLogo" type="checkbox" class="h-4 w-4 accent-indigo-600" />
                    {{ t('Met logo', 'With logo') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200 cursor-pointer">
                    <input v-model="appendix" type="checkbox" class="h-4 w-4 accent-indigo-600" />
                    {{ t('Technische bijlage', 'Technical appendix') }}
                </label>
                <button type="button" class="ui-btn ui-btn-primary ui-btn-sm" :disabled="making" @click="download">
                    <Loader2 v-if="making" class="w-4 h-4 animate-spin" aria-hidden="true" />
                    <Download v-else class="w-4 h-4" aria-hidden="true" />
                    {{ making ? t('PDF maken…', 'Making PDF…') : t('PDF downloaden', 'Download PDF') }}
                </button>
            </div>
        </div>

        <div class="overflow-x-auto print:overflow-visible pb-4 print:pb-0">
            <!-- Page 1 -->
            <article ref="sheet1" class="vd-sheet">
                <header class="flex items-center justify-between gap-6 pb-5 border-b border-gray-200">
                    <img v-if="showLogo" :src="logo" alt="ICTWebSolution" class="h-9 w-auto" />
                    <div :class="['text-[11px] leading-snug text-gray-500', showLogo ? 'text-right' : 'text-left']">
                        <p :class="['font-semibold text-gray-800', !showLogo && 'text-[15px]']">
                            {{ t('Adviesbrief e-mailbeveiliging', 'Email security advice letter') }}
                        </p>
                        <p>{{ date }}</p>
                    </div>
                </header>

                <h1 class="font-bold tracking-tight text-[26px] leading-tight text-gray-900 mt-6">{{ scan.domain }}</h1>
                <p class="mt-2 text-[13px] leading-relaxed text-gray-700">
                    <template v-if="scan.is_parked">
                        {{
                            t(
                                'Dit domein verstuurt en ontvangt geen mail. Wij hebben gecontroleerd of het goed is afgesloten, zodat niemand er mail mee kan vervalsen. Hieronder leest u hoe het ervoor staat en wat er nog moet gebeuren.',
                                'This domain sends and receives no mail. We checked that it is locked down properly, so nobody can use it to forge mail. Below you can read where it stands and what still needs to be done.',
                            )
                        }}
                    </template>
                    <template v-else>
                        {{
                            t(
                                'Wij hebben gecontroleerd hoe de e-mail van dit domein beschermd is tegen misbruik. Hieronder leest u hoe het ervoor staat en welke stappen wij adviseren, in de volgorde waarin wij ze uitvoeren.',
                                'We checked how well the email of this domain is protected against abuse. Below you can read where it stands and which steps we advise, in the order we carry them out.',
                            )
                        }}
                    </template>
                </p>

                <section class="mt-5 flex items-center gap-5 rounded-xl border border-gray-200 bg-gray-50 p-4">
                    <ScoreRing :score="scan.score" :size="84" paper />
                    <div>
                        <p
                            :class="[
                                'font-bold tracking-tight text-xl leading-tight',
                                paper[verdict.tone].split(' ')[0],
                            ]"
                        >
                            {{ verdict.label }}
                        </p>
                        <p class="mt-1 text-[13px] text-gray-800">{{ scan.verdict_sentence }}</p>
                        <p class="mt-1.5 text-[11px] text-gray-500">
                            {{ counts }}
                        </p>
                    </div>
                </section>

                <section class="mt-5">
                    <h2 class="text-[11px] font-semibold uppercase tracking-[0.08em] text-gray-500 mb-2">
                        {{ t('Overzicht per onderdeel', 'Overview per component') }}
                    </h2>
                    <ul class="grid grid-cols-4 gap-1.5">
                        <li
                            v-for="ch in visibleChecks"
                            :key="ch.key"
                            :class="[
                                'rounded-lg border px-2 py-1.5',
                                paper[statusMeta(scan.checks[ch.key].status).tone],
                            ]"
                        >
                            <p class="text-[11px] font-semibold text-gray-900">{{ ch.label }}</p>
                            <p class="flex items-center gap-1 text-[10px] font-medium">
                                <component
                                    :is="icons[statusMeta(scan.checks[ch.key].status).icon]"
                                    class="w-3 h-3"
                                    aria-hidden="true"
                                />
                                {{ statusMeta(scan.checks[ch.key].status).label }}
                            </p>
                        </li>
                    </ul>
                </section>

                <section class="mt-5">
                    <h2 class="text-[11px] font-semibold uppercase tracking-[0.08em] text-gray-500 mb-2">
                        {{
                            scan.is_parked
                                ? t('Zo sluiten we het domein af', 'How we lock the domain down')
                                : t('Uw route naar goed beschermde mail', 'Your route to well-protected mail')
                        }}
                    </h2>
                    <ol class="flex">
                        <li v-for="(s, i) in route.steps" :key="s.key" class="flex-1 pr-2">
                            <div class="flex items-center">
                                <span
                                    :class="[
                                        'flex h-6 w-6 shrink-0 items-center justify-center rounded-full border text-[11px] font-semibold',
                                        s.state === 'done'
                                            ? 'border-emerald-500 bg-emerald-500 text-white'
                                            : i === route.current
                                              ? 'border-indigo-600 bg-indigo-600 text-white'
                                              : paper[stateMeta[s.state].tone],
                                    ]"
                                >
                                    <component
                                        :is="icons[stateMeta[s.state].icon]"
                                        v-if="s.state !== 'todo'"
                                        class="w-3.5 h-3.5"
                                        aria-hidden="true"
                                    />
                                    <span v-else>{{ i + 1 }}</span>
                                </span>
                                <span
                                    v-if="i < route.steps.length - 1"
                                    :class="[
                                        'h-px flex-1 ml-1.5',
                                        ['done', 'attention'].includes(s.state) ? 'bg-emerald-400' : 'bg-gray-300',
                                    ]"
                                />
                            </div>
                            <p class="mt-1.5 text-[11px] font-semibold leading-tight text-gray-900">{{ s.customer }}</p>
                            <p class="text-[10px] text-gray-500 leading-tight">{{ s.label }}</p>
                            <p v-if="i === route.current" class="mt-1 text-[10px] font-semibold text-indigo-700">
                                {{ t('U bent hier', 'You are here') }}
                            </p>
                            <p v-else :class="['mt-1 text-[10px]', paper[stateMeta[s.state].tone].split(' ')[0]]">
                                {{ stateMeta[s.state].label }}
                            </p>
                        </li>
                    </ol>
                </section>

                <section v-for="(b, bi) in shown.slice(0, split)" :key="b.key" :class="bi ? 'mt-5' : 'mt-6'">
                    <h2 class="font-bold tracking-tight text-lg text-gray-900">{{ bi + 1 }}. {{ b.label }}</h2>
                    <p v-if="!buckets[b.key].length" class="mt-1 text-[13px] text-gray-700">
                        {{
                            bi
                                ? t('Geen punten.', 'No points.')
                                : t('Er is niets dat nu direct moet gebeuren.', 'Nothing needs to be done right away.')
                        }}
                    </p>
                    <div
                        v-for="f in buckets[b.key]"
                        :key="f.id"
                        :class="[
                            'border-l-[3px] pl-3 break-inside-avoid',
                            bi ? 'mt-2' : 'mt-2.5',
                            edge[severityMeta(f.severity).tone],
                        ]"
                    >
                        <p class="text-[13px] font-semibold text-gray-900">{{ f.title }}</p>
                        <template v-if="!bi">
                            <p class="text-[12px] leading-snug text-gray-700">{{ f.explanation_customer }}</p>
                            <p class="text-[12px] leading-snug text-gray-900 mt-0.5">
                                <span class="font-semibold">{{ t('Wat wij doen:', 'What we do:') }}</span>
                                {{ f.advice_customer }}
                            </p>
                        </template>
                        <p v-else class="text-[12px] leading-snug text-gray-700">
                            {{ f.advice_customer ?? f.explanation_customer }}
                        </p>
                    </div>
                </section>

                <footer class="vd-sheet-footer">
                    <span v-if="showLogo">{{ footer }}</span>
                </footer>
            </article>

            <!-- Page 2, only when something is left for it -->
            <article v-if="split < shown.length || progress || checklist.length || appendix" class="vd-sheet">
                <header
                    class="flex items-center justify-between pb-3 border-b border-gray-200 text-[11px] text-gray-500"
                >
                    <span class="font-semibold text-gray-800">{{ scan.domain }}</span>
                    <span>{{ t('Adviesbrief e-mailbeveiliging', 'Email security advice letter') }} · {{ date }}</span>
                </header>

                <section v-for="(b, bi) in shown.slice(split)" :key="b.key" class="mt-5">
                    <h2 class="font-bold tracking-tight text-lg text-gray-900">{{ split + bi + 1 }}. {{ b.label }}</h2>
                    <p v-if="!buckets[b.key].length" class="mt-1 text-[13px] text-gray-700">
                        {{ t('Geen punten.', 'No points.') }}
                    </p>
                    <div
                        v-for="f in buckets[b.key]"
                        :key="f.id"
                        :class="['mt-2 border-l-[3px] pl-3 break-inside-avoid', edge[severityMeta(f.severity).tone]]"
                    >
                        <p class="text-[13px] font-semibold text-gray-900">{{ f.title }}</p>
                        <p class="text-[12px] leading-snug text-gray-700">
                            {{ f.advice_customer ?? f.explanation_customer }}
                        </p>
                    </div>
                </section>

                <section
                    v-if="progress"
                    class="mt-6 rounded-xl border border-gray-200 bg-gray-50 p-4 break-inside-avoid"
                >
                    <h2 class="text-[11px] font-semibold uppercase tracking-[0.08em] text-gray-500">
                        {{ t('Wat er al verbeterd is', 'What has already improved') }}
                    </h2>
                    <p class="mt-1 text-[13px] text-gray-800">
                        {{ t('Score van', 'Score from') }} <strong>{{ fmt(progress.from.score) }}</strong>
                        {{ t('naar', 'to') }} <strong>{{ fmt(progress.to.score) }}</strong>
                        {{ t('sinds de eerste scan.', 'since the first scan.') }}
                    </p>
                    <ul class="mt-1 list-disc pl-4 text-[12px] text-gray-700">
                        <li v-for="(ch, i) in progress.changes.slice(-4)" :key="i">{{ ch }}</li>
                    </ul>
                </section>

                <section v-if="checklist.length" class="mt-6 break-inside-avoid">
                    <h2 class="font-bold tracking-tight text-lg text-gray-900">Checklist</h2>
                    <ul class="mt-2 grid grid-cols-2 gap-x-6 gap-y-1.5">
                        <li v-for="item in checklist" :key="item.id" class="flex gap-2 text-[12px] leading-snug">
                            <span
                                :class="[
                                    'mt-px flex h-3.5 w-3.5 shrink-0 items-center justify-center rounded-sm border text-[9px]',
                                    item.done ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-gray-400',
                                ]"
                                aria-hidden="true"
                                >{{ item.done ? '✓' : '' }}</span
                            >
                            <span :class="item.done ? 'text-gray-500' : 'text-gray-800'">{{ item.label }}</span>
                        </li>
                    </ul>
                </section>

                <section v-if="appendix" class="mt-6 break-inside-avoid">
                    <h2 class="font-bold tracking-tight text-lg text-gray-900">
                        {{ t('Technische bijlage', 'Technical appendix') }}
                    </h2>
                    <dl
                        class="mt-2 grid grid-cols-[5rem_1fr] gap-x-3 gap-y-1 font-mono text-[9.5px] leading-snug text-gray-800"
                    >
                        <dt class="font-sans font-semibold">SPF</dt>
                        <dd class="break-all">{{ c.spf.records.join(' | ') || '—' }}</dd>
                        <dt class="font-sans font-semibold">DMARC</dt>
                        <dd class="break-all">{{ c.dmarc.record ?? '—' }}</dd>
                        <dt class="font-sans font-semibold">DKIM</dt>
                        <dd class="break-all">
                            {{
                                (c.dkim.selectors ?? [])
                                    .filter((s) => s.found)
                                    .map((s) => `${s.selector} (${s.key_type} ${s.key_bits})`)
                                    .join(', ') ||
                                t(
                                    `niets gevonden (${c.dkim.tried} selectors)`,
                                    `nothing found (${c.dkim.tried} selectors)`,
                                )
                            }}
                        </dd>
                        <dt class="font-sans font-semibold">MX</dt>
                        <dd class="break-all">
                            {{ c.mx.records.map((r) => `${r.priority} ${r.host}`).join(', ') || t('geen', 'none') }}
                        </dd>
                        <dt class="font-sans font-semibold">MTA-STS</dt>
                        <dd class="break-all">{{ c.mta_sts.txt ?? c.mta_sts.error ?? '—' }}</dd>
                        <dt class="font-sans font-semibold">TLS-RPT</dt>
                        <dd class="break-all">{{ c.tls_rpt.record ?? '—' }}</dd>
                        <dt class="font-sans font-semibold">BIMI</dt>
                        <dd class="break-all">{{ c.bimi.record ?? '—' }}</dd>
                        <dt class="font-sans font-semibold">DNSSEC</dt>
                        <dd class="break-all">{{ c.dnssec.ds.join(' ') || t('uit', 'off') }}</dd>
                    </dl>
                    <template v-if="suggested.length">
                        <h3 class="mt-3 text-[11px] font-semibold uppercase tracking-[0.08em] text-gray-500">
                            {{ t('Voorgestelde records', 'Proposed records') }}
                        </h3>
                        <ul class="mt-1 space-y-1 font-mono text-[9.5px] leading-snug text-gray-800">
                            <li v-for="f in suggested" :key="f.id" class="break-all">
                                {{ f.suggested_record.host }} {{ f.suggested_record.type }} "{{
                                    f.suggested_record.value
                                }}"
                            </li>
                        </ul>
                    </template>
                </section>

                <footer class="vd-sheet-footer">
                    <span v-if="showLogo">{{ footer }}</span>
                </footer>
            </article>
        </div>
    </div>
</template>

<style>
.vd-sheet {
    display: flex;
    flex-direction: column;
    width: 210mm;
    min-height: 297mm;
    margin: 0 auto 1.5rem;
    padding: 14mm 16mm 12mm;
    background: #fff;
    color: #111827;
    border-radius: 4px;
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
    box-shadow:
        0 1px 3px rgb(15 23 42 / 0.08),
        0 12px 32px rgb(15 23 42 / 0.12);
}

.vd-sheet-footer {
    display: flex;
    justify-content: space-between;
    gap: 1rem;
    margin-top: auto;
    padding-top: 6mm;
    border-top: 1px solid #e5e7eb;
    font-size: 10px;
    color: #6b7280;
}

/* Without the logo the letter is neutral: no footnote, and the empty footer only keeps its place. */
.vd-sheet-footer:empty {
    border-top-color: transparent;
}

@media print {
    @page {
        size: A4;
        margin: 14mm 16mm 12mm;
    }

    /* Only while the report is on screen: hide the app chrome and the demo switcher. */
    :root:has(.vd-report),
    :root:has(.vd-report) :has(.vd-report) {
        background: #fff !important;
    }
    :root:has(.vd-report) nav[aria-label='Main'],
    :root:has(.vd-report) #main ~ footer,
    :root:has(.vd-report) :has(> .dot-grid),
    :root:has(.vd-report) [aria-label^='Demo'] {
        display: none !important;
    }

    /* The page margins replace the sheet padding, so a sheet that runs on keeps them on every page. */
    .vd-sheet {
        width: auto;
        margin: 0;
        padding: 0;
        border-radius: 0;
        box-shadow: none;
        min-height: 271mm;
        break-after: page;
    }

    .vd-sheet:last-child {
        break-after: auto;
    }
}
</style>
