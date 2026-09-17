<template>
    <div v-if="authStore.isImpersonating" class="impersonation-banner">
        <div class="impersonation-content">
            <v-icon size="20" color="white" class="me-2">mdi-account-switch</v-icon>
            <span class="impersonation-text">
                {{ t('impersonation.signedInAs') }}: <strong>{{ authStore.user?.name || authStore.user?.email }}</strong>
            </span>
            <button class="impersonation-exit-btn" @click="exitImpersonation" :disabled="exiting">
                <v-icon size="16" class="me-1">mdi-logout</v-icon>
                {{ t('impersonation.backToAdmin') }}
            </button>
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'

const { t } = useI18n()
const authStore = useAuthStore()
const exiting = ref(false)

const exitImpersonation = async () => {
    exiting.value = true
    try {
        await authStore.stopImpersonation()
    } catch (err) {
        console.error('Failed to stop impersonation:', err)
    } finally {
        exiting.value = false
    }
}
</script>

<style scoped>
.impersonation-banner {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    z-index: 9999;
    background: linear-gradient(135deg, #ff6f00 0%, #e65100 100%);
    color: white;
    padding: 8px 16px;
    box-shadow: 0 2px 8px rgba(230, 81, 0, 0.4);
}

.impersonation-content {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    max-width: 1200px;
    margin: 0 auto;
}

.impersonation-text {
    font-size: 14px;
    font-weight: 500;
}

.impersonation-exit-btn {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 4px 14px;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    border: 1.5px solid rgba(255, 255, 255, 0.6);
    background: rgba(255, 255, 255, 0.15);
    color: white;
    font-family: inherit;
    transition: all 0.2s ease;
    margin-inline-start: 8px;
}

.impersonation-exit-btn:hover {
    background: rgba(255, 255, 255, 0.3);
    border-color: white;
}

.impersonation-exit-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
</style>
