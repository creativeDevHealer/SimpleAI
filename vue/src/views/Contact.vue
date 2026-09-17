<template>
    <v-container class="contact-container">
        <v-card class="contact-card" elevation="0">
            <div class="header-section">
                <v-icon size="60" color="primary" class="mb-4">mdi-phone-in-talk</v-icon>
                <h1 class="title">{{ $t('contact.title') }}</h1>
                <p class="subtitle">{{ $t('contact.subtitle') }}</p>
            </div>

            <v-form ref="contactForm" v-model="valid" @submit.prevent="submitContact">
                <div class="form-group">
                    <v-text-field v-model="form.name" :label="$t('contact.name')" variant="outlined"
                        density="comfortable" hide-details class="custom-field"></v-text-field>
                </div>

                <div class="form-group">
                    <v-text-field v-model="form.email" :label="$t('contact.email')" variant="outlined"
                        density="comfortable" type="email" hide-details class="custom-field"></v-text-field>
                </div>

                <!-- <div class="form-group">
                    <v-text-field v-model="form.phone" :label="$t('contact.phone')" variant="outlined"
                        density="comfortable" type="tel" class="custom-field"></v-text-field>
                </div> -->

                <div class="form-group">
                    <v-text-field v-model="form.subject" :label="$t('contact.subject')" variant="outlined"
                        density="comfortable" hide-details class="custom-field"></v-text-field>
                </div>

                <div class="form-group">
                    <v-textarea v-model="form.message" :label="$t('contact.message')" variant="outlined"
                        density="comfortable" rows="5" hide-details class="custom-field"></v-textarea>
                </div>

                <v-btn type="submit" color="primary" class="submit-btn" size="large" block elevation="0"
                    :disabled="!valid || loading" :loading="loading">
                    <v-icon start>mdi-send</v-icon>
                    {{ $t('contact.send') }}
                </v-btn>

                <div class="back-section">
                    <router-link to="/" class="back-link">
                        <v-icon size="16" class="me-1">mdi-arrow-left</v-icon>
                        {{ t('common.backToHome') }}
                    </router-link>
                </div>
            </v-form>
        </v-card>
    </v-container>
</template>

<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { fetchApi } from '@/plugins/axios'

const router = useRouter()
const { t } = useI18n()
const { showSnackbar } = useSnackbar()

const contactForm = ref(null)
const valid = ref(false)
const loading = ref(false)

const form = ref({
    name: '',
    email: '',
    phone: '',
    subject: '',
    message: ''
})

const rules = {
    required: value => !!value || t('contact.required'),
    email: value => {
        const pattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
        return pattern.test(value) || t('contact.invalidEmail')
    }
}

const submitContact = async () => {
    if (!valid.value) return

    loading.value = true
    try {
        const response = await fetchApi('/api/contact', {
            method: 'POST',
            data: form.value
        })

        if (response.status === 'success' || response.status === true) {
            showSnackbar(t('contact.success'), 'success')
            // Reset form
            form.value = {
                name: '',
                email: '',
                phone: '',
                subject: '',
                message: ''
            }
            contactForm.value.reset()
            setTimeout(() => {
                router.push('/')
            }, 1500)
        } else {
            showSnackbar(response.message || t('contact.error'), 'error')
        }
    } catch (error) {
        console.error('Contact submission error:', error)
        showSnackbar(t('contact.error'), 'error')
    } finally {
        loading.value = false
    }
}
</script>

<style scoped>
.contact-container {
    max-width: 480px;
    margin: 0 auto;
    padding: 20px 15px;
}

.contact-card {
    width: 100%;
    padding: 30px 24px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.10);
    border: 1.5px solid #e0e0e0;
}

.header-section {
    text-align: center;
    margin-bottom: 24px;
}

.title {
    font-size: 24px;
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 8px;
}

.subtitle {
    font-size: 14px;
    color: #666;
    line-height: 1.5;
}

/* שדות טופס */
.form-group {
    margin-bottom: 12px;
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

.custom-field :deep(.v-field__input),
.custom-field :deep(textarea) {
    padding: 12px 16px;
    min-height: 48px;
}

/* כפתור שליחה */
.submit-btn {
    margin-top: 12px;
    margin-bottom: 16px;
    text-transform: none;
    font-size: 15px;
    font-weight: 600;
    letter-spacing: 0.3px;
    border-radius: 10px;
    height: 48px;
    background: #4CAF50;
    color: #fff;
    transition: all 0.3s ease;
}

.submit-btn:not(:disabled):hover {
    background: #45a049;
}

.submit-btn:disabled {
    opacity: 0.5;
    background: #e0e0e0;
}

/* סעיף חזרה */
.back-section {
    text-align: center;
    padding-top: 12px;
    border-top: 1px solid #f0f0f0;
}

.back-link {
    color: #4CAF50;
    font-size: 14px;
    font-weight: 500;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    transition: color 0.2s ease;
}

.back-link:hover {
    color: #45a049;
    text-decoration: underline;
}

/* Responsive */
@media (max-width: 600px) {
    .contact-card {
        padding: 24px 20px;
    }

    .title {
        font-size: 22px;
    }
}
</style>
