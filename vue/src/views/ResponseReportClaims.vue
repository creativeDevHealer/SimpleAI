<template>
    <v-container class="report-management-container">
        <v-card class="report-card" elevation="0">
            <!-- כותרת העמוד -->
            <div class="page-header">
                <h1 class="page-title">{{ $t('responseReport.home.title') }}</h1>
                <p class="page-subtitle">{{ $t('responseReport.home.desc') }}</p>
            </div>

            <!-- טעינה ראשונית -->
            <div v-if="isInitialLoading" class="loading-section">
                <v-progress-circular indeterminate color="primary" size="48" />
            </div>

            <template v-else>
                <!-- פרטי הדוח (מצב עריכה) -->
                <div v-if="!isCreateMode && store.currentReport" class="report-info-section">
                    <div class="report-title-row">
                        <h2 class="report-main-title">{{ store.currentReport.title || t('common.untitled') }}</h2>
                        <span v-if="store.currentReport.status"
                            :class="['status-badge', `status-${store.currentReport.status}`]">
                            {{ getStatusText(store.currentReport.status) }}
                        </span>
                    </div>
                    <p class="report-created-date">
                        <v-icon size="16" class="date-icon">mdi-calendar</v-icon>
                        {{ t('common.createdOn') }}: {{ formatDate(store.currentReport.created_at) }}
                    </p>
                </div>

                <!-- כפתורי ניווט עליונים (מצב עריכה) -->
                <div v-if="!isCreateMode" class="top-action-buttons">
                    <v-btn variant="outlined" size="large" @click="router.push(`/response-report/${reportId}/edit`)"
                        class="nav-btn">
                        <v-icon start>mdi-file-document-edit</v-icon>
                        {{ $t('responseReport.claims.editBaseInfo', 'נתוני דוח') }}
                    </v-btn>
                    <v-btn variant="flat" size="large" @click="addManualClaim" class="add-issue-btn">
                        <v-icon start>mdi-plus-circle</v-icon>
                        {{ $t('responseReport.claims.addClaim') }}
                    </v-btn>
                </div>

                <!-- כותרת הדוח (מצב יצירה) -->
                <div v-if="isCreateMode" class="form-group">
                    <label class="field-label">{{ $t('responseReport.create.reportTitle') }} <span
                            class="required">*</span></label>
                    <v-text-field v-model="editableTitle" variant="outlined" density="comfortable"
                        :placeholder="$t('responseReport.create.reportTitlePlaceholder')" persistent-placeholder
                        hide-details class="custom-field" @blur="saveTitleOnBlur" />
                </div>

                <!-- שדה PDF (מצב יצירה) -->
                <div v-if="isCreateMode" class="pdf-row">
                    <div v-if="!pdfFile" class="pdf-pick-btn" @click="triggerFileInput">
                        <v-icon color="red-darken-1" size="22">mdi-file-pdf-box</v-icon>
                        <span>{{ $t('responseReport.create.uploadPdfBtn') }}</span>
                        <v-spacer />
                        <v-icon size="18" color="grey-lighten-1">mdi-upload</v-icon>
                    </div>
                    <div v-else class="pdf-file-info">
                        <v-icon color="red-darken-1" size="22">mdi-file-pdf-box</v-icon>
                        <span class="pdf-name">{{ pdfFile.name }}</span>
                        <span class="pdf-size">{{ formatFileSize(pdfFile.size) }}</span>
                        <v-btn icon size="x-small" variant="text" color="grey" @click.stop="pdfFile = null">
                            <v-icon size="16">mdi-close</v-icon>
                        </v-btn>
                    </div>
                    <input ref="fileInput" type="file" accept="application/pdf" @change="handleFileSelect"
                        style="display: none" />
                </div>

                <!-- כפתור צור דוח (במצב יצירה) -->
                <div v-if="isCreateMode" class="mode-actions-row single-button">
                    <button class="mode-action-btn btn-create" @click="createReport" :disabled="isCreating">
                        <v-icon class="btn-mode-icon">mdi-file-document-plus</v-icon>
                        <span class="btn-mode-label">{{ $t('responseReport.create.btnCreate') }}</span>
                    </button>
                </div>

                <!-- סרגל מסמך + חילוץ (מצב עריכה) -->
                <div v-if="!isCreateMode" class="doc-toolbar">
                    <div class="doc-top-row">
                        <div v-if="!hasPdf && !pdfFile" class="doc-pdf-section" @click="triggerFileInput">
                            <v-icon color="red-darken-1" size="18">mdi-file-pdf-box</v-icon>
                            <span>{{ $t('responseReport.create.uploadPdfBtn') }}</span>
                            <v-icon size="14" color="grey">mdi-upload</v-icon>
                        </div>
                        <div v-else-if="!hasPdf && pdfFile" class="doc-pdf-section">
                            <v-icon color="red-darken-1" size="18" style="flex-shrink:0">mdi-file-pdf-box</v-icon>
                            <span class="doc-pdf-name">{{ pdfFile.name }}</span>
                            <div class="doc-pdf-actions">
                                <v-btn icon size="x-small" variant="text" color="grey" @click.stop="pdfFile = null">
                                    <v-icon size="14">mdi-close</v-icon>
                                </v-btn>
                                <v-btn size="x-small" color="primary" variant="flat" @click.stop="uploadPdfForReport"
                                    :loading="isUploadingPdf">
                                    {{ $t('responseReport.claims.uploadPdf', 'העלה PDF') }}
                                </v-btn>
                            </div>
                        </div>
                        <div v-else class="doc-pdf-section">
                            <v-icon color="red-darken-1" size="18">mdi-file-pdf-box</v-icon>
                            <span class="doc-pdf-name">{{ pdfFilename }}</span>
                        </div>
                        <button v-if="store.pdfPageImages.length > 0" class="doc-source-btn" @click="toggleSourceView">
                            <v-icon size="18">{{ showSource ? 'mdi-eye-off' : 'mdi-eye' }}</v-icon>
                            <span>{{ showSource ? $t('responseReport.create.hideSource') :
                                $t('responseReport.create.showSource') }}</span>
                        </button>
                        <input ref="fileInput" type="file" accept="application/pdf" @change="handleFileSelect"
                            style="display: none" />
                    </div>
                    <div class="doc-extract-row">
                        <button class="extract-chip chip-ai" @click="runAiExtraction"
                            :disabled="isCreating || store.isExtracting || store.isConverting || isAiExtracted || !isOnline || !hasPdf"
                            :class="{ 'chip-extracted': isAiExtracted, 'chip-offline': !isOnline && !isAiExtracted }">
                            <v-icon size="18">{{ isAiExtracted ? 'mdi-check-circle' : !isOnline ?
                                'mdi-cloud-off-outline' :
                                'mdi-robot' }}</v-icon>
                            <span>{{ isAiExtracted ? $t('responseReport.create.aiExtracted') :
                                $t('responseReport.create.modeAi') }}</span>
                        </button>
                        <button class="extract-chip chip-manual" @click="runManualExtraction"
                            :disabled="isCreating || store.isExtracting || store.isConverting || !hasPdf">
                            <v-icon size="18">mdi-crop</v-icon>
                            <span>{{ $t('responseReport.create.modeManual') }}</span>
                        </button>
                    </div>
                </div>

                <!-- יצירת דוח - לאודר -->
                <div v-if="isCreating" class="processing-section">
                    <v-progress-circular indeterminate color="primary" size="40" />
                    <p class="processing-title">{{ $t('responseReport.create.creatingReport') }}</p>
                </div>

                <!-- המרת PDF לתמונות -->
                <div v-if="store.isConverting && !isCreating && reportId" class="processing-section">
                    <div class="processing-animation">
                        <v-progress-circular indeterminate color="primary" size="56" width="5" />
                    </div>
                    <p class="processing-title">{{ $t('responseReport.claims.processingDoc') }}</p>
                    <p class="processing-desc">{{ $t('responseReport.claims.processingDocDesc') }}</p>
                </div>

                <!-- Manual Mode: עמודים + גזירה -->
                <div v-if="showSource && store.pdfPageImages.length > 0" class="manual-section">
                    <div v-if="!isCropping">
                        <PdfPageViewer ref="pageViewer" :page-images="store.pdfPageImages" />
                    </div>
                    <div v-else>
                        <PdfCropper :image-url="currentCropImageUrl" @crop-complete="onCropComplete"
                            @cancel="cancelCrop" />
                    </div>
                </div>

                <!-- רשימת טענות -->
                <div v-if="store.hasClaims" class="claims-section">
                    <div class="section-header">
                        <h2 class="section-title">
                            {{ $t('responseReport.claims.extractSuccess', { count: store.claimsCount }) }}
                        </h2>
                    </div>

                    <VueDraggable ref="draggableRef" v-model="claimsList" :animation="200" handle=".drag-handle"
                        item-key="uuid" class="claims-list" @start="onDragStart" @end="onDragEnd">
                        <div v-for="(claim, index) in claimsList" :key="claim.uuid" :id="`claim-item-${claim.uuid}`"
                            class="claim-item-wrapper">
                            <ClaimCard :claim="claim" :index="index" :numbering-enabled="numberingEnabled"
                                @edit="editClaim" @delete="confirmDeleteClaim" />
                        </div>
                    </VueDraggable>

                    <!-- מספור -->
                    <div class="numbering-toggle">
                        <v-checkbox v-model="noNumbering" hide-details density="compact">
                            <template #label>
                                <span class="checkbox-text">{{ $t('responseReport.claims.noNumbering') }}</span>
                            </template>
                        </v-checkbox>
                    </div>
                </div>

                <!-- אין טענות (אחרי חילוץ) -->
                <div v-if="!store.hasClaims && !store.isExtracting && !isInitialLoading && !isCreating && !isCreateMode && reportMode === 'ai'"
                    class="no-claims">
                    <v-icon size="64" color="grey-lighten-1">mdi-text-box-remove-outline</v-icon>
                    <p>{{ $t('responseReport.claims.noClaims') }}</p>
                </div>

                <!-- כפתור הפקת דוח -->
                <div v-if="!isCreateMode" class="bottom-action-buttons">
                    <v-btn variant="flat" size="large" @click="generateReport" :loading="isGeneratingReport"
                        :disabled="!isOnline" class="generate-btn">
                        <v-icon start>{{ isOnline ? 'mdi-file-pdf-box' : 'mdi-cloud-off-outline' }}</v-icon>
                        {{ !isOnline ? $t('responseReport.claims.generateOffline') : store.currentReport?.status ===
                            'completed' ?
                            $t('responseReport.claims.regeneratePdf') : $t('responseReport.claims.generatePdf') }}
                    </v-btn>
                </div>
            </template>
        </v-card>

        <!-- AI Extraction Dialog -->
        <v-dialog v-model="showAiDialog" max-width="420" persistent>
            <v-card class="ai-dialog-card">
                <div class="ai-dialog-body">
                    <v-progress-circular indeterminate color="primary" size="80" width="7" />
                    <h2 class="ai-dialog-title">{{ $t('responseReport.claims.extracting') }}</h2>
                    <p class="ai-dialog-desc">
                        {{ t('responseReport.analysingPdf') }}<br />
                        {{ t('responseReport.mayTakeSeconds') }}
                    </p>
                </div>
            </v-card>
        </v-dialog>

        <!-- דיאלוג הוספת טענה ידנית -->
        <v-dialog v-model="addClaimDialog" max-width="500">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-primary">
                        <v-icon size="26" color="white">mdi-plus-circle-outline</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ $t('responseReport.claims.addClaim') }}</h3>
                </div>
                <div class="modern-dialog-body">
                    <v-textarea v-model="newClaimText" rows="4" variant="outlined"
                        :placeholder="$t('responseReport.claim.responsePlaceholder')" persistent-placeholder
                        hide-details class="modern-dialog-textarea" />
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="addClaimDialog = false">{{ $t('common.cancel') }}</button>
                    <button class="dialog-btn btn-primary" @click="submitManualClaim" :disabled="isAddingClaim">
                        <v-progress-circular v-if="isAddingClaim" indeterminate size="16" width="2" color="white" />
                        {{ $t('responseReport.claim.save') }}
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <!-- דיאלוג מחיקה -->
        <v-dialog v-model="deleteDialog" max-width="400">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-danger">
                        <v-icon size="26" color="white">mdi-trash-can-outline</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ $t('responseReport.claims.deleteConfirm') }}</h3>
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="deleteDialog = false">{{ $t('common.cancel', 'ביטול')
                    }}</button>
                    <button class="dialog-btn btn-danger" @click="deleteClaim" :disabled="isDeleting">
                        <v-progress-circular v-if="isDeleting" indeterminate size="16" width="2" color="white" />
                        {{ $t('common.delete', 'מחק') }}
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <!-- Overlay להפקת דוח -->
        <ReportGenerationOverlay :show="showGenerationOverlay" :progress="generationProgress"
            :current-step="generationCurrentStep" :steps="generationSteps" />
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch, inject, nextTick } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { useResponseReportStore } from '@/stores/responseReport'
import { VueDraggable } from 'vue-draggable-plus'
import ClaimCard from '@/components/response-report/ClaimCard.vue'
import PdfPageViewer from '@/components/response-report/PdfPageViewer.vue'
import PdfCropper from '@/components/response-report/PdfCropper.vue'
import ReportGenerationOverlay from '@/components/common/ReportGenerationOverlay.vue'
import { getBaseUrl } from '@/config/baseUrl'
import { Capacitor } from '@capacitor/core'
import { Browser } from '@capacitor/browser'
import { getUser, saveUser } from '@/utils/tokenStorage'
import networkService from '@/services/NetworkService'

const router = useRouter()
const route = useRoute()
const { t } = useI18n()
const { showSnackbar } = useSnackbar()
const store = useResponseReportStore()
const setBackButton = inject('setBackButton')

const formatDate = (dateString) => {
    if (!dateString) return ''
    const date = new Date(dateString)
    return date.toLocaleDateString('he-IL', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit'
    })
}

const getStatusText = (status) => {
    return t(`report.folder.status.${status}`, status)
}

// =================== Route ===================
const reportId = computed(() => route.params.reportId || null)
const isCreateMode = computed(() => !reportId.value)

// =================== Create-mode form ===================
const editableTitle = ref('')
const pdfFile = ref(null)
const fileInput = ref(null)
const isCreating = ref(false)
const isUploadingPdf = ref(false)

// Whether the report already has a PDF uploaded
const hasPdf = computed(() => !!store.currentReport?.original_pdf_path)

// =================== Session mode override ===================
const activeMode = ref(null)
const reportMode = computed(() => {
    if (activeMode.value) return activeMode.value
    return store.currentReport?.mode || 'ai'
})
const showAiDialog = ref(false)

// =================== UI state ===================
const isOnline = ref(networkService.isConnected())
const _onNetworkChange = (online) => { isOnline.value = online }
const isInitialLoading = ref(true)
const isCropping = ref(false)
const noNumbering = ref(false)
const numberingEnabled = computed(() => !noNumbering.value)
const showSource = ref(false)
const isAiExtracted = computed(() => !!store.currentReport?.ai_extracted_at)

// =================== PDF Generation ===================
const isGeneratingReport = ref(false)
const showGenerationOverlay = ref(false)
const generationProgress = ref(0)
const generationCurrentStep = ref(0)
const generationSteps = ref([
    { id: 1, label: t('sync.preparingData'), icon: 'mdi-database-sync', status: 'pending' },
    { id: 2, label: t('responseReport.processingClaims'), icon: 'mdi-text-box-multiple', status: 'pending' },
    { id: 3, label: t('common.generatingPdf'), icon: 'mdi-file-pdf-box', status: 'pending' },
    { id: 4, label: t('common.openingFile'), icon: 'mdi-open-in-new', status: 'pending' },
])

// Local ref for draggable — avoids the "jump" caused by computed re-sort during drag.
// A computed getter re-creates the array on every evaluation, which makes VueDraggable
// reset the DOM position mid-drag. A stable ref doesn't have this problem.
const claimsList = ref([])
const isDragging = ref(false)

watch(
    () => store.sortedClaims,
    (sorted) => {
        if (!isDragging.value) {
            claimsList.value = [...sorted]
        }
    },
    { immediate: true },
)

watch(noNumbering, async (val) => {
    if (isCreateMode.value || !reportId.value) return
    await store.updateReport(reportId.value, { numbering_enabled: val ? 0 : 1 })
})

// Page viewer ref
const pageViewer = ref(null)
const selectedCropPage = ref(0)
const currentCropImageUrl = computed(() => {
    return store.pdfPageImages[selectedCropPage.value] || store.pdfPageImages[0] || ''
})

const pdfFilename = computed(() => {
    const path = store.currentReport?.original_pdf_path
    if (!path) return t('responseReport.pdfFile')
    return path.split('/').pop()
})

// Add claim dialog
const addClaimDialog = ref(false)
const newClaimText = ref('')
const isAddingClaim = ref(false)

// Delete dialog
const deleteDialog = ref(false)
const claimToDelete = ref(null)
const isDeleting = ref(false)

// =================== PDF helpers ===================
const triggerFileInput = () => fileInput.value?.click()

const handleFileSelect = (event) => {
    const file = event.target.files?.[0]
    if (file) validateAndSetFile(file)
    event.target.value = ''
}

const validateAndSetFile = (file) => {
    if (file.type !== 'application/pdf') {
        showSnackbar(t('responseReport.create.pdfOnly'), 'error')
        return
    }
    if (file.size > 64 * 1024 * 1024) {
        showSnackbar(t('responseReport.create.fileTooLarge'), 'error')
        return
    }
    pdfFile.value = file
}

const formatFileSize = (bytes) => {
    if (bytes < 1024) return bytes + ' B'
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB'
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB'
}

// =================== Create report ===================
const createReportAndNavigate = async () => {
    if (!editableTitle.value.trim()) {
        showSnackbar(t('responseReport.create.titleRequired'), 'error')
        return false
    }
    if (!pdfFile.value) {
        showSnackbar(t('responseReport.create.pdfRequired'), 'error')
        return false
    }
    isCreating.value = true
    try {
        const formData = new FormData()
        formData.append('title', editableTitle.value.trim())
        formData.append('mode', 'ai') // ברירת מחדל
        formData.append('pdf_file', pdfFile.value)
        const response = await store.createReport(formData)
        console.log('[View] createReport response:', JSON.stringify(response))
        if (response.status) {
            sessionStorage.setItem('rrc_auto_convert', 'true')
            router.replace(`/response-report/${response.data.uuid}/claims`)
            return true
        } else {
            showSnackbar(response.message || t('report.createError'), 'error')
            return false
        }
    } catch (err) {
        console.error('[View] createReport exception:', err)
        showSnackbar(t('common.error') + ': ' + (err?.message || err), 'error')
        return false
    } finally {
        isCreating.value = false
    }
}

// =================== Mode action buttons ===================
const createReport = async () => {
    await createReportAndNavigate()
}

// Upload PDF to existing report (when created without PDF via BaseInfo flow)
const uploadPdfForReport = async () => {
    if (!pdfFile.value || !reportId.value) return
    isUploadingPdf.value = true
    try {
        const response = await store.uploadSourcePdf(reportId.value, pdfFile.value)
        if (response.status) {
            pdfFile.value = null
            showSnackbar(t('responseReport.claims.pdfUploaded', 'PDF הועלה בהצלחה'), 'success')
            // Auto-convert to images
            convertPages()
        } else {
            showSnackbar(response.message || t('responseReport.pdfUploadError'), 'error')
        }
    } catch (err) {
        showSnackbar(t('common.error') + ': ' + (err?.message || err), 'error')
    } finally {
        isUploadingPdf.value = false
    }
}

const runAiExtraction = async () => {
    doAiExtraction()
}

const runManualExtraction = async () => {
    if (store.currentReport?.mode !== 'manual') {
        await store.updateReport(reportId.value, { mode: 'manual' })
    }
    doManualExtraction()
}

const doAiExtraction = async () => {
    showAiDialog.value = true
    const response = await store.extractClaims(reportId.value)
    showAiDialog.value = false
    if (response.status) {
        showSnackbar(t('responseReport.claims.extractSuccess', { count: store.claimsCount }), 'success')
    } else {
        showSnackbar(response.message || t('responseReport.claimExtractError'), 'error')
    }
}

const doManualExtraction = () => {
    activeMode.value = 'manual'
    showSource.value = true
    if (store.pdfPageImages.length === 0) {
        convertPages()
    } else {
        startCrop()
    }
}

const toggleSourceView = () => {
    showSource.value = !showSource.value
    if (!showSource.value) {
        isCropping.value = false
    }
}

const saveTitleOnBlur = async () => {
    if (isCreateMode.value) return
    const newTitle = editableTitle.value.trim()
    if (newTitle && newTitle !== store.currentReport?.title) {
        await store.updateReport(reportId.value, { title: newTitle })
    }
}

// =================== Load report ===================
const loadReport = async () => {
    isInitialLoading.value = true
    try {
        await store.getReport(reportId.value)
        if (store.currentReport) {
            editableTitle.value = store.currentReport.title || ''
            noNumbering.value = !store.currentReport.numbering_enabled
        }

        // המרה אוטומטית אחרי יצירת דוח חדש
        const shouldAutoConvert = sessionStorage.getItem('rrc_auto_convert')
        if (shouldAutoConvert === 'true' && store.pdfPageImages.length === 0) {
            sessionStorage.removeItem('rrc_auto_convert')
            convertPages()
        } else if (reportMode.value === 'manual' && store.pdfPageImages.length === 0) {
            // המרה במצב ידני
            convertPages()
        }
    } catch (error) {
        console.error('Error loading report:', error)
        showSnackbar(t('responseReport.claims.loadReportError'), 'error')
    } finally {
        isInitialLoading.value = false
    }
}

const convertPages = async () => {
    const response = await store.convertPdfToImages(reportId.value)
    if (response.status) {
        showSource.value = true
    } else {
        showSnackbar(response.message || t('responseReport.pageConvertError'), 'error')
    }
}

// =================== Crop ===================
const startCrop = () => {
    if (pageViewer.value) {
        selectedCropPage.value = pageViewer.value.currentPage - 1
    }
    isCropping.value = true
}

const restorePageAfterCrop = async () => {
    await nextTick()
    if (pageViewer.value) {
        pageViewer.value.currentPage = selectedCropPage.value + 1
    }
}

const cancelCrop = async () => {
    isCropping.value = false
    await restorePageAfterCrop()
}

const onCropComplete = async ({ imageBase64 }) => {
    isCropping.value = false
    await restorePageAfterCrop()
    isAddingClaim.value = true
    try {
        const formData = new FormData()
        formData.append('type', 'image')
        formData.append('content_image_base64', imageBase64)
        const response = await store.addClaim(reportId.value, formData)
        if (response.status) {
            showSnackbar(t('responseReport.claims.claimAddedSuccess'), 'success')
        } else {
            showSnackbar(response.message || t('responseReport.claims.claimAddError'), 'error')
        }
    } finally {
        isAddingClaim.value = false
    }
}

// =================== Claims ===================
const addManualClaim = () => {
    newClaimText.value = ''
    addClaimDialog.value = true
}

const submitManualClaim = async () => {
    if (!newClaimText.value.trim()) return
    isAddingClaim.value = true
    try {
        const formData = new FormData()
        formData.append('type', 'text')
        formData.append('content_text', newClaimText.value.trim())
        const response = await store.addClaim(reportId.value, formData)
        if (response.status) {
            addClaimDialog.value = false
            showSnackbar(t('responseReport.claims.claimAddedSuccess'), 'success')
        } else {
            showSnackbar(response.message || t('responseReport.claims.claimAddError'), 'error')
        }
    } finally {
        isAddingClaim.value = false
    }
}

const editClaim = (claim) => {
    sessionStorage.setItem('rrc_scroll_to_claim', claim.uuid)
    router.push(`/response-report/${reportId.value}/claim/${claim.uuid}`)
}

const scrollToPendingClaim = async () => {
    const uuid = sessionStorage.getItem('rrc_scroll_to_claim')
    if (!uuid) return
    sessionStorage.removeItem('rrc_scroll_to_claim')
    await nextTick()
    const el = document.getElementById(`claim-item-${uuid}`)
    if (el) el.scrollIntoView({ block: 'center' })
}

const confirmDeleteClaim = (claim) => {
    claimToDelete.value = claim
    deleteDialog.value = true
}

const deleteClaim = async () => {
    if (!claimToDelete.value) return
    isDeleting.value = true
    try {
        const response = await store.deleteClaim(claimToDelete.value.uuid)
        if (response.status) {
            deleteDialog.value = false
            showSnackbar(t('responseReport.claims.deleteSuccess'), 'success')
        } else {
            showSnackbar(response.message || t('responseReport.claims.deleteError'), 'error')
        }
    } finally {
        isDeleting.value = false
    }
}

const onDragStart = () => {
    isDragging.value = true
}

const onDragEnd = async () => {
    isDragging.value = false
    const orderedUuids = claimsList.value.map((c) => c.uuid)
    const response = await store.reorderClaims(reportId.value, orderedUuids)
    if (response.status) {
        showSnackbar(t('responseReport.claims.reorderSuccess'), 'success')
    }
}

const proceedToEdit = () => {
    const first = store.sortedClaims[0]
    if (first) {
        router.push(`/response-report/${reportId.value}/claim/${first.uuid}`)
    }
}

// =================== PDF Generation ===================
const openUrl = async (url) => {
    if (Capacitor.isNativePlatform()) {
        await Browser.open({ url })
    } else {
        window.open(url, '_blank')
    }
}

const resetGenerationSteps = () => {
    generationSteps.value = generationSteps.value.map(step => ({ ...step, status: 'pending' }))
    generationCurrentStep.value = 0
    generationProgress.value = 0
}

const updateGenerationStep = (stepIndex, status) => {
    if (stepIndex >= 0 && stepIndex < generationSteps.value.length) {
        generationSteps.value[stepIndex].status = status
    }
}

const generateReport = async () => {
    if (!store.hasClaims) {
        showSnackbar(t('responseReport.claims.noClaimsToGenerate'), 'error')
        return
    }

    resetGenerationSteps()
    showGenerationOverlay.value = true
    isGeneratingReport.value = true

    try {
        const pdfApiPromise = store.generatePdf(reportId.value)

        // שלב 1: מכין את הנתונים
        generationCurrentStep.value = 0
        updateGenerationStep(0, 'in-progress')
        await new Promise(resolve => setTimeout(resolve, 800))
        generationProgress.value = 25
        updateGenerationStep(0, 'completed')

        // שלב 2: מעבד טענות
        generationCurrentStep.value = 1
        updateGenerationStep(1, 'in-progress')
        await new Promise(resolve => setTimeout(resolve, 800))
        generationProgress.value = 50
        updateGenerationStep(1, 'completed')

        // שלב 3: יוצר PDF (ממתין לתוצאה)
        generationCurrentStep.value = 2
        updateGenerationStep(2, 'in-progress')

        const response = await pdfApiPromise

        if (!response.status) {
            showGenerationOverlay.value = false
            const errorCode = response.error_code
            if (errorCode === 'quota_exceeded' || errorCode === 'no_active_subscription') {
                showSnackbar(response.message || t('common.pdfQuotaExceeded'), 'error')
                setTimeout(() => router.push({ name: 'Subscription' }), 500)
            } else {
                showSnackbar(response.message || t('responseReport.generateError'), 'error')
            }
            return
        }

        const pdfFileUrl = response.data?.file_url

        // עדכון מונה PDF מקומי
        if (response.data?.pdf_usage) {
            try {
                const user = await getUser()
                if (user) {
                    user.pdf_usage = response.data.pdf_usage
                    await saveUser(user)
                }
            } catch { }
        }

        generationProgress.value = 75
        updateGenerationStep(2, 'completed')

        // שלב 4: פותח קובץ
        generationCurrentStep.value = 3
        updateGenerationStep(3, 'in-progress')
        generationProgress.value = 100
        updateGenerationStep(3, 'completed')

        await new Promise(resolve => setTimeout(resolve, 800))
        showGenerationOverlay.value = false

        if (pdfFileUrl) {
            await openUrl(pdfFileUrl)
        }

    } catch (error) {
        console.error('Error generating report:', error)
        updateGenerationStep(generationCurrentStep.value, 'error')
        await new Promise(resolve => setTimeout(resolve, 1500))
        showGenerationOverlay.value = false
        showSnackbar(t('responseReport.claims.generateReportError'), 'error')
    } finally {
        isGeneratingReport.value = false
    }
}

// =================== Watch for route reuse after create→edit ===================
watch(() => route.params.reportId, async (newId, oldId) => {
    if (newId && newId !== oldId && !isInitialLoading.value) {
        activeMode.value = null
        await loadReport()
    }
}, { immediate: false })

// =================== Lifecycle ===================
onMounted(async () => {
    setBackButton(true, () => router.go(-1))
    isOnline.value = networkService.isConnected()
    networkService.addListener(_onNetworkChange)
    if (!isCreateMode.value) {
        await loadReport()
        await scrollToPendingClaim()
    } else {
        store.currentReport = null
        store.claims = []
        store.pdfPageImages = []
        isInitialLoading.value = false
    }
})

onUnmounted(() => {
    setBackButton(false, null)
    networkService.removeListener(_onNetworkChange)
})
</script>

<style scoped>
.report-management-container {
    padding: 20px;
    padding-bottom: calc(90px + var(--safe-area-bottom, 0px));
}

.report-card {
    max-width: 700px;
    margin: 0 auto;
    padding: 32px 28px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

.page-header {
    text-align: center;
    margin-bottom: 15px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
}

.page-title {
    font-size: 24px;
    font-weight: 700;
    color: #333;
    margin-bottom: 4px;
}

.page-subtitle {
    font-size: 14px;
    color: #666;
    margin: 0;
}

/* Report Info Section */
.report-info-section {
    background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
    border-radius: 16px;
    padding: 10px 15px;
    margin-bottom: 15px;
    border: 2px solid #e8eaf0;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
}

.report-title-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}

.report-main-title {
    text-align: start;
    font-size: 20px;
    line-height: 26px;
    font-weight: 700;
    color: var(--text-dark-color);
    margin: 0;
    flex: 1;
}

.status-badge {
    display: inline-block;
    padding: 6px 16px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
}

.status-pending {
    background: #fff3cd;
    color: #856404;
}

.status-processing {
    background: #cfe2ff;
    color: #084298;
}

.status-completed {
    background: #d1e7dd;
    color: #0f5132;
}

.status-draft {
    background: #e2e3e5;
    color: #41464b;
}

.report-created-date {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 15px;
    color: #666;
    margin: 0;
}

.date-icon {
    color: #667eea;
}

/* Top Navigation Buttons (matching regular report) */
.top-action-buttons {
    display: flex;
    gap: 12px;
    justify-content: center;
    margin-bottom: 10px;
    flex-wrap: wrap;
}

.top-action-buttons .v-btn {
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 48px;
    border-radius: 10px;
    font-size: 15px;
    transition: all 0.3s ease;
}

.nav-btn {
    border: 2px solid #e0e0e0;
    color: var(--text-dark-color);
}

.nav-btn:hover {
    border-color: #667eea;
    color: #667eea;
    background: rgba(102, 126, 234, 0.05);
}

.add-issue-btn {
    background: var(--main-gradient);
    color: #fff;
}

.add-issue-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(102, 126, 234, 0.4);
}

/* Loading */
.loading-section {
    display: flex;
    justify-content: center;
    padding: 40px 0;
}

/* Form groups */
.form-group {
    margin-bottom: 16px;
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
}

/* PDF row (create mode) */
.pdf-row {
    margin-bottom: 20px;
}

.pdf-pick-btn {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 14px;
    border: 2px dashed #ddd;
    border-radius: 10px;
    cursor: pointer;
    color: #666;
    font-size: 14px;
    transition: all 0.2s;
    background: #fafafa;
}

.pdf-pick-btn:hover {
    border-color: #667eea;
    color: #667eea;
    background: #f3f4ff;
}

.pdf-file-info {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 14px;
    background: #f8f9fa;
    border-radius: 10px;
    border: 1px solid #e0e0e0;
}

.pdf-name {
    flex: 1;
    font-size: 14px;
    font-weight: 500;
    color: #333;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.pdf-size {
    font-size: 12px;
    color: #888;
    white-space: nowrap;
}

/* Create mode button */
.mode-actions-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin: 20px 0;
}

.mode-actions-row.single-button {
    grid-template-columns: 1fr;
    max-width: 400px;
    margin: 20px auto;
}

.mode-action-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 3px;
    padding: 18px 12px;
    border: none;
    border-radius: 14px;
    cursor: pointer;
    transition: all 0.2s ease;
    color: white;
    font-family: inherit;
}

.mode-action-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.btn-create {
    background: var(--main-gradient);
    box-shadow: 0 5px 18px rgba(184, 220, 37, 0.4);
    padding: 22px 16px;
}

.btn-create:not(:disabled):hover {
    transform: translateY(-2px);
    box-shadow: 0 7px 24px rgba(184, 220, 37, 0.5);
}

.btn-mode-icon {
    font-size: 28px !important;
    color: white !important;
}

.btn-mode-label {
    font-size: 14px;
    font-weight: 600;
    letter-spacing: 0;
}

/* Document toolbar — unified card for PDF + Source + Extraction */
.doc-toolbar {
    display: flex;
    flex-direction: column;
    gap: 0;
    margin-bottom: 16px;
    border: 1.5px solid #e0e4e8;
    border-radius: 12px;
    background: #f8f9fa;
    overflow: hidden;
}

.doc-top-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 12px;
    min-width: 0;
    overflow: hidden;
}

.doc-extract-row {
    display: flex;
    gap: 10px;
    padding: 10px 12px;
    border-top: 1px solid #e8ecf0;
    background: #f2f4f7;
}

.doc-pdf-section {
    flex: 1;
    display: grid;
    grid-template-columns: 20px 1fr auto;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: #555;
    min-width: 0;
    overflow: hidden;
}

.doc-pdf-name {
    font-weight: 500;
    color: #333;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    min-width: 0;
}

.doc-pdf-actions {
    display: flex;
    align-items: center;
    gap: 4px;
    flex-shrink: 0;
}

.doc-pdf-section :deep(.v-btn) {
    flex-shrink: 0;
}

.doc-source-btn {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    background: #fff;
    border: 1.5px solid #e0e4e8;
    border-radius: 8px;
    color: #555;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    font-family: inherit;
    white-space: nowrap;
    flex-shrink: 0;
}

.doc-source-btn:hover {
    background: #eef1f6;
    border-color: #667eea;
    color: #667eea;
}

.extract-chip {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 10px 14px;
    border: none;
    border-radius: 10px;
    cursor: pointer;
    transition: all 0.2s ease;
    color: white;
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
}

.extract-chip:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.chip-ai {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    box-shadow: 0 3px 10px rgba(102, 126, 234, 0.3);
}

.chip-ai:not(:disabled):hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 16px rgba(102, 126, 234, 0.4);
}

.chip-ai.chip-extracted {
    background: linear-gradient(135deg, #4CAF50 0%, #388E3C 100%);
    box-shadow: 0 3px 10px rgba(76, 175, 80, 0.3);
    cursor: default;
}

.chip-ai.chip-offline {
    background: linear-gradient(135deg, #9E9E9E 0%, #757575 100%);
    box-shadow: 0 3px 10px rgba(158, 158, 158, 0.2);
    opacity: 0.65;
    cursor: not-allowed;
}

.chip-ai.chip-extracted .v-icon {
    animation: pulse-check 2s ease-in-out infinite;
}

@keyframes pulse-check {

    0%,
    100% {
        transform: scale(1);
        opacity: 1;
    }

    50% {
        transform: scale(1.1);
        opacity: 0.8;
    }
}

.chip-manual {
    background: linear-gradient(135deg, #26c6da 0%, #0097A7 100%);
    box-shadow: 0 3px 10px rgba(38, 198, 218, 0.3);
}

.chip-manual:not(:disabled):hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 16px rgba(38, 198, 218, 0.4);
}

/* Processing sections */
.processing-section {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 12px;
    padding: 40px 24px;
    text-align: center;
}

.processing-animation {
    margin-bottom: 4px;
}

.processing-title {
    font-size: 17px;
    font-weight: 600;
    color: #333;
    margin: 0;
}

.processing-desc {
    font-size: 13px;
    color: #888;
    margin: 0;
}

/* Manual section */
.manual-section {
    margin-bottom: 24px;
}

/* Claims list */
.claims-section {
    margin: 24px 0;
}

.section-header {
    margin-bottom: 16px;
}

.section-title {
    font-size: 16px;
    font-weight: 600;
    color: #333;
}

.claims-list {
    display: block;
}

.claim-item-wrapper {
    margin-bottom: 10px;
}

.claim-item-wrapper:last-child {
    margin-bottom: 0;
}

.numbering-toggle {
    margin-top: 12px;
    padding: 8px 12px;
    background: #f8f9fa;
    border-radius: 8px;
}

.checkbox-text {
    font-size: 13px;
    color: #555;
}

/* No claims */
.no-claims {
    text-align: center;
    padding: 40px 0;
    color: #999;
}

.no-claims p {
    margin-top: 12px;
    font-size: 14px;
}

/* Bottom action buttons */
.bottom-action-buttons {
    display: flex;
    justify-content: center;
    margin-top: 24px;
    padding: 16px 0 0;
    border-top: 1px solid #f0f0f0;
}

.generate-btn {
    flex: 1;
    max-width: 400px;
    height: 48px;
    border-radius: 10px;
    text-transform: none;
    letter-spacing: 0;
    font-weight: 600;
    font-size: 15px;
    background: linear-gradient(135deg, #1976d2, #1565c0) !important;
    color: white !important;
}

/* AI Extraction Dialog */
.ai-dialog-card {
    border-radius: 20px !important;
    overflow: hidden;
}

.ai-dialog-body {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 48px 32px;
    gap: 20px;
    background: linear-gradient(135deg, #f3f4ff 0%, #fdf0ff 100%);
}

.ai-dialog-title {
    font-size: 20px;
    font-weight: 700;
    color: #333;
    margin: 0;
}

.ai-dialog-desc {
    font-size: 14px;
    color: #666;
    line-height: 1.7;
    margin: 0;
}

/* Modern Dialog (Add Claim / Delete) */
.modern-dialog-card {
    border-radius: 20px !important;
    overflow: hidden;
}

.modern-dialog-header {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 22px 24px 16px;
    border-bottom: 1px solid #f0f2f5;
}

.modern-dialog-icon-wrap {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.icon-primary {
    background: var(--main-gradient);
}

.icon-danger {
    background: linear-gradient(135deg, #f64e60 0%, #c0392b 100%);
}

.modern-dialog-title {
    font-size: 17px;
    font-weight: 700;
    color: #222;
    margin: 0;
}

.modern-dialog-body {
    padding: 16px 24px 8px;
}

.modern-dialog-textarea :deep(.v-field) {
    border-radius: 10px;
    font-size: 14px;
    background: #f8f9fa;
}

.modern-dialog-actions {
    display: flex;
    gap: 10px;
    padding: 16px 24px 20px;
    justify-content: flex-end;
}

.dialog-btn {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 10px 22px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    border: none;
    font-family: inherit;
    transition: all 0.2s ease;
}

.btn-cancel {
    background: #f0f2f5;
    color: #555;
    border: 1.5px solid #e0e4e8;
}

.btn-cancel:hover {
    background: #e4e7ec;
    color: #333;
}

.btn-primary {
    background: var(--main-gradient);
    color: white;
    box-shadow: 0 3px 10px rgba(42, 178, 82, 0.35);
}

.btn-primary:not(:disabled):hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 16px rgba(42, 178, 82, 0.45);
}

.btn-primary:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

.btn-danger {
    background: linear-gradient(135deg, #f64e60 0%, #c0392b 100%);
    color: white;
    box-shadow: 0 3px 10px rgba(246, 78, 96, 0.35);
}

.btn-danger:not(:disabled):hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 16px rgba(246, 78, 96, 0.45);
}

.btn-danger:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

@media (max-width: 600px) {
    .report-card {
        padding: 20px 14px;
    }

    .page-title {
        font-size: 20px;
    }

    .mode-action-btn {
        padding: 10px 8px;
    }

    .btn-mode-label {
        font-size: 12px;
    }

    .doc-top-row {
        flex-direction: column;
    }

    .doc-source-btn {
        width: 100%;
        justify-content: center;
    }

    .top-action-buttons .v-btn {
        min-width: 140px;
        font-size: 13px;
    }

    .extract-chip {
        font-size: 12px;
        padding: 8px 10px;
    }
}
</style>
