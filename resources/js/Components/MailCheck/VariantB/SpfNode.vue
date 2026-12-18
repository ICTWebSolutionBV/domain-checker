<script setup>
import { serviceFor } from '@/composables/useMailCheckMeta'

// One term of the SPF lookup tree; terms with children fold open and closed.
defineProps({
    node: { type: Object, required: true },
})
</script>

<template>
    <li>
        <details v-if="node.children?.length" open class="group">
            <summary
                class="flex items-center gap-2 py-1.5 cursor-pointer list-none [&::-webkit-details-marker]:hidden rounded-md hover:bg-gray-50 dark:hover:bg-gray-800/50"
            >
                <span class="w-3 text-gray-400 transition-transform group-open:rotate-90" aria-hidden="true">▸</span>
                <code class="font-mono text-xs text-gray-900 dark:text-gray-100 break-all">{{ node.term }}</code>
                <span
                    :class="[
                        'ui-chip py-0 px-1.5 text-[10px] shrink-0',
                        !node.service_key && 'border-dashed text-gray-500',
                    ]"
                    >{{ node.service_key ? serviceFor(node.service_key).name : '?' }}</span
                >
                <span class="ml-auto text-xs tabular-nums text-gray-500 shrink-0"
                    >{{ node.lookups }} lookup{{ node.lookups === 1 ? '' : 's' }}</span
                >
            </summary>
            <ul class="ml-[7px] pl-4 border-l border-hairline">
                <SpfNode v-for="child in node.children" :key="child.term" :node="child" />
            </ul>
        </details>
        <div v-else class="flex items-center gap-2 py-1.5">
            <span class="w-3" aria-hidden="true" />
            <code class="font-mono text-xs text-gray-900 dark:text-gray-100 break-all">{{ node.term }}</code>
            <span v-if="node.service_key" class="ui-chip py-0 px-1.5 text-[10px] shrink-0">{{
                serviceFor(node.service_key).name
            }}</span>
            <span class="ml-auto text-xs tabular-nums text-gray-500 shrink-0"
                >{{ node.lookups }} lookup{{ node.lookups === 1 ? '' : 's' }}</span
            >
        </div>
    </li>
</template>
