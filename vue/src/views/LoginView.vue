<template>
    <v-container class="login-container">
        <v-card class="login-card" elevation="0">
            <!-- לוגו -->
            <div class="logo-section">
                <img src="@/assets/logo_white.png" alt="Logo" class="login-logo" />
            </div>

            <!-- כפתורי התחברות עם ספקים חיצוניים -->
            <div class="social-buttons">
                <v-btn class="social-btn google-btn" elevation="0" variant="outlined" size="large" block
                    :loading="isGoogleLoading" :disabled="isGoogleLoading || isAppleLoading" @click="handleGoogleLogin">
                    <v-icon size="20" class="me-3">mdi-google</v-icon>
                    {{ $t('login.googleBtn') }}
                </v-btn>

                <v-btn class="social-btn apple-btn" elevation="0" variant="outlined" size="large" block
                    :loading="isAppleLoading" :disabled="isGoogleLoading || isAppleLoading" @click="handleAppleLogin">
                    <v-icon size="20" class="me-3">mdi-apple</v-icon>
                    {{ $t('login.appleBtn') }}
                </v-btn>
            </div>

            <!-- מפריד -->
            <div class="divider-section">
                <v-divider></v-divider>
                <span class="divider-text">{{ $t('login.or') }}</span>
                <v-divider></v-divider>
            </div>

            <!-- טופס התחברות -->
            <v-form ref="form" v-model="valid">
                <div class="form-group">
                    <!-- <label class="field-label">{{ $t('login.email') }} <span class="required">{{ $t('login.required')
                            }}</span></label> -->
                    <v-text-field v-model="email" variant="outlined" density="comfortable"
                        :placeholder="$t('login.emailPlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <div class="form-group">
                    <!-- <label class="field-label">{{ $t('login.password') }} <span class="required">{{ $t('login.required')
                            }}</span></label> -->
                    <v-text-field v-model="password" :type="showPassword ? 'text' : 'password'" variant="outlined"
                        density="comfortable" :placeholder="$t('login.passwordPlaceholder')" persistent-placeholder
                        hide-details class="custom-field">
                        <template v-slot:append-inner>
                            <v-icon @click="showPassword = !showPassword" size="20" class="password-toggle">
                                {{ showPassword ? 'mdi-eye-off' : 'mdi-eye' }}
                            </v-icon>
                        </template>
                    </v-text-field>
                </div>

                <v-btn color="secondary" class="login-btn" size="large" block elevation="0"
                    :disabled="!isEmailValid || !isPasswordValid || isLoading" :loading="isLoading"
                    @click="loginManual">
                    {{ $t('login.loginBtn') }}
                </v-btn>

                <div class="reset-section">
                    <a href="#" @click.prevent="showResetDialog" class="reset-link">
                        {{ $t('login.forgotPassword') }}
                    </a>
                </div>

                <div class="register-redirect">
                    <span class="register-text">{{ $t('login.noAccount') }}</span>
                    <router-link to="/register" class="register-link">{{ $t('login.registerNow') }}</router-link>
                </div>
            </v-form>
        </v-card>

        <!-- דיאלוג מדיניות פרטיות (הצגה חד-פעמית לפני סושיאל לוגין) -->
        <div v-if="policyDialogVisible" class="policy-dialog-overlay"
            @click="policyDialogVisible = false; pendingProvider = null">
            <div class="policy-dialog" @click.stop>
                <div class="policy-dialog-icon">🔒</div>
                <h2 class="policy-dialog-title">{{ $t('login.policyDialog.title') }}</h2>
                <p class="policy-dialog-message">{{ $t('login.policyDialog.description') }}</p>
                <a href="#" @click.prevent="$router.push('/policy')" class="policy-dialog-link">
                    {{ $t('login.policyDialog.link') }}
                </a>
                <div class="policy-dialog-actions">
                    <button @click="confirmPolicy" class="policy-btn policy-btn-accept">{{
                        $t('login.policyDialog.accept')
                    }}</button>
                    <button @click="policyDialogVisible = false; pendingProvider = null"
                        class="policy-btn policy-btn-cancel">{{
                            $t('login.policyDialog.cancel') }}</button>
                </div>
            </div>
        </div>

        <!-- דיאלוג איפוס סיסמה -->
        <v-dialog v-model="dialogReset" max-width="500" class="custom-dialog">
            <v-card>
                <v-card-title class="dialog-title">{{ $t('login.resetDialog.title') }}</v-card-title>
                <v-card-text class="dialog-content">
                    <p class="mb-4">{{ $t('login.resetDialog.description') }}</p>
                    <v-text-field v-model="resetEmail" :label="$t('login.resetDialog.emailLabel')" variant="outlined"
                        density="comfortable" placeholder="example@email.com"></v-text-field>
                </v-card-text>
                <v-card-actions class="dialog-actions">
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="dialogReset = false" :disabled="isResetting">{{
                        $t('login.resetDialog.cancel')
                        }}</v-btn>
                    <v-btn color="primary" variant="flat" @click="sendResetEmail" :loading="isResetting"
                        :disabled="isResetting">{{ $t('login.resetDialog.send')
                        }}</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useSnackbar } from '@/composables/useSnackbar'
import { useGoogleAuth } from '@/composables/useGoogleAuth'
import { useAppleAuth } from '@/composables/useAppleAuth'
import { getPolicyAccepted, savePolicyAccepted } from '@/utils/tokenStorage'
import { fetchApi } from '@/plugins/axios'

const router = useRouter()
const route = useRoute()
const { t } = useI18n()
const authStore = useAuthStore()
const { showSnackbar } = useSnackbar()

// Social auth composables
const { loginWithGoogle, isLoading: isGoogleLoading } = useGoogleAuth()
const { loginWithApple, isLoading: isAppleLoading } = useAppleAuth()

// Policy dialog
const policyDialogVisible = ref(false)
const pendingProvider = ref(null)

function handleGoogleLogin() {
    if (getPolicyAccepted()) {
        loginWithGoogle()
    } else {
        pendingProvider.value = 'google'
        policyDialogVisible.value = true
    }
}

function handleAppleLogin() {
    if (getPolicyAccepted()) {
        loginWithApple()
    } else {
        pendingProvider.value = 'apple'
        policyDialogVisible.value = true
    }
}

function confirmPolicy() {
    savePolicyAccepted()
    policyDialogVisible.value = false
    if (pendingProvider.value === 'google') loginWithGoogle()
    else if (pendingProvider.value === 'apple') loginWithApple()
    pendingProvider.value = null
}

const email = ref('')
const password = ref('')
const showPassword = ref(false)
const valid = ref(false)
const isLoading = ref(false)

const emailTouched = ref(false)
const passwordTouched = ref(false)

const dialogReset = ref(false)
const resetEmail = ref('')
const isResetting = ref(false)

// Validation computed properties
const isEmailValid = computed(() => {
    if (!email.value) return false
    return /.+@.+\..+/.test(email.value)
})

const isPasswordValid = computed(() => {
    if (!password.value) return false
    return password.value.length >= 6
})

const emailError = computed(() => {
    if (!email.value) return t('login.validation.required')
    if (!isEmailValid.value) return t('login.validation.invalidEmail')
    return ''
})

const passwordError = computed(() => {
    if (!password.value) return t('login.validation.required')
    if (!isPasswordValid.value) return t('login.validation.minPassword')
    return ''
})

const rules = {
    required: v => !!v || true,
    email: v => /.+@.+\..+/.test(v) || true,
    min: v => (v && v.length >= 6) || true
}

// Handle Apple callback from server redirect
onMounted(async () => {
    const appleToken = route.query.apple_token
    const appleUserStr = route.query.apple_user

    if (appleToken && appleUserStr) {
        isLoading.value = true
        try {
            const appleUser = JSON.parse(decodeURIComponent(appleUserStr))

            await authStore.applyLoginData({ ...appleUser, token: appleToken })

            // Clean URL
            await router.replace('/login')

            // Navigate to home or admin
            await router.push(authStore.isAdmin ? '/admin' : '/')
        } catch (error) {
            console.error('Error processing Apple callback:', error)
            showSnackbar(t('login.error'), 'error')
        } finally {
            isLoading.value = false
        }
    }
})

async function loginManual() {
    if (!valid.value) return

    isLoading.value = true
    try {
        const result = await authStore.login(email.value, password.value)

        // If result is an error object - show error and don't navigate
        if (result && result.status === false) {
            showSnackbar(result.message || t('login.error'), 'error')
            return
        }

        // If result is not a string (redirect path), it means there was an issue
        if (result && typeof result !== 'string') {
            showSnackbar(t('login.error'), 'error')
            return
        }


        // If result is a string (redirect path), navigate there
        if (typeof result === 'string') {
            await router.push(result)
        }
        // Otherwise, navigate based on role — honour pending invite redirect
        else {
            const inviteRedirect = sessionStorage.getItem('invite_redirect')
            if (inviteRedirect) {
                sessionStorage.removeItem('invite_redirect')
                await router.push(inviteRedirect)
            } else {
                await router.push(authStore.isAdmin ? '/admin' : '/')
            }
        }
    } catch (error) {
        console.error('Login error:', error)
        showSnackbar(error.message || t('login.error'), 'error')
    } finally {
        isLoading.value = false
    }
}

function showResetDialog() {
    resetEmail.value = email.value
    dialogReset.value = true
}

async function sendResetEmail() {
    if (!resetEmail.value || !/.+@.+\..+/.test(resetEmail.value)) {
        showSnackbar(t('login.resetDialog.invalidEmail'), 'error')
        return
    }

    isResetting.value = true
    try {
        const data = await fetchApi('api/password/forgot', {
            method: 'POST',
            data: {
                email: resetEmail.value
            }
        })

        if (data.status && data.sent) {
            showSnackbar(data.message || t('login.resetDialog.success'), 'success')
            dialogReset.value = false

            // Navigate to reset password page with email
            router.push({
                path: '/reset-password',
                query: { email: resetEmail.value }
            })

            resetEmail.value = ''
        } else if (data.status && !data.sent) {
            // Email not found in system — show info without redirecting
            showSnackbar(t('login.resetDialog.emailNotFound'), 'warning')
        } else {
            showSnackbar(data.message || t('login.resetDialog.error'), 'error')
        }
    } catch (error) {
        console.error('Password reset request error:', error)
        showSnackbar(t('login.resetDialog.error'), 'error')
    } finally {
        isResetting.value = false
    }
}
</script>

<style scoped>
.login-container {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.login-card {
    max-width: 420px;
    width: 100%;
    padding: 40px 32px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

/* לוגו */
.logo-section {
    box-shadow: 0px 1px 20px 5px #47474729;
    background: linear-gradient(181deg, #c0ef00 0%, #6abd18 100%);
    width: fit-content;
    padding: 14px 30px;
    padding-top: 12px;
    padding-bottom: 18px;
    margin: auto;
    margin-bottom: 30px;
    border-radius: 110px;
    border: 2px solid #ffffffe3;
}

.login-logo {
    width: 90px;
    height: auto;
}

/* כפתורי רשתות חברתיות */
.social-buttons {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-bottom: 24px;
}

.social-btn {
    text-transform: none;
    font-size: 15px;
    font-weight: 500;
    letter-spacing: 0;
    border-radius: 50px;
    transition: all 0.3s ease;
}

.google-btn {
    border: 1.5px solid #e0e0e0;
    color: #333;
}

.google-btn:hover {
    background-color: #f8f9fa;
    border-color: #d0d0d0;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
}

.apple-btn {
    border: 1.5px solid #000;
    color: #000;
}

.apple-btn:hover {
    background-color: #000;
    color: #fff;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

/* מפריד */
.divider-section {
    display: flex;
    align-items: center;
    gap: 16px;
    margin: 28px 0;
}

.divider-text {
    color: #9e9e9e;
    font-size: 13px;
    font-weight: 500;
    white-space: nowrap;
}

/* שדות טופס */
.form-group {
    margin-bottom: 16px;
}

.field-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 8px;
    text-align: start;
}

.error-message {
    color: #dc3545;
    font-size: 12px;
    margin-top: 4px;
    padding-inline-start: 4px;
    text-align: start;
    min-height: 18px;
}

.required {
    color: #dc3545;
    margin-inline-end: 2px;
}

.custom-field :deep(.v-field) {
    border-radius: 10px;
    font-size: 14px;
    background-color: #f8f9fa;
    border: 1px solid #e0e0e0;
    transition: all 0.3s ease;
}

.custom-field :deep(.v-field:hover) {
    border-color: #b0b0b0;
    background-color: #fff;
}

.custom-field :deep(.v-field--focused) {
    background-color: #fff;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.custom-field :deep(.v-field--error) {
    border-color: #dc3545;
}

.custom-field :deep(.v-field--error:focus-within) {
    box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.1);
}

.custom-field :deep(.v-field__input) {
    padding: 12px 16px;
    min-height: 48px;
}

.password-toggle {
    cursor: pointer;
    color: #757575;
    transition: color 0.2s ease;
}

.password-toggle:hover {
    color: #333;
}

/* כפתור התחברות */
.login-btn {
    margin-top: 8px;
    margin-bottom: 20px;
    text-transform: none;
    font-size: 16px;
    font-weight: 600;
    letter-spacing: 0.3px;
    border-radius: 10px;
    height: 50px;
    background: linear-gradient(135deg, #b8dc25 0%, #2ab252 100%);
    color: #fff !important;
    transition: all 0.3s ease;
}

.login-btn:not(:disabled):hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
}

.login-btn:disabled {
    opacity: 0.5;
    background: #e0e0e0;
}

/* סעיף איפוס סיסמה */
.reset-section {
    text-align: center;
    margin-bottom: 10px;
}

.reset-link {
    color: #667eea;
    font-size: 14px;
    font-weight: 500;
    text-decoration: none;
    transition: color 0.2s ease;
}

.reset-link:hover {
    color: #5568d3;
    text-decoration: underline;
}

/* סעיף הפניה להרשמה */
.register-redirect {
    text-align: center;
    padding-top: 5px;
    border-top: 1px solid #f0f0f0;
}

.register-text {
    color: #666;
    font-size: 14px;
    margin-inline-end: 8px;
}

.register-link {
    color: #667eea;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    transition: color 0.2s ease;
}

.register-link:hover {
    color: #5568d3;
    text-decoration: underline;
}

/* דיאלוגים */
.custom-dialog .dialog-title {
    font-size: 20px;
    font-weight: 700;
    color: #333;
    padding: 24px 24px 16px;
}

.custom-dialog .dialog-content {
    font-size: 14px;
    line-height: 1.7;
    color: #555;
    padding: 0 24px 20px;
}

.custom-dialog .dialog-actions {
    padding: 12px 16px 16px;
}

/* Policy Dialog */
.policy-dialog-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 9999;
    padding: 20px;
}

.policy-dialog {
    background: white;
    border-radius: 16px;
    padding: 32px 28px;
    width: 100%;
    max-width: 400px;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.2);
    text-align: center;
    animation: dialogFadeIn 0.2s ease-out;
}

@keyframes dialogFadeIn {
    from {
        opacity: 0;
        transform: scale(0.95) translateY(10px);
    }

    to {
        opacity: 1;
        transform: scale(1) translateY(0);
    }
}

.policy-dialog-icon {
    font-size: 48px;
    margin-bottom: 16px;
    line-height: 1;
}

.policy-dialog-title {
    font-size: 20px;
    font-weight: 700;
    color: #333;
    margin-bottom: 12px;
}

.policy-dialog-message {
    font-size: 14px;
    color: #666;
    line-height: 1.7;
    margin-bottom: 16px;
}

.policy-dialog-link {
    display: inline-block;
    color: #667eea;
    font-size: 14px;
    font-weight: 500;
    text-decoration: underline;
    margin-bottom: 24px;
    transition: color 0.2s ease;
}

.policy-dialog-link:hover {
    color: #5568d3;
}

.policy-dialog-actions {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.policy-btn {
    width: 100%;
    padding: 13px 24px;
    border: none;
    border-radius: 10px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    letter-spacing: 0.2px;
}

.policy-btn-accept {
    background: linear-gradient(135deg, #b8dc25 0%, #2ab252 100%);
    color: #fff;
    box-shadow: 0 4px 12px rgba(42, 178, 82, 0.3);
}

.policy-btn-accept:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(42, 178, 82, 0.4);
}

.policy-btn-cancel {
    background: #f0f0f0;
    color: #666;
}

.policy-btn-cancel:hover {
    background: #e0e0e0;
}

/* Responsive */
@media (max-width: 600px) {
    .login-card {
        padding: 32px 24px;
    }

    .field-label {
        font-size: 13px;
    }

    .social-btn {
        font-size: 14px;
    }
}
</style>
