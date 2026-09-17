<template>
    <v-container class="report-container">
        <v-card class="report-card" elevation="0">
            <!-- כותרת העמוד -->
            <div class="page-header">
                <h1 class="page-title">{{ $t('responseReport.create.title') }}</h1>
            </div>

            <!-- כותרת הדוח -->
            <div class="form-group">
                <label class="field-label">{{ $t('responseReport.create.reportTitle') }} <span
                        class="required">*</span></label>
                <v-text-field v-model="title" variant="outlined" density="comfortable"
                    :placeholder="$t('responseReport.create.reportTitlePlaceholder')" persistent-placeholder
                    hide-details class="custom-field" />
            </div>

            <!-- העלאת PDF -->
            <div class="form-group">
                <label class="field-label">{{ $t('responseReport.create.uploadPdf') }} <span
                        class="required">*</span></label>

                <!-- אזור גרירה / בחירה -->
                <div v-if="!pdfFile" class="upload-drop-area" @dragover.prevent="isDragging = true"
                    @dragleave.prevent="isDragging = false" @drop.prevent="handleDrop"
                    :class="{ 'drag-over': isDragging }" @click="triggerFileInput">
                    <v-icon size="48" color="grey-lighten-1">mdi-file-pdf-box</v-icon>
                    <p class="upload-text">{{ $t('responseReport.create.uploadPdfDesc') }}</p>
                    <v-btn variant="outlined" color="primary" size="small" class="mt-2">
                        {{ $t('responseReport.create.uploadPdfBtn') }}
                    </v-btn>
                </div>

                <!-- מידע על הקובץ שהועלה -->
                <div v-else class="uploaded-file-info">
                    <v-icon size="36" color="red-darken-1">mdi-file-pdf-box</v-icon>
                    <div class="file-details">
                        <span class="file-name">{{ pdfFile.name }}</span>
                        <span class="file-size">{{ formatFileSize(pdfFile.size) }}</span>
                    </div>
                    <v-btn icon variant="text" size="small" color="error" @click="removePdf">
                        <v-icon>mdi-close</v-icon>
                    </v-btn>
                </div>

                <input ref="fileInput" type="file" accept="application/pdf" @change="handleFileSelect"
                    style="display: none" />
            </div>

            <!-- בחירת מצב עבודה -->
            <div class="form-group">
                <label class="field-label">{{ $t('responseReport.create.selectMode') }}</label>
                <div class="mode-buttons">
                    <div class="mode-btn" :class="{ active: mode === 'ai' }" @click="mode = 'ai'">
                        <v-icon size="28" class="mode-icon">mdi-robot</v-icon>
                        <div class="mode-text">
                            <span class="mode-title">{{ $t('responseReport.create.modeAi') }}</span>
                            <span class="mode-desc">{{ $t('responseReport.create.modeAiDesc') }}</span>
                        </div>
                        <v-icon v-if="mode === 'ai'" size="22" color="success"
                            class="mode-check">mdi-check-circle</v-icon>
                    </div>
                    <div class="mode-btn" :class="{ active: mode === 'manual' }" @click="mode = 'manual'">
                        <v-icon size="28" class="mode-icon">mdi-crop</v-icon>
                        <div class="mode-text">
                            <span class="mode-title">{{ $t('responseReport.create.modeManual') }}</span>
                            <span class="mode-desc">{{ $t('responseReport.create.modeManualDesc') }}</span>
                        </div>
                        <v-icon v-if="mode === 'manual'" size="22" color="success"
                            class="mode-check">mdi-check-circle</v-icon>
                    </div>
                </div>
            </div>

            <!-- כפתור המשך -->
            <div class="action-buttons">
                <v-btn color="primary" class="submit-btn" size="large" elevation="0" :disabled="!isFormValid"
                    :loading="isLoading" @click="submit">
                    <v-icon start>mdi-arrow-right</v-icon>
                    {{ $t('responseReport.create.continue') }}
                </v-btn>
            </div>
        </v-card>
    </v-container>
</template>

<script setup>
import { ref, computed, inject, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { useResponseReportStore } from '@/stores/responseReport'

const router = useRouter()
const { t } = useI18n()
const { showSnackbar } = useSnackbar()
const store = useResponseReportStore()
const setBackButton = inject('setBackButton')

const title = ref('')
const pdfFile = ref(null)
const mode = ref('ai')
const isDragging = ref(false)
const isLoading = ref(false)
const fileInput = ref(null)

const isFormValid = computed(() => {
    return title.value.trim() && pdfFile.value
})

const formatFileSize = (bytes) => {
    if (bytes < 1024) return bytes + ' B'
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB'
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB'
}

const triggerFileInput = () => {
    fileInput.value?.click()
}

const handleFileSelect = (event) => {
    const file = event.target.files?.[0]
    if (file) validateAndSetFile(file)
    event.target.value = ''
}

const handleDrop = (event) => {
    isDragging.value = false
    const file = event.dataTransfer?.files?.[0]
    if (file) validateAndSetFile(file)
}

const validateAndSetFile = (file) => {
    if (file.type !== 'application/pdf') {
        showSnackbar(t('responseReport.create.pdfOnly'), 'error')
        return
    }
    if (file.size > 20 * 1024 * 1024) {
        showSnackbar(t('responseReport.create.fileTooLarge'), 'error')
        return
    }
    pdfFile.value = file
}

const removePdf = () => {
    pdfFile.value = null
}

const submit = async () => {
    if (!title.value.trim()) {
        showSnackbar(t('responseReport.create.titleRequired'), 'error')
        return
    }
    if (!pdfFile.value) {
        showSnackbar(t('responseReport.create.pdfRequired'), 'error')
        return
    }

    isLoading.value = true
    try {
        const formData = new FormData()
        formData.append('title', title.value.trim())
        formData.append('mode', mode.value)
        formData.append('pdf_file', pdfFile.value)

        const response = await store.createReport(formData)
        if (response.status) {
            const reportUuid = response.data.uuid
            router.push(`/response-report/${reportUuid}/claims`)
        } else {
            showSnackbar(response.message || t('report.createError'), 'error')
        }
    } catch (error) {
        console.error('Create response report error:', error)
        showSnackbar(t('report.createError'), 'error')
    } finally {
        isLoading.value = false
    }
}

onMounted(() => {
    setBackButton(true, () => router.push('/'))
})

onUnmounted(() => {
    setBackButton(false, null)
})
</script>

<style scoped>
.report-container {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    padding-bottom: calc(90px + var(--safe-area-bottom, 0px));
}

.report-card {
    max-width: 700px;
    width: 100%;
    padding: 48px 40px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

.page-header {
    text-align: center;
    margin-bottom: 40px;
    padding-bottom: 24px;
    border-bottom: 2px solid #f0f0f0;
}

.page-title {
    font-size: 28px;
    font-weight: 700;
    color: #333;
    margin-bottom: 0;
}

.form-group {
    margin-bottom: 24px;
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
    margin-inline-start: 2px;
}

.custom-field :deep(.v-field) {
    border-radius: 10px;
    font-size: 14px;
    background-color: #f8f9fa;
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

/* אזור העלאה */
.upload-drop-area {
    border: 2px dashed #ccc;
    border-radius: 12px;
    padding: 40px 20px;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s ease;
    background-color: #fafafa;
}

.upload-drop-area:hover {
    border-color: #667eea;
    background-color: #f0f4ff;
}

.upload-drop-area.drag-over {
    border-color: #667eea;
    background-color: #e8eeff;
}

.upload-text {
    color: #888;
    font-size: 14px;
    margin-top: 8px;
    margin-bottom: 0;
}

/* קובץ שהועלה */
.uploaded-file-info {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px;
    background: #f8f9fa;
    border-radius: 12px;
    border: 1px solid #e0e0e0;
}

.file-details {
    flex: 1;
    display: flex;
    flex-direction: column;
}

.file-name {
    font-weight: 600;
    font-size: 14px;
    color: #333;
    word-break: break-all;
}

.file-size {
    font-size: 12px;
    color: #888;
    margin-top: 2px;
}

/* כפתורי מצב */
.mode-buttons {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.mode-btn {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px 20px;
    border: 2px solid #e0e0e0;
    border-radius: 12px;
    cursor: pointer;
    transition: all 0.3s ease;
    background: #fff;
}

.mode-btn:hover {
    border-color: #b0b0b0;
}

.mode-btn.active {
    border-color: #667eea;
    background: #f0f4ff;
}

.mode-icon {
    color: #667eea;
    flex-shrink: 0;
}

.mode-text {
    flex: 1;
    display: flex;
    flex-direction: column;
}

.mode-title {
    font-weight: 600;
    font-size: 15px;
    color: #333;
}

.mode-desc {
    font-size: 12px;
    color: #888;
    margin-top: 2px;
}

.mode-check {
    flex-shrink: 0;
}

/* כפתור פעולה */
.action-buttons {
    margin-top: 32px;
}

.submit-btn {
    width: 100%;
    border-radius: 10px;
    font-size: 16px;
    font-weight: 600;
    min-height: 48px;
    text-transform: none;
    letter-spacing: 0;
}

@media (max-width: 600px) {
    .report-card {
        padding: 24px 16px;
    }

    .page-title {
        font-size: 22px;
    }
}
</style>
