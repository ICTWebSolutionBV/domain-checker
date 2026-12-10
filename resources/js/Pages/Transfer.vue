<script setup>
import { ref, computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import FormField from '@/Components/FormField.vue'
import {
    ArrowRightLeft,
    Plus,
    Trash2,
    ChevronDown,
    ChevronUp,
    Copy,
    Check,
    X,
    UserCircle,
    Building2,
    Globe,
    Info,
    Pencil,
} from '@lucide/vue'

// ── Helpers ──────────────────────────────────────────────────────────────
function blankBlock(label) {
    return {
        label,
        open: true,
        domainInput: '',
        domains: [],
        existingAccount: '',
        companyName: '',
        firstName: '',
        lastName: '',
        street: '',
        houseNumber: '',
        postalCode: '',
        city: '',
        country: '',
        phone: '',
        email: '',
        kvk: '',
        vatId: '',
        // Keyed by domain, so each domain in the group carries its own code
        authCodes: {},
        notes: '',
    }
}

const DOMAIN_RE = /^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i

function normalizeDomain(raw) {
    let v = String(raw || '')
        .trim()
        .toLowerCase()
    v = v
        .replace(/^https?:\/\//, '')
        .replace(/^www\./, '')
        .replace(/\/.*$/, '')
    return v
}

// ── State ────────────────────────────────────────────────────────────────
const showHelp = ref(false)
const blocks = ref([blankBlock('')])
const requesterName = ref('')
const requesterEmail = ref('')
const requesterNote = ref('')
const copied = ref(false)
const copyError = ref('')

const totalDomains = computed(() => blocks.value.reduce((n, b) => n + b.domains.length, 0))

// ── Block / domain management ────────────────────────────────────────────
function addBlock() {
    blocks.value.forEach((b) => (b.open = false))
    blocks.value.push(blankBlock(''))
}

function removeBlock(i) {
    if (blocks.value.length === 1) {
        blocks.value[0] = blankBlock('')
        return
    }
    blocks.value.splice(i, 1)
}

function toggleBlock(i) {
    blocks.value[i].open = !blocks.value[i].open
}

function commitDomains(block) {
    const raw = (block.domainInput || '').split(/[\s,;]+/)
    const seen = new Set(block.domains)
    let added = 0
    for (const r of raw) {
        const d = normalizeDomain(r)
        if (!d) continue
        if (!DOMAIN_RE.test(d)) continue
        if (seen.has(d)) continue
        block.domains.push(d)
        seen.add(d)
        added++
    }
    block.domainInput = ''
    return added
}

function onDomainKeydown(block, e) {
    if (e.key === 'Enter' || e.key === ',' || e.key === ';' || e.key === ' ') {
        if (block.domainInput.trim()) {
            e.preventDefault()
            commitDomains(block)
        }
    } else if (e.key === 'Backspace' && !block.domainInput && block.domains.length) {
        block.domains.pop()
    }
}

function onDomainPaste(block) {
    setTimeout(() => commitDomains(block), 0)
}

function removeDomain(block, idx) {
    block.domains.splice(idx, 1)
}

// ── Clipboard summary ────────────────────────────────────────────────────
function blockSummary(block, idx) {
    const lines = []
    const title = (block.label && block.label.trim()) || `Group ${idx + 1}`
    lines.push(`── ${title} — ${block.domains.length} domain(s) ──`)

    if (block.domains.length) {
        lines.push('Domains:')
        const pad = Math.max(...block.domains.map((d) => d.length))
        block.domains.forEach((d) => {
            const code = (block.authCodes[d] || '').trim()
            lines.push(code ? `  • ${d.padEnd(pad)}  EPP: ${code}` : `  • ${d}`)
        })
    } else {
        lines.push('Domains: (none)')
    }

    if (block.existingAccount && block.existingAccount.trim()) {
        lines.push('')
        lines.push(`Existing account: ${block.existingAccount.trim()}`)
    }

    const reg = [
        ['Company', block.companyName],
        ['Name', [block.firstName, block.lastName].filter(Boolean).join(' ')],
        ['Address', [block.street, block.houseNumber].filter(Boolean).join(' ')],
        ['Postal code', block.postalCode],
        ['City', block.city],
        ['Country', block.country],
        ['Phone', block.phone],
        ['Email', block.email],
        ['KVK', block.kvk],
        ['VAT ID', block.vatId],
    ].filter(([, v]) => v && String(v).trim())

    if (reg.length) {
        lines.push('')
        lines.push('Registrant:')
        const pad = Math.max(...reg.map(([k]) => k.length))
        reg.forEach(([k, v]) => lines.push(`  ${k.padEnd(pad)} : ${String(v).trim()}`))
    }

    if (block.notes && block.notes.trim()) {
        lines.push('')
        lines.push('Notes:')
        block.notes
            .trim()
            .split(/\n/)
            .forEach((l) => lines.push(`  ${l}`))
    }

    return lines.join('\n')
}

function buildClipboardText() {
    const lines = []
    lines.push('Domain transfer request')
    lines.push('═══════════════════════')
    if (requesterName.value.trim() || requesterEmail.value.trim()) {
        lines.push('')
        if (requesterName.value.trim()) lines.push(`Requester:  ${requesterName.value.trim()}`)
        if (requesterEmail.value.trim()) lines.push(`Reply to:   ${requesterEmail.value.trim()}`)
    }
    if (requesterNote.value.trim()) {
        lines.push('')
        lines.push('Message:')
        requesterNote.value
            .trim()
            .split(/\n/)
            .forEach((l) => lines.push(`  ${l}`))
    }
    lines.push('')
    lines.push(`Total: ${totalDomains.value} domain(s) across ${blocks.value.length} group(s)`)
    blocks.value.forEach((b, i) => {
        lines.push('')
        lines.push(blockSummary(b, i))
    })
    return lines.join('\n')
}

async function copyAll() {
    copyError.value = ''
    // Auto-commit anything still typed but not chipped
    blocks.value.forEach(commitDomains)

    if (totalDomains.value === 0) {
        copyError.value = 'Add at least one domain before copying.'
        return
    }

    try {
        await navigator.clipboard.writeText(buildClipboardText())
        copied.value = true
        setTimeout(() => {
            copied.value = false
        }, 2200)
    } catch {
        copyError.value = 'Could not access the clipboard. Select the preview text below and copy manually.'
    }
}

const previewText = computed(() => buildClipboardText())
const showPreview = ref(false)
</script>

<template>
    <AppLayout>
        <Head title="Transfer domains" />

        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 pt-10 sm:pt-12 pb-20">
            <!-- Hero -->
            <div class="text-center mb-8 sm:mb-10">
                <div
                    class="inline-flex items-center justify-center w-12 h-12 bg-indigo-100 dark:bg-indigo-900/40 rounded-2xl mb-4"
                >
                    <ArrowRightLeft class="w-6 h-6 text-indigo-600 dark:text-indigo-400" />
                </div>
                <h1 class="text-3xl sm:text-4xl font-bold text-gray-900 dark:text-white tracking-tight mb-3">
                    Transfer domains to us
                </h1>
                <p class="text-sm text-gray-600 dark:text-gray-400 max-w-2xl mx-auto leading-relaxed mb-5">
                    Add the domains you want to transfer, fill in the owner details once per group, and copy everything
                    to your clipboard in one click.
                </p>
                <!-- How it works toggle -->
                <button
                    @click="showHelp = !showHelp"
                    class="ui-btn font-semibold"
                    :class="showHelp ? 'ui-btn-help-on' : 'ui-btn-help'"
                    :aria-expanded="showHelp"
                >
                    <Info class="w-4 h-4 shrink-0" />
                    {{ showHelp ? 'Hide instructions' : 'How does this work?' }}
                    <ChevronUp v-if="showHelp" class="w-4 h-4 shrink-0" />
                    <ChevronDown v-else class="w-4 h-4 shrink-0" />
                    <span v-if="!showHelp" class="ui-attention-dot ring-canvas" aria-hidden="true"></span>
                </button>

                <!-- Collapsible instructions -->
                <Transition
                    enter-active-class="transition-all duration-200 ease-out overflow-hidden"
                    enter-from-class="max-h-0 opacity-0"
                    enter-to-class="max-h-96 opacity-100"
                    leave-active-class="transition-all duration-150 ease-in overflow-hidden"
                    leave-from-class="max-h-96 opacity-100"
                    leave-to-class="max-h-0 opacity-0"
                >
                    <div v-if="showHelp" class="mt-5 text-left max-w-xl mx-auto ui-accent-panel rounded-2xl px-5 py-4">
                        <p class="ui-section-title text-indigo-700 dark:text-indigo-400 mb-3">
                            How to transfer domains
                        </p>
                        <ol class="space-y-2.5">
                            <li
                                class="flex items-start gap-2.5 text-xs text-indigo-900/90 dark:text-indigo-300 leading-relaxed"
                            >
                                <span
                                    class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-indigo-200 dark:bg-indigo-800 text-indigo-800 dark:text-indigo-300 font-semibold shrink-0 mt-0.5"
                                    >1</span
                                >
                                <span>Add the domain names you want to transfer to the list below.</span>
                            </li>
                            <li
                                class="flex items-start gap-2.5 text-xs text-indigo-900/90 dark:text-indigo-300 leading-relaxed"
                            >
                                <span
                                    class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-indigo-200 dark:bg-indigo-800 text-indigo-800 dark:text-indigo-300 font-semibold shrink-0 mt-0.5"
                                    >2</span
                                >
                                <span
                                    >Fill in the current owner's details. Use separate groups if different domains have
                                    different owners.</span
                                >
                            </li>
                            <li
                                class="flex items-start gap-2.5 text-xs text-indigo-900/90 dark:text-indigo-300 leading-relaxed"
                            >
                                <span
                                    class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-indigo-200 dark:bg-indigo-800 text-indigo-800 dark:text-indigo-300 font-semibold shrink-0 mt-0.5"
                                    >3</span
                                >
                                <span
                                    >Click <strong class="font-semibold">Fill in details and request</strong> —
                                    everything is copied to your clipboard.</span
                                >
                            </li>
                            <li
                                class="flex items-start gap-2.5 text-xs text-indigo-900/90 dark:text-indigo-300 leading-relaxed"
                            >
                                <span
                                    class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-indigo-200 dark:bg-indigo-800 text-indigo-800 dark:text-indigo-300 font-semibold shrink-0 mt-0.5"
                                    >4</span
                                >
                                <span
                                    >Paste it into an email, WhatsApp, or chat message and send it to your provider to
                                    start the transfer.</span
                                >
                            </li>
                        </ol>
                    </div>
                </Transition>
            </div>

            <!-- Requester card -->
            <div class="ui-card mb-5 overflow-hidden">
                <div class="ui-card-header flex items-center gap-2 px-5 py-3.5">
                    <UserCircle class="w-4 h-4 text-indigo-500 shrink-0" />
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Your details</h2>
                    <span class="text-xs text-gray-500 dark:text-gray-400 truncate"
                        >(optional — included at the top of the copied request)</span
                    >
                </div>
                <div class="p-5">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="Your name" v-slot="field">
                            <input
                                v-bind="field"
                                v-model="requesterName"
                                type="text"
                                autocomplete="name"
                                placeholder="John Doe"
                                class="ui-input"
                            />
                        </FormField>
                        <FormField label="Reply-to email" v-slot="field">
                            <input
                                v-bind="field"
                                v-model="requesterEmail"
                                type="email"
                                autocomplete="email"
                                placeholder="john@example.com"
                                class="ui-input"
                            />
                        </FormField>
                    </div>
                    <FormField label="Message" hint="(optional)" class="mt-4" v-slot="field">
                        <textarea
                            v-bind="field"
                            v-model="requesterNote"
                            rows="2"
                            placeholder="Anything we should know about these transfers — e.g. preferred go-live date."
                            class="ui-input resize-y"
                        ></textarea>
                    </FormField>
                </div>
            </div>

            <!-- Repeater of blocks -->
            <div class="space-y-4">
                <div v-for="(block, i) in blocks" :key="i" class="ui-card overflow-hidden">
                    <!-- Header bar -->
                    <div class="ui-card-header flex items-center justify-between gap-3 px-4 sm:px-5 py-3">
                        <div class="flex items-center gap-2.5 flex-1 min-w-0">
                            <span
                                class="inline-flex items-center justify-center w-6 h-6 rounded-md bg-indigo-100 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-400 text-xs font-semibold shrink-0"
                            >
                                {{ i + 1 }}
                            </span>

                            <!-- Editable label — looks like a real input so it's obvious you can rename it -->
                            <label
                                class="group flex items-center gap-1.5 flex-1 min-w-0 px-2 py-1 -my-1 rounded-lg border border-dashed border-gray-300 dark:border-gray-700 bg-surface/60 dark:bg-transparent hover:border-indigo-400 dark:hover:border-indigo-500 hover:bg-indigo-50/60 dark:hover:bg-indigo-950/20 focus-within:border-indigo-500 focus-within:border-solid focus-within:bg-surface dark:focus-within:bg-gray-900 transition-colors cursor-text"
                                :title="'Click to rename this group'"
                            >
                                <Pencil
                                    class="w-3 h-3 text-gray-400 group-hover:text-indigo-500 group-focus-within:text-indigo-500 shrink-0"
                                    aria-hidden="true"
                                />
                                <span class="sr-only">Name of group {{ i + 1 }}</span>
                                <input
                                    v-model="block.label"
                                    type="text"
                                    class="bg-transparent text-sm font-medium text-gray-900 dark:text-white placeholder:text-gray-500 dark:placeholder:text-gray-500 border-0 p-0 truncate min-w-0 flex-1"
                                    :placeholder="`Name this group (e.g. “${i === 0 ? 'My company domains' : 'Client X domains'}”)`"
                                    maxlength="60"
                                />
                            </label>

                            <span
                                class="text-xs font-medium text-gray-500 dark:text-gray-400 shrink-0 hidden sm:inline ml-1 mr-2"
                            >
                                {{ block.domains.length }} domain{{ block.domains.length === 1 ? '' : 's' }}
                            </span>
                        </div>

                        <div class="flex items-center gap-1 shrink-0">
                            <button
                                @click="removeBlock(i)"
                                type="button"
                                class="ui-icon-btn-danger"
                                :title="blocks.length === 1 ? 'Clear this group' : 'Remove this group'"
                            >
                                <Trash2 class="w-4 h-4" />
                            </button>
                            <button
                                @click="toggleBlock(i)"
                                type="button"
                                class="ui-icon-btn"
                                :title="block.open ? 'Collapse' : 'Expand'"
                            >
                                <component :is="block.open ? ChevronUp : ChevronDown" class="w-4 h-4" />
                            </button>
                        </div>
                    </div>

                    <!-- Body -->
                    <div v-show="block.open" class="px-4 sm:px-5 py-5 space-y-6">
                        <!-- Domains chip input -->
                        <div>
                            <div class="flex items-center gap-2 mb-2.5">
                                <Globe
                                    class="w-3.5 h-3.5 text-gray-500 dark:text-gray-400 shrink-0"
                                    aria-hidden="true"
                                />
                                <label :for="`transfer-domains-${i}`" class="ui-section-title"
                                    >Domains in this group</label
                                >
                                <div class="h-px flex-1 bg-hairline" />
                            </div>
                            <div class="ui-field-shell flex flex-wrap items-center gap-2 px-2.5 py-2">
                                <span v-for="(d, di) in block.domains" :key="di" class="ui-chip">
                                    {{ d }}
                                    <button
                                        type="button"
                                        @click="removeDomain(block, di)"
                                        class="ml-0.5 -mr-0.5 p-0.5 rounded text-gray-500 hover:text-red-600 dark:hover:text-red-400 transition-colors"
                                        :title="`Remove ${d}`"
                                    >
                                        <X class="w-3 h-3" />
                                    </button>
                                </span>
                                <input
                                    :id="`transfer-domains-${i}`"
                                    v-model="block.domainInput"
                                    @keydown="onDomainKeydown(block, $event)"
                                    @paste="onDomainPaste(block)"
                                    @blur="commitDomains(block)"
                                    type="text"
                                    :aria-describedby="`transfer-domains-${i}-help`"
                                    :placeholder="block.domains.length ? 'Add another…' : 'example.com, another.nl …'"
                                    class="flex-1 min-w-[180px] bg-transparent border-0 text-sm text-gray-900 dark:text-white placeholder:text-gray-400 dark:placeholder:text-gray-500 px-1 py-1"
                                />
                            </div>
                            <p :id="`transfer-domains-${i}-help`" class="mt-2 ui-help flex items-center gap-1.5">
                                <Info class="w-3 h-3 shrink-0" aria-hidden="true" />
                                Press Enter, comma, or space to add. Paste a list to add many at once.
                            </p>
                        </div>

                        <!-- Existing account -->
                        <div class="ui-accent-panel p-3.5 sm:p-4">
                            <label :for="`transfer-account-${i}`" class="block ui-accent-title mb-0.5"
                                >Existing account
                                <span class="font-normal text-indigo-600/70 dark:text-indigo-500"
                                    >(optional)</span
                                ></label
                            >
                            <p :id="`transfer-account-${i}-help`" class="ui-accent-help mb-3">
                                Already a customer? Enter the contact name or company so we know which account the
                                domains in this group should land under.
                            </p>
                            <div class="relative">
                                <UserCircle
                                    class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-indigo-500 dark:text-indigo-400 pointer-events-none"
                                    aria-hidden="true"
                                />
                                <input
                                    :id="`transfer-account-${i}`"
                                    :aria-describedby="`transfer-account-${i}-help`"
                                    v-model="block.existingAccount"
                                    type="text"
                                    placeholder="e.g. John Doe or Example Company"
                                    class="ui-input ui-input-accent pl-9"
                                />
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <div class="h-px flex-1 bg-hairline" />
                            <span class="ui-section-title shrink-0">or — new registrant</span>
                            <div class="h-px flex-1 bg-hairline" />
                        </div>

                        <!-- New registrant fields -->
                        <div class="space-y-4">
                            <FormField label="Company name" hint="(optional)" v-slot="field">
                                <div class="relative">
                                    <Building2
                                        class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none"
                                        aria-hidden="true"
                                    />
                                    <input
                                        v-bind="field"
                                        v-model="block.companyName"
                                        type="text"
                                        autocomplete="organization"
                                        placeholder="Example Company"
                                        class="ui-input pl-9"
                                    />
                                </div>
                            </FormField>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <FormField label="First name" v-slot="field">
                                    <input
                                        v-bind="field"
                                        v-model="block.firstName"
                                        type="text"
                                        autocomplete="given-name"
                                        placeholder="John"
                                        class="ui-input"
                                    />
                                </FormField>
                                <FormField label="Last name" v-slot="field">
                                    <input
                                        v-bind="field"
                                        v-model="block.lastName"
                                        type="text"
                                        autocomplete="family-name"
                                        placeholder="Doe"
                                        class="ui-input"
                                    />
                                </FormField>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
                                <FormField label="Street" class="sm:col-span-2" v-slot="field">
                                    <input
                                        v-bind="field"
                                        v-model="block.street"
                                        type="text"
                                        autocomplete="address-line1"
                                        placeholder="Kerkstraat"
                                        class="ui-input"
                                    />
                                </FormField>
                                <FormField label="House no." v-slot="field">
                                    <input
                                        v-bind="field"
                                        v-model="block.houseNumber"
                                        type="text"
                                        autocomplete="address-line2"
                                        placeholder="42A"
                                        class="ui-input"
                                    />
                                </FormField>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
                                <FormField label="Postal code" v-slot="field">
                                    <input
                                        v-bind="field"
                                        v-model="block.postalCode"
                                        type="text"
                                        autocomplete="postal-code"
                                        placeholder="1234 AB"
                                        class="ui-input"
                                    />
                                </FormField>
                                <FormField label="City" v-slot="field">
                                    <input
                                        v-bind="field"
                                        v-model="block.city"
                                        type="text"
                                        autocomplete="address-level2"
                                        placeholder="Amsterdam"
                                        class="ui-input"
                                    />
                                </FormField>
                                <FormField label="Country" v-slot="field">
                                    <input
                                        v-bind="field"
                                        v-model="block.country"
                                        type="text"
                                        autocomplete="country-name"
                                        placeholder="Netherlands"
                                        class="ui-input"
                                    />
                                </FormField>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <FormField label="Phone" v-slot="field">
                                    <input
                                        v-bind="field"
                                        v-model="block.phone"
                                        type="tel"
                                        autocomplete="tel"
                                        placeholder="+31 6 12345678"
                                        class="ui-input"
                                    />
                                </FormField>
                                <FormField label="Email" v-slot="field">
                                    <input
                                        v-bind="field"
                                        v-model="block.email"
                                        type="email"
                                        autocomplete="email"
                                        placeholder="john@example.com"
                                        class="ui-input"
                                    />
                                </FormField>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <FormField label="KVK" hint="(optional)" v-slot="field">
                                    <input
                                        v-bind="field"
                                        v-model="block.kvk"
                                        type="text"
                                        placeholder="12345678"
                                        class="ui-input"
                                    />
                                </FormField>
                                <FormField label="VAT ID" hint="(optional)" v-slot="field">
                                    <input
                                        v-bind="field"
                                        v-model="block.vatId"
                                        type="text"
                                        placeholder="NL123456789B01"
                                        class="ui-input"
                                    />
                                </FormField>
                            </div>

                            <fieldset>
                                <legend class="ui-label">
                                    Auth / EPP codes
                                    <span class="ui-label-hint">(optional — one per domain)</span>
                                </legend>
                                <p v-if="!block.domains.length" class="ui-help">
                                    Add domains above to enter the code for each one here.
                                </p>
                                <div v-else class="space-y-2">
                                    <div
                                        v-for="d in block.domains"
                                        :key="d"
                                        class="grid grid-cols-1 sm:grid-cols-[minmax(0,14rem)_1fr] sm:items-center gap-1 sm:gap-3"
                                    >
                                        <label
                                            :for="`transfer-epp-${i}-${d}`"
                                            class="text-sm font-mono text-gray-700 dark:text-gray-300 truncate"
                                            :title="d"
                                            >{{ d }}</label
                                        >
                                        <input
                                            :id="`transfer-epp-${i}-${d}`"
                                            v-model="block.authCodes[d]"
                                            type="text"
                                            autocomplete="off"
                                            spellcheck="false"
                                            placeholder="EPP code from current registrar"
                                            class="ui-input font-mono"
                                        />
                                    </div>
                                </div>
                            </fieldset>

                            <FormField label="Notes" hint="(optional)" v-slot="field">
                                <textarea
                                    v-bind="field"
                                    v-model="block.notes"
                                    rows="2"
                                    placeholder="Anything specific to the domains in this group."
                                    class="ui-input resize-y"
                                ></textarea>
                            </FormField>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Add block -->
            <div class="mt-4 flex justify-center">
                <button
                    @click="addBlock"
                    type="button"
                    class="ui-btn ui-btn-accent"
                    title="Add another group of domains with different owner details"
                >
                    <Plus class="w-4 h-4" />
                    Add domains for another owner
                </button>
            </div>

            <!-- Submit bar -->
            <div
                class="mt-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-gradient-to-r from-indigo-50 to-purple-50 dark:from-indigo-950/30 dark:to-purple-950/30 border border-indigo-200 dark:border-indigo-900 rounded-2xl shadow-card px-5 py-4"
            >
                <div class="text-sm text-gray-700 dark:text-gray-300">
                    <span class="font-semibold text-gray-900 dark:text-white">{{ totalDomains }}</span>
                    domain{{ totalDomains === 1 ? '' : 's' }} across
                    <span class="font-semibold text-gray-900 dark:text-white">{{ blocks.length }}</span>
                    group{{ blocks.length === 1 ? '' : 's' }} ready to copy.
                </div>
                <div class="flex flex-col sm:flex-row sm:items-center gap-2 w-full sm:w-auto">
                    <button
                        @click="showPreview = !showPreview"
                        type="button"
                        class="ui-btn ui-btn-ghost font-medium w-full sm:w-auto"
                    >
                        {{ showPreview ? 'Hide preview' : 'Show preview' }}
                    </button>
                    <button
                        @click="copyAll"
                        type="button"
                        class="ui-btn w-full sm:w-auto"
                        :class="copied ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'ui-btn-primary'"
                    >
                        <Check v-if="copied" class="w-4 h-4" />
                        <Copy v-else class="w-4 h-4" />
                        {{ copied ? 'Copied!' : 'Fill in details and request' }}
                    </button>
                </div>
            </div>

            <p v-if="copyError" class="mt-3 text-xs font-medium text-red-600 dark:text-red-400">{{ copyError }}</p>

            <!-- Preview -->
            <div v-if="showPreview" class="mt-4 ui-panel-muted rounded-2xl p-5">
                <h2 class="ui-section-title mb-2.5">Preview</h2>
                <pre class="text-xs text-gray-700 dark:text-gray-300 whitespace-pre-wrap font-mono leading-relaxed">{{
                    previewText
                }}</pre>
            </div>
        </div>
    </AppLayout>
</template>
