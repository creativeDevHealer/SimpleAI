<template>
    <v-container class="register-container">
        <v-card class="register-card" elevation="0">

            <!-- לוגו -->
            <div class="logo-section">
                <img src="@/assets/logo_white.png" alt="Logo" class="login-logo" />
            </div>


            <!-- מסך הצלחה -->
            <div v-if="showSuccess" class="success-section">
                <div class="success-animation">
                    <v-icon size="80" color="success" class="success-icon">
                        mdi-check-circle
                    </v-icon>
                </div>
                <h2 class="success-title">{{ $t('register.success.title') }}</h2>
                <p class="success-message">{{ $t('register.success.message') }}</p>
                <div class="loading-dots">
                    <span class="dot"></span>
                    <span class="dot"></span>
                    <span class="dot"></span>
                </div>
            </div>

            <!-- מסך אימות קוד -->
            <div v-else-if="showVerification" class="verification-section">
                <div class="verification-header">
                    <h2 class="verification-title">{{ $t('register.verification.title') }}</h2>
                    <p class="verification-subtitle">{{ $t('register.verification.subtitle', { email }) }}</p>
                </div>

                <div class="code-inputs">
                    <input v-for="(digit, index) in verificationCode" :key="index" :ref="el => codeInputs[index] = el"
                        v-model="verificationCode[index]" type="text" inputmode="numeric" maxlength="1"
                        class="code-input" @input="handleCodeInput(index, $event)"
                        @keydown="handleKeyDown(index, $event)" @paste="handlePaste($event)" />
                </div>

                <div class="verification-actions">
                    <v-btn color="success" class="verify-btn" size="large" block elevation="0"
                        :disabled="!isCodeComplete || loading" :loading="loading" @click="verifyCode">
                        {{ $t('register.verification.verifyBtn') }}
                    </v-btn>

                    <div class="resend-section">
                        <span class="resend-text">{{ $t('register.verification.noCode') }}</span>
                        <a href="#" @click.prevent="resendCode" class="resend-link">{{
                            $t('register.verification.resend') }}</a>
                    </div>

                    <v-btn variant="text" class="back-btn" @click="backToForm">
                        {{ $t('register.verification.backToForm') }}
                    </v-btn>
                </div>
            </div>

            <!-- טופס הרשמה -->
            <div v-else>
                <!-- כפתורי הרשמה עם ספקים חיצוניים -->
                <div class="social-buttons">
                    <v-btn class="social-btn google-btn" elevation="0" variant="outlined" size="large" block
                        :loading="isGoogleLoading" :disabled="isGoogleLoading || isAppleLoading"
                        @click="handleGoogleRegister">
                        <v-icon size="20" class="me-3">mdi-google</v-icon>
                        {{ $t('register.googleBtn') }}
                    </v-btn>

                    <v-btn class="social-btn apple-btn" elevation="0" variant="outlined" size="large" block
                        :loading="isAppleLoading" :disabled="isGoogleLoading || isAppleLoading"
                        @click="handleAppleRegister">
                        <v-icon size="20" class="me-3">mdi-apple</v-icon>
                        {{ $t('register.appleBtn') }}
                    </v-btn>
                </div>

                <!-- מפריד -->
                <div class="divider-section">
                    <v-divider></v-divider>
                    <span class="divider-text">{{ $t('register.or') }}</span>
                    <v-divider></v-divider>
                </div>

                <!-- טופס הרשמה -->
                <v-form ref="form" v-model="valid">
                    <div class="form-group">
                        <label class="field-label">{{ $t('register.email') }} <span class="required">{{
                            $t('register.required') }}</span></label>
                        <v-text-field v-model="email" variant="outlined" density="comfortable"
                            :placeholder="$t('register.emailPlaceholder')" persistent-placeholder hide-details
                            class="custom-field" />
                    </div>

                    <div class="form-group">
                        <label class="field-label">{{ $t('register.phone') }} <span class="required">{{
                            $t('register.required') }}</span></label>
                        <v-text-field v-model="phone" variant="outlined" density="comfortable"
                            :placeholder="$t('register.phonePlaceholder')" persistent-placeholder hide-details
                            class="custom-field" type="tel" />
                    </div>

                    <div class="form-group">
                        <label class="field-label">{{ $t('register.password') }} <span class="required">{{
                            $t('register.required')
                                }}</span></label>
                        <v-text-field v-model="password" :type="showPassword ? 'text' : 'password'" variant="outlined"
                            density="comfortable" :placeholder="$t('register.passwordPlaceholder')"
                            persistent-placeholder hide-details class="custom-field">
                            <template v-slot:append-inner>
                                <v-icon @click="showPassword = !showPassword" size="20" class="password-toggle">
                                    {{ showPassword ? 'mdi-eye-off' : 'mdi-eye' }}
                                </v-icon>
                            </template>
                        </v-text-field>
                    </div>

                    <v-btn color="success" class="register-btn" size="large" block elevation="0"
                        :disabled="!valid || !acceptedTerms || loading" :loading="loading" @click="registerManual">
                        {{ $t('register.registerBtn') }}
                    </v-btn>

                    <div class="terms-section">
                        <v-checkbox v-model="acceptedTerms" :rules="[rules.accepted]" hide-details density="compact"
                            class="terms-checkbox">
                            <template #label>
                                <span class="terms-text">
                                    {{ $t('register.termsText') }}
                                    <a href="#" @click.prevent="showPrivacy" class="link-text">{{
                                        $t('register.privacyLink') }}</a>
                                </span>
                            </template>
                        </v-checkbox>
                    </div>

                    <div class="login-redirect">
                        <span class="login-text">{{ $t('register.hasAccount') }}</span>
                        <router-link to="/login" class="login-link">{{ $t('register.loginNow') }}</router-link>
                    </div>
                </v-form>
            </div>
        </v-card>

        <!-- תנאי שימוש -->
        <v-dialog v-model="dialogTerms" max-width="600" class="custom-dialog">
            <v-card>
                <v-card-title class="dialog-title">{{ $t('register.termsDialog.title') }}</v-card-title>
                <v-card-text class="dialog-content">{{ $t('register.termsDialog.content') }}</v-card-text>
                <v-card-actions class="dialog-actions">
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="dialogTerms = false">{{ $t('register.termsDialog.close') }}</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

    </v-container>
</template>

<script setup>
import { ref, computed, nextTick, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { useAuthStore } from '@/stores/auth'
import { useGoogleAuth } from '@/composables/useGoogleAuth'
import { useAppleAuth } from '@/composables/useAppleAuth'
import { fetchApi } from '@/plugins/axios'
import { saveToken, saveUser, saveSubscription, savePolicyAccepted } from '@/utils/tokenStorage'

const router = useRouter()
const route = useRoute()
const { t } = useI18n()
const { showSnackbar } = useSnackbar()
const authStore = useAuthStore()
const { loginWithGoogle, isLoading: isGoogleLoading } = useGoogleAuth()
const { loginWithApple, isLoading: isAppleLoading } = useAppleAuth()

function handleGoogleRegister() {
    if (!acceptedTerms.value) {
        showSnackbar(t('register.validation.acceptTerms'), 'warning')
        return
    }
    savePolicyAccepted()
    loginWithGoogle()
}

function handleAppleRegister() {
    if (!acceptedTerms.value) {
        showSnackbar(t('register.validation.acceptTerms'), 'warning')
        return
    }
    savePolicyAccepted()
    loginWithApple()
}

const email = ref('')
const password = ref('')
const phone = ref('')
const showPassword = ref(false)
const acceptedTerms = ref(false)
const acceptedPrivacy = ref(false)
const valid = ref(false)
const loading = ref(false)
const isLoading = ref(false)
const errorMessage = ref('')

const emailTouched = ref(false)
const passwordTouched = ref(false)

const dialogTerms = ref(false)

// Verification code
const showVerification = ref(false)
const showSuccess = ref(false)
const verificationCode = ref(['', '', '', '', '', ''])
const codeInputs = ref([])

const isCodeComplete = computed(() => {
    return verificationCode.value.every(digit => digit !== '')
})

// Validation computed properties
const isEmailValid = computed(() => {
    if (!email.value) return false
    return /.+@.+\..+/.test(email.value)
})

const isPasswordValid = computed(() => {
    if (!password.value) return false
    return password.value.length >= 6
})

const isPhoneValid = computed(() => {
    return phone.value.trim().length >= 9
})

const emailError = computed(() => {
    if (!email.value) return t('register.validation.required')
    if (!isEmailValid.value) return t('register.validation.invalidEmail')
    return ''
})

const passwordError = computed(() => {
    if (!password.value) return t('register.validation.required')
    if (!isPasswordValid.value) return t('register.validation.minPassword')
    return ''
})

const rules = {
    required: v => !!v || true,
    email: v => /.+@.+\..+/.test(v) || true,
    min: v => (v && v.length >= 6) || true,
    accepted: v => v || t('register.validation.acceptTerms')
}

// Handle Apple callback from server redirect
onMounted(async () => {
    const appleToken = route.query.apple_token
    const appleUserStr = route.query.apple_user

    if (appleToken && appleUserStr) {
        isLoading.value = true
        try {
            const appleUser = JSON.parse(decodeURIComponent(appleUserStr))

            // Save token and user data
            authStore.token = appleToken
            await saveToken(appleToken)

            authStore.user = {
                id: String(appleUser.id),
                email: appleUser.email,
                name: appleUser.name,
                role: appleUser.role,
                status: 'active',
            }
            authStore.permissions = appleUser.permissions || []
            authStore.subscription = appleUser.subscription || null

            await saveUser(authStore.user)
            if (authStore.subscription) {
                await saveSubscription(authStore.subscription)
            }

            // Clean URL
            await router.replace('/register')

            // Navigate to home or admin
            await router.push(authStore.isAdmin ? '/admin' : '/')
        } catch (error) {
            console.error('Error processing Apple callback:', error)
            showSnackbar(t('register.error'), 'error')
        } finally {
            isLoading.value = false
        }
    }
})



function showTerms() {
    dialogTerms.value = true
}

function showPrivacy() {
    router.push('/policy')
}

async function registerManual() {
    if (!valid.value || !acceptedTerms.value) return

    if (!isEmailValid.value) {
        showSnackbar(t('register.validation.invalidEmail'), 'error')
        return
    }
    if (!isPhoneValid.value) {
        showSnackbar(t('register.validation.invalidPhone'), 'error')
        return
    }
    if (!isPasswordValid.value) {
        showSnackbar(t('register.validation.minPassword'), 'error')
        return
    }

    loading.value = true
    errorMessage.value = ''

    try {
        const response = await fetchApi('api/register/send-otp', {
            method: 'POST',
            data: {
                email: email.value,
                phone_mobile: phone.value,
                password: password.value
            }
        })

        if (response.status) {
            // OTP נשלח בהצלחה
            showVerification.value = true
            nextTick(() => {
                if (codeInputs.value[0]) {
                    codeInputs.value[0].focus()
                }
            })
        } else {
            // שגיאה
            if (response.message === 'Already registered') {
                showSnackbar(t('register.errors.alreadyRegistered'), 'error')
            } else {
                errorMessage.value = response.message || t('register.errors.sendOtpFailed')
                showSnackbar(errorMessage.value, 'error')
            }
        }
    } catch (error) {
        console.error('Registration error:', error)
        showSnackbar(t('register.errors.communicationError'), 'error')
    } finally {
        loading.value = false
    }
}

function handleCodeInput(index, event) {
    const value = event.target.value

    // רק ספרות
    if (!/^[0-9]$/.test(value)) {
        verificationCode.value[index] = ''
        return
    }

    verificationCode.value[index] = value

    // מעבר לשדה הבא
    if (value && index < 5) {
        codeInputs.value[index + 1]?.focus()
    }
}

function handleKeyDown(index, event) {
    // Backspace - מעבר לשדה הקודם
    if (event.key === 'Backspace' && !verificationCode.value[index] && index > 0) {
        codeInputs.value[index - 1]?.focus()
    }

    // Arrow keys navigation
    if (event.key === 'ArrowLeft' && index < 5) {
        event.preventDefault()
        codeInputs.value[index + 1]?.focus()
    }
    if (event.key === 'ArrowRight' && index > 0) {
        event.preventDefault()
        codeInputs.value[index - 1]?.focus()
    }
}

function handlePaste(event) {
    event.preventDefault()
    const pasteData = event.clipboardData.getData('text').trim()

    if (/^[0-9]{6}$/.test(pasteData)) {
        verificationCode.value = pasteData.split('')
        codeInputs.value[5]?.focus()
    }
}

async function verifyCode() {
    const code = verificationCode.value.join('')

    if (code.length !== 6) return

    loading.value = true
    errorMessage.value = ''

    try {
        const response = await fetchApi('api/register/verify-otp', {
            method: 'POST',
            data: {
                email: email.value,
                otp: code
            }
        })

        if (response.status) {
            // אימות הצליח - הרשמה הושלמה
            showVerification.value = false
            showSuccess.value = true

            // מעבר לדף התחברות אחרי 2 שניות
            setTimeout(() => {
                router.push('/login')
            }, 2000)
        } else {
            // שגיאה באימות
            errorMessage.value = response.message || t('register.invalidOtp')
            alert(errorMessage.value)
            // נקה את הקוד
            verificationCode.value = ['', '', '', '', '', '']
            codeInputs.value[0]?.focus()
        }
    } catch (error) {
        console.error('Verification error:', error)
        errorMessage.value = t('common.serverCommunicationError')
        alert(errorMessage.value)
    } finally {
        loading.value = false
    }
}

function resendCode() {
    console.log('שליחת קוד מחדש ל:', email.value)
    verificationCode.value = ['', '', '', '', '', '']

    // שליחה מחדש
    registerManual()
}

function backToForm() {
    showVerification.value = false
    verificationCode.value = ['', '', '', '', '', '']
}
</script>

<style scoped>
.register-container {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.register-card {
    width: 400px;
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
    height: 48px;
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

    min-height: 92px;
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

/* כפתור הרשמה */
.register-btn {
    margin-top: 8px;
    margin-bottom: 20px;
    text-transform: none;
    font-size: 16px;
    font-weight: 600;
    letter-spacing: 0.3px;
    border-radius: 10px;
    height: 50px;
    background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%);
    color: #fff;
    transition: all 0.3s ease;
}

.register-btn:not(:disabled):hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(132, 250, 176, 0.4);
}

.register-btn:disabled {
    opacity: 0.5;
    background: #e0e0e0;
}

/* סעיף תנאים */
.terms-section {
    margin-top: 4px;
    display: flex;
    justify-content: center;
}

.terms-checkbox :deep(.v-label) {
    opacity: 1;
    font-size: 13px;
}

.terms-text {
    color: #666;
    font-size: 13px;
    line-height: 1.5;
}

.link-text {
    color: #667eea;
    text-decoration: underline;
    font-weight: 500;
    transition: color 0.2s ease;
}

.link-text:hover {
    color: #5568d3;
}

/* סעיף הפניה להתחברות */
.login-redirect {
    text-align: center;
    padding-top: 5px;
    border-top: 1px solid #f0f0f0;
}

.login-text {
    color: #666;
    font-size: 14px;
    margin-inline-end: 8px;
}

.login-link {
    color: #667eea;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    transition: color 0.2s ease;
}

.login-link:hover {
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

/* מסך אימות קוד */
.verification-section {
    text-align: center;
    padding: 20px 0;
}

.verification-header {
    margin-bottom: 40px;
}

.verification-title {
    font-size: 24px;
    font-weight: 700;
    color: #333;
    margin-bottom: 12px;
}

.verification-subtitle {
    font-size: 14px;
    color: #666;
    line-height: 1.6;
    margin: 0;
}

.code-inputs {
    display: flex;
    gap: 12px;
    justify-content: center;
    margin-bottom: 32px;
    direction: ltr;
}

.code-input {
    width: 50px;
    height: 60px;
    font-size: 24px;
    font-weight: 700;
    text-align: center;
    border: 2px solid #e0e0e0;
    border-radius: 12px;
    background-color: #f8f9fa;
    transition: all 0.3s ease;
    outline: none;
    color: #333;
}

.code-input:focus {
    border-color: #667eea;
    background-color: #fff;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.code-input:not(:placeholder-shown) {
    background-color: #fff;
    border-color: #84fab0;
}

.verification-actions {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.verify-btn {
    text-transform: none;
    font-size: 16px;
    font-weight: 600;
    letter-spacing: 0.3px;
    border-radius: 10px;
    height: 50px;
    background: linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%);
    color: #fff;
    transition: all 0.3s ease;
}

.verify-btn:not(:disabled):hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(132, 250, 176, 0.4);
}

.verify-btn:disabled {
    opacity: 0.5;
    background: #e0e0e0;
}

.resend-section {
    text-align: center;
    padding: 8px 0;
}

.resend-text {
    color: #666;
    font-size: 14px;
    margin-inline-end: 8px;
}

.resend-link {
    color: #667eea;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    transition: color 0.2s ease;
}

.resend-link:hover {
    color: #5568d3;
    text-decoration: underline;
}

.back-btn {
    color: #666;
    font-size: 14px;
    text-transform: none;
}

/* מסך הצלחה */
.success-section {
    text-align: center;
    padding: 60px 20px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}

.success-animation {
    margin-bottom: 24px;
    animation: scaleIn 0.5s ease-out;
}

@keyframes scaleIn {
    0% {
        transform: scale(0);
        opacity: 0;
    }

    50% {
        transform: scale(1.1);
    }

    100% {
        transform: scale(1);
        opacity: 1;
    }
}

.success-icon {
    filter: drop-shadow(0 4px 12px rgba(76, 175, 80, 0.3));
}

.success-title {
    font-size: 26px;
    font-weight: 700;
    color: #2e7d32;
    margin-bottom: 12px;
    animation: fadeInUp 0.6s ease-out 0.2s both;
}

.success-message {
    font-size: 15px;
    color: #666;
    line-height: 1.6;
    margin-bottom: 32px;
    animation: fadeInUp 0.6s ease-out 0.4s both;
}

@keyframes fadeInUp {
    0% {
        opacity: 0;
        transform: translateY(20px);
    }

    100% {
        opacity: 1;
        transform: translateY(0);
    }
}

.loading-dots {
    display: flex;
    gap: 8px;
    justify-content: center;
    animation: fadeInUp 0.6s ease-out 0.6s both;
}

.dot {
    width: 10px;
    height: 10px;
    background-color: #667eea;
    border-radius: 50%;
    animation: bounce 1.4s infinite ease-in-out both;
}

.dot:nth-child(1) {
    animation-delay: -0.32s;
}

.dot:nth-child(2) {
    animation-delay: -0.16s;
}

@keyframes bounce {

    0%,
    80%,
    100% {
        transform: scale(0);
        opacity: 0.5;
    }

    40% {
        transform: scale(1);
        opacity: 1;
    }
}

/* Responsive */
@media (max-width: 600px) {
    .register-card {
        padding: 32px 24px;
    }

    .field-label {
        font-size: 13px;
    }

    .social-btn {
        font-size: 14px;
    }

    .code-inputs {
        gap: 8px;
    }

    .code-input {
        width: 45px;
        height: 55px;
        font-size: 20px;
    }

    .verification-title {
        font-size: 20px;
    }
}
</style>
