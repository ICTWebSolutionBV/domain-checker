<script setup>
import { ref, computed } from 'vue'
import { Head, useForm, usePage, Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import FormField from '@/Components/FormField.vue'
import { useClipboard } from '@/composables/useClipboard'
import { browserSupportsWebAuthn, startRegistration } from '@simplewebauthn/browser'
import {
    User,
    Lock,
    ShieldCheck,
    ShieldOff,
    Fingerprint,
    Plus,
    Trash2,
    Loader2,
    Copy,
    CheckCheck,
    Key,
    Plug,
    Eye,
    EyeOff,
    X,
} from '@lucide/vue'

const props = defineProps({
    twoFactorEnabled: Boolean,
    qrCodeUrl: String,
    setupSecret: String,
    recoveryCodes: Array,
    passkeys: Array,
    rtrConfigured: Boolean,
    rtrHost: String,
    monitorEmail: { type: String, default: null },
})

const page = usePage()
const auth = computed(() => page.props.auth)

// Profile form
const profileForm = useForm({
    name: auth.value.user?.name || '',
    email: auth.value.user?.email || '',
})

// Password form
const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
})

// 2FA confirm form
const totpForm = useForm({ code: '' })

// Disable 2FA form
const disableForm = useForm({ password: '' })

// Passkey registration
const passkeyName = ref('')
const passkeyLoading = ref(false)
const passkeyError = ref('')
const supportsPasskeys = typeof window !== 'undefined' && browserSupportsWebAuthn()

// The old version flipped to the success checkmark regardless of whether the
// write resolved — a false positive on any non-secure origin.
const { copy: copyCode, copied: copiedCode, error: copyError } = useClipboard()

async function registerPasskey() {
    if (!passkeyName.value.trim() || passkeyLoading.value) return
    passkeyLoading.value = true
    passkeyError.value = ''
    try {
        const optionsRes = await fetch(route('passkeys.register-options'))
        // No res.ok check and then JSON.parse on the body: a 419, 401 or 500
        // returns HTML, which surfaced to the user as "Unexpected token '<'".
        if (!optionsRes.ok) throw new Error('Could not start passkey registration. Please reload and try again.')
        const options = await optionsRes.json()
        const regResponse = await startRegistration({ optionsJSON: options })
        const form = useForm({
            name: passkeyName.value.trim(),
            passkey_response: JSON.stringify(regResponse),
        })
        // The spinner used to stop here, before this un-awaited post resolved.
        form.post(route('passkeys.store'), {
            onSuccess: () => {
                passkeyName.value = ''
            },
            onError: (errors) => {
                passkeyError.value = Object.values(errors)[0] || 'Failed to register passkey.'
            },
            onFinish: () => {
                passkeyLoading.value = false
            },
        })
    } catch (e) {
        passkeyError.value =
            e.name === 'NotAllowedError' ? 'Registration cancelled.' : e.message || 'Failed to register passkey.'
        passkeyLoading.value = false
    }
}

function disableTwoFactor() {
    if (!confirm('Turn off two-factor authentication? Your account will be protected by your password alone.')) return
    disableForm.post(route('settings.two-factor.disable'))
}

function deletePasskey(id) {
    if (!confirm('Remove this passkey?')) return
    useForm({}).delete(route('passkeys.destroy', id))
}

// Mail monitoring alerts (admin only)
const monitorForm = useForm({ email: props.monitorEmail ?? '' })
const saveMonitoring = () => monitorForm.put(route('settings.monitoring'), { preserveScroll: true })

// API integrations
const apiForm = useForm({
    api_key: '',
    host: props.rtrHost || 'is.yoursrs.com',
    clear: false,
})
const showApiKey = ref(false)

function saveApiSettings() {
    apiForm.put(route('settings.api'), {
        onSuccess: () => {
            apiForm.api_key = ''
        },
    })
}

function clearApiKey() {
    if (!confirm('Remove the Realtime Register API key?')) return
    apiForm.clear = true
    apiForm.put(route('settings.api'), {
        onSuccess: () => {
            apiForm.clear = false
        },
    })
}
</script>

<template>
    <AppLayout>
        <Head title="Settings" />

        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white mb-8">Settings</h1>

            <div class="space-y-6">
                <!-- Profile -->
                <section class="ui-card overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-800 flex items-center gap-3">
                        <User class="w-4 h-4 text-gray-400" />
                        <h2 class="font-semibold text-gray-900 dark:text-white text-sm">Profile</h2>
                    </div>
                    <form @submit.prevent="profileForm.put(route('settings.profile'))" class="p-6 space-y-4">
                        <div class="grid sm:grid-cols-2 gap-4">
                            <FormField label="Name" :error="profileForm.errors.name" v-slot="field">
                                <input
                                    v-bind="field"
                                    v-model="profileForm.name"
                                    type="text"
                                    name="name"
                                    required
                                    autocomplete="name"
                                    class="ui-input"
                                />
                            </FormField>
                            <FormField label="Email" :error="profileForm.errors.email" v-slot="field">
                                <input
                                    v-bind="field"
                                    v-model="profileForm.email"
                                    type="email"
                                    name="email"
                                    required
                                    autocomplete="email"
                                    class="ui-input"
                                />
                            </FormField>
                        </div>
                        <div class="flex justify-end">
                            <button
                                type="submit"
                                :disabled="profileForm.processing"
                                class="ui-btn ui-btn-primary px-4 py-2"
                            >
                                Save changes
                            </button>
                        </div>
                    </form>
                </section>

                <!-- Password -->
                <section class="ui-card overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-800 flex items-center gap-3">
                        <Lock class="w-4 h-4 text-gray-400" />
                        <h2 class="font-semibold text-gray-900 dark:text-white text-sm">Password</h2>
                    </div>
                    <form
                        @submit.prevent="
                            passwordForm.put(route('settings.password'), { onSuccess: () => passwordForm.reset() })
                        "
                        class="p-6 space-y-4"
                    >
                        <FormField
                            label="Current password"
                            :error="passwordForm.errors.current_password"
                            v-slot="field"
                        >
                            <input
                                v-bind="field"
                                v-model="passwordForm.current_password"
                                type="password"
                                name="current_password"
                                autocomplete="current-password"
                                class="ui-input"
                            />
                        </FormField>
                        <div class="grid sm:grid-cols-2 gap-4">
                            <FormField label="New password" :error="passwordForm.errors.password" v-slot="field">
                                <input
                                    v-bind="field"
                                    v-model="passwordForm.password"
                                    type="password"
                                    name="password"
                                    autocomplete="new-password"
                                    class="ui-input"
                                />
                            </FormField>
                            <FormField
                                label="Confirm password"
                                :error="passwordForm.errors.password_confirmation"
                                v-slot="field"
                            >
                                <input
                                    v-bind="field"
                                    v-model="passwordForm.password_confirmation"
                                    type="password"
                                    name="password_confirmation"
                                    autocomplete="new-password"
                                    class="ui-input"
                                />
                            </FormField>
                        </div>
                        <div class="flex justify-end">
                            <button
                                type="submit"
                                :disabled="passwordForm.processing"
                                class="ui-btn ui-btn-primary px-4 py-2"
                            >
                                Update password
                            </button>
                        </div>
                    </form>
                </section>

                <!-- Two-Factor Authentication -->
                <section class="ui-card overflow-hidden">
                    <div
                        class="px-6 py-4 border-b border-gray-100 dark:border-gray-800 flex items-center justify-between"
                    >
                        <div class="flex items-center gap-3">
                            <ShieldCheck class="w-4 h-4 text-gray-400" />
                            <h2 class="font-semibold text-gray-900 dark:text-white text-sm">
                                Two-factor authentication
                            </h2>
                        </div>
                        <span
                            class="text-xs px-2 py-0.5 rounded-full font-medium"
                            :class="
                                twoFactorEnabled
                                    ? 'bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-400'
                                    : 'bg-gray-100 dark:bg-gray-800 text-gray-500'
                            "
                        >
                            {{ twoFactorEnabled ? 'Enabled' : 'Disabled' }}
                        </span>
                    </div>

                    <div class="p-6">
                        <!-- QR code setup -->
                        <div v-if="qrCodeUrl && !twoFactorEnabled" class="space-y-4">
                            <p class="text-sm text-gray-600 dark:text-gray-400">
                                Scan this QR code with your authenticator app (Google Authenticator, Authy, etc.), then
                                enter the 6-digit code below.
                            </p>
                            <div class="flex justify-center">
                                <div
                                    class="p-4 bg-white rounded-2xl border border-gray-200 dark:border-gray-700 inline-block"
                                >
                                    <img
                                        :src="
                                            'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' +
                                            encodeURIComponent(qrCodeUrl)
                                        "
                                        alt="QR Code"
                                        class="w-44 h-44"
                                    />
                                </div>
                            </div>
                            <div class="bg-gray-50 dark:bg-gray-800 rounded-xl p-3 text-center">
                                <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">Manual entry key</p>
                                <code class="text-sm font-mono text-gray-900 dark:text-gray-100 tracking-wider">{{
                                    setupSecret
                                }}</code>
                            </div>
                            <form
                                @submit.prevent="totpForm.post(route('settings.two-factor.confirm'))"
                                class="space-y-3"
                            >
                                <label for="totp-code" class="ui-label">6-digit code from your authenticator app</label>
                                <input
                                    id="totp-code"
                                    v-model="totpForm.code"
                                    type="text"
                                    name="code"
                                    inputmode="numeric"
                                    autocomplete="one-time-code"
                                    maxlength="6"
                                    placeholder="000000"
                                    class="ui-input py-3 text-center tracking-[0.5em] font-mono"
                                    :class="totpForm.errors.code ? 'border-red-400' : ''"
                                />
                                <p
                                    v-if="totpForm.errors.code"
                                    role="alert"
                                    class="text-red-600 dark:text-red-400 text-xs text-center"
                                >
                                    {{ totpForm.errors.code }}
                                </p>
                                <button
                                    type="submit"
                                    :disabled="totpForm.processing || totpForm.code.length < 6"
                                    class="ui-btn ui-btn-primary w-full"
                                >
                                    Activate two-factor authentication
                                </button>
                            </form>
                        </div>

                        <!-- Recovery codes (shown once after enable) -->
                        <div v-else-if="recoveryCodes && recoveryCodes.length" class="space-y-4">
                            <div
                                class="bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 rounded-xl p-4"
                            >
                                <p class="text-sm font-medium text-amber-800 dark:text-amber-300 mb-1">
                                    Save these recovery codes
                                </p>
                                <p class="text-xs text-amber-700 dark:text-amber-400">
                                    Store these codes somewhere safe. Each can be used once if you lose access to your
                                    authenticator.
                                </p>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div
                                    v-for="code in recoveryCodes"
                                    :key="code"
                                    class="flex items-center justify-between bg-gray-50 dark:bg-gray-800 rounded-lg px-3 py-2"
                                >
                                    <code class="text-xs font-mono text-gray-700 dark:text-gray-300">{{ code }}</code>
                                    <button
                                        @click="copyCode(code, code)"
                                        :aria-label="`Copy recovery code ${code}`"
                                        class="ml-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 transition-colors"
                                    >
                                        <CheckCheck v-if="copiedCode === code" class="w-3.5 h-3.5 text-emerald-500" />
                                        <Copy v-else class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>
                            <p v-if="copyError" role="alert" class="text-xs font-medium text-red-700 dark:text-red-400">
                                {{ copyError }}
                            </p>
                        </div>

                        <!-- 2FA enabled state -->
                        <div v-else-if="twoFactorEnabled" class="space-y-4">
                            <p class="text-sm text-gray-600 dark:text-gray-400">
                                Two-factor authentication is active. Your account is protected with TOTP authentication.
                            </p>
                            <!-- Removing a passkey and removing an API key both
                                 confirmed; turning 2FA off entirely did not. -->
                            <form @submit.prevent="disableTwoFactor">
                                <div class="flex gap-3">
                                    <label for="disable-2fa-password" class="sr-only">Confirm with your password</label>
                                    <input
                                        id="disable-2fa-password"
                                        v-model="disableForm.password"
                                        type="password"
                                        name="password"
                                        autocomplete="current-password"
                                        placeholder="Confirm with your password"
                                        class="ui-input flex-1 focus:ring-2 focus:ring-red-500 focus:border-red-500"
                                    />
                                    <button
                                        type="submit"
                                        :disabled="disableForm.processing"
                                        class="px-4 py-2.5 bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white text-sm font-medium rounded-xl transition-colors flex items-center gap-2"
                                    >
                                        <ShieldOff class="w-4 h-4" />
                                        Disable
                                    </button>
                                </div>
                                <p
                                    v-if="disableForm.errors.password"
                                    role="alert"
                                    class="text-red-600 dark:text-red-400 text-xs mt-1"
                                >
                                    {{ disableForm.errors.password }}
                                </p>
                            </form>
                        </div>

                        <!-- 2FA disabled state -->
                        <div v-else>
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">
                                Add an extra layer of security to your account. You'll need an authenticator app like
                                Google Authenticator or Authy.
                            </p>
                            <Link
                                :href="route('settings.two-factor.init')"
                                method="post"
                                as="button"
                                class="ui-btn ui-btn-primary"
                            >
                                <ShieldCheck class="w-4 h-4" />
                                Enable two-factor authentication
                            </Link>
                        </div>
                    </div>
                </section>

                <!-- Passkeys -->
                <section class="ui-card overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-800 flex items-center gap-3">
                        <Fingerprint class="w-4 h-4 text-gray-400" />
                        <h2 class="font-semibold text-gray-900 dark:text-white text-sm">Passkeys</h2>
                        <span class="ml-auto text-xs text-gray-500 dark:text-gray-400"
                            >{{ passkeys.length }} registered</span
                        >
                    </div>
                    <div class="p-6 space-y-4">
                        <!-- Existing passkeys -->
                        <div v-if="passkeys.length" class="space-y-2">
                            <div
                                v-for="pk in passkeys"
                                :key="pk.id"
                                class="flex items-center justify-between p-3 bg-gray-50 dark:bg-gray-800 rounded-xl"
                            >
                                <div class="flex items-center gap-3">
                                    <Key class="w-4 h-4 text-gray-400" />
                                    <div>
                                        <p class="text-sm font-medium text-gray-900 dark:text-white">{{ pk.name }}</p>
                                        <p class="ui-help">
                                            Added {{ pk.created_at }}
                                            <span v-if="pk.last_used_at">· Last used {{ pk.last_used_at }}</span>
                                        </p>
                                    </div>
                                </div>
                                <button
                                    @click="deletePasskey(pk.id)"
                                    :aria-label="`Remove passkey ${pk.name}`"
                                    class="p-1.5 text-gray-500 dark:text-gray-400 hover:text-red-600 dark:hover:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/30 rounded-lg transition-colors"
                                >
                                    <Trash2 class="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        <!-- Add passkey -->
                        <div v-if="supportsPasskeys" class="space-y-2">
                            <p class="text-sm text-gray-600 dark:text-gray-400">
                                Add a passkey to sign in without a password using Face ID, Touch ID, or a hardware
                                security key.
                            </p>
                            <div class="flex gap-2">
                                <label for="passkey-name" class="sr-only">Name for this passkey</label>
                                <input
                                    id="passkey-name"
                                    v-model="passkeyName"
                                    @keydown.enter="registerPasskey"
                                    type="text"
                                    placeholder="Name this passkey (e.g. MacBook)"
                                    class="ui-input flex-1"
                                />
                                <button
                                    @click="registerPasskey"
                                    :disabled="passkeyLoading || !passkeyName.trim()"
                                    class="ui-btn ui-btn-primary"
                                >
                                    <Loader2 v-if="passkeyLoading" class="w-4 h-4 animate-spin" />
                                    <Plus v-else class="w-4 h-4" />
                                    Add
                                </button>
                            </div>
                            <p v-if="passkeyError" role="alert" class="text-red-600 dark:text-red-400 text-xs">
                                {{ passkeyError }}
                            </p>
                        </div>
                        <p v-else class="text-sm text-gray-500 dark:text-gray-400">
                            Passkeys are not supported in this browser.
                        </p>
                    </div>
                </section>

                <!-- API Integrations (admin only — PUT /settings/api is admin-gated) -->
                <section v-if="auth.user?.is_admin" class="ui-card overflow-hidden">
                    <div
                        class="px-6 py-4 border-b border-gray-100 dark:border-gray-800 flex items-center justify-between"
                    >
                        <div class="flex items-center gap-3">
                            <Plug class="w-4 h-4 text-gray-400" />
                            <h2 class="font-semibold text-gray-900 dark:text-white text-sm">API Integrations</h2>
                        </div>
                    </div>

                    <div class="p-6 space-y-6">
                        <!-- Realtime Register -->
                        <div>
                            <div class="flex items-center gap-3 mb-4">
                                <div class="flex-1">
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-sm font-medium text-gray-900 dark:text-white">
                                            Realtime Register
                                        </h3>
                                        <span
                                            v-if="rtrConfigured"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block" />
                                            Connected
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 border border-gray-200 dark:border-gray-700"
                                        >
                                            Not configured
                                        </span>
                                    </div>
                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                        When configured, domain checks use the Realtime Register API first (racing with
                                        RDAP), giving faster and more authoritative results.
                                    </p>
                                </div>
                                <button
                                    v-if="rtrConfigured"
                                    @click="clearApiKey"
                                    class="shrink-0 flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium text-red-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30 border border-red-200 dark:border-red-800 transition-colors"
                                >
                                    <X class="w-3.5 h-3.5" />
                                    Remove key
                                </button>
                            </div>

                            <form @submit.prevent="saveApiSettings" class="space-y-3">
                                <!-- API Key -->
                                <FormField
                                    :label="rtrConfigured ? 'Replace API key' : 'API key'"
                                    :error="apiForm.errors.api_key"
                                    v-slot="field"
                                >
                                    <div class="relative">
                                        <Key
                                            class="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"
                                            aria-hidden="true"
                                        />
                                        <input
                                            v-bind="field"
                                            v-model="apiForm.api_key"
                                            :type="showApiKey ? 'text' : 'password'"
                                            :placeholder="rtrConfigured ? 'Enter new key to replace…' : 'ApiKey …'"
                                            autocomplete="off"
                                            class="ui-input pl-8 pr-10 font-mono"
                                        />
                                        <button
                                            type="button"
                                            @click="showApiKey = !showApiKey"
                                            :aria-pressed="showApiKey"
                                            :aria-label="showApiKey ? 'Hide API key' : 'Show API key'"
                                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300"
                                        >
                                            <EyeOff v-if="showApiKey" class="w-4 h-4" />
                                            <Eye v-else class="w-4 h-4" />
                                        </button>
                                    </div>
                                </FormField>

                                <!-- Base URL -->
                                <FormField
                                    label="IsProxy host"
                                    hint="(production: is.yoursrs.com · test: is.yoursrs-ote.com)"
                                    :error="apiForm.errors.host"
                                    v-slot="field"
                                >
                                    <input
                                        v-bind="field"
                                        v-model="apiForm.host"
                                        type="text"
                                        class="ui-input font-mono"
                                    />
                                </FormField>

                                <div class="flex justify-end pt-1">
                                    <button
                                        type="submit"
                                        :disabled="
                                            apiForm.processing ||
                                            (!apiForm.api_key.trim() && apiForm.host === (rtrHost || 'is.yoursrs.com'))
                                        "
                                        class="ui-btn ui-btn-primary px-4 py-2"
                                    >
                                        Save
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>
                <!-- Mail monitoring (admin only — PUT /settings/monitoring is admin-gated) -->
                <section v-if="auth.user?.is_admin" class="ui-card overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-800 flex items-center gap-3">
                        <Plug class="w-4 h-4 text-gray-400" />
                        <h2 class="font-semibold text-gray-900 dark:text-white text-sm">Mail monitoring</h2>
                    </div>
                    <form @submit.prevent="saveMonitoring" class="p-6 space-y-3">
                        <FormField
                            label="Mail monitoring alerts to"
                            hint="Empty: alerts go to whoever added the domain."
                            :error="monitorForm.errors.email"
                            v-slot="field"
                        >
                            <input v-bind="field" v-model="monitorForm.email" type="email" class="ui-input" />
                        </FormField>
                        <div class="flex justify-end pt-1">
                            <button
                                type="submit"
                                :disabled="monitorForm.processing || !monitorForm.isDirty"
                                class="ui-btn ui-btn-primary px-4 py-2"
                            >
                                Save
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
