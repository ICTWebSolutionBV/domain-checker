<script setup>
import { ref, watch } from 'vue'
import { ChevronRight } from '@lucide/vue'
import { serviceFor } from '@/composables/useMailCheckMeta.js'
import { t } from '@/composables/useMailCheckI18n.js'
import ServiceMark from './ServiceMark.vue'

defineOptions({ name: 'SpfNode' })

const props = defineProps({
    node: { type: Object, required: true },
    expandAll: { type: Boolean, default: false },
})

const open = ref(props.expandAll)
watch(
    () => props.expandAll,
    (v) => (open.value = v),
)
const hasChildren = props.node.children?.length > 0
</script>

<template>
    <li>
        <div class="flex items-center gap-2 py-1.5 text-sm">
            <button
                v-if="hasChildren"
                type="button"
                class="ui-icon-btn p-0.5 -ml-0.5"
                :aria-expanded="open"
                :aria-label="`${node.term} ${open ? t('inklappen', 'collapse') : t('uitklappen', 'expand')}`"
                @click="open = !open"
            >
                <ChevronRight
                    :class="['w-3.5 h-3.5 transition-transform', open ? 'rotate-90' : '']"
                    aria-hidden="true"
                />
            </button>
            <span v-else class="w-[18px] shrink-0" aria-hidden="true" />
            <code class="font-mono text-xs text-gray-800 dark:text-gray-100 break-all">{{ node.term }}</code>
            <span
                v-if="node.record"
                class="text-[10px] font-semibold uppercase tracking-wide px-1.5 rounded bg-red-100 text-red-700 dark:bg-red-950/50 dark:text-red-300"
                >{{ t('record', 'record') }} {{ node.record }}</span
            >
            <span class="hidden sm:inline-flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                <ServiceMark :service-key="node.service_key" small />
                {{ node.service_key ? serviceFor(node.service_key).name : t('onbekend', 'unknown') }}
            </span>
            <span class="ml-auto shrink-0 text-xs tabular-nums text-gray-600 dark:text-gray-300 whitespace-nowrap"
                >→ {{ node.lookups }} {{ node.lookups === 1 ? 'lookup' : 'lookups' }}</span
            >
        </div>
        <ul v-if="hasChildren && open" class="ml-2.5 pl-4 border-l border-hairline">
            <SpfNode v-for="child in node.children" :key="child.term" :node="child" :expand-all="expandAll" />
        </ul>
    </li>
</template>
