<template>
    <v-container class="policy-container">
        <v-card class="policy-card" elevation="0">
            <!-- כפתור חזרה -->
            <div class="header-section">
                <v-btn icon variant="text" @click="goBack" class="back-button">
                    <v-icon>mdi-arrow-left</v-icon>
                </v-btn>
                <h1 class="policy-title">{{ $t('policy.title') }}</h1>
            </div>

            <!-- Loading -->
            <div v-if="loading" class="loading-section">
                <v-progress-circular indeterminate color="primary" size="64"></v-progress-circular>
                <p class="loading-text">{{ $t('policy.loading') }}</p>
            </div>

            <!-- Error -->
            <div v-else-if="error" class="error-section">
                <v-icon size="64" color="error">mdi-alert-circle-outline</v-icon>
                <p class="error-text">{{ error }}</p>
                <v-btn color="primary" variant="outlined" @click="loadPolicy">
                    {{ $t('policy.retry') }}
                </v-btn>
            </div>

            <!-- Content -->
            <div v-else class="policy-content" v-html="policyContent"></div>
        </v-card>
    </v-container>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { fetchApi } from '@/plugins/axios'

const router = useRouter()
const { t } = useI18n()

const loading = ref(true)
const error = ref('')
const policyContent = ref('')

onMounted(() => {
    loadPolicy()
})

async function loadPolicy() {
    loading.value = true
    error.value = ''

    try {
        const response = await fetchApi('api/settings/site_policy', {
            method: 'GET'
        })

        if (response.status && response.data?.setting_value) {
            policyContent.value = response.data.setting_value
        } else {
            error.value = response.message || t('policy.notFound')
        }
    } catch (err) {
        console.error('Error loading policy:', err)
        error.value = t('policy.loadError')
    } finally {
        loading.value = false
    }
}

function goBack() {
    router.back()
}
</script>

<style scoped>
.policy-container {
    display: flex;
    align-items: flex-start;
    justify-content: center;
    padding: 20px;
    min-height: 100vh;
}

.policy-card {
    width: 100%;
    max-width: 900px;
    padding: 32px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
}

.header-section {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 32px;
    padding-bottom: 16px;
    border-bottom: 2px solid #f0f0f0;
}

.back-button {
    color: #666;
}

.policy-title {
    font-size: 28px;
    font-weight: 700;
    color: #333;
    margin: 0;
}

.loading-section {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 80px 20px;
    gap: 20px;
}

.loading-text {
    font-size: 16px;
    color: #666;
    margin: 0;
}

.error-section {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 80px 20px;
    gap: 20px;
}

.error-text {
    font-size: 16px;
    color: #d32f2f;
    margin: 0;
    text-align: center;
}

.policy-content {
    padding: 24px;
    background: #fafbfc;
    border-radius: 12px;
    border: 1px solid #e8eaed;
    font-size: 15px;
    line-height: 1.8;
    color: #444;
}

/* כותרות */
.policy-content :deep(h1) {
    font-size: 28px;
    font-weight: 700;
    color: #1a1a1a;
    margin-top: 0;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 3px solid #84fab0;
}

.policy-content :deep(h2) {
    font-size: 22px;
    font-weight: 600;
    color: #2c3e50;
    margin-top: 40px;
    margin-bottom: 16px;
    padding: 12px 16px;
    background: linear-gradient(90deg, #f8f9fa 0%, #ffffff 100%);
    border-inline-start: 4px solid #84fab0;
    border-radius: 4px;
}

.policy-content :deep(h3) {
    font-size: 16px;
    font-weight: 600;
    color: #34495e;
    margin-top: 28px;
    margin-bottom: 12px;
    padding-inline-start: 12px;
    border-inline-start: 3px solid #8fd3f4;
}

/* פסקאות */
.policy-content :deep(p) {
    margin-bottom: 20px;
    text-align: justify;
    line-height: 1.9;
    color: #555;
}

/* רשימות */
.policy-content :deep(ul),
.policy-content :deep(ol) {
    margin: 20px 0;
    padding-inline-start: 28px;
    background: #fafbfc;
    padding-block: 20px;
    padding-inline-end: 20px;
    border-radius: 8px;
    border-inline-start: 3px solid #e3e8ec;
}

.policy-content :deep(li) {
    margin-bottom: 12px;
    padding-inline-start: 8px;
    line-height: 1.8;
}

/* הדגשות */
.policy-content :deep(strong) {
    font-weight: 700;
    color: #2c3e50;
}

.policy-content :deep(em) {
    font-style: italic;
    color: #5a6c7d;
}

/* קישורים */
.policy-content :deep(a) {
    color: #667eea;
    text-decoration: none;
    border-bottom: 1px solid transparent;
    transition: all 0.3s ease;
}

.policy-content :deep(a:hover) {
    color: #5568d3;
    border-bottom-color: #667eea;
}

/* Responsive */
@media (max-width: 768px) {
    .policy-card {
        padding: 24px 20px;
    }

    .policy-title {
        font-size: 22px;
    }

    .policy-text {
        font-size: 14px;
        line-height: 1.8;
    }
}
</style>
