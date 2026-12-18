<script setup>
import { nextTick, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { Search } from '@lucide/vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import DemoSwitcher from '@/Components/MailCheck/DemoSwitcher.vue'
import { useDemoScan } from '@/composables/useDemoScan.js'
import { setMailCheckLocale, t } from '@/composables/useMailCheckI18n.js'
import PassportHero from '@/Components/MailCheck/VariantA/PassportHero.vue'
import ProtocolStrip from '@/Components/MailCheck/VariantA/ProtocolStrip.vue'
import MailFlow from '@/Components/MailCheck/VariantA/MailFlow.vue'
import Findings from '@/Components/MailCheck/VariantA/Findings.vue'
import DetailsTabs from '@/Components/MailCheck/VariantA/DetailsTabs.vue'
import Checklist from '@/Components/MailCheck/VariantA/Checklist.vue'
import History from '@/Components/MailCheck/VariantA/History.vue'
import Report from '@/Components/MailCheck/VariantA/Report.vue'

// Variant A, "Paspoort": the spec's par. 7.1 layout as dashboard cards.
const props = defineProps({
    scan: { type: Object, required: true },
    history: { type: Array, required: true },
    variant: { type: String, required: true },
    scenario: { type: String, required: true },
    view: { type: String, required: true },
    variants: { type: Array, required: true },
    scenarios: { type: Array, required: true },
    lang: { type: String, default: 'en' },
})

setMailCheckLocale(props.lang)
watch(() => props.lang, setMailCheckLocale)

const { state, progress, isScanning, rescan } = useDemoScan(() => props.scan, {
    autoStart: props.view !== 'rapport',
})

const activeTab = ref('spf')
function jumpTo(key) {
    activeTab.value = key
    nextTick(() => document.getElementById('details')?.scrollIntoView({ behavior: 'smooth', block: 'start' }))
}

const domainInput = ref(props.scan.domain)
const href = (extra) =>
    route('mail-check.demo', { variant: props.variant, scenario: props.scenario, lang: props.lang, ...extra })
const reportHref = (withAppendix) => href({ view: 'rapport', ...(withAppendix ? { bijlage: 1 } : {}) })
</script>

<template>
    <AppLayout>
        <Head :title="`${t('Mailpaspoort', 'Mail passport')} ${scan.domain}`" />

        <div v-if="view === 'rapport'" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 pb-28">
            <Report :scan="scan" :page-href="href({ view: 'pagina' })" />
        </div>

        <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 pb-32 space-y-6">
            <!-- Domain input, like the other checkers -->
            <form class="flex gap-2 max-w-xl" role="search" @submit.prevent="rescan">
                <label for="mail-domain" class="sr-only">{{ t('Domein', 'Domain') }}</label>
                <div class="relative flex-1">
                    <Search
                        class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none"
                        aria-hidden="true"
                    />
                    <input
                        id="mail-domain"
                        v-model="domainInput"
                        type="text"
                        autocomplete="off"
                        spellcheck="false"
                        class="ui-input pl-10 shadow-card"
                        :placeholder="t('voorbeeld.nl', 'example.com')"
                    />
                </div>
                <button type="submit" class="ui-btn ui-btn-primary" :disabled="isScanning">
                    {{ t('Mail checken', 'Check mail') }}
                </button>
            </form>

            <PassportHero
                :scan="scan"
                :history="history"
                :scanning="isScanning"
                :progress="progress"
                :report-href="reportHref"
                @rescan="rescan"
            />

            <ProtocolStrip :scan="scan" :state="state" @select="jumpTo" />

            <MailFlow :scan="scan" :state="state" />

            <Findings :scan="scan" :state="state" @select="jumpTo" />

            <div id="details" class="scroll-mt-20">
                <DetailsTabs v-model:active="activeTab" :scan="scan" :state="state" @rescan="rescan" />
            </div>

            <div class="grid lg:grid-cols-2 gap-6 items-start">
                <Checklist :items="scan.checklist" />
                <History :history="history" />
            </div>
        </div>

        <DemoSwitcher
            :variant="variant"
            :scenario="scenario"
            :view="view"
            :variants="variants"
            :scenarios="scenarios"
        />
    </AppLayout>
</template>
