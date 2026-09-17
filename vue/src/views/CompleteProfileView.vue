<template>
    <v-container class="complete-profile-container">
        <v-card class="complete-profile-card" elevation="0">

            <div class="logo-section">
                <img src="@/assets/logo_white.png" alt="Logo" class="login-logo" />
            </div>

            <div class="header-section">
                <h2 class="page-title">{{ $t('completeProfile.title') }}</h2>
                <p class="page-subtitle">{{ $t('completeProfile.subtitle') }}</p>
            </div>

            <div class="form-group">
                <label class="field-label">{{ $t('completeProfile.phone') }} <span class="required">*</span></label>
                <v-text-field v-model="phone" variant="outlined" density="comfortable"
                    :placeholder="$t('completeProfile.phonePlaceholder')" persistent-placeholder hide-details
                    class="custom-field" type="tel" autofocus />
            </div>

            <v-btn class="save-btn" size="large" block elevation="0" :disabled="!isPhoneValid || loading"
                :loading="loading" @click="savePhone">
                {{ $t('completeProfile.saveBtn') }}
            </v-btn>

            <v-btn class="logout-btn" variant="text" block :disabled="loading" @click="handleLogout">
                <v-icon size="18" class="me-2">mdi-logout</v-icon>
                {{ $t('completeProfile.logout') }}
            </v-btn>

        </v-card>
    </v-container>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { useAuthStore } from '@/stores/auth'
import { fetchApi } from '@/plugins/axios'
import { saveUser } from '@/utils/tokenStorage'

const router = useRouter()
const { t } = useI18n()
const { showSnackbar } = useSnackbar()
const authStore = useAuthStore()

const phone = ref('')
const loading = ref(false)

const isPhoneValid = computed(() => phone.value.trim().length >= 9)

async function handleLogout() {
    try {
        await authStore.logout()
    } catch (e) {
        console.error('Logout error:', e)
    }
    await router.push('/login')
}

async function savePhone() {
    if (!isPhoneValid.value) return

    loading.value = true
    try {
        const formData = new FormData()
        formData.append('phone_mobile', phone.value.trim())

        const response = await fetchApi('api/profile/update', {
            method: 'POST',
            data: formData,
        })

        if (response.status) {
            authStore.user = { ...authStore.user, phone_mobile: phone.value.trim() }
            await saveUser(authStore.user)
            showSnackbar(t('completeProfile.success'), 'success')
            await router.push('/')
        } else {
            showSnackbar(response.message || t('completeProfile.error'), 'error')
        }
    } catch (error) {
        console.error('Complete profile error:', error)
        showSnackbar(t('completeProfile.error'), 'error')
    } finally {
        loading.value = false
    }
}
</script>

<style scoped>
.complete-profile-container {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 100vh;
    padding: 20px;
}

.complete-profile-card {
    width: 400px;
    padding: 40px 32px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

.logo-section {
    box-shadow: 0px 1px 20px 5px #47474729;
    background: linear-gradient(181deg, #c0ef00 0%, #6abd18 100%);
    width: fit-content;
    padding: 14px 30px 18px;
    margin: auto;
    margin-bottom: 30px;
    border-radius: 110px;
    border: 2px solid #ffffffe3;
}

.login-logo {
    width: 90px;
    height: auto;
}

.header-section {
    text-align: center;
    margin-bottom: 28px;
}

.icon-wrap {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea, #764ba2);
    margin-bottom: 14px;
}

.page-title {
    font-size: 22px;
    font-weight: 700;
    color: #1a1a2e;
    margin-bottom: 8px;
}

.page-subtitle {
    font-size: 14px;
    color: #666;
    line-height: 1.6;
    margin: 0;
}

.form-group {
    min-height: 80px;
    margin-bottom: 8px;
}

.field-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 8px;
    text-align: start;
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

.custom-field :deep(.v-field__input) {
    padding: 12px 16px;
    min-height: 48px;
}

.save-btn {
    margin-top: 8px;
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

.save-btn:not(:disabled):hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(132, 250, 176, 0.4);
}

.save-btn:disabled {
    opacity: 0.5;
    background: #e0e0e0;
}

.logout-btn {
    margin-top: 12px;
    text-transform: none;
    font-size: 14px;
    font-weight: 500;
    color: #888;
    letter-spacing: 0;
}

.logout-btn:hover {
    color: #dc3545;
}
</style>
