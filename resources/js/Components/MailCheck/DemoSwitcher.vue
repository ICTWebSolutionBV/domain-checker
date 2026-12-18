<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { FileText, LayoutDashboard } from '@lucide/vue'
import { locale, t } from '@/composables/useMailCheckI18n'

// Floating control for the design review: pick a variant, a scenario and
// page or report view, and the language (from the page's mail-check locale). Every change is a normal Inertia visit, so the URL
// always says what is on screen and can be shared.
const props = defineProps({
    variant: { type: String, required: true },
    scenario: { type: String, required: true },
    view: { type: String, required: true },
    variants: { type: Array, required: true },
    scenarios: { type: Array, required: true },
})

const href = (overrides) =>
    route('mail-check.demo', {
        variant: overrides.variant ?? props.variant,
        scenario: overrides.scenario ?? props.scenario,
        view: overrides.view ?? props.view,
        lang: overrides.lang ?? locale.value,
    })

const current = computed(() => props.variants.find((v) => v.key === props.variant))

const pill = (active) =>
    active
        ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/20'
        : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800'
</script>

<template>
    <div
        class="print:hidden fixed bottom-4 inset-x-0 z-40 flex justify-center px-3 pointer-events-none"
        role="region"
        :aria-label="t('Demo: ontwerpvarianten', 'Demo: design variants')"
    >
        <div
            class="ui-card pointer-events-auto flex flex-wrap items-center justify-center gap-x-4 gap-y-2 px-3 py-2 max-w-full shadow-lg backdrop-blur-md"
        >
            <div class="flex items-center gap-1" role="group" aria-label="Variant">
                <span class="ui-section-title mr-1 hidden sm:inline">Variant</span>
                <Link
                    v-for="v in variants"
                    :key="v.key"
                    :href="href({ variant: v.key })"
                    :title="`${v.label}: ${v.description}`"
                    :aria-current="v.key === variant ? 'page' : undefined"
                    :class="[
                        'px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors',
                        pill(v.key === variant),
                    ]"
                >
                    {{ v.key.toUpperCase() }}
                </Link>
                <span class="ml-1 text-xs font-medium text-gray-700 dark:text-gray-200 hidden md:inline">
                    {{ current?.label }}
                </span>
            </div>

            <div class="flex items-center gap-1" role="group" aria-label="Scenario">
                <span class="ui-section-title mr-1 hidden sm:inline">Scenario</span>
                <Link
                    v-for="s in scenarios"
                    :key="s.key"
                    :href="href({ scenario: s.key })"
                    :title="`${s.label} (${s.domain})`"
                    :aria-current="s.key === scenario ? 'page' : undefined"
                    :class="[
                        'px-2.5 py-1.5 rounded-lg text-xs font-medium capitalize transition-colors',
                        pill(s.key === scenario),
                    ]"
                >
                    {{ s.label.split(':')[0] }}
                </Link>
            </div>

            <div class="flex items-center gap-1" role="group" :aria-label="t('Weergave', 'View')">
                <Link
                    :href="href({ view: 'pagina' })"
                    :aria-current="view === 'pagina' ? 'page' : undefined"
                    :class="[
                        'inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium transition-colors',
                        pill(view === 'pagina'),
                    ]"
                >
                    <LayoutDashboard class="w-3.5 h-3.5" />
                    {{ t('Pagina', 'Page') }}
                </Link>
                <Link
                    :href="href({ view: 'rapport' })"
                    :aria-current="view === 'rapport' ? 'page' : undefined"
                    :class="[
                        'inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium transition-colors',
                        pill(view === 'rapport'),
                    ]"
                >
                    <FileText class="w-3.5 h-3.5" />
                    {{ t('Rapport', 'Report') }}
                </Link>
            </div>

            <div class="flex items-center gap-1" role="group" :aria-label="t('Taal', 'Language')">
                <Link
                    v-for="l in ['nl', 'en']"
                    :key="l"
                    :href="href({ lang: l })"
                    :hreflang="l"
                    :aria-current="locale === l ? 'page' : undefined"
                    :class="[
                        'px-2.5 py-1.5 rounded-lg text-xs font-semibold uppercase transition-colors',
                        pill(locale === l),
                    ]"
                >
                    {{ l }}
                </Link>
            </div>
        </div>
    </div>
</template>
