<template>
    <div class="report-type-wrapper">
        <v-container class="report-type-container">
            <!-- Header Section -->
            <div class="welcome-header">
                <h1 class="welcome-title">{{ $t('reportType.selectType') }}</h1>
                <p class="welcome-subtitle">{{ $t('reportType.selectTypeSubtitle') }}</p>
            </div>

            <!-- Report Type Cards -->
            <div v-if="canCreate" class="cards-wrapper">
                <!-- Inspection Report Card (דוח בדיקה) -->
                <div class="feature-card" @click="navigateTo('/report/base-info')">
                    <div class="card-content">
                        <div class="card-text">
                            <h2 class="card-title">{{ $t('reportType.inspectionReport.title') }}</h2>
                            <p class="card-description">{{ $t('reportType.inspectionReport.description') }}</p>
                        </div>
                        <div class="icon-wrapper green-icon">
                            <v-icon size="36" color="white">mdi-clipboard-check-outline</v-icon>
                        </div>
                    </div>
                </div>

                <!-- Response Report Card (דוח תגובה) -->
                <div class="feature-card" @click="navigateTo('/response-report/create')">
                    <div class="card-content">
                        <div class="card-text">
                            <h2 class="card-title">{{ $t('reportType.responseReport.title') }}</h2>
                            <p class="card-description">{{ $t('reportType.responseReport.description') }}</p>
                        </div>
                        <div class="icon-wrapper response-report-icon">
                            <v-icon size="36" color="white">mdi-message-reply-text-outline</v-icon>
                        </div>
                    </div>
                </div>

                <!-- Work Log Card (יומן עבודה) -->
                <div class="feature-card" @click="navigateTo('/work-log/create')">
                    <div class="card-content">
                        <div class="card-text">
                            <h2 class="card-title">{{ $t('reportType.workLog.title') }}</h2>
                            <p class="card-description">{{ $t('reportType.workLog.description') }}</p>
                        </div>
                        <div class="icon-wrapper work-log-icon">
                            <v-icon size="36" color="white">mdi-clipboard-text-clock-outline</v-icon>
                        </div>
                    </div>
                </div>

                <!-- Supervision Report Card (סיכום ממצאים) -->
                <div class="feature-card" @click="navigateTo('/supervision/create')">
                    <div class="card-content">
                        <div class="card-text">
                            <h2 class="card-title">{{ $t('reportType.supervisionReport.title') }}</h2>
                            <p class="card-description">{{ $t('reportType.supervisionReport.description') }}</p>
                        </div>
                        <div class="icon-wrapper supervision-icon">
                            <v-icon size="36" color="white">mdi-magnify-scan</v-icon>
                        </div>
                    </div>
                </div>

                <!-- Meeting Summary Card (סיכום פגישה) -->
                <div class="feature-card" @click="navigateTo('/meeting-summary/create')">
                    <div class="card-content">
                        <div class="card-text">
                            <h2 class="card-title">{{ $t('reportType.meetingSummary.title') }}</h2>
                            <p class="card-description">{{ $t('reportType.meetingSummary.description') }}</p>
                        </div>
                        <div class="icon-wrapper meeting-summary-icon">
                            <v-icon size="36" color="white">mdi-account-group-outline</v-icon>
                        </div>
                    </div>
                </div>
            </div>

            <!-- No create permission: clean message -->
            <div v-else class="no-permission-box">
                <v-icon size="56" color="#c0c4cc">mdi-lock-outline</v-icon>
                <h2 class="no-permission-title">{{ $t('reportType.noCreatePermission.title') }}</h2>
                <p class="no-permission-text">{{ $t('reportType.noCreatePermission.description') }}</p>
            </div>
        </v-container>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useSnackbar } from '@/composables/useSnackbar'

const router = useRouter()
const { t } = useI18n()
const authStore = useAuthStore()
const { showSnackbar } = useSnackbar()

const canCreate = computed(() => authStore.canCreateReports)

const navigateTo = (path) => {
    if (!canCreate.value) {
        showSnackbar(t('reportType.noCreatePermission.description'), 'warning')
        return
    }
    router.push(path)
}
</script>

<style scoped>
.report-type-wrapper {
    padding: 20px 0 40px;
}

.no-permission-box {
    max-width: 480px;
    margin: 40px auto 0;
    padding: 48px 28px;
    text-align: center;
    background: #ffffff;
    border: 1px solid #eef0f3;
    border-radius: 18px;
    box-shadow: 0 6px 24px rgba(0, 0, 0, 0.05);
}

.no-permission-title {
    margin: 18px 0 8px;
    font-size: 20px;
    font-weight: 700;
    color: #2c3e50;
}

.no-permission-text {
    font-size: 15px;
    color: #7a8290;
    line-height: 1.6;
}

.report-type-container {
    max-width: 98%;
    margin: 0 auto;
    padding: 0 15px;
}

.welcome-header {
    text-align: center;
    margin-bottom: 40px;
    padding-top: 20px;
}

.welcome-title {
    font-size: 28px;
    font-weight: bold;
    color: #2c3e50;
    line-height: 1.4;

}

.welcome-subtitle {
    font-size: 16px;
    color: #666;
    margin: 0;
}

.cards-wrapper {
    display: flex;
    flex-direction: column;
    gap: 5px;
    margin-bottom: 24px;
}

.feature-card {
    background: white;
    border-radius: 50px;
    cursor: pointer;
    transition: all 0.3s ease;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.10);
    border: 1.5px solid #e0e0e0;
    margin-bottom: 8px;
}

.feature-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
}

.feature-card:active {
    transform: scale(0.98);
}

.card-content {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    padding: 15px 15px 15px 25px;
    gap: 16px;
    position: relative;
    padding-inline-start: 85px;
}

.card-text {
    flex: 1;
    text-align: start;
}

.card-title {
    font-size: 19px;
    font-weight: 700;
    color: #2c3e50;
    border-bottom: 1.5px solid #e0e0e0;
}

.card-description {
    font-size: 14px;
    color: #7a7a7a;
    line-height: 1.6;
    margin: 0;
}

.icon-wrapper {
    width: 70px;
    height: 70px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    position: absolute;
    /* Start side: the text leaves room for the icon there (padding-inline-start) */
    inset-inline-start: 4px;
    top: 50%;
    transform: translateY(-50%);
    z-index: 2;
    padding: 15px;
}

.green-icon {
    background: linear-gradient(135deg, #81c784 0%, #66bb6a 100%);
}

.response-report-icon {
    background: linear-gradient(135deg, #7986cb 0%, #5c6bc0 100%);
}

.work-log-icon {
    background: linear-gradient(135deg, #FF8A65 0%, #F4511E 100%);
}

.supervision-icon {
    background: linear-gradient(135deg, #26C6DA 0%, #00838F 100%);
}

.meeting-summary-icon {
    background: linear-gradient(135deg, #5c6bc0 0%, #3949ab 100%);
}

/* Tablet/Desktop adjustments */
@media (min-width: 600px) {
    .report-type-container {
        max-width: 480px;
    }

    .welcome-title {
        font-size: 32px;
    }

    .welcome-subtitle {
        font-size: 18px;
    }

    .card-title {
        font-size: 24px;
    }

    .card-description {
        font-size: 15px;
    }
}
</style>
