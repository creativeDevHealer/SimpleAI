<template>
    <div class="supervision-page">
        <!-- Hero Header -->
        <div class="report-hero">
            <div class="report-hero-icon">
                <v-icon size="26" color="white">mdi-magnify-scan</v-icon>
            </div>
            <div class="report-hero-text">
                <h1 class="report-hero-title">{{ isEditMode ? $t('supervisionReport.editTitle') :
                    $t('supervisionReport.createTitle') }}</h1>
                <p class="report-hero-subtitle">{{ form.project_name || form.file_name ||
                    $t('supervisionReport.tabs.reportData') }}</p>
            </div>
        </div>

        <!-- Tabs Navigation -->
        <div class="tabs-nav">
            <button v-for="(tab, index) in tabs" :key="index" :class="['tab-btn', { active: activeTab === index }]"
                @click="activeTab = index">
                <v-icon size="18">{{ tab.icon }}</v-icon>
                <span class="tab-label">{{ tab.label }}</span>
            </button>
        </div>

        <!-- Tab Content -->
        <div class="tab-content">

            <!-- Tab 1: נתוני הדוח -->
            <div v-show="activeTab === 0" class="tab-panel">
                <div class="form-section">
                    <v-text-field v-model="form.project_name" :label="$t('supervisionReport.fields.projectName')"
                        variant="outlined" density="comfortable" hide-details class="modern-field" />

                    <v-text-field v-model="form.file_name" :label="$t('supervisionReport.fields.fileName')"
                        variant="outlined" density="comfortable" hide-details class="modern-field" />

                    <v-text-field v-model="form.log_date_from" :label="$t('supervisionReport.fields.dateFrom')"
                        type="date" variant="outlined" density="comfortable" hide-details class="modern-field" />

                    <v-text-field v-model="form.log_date_to" :label="$t('supervisionReport.fields.dateTo')" type="date"
                        variant="outlined" density="comfortable" hide-details class="modern-field" />

                    <v-text-field v-model="form.serial_number" :label="$t('supervisionReport.fields.serialNumber')"
                        variant="outlined" density="comfortable" hide-details class="modern-field" />

                    <v-text-field v-model="form.address" :label="$t('supervisionReport.fields.address')"
                        variant="outlined" density="comfortable" hide-details class="modern-field" />

                    <v-textarea v-model="form.attendees" :label="$t('supervisionReport.fields.attendees')"
                        variant="outlined" density="comfortable" hide-details rows="3" class="modern-field" />

                    <v-textarea v-model="form.additional_roles" :label="$t('supervisionReport.fields.additionalRoles')"
                        variant="outlined" density="comfortable" hide-details rows="3" class="modern-field" />

                    <v-text-field v-model="form.author_name" :label="$t('supervisionReport.fields.authorName')"
                        variant="outlined" density="comfortable" hide-details class="modern-field" />

                    <!-- חתימת כותב הדוח -->
                    <div class="signature-section">
                        <label class="field-label">{{ $t('supervisionReport.fields.receiverSignature') }}</label>
                        <SignaturePad v-model="form.receiver_signature" />
                    </div>

                    <!-- חתימת הפיקוח -->
                    <div class="signature-section">
                        <label class="field-label">{{ $t('supervisionReport.fields.supervisorSignature') }}</label>
                        <SignaturePad v-model="form.supervisor_signature" />
                    </div>
                </div>
            </div>

            <!-- Tab 2: ריכוז ממצאים -->
            <div v-show="activeTab === 1" class="tab-panel">
                <div class="form-section notes-section">
                    <div v-for="(note, idx) in form.notes" :key="idx" class="record-card note-accordion-card">
                        <!-- Accordion Header -->
                        <div class="accordion-header" @click="toggleNote(idx)">
                            <div class="accordion-header-info">
                                <span class="record-number">#{{ idx + 1 }}</span>
                                <span class="note-type-display">{{ note.note_type ||
                                    $t('supervisionReport.notes.noteType') }}</span>
                            </div>
                            <div class="accordion-header-actions">
                                <v-icon size="20"
                                    :class="['accordion-chevron', { open: note.expanded }]">mdi-chevron-down</v-icon>
                                <button class="remove-btn" @click.stop="removeNote(idx)">
                                    <v-icon size="18" color="red">mdi-close-circle</v-icon>
                                </button>
                            </div>
                        </div>

                        <!-- Accordion Body -->
                        <div v-show="note.expanded" class="accordion-body">
                            <v-text-field v-model="note.note_type" :label="$t('supervisionReport.notes.noteType')"
                                variant="outlined" density="comfortable" hide-details class="modern-field" />

                            <v-textarea v-model="note.description" :label="$t('supervisionReport.notes.description')"
                                variant="outlined" density="comfortable" hide-details rows="3" class="modern-field" />

                            <!-- תמונות -->
                            <div class="image-upload-area">
                                <div v-if="note.images.length" class="image-preview-grid">
                                    <div v-for="(image, imageIdx) in note.images"
                                        :key="`${image.path || image.preview}-${imageIdx}`" class="image-preview">
                                        <img :src="image.preview || getImgUrl(image.path)" :alt="t('common.image')" />
                                        <button class="remove-image-btn" @click="removeNoteImage(idx, imageIdx)">
                                            <v-icon size="16" color="white">mdi-close</v-icon>
                                        </button>
                                    </div>
                                </div>
                                <div class="note-upload-buttons">
                                    <div class="note-upload-btn" @click="openNoteCamera(idx)">
                                        <v-icon size="22" color="#555">mdi-camera</v-icon>
                                        <span>{{ $t('issue.add.takePhoto', 'צלם') }}</span>
                                    </div>
                                    <div class="note-upload-btn" @click="openNoteGallery(idx)">
                                        <v-icon size="22" color="#555">mdi-image-multiple</v-icon>
                                        <span>{{ $t('issue.add.fromGallery', 'גלריה') }}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- לטיפול / תאריך יעד -->
                            <v-textarea v-model="note.treatment_text"
                                :label="$t('supervisionReport.notes.treatmentText')" variant="outlined"
                                density="comfortable" hide-details rows="2" class="modern-field" />
                        </div>
                    </div>

                    <button class="add-record-btn" @click="addNote">
                        <v-icon size="20">mdi-plus-circle-outline</v-icon>
                        {{ $t('supervisionReport.notes.addNote') }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Hidden inputs for note image capture -->
        <input ref="noteCameraInputRef" type="file" accept="image/*" capture="environment"
            @change="handleNoteImageFromInput" style="display:none" />
        <input ref="noteGalleryInputRef" type="file" accept="image/*" multiple @change="handleNoteImageFromInput"
            style="display:none" />

        <!-- Bottom Action -->
        <div class="bottom-action">
            <button class="save-btn" :disabled="isSaving || isGenerating" @click="handleSave">
                <v-icon v-if="!isSaving" size="20">mdi-content-save-outline</v-icon>
                <v-progress-circular v-else indeterminate size="20" width="2" color="white" />
                {{ isSaving ? $t('supervisionReport.saving') : $t('supervisionReport.save') }}
            </button>
            <button v-if="shareData" class="share-btn" @click="showShareDialog = true">
                <v-icon size="20">mdi-share-variant-outline</v-icon>
                {{ $t('report.share.title') }}
            </button>
            <button class="generate-btn" :disabled="isGenerating || isSaving || !isOnline" @click="handleGenerate">
                <v-icon v-if="!isGenerating" size="20">mdi-file-pdf-box</v-icon>
                <v-progress-circular v-else indeterminate size="20" width="2" color="white" />
                {{ isGenerating ? $t('supervisionReport.generating') : $t('supervisionReport.generatePdf') }}
            </button>
        </div>

        <!-- Generation Overlay -->
        <ReportGenerationOverlay :show="showGenerationOverlay" :progress="generationProgress"
            :current-step="generationCurrentStep" :steps="generationSteps" />

        <!-- Share Dialog -->
        <ShareDialog v-if="showShareDialog && shareData" :report="shareData"
            :share-url="`${getApiBaseUrl()}/supervision-reports/view/${shareData.uuid}`"
            @close="showShareDialog = false" />
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, inject } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSupervisionReportStore } from '@/stores/supervisionReport'
import { useSnackbar } from '@/composables/useSnackbar'
import { getImgUrl } from '@/utils/urlHelper'
import { getApiBaseUrl } from '@/config/baseUrl'
import { Capacitor } from '@capacitor/core'
import { Browser } from '@capacitor/browser'
import { Camera, CameraDirection, CameraResultType, CameraSource } from '@capacitor/camera'
import { getUser, saveUser } from '@/utils/tokenStorage'
import SignaturePad from '@/components/SignaturePad.vue'
import ReportGenerationOverlay from '@/components/common/ReportGenerationOverlay.vue'
import ShareDialog from '@/components/ShareDialog.vue'

const router = useRouter()
const route = useRoute()
const { t } = useI18n()
const store = useSupervisionReportStore()
const { showSnackbar } = useSnackbar()
const setBackButton = inject('setBackButton', null)

const activeTab = ref(0)
const isGenerating = ref(false)
const isSaving = ref(false)
const reportUuid = ref(null)
const isOnline = ref(navigator.onLine)

const showGenerationOverlay = ref(false)
const generationProgress = ref(0)
const generationCurrentStep = ref(0)
const generationSteps = ref([
    { id: 1, label: t('sync.savingData'), icon: 'mdi-database-sync', status: 'pending' },
    { id: 2, label: t('sync.uploadingImages'), icon: 'mdi-image-multiple', status: 'pending' },
    { id: 3, label: t('common.generatingPdf'), icon: 'mdi-file-pdf-box', status: 'pending' },
    { id: 4, label: t('common.openingFile'), icon: 'mdi-open-in-new', status: 'pending' },
])

const isEditMode = computed(() => !!route.params.reportId)

const showShareDialog = ref(false)
const shareData = ref(null)

const tabs = computed(() => [
    { icon: 'mdi-file-document-outline', label: t('supervisionReport.tabs.reportData') },
    { icon: 'mdi-clipboard-list-outline', label: t('supervisionReport.tabs.findings') },
])

const form = reactive({
    project_name: '',
    file_name: '',
    log_date_from: new Date().toISOString().split('T')[0],
    log_date_to: new Date().toISOString().split('T')[0],
    serial_number: '',
    address: '',
    attendees: '',
    additional_roles: '',
    author_name: '',
    receiver_signature: '',
    supervisor_signature: '',
    notes: [],
})

// Notes / Findings
const noteCameraInputRef = ref(null)
const noteGalleryInputRef = ref(null)
const activeNoteIdx = ref(null)

const addNote = () => {
    form.notes.push({
        note_type: '',
        description: '',
        images: [],
        treatment_text: '',
        expanded: true,
    })
}

const toggleNote = (idx) => {
    form.notes[idx].expanded = !form.notes[idx].expanded
}

const removeNote = (idx) => {
    form.notes.splice(idx, 1)
}

const openNoteCamera = async (idx) => {
    activeNoteIdx.value = idx
    if (Capacitor.isNativePlatform()) {
        try {
            const photo = await Camera.getPhoto({
                quality: 85,
                allowEditing: false,
                resultType: CameraResultType.Base64,
                source: CameraSource.Camera,
                direction: CameraDirection.Rear,
                saveToGallery: false,
            })
            const base64 = `data:image/jpeg;base64,${photo.base64String}`
            const res = await fetch(base64)
            const blob = await res.blob()
            const file = new File([blob], 'camera.jpg', { type: 'image/jpeg' })
            form.notes[idx].images.push({ path: null, file, preview: base64 })
        } catch (error) {
            if (error?.message !== 'User cancelled photos app') {
                showSnackbar(t('supervisionReport.notes.cameraError', t('common.cameraError')), 'error')
            }
        }
    } else {
        noteCameraInputRef.value?.click()
    }
}

const openNoteGallery = (idx) => {
    activeNoteIdx.value = idx
    noteGalleryInputRef.value?.click()
}

const handleNoteImageFromInput = (event) => {
    const files = Array.from(event.target.files || [])
    if (!files.length || activeNoteIdx.value === null) return
    handleNoteImages(files, activeNoteIdx.value)
    event.target.value = ''
}

const handleNoteImages = (files, idx) => {
    const validFiles = files.filter(file => file.size <= 5 * 1024 * 1024)
    if (validFiles.length !== files.length) {
        showSnackbar(t('supervisionReport.notes.imageTooLarge'), 'error')
    }
    validFiles.forEach(file => {
        form.notes[idx].images.push({ path: null, file, preview: URL.createObjectURL(file) })
    })
}

const removeNoteImage = (noteIdx, imageIdx) => {
    const [image] = form.notes[noteIdx].images.splice(imageIdx, 1)
    if (image?.preview?.startsWith('blob:')) {
        URL.revokeObjectURL(image.preview)
    }
}

const goBack = () => {
    router.push({ name: 'ReportTypeSelection' })
}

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

const getNoteImagePaths = note => note.images.map(image => image.path).filter(Boolean)

const buildPayload = () => ({
    project_name: form.project_name,
    file_name: form.file_name,
    log_date_from: form.log_date_from,
    log_date_to: form.log_date_to,
    serial_number: form.serial_number,
    address: form.address,
    attendees: form.attendees,
    additional_roles: form.additional_roles,
    author_name: form.author_name,
    receiver_signature: form.receiver_signature,
    supervisor_signature: form.supervisor_signature,
    notes: form.notes.map(n => ({
        note_type: n.note_type,
        description: n.description,
        image_path: getNoteImagePaths(n)[0] || null,
        image_paths: getNoteImagePaths(n),
        treatment_text: n.treatment_text,
    })),
})

const saveReport = async () => {
    if (!form.project_name?.trim()) {
        showSnackbar(t('supervisionReport.validation.projectNameRequired'), 'error')
        activeTab.value = 0
        return null
    }

    const payload = buildPayload()
    let result

    if (reportUuid.value) {
        result = await store.updateReport(reportUuid.value, payload)
    } else {
        result = await store.createReport(payload)
        if (result.status && result.data) {
            reportUuid.value = result.data.uuid
        }
    }

    return result
}

const uploadNoteImages = async (uuid) => {
    for (let i = 0; i < form.notes.length; i++) {
        const note = form.notes[i]
        for (const image of note.images) {
            if (!image.file) continue
            const res = await store.uploadNoteImage(uuid, image.file)
            if (res.status && res.data?.image_path) {
                image.path = res.data.image_path
                image.file = null
            } else {
                throw new Error(res.message || t('supervisionReport.errors.imageUploadFailed', 'שגיאה בהעלאת תמונה'))
            }
        }
    }
}

const handleSave = async () => {
    isSaving.value = true
    const isNewReport = !reportUuid.value
    try {
        const saveResult = await saveReport()
        if (!saveResult?.status) {
            showSnackbar(saveResult?.message || t('supervisionReport.errors.saveFailed'), 'error')
            return
        }
        await uploadNoteImages(reportUuid.value)
        await store.updateReport(reportUuid.value, {
            notes: form.notes.map(n => ({
                note_type: n.note_type,
                description: n.description,
                image_path: getNoteImagePaths(n)[0] || null,
                image_paths: getNoteImagePaths(n),
                treatment_text: n.treatment_text,
            })),
        })
        showSnackbar(t('supervisionReport.saveSuccess'), 'success')
        if (isNewReport) {
            router.replace({ name: 'SupervisionEdit', params: { reportId: reportUuid.value } })
        }
    } catch (e) {
        console.error('Save error:', e)
        showSnackbar(t('supervisionReport.errors.saveFailed'), 'error')
    } finally {
        isSaving.value = false
    }
}

const handleGenerate = async () => {
    resetGenerationSteps()
    showGenerationOverlay.value = true
    isGenerating.value = true

    try {
        generationCurrentStep.value = 0
        updateGenerationStep(0, 'in-progress')

        const saveResult = await saveReport()
        if (!saveResult?.status) {
            showGenerationOverlay.value = false
            showSnackbar(saveResult?.message || t('supervisionReport.errors.saveFailed'), 'error')
            return
        }

        generationProgress.value = 25
        updateGenerationStep(0, 'completed')

        generationCurrentStep.value = 1
        updateGenerationStep(1, 'in-progress')

        const uuid = reportUuid.value
        await uploadNoteImages(uuid)
        await store.updateReport(uuid, {
            notes: form.notes.map(n => ({
                note_type: n.note_type,
                description: n.description,
                image_path: getNoteImagePaths(n)[0] || null,
                image_paths: getNoteImagePaths(n),
                treatment_text: n.treatment_text,
            })),
        })

        generationProgress.value = 50
        updateGenerationStep(1, 'completed')

        generationCurrentStep.value = 2
        updateGenerationStep(2, 'in-progress')

        const pdfResult = await store.generatePdf(uuid)

        if (!pdfResult.status) {
            showGenerationOverlay.value = false
            const errorCode = pdfResult.error_code
            if (errorCode === 'quota_exceeded' || errorCode === 'no_active_subscription') {
                showSnackbar(pdfResult.message || t('common.pdfQuotaExceeded'), 'error')
                setTimeout(() => router.push({ name: 'Subscription' }), 500)
            } else {
                showSnackbar(pdfResult.message || t('supervisionReport.errors.pdfFailed'), 'error')
            }
            return
        }

        const pdfFileUrl = pdfResult.data?.file_url

        if (pdfResult.data?.pdf_usage) {
            try {
                const user = await getUser()
                if (user) {
                    user.pdf_usage = pdfResult.data.pdf_usage
                    await saveUser(user)
                }
            } catch { }
        }

        generationProgress.value = 75
        updateGenerationStep(2, 'completed')

        generationCurrentStep.value = 3
        updateGenerationStep(3, 'in-progress')
        generationProgress.value = 100
        updateGenerationStep(3, 'completed')

        await new Promise(resolve => setTimeout(resolve, 800))
        showGenerationOverlay.value = false

        showSnackbar(t('supervisionReport.pdfSuccess'), 'success')

        shareData.value = {
            uuid: uuid,
            title: form.project_name || t('supervisionReport.defaultTitle'),
        }

        if (pdfFileUrl) {
            await openUrl(pdfFileUrl)
        }

    } catch (e) {
        console.error('Generate PDF error:', e)
        updateGenerationStep(generationCurrentStep.value, 'error')
        await new Promise(resolve => setTimeout(resolve, 1500))
        showGenerationOverlay.value = false
        showSnackbar(t('supervisionReport.errors.pdfFailed'), 'error')
    } finally {
        isGenerating.value = false
    }
}

const loadExistingReport = async () => {
    const id = route.params.reportId
    if (!id) return

    const res = await store.loadFullReport(id)
    if (res.status && res.data) {
        const rpt = res.data.report
        reportUuid.value = rpt.uuid

        Object.assign(form, {
            project_name: rpt.project_name || '',
            file_name: rpt.file_name || '',
            log_date_from: rpt.log_date_from || '',
            log_date_to: rpt.log_date_to || '',
            serial_number: rpt.serial_number || '',
            address: rpt.address || '',
            attendees: rpt.attendees || '',
            additional_roles: rpt.additional_roles || '',
            author_name: rpt.author_name || '',
            receiver_signature: rpt.receiver_signature || '',
            supervisor_signature: rpt.supervisor_signature || '',
        })

        form.notes = (res.data.notes || []).map(n => {
            const imagePaths = Array.isArray(n.image_paths) && n.image_paths.length
                ? n.image_paths
                : (n.image_path ? [n.image_path] : [])
            return {
                note_type: n.note_type || '',
                description: n.description || '',
                images: imagePaths.map(path => ({ path, file: null, preview: null })),
                treatment_text: n.treatment_text || '',
                expanded: false,
            }
        })
    }
}

const handleOnline = () => { isOnline.value = true }
const handleOffline = () => { isOnline.value = false }

onMounted(() => {
    if (setBackButton) {
        setBackButton(true, goBack)
    }
    if (isEditMode.value) {
        loadExistingReport()
    }
    window.addEventListener('online', handleOnline)
    window.addEventListener('offline', handleOffline)
})

onUnmounted(() => {
    if (setBackButton) {
        setBackButton(false, null)
    }
    window.removeEventListener('online', handleOnline)
    window.removeEventListener('offline', handleOffline)
})
</script>

<style scoped>
.supervision-page {
    --accent-start: #4dd0e1;
    --accent-end: #00838f;
    --accent: #00838f;
    --accent-shadow: rgba(0, 131, 143, 0.26);
    --accent-soft: rgba(0, 131, 143, 0.1);
    max-width: 640px;
    margin: 0 auto;
    padding: 0 0 calc(96px + var(--safe-area-bottom, 0px));
    background: #f4f6f9;
    min-height: 100vh;
}

/* ===== Hero Header ===== */
.report-hero {
    position: relative;
    display: flex;
    align-items: center;
    gap: 14px;
    margin: 12px 16px 0;
    padding: 18px 20px;
    border-radius: 20px;
    background: linear-gradient(135deg, var(--accent-start), var(--accent-end));
    box-shadow: 0 10px 26px var(--accent-shadow);
    color: white;
    overflow: hidden;
}

.report-hero::after {
    content: '';
    position: absolute;
    top: -50px;
    left: -30px;
    width: 150px;
    height: 150px;
    background: rgba(255, 255, 255, 0.12);
    border-radius: 50%;
    pointer-events: none;
}

.report-hero-icon {
    width: 52px;
    height: 52px;
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.22);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    z-index: 1;
}

.report-hero-text {
    min-width: 0;
    z-index: 1;
}

.report-hero-title {
    font-size: 19px;
    font-weight: 800;
    margin: 0;
    line-height: 1.2;
}

.report-hero-subtitle {
    font-size: 13px;
    font-weight: 500;
    margin: 3px 0 0;
    opacity: 0.92;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* ===== Tabs — sticky segmented control ===== */
.tabs-nav {
    display: flex;
    gap: 6px;
    padding: 7px;
    margin: 14px 16px 0;
    background: white;
    border-radius: 16px;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    box-shadow: 0 3px 14px rgba(0, 0, 0, 0.05);
    position: sticky;
    top: 8px;
    z-index: 20;
    scrollbar-width: none;
}

.tabs-nav::-webkit-scrollbar {
    display: none;
}

.tab-btn {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 9px 15px;
    border: none;
    border-radius: 12px;
    background: transparent;
    font-size: 13px;
    font-weight: 600;
    color: #7a8590;
    cursor: pointer;
    transition: all 0.25s ease;
    white-space: nowrap;
    font-family: inherit;
}

.tab-btn .v-icon {
    color: #9aa4ae;
    transition: color 0.25s;
}

.tab-btn.active {
    background: linear-gradient(135deg, var(--accent-start), var(--accent-end));
    color: white;
    box-shadow: 0 5px 14px var(--accent-shadow);
}

.tab-btn.active .v-icon {
    color: white !important;
}

.tab-label {
    font-size: 12.5px;
}

/* ===== Content ===== */
.tab-content {
    padding: 0 16px;
}

.tab-panel {
    padding: 16px 0 4px;
    animation: fadeIn 0.28s ease;
}

@keyframes fadeIn {
    from {
        opacity: 0;
        transform: translateY(6px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.form-section {
    display: flex;
    flex-direction: column;
    gap: 16px;
    background: white;
    padding: 20px 16px;
    border-radius: 18px;
    box-shadow: 0 3px 14px rgba(0, 0, 0, 0.05);
}

.notes-section {
    gap: 12px;
    background: transparent;
    padding: 0;
    box-shadow: none;
}

.modern-field :deep(.v-field) {
    border-radius: 12px;
    font-size: 14px;
    background: #f7f9fb;
    transition: background 0.2s;
}

.modern-field :deep(.v-field--focused) {
    background: #ffffff;
}

.field-label {
    font-size: 13px;
    font-weight: 700;
    color: #3a4650;
    margin-bottom: 8px;
    display: block;
}

.signature-section {
    margin-top: 2px;
    padding: 14px;
    border: 1.5px dashed #dfe4e9;
    border-radius: 14px;
    background: #fbfcfd;
}

.record-card {
    background: white;
    border: 1px solid #eef1f4;
    border-radius: 16px;
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 12px;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.045);
}

.record-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.note-accordion-card {
    background: white;
    border: 1px solid #eef1f4;
    border-radius: 16px;
    overflow: hidden;
    padding: 0;
    gap: 0;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.045);
}

.accordion-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 14px 16px;
    cursor: pointer;
    user-select: none;
    gap: 8px;
    transition: background 0.2s;
}

.accordion-header:active {
    background: #f6f8fa;
}

.accordion-header-info {
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 1;
    min-width: 0;
}

.note-type-display {
    font-size: 14px;
    font-weight: 600;
    color: #333;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.accordion-header-actions {
    display: flex;
    align-items: center;
    gap: 4px;
    flex-shrink: 0;
}

.accordion-chevron {
    color: #9aa4ae;
    transition: transform 0.25s ease;
}

.accordion-chevron.open {
    transform: rotate(180deg);
}

.accordion-body {
    padding: 0 16px 16px;
    display: flex;
    flex-direction: column;
    gap: 12px;
    border-top: 1px solid #f0f2f5;
    padding-top: 14px;
}

.record-number {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 26px;
    height: 26px;
    padding: 0 8px;
    border-radius: 8px;
    font-size: 12.5px;
    font-weight: 800;
    color: var(--accent);
    background: var(--accent-soft);
}

.remove-btn {
    background: none;
    border: none;
    cursor: pointer;
    padding: 2px;
    display: flex;
    align-items: center;
}

.add-record-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    padding: 14px;
    border: 2px dashed #d3dae0;
    border-radius: 14px;
    background: white;
    font-size: 14px;
    font-weight: 700;
    color: #6a7681;
    cursor: pointer;
    transition: all 0.2s;
    font-family: inherit;
}

.add-record-btn:hover {
    border-color: var(--accent);
    color: var(--accent);
    background: var(--accent-soft);
}

.add-record-btn .v-icon {
    color: var(--accent);
}

.image-upload-area {
    margin-top: 2px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.image-preview-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.note-upload-buttons {
    display: flex;
    gap: 10px;
}

.note-upload-btn {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 16px 8px;
    border: 2px dashed #d3dae0;
    border-radius: 12px;
    cursor: pointer;
    font-size: 11.5px;
    color: #6a7681;
    font-weight: 600;
    transition: border-color 0.2s, background 0.2s;
}

.note-upload-btn:active {
    background: var(--accent-soft);
    border-color: var(--accent);
}

.image-preview {
    position: relative;
    min-width: 0;
}

.image-preview img {
    display: block;
    width: 100%;
    height: 150px;
    object-fit: cover;
    border-radius: 12px;
    border: 1px solid #e0e0e0;
}

.remove-image-btn {
    position: absolute;
    top: 6px;
    inset-inline-end: 6px;
    background: rgba(0, 0, 0, 0.6);
    border: none;
    border-radius: 50%;
    width: 26px;
    height: 26px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

/* ===== Bottom Action ===== */
.bottom-action {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    padding: 12px 16px calc(12px + var(--safe-area-bottom, 0px));
    background: rgba(255, 255, 255, 0.92);
    backdrop-filter: blur(12px);
    border-top: 1px solid #eceff2;
    z-index: 100;
    display: flex;
    gap: 10px;
    justify-content: center;
    max-width: 640px;
    margin: 0 auto;
}

.save-btn,
.generate-btn,
.share-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 14px;
    border: none;
    border-radius: 14px;
    color: white;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s;
    font-family: inherit;
}

.save-btn {
    flex: 0 0 auto;
    padding: 14px 18px;
    background: #eef1f4;
    color: #48555f;
}

.save-btn:not(:disabled):hover {
    background: #e4e8ec;
    transform: translateY(-1px);
}

.share-btn {
    flex: 0 0 auto;
    padding: 14px 18px;
    background: #1976d2;
    box-shadow: 0 4px 12px rgba(25, 118, 210, 0.3);
}

.share-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 18px rgba(25, 118, 210, 0.4);
}

.generate-btn {
    flex: 1;
    background: linear-gradient(135deg, var(--accent-start), var(--accent-end));
    box-shadow: 0 5px 16px var(--accent-shadow);
}

.generate-btn:not(:disabled):hover {
    transform: translateY(-1px);
    box-shadow: 0 8px 22px var(--accent-shadow);
}

.save-btn:disabled,
.generate-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

@media (min-width: 600px) {
    .supervision-page {
        max-width: 700px;
    }

    .bottom-action {
        max-width: 700px;
    }
}
</style>
