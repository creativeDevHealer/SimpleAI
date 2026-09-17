<template>
    <v-container class="report-management-container">
        <v-card class="report-card" elevation="0">
            <!-- כותרת העמוד -->
            <div class="page-header">
                <h1 class="page-title">{{ $t('report.management.title') }}</h1>
                <p class="page-subtitle">{{ $t('report.management.subtitle') }}</p>
            </div>

            <!-- פרטי הדוח -->
            <div v-if="isLoading" class="report-info-section skeleton-section">
                <div class="skeleton-title"></div>
                <div class="skeleton-date"></div>
            </div>
            <div v-else-if="currentReport" class="report-info-section">
                <div class="report-title-row">
                    <h2 class="report-main-title">{{ currentReport.title || t('common.untitled') }}</h2>
                    <span v-if="currentReport.status" :class="['status-badge', `status-${currentReport.status}`]">
                        {{ getStatusText(currentReport.status) }}
                    </span>
                </div>
                <p class="report-created-date">
                    <v-icon size="16" class="date-icon">mdi-calendar</v-icon>
                    {{ t('common.createdOn') }}: {{ formatDate(currentReport.created_at) }}
                </p>
            </div>

            <!-- כפתורי ניווט עליונים -->
            <div class="top-action-buttons">
                <v-btn variant="outlined" size="large" @click="goToReportDetails" class="nav-btn">
                    <v-icon start>mdi-file-document-edit</v-icon>
                    {{ $t('report.management.reportDetails') }}
                </v-btn>

                <v-btn variant="flat" size="large" @click="addNewIssue" class="add-issue-btn">
                    <v-icon start>mdi-plus-circle</v-icon>
                    {{ $t('report.management.addIssue') }}
                </v-btn>
            </div>

            <!-- רשימת התקלות -->
            <template v-if="isLoading">
                <div class="issues-section">
                    <div class="skeleton-section-title"></div>
                    <div class="skeleton-issues">
                        <div class="skeleton-issue" v-for="n in 3" :key="n"></div>
                    </div>
                </div>
            </template>
            <template v-else-if="issues.length > 0">
                <div class="issues-section">
                    <h2 class="section-title">{{ $t('report.management.issuesList') }}</h2>

                    <!-- Custom Accordion לקטגוריות -->
                    <VueDraggable v-model="orderedGroups" :animation="150" handle=".category-drag-handle"
                        :disabled="isReadOnly" :force-fallback="true" :fallback-tolerance="3"
                        fallback-class="category-touch-dragging" ghost-class="category-ghost"
                        @start="onCategoryDragStart" @end="onCategoryDragEnd">
                        <IssueAccordion v-for="group in orderedGroups" :key="group.categoryName" :initial-open="false">
                            <template #header>
                                <div class="category-header-content">
                                    <v-icon v-if="!isReadOnly" size="20" class="category-drag-handle" @click.stop>
                                        mdi-drag-vertical
                                    </v-icon>
                                    <v-icon size="20" class="category-header-icon">mdi-tag</v-icon>
                                    <h3 class="category-title">{{ group.categoryName }}</h3>
                                    <v-progress-circular v-if="group.issues.some(i => isUploading(i.uuid))"
                                        indeterminate size="18" width="2" color="white" class="ms-2" />
                                </div>
                            </template>
                            <template #content>
                                <VueDraggable v-model="group.issues" :animation="150" handle=".issue-drag-handle"
                                    :disabled="isReadOnly" :force-fallback="true" :fallback-tolerance="3"
                                    fallback-class="issue-touch-dragging" ghost-class="issue-ghost" class="issues-grid"
                                    @start="onIssueDragStart" @end="() => onIssueDragEnd(group)">
                                    <div v-for="issue in group.issues" :key="issue.id"
                                        :class="['issue-card', { 'issue-card--handled': isHandled(issue) }]"
                                        @click="editIssue(issue)">
                                        <div class="issue-content">
                                            <v-icon v-if="!isReadOnly" size="20" class="issue-drag-handle"
                                                @click.stop>mdi-drag-vertical</v-icon>
                                            <div class="issue-number-badge">{{ issue.displayNumber }}</div>
                                            <div class="issue-body">
                                                <div class="issue-title">{{ issue.name || '' }}</div>
                                                <div class="issue-meta">
                                                    <div class="issue-status-chip"
                                                        :class="getStatusClass(issue.status)">
                                                        <span>{{ getStatusLabel(issue.status) }}</span>
                                                    </div>
                                                    <div v-if="issue.control_status && issue.control_status !== 'not-display'" class="issue-status-chip"
                                                        :class="getControlStatusClass(issue.control_status)">
                                                        <span>{{ t('report.control') }}: {{ getControlStatusLabel(issue.control_status) }}</span>
                                                    </div>
                                                    <div v-if="issueImagesCount(issue) > 0" class="issue-images-chip"
                                                        :title="$t('report.management.imagesCount')">
                                                        <v-icon size="12">mdi-camera</v-icon>
                                                        <span>{{ issueImagesCount(issue) }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="issue-actions">
                                                <v-btn icon size="small" variant="text"
                                                    @click.stop="confirmDelete(issue)" class="action-icon delete-icon">
                                                    <v-icon size="18">mdi-delete-outline</v-icon>
                                                    <v-tooltip activator="parent" location="top">
                                                        {{ $t('report.management.delete') }}
                                                    </v-tooltip>
                                                </v-btn>
                                            </div>
                                        </div>
                                    </div>
                                </VueDraggable>
                            </template>
                        </IssueAccordion>
                    </VueDraggable>
                </div>
            </template>

            <!-- הודעה כשאין תקלות -->
            <div v-else class="no-issues">
                <v-icon size="80" color="grey-lighten-1">mdi-clipboard-text-outline</v-icon>
                <p class="no-issues-text">{{ $t('report.management.noIssues') }}</p>
            </div>

            <!-- כפתורי פעולות תחתונים -->
            <div class="bottom-action-buttons" v-if="issues.length > 0">
                <!-- תצוגה מקדימה - זמין תמיד (מציג HTML) -->
                <v-btn variant="outlined" size="large" @click="showPreview" :loading="isLoadingPreview"
                    :disabled="!hasInternet" class="preview-btn">
                    <v-icon start>mdi-eye</v-icon>
                    {{ $t('report.management.preview') }}
                </v-btn>

                <!-- הורד דוח - רק אם הדוח הופק -->
                <!-- <v-btn variant="outlined" size="large" @click="downloadReport"
                    :disabled="!hasInternet || !isReportCompleted" class="download-btn">
                    <v-icon start>mdi-download</v-icon>
                    הורד דוח
                </v-btn> -->

                <!-- הפקת דוח - תמיד זמין (אם יש אינטרנט ותקלות) -->
                <v-tooltip location="top" :disabled="pendingUploads === 0">
                    <template v-slot:activator="{ props: tooltipProps }">
                        <v-btn variant="flat" size="large" @click="generateReport" :loading="isGeneratingReport"
                            :disabled="!hasInternet || issues.length === 0 || pendingUploads > 0" class="generate-btn"
                            v-bind="tooltipProps">
                            <v-icon start>mdi-file-pdf-box</v-icon>
                            {{ isReportCompleted ? $t('report.regenerate') : $t('report.management.generate') }}
                        </v-btn>
                    </template>
                    <span>{{ t('report.waitingForImages') }}</span>
                </v-tooltip>
            </div>
        </v-card>

        <!-- Overlay להפקת דוח -->
        <ReportGenerationOverlay :show="showGenerationOverlay" :progress="generationProgress"
            :current-step="generationCurrentStep" :steps="generationSteps" />

        <!-- Dialog למחיקת תקלה -->
        <v-dialog v-model="deleteDialog" max-width="500">
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon color="warning" class="me-2">mdi-alert</v-icon>
                    {{ $t('report.management.deleteConfirmTitle') }}
                </v-card-title>
                <v-card-text class="dialog-text">
                    {{ $t('report.management.deleteConfirmMessage') }}
                    <br><br>
                    <strong>"{{ issueToDelete?.name }}"</strong>
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="deleteDialog = false">
                        {{ $t('report.management.cancel') }}
                    </v-btn>
                    <v-btn color="error" variant="elevated" @click="deleteIssue">
                        {{ $t('report.management.confirmDelete') }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Dialog לתצוגה מקדימה -->
        <v-dialog v-model="previewDialog" fullscreen>
            <v-card>
                <v-toolbar dark color="primary">
                    <v-btn icon dark @click="previewDialog = false">
                        <v-icon>mdi-close</v-icon>
                    </v-btn>
                    <v-toolbar-title>{{ $t('report.management.previewTitle') }}</v-toolbar-title>
                </v-toolbar>

                <v-card-text class="preview-content">
                    <div v-if="previewHtml" v-html="previewHtml" class="report-preview"></div>
                    <div v-else class="preview-loading">
                        <v-progress-circular indeterminate color="primary" size="64"></v-progress-circular>
                        <p>{{ $t('report.management.loadingPreview') }}</p>
                    </div>
                </v-card-text>
            </v-card>
        </v-dialog>

        <!-- Progress Dialog ליצירת דוח -->
        <v-dialog v-model="progressDialog" persistent max-width="500">
            <v-card>
                <v-card-title class="dialog-title">
                    {{ $t('report.management.generatingReport') }}
                </v-card-title>
                <v-card-text class="progress-content">
                    <v-progress-linear v-model="generationProgress" color="primary" height="25" striped>
                        <template v-slot:default="{ value }">
                            <strong>{{ Math.ceil(value) }}%</strong>
                        </template>
                    </v-progress-linear>
                    <p class="progress-text">{{ progressMessage }}</p>
                </v-card-text>
            </v-card>
        </v-dialog>

        <!-- Dialog לשגיאת אינטרנט -->
        <v-dialog v-model="noInternetDialog" max-width="400">
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon color="error" class="me-2">mdi-wifi-off</v-icon>
                    {{ $t('report.management.noInternetTitle') }}
                </v-card-title>
                <v-card-text class="dialog-text">
                    {{ $t('report.management.noInternetMessage') }}
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn color="primary" variant="elevated" @click="noInternetDialog = false">
                        {{ $t('report.management.ok') }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { ref, onMounted, computed, inject, onUnmounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useReportStore } from '../stores/report'
import { useSnackbar } from '../composables/useSnackbar'
import { useUploadStatus } from '@/composables/useUploadStatus'
import IssueAccordion from '../components/IssueAccordion.vue'
import ReportGenerationOverlay from '../components/common/ReportGenerationOverlay.vue'
import { VueDraggable } from 'vue-draggable-plus'
import { fetchApi } from '@/plugins/axios'
import { getBaseUrl } from '@/config/baseUrl'
import { Capacitor } from '@capacitor/core'
import { Browser } from '@capacitor/browser'
import { getUser, saveUser, getToken } from '@/utils/tokenStorage'

const { t } = useI18n()
const router = useRouter()
const route = useRoute()
const reportStore = useReportStore()
const setBackButton = inject('setBackButton')
const { showSnackbar } = useSnackbar()
const { isUploading, pendingUploads } = useUploadStatus()

// UUID מה-route - תמיד זהה, עובד גם online וגם offline
const reportUuid = computed(() => route.params.reportId)

// ID מספרי מה-Store - לקריאות שרת יעילות יותר (אם זמין)
const reportNumericId = computed(() => {
    if (reportStore.currentReport?.id && reportStore.currentReport.uuid === reportUuid.value) {
        return reportStore.currentReport.id
    }
    return null
})

// reportId - משמש לקריאות API: מעדיף ID מספרי אם זמין, אחרת UUID
const reportId = computed(() => reportNumericId.value || reportUuid.value)

// קריאה ישירה מה-Store - מתעדכן אוטומטית כשה-Store משתנה
const currentReport = computed(() => reportStore.currentReport)
const issues = computed(() => reportStore.issues)
const reportCategories = computed(() => reportStore.reportCategories)

// State
const isLoading = ref(true)

const deleteDialog = ref(false)
const issueToDelete = ref(null)
const previewDialog = ref(false)
const progressDialog = ref(false)
const noInternetDialog = ref(false)
const isLoadingPreview = ref(false)
const isGeneratingReport = ref(false)
const generationProgress = ref(0)
const progressMessage = ref('')
const previewHtml = ref('')
const hasInternet = ref(true)
const needsInternet = ref(false)
const showGenerationOverlay = ref(false)
const generationCurrentStep = ref(0)
const generationSteps = ref([
    { id: 1, label: t('sync.preparingData'), icon: 'mdi-database-sync', status: 'pending' },
    { id: 2, label: t('sync.collectingImages'), icon: 'mdi-image-multiple', status: 'pending' },
    { id: 3, label: t('sync.processingStandards'), icon: 'mdi-file-document-check', status: 'pending' },
    { id: 4, label: t('common.generatingPdf'), icon: 'mdi-file-pdf-box', status: 'pending' },
    { id: 5, label: t('common.openingFile'), icon: 'mdi-open-in-new', status: 'pending' }
])

// Computed - האם הדוח הופק
const isReportCompleted = computed(() => currentReport.value?.status === 'completed')

/**
 * פתיחת URL - תומך גם בדפדפן וגם באפליקציית מובייל
 * @param {string} url - הכתובת לפתיחה
 */
const openUrl = async (url) => {
    if (Capacitor.isNativePlatform()) {
        // אפליקציית מובייל - InAppBrowser
        await Browser.open({ url })
    } else {
        // דפדפן - טאב חדש
        window.open(url, '_blank')
    }
}

// Computed
const reportsGenerated = computed(() => reportStore.reportsCount)

// קיבוץ תקלות לפי קטגוריה - עם מיון לפי report_categories
// תמיד מקבץ לפי שם הקטגוריה (categoryName) - מתעלם מקטגוריות כפולות
const groupedIssues = computed(() => {
    const groups = new Map()

    if (!reportCategories.value || reportCategories.value.length === 0) {
        // אם אין reportCategories, נשתמש בלוגיקה פשוטה - מיספור לפי סדר הופעה
        let categoryNumber = 0

        issues.value.forEach((issue) => {
            const categoryName = issue.category_name || t('common.noCategory')

            // בדיקה אם הקטגוריה כבר קיימת (לפי שם!)
            if (!groups.has(categoryName)) {
                categoryNumber++
                groups.set(categoryName, {
                    categoryName: categoryName,
                    categoryNumber: categoryNumber,
                    issues: []
                })
            }

            const group = groups.get(categoryName)
            const issueNumberInCategory = group.issues.length + 1

            group.issues.push({
                ...issue,
                displayNumber: `${group.categoryNumber}.${issueNumberInCategory}`
            })
        })

        return Array.from(groups.values())
    }

    // קטגוריות מגיעות כבר ממוינות לפי סדר הרשומות ב-DB (id ASC) — אין מיון נוסף
    const sortedCategories = [...reportCategories.value]

    // יצירת מפה של קטגוריות לפי שם (לא ID/UUID) - מיזוג קטגוריות עם שם זהה
    const categoryNameToOrderMap = new Map()
    sortedCategories.forEach((cat, index) => {
        const categoryName = cat.name

        // אם עדיין לא שמרנו את הקטגוריה הזו (לפי שם) - נשמור אותה
        if (!categoryNameToOrderMap.has(categoryName)) {
            categoryNameToOrderMap.set(categoryName, {
                order: categoryNameToOrderMap.size + 1, // מספר סידורי לפי סדר updated_at
                name: categoryName,
                icon: cat.icon
            })
        }
    })

    // מיון התקלות לפי סדר הקטגוריות (לפי שם!)
    const sortedIssues = [...issues.value].sort((a, b) => {
        const categoryNameA = a.category_name || t('common.noCategory')
        const categoryNameB = b.category_name || t('common.noCategory')
        const orderA = categoryNameToOrderMap.get(categoryNameA)?.order || 9999
        const orderB = categoryNameToOrderMap.get(categoryNameB)?.order || 9999
        return orderA - orderB
    })

    // קיבוץ התקלות לפי שם הקטגוריה
    sortedIssues.forEach((issue) => {
        const categoryName = issue.category_name || t('common.noCategory')
        const categoryData = categoryNameToOrderMap.get(categoryName)

        if (!groups.has(categoryName)) {
            groups.set(categoryName, {
                categoryName: categoryName,
                categoryNumber: 0, // יעודכן אחר כך רק לקטגוריות עם תקלות
                issues: []
            })
        }

        const group = groups.get(categoryName)
        group.issues.push(issue)
    })

    // עכשיו נספור רק קטגוריות שיש להן תקלות בפועל
    let categoryCounter = 0
    const groupsArray = Array.from(groups.values())
    groupsArray.forEach((group) => {
        if (group.issues.length > 0) {
            categoryCounter++
            group.categoryNumber = categoryCounter

            // הוספת displayNumber לכל תקלה
            group.issues.forEach((issue, index) => {
                issue.displayNumber = `${group.categoryNumber}.${index + 1}`
            })
        }
    })

    return groupsArray
})

// ===== Drag & Drop — סידור מחדש של קטגוריות ותקלות =====

// דוח בסטטוס סגור — קריאה בלבד, ללא גרירה
const READONLY_STATUSES = ['locked', 'signed', 'finalized']
const isReadOnly = computed(() =>
    READONLY_STATUSES.includes(currentReport.value?.status)
)

// מראה מקומי של groupedIssues לגרירה — מונע "קפיצה" בזמן גרירה
// (computed מחשב מחדש כל הזמן ומאפס את מיקום ה-DOM באמצע גרירה).
const orderedGroups = ref([])
const isDraggingCategory = ref(false)
const isDraggingIssue = ref(false)

watch(
    groupedIssues,
    (val) => {
        if (isDraggingCategory.value || isDraggingIssue.value) return
        orderedGroups.value = val.map((g) => ({ ...g, issues: [...g.issues] }))
    },
    { immediate: true }
)

const onCategoryDragStart = () => {
    isDraggingCategory.value = true
}

// סיום גרירת קטגוריות — בונה סדר UUID לפי סדר הקבוצות החדש
const onCategoryDragEnd = async () => {
    const orderedUuids = []
    orderedGroups.value.forEach((g) => {
        reportCategories.value
            .filter((c) => c.name === g.categoryName)
            .forEach((c) => orderedUuids.push(c.uuid))
    })
    try {
        if (orderedUuids.length === 0) return
        await reportStore.reorderCategories(orderedUuids)
    } finally {
        await nextTick()
        isDraggingCategory.value = false
    }
}

const onIssueDragStart = () => {
    isDraggingIssue.value = true
}

// סיום גרירת תקלות בתוך קטגוריה
const onIssueDragEnd = async (group) => {
    const orderedUuids = group.issues.map((i) => i.uuid)
    const categoryUuid =
        group.issues[0]?.category_uuid ||
        reportCategories.value.find((c) => c.name === group.categoryName)?.uuid
    try {
        if (!categoryUuid || orderedUuids.length === 0) return
        await reportStore.reorderIssues(categoryUuid, orderedUuids)
    } finally {
        await nextTick()
        isDraggingIssue.value = false
    }
}

// מספר התמונות של תקלה — לצ'יפ הספירה
const issueImagesCount = (issue) =>
    issue?.images_count ?? (Array.isArray(issue?.images) ? issue.images.length : 0)

// Methods
const checkInternetConnection = () => {
    hasInternet.value = reportStore.checkInternetConnection()
    return hasInternet.value
}

const editIssue = (issue) => {
    // מעבר לעמוד עריכת תקלה
    // תמיד משתמשים ב-UUID ל-URL - עובד גם online וגם offline
    router.push({
        name: 'AddIssue',
        params: {
            reportId: reportUuid.value,
            issueId: issue.uuid
        },
        query: {
            categoryId: issue.categoryId,
            categoryUuid: issue.category_uuid,
            categoryName: issue.category_name,
            categoryNumber: issue.categoryNumber || 1
        }
    })
}

const confirmDelete = (issue) => {
    issueToDelete.value = issue
    deleteDialog.value = true
}

const deleteIssue = async () => {
    if (!issueToDelete.value) return

    try {
        // מחיקה דרך Store - הוא יטפל בהכל (שרת/מכשיר/סנכרון)
        await reportStore.deleteIssue(issueToDelete.value.id, issueToDelete.value.uuid)
        await reportStore.getFullReport(reportUuid.value)
    } catch (error) {
        console.error('Error deleting issue:', error)
        alert(t('issue.deleteError'))
    } finally {
        deleteDialog.value = false
        issueToDelete.value = null
    }
}

// איפוס שלבי הפקה
const resetGenerationSteps = () => {
    generationSteps.value = generationSteps.value.map(step => ({
        ...step,
        status: 'pending'
    }))
    generationCurrentStep.value = 0
    generationProgress.value = 0
}

// עדכון שלב הפקה
const updateGenerationStep = (stepIndex, status) => {
    if (stepIndex >= 0 && stepIndex < generationSteps.value.length) {
        generationSteps.value[stepIndex].status = status
    }
}

// תצוגה מקדימה של הדוח - פתיחת תצוגת HTML לפני הפקת PDF
const showPreview = async () => {
    if (!checkInternetConnection()) {
        noInternetDialog.value = true
        return
    }

    // שימוש ב-route preview שמחזיר HTML של הדוח (לא PDF)
    const baseUrl = getBaseUrl().replace(/\/$/, '') // הסרת slash סופי
    // הוספת timestamp למניעת caching ב-WebView
    const timestamp = new Date().getTime()
    const token = await getToken()
    const previewUrl = `${baseUrl}/pdf/preview/${reportUuid.value}?t=${timestamp}&token=${encodeURIComponent(token || '')}`
    await openUrl(previewUrl)
}

// הורדת דוח
const downloadReport = async () => {
    if (!isReportCompleted.value) return

    // שימוש ב-route generate שמחזיר PDF להורדה
    const baseUrl = getBaseUrl().replace(/\/$/, '') // הסרת slash סופי
    // הוספת timestamp למניעת caching ב-WebView
    const timestamp = new Date().getTime()
    const token = await getToken()
    const pdfUrl = `${baseUrl}/pdf/generate/${reportUuid.value}?t=${timestamp}&token=${encodeURIComponent(token || '')}`
    await openUrl(pdfUrl)
}

const generateReport = async () => {
    if (!checkInternetConnection()) {
        noInternetDialog.value = true
        return
    }

    if (issues.value.length === 0) {
        return
    }

    // איפוס ופתיחת Overlay
    resetGenerationSteps()
    showGenerationOverlay.value = true
    isGeneratingReport.value = true

    try {
        // שליחת הבקשה לשרת מיד ברקע כדי לחסוך זמן
        const pdfApiPromise = fetchApi(`api/pdf/save/${reportUuid.value}`, {
            method: 'POST'
        })

        // שלב 1: מכין את הנתונים
        generationCurrentStep.value = 0
        updateGenerationStep(0, 'in-progress')
        await new Promise(resolve => setTimeout(resolve, 800))
        generationProgress.value = 20
        updateGenerationStep(0, 'completed')

        // שלב 2: אוסף תמונות
        generationCurrentStep.value = 1
        updateGenerationStep(1, 'in-progress')
        await new Promise(resolve => setTimeout(resolve, 1000))
        generationProgress.value = 40
        updateGenerationStep(1, 'completed')

        // שלב 3: מעבד תקנים
        generationCurrentStep.value = 2
        updateGenerationStep(2, 'in-progress')
        await new Promise(resolve => setTimeout(resolve, 800))
        generationProgress.value = 60
        updateGenerationStep(2, 'completed')

        // שלב 4: יוצר PDF - ממתין לתוצאת הקריאה שכבר רצה ברקע
        generationCurrentStep.value = 3
        updateGenerationStep(3, 'in-progress')

        // המתנה לתוצאה (הבקשה כבר שוגרה בתחילת הפונקציה)
        const response = await pdfApiPromise

        if (!response.status) {
            // סגירת ה-overlay
            showGenerationOverlay.value = false

            // בדיקת קוד שגיאה ספציפי למכסת PDF
            const errorCode = response.error_code
            let errorMessage = response.message || 'Failed to generate PDF'
            let shouldRedirectToSubscription = false

            if (errorCode === 'no_active_subscription') {
                errorMessage = t('report.management.pdfQuotaErrors.noActiveSubscription')
                shouldRedirectToSubscription = true
            } else if (errorCode === 'quota_exceeded') {
                if (response.data?.used && response.data?.limit) {
                    errorMessage = t('report.management.pdfQuotaErrors.quotaExceededDetails', {
                        used: response.data.used,
                        limit: response.data.limit,
                        remaining: response.data.remaining || 0
                    })
                } else {
                    errorMessage = t('report.management.pdfQuotaErrors.quotaExceeded')
                }
                errorMessage += '\n' + t('report.management.pdfQuotaErrors.upgradeRequired')
                shouldRedirectToSubscription = true
            }


            // מעבר לעמוד מנויים אם נדרש
            if (shouldRedirectToSubscription) {
                setTimeout(() => {
                    router.push({ name: 'Subscription' })
                    // הצגת snackbar
                    showSnackbar(errorMessage, 'error', { timeout: 3000 })
                }, 500)
            }

            return
        }

        // שמירת ה-URL של הקובץ שנוצר
        const pdfFileUrl = response.data?.file_url
        await reportStore.setCurrentUserPdfMetadata(reportUuid.value, response.data)

        // עדכון מונה הדוחות בנתונים המקומיים (לאופליין)
        if (response.data?.pdf_usage) {
            try {
                const user = await getUser()
                if (user) {
                    user.pdf_usage = response.data.pdf_usage
                    await saveUser(user)
                    console.log('✅ Updated local PDF usage after report generation')
                }
            } catch (error) {
                console.warn('Failed to update local PDF usage:', error)
            }
        }

        updateGenerationStep(3, 'completed')

        // שלב 5: מסיים
        generationCurrentStep.value = 4
        updateGenerationStep(4, 'in-progress')

        // עדכון סטטוס הדוח ל-completed (שומר גם ב-SQLite וגם בשרת)
        await reportStore.updateReportStatus(reportUuid.value, 'completed')

        generationProgress.value = 100
        updateGenerationStep(4, 'completed')

        // המתנה קצרה להצגת ההצלחה
        await new Promise(resolve => setTimeout(resolve, 800))

        // סגירת overlay ומעבר לצפייה ב-PDF
        showGenerationOverlay.value = false

        // פתיחת ה-PDF שנוצר
        if (pdfFileUrl) {
            await openUrl(pdfFileUrl)
        }

    } catch (error) {
        console.error('Error generating report:', error)

        // סימון שגיאה בשלב הנוכחי
        updateGenerationStep(generationCurrentStep.value, 'error')

        // המתנה קצרה ואז סגירה
        await new Promise(resolve => setTimeout(resolve, 1500))
        showGenerationOverlay.value = false

        alert(t('report.management.errorGenerating'))
    } finally {
        isGeneratingReport.value = false
    }
}

const getStatusLabel = (status) => {
    const labels = {
        'handled': t('issue.status.handled'),
        'completed': t('issue.status.handled'),
        'partially-handled': t('status.partiallyHandled'),
        'not-handled': t('issue.status.notHandled'),
        'in-progress': t('issue.status.inProgress'),
        'not-relevant': t('issue.status.notRelevant'),
        'not-display': t('common.dontDisplay')
    }
    return labels[status] || t('issue.status.notHandled')
}

const getStatusClass = (status) => {
    if (status === 'handled' || status === 'completed') return 'status-chip--handled'
    if (status === 'in-progress' || status === 'partially-handled') return 'status-chip--in-progress'
    if (status === 'not-relevant') return 'status-chip--not-relevant'
    return 'status-chip--not-handled'
}

const getControlStatusLabel = (status) => {
    const labels = {
        'valid': t('status.valid'),
        'invalid': t('status.invalid'),
        'needs-improvement': t('status.needsImprovement'),
        'not-relevant': t('issue.status.notRelevant'),
        'not-display': t('common.dontDisplay')
    }
    return labels[status] || status
}

const getControlStatusClass = (status) => {
    if (status === 'valid') return 'control-chip--valid'
    if (status === 'invalid') return 'control-chip--invalid'
    if (status === 'needs-improvement') return 'control-chip--needs-improvement'
    return 'control-chip--not-relevant'
}

const getStatusIcon = (status) => {
    if (status === 'handled' || status === 'completed') return 'mdi-check-circle'
    if (status === 'in-progress') return 'mdi-progress-clock'
    if (status === 'not-relevant') return 'mdi-minus-circle'
    return 'mdi-alert-circle'
}

const isHandled = (issue) => {
    return issue.status === 'handled' || issue.status === 'completed'
}

const addNewIssue = () => {
    // מעבר לעמוד בחירת קטגוריה - תמיד UUID ל-URL
    router.push({
        name: 'SelectCategory',
        params: { reportId: reportUuid.value }
    })
}

const goToReportDetails = () => {
    // מעבר לעמוד נתוני הדוח - תמיד UUID ל-URL
    if (reportUuid.value) {
        router.push({ name: 'ReportCreateBaseInfo', params: { reportId: reportUuid.value } })
    } else {
        router.push({ name: 'ReportCreateBaseInfo' })
    }
}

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

const goBackToFolder = () => {
    // חזרה לתיקייה או לדוחות שלי
    // קוראים את התיקייה האחרונה מה-store
    const folderId = reportStore.getLastFolderId()

    if (folderId) {
        router.push({ name: 'FolderView', params: { folderId } })
    } else {
        router.push({ name: 'MyReports' })
    }
}

// Event handlers לשמירה ב-ref כדי להסיר אותם ב-unmount
const handleOnline = async () => {
    hasInternet.value = true
    // הסנכרון מטופל ב-useSyncStatus עם refreshStoresAfterSync
    // currentReport ו-issues מתעדכנים אוטומטית כי הם computed מה-Store
}

const handleOffline = () => {
    hasInternet.value = false
}

// Lifecycle
onMounted(async () => {
    if (!reportId.value) {
        router.push('/');
        return;
    }

    // Setup back button
    setBackButton(true, goBackToFolder)

    checkInternetConnection()

    try {
        // טעינת דוח מלא עם כל התקלות - דרך Store
        // הנתונים יתעדכנו אוטומטית ב-computed (currentReport, issues)
        // 🔴 חשוב: תמיד משתמשים ב-UUID (reportUuid) ולא ב-reportId שעלול להיות ID מספרי
        await reportStore.getFullReport(reportUuid.value)
    } catch (error) {
        console.error('Error loading report:', error)
    } finally {
        isLoading.value = false
    }

    // האזנה לשינויים בחיבור לאינטרנט
    window.addEventListener('online', handleOnline)
    window.addEventListener('offline', handleOffline)
})

onUnmounted(() => {
    // Clear back button when leaving
    setBackButton(false, null)
    // הסרת event listeners למניעת memory leak וקריאות כפולות
    window.removeEventListener('online', handleOnline)
    window.removeEventListener('offline', handleOffline)
})
</script>

<style scoped>
/* Container */
.report-management-container {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
}

.report-card {
    max-width: 900px;
    width: 100%;
    padding: 48px 40px;
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

/* Page Header */
.page-header {
    text-align: center;
    margin-bottom: 24px;
    padding-bottom: 20px;
    border-bottom: 2px solid #f0f0f0;
}

.page-title {
    font-size: 28px;
    font-weight: 700;
    color: #333;
    margin-bottom: 2px;
}

.page-subtitle {
    font-size: 14px;
    color: #666;
    line-height: 1.6;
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

/* Skeleton Loading Styles */
.skeleton-section {
    padding: 24px;
}

.skeleton-title {
    height: 28px;
    width: 60%;
    background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
    background-size: 200% 100%;
    animation: shimmer 1.5s infinite;
    border-radius: 8px;
    margin-bottom: 12px;
}

.skeleton-date {
    height: 16px;
    width: 40%;
    background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
    background-size: 200% 100%;
    animation: shimmer 1.5s infinite;
    border-radius: 4px;
}

.skeleton-section-title {
    height: 24px;
    width: 30%;
    background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
    background-size: 200% 100%;
    animation: shimmer 1.5s infinite;
    border-radius: 6px;
    margin-bottom: 16px;
}

.skeleton-issues {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.skeleton-issue {
    height: 72px;
    background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
    background-size: 200% 100%;
    animation: shimmer 1.5s infinite;
    border-radius: 12px;
}

@keyframes shimmer {
    0% {
        background-position: 200% 0;
    }

    100% {
        background-position: -200% 0;
    }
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
    font-size: 24px;
    line-height: 26px;
    font-weight: 700;
    color: var(--text-dark-color);
    margin: 0;
    margin-bottom: 9px;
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

/* Top Navigation Buttons */
.top-action-buttons {
    display: flex;
    gap: 12px;
    justify-content: center;
    margin-bottom: 10px;
    flex-wrap: wrap;
}

.top-action-buttons .v-btn {
    min-width: 180px;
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

/* Bottom Action Buttons */
.bottom-action-buttons {
    display: flex;
    gap: 16px;
    justify-content: center;
    margin-top: 20px;
    padding-top: 15px;
    border-top: 2px solid #f0f0f0;
    flex-wrap: wrap;
}

.bottom-action-buttons .v-btn {
    min-width: 200px;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 54px;
    border-radius: 10px;
    font-size: 16px;
    transition: all 0.3s ease;
}

.preview-btn {
    border: 2px solid #59c043;
    color: #59c043;
}

.preview-btn:hover {
    background: rgba(102, 126, 234, 0.05);
    transform: translateY(-2px);
}

.generate-btn {
    background: linear-gradient(135deg, #c0de22 0%, #29b252 100%);
    color: #ffffff;
    font-weight: 600;
}

.generate-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(132, 250, 176, 0.4);
}

.download-btn {
    border: 2px solid #1976d2;
    color: #1976d2;
}

.download-btn:hover {
    background: rgba(25, 118, 210, 0.05);
    transform: translateY(-2px);
}

.download-btn:disabled,
.preview-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

/* Issues Section */
.issues-section {
    margin-top: 15px;
}

.section-title {
    font-size: 18px;
    font-weight: 600;
    color: #333;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
}

.category-header-content {
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 1;
}

.category-header-icon {
    color: #fff;
}

.category-title {
    font-size: 17px;
    font-weight: 700;
    color: #fff;
    margin: 0;
}

/* Drag handles */
.category-drag-handle {
    color: rgba(255, 255, 255, 0.85);
    cursor: grab;
    flex-shrink: 0;
    touch-action: none;
}

.category-drag-handle:active {
    cursor: grabbing;
}

.issue-drag-handle {
    color: #b0b6c3;
    cursor: grab;
    flex-shrink: 0;
    touch-action: none;
    /* larger touch target for mobile */
    padding: 4px 2px;
    margin: -4px -2px;
}

.issue-drag-handle:active {
    cursor: grabbing;
}

/* Issue ghost — dashed empty slot showing where the card will land */
.issue-ghost {
    border: 2px dashed rgba(102, 126, 234, 0.4) !important;
    background: rgba(102, 126, 234, 0.04) !important;
    box-shadow: none !important;
}

.issue-ghost .issue-content {
    visibility: hidden;
}

/* CSS fallback clone follows touch/mouse inside the open accordion. */
.issue-touch-dragging {
    opacity: 1 !important;
    pointer-events: none !important;
    transition: none !important;
    box-shadow: none !important;
    border-color: #667eea !important;
    z-index: 1000 !important;
    will-change: transform;
}

/* Image count chip */
.issue-images-chip {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 2px 7px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
    flex-shrink: 0;
    background: #f8fafc;
    color: #475569;
    border: 1px solid #e7eaee;
}

/* Category ghost — clean empty slot showing where the accordion will land. */
.category-ghost {
    opacity: 1 !important;
    background: rgba(102, 126, 234, 0.04) !important;
    border: 2px dashed rgba(102, 126, 234, 0.4) !important;
    border-radius: 12px;
    box-shadow: none !important;
}

.category-ghost>* {
    visibility: hidden;
}

/* Category clone follows touch/mouse directly, without a shadow or fade. */
.category-touch-dragging {
    opacity: 1 !important;
    pointer-events: none !important;
    transition: none !important;
    box-shadow: none !important;
    z-index: 1000 !important;
    will-change: transform;
}

.category-touch-dragging :deep(.accordion-header) {
    transition: none !important;
    box-shadow: none !important;
}

.issue-card--handled {
    opacity: 0.55;
}

.issue-card--handled .issue-number-badge {
    background: #f8fafc;
    border-color: #e2e8f0;
    color: #94a3b8;
}

/* Status Chip */
.issue-status-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 2px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.01em;
    white-space: nowrap;
    flex-shrink: 0;
    background: #f8fafc;
    border: 1px solid #e7eaee;
    color: #475569;
}

.issue-status-chip::before {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: 50%;
    flex-shrink: 0;
    background: #94a3b8;
}

.status-chip-icon {
    display: none;
}

.status-chip--handled::before {
    background: #22c55e;
}

.status-chip--handled {
    color: #15803d;
}

.status-chip--not-handled::before {
    background: #f97316;
}

.status-chip--not-handled {
    color: #c2410c;
}

.status-chip--in-progress::before {
    background: #3b82f6;
}

.status-chip--in-progress {
    color: #1d4ed8;
}

.status-chip--not-relevant::before {
    background: #94a3b8;
}

.status-chip--not-relevant {
    color: #64748b;
}

.control-chip--valid::before {
    background: #22c55e;
}

.control-chip--valid {
    color: #15803d;
}

.control-chip--invalid::before {
    background: #ef4444;
}

.control-chip--invalid {
    color: #b91c1c;
}

.control-chip--needs-improvement::before {
    background: #f59e0b;
}

.control-chip--needs-improvement {
    color: #b45309;
}

.control-chip--not-relevant::before {
    background: #94a3b8;
}

.control-chip--not-relevant {
    color: #64748b;
}

/* Issues Grid */
.issues-grid {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.issue-card {
    background: #ffffff;
    border-radius: 12px;
    padding: 10px 12px;
    border: 1px solid #e7eaee;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
    cursor: pointer;
}

.issue-card:hover {
    border-color: #d5dae1;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.07);
}

.issue-content {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
}

.issue-body {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.issue-number-badge {
    min-width: 38px;
    height: 38px;
    padding: 0 8px;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #15803d;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 12px;
    letter-spacing: 0.01em;
    flex-shrink: 0;
}

.issue-title {
    font-size: 13px;
    font-weight: 600;
    letter-spacing: -0.01em;
    text-align: start;
    color: #0f172a;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    line-height: 1.3;
}

.issue-meta {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}

.issue-actions {
    display: flex;
    gap: 4px;
    flex-shrink: 0;
}

.action-icon {
    color: #94a3b8;
    transition: color 0.15s ease, background-color 0.15s ease;
    border-radius: 8px;
}

.action-icon:hover {
    color: #475569;
    background: #f1f5f9;
}

.delete-icon:hover {
    color: #dc2626;
    background: #fef2f2;
}

/* No Issues State */
.no-issues {
    text-align: center;
    padding: 80px 20px;
}

.no-issues-text {
    font-size: 16px;
    color: #999;
    margin: 20px 0 32px;
    line-height: 1.6;
}


/* Dialogs */
.dialog-title {
    font-size: 20px;
    font-weight: 600;
    padding: 24px;
    background: #f8f9fa;
    color: #333;
    border-bottom: 1px solid #e0e0e0;
}

.dialog-text {
    padding: 24px;
    font-size: 15px;
    line-height: 1.7;
    color: #333;
}

.warning-text {
    color: #ff9800;
    font-weight: 500;
    background: #fff3e0;
    padding: 8px 12px;
    border-radius: 6px;
    display: inline-block;
    margin-top: 8px;
}

/* Preview Dialog */
.preview-content {
    padding: 0;
    height: calc(100vh - 64px);
    overflow-y: auto;
    background: #f5f5f5;
}

.report-preview {
    padding: 40px;
    max-width: 1000px;
    margin: 0 auto;
}

.preview-loading {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    height: 100%;
    gap: 24px;
}

.preview-loading p {
    font-size: 16px;
    color: #666;
    font-weight: 500;
}

/* Progress Dialog */
.progress-content {
    padding: 32px 24px;
}

.progress-text {
    text-align: center;
    margin-top: 20px;
    font-size: 15px;
    color: #666;
    font-weight: 500;
}

/* Dialog Actions */
:deep(.v-card-actions) {
    padding: 16px 24px;
    background: #f8f9fa;
    border-top: 1px solid #e0e0e0;
}

:deep(.v-card-actions .v-btn) {
    text-transform: none;
    font-weight: 600;
    font-size: 14px;
    border-radius: 8px;
    padding: 0 24px;
    height: 42px;
}

/* Responsive Design */
@media (max-width: 768px) {
    .report-management-container {
        padding: 20px 16px;
    }

    .report-card {
        padding: 32px 24px;
    }

    .page-title {
        font-size: 24px;
    }

    .page-subtitle {
        font-size: 13px;
    }

    .top-action-buttons,
    .bottom-action-buttons {
        flex-direction: row;
    }

    .top-action-buttons .v-btn,
    .bottom-action-buttons .v-btn {
        min-width: auto;
    }

    .section-title {
        font-size: 16px;
    }
}

@media (max-width: 480px) {
    .report-card {
        padding: 24px 20px;
    }

    .page-header {
        margin-bottom: 10px;
        padding-bottom: 10px;
    }

    .page-title {
        font-size: 22px;
    }

    .issue-card {
        padding: 8px 10px;
    }

    .issue-number-badge {
        min-width: 36px;
        height: 36px;
        font-size: 11px;
    }

    .issue-title {
        font-size: 12px;
    }

    .no-issues {
        padding: 60px 20px;
    }

    .bottom-action-buttons {
        flex-direction: column;
    }
}
</style>
