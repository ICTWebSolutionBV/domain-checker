<script setup>
import { computed, ref } from 'vue'
import { ArrowRight, Contrast, KeyRound, LoaderCircle, Plus } from '@lucide/vue'
import { t } from '@/composables/useMailCheckI18n.js'

const props = defineProps({
    dkim: { type: Object, required: true },
    domain: { type: String, required: true },
})

const sourceLabel = () => ({
    mx: t('via MX-provider', 'via MX provider'),
    spf: t('via SPF-include', 'via SPF include'),
    list: t('standaardlijst', 'default list'),
    custom: t('eigen selector', 'own selector'),
})

const found = computed(() => props.dkim.selectors.filter((s) => s.found))
const notFound = computed(() => props.dkim.selectors.filter((s) => !s.found))
const showTried = ref(false)

// Demo: "look up" a custom selector. Found only if the fixture already has it.
const custom = ref('')
const checking = ref(false)
const customResults = ref([])
const customError = ref('')

function lookup() {
    const name = custom.value.trim().toLowerCase()
    customError.value = ''
    if (!/^[a-z0-9][a-z0-9._-]*$/.test(name)) {
        customError.value = t(
            'Alleen letters, cijfers, punt, streepje en underscore.',
            'Only letters, digits, dot, hyphen and underscore.',
        )
        return
    }
    checking.value = true
    setTimeout(() => {
        const hit = props.dkim.selectors.find((s) => s.selector === name && s.found)
        customResults.value.unshift({ selector: name, found: !!hit })
        checking.value = false
        custom.value = ''
    }, 800)
}
</script>

<template>
    <div class="space-y-5">
        <p v-if="!dkim.tried" class="text-sm text-gray-500 dark:text-gray-400">
            {{
                t(
                    'Niet van toepassing: dit domein mailt niet, dus er is geen handtekening nodig.',
                    'Not applicable: this domain does not send mail, so no signature is needed.',
                )
            }}
        </p>

        <template v-else>
            <p class="text-sm text-gray-600 dark:text-gray-300">
                <span class="font-semibold tabular-nums">{{ dkim.tried }}</span>
                {{ t('selectors geprobeerd,', 'selectors tried,') }}
                <span class="font-semibold tabular-nums">{{ found.length }}</span> {{ t('gevonden.', 'found.') }}
            </p>

            <!-- Found selectors -->
            <ul v-if="found.length" class="grid lg:grid-cols-2 gap-3">
                <li v-for="s in found" :key="s.selector" class="ui-panel-muted p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <KeyRound class="w-4 h-4 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                        <code class="font-mono text-sm font-semibold text-gray-900 dark:text-white">{{
                            s.selector
                        }}</code>
                        <span class="ui-chip py-0.5">{{ sourceLabel()[s.source] ?? s.source }}</span>
                        <span
                            :class="[
                                'ml-auto text-xs font-semibold px-2 py-0.5 rounded-md',
                                s.key_bits < 2048
                                    ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300'
                                    : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300',
                            ]"
                        >
                            {{ s.key_type?.toUpperCase() }} {{ s.key_bits }}-bit{{
                                s.key_bits < 2048 ? t(' · zwak', ' · weak') : ''
                            }}
                        </span>
                    </div>
                    <ol
                        class="mt-3 space-y-1 font-mono text-xs text-gray-700 dark:text-gray-300"
                        :aria-label="t('CNAME-keten', 'CNAME chain')"
                    >
                        <li v-for="(hop, i) in s.cname_chain" :key="hop" class="flex items-start gap-1.5 break-all">
                            <ArrowRight
                                v-if="i > 0"
                                class="w-3 h-3 mt-0.5 shrink-0 text-gray-400"
                                :aria-label="t('CNAME naar', 'CNAME to')"
                            />
                            <span v-else class="w-3 shrink-0" />
                            {{ hop }}
                        </li>
                    </ol>
                    <p v-if="s.testing || s.revoked" class="mt-2 flex gap-2 text-xs">
                        <span v-if="s.testing" class="ui-chip py-0.5">{{
                            t('testmodus (t=y)', 'test mode (t=y)')
                        }}</span>
                        <span v-if="s.revoked" class="ui-chip py-0.5 text-red-700 dark:text-red-300">{{
                            t('ingetrokken (lege p=)', 'revoked (empty p=)')
                        }}</span>
                    </p>
                </li>
            </ul>
            <div
                v-else
                class="rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/30 px-4 py-3 text-sm flex gap-3"
            >
                <Contrast class="w-4 h-4 mt-0.5 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
                <p class="text-amber-900 dark:text-amber-200">
                    <span class="font-semibold">{{
                        t('Niet gevonden is niet hetzelfde als ontbreekt.', 'Not found is not the same as missing.')
                    }}</span>
                    {{
                        t(
                            'DKIM kan bestaan onder een selector die we niet kennen. Vraag de selector op bij de provider of in de header van een verstuurde mail (s= in DKIM-Signature) en voeg hem hieronder toe.',
                            'DKIM may exist under a selector we do not know. Ask the provider for the selector, or look in the header of a sent mail (s= in DKIM-Signature), and add it below.',
                        )
                    }}
                </p>
            </div>

            <!-- Custom selector -->
            <form class="ui-panel-muted p-4" @submit.prevent="lookup">
                <label for="dkim-custom" class="ui-label">{{
                    t('Eigen selector toevoegen', 'Add your own selector')
                }}</label>
                <div class="flex gap-2">
                    <div class="ui-field-shell flex flex-1 items-center min-w-0">
                        <input
                            id="dkim-custom"
                            v-model="custom"
                            type="text"
                            autocomplete="off"
                            spellcheck="false"
                            :placeholder="t('bijv. s2048', 'e.g. s2048')"
                            :disabled="checking"
                            class="flex-1 min-w-0 bg-transparent px-3 py-2 text-sm font-mono outline-none text-gray-900 dark:text-white"
                        />
                        <span class="hidden sm:inline pr-3 font-mono text-xs text-gray-400 truncate"
                            >._domainkey.{{ domain }}</span
                        >
                    </div>
                    <button
                        type="submit"
                        class="ui-btn ui-btn-secondary ui-btn-sm"
                        :disabled="checking || !custom.trim()"
                    >
                        <LoaderCircle v-if="checking" class="w-3.5 h-3.5 animate-spin" aria-hidden="true" />
                        <Plus v-else class="w-3.5 h-3.5" aria-hidden="true" />
                        {{ t('Controleren', 'Check') }}
                    </button>
                </div>
                <p v-if="customError" class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ customError }}</p>
                <ul v-if="customResults.length" class="mt-3 space-y-1 text-sm" aria-live="polite">
                    <li v-for="(r, i) in customResults" :key="i" class="flex items-center gap-2">
                        <code class="font-mono text-xs">{{ r.selector }}._domainkey</code>
                        <span v-if="r.found" class="text-emerald-700 dark:text-emerald-300 font-medium"
                            >● {{ t('gevonden', 'found') }}</span
                        >
                        <span v-else class="text-amber-700 dark:text-amber-300 font-medium"
                            >◐ {{ t('niet gevonden', 'not found') }}</span
                        >
                    </li>
                </ul>
            </form>

            <!-- Tried selectors -->
            <div>
                <button
                    type="button"
                    class="ui-btn ui-btn-ghost ui-btn-sm -ml-3"
                    :aria-expanded="showTried"
                    @click="showTried = !showTried"
                >
                    {{
                        showTried
                            ? t(
                                  `Verberg de ${notFound.length} selectors zonder resultaat`,
                                  `Hide the ${notFound.length} selectors without a result`,
                              )
                            : t(
                                  `Toon de ${notFound.length} selectors zonder resultaat`,
                                  `Show the ${notFound.length} selectors without a result`,
                              )
                    }}
                </button>
                <ul v-if="showTried" class="mt-2 flex flex-wrap gap-1.5">
                    <li
                        v-for="s in notFound"
                        :key="s.selector"
                        class="font-mono text-[11px] px-1.5 py-0.5 rounded-md bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400"
                    >
                        {{ s.selector }}
                    </li>
                </ul>
            </div>
        </template>
    </div>
</template>
