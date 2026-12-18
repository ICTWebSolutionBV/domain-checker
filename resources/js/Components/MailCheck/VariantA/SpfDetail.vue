<script setup>
import { computed, ref } from 'vue'
import { t } from '@/composables/useMailCheckI18n.js'
import CopyBlock from './CopyBlock.vue'
import SpfNode from './SpfNode.vue'

const props = defineProps({
    spf: { type: Object, required: true },
})

const expandAll = ref(false)
const share = computed(() => Math.min(1, props.spf.lookups / props.spf.lookup_limit))
const barTone = computed(() =>
    props.spf.lookups > props.spf.lookup_limit
        ? 'bg-red-500'
        : props.spf.lookups >= 8
          ? 'bg-amber-500'
          : 'bg-emerald-500',
)

const allMeaning = () => ({
    '-all': t(
        'Alles wat niet in de lijst staat, wordt geweigerd. Zo hoort het.',
        'Anything that is not on the list is rejected. As it should be.',
    ),
    '~all': t(
        'Alles wat niet in de lijst staat, wordt als verdacht gemarkeerd (softfail).',
        'Anything that is not on the list is marked as suspicious (softfail).',
    ),
    '?all': t(
        'Neutraal: ontvangers krijgen geen advies over onbekende afzenders.',
        'Neutral: receivers get no advice about unknown senders.',
    ),
    '+all': t('Iedereen mag mailen namens dit domein. Gevaarlijk.', 'Anyone may send mail for this domain. Dangerous.'),
})
</script>

<template>
    <div class="space-y-5">
        <div class="space-y-2">
            <CopyBlock
                v-for="(r, i) in spf.records"
                :key="i"
                :label="
                    spf.records.length > 1
                        ? t(`Record ${i + 1} van ${spf.records.length}`, `Record ${i + 1} of ${spf.records.length}`)
                        : t('Record', 'Record')
                "
                host="@"
                type="TXT"
                :value="r"
            />
            <p v-if="spf.records.length > 1" class="text-sm text-red-700 dark:text-red-300">
                {{
                    t(
                        'Er mag maar één v=spf1-record zijn. Met twee negeren ontvangers SPF helemaal (permerror).',
                        'There may be only one v=spf1 record. With two, receivers ignore SPF altogether (permerror).',
                    )
                }}
            </p>
        </div>

        <dl class="grid sm:grid-cols-3 gap-3 text-sm">
            <div class="ui-panel-muted px-4 py-3">
                <dt class="ui-section-title">{{ t('Lookups', 'Lookups') }}</dt>
                <dd class="mt-1">
                    <span class="font-bold tracking-tight text-2xl text-gray-900 dark:text-white tabular-nums">{{
                        spf.lookups
                    }}</span>
                    <span class="text-gray-500 dark:text-gray-400"> / {{ spf.lookup_limit }}</span>
                    <div
                        class="mt-2 h-2 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden"
                        role="progressbar"
                        :aria-valuenow="spf.lookups"
                        aria-valuemin="0"
                        :aria-valuemax="spf.lookup_limit"
                        :aria-label="t('DNS-lookups', 'DNS lookups')"
                    >
                        <div :class="['h-full rounded-full', barTone]" :style="{ width: `${share * 100}%` }" />
                    </div>
                </dd>
            </div>
            <div class="ui-panel-muted px-4 py-3">
                <dt class="ui-section-title">{{ t('Void lookups', 'Void lookups') }}</dt>
                <dd class="mt-1">
                    <span class="font-bold tracking-tight text-2xl text-gray-900 dark:text-white tabular-nums">{{
                        spf.void_lookups
                    }}</span>
                    <span class="text-gray-500 dark:text-gray-400"> / 2</span>
                    <p class="ui-help mt-1">
                        {{
                            t(
                                'Includes die niets opleveren. Meer dan 2 is ongeldig.',
                                'Includes that return nothing. More than 2 is invalid.',
                            )
                        }}
                    </p>
                </dd>
            </div>
            <div class="ui-panel-muted px-4 py-3">
                <dt class="ui-section-title">{{ t('Eindigt op', 'Ends with') }}</dt>
                <dd class="mt-1">
                    <code class="font-mono font-semibold text-2xl text-gray-900 dark:text-white">{{
                        spf.all ?? '—'
                    }}</code>
                    <p class="ui-help mt-1">
                        {{ allMeaning()[spf.all] ?? t('Geen geldig all-mechanisme.', 'No valid all mechanism.') }}
                    </p>
                </dd>
            </div>
        </dl>

        <div>
            <div class="flex items-center justify-between mb-1">
                <h4 class="ui-section-title">{{ t('Lookup-boom', 'Lookup tree') }}</h4>
                <button
                    v-if="spf.tree.some((n) => n.children.length)"
                    type="button"
                    class="ui-btn ui-btn-ghost ui-btn-sm py-1"
                    @click="expandAll = !expandAll"
                >
                    {{ expandAll ? t('Alles inklappen', 'Collapse all') : t('Alles uitklappen', 'Expand all') }}
                </button>
            </div>
            <ul v-if="spf.tree.length" class="divide-y divide-hairline">
                <SpfNode
                    v-for="node in spf.tree"
                    :key="node.term + (node.record ?? '')"
                    :node="node"
                    :expand-all="expandAll"
                />
            </ul>
            <p v-else class="text-sm text-gray-500 dark:text-gray-400">
                {{
                    t(
                        'Geen includes: dit record staat niemand toe om te mailen.',
                        'No includes: this record does not allow anyone to send mail.',
                    )
                }}
            </p>
        </div>
    </div>
</template>
