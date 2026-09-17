<template>
    <Transition name="fade">
        <div v-if="show" class="generation-overlay">
            <div class="generation-content">
                <!-- אייקון 3D מסתובב עם אנימציה -->
                <div class="icon-wrapper">
                    <div class="icon-3d" :class="currentStepClass">
                        <Transition name="icon-switch" mode="out-in">
                            <v-icon :key="currentIcon" :icon="currentIcon" size="80" class="main-icon"></v-icon>
                        </Transition>
                    </div>
                    <!-- גלים מסביב לאייקון -->
                    <div class="ripple-effect" v-for="i in 3" :key="i" :style="{ animationDelay: `${i * 0.3}s` }"></div>
                </div>

                <!-- טקסט דינמי -->
                <h2 class="generation-title">{{ title }}</h2>
                <p class="generation-message">{{ message }}</p>

                <!-- Progress Bar -->
                <div class="progress-container">
                    <div class="progress-bar">
                        <div class="progress-fill" :style="{ width: `${progress}%` }"></div>
                    </div>
                    <span class="progress-text">{{ progress }}%</span>
                </div>

                <!-- צ'קליסט שלבים -->
                <div class="steps-checklist">
                    <div v-for="(step, index) in resolvedSteps" :key="step.id" class="step-item" :class="step.status">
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
            </div>
        </div>
    </Transition>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
const { t } = useI18n()
import { computed, watch, ref } from 'vue'

const props = defineProps({
    show: {
        type: Boolean,
        default: false
    },
    progress: {
        type: Number,
        default: 0
    },
    currentStep: {
        type: Number,
        default: 0
    },
    steps: {
        // Defaults are built in `resolvedSteps` below: prop defaults are
        // hoisted out of setup() and cannot call `t`.
        type: Array,
        default: null
    }
})

// Default checklist, translated against the active locale.
const defaultSteps = computed(() => [
    { id: 1, label: t('sync.preparingData'), icon: 'mdi-database-sync', status: 'pending' },
    { id: 2, label: t('sync.collectingImages'), icon: 'mdi-image-multiple', status: 'pending' },
    { id: 3, label: t('sync.processingStandards'), icon: 'mdi-file-document-check', status: 'pending' },
    { id: 4, label: t('common.generatingPdf'), icon: 'mdi-file-pdf-box', status: 'pending' },
    { id: 5, label: t('common.openingFile'), icon: 'mdi-open-in-new', status: 'pending' }
])
const resolvedSteps = computed(() => props.steps ?? defaultSteps.value)

// אייקונים לפי שלב
const stepIcons = [
    'mdi-database-sync',
    'mdi-image-multiple',
    'mdi-file-document-check',
    'mdi-file-pdf-box',
    'mdi-open-in-new'
]

// אייקון נוכחי
const currentIcon = computed(() => {
    if (props.currentStep >= 0 && props.currentStep < stepIcons.length) {
        return stepIcons[props.currentStep]
    }
    return 'mdi-file-pdf-box'
})

// כותרת דינמית
const title = computed(() => {
    const step = resolvedSteps.value[props.currentStep]
    if (step) {
        return step.label
    }
    return t('report.generating')
})

// הודעה דינמית
const message = computed(() => {
    if (props.progress >= 100) {
        return t('report.ready')
    }
    return t('report.pleaseWait')
})

// קלאס לפי שלב (צבעים שונים)
const currentStepClass = computed(() => {
    if (props.progress >= 100) return 'success'
    if (props.currentStep === 3) return 'pdf'
    return 'processing'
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

/* אנימציית החלפת אייקון */
.icon-switch-enter-active,
.icon-switch-leave-active {
    transition: all 0.3s ease;
}

.icon-switch-enter-from {
    opacity: 0;
    transform: scale(0.8) rotate(-10deg);
}

.icon-switch-leave-to {
    opacity: 0;
    transform: scale(0.8) rotate(10deg);
}

/* מסך מלא */
.generation-overlay {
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
.generation-content {
    text-align: center;
    padding: 40px;
    max-width: 450px;
}

/* wrapper לאייקון עם אפקטים */
.icon-wrapper {
    position: relative;
    width: 160px;
    height: 160px;
    margin: 0 auto 40px;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* אייקון 3D צבעוני */
.icon-3d {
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
    transition: background 0.5s ease;
}

/* גרדיאנט לעיבוד */
.icon-3d.processing {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 50%, #f093fb 100%);
}

/* גרדיאנט ל-PDF */
.icon-3d.pdf {
    background: linear-gradient(135deg, #e53935 0%, #d32f2f 100%);
}

/* גרדיאנט להצלחה */
.icon-3d.success {
    background: linear-gradient(135deg, #4caf50 0%, #43a047 100%);
}

/* אייקון ראשי */
.main-icon {
    color: white !important;
    filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.2));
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
    border: 2px solid rgba(102, 126, 234, 0.5);
    opacity: 0;
    transform: translate(-50%, -50%);
    animation: ripple 2s ease-out infinite;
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
.generation-title {
    font-size: 28px;
    font-weight: 700;
    color: #333;
    margin-bottom: 12px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.generation-message {
    font-size: 16px;
    color: #666;
    margin-bottom: 24px;
    line-height: 1.6;
}

/* Progress Container */
.progress-container {
    margin-bottom: 30px;
}

.progress-bar {
    width: 100%;
    height: 8px;
    background: rgba(102, 126, 234, 0.1);
    border-radius: 10px;
    overflow: hidden;
    margin-bottom: 8px;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #4caf50 0%, #66bb6a 50%, #81c784 100%);
    border-radius: 10px;
    transition: width 0.3s ease;
}

.progress-text {
    font-size: 14px;
    font-weight: 600;
    color: #667eea;
}

/* צ'קליסט שלבים */
.steps-checklist {
    text-align: start;
    background: rgba(255, 255, 255, 0.8);
    border-radius: 12px;
    padding: 16px 20px;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
}

.step-item {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 10px 0;
    border-bottom: 1px solid rgba(0, 0, 0, 0.05);
    transition: all 0.3s ease;
}

.step-item:last-child {
    border-bottom: none;
}

.step-item.pending {
    opacity: 0.4;
}

.step-item.in-progress {
    opacity: 1;
}

.step-item.in-progress .step-label {
    font-weight: 600;
    color: #667eea;
}

.step-item.completed {
    opacity: 1;
}

.step-item.completed .step-label {
    color: #4caf50;
}

.step-item.error .step-label {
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

/* Responsive */
@media (max-width: 600px) {
    .generation-content {
        padding: 20px;
    }

    .icon-wrapper {
        width: 140px;
        height: 140px;
        margin-bottom: 30px;
    }

    .icon-3d {
        width: 100px;
        height: 100px;
    }

    .main-icon {
        font-size: 60px !important;
    }

    .generation-title {
        font-size: 24px;
    }

    .generation-message {
        font-size: 14px;
    }
}

/* RTL Support */
[dir="rtl"] .generation-content {
}
</style>
