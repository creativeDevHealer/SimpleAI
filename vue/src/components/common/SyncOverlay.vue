<template>
    <Transition name="fade">
        <div v-if="show" class="sync-overlay">
            <div class="sync-content">
                <!-- אייקון 3D מסתובב -->
                <div class="sync-icon-wrapper">
                    <div class="sync-icon-3d" :class="iconClass">
                        <v-icon :icon="icon" size="80" class="rotating-icon"></v-icon>
                    </div>
                    <!-- גלים מסביב לאייקון -->
                    <div class="ripple-effect" v-for="i in 3" :key="i" :style="{ animationDelay: `${i * 0.3}s` }"></div>
                </div>

                <!-- טקסט דינמי -->
                <h2 class="sync-title">{{ title }}</h2>
                <p class="sync-message">{{ message }}</p>
                <p v-if="reportTitle" class="sync-report-name">{{ reportTitle }}</p>

                <!-- צ'קליסט שלבי סנכרון -->
                <div v-if="isOnline && syncSteps.length > 0" class="sync-checklist"
                    :class="{ 'sync-checklist--compact': detailActive }">
                    <div v-for="step in syncSteps" :key="step.id" class="sync-step" :class="step.status">
                        <!-- אייקון סטטוס -->
                        <div class="step-status-icon">
                            <v-icon v-if="step.status === 'completed'" color="success"
                                size="22">mdi-check-circle</v-icon>
                            <v-progress-circular v-else-if="step.status === 'in-progress'" indeterminate size="20"
                                width="2" color="primary" />
                            <v-icon v-else-if="step.status === 'error'" color="error"
                                size="22">mdi-alert-circle</v-icon>
                            <v-icon v-else color="grey-lighten-1" size="22">mdi-circle-outline</v-icon>
                        </div>

                        <!-- אייקון השלב -->
                        <v-icon :color="getStepIconColor(step.status)" size="20" class="step-icon">{{ step.icon
                            }}</v-icon>

                        <!-- תיאור השלב -->
                        <span class="step-label">{{ step.label }}</span>
                    </div>
                </div>

                <!-- חלון התקדמות רשומות - נפתח כשיש פירוט לשלב הנוכחי -->
                <Transition name="records-slide">
                    <!-- מצב Push לפי דוח: כרטיס דוח עם מיני-צ'קליסט לכל סוג פריט -->
                    <div v-if="isOnline && detailActive && isReportCentric" class="records-progress report-centric">
                        <div v-if="syncDetail.reportTitle" class="records-progress-report">{{ syncDetail.reportTitle }}
                        </div>
                        <div v-if="syncDetail.reportTotal > 0" class="records-progress-subtitle">
                            {{ t('sync.overlay.reportProgress', { index: syncDetail.reportIndex, total: syncDetail.reportTotal }) }}
                        </div>
                        <div class="report-items">
                            <div v-for="item in reportItems" :key="item.key" class="report-item" :class="item.status">
                                <div class="report-item-head">
                                    <div class="report-item-status">
                                        <v-icon v-if="item.status === 'completed'" color="success"
                                            size="18">mdi-check-circle</v-icon>
                                        <v-icon v-else-if="item.status === 'error'" color="error"
                                            size="18">mdi-alert-circle</v-icon>
                                        <v-progress-circular v-else indeterminate size="15" width="2" color="primary" />
                                    </div>
                                    <v-icon :color="item.status === 'completed' ? 'success' : 'primary'" size="18"
                                        class="report-item-icon">{{ item.icon }}</v-icon>
                                    <span class="report-item-label">{{ item.label }}</span>
                                    <span v-if="item.total > 0" class="report-item-count">{{ item.current }} / {{
                                        item.total }}</span>
                                </div>
                                <v-progress-linear :model-value="item.total > 0 ? (item.current / item.total) * 100 : 0"
                                    :color="item.status === 'error' ? 'error' : 'primary'" height="5" rounded
                                    class="report-item-bar" />
                            </div>
                        </div>
                    </div>
                    <!-- מצב פירוט קלאסי (תלויות / משיכה) -->
                    <div v-else-if="isOnline && detailActive" class="records-progress">
                        <!-- שם הדוח למעלה -->
                        <div v-if="syncDetail.label" class="records-progress-report">{{ syncDetail.label }}</div>
                        <!-- סוג הרשומה: sublabel אם קיים, אחרת שם השלב הפעיל -->
                        <div class="records-progress-header">{{ syncDetail.sublabel || detailHeader }}</div>
                        <v-progress-linear v-if="syncDetail.total > 0"
                            :model-value="(syncDetail.current / syncDetail.total) * 100" color="primary" height="6"
                            rounded class="records-progress-bar" />
                        <div v-if="syncDetail.total > 0" class="records-progress-count">
                            {{ syncDetail.current }} / {{ syncDetail.total }}
                        </div>
                    </div>
                </Transition>

                <!-- Loader מתקדם (רק אם אין צ'קליסט) -->
                <div v-if="isOnline && syncSteps.length === 0" class="sync-loader">
                    <div class="loader-bar">
                        <div class="loader-progress"></div>
                    </div>
                    <div class="loader-dots">
                        <span v-for="i in 3" :key="i" :style="{ animationDelay: `${i * 0.2}s` }"></span>
                    </div>
                </div>

                <button v-if="isOnline && !reportTitle" type="button" class="continue-background-btn"
                    @click="$emit('continue-background')">
                    <v-icon size="20">mdi-cloud-download-outline</v-icon>
                    <span>{{ $t('syncStatus.continueInBackground') }}</span>
                    <v-icon size="18">mdi-chevron-right</v-icon>
                </button>
            </div>
        </div>
    </Transition>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
const { t } = useI18n()
import { computed } from 'vue'

defineEmits(['continue-background'])

const props = defineProps({
    show: {
        type: Boolean,
        default: false
    },
    isOnline: {
        type: Boolean,
        default: true
    },
    syncSteps: {
        type: Array,
        default: () => []
    },
    syncDetail: {
        type: Object,
        default: () => ({ active: false, label: '', current: 0, total: 0 })
    },
    reportTitle: {
        type: String,
        default: ''
    }
})

// פירוט פעיל לשלב הנוכחי
const detailActive = computed(() => !!props.syncDetail?.active)

// תצוגת Push לפי דוח: מיני-צ'קליסט של סוגי הפריטים בדוח הנוכחי
const REPORT_ITEM_META = {
    categories: { label: t('common.categories'), icon: 'mdi-folder-outline' },
    faults: { label: t('common.issuesAndDefects'), icon: 'mdi-clipboard-list' },
    standards: { label: t('common.standards'), icon: 'mdi-shield-check' },
    images: { label: t('common.images'), icon: 'mdi-image-multiple' },
    category_order: { label: t('sync.overlay.categoryOrder'), icon: 'mdi-sort-variant' },
    issue_order: { label: t('sync.overlay.issueOrder'), icon: 'mdi-sort-numeric-ascending' },
    image_order: { label: t('sync.overlay.imageOrder'), icon: 'mdi-image-multiple-outline' },
}
const REPORT_ITEM_ORDER = [
    'categories',
    'faults',
    'standards',
    'images',
    'category_order',
    'issue_order',
    'image_order',
]

const reportItems = computed(() => {
    const items = props.syncDetail?.items
    if (!items) return []
    return REPORT_ITEM_ORDER
        .filter((key) => items[key])
        .map((key) => ({ key, ...REPORT_ITEM_META[key], ...items[key] }))
})

// האם להציג את תצוגת ה-Push לפי דוח (במקום הפירוט הקלאסי)
const isReportCentric = computed(() => reportItems.value.length > 0)

// כותרת חלון הרשומות: שם השלב שבתהליך, או טקסט ברירת מחדל
const detailHeader = computed(() => {
    const activeStep = props.syncSteps.find((s) => s.status === 'in-progress')
    return activeStep?.label || t('sync.overlay.updatingRecords')
})

// תוכן דינמי לפי מצב
const title = computed(() => {
    if (!props.isOnline) return t('sync.overlay.offlineEnabled')
    return props.reportTitle ? t('sync.overlay.syncingReport') : t('sync.overlay.syncingData')
})

const message = computed(() => {
    if (!props.isOnline) return t('sync.overlay.offlineHint')
    return props.reportTitle ? t('sync.overlay.updatingReportData') : t('sync.overlay.updatingLatestData')
})

const icon = computed(() => {
    return props.isOnline ? 'mdi-cloud-sync' : 'mdi-cloud-off-outline'
})

const iconClass = computed(() => {
    return props.isOnline ? 'online' : 'offline'
})

// צבע אייקון לפי סטטוס
const getStepIconColor = (status) => {
    switch (status) {
        case 'completed': return 'success'
        case 'in-progress': return 'primary'
        case 'error': return 'error'
        default: return 'grey-lighten-1'
    }
}
</script>

<style scoped>
/* אנימציית Fade */
.fade-enter-active {
    animation: fadeIn 0.4s ease-out;
}

.fade-leave-active {
    animation: fadeOut 0.4s ease-in;
}

@keyframes fadeIn {
    from {
        opacity: 0;
    }

    to {
        opacity: 1;
    }
}

@keyframes fadeOut {
    from {
        opacity: 1;
    }

    to {
        opacity: 0;
    }
}

/* מסך לבן מלא */
.sync-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: linear-gradient(135deg, #ffffff 0%, #f5f5f5 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 9999;
    backdrop-filter: blur(10px);
}

/* תוכן מרכזי */
.sync-content {
    text-align: center;
    padding: 40px;
    max-width: 400px;
}

/* wrapper לאייקון עם אפקטים */
.sync-icon-wrapper {
    position: relative;
    width: 160px;
    height: 160px;
    margin: 0 auto 40px;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* אייקון 3D צבעוני */
.sync-icon-3d {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    z-index: 2;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.15),
        0 0 60px rgba(33, 150, 243, 0.3);
    animation: float 3s ease-in-out infinite;
}

/* גרדיאנט לאונליין */
.sync-icon-3d.online {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 50%, #f093fb 100%);
}

/* גרדיאנט לאופליין */
.sync-icon-3d.offline {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
}

/* אייקון מסתובב */
.rotating-icon {
    color: white !important;
    filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.2));
}

.sync-icon-3d.online .rotating-icon {
    animation: rotate360 2s linear infinite;
}

@keyframes rotate360 {
    from {
        transform: rotate(0deg);
    }

    to {
        transform: rotate(360deg);
    }
}

/* אנימציית ריחוף */
@keyframes float {

    0%,
    100% {
        transform: translateY(0px) scale(1);
    }

    50% {
        transform: translateY(-10px) scale(1.05);
    }
}

/* אפקט גלים (ripple) */
.ripple-effect {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 120px;
    height: 120px;
    border-radius: 50%;
    border: 2px solid;
    opacity: 0;
    transform: translate(-50%, -50%);
    animation: ripple 2s ease-out infinite;
}

.sync-icon-3d.online~.ripple-effect {
    border-color: rgba(102, 126, 234, 0.5);
}

.sync-icon-3d.offline~.ripple-effect {
    border-color: rgba(79, 172, 254, 0.5);
}

@keyframes ripple {
    0% {
        width: 120px;
        height: 120px;
        opacity: 0.8;
    }

    100% {
        width: 200px;
        height: 200px;
        opacity: 0;
    }
}

/* טקסט */
.sync-title {
    font-size: 28px;
    font-weight: 700;
    color: #333;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.sync-message {
    font-size: 16px;
    color: #666;
    margin-bottom: 12px;
    line-height: 1.6;
}

.continue-background-btn {
    width: 300px;
    min-height: 48px;
    margin: 20px auto 0;
    padding: 10px 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    border: 0;
    border-radius: 8px;
    background: linear-gradient(120deg, #b8dc25 0%, #2ab252 48%, #008f7a 100%);
    background-size: 160% 100%;
    color: #ffffff;
    box-shadow: 0 7px 20px rgba(42, 178, 82, 0.27);
    font: inherit;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    transition: transform 0.2s ease, background-position 0.35s ease, box-shadow 0.2s ease;
}

.continue-background-btn:hover {
    background-position: 100% 0;
    box-shadow: 0 9px 24px rgba(0, 143, 122, 0.3);
    transform: translateY(-1px);
}

.continue-background-btn:active {
    transform: translateY(0);
}

/* שם הדוח בסנכרון בודד */
.sync-report-name {
    font-size: 15px;
    font-weight: 600;
    color: #333;
    background: rgba(102, 126, 234, 0.08);
    border: 1px solid rgba(102, 126, 234, 0.2);
    border-radius: 8px;
    padding: 6px 16px;
    margin-bottom: 20px;
    display: inline-block;
    max-width: 100%;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* צ'קליסט שלבי סנכרון */
.sync-checklist {
    text-align: start;
    background: rgba(255, 255, 255, 0.8);
    border-radius: 12px;
    padding: 16px 20px;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
    width: 300px;
    margin: 0 auto;
    transition: transform 0.35s ease, opacity 0.35s ease, padding 0.35s ease;
    transform-origin: top center;
}

/* מצב מכווץ - כשנפתח חלון הרשומות הצ'קליסט מתכווץ כלפי מעלה */
.sync-checklist--compact {
    transform: scale(0.82);
    opacity: 0.65;
    padding: 8px 20px;
    margin-bottom: -8px;
}

.sync-checklist--compact .sync-step {
    padding: 3px 0;
}

.sync-checklist--compact .sync-step.pending {
    display: none;
}

.sync-step {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 8px 0;
    border-bottom: 1px solid rgba(0, 0, 0, 0.05);
    transition: all 0.3s ease;
}

.sync-step:last-child {
    border-bottom: none;
}

.sync-step.pending {
    opacity: 0.4;
}

.sync-step.in-progress {
    opacity: 1;
}

.sync-step.in-progress .step-label {
    font-weight: 600;
    color: #667eea;
}

.sync-step.completed {
    opacity: 1;
}

.sync-step.completed .step-label {
    color: #4caf50;
}

.sync-step.error .step-label {
    color: #f44336;
}

.step-status-icon {
    width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.step-icon {
    flex-shrink: 0;
}

.step-label {
    font-size: 14px;
    color: #333;
    flex: 1;
    transition: all 0.3s ease;
}

/* חלון התקדמות רשומות */
.records-progress {
    text-align: start;
    width: 300px;
    margin: 12px auto 0;
    background: #fff;
    border-radius: 12px;
    padding: 14px 18px;
    box-shadow: 0 6px 22px rgba(102, 126, 234, 0.18);
    border: 1px solid rgba(102, 126, 234, 0.15);
}

.records-progress-header {
    font-size: 12px;
    font-weight: 500;
    color: #667eea;
    margin-bottom: 6px;
    opacity: 0.8;
}

.records-progress-report {
    font-size: 15px;
    font-weight: 700;
    color: #333;
    margin-bottom: 4px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.records-progress-current {
    font-size: 13px;
    color: #444;
    margin-bottom: 10px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.records-progress-bar {
    margin-bottom: 6px;
}

.records-progress-count {
    font-size: 12px;
    color: #888;
    text-align: center;
}

/* תצוגת Push לפי דוח */
.records-progress.report-centric {
    padding: 16px 18px;
    overflow: hidden;
}

.records-progress-subtitle {
    font-size: 12px;
    font-weight: 500;
    color: #667eea;
    margin-bottom: 12px;
    opacity: 0.85;
}

.report-items {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.report-item {
    transition: opacity 0.3s ease;
    padding-inline-start: 28px;
}

.report-item.completed {
    opacity: 0.75;
}

.report-item-head {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 5px;
    margin-inline-start: -28px;
}

.report-item-status {
    width: 20px;
    height: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.report-item-icon {
    flex-shrink: 0;
}

.report-item-label {
    font-size: 13px;
    font-weight: 600;
    color: #333;
    flex: 1;
}

.report-item.completed .report-item-label {
    color: #4caf50;
}

.report-item.error .report-item-label {
    color: #f44336;
}

.report-item-count {
    font-size: 12px;
    color: #888;
    flex-shrink: 0;
}

.report-item-bar {
    /* width: 100% is now correct — measured within the padded .report-item */
}

/* אנימציית פתיחת חלון הרשומות */
.records-slide-enter-active {
    transition: transform 0.35s ease, opacity 0.35s ease;
}

.records-slide-leave-active {
    transition: transform 0.25s ease, opacity 0.25s ease;
}

.records-slide-enter-from,
.records-slide-leave-to {
    transform: translateY(16px);
    opacity: 0;
}

/* Loader מתקדם */
.sync-loader {
    margin-top: 24px;
}

/* פס התקדמות */
.loader-bar {
    width: 100%;
    height: 6px;
    background: rgba(102, 126, 234, 0.1);
    border-radius: 10px;
    overflow: hidden;
    margin-bottom: 16px;
}

.loader-progress {
    height: 100%;
    background: linear-gradient(90deg, #667eea 0%, #764ba2 50%, #f093fb 100%);
    background-size: 200% 100%;
    border-radius: 10px;
    animation: progressSlide 2s ease-in-out infinite;
}

@keyframes progressSlide {
    0% {
        width: 0%;
        background-position: 0% 50%;
    }

    50% {
        width: 70%;
        background-position: 100% 50%;
    }

    100% {
        width: 100%;
        background-position: 200% 50%;
    }
}

/* נקודות קופצות */
.loader-dots {
    display: flex;
    justify-content: center;
    gap: 8px;
}

.loader-dots span {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    animation: bounce 1.4s ease-in-out infinite;
    box-shadow: 0 2px 8px rgba(102, 126, 234, 0.4);
}

@keyframes bounce {

    0%,
    100% {
        transform: translateY(0);
        opacity: 0.7;
    }

    50% {
        transform: translateY(-12px);
        opacity: 1;
    }
}

/* Responsive */
@media (max-width: 600px) {
    .sync-content {
        padding: 20px;
    }

    .sync-icon-wrapper {
        width: 140px;
        height: 140px;
        margin-bottom: 30px;
    }

    .sync-icon-3d {
        width: 100px;
        height: 100px;
    }

    .rotating-icon {
        font-size: 60px !important;
    }

    .sync-title {
        font-size: 24px;
    }

    .sync-message {
        font-size: 14px;
    }
}

/* RTL Support */
[dir="rtl"] .sync-content {
}
</style>
