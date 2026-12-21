<script setup>
import { computed, ref, watch } from 'vue'
import { Check, CircleAlert, Copy, Download, ImageDown, LoaderCircle, Share2, X } from '@lucide/vue'
import Dialog from '@/Components/Dialog.vue'
import { showLogo, useScanImage } from '@/composables/useScanImage'
import { t } from '@/composables/useMailCheckI18n'

/**
 * "Kopieer als afbeelding": renders the scan as a square summary card (or with
 * `compact` a landscape one) and offers copy, download and (on phones) share. Extra attributes such as
 * class="ui-btn-sm" land on the button.
 */
defineOptions({ inheritAttrs: false })

const props = defineProps({
    scan: { type: Object, required: true },
    disabled: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
})

const { render } = useScanImage()

const open = ref(false)
const previewUrl = ref('')
const file = ref(null)
const failed = ref(false)
const feedback = ref(null) // { ok: boolean, text: string }
let blobPromise = null

const fileName = computed(() => {
    const day = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Amsterdam' })
        .format(new Date(props.scan.scanned_at ?? Date.now()))
        .replaceAll('-', '')
    return `mailcheck-${props.scan.domain}-${day}${props.compact ? '-compact' : ''}.png`
})
const canShare = computed(() => !!file.value && !!navigator.canShare?.({ files: [file.value] }))

function reset() {
    previewUrl.value = ''
    file.value = null
    failed.value = false
    feedback.value = null
}

function openDialog() {
    reset()
    open.value = true
    const promise = (blobPromise = render(props.scan, { compact: props.compact }))
    promise.then(
        (blob) => {
            if (blobPromise !== promise || !open.value) return
            file.value = new window.File([blob], fileName.value, { type: 'image/png' })
            // A data: URL, not blob:, because the CSP allows img-src data: only.
            const reader = new window.FileReader()
            reader.onload = () => blobPromise === promise && (previewUrl.value = reader.result)
            reader.readAsDataURL(blob)
        },
        () => (failed.value = blobPromise === promise),
    )
}

// Re-render the preview when the logo is switched.
watch(showLogo, () => open.value && openDialog())

function close() {
    open.value = false
    reset()
}

async function copy() {
    feedback.value = null
    try {
        if (!navigator.clipboard?.write || typeof window.ClipboardItem === 'undefined') throw new Error('unavailable')
        // Pass the promise, not the blob: Safari only keeps the user gesture that way.
        await navigator.clipboard.write([new window.ClipboardItem({ 'image/png': blobPromise })])
        feedback.value = {
            ok: true,
            text: t(
                'Gekopieerd. Plak de afbeelding in uw offerte, mail of WhatsApp.',
                'Copied. Paste the image into your quote, email or WhatsApp.',
            ),
        }
    } catch {
        feedback.value = {
            ok: false,
            text: t(
                'Kopiëren lukte niet in deze browser. Gebruik Downloaden.',
                'Copying failed in this browser. Use Download.',
            ),
        }
    }
}

function download() {
    const a = document.createElement('a')
    a.href = previewUrl.value
    a.download = fileName.value
    a.click()
    feedback.value = { ok: true, text: `${t('Opgeslagen als', 'Saved as')} ${fileName.value}` }
}

async function share() {
    feedback.value = null
    try {
        await navigator.share({ files: [file.value], title: `Mailcheck ${props.scan.domain}` })
    } catch (e) {
        if (e?.name !== 'AbortError')
            feedback.value = {
                ok: false,
                text: t('Delen lukte niet. Gebruik Downloaden.', 'Sharing failed. Use Download.'),
            }
    }
}
</script>

<template>
    <button
        type="button"
        v-bind="$attrs"
        class="ui-btn ui-btn-secondary print:hidden"
        :disabled="disabled"
        aria-haspopup="dialog"
        @click="openDialog"
    >
        <ImageDown class="w-4 h-4 shrink-0" aria-hidden="true" />
        {{ compact ? t('Kopieer compact', 'Copy compact') : t('Kopieer als afbeelding', 'Copy as image') }}
    </button>

    <Teleport to="body">
        <Transition
            enter-active-class="transition-opacity duration-200 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition-opacity duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 print:hidden"
                @click.self="close"
            >
                <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" aria-hidden="true" @click="close" />
                <Dialog
                    labelledby="share-image-title"
                    :class="compact ? 'max-w-2xl' : 'max-w-md'"
                    class="relative w-full bg-surface rounded-t-2xl sm:rounded-2xl shadow-overlay border border-hairline dark:border-gray-700 overflow-hidden max-h-[calc(100dvh-0.75rem)] flex flex-col"
                    @close="close"
                >
                    <div class="flex items-center justify-between gap-3 px-5 py-3.5 border-b border-hairline shrink-0">
                        <div class="min-w-0">
                            <h2 id="share-image-title" class="text-sm font-semibold text-gray-900 dark:text-white">
                                {{ t('Samenvatting als afbeelding', 'Summary as image') }}
                            </h2>
                            <p class="ui-help">
                                {{ t('Voor in een offerte, mail of WhatsApp', 'For a quote, email or WhatsApp') }}
                            </p>
                        </div>
                        <button type="button" class="ui-icon-btn" :aria-label="t('Sluiten', 'Close')" @click="close">
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="p-5 overflow-y-auto">
                        <div
                            :class="compact ? 'aspect-5/2' : 'aspect-square'"
                            class="w-full rounded-xl border border-hairline bg-gray-50 dark:bg-gray-800/60 overflow-hidden flex items-center justify-center"
                        >
                            <img
                                v-if="previewUrl"
                                :src="previewUrl"
                                :alt="`${t('Samenvatting van de mailcheck voor', 'Summary of the mail check for')} ${scan.domain}`"
                                class="w-full h-full object-contain"
                            />
                            <p
                                v-else-if="failed"
                                class="flex items-center gap-2 text-sm text-red-700 dark:text-red-300 px-4"
                            >
                                <CircleAlert class="w-4 h-4 shrink-0" aria-hidden="true" />
                                {{ t('De afbeelding kon niet worden gemaakt.', 'The image could not be created.') }}
                            </p>
                            <LoaderCircle
                                v-else
                                class="w-6 h-6 text-gray-400 animate-spin"
                                :aria-label="t('Bezig', 'Loading')"
                            />
                        </div>

                        <label
                            class="mt-3 flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200 cursor-pointer"
                        >
                            <input v-model="showLogo" type="checkbox" class="h-4 w-4 accent-indigo-600" />
                            {{ t('Met logo', 'With logo') }}
                        </label>

                        <div class="mt-3 flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="ui-btn ui-btn-primary flex-1"
                                :disabled="!previewUrl"
                                @click="copy"
                            >
                                <Copy class="w-4 h-4" aria-hidden="true" />
                                {{ t('Kopiëren', 'Copy') }}
                            </button>
                            <button
                                type="button"
                                class="ui-btn ui-btn-secondary flex-1"
                                :disabled="!previewUrl"
                                @click="download"
                            >
                                <Download class="w-4 h-4" aria-hidden="true" />
                                {{ t('Downloaden', 'Download') }}
                            </button>
                            <button v-if="canShare" type="button" class="ui-btn ui-btn-secondary flex-1" @click="share">
                                <Share2 class="w-4 h-4" aria-hidden="true" />
                                {{ t('Delen', 'Share') }}
                            </button>
                        </div>

                        <p
                            role="status"
                            aria-live="polite"
                            :class="[
                                'mt-3 min-h-5 flex items-start gap-1.5 text-sm',
                                feedback?.ok
                                    ? 'text-emerald-700 dark:text-emerald-300'
                                    : 'text-red-700 dark:text-red-300',
                            ]"
                        >
                            <template v-if="feedback">
                                <component
                                    :is="feedback.ok ? Check : CircleAlert"
                                    class="w-4 h-4 mt-0.5 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ feedback.text }}
                            </template>
                        </p>
                    </div>
                </Dialog>
            </div>
        </Transition>
    </Teleport>
</template>
