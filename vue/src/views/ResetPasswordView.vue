<template>
    <v-container class="reset-container">
        <v-card class="reset-card" elevation="0">
            <div class="header-section">
                <v-icon size="60" color="primary" class="mb-4">mdi-lock-reset</v-icon>
                <h1 class="title">{{ $t('resetPassword.title') }}</h1>
                <p class="subtitle">{{ isVerified ? $t('resetPassword.subtitle') : $t('resetPassword.verifySubtitle') }}
                </p>
            </div>

            <!-- שלב 1: אימות קוד -->
            <v-form v-if="!isVerified" ref="codeForm" v-model="codeValid" @submit.prevent="verifyCode">
                <div class="form-group">
                    <v-text-field v-model="verificationCode" variant="outlined" density="comfortable"
                        :label="$t('resetPassword.verificationCode')" :placeholder="$t('resetPassword.codePlaceholder')"
                        persistent-placeholder hide-details class="custom-field code-field" maxlength="6"
                        inputmode="numeric" />
                </div>

                <v-btn type="submit" color="primary" class="reset-btn" size="large" block elevation="0"
                    :disabled="!isCodeValid || isLoading" :loading="isLoading">
                    {{ $t('resetPassword.verifyBtn') }}
                </v-btn>

                <div class="back-section">
                    <router-link to="/login" class="back-link">
                        <v-icon size="16" class="me-1">mdi-arrow-left</v-icon>
                        {{ $t('resetPassword.backToLogin') }}
                    </router-link>
                </div>
            </v-form>

            <!-- שלב 2: החלפת סיסמה -->
            <v-form v-else ref="form" v-model="valid" @submit.prevent="resetPassword">
                <div class="form-group">
                    <v-text-field v-model="password" :type="showPassword ? 'text' : 'password'" variant="outlined"
                        density="comfortable" :label="$t('resetPassword.newPassword')"
                        :placeholder="$t('resetPassword.passwordPlaceholder')" persistent-placeholder hide-details
                        class="custom-field">
                        <template v-slot:append-inner>
                            <v-icon @click="showPassword = !showPassword" size="20" class="password-toggle">
                                {{ showPassword ? 'mdi-eye-off' : 'mdi-eye' }}
                            </v-icon>
                        </template>
                    </v-text-field>
                </div>

                <div class="form-group">
                    <v-text-field v-model="confirmPassword" :type="showConfirmPassword ? 'text' : 'password'"
                        variant="outlined" density="comfortable" :label="$t('resetPassword.confirmPassword')"
                        :placeholder="$t('resetPassword.confirmPlaceholder')" persistent-placeholder hide-details
                        class="custom-field">
                        <template v-slot:append-inner>
                            <v-icon @click="showConfirmPassword = !showConfirmPassword" size="20"
                                class="password-toggle">
                                {{ showConfirmPassword ? 'mdi-eye-off' : 'mdi-eye' }}
                            </v-icon>
                        </template>
                    </v-text-field>
                </div>

                <v-btn type="submit" color="primary" class="reset-btn" size="large" block elevation="0"
                    :disabled="!valid || isLoading" :loading="isLoading">
                    {{ $t('resetPassword.resetBtn') }}
                </v-btn>

                <div class="back-section">
                    <router-link to="/login" class="back-link">
                        <v-icon size="16" class="me-1">mdi-arrow-left</v-icon>
                        {{ $t('resetPassword.backToLogin') }}
                    </router-link>
                </div>
            </v-form>
        </v-card>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { fetchApi } from '@/plugins/axios'

const router = useRouter()
const route = useRoute()
const { t } = useI18n()
const { showSnackbar } = useSnackbar()

const email = ref('')
const verificationCode = ref('')
const password = ref('')
const confirmPassword = ref('')
const showPassword = ref(false)
const showConfirmPassword = ref(false)
const valid = ref(false)
const codeValid = ref(false)
const isLoading = ref(false)
const token = ref('')
const isVerified = ref(false)

const passwordTouched = ref(false)
const confirmTouched = ref(false)
const codeTouched = ref(false)

// Validation computed properties
const isCodeValid = computed(() => {
    if (!verificationCode.value) return false
    return verificationCode.value.length === 6 && /^\d+$/.test(verificationCode.value)
})

const isPasswordValid = computed(() => {
    if (!password.value) return false
    return password.value.length >= 6
})

const isConfirmValid = computed(() => {
    if (!confirmPassword.value) return false
    return confirmPassword.value === password.value
})

const codeError = computed(() => {
    if (!verificationCode.value) return t('resetPassword.validation.required')
    if (!isCodeValid.value) return t('resetPassword.validation.invalidCode')
    return ''
})

const passwordError = computed(() => {
    if (!password.value) return t('resetPassword.validation.required')
    if (!isPasswordValid.value) return t('resetPassword.validation.minPassword')
    return ''
})

const confirmError = computed(() => {
    if (!confirmPassword.value) return t('resetPassword.validation.required')
    if (!isConfirmValid.value) return t('resetPassword.validation.passwordMatch')
    return ''
})

const rules = {
    required: v => !!v || true,
    codeLength: v => (v && v.length === 6 && /^\d+$/.test(v)) || true,
    min: v => (v && v.length >= 6) || true,
    match: v => v === password.value || true
}

onMounted(async () => {
    email.value = route.query.email || ''

    if (!email.value) {
        showSnackbar(t('resetPassword.noEmail'), 'error')
        router.push('/login')
        return
    }
})

async function verifyCode() {
    if (!codeValid.value) return

    isLoading.value = true
    try {
        const data = await fetchApi('api/password/verify-code', {
            method: 'POST',
            data: {
                email: email.value,
                code: verificationCode.value
            }
        })

        if (data.status) {
            token.value = data.token
            isVerified.value = true
            showSnackbar(t('resetPassword.codeVerified'), 'success')
        } else {
            showSnackbar(data.message || t('resetPassword.invalidCode'), 'error')
        }
    } catch (error) {
        console.error('Code verification error:', error)
        showSnackbar(t('resetPassword.verificationError'), 'error')
    } finally {
        isLoading.value = false
    }
}

async function resetPassword() {
    if (!valid.value) return

    isLoading.value = true
    try {
        const data = await fetchApi('api/password/reset', {
            method: 'POST',
            data: {
                email: email.value,
                code: verificationCode.value,
                password: password.value
            }
        })

        if (data.status) {
            showSnackbar(t('resetPassword.success'), 'success')
            router.push('/login')
        } else {
            showSnackbar(data.message || t('resetPassword.error'), 'error')
        }
    } catch (error) {
        console.error('Reset password error:', error)
        showSnackbar(t('resetPassword.error'), 'error')
    } finally {
        isLoading.value = false
    }
}
</script>

<style scoped>
.reset-container {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.reset-card {
    max-width: 480px;
    width: 100%;
    padding: 50px 40px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

.header-section {
    text-align: center;
    margin-bottom: 40px;
}

.title {
    font-size: 28px;
    font-weight: 700;
    color: #333;
    margin-bottom: 12px;
}

.subtitle {
    font-size: 15px;
    color: #666;
    line-height: 1.6;
}

/* שדות טופס */
.form-group {
    margin-bottom: 20px;
}

.error-message {
    color: #dc3545;
    font-size: 12px;
    margin-top: 4px;
    padding-inline-start: 4px;
    text-align: start;
    min-height: 18px;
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

/* שדה קוד אימות */
.code-field :deep(.v-field__input) {
    text-align: center;
    font-size: 24px;
    font-weight: bold;
    letter-spacing: 8px;
    font-family: 'Courier New', monospace;
}

/* כפתור איפוס */
.reset-btn {
    margin-top: 8px;
    margin-bottom: 24px;
    text-transform: none;
    font-size: 16px;
    font-weight: 600;
    letter-spacing: 0.3px;
    border-radius: 10px;
    height: 50px;
    background: linear-gradient(135deg, #84fab0, #8fd3f4);
    color: #fff;
    transition: all 0.3s ease;
}

.reset-btn:not(:disabled):hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
}

.reset-btn:disabled {
    opacity: 0.5;
    background: #e0e0e0;
}

/* סעיף חזרה */
.back-section {
    text-align: center;
    padding-top: 16px;
    border-top: 1px solid #f0f0f0;
}

.back-link {
    color: #667eea;
    font-size: 14px;
    font-weight: 500;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    transition: color 0.2s ease;
}

.back-link:hover {
    color: #5568d3;
    text-decoration: underline;
}

/* Responsive */
@media (max-width: 600px) {
    .reset-card {
        padding: 40px 28px;
    }

    .title {
        font-size: 24px;
    }

    .subtitle {
        font-size: 14px;
    }
}
</style>
