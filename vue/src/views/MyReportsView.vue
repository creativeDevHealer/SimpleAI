<template>
    <div class="my-reports-view">
        <div class="page-header">
            <div class="page-heading">
                <span class="page-heading-icon">
                    <v-icon size="25">mdi-folder-multiple-outline</v-icon>
                </span>
                <div>
                    <h1 class="page-title">{{ $t('report.myReports.title') }}</h1>
                    <p class="page-subtitle">{{ regularFolders.length }} {{ $t('report.folder.hierarchy.folders') }}</p>
                </div>
            </div>
            <div class="header-actions">
                <button v-if="canUploadFolderFiles" class="header-upload-file" type="button"
                    :title="$t('report.folder.folderFiles.uploadAction')"
                    :aria-label="$t('report.folder.folderFiles.uploadAction')" :disabled="uploadingFolderPdf"
                    @click="openFolderPdfPicker">
                    <v-progress-circular v-if="uploadingFolderPdf" indeterminate :size="19" :width="2" />
                    <FileUp v-else :size="21" :stroke-width="2" aria-hidden="true" />
                </button>
                <button v-if="authStore.canManageFolders" class="header-create-folder" type="button" :title="$t('report.myReports.createFolder')"
                    :aria-label="$t('report.myReports.createFolder')" @click="showCreateFolderDialog = true">
                    <FolderPlus :size="21" :stroke-width="2" aria-hidden="true" />
                </button>
                <button v-if="isNativePlatform && isOnline && downloadableReports.length > 0" type="button"
                    class="header-device-action header-device-action--download"
                    :title="$t('report.download.downloadAll')" :aria-label="$t('report.download.downloadAll')"
                    @click="openDownloadSelection">
                    <v-icon size="18">mdi-cloud-download-outline</v-icon>
                </button>
                <button v-if="isNativePlatform && hasDownloadedReports" type="button"
                    class="header-device-action header-device-action--clear" :title="$t('report.download.clearAll')"
                    :aria-label="$t('report.download.clearAll')" @click="confirmClearLocal">
                    <v-icon size="18">mdi-cellphone-remove</v-icon>
                </button>
                <input ref="folderPdfInput" hidden type="file" accept="application/pdf,.pdf"
                    @change="uploadSelectedFolderPdf" />
            </div>
            <div class="header-search">
                <SearchBox :reports="reportStore.reports" :placeholder="$t('report.myReports.searchPlaceholder')"
                    @select="viewReport" />
            </div>
        </div>

        <!-- Quick Create Buttons -->
        <div class="quick-create-row">
            <button class="quick-create-btn quick-create-btn--check"
                @click="router.push({ name: 'FolderView', params: { folderId: 'regular-reports-folder' } })">
                <span class="qc-icon"><v-icon size="20" color="white">mdi-clipboard-check-outline</v-icon></span>
                <span class="qc-label">{{ t('report.folder.typeLabels.regular') }}</span>
            </button>
            <button class="quick-create-btn quick-create-btn--reply"
                @click="router.push({ name: 'FolderView', params: { folderId: 'response-reports-folder' } })">
                <span class="qc-icon"><v-icon size="20" color="white">mdi-message-reply-text-outline</v-icon></span>
                <span class="qc-label">{{ t('report.folder.typeLabels.response') }}</span>
            </button>
            <button class="quick-create-btn quick-create-btn--work"
                @click="router.push({ name: 'FolderView', params: { folderId: 'worklogs-folder' } })">
                <span class="qc-icon"><v-icon size="20" color="white">mdi-clipboard-text-clock-outline</v-icon></span>
                <span class="qc-label">{{ t('report.folder.typeLabels.worklog') }}</span>
            </button>
            <button class="quick-create-btn quick-create-btn--supervision"
                @click="router.push({ name: 'FolderView', params: { folderId: 'supervision-reports-folder' } })">
                <span class="qc-icon"><v-icon size="20" color="white">mdi-magnify-scan</v-icon></span>
                <span class="qc-label">{{ t('report.folder.typeLabels.supervision') }}</span>
            </button>
            <button class="quick-create-btn quick-create-btn--meeting"
                @click="router.push({ name: 'FolderView', params: { folderId: 'meeting-summary-folder' } })">
                <span class="qc-icon"><v-icon size="20" color="white">mdi-account-group-outline</v-icon></span>
                <span class="qc-label">{{ t('report.folder.typeLabels.meeting') }}</span>
            </button>
            <button class="quick-create-btn quick-create-btn--quote"
                @click="router.push({ name: 'FolderView', params: { folderId: 'quotes-folder' } })">
                <span class="qc-icon"><v-icon size="20" color="white">mdi-file-document-edit-outline</v-icon></span>
                <span class="qc-label">{{ t('report.folder.typeLabels.quote') }}</span>
            </button>
        </div>

        <div v-if="folderBootstrapPreview" class="folder-bootstrap-notice">
            <div>
                <strong>{{ $t('report.myReports.bootstrap.title') }}</strong>
                <p>{{ $t('report.myReports.bootstrap.summary', {
                    folders: bootstrapFolderCount,
                    assignments: folderBootstrapPreview.assignments.length
                }) }}</p>
            </div>
            <button type="button" class="btn btn-primary" @click="showFolderBootstrapDialog = true">
                {{ $t('report.myReports.bootstrap.review') }}
            </button>
        </div>

        <!-- Special Folders Row (Pending & All Reports) -->
        <div class="special-folders-row">
            <div v-for="folder in specialFolders" :key="folder.uuid" class="folder-item folder-item-special"
                :class="{ 'offline-folder': folder.isOffline }">
                <div class="folder-content" @click="openFolder(folder.uuid)">
                    <div class="folder-icon" :class="folder.is_default === 1 ? 'folder-icon--all' : 'folder-icon--pending'">
                        <v-icon size="22" color="white">{{ folder.is_default === 1 ? 'mdi-file-document-multiple-outline' : 'mdi-file-clock-outline' }}</v-icon>
                    </div>
                    <div class="folder-info">
                        <h3 class="folder-name folder-name-special">{{ folder.name }}</h3>
                        <p class="folder-count">
                            <span v-if="isLoadingCounts" class="loading-dots">{{ t('common.loading') }}</span>
                            <span v-else>{{ getFolderReportCount(folder.uuid) }} {{ $t('report.myReports.reports')
                            }}</span>
                        </p>
                    </div>
                </div>

                <!-- Offline indicator -->
                <div v-if="folder.isOffline" class="offline-indicator">
                    <v-icon size="18" color="#f59e0b">mdi-wifi-off</v-icon>
                </div>
            </div>
        </div>

        <section class="folders-section">
            <div class="content-section-heading">
                <v-icon size="20">mdi-folder-outline</v-icon>
                <h2>{{ $t('report.folder.hierarchy.folders') }}</h2>
            </div>
            <FolderGrid :folders="regularFolders" :count-for-folder="getFolderContentCount"
                :reports-label="$t('report.myReports.reports')" :manageable="authStore.canManageFolders"
                :uploadable="canUploadFolderFiles" :draggable="authStore.canManageFolders"
                :can-export="canExportFolderExcel"
                @open="folder => openFolder(folder.uuid)" @file-drop="uploadDroppedPdfToFolder"
                @board-file-drop="chooseFolderForPdf"
                @export-excel="openFolderExcelExport" @move="openMoveFolderDialog"
                @edit="editFolder" @icon="updateFolderIcon" @delete="confirmDeleteFolder"
                @reorder="reorderRootFolders" />
        </section>

        <v-dialog v-model="showExcelExportDialog" persistent max-width="480">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-excel">
                        <FileSpreadsheet :size="24" :stroke-width="2" color="white" aria-hidden="true" />
                    </div>
                    <div>
                        <h3 class="modern-dialog-title">{{ $t('report.folder.excelExport.title') }}</h3>
                        <p class="modern-dialog-subtitle">{{ excelExportTarget?.label }}</p>
                    </div>
                </div>
                <div class="modern-dialog-body">
                    <div class="excel-export-summary">
                        <span class="excel-export-summary-icon">
                            <FileSpreadsheet :size="25" :stroke-width="1.8" aria-hidden="true" />
                        </span>
                        <div>
                            <strong>{{ excelExportReadyText }}</strong>
                            <span>{{ $t('report.folder.excelExport.description') }}</span>
                        </div>
                    </div>
                    <p class="excel-export-online-note">
                        <v-icon size="17">mdi-wifi</v-icon>
                        {{ $t('report.folder.excelExport.onlineOnly') }}
                    </p>
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" :disabled="exportingExcel" @click="closeExcelExportDialog">
                        {{ $t('common.cancel') }}
                    </button>
                    <button class="dialog-btn btn-excel-confirm" :disabled="exportingExcel" @click="performExcelExport">
                        <v-progress-circular v-if="exportingExcel" indeterminate :size="16" :width="2" color="white" />
                        <template v-else>
                            <v-icon size="18">mdi-download</v-icon>
                            <span>{{ $t('report.folder.excelExport.exportAction') }}</span>
                        </template>
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <FolderPickerDialog :model-value="showFolderPdfDestinationDialog" :folders="foldersStore.folders"
            :title="$t('report.folder.folderFiles.chooseFolderTitle')" :subtitle="pendingFolderPdf?.name || ''"
            :loading="uploadingFolderPdf"
            @update:model-value="value => value ? showFolderPdfDestinationDialog = true : closeFolderPdfDestinationDialog()"
            @select="uploadPendingPdfToFolder" />

        <!-- Create/Edit Folder Dialog -->
        <div v-if="showCreateFolderDialog || editingFolder" class="dialog-overlay" @click="closeDialogs">
            <div class="dialog" @click.stop>
                <h2 class="dialog-title">
                    {{ editingFolder ? $t('report.myReports.folder.edit') : $t('report.myReports.folder.create') }}
                </h2>
                <input v-model="folderName" type="text" :placeholder="$t('report.myReports.folder.name')"
                    class="dialog-input" @keyup.enter="saveFolder" />
                <div class="dialog-actions">
                    <button @click="saveFolder" class="btn btn-primary">{{ $t('report.myReports.folder.save')
                        }}</button>
                    <button @click="closeDialogs" class="btn btn-secondary">{{ $t('report.myReports.folder.cancel')
                        }}</button>
                </div>
            </div>
        </div>

        <!-- Move to Folder Dialog -->
        <div v-if="showMoveFolderDialog" class="dialog-overlay" @click="closeDialogs">
            <div class="dialog" @click.stop>
                <h2 class="dialog-title">{{ $t('report.myReports.folder.moveTitle') }}</h2>
                <div class="folder-select-list">
                    <div v-for="folder in availableFolders" :key="folder.id || folder.uuid"
                        @click="moveReportToFolder(folder.uuid)" class="folder-select-item">
                        <v-icon size="18" color="#e6a91e" class="me-2">mdi-folder</v-icon>{{ folder.name }}
                    </div>
                    <div @click="moveReportToFolder(null)" class="folder-select-item">
                        {{ $t('report.myReports.folder.removeFromFolder') }}
                    </div>
                </div>
                <div class="dialog-actions">
                    <button @click="closeDialogs" class="btn btn-secondary">{{ $t('report.myReports.folder.cancel')
                        }}</button>
                </div>
            </div>
        </div>

        <v-dialog v-model="showFolderMoveDialog" max-width="480">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-primary">
                        <v-icon size="24" color="white">mdi-folder-move-outline</v-icon>
                    </div>
                    <div>
                        <h3 class="modern-dialog-title">{{ $t('report.folder.hierarchy.moveTitle') }}</h3>
                        <p class="modern-dialog-subtitle">{{ folderToMove?.name }}</p>
                    </div>
                </div>
                <div class="modern-dialog-body folder-destination-list">
                    <button v-for="folder in availableFolderMoveTargets" :key="folder.uuid" type="button"
                        class="folder-destination" @click="moveFolderTo(folder.uuid)">
                        <v-icon size="22" color="#e6a91e">mdi-folder</v-icon>
                        <span>{{ folder.name }}</span>
                        <v-icon size="18" color="#98a2b3">mdi-chevron-right</v-icon>
                    </button>
                    <p v-if="availableFolderMoveTargets.length === 0" class="folder-destination-empty">
                        {{ $t('report.folder.hierarchy.noMoveTargets') }}
                    </p>
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="closeFolderMoveDialog">
                        {{ $t('report.folder.hierarchy.cancel') }}
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <v-dialog v-model="showFolderBootstrapDialog" max-width="520">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-primary">
                        <v-icon size="24" color="white">mdi-folder-sync-outline</v-icon>
                    </div>
                    <div>
                        <h3 class="modern-dialog-title">{{ $t('report.myReports.bootstrap.dialogTitle') }}</h3>
                        <p class="modern-dialog-subtitle">{{ $t('report.myReports.bootstrap.dialogSubtitle') }}</p>
                    </div>
                </div>
                <div class="modern-dialog-body bootstrap-preview">
                    <div class="bootstrap-stat">
                        <strong>{{ bootstrapFolderCount }}</strong>
                        <span>{{ $t('report.myReports.bootstrap.folders') }}</span>
                    </div>
                    <div class="bootstrap-stat">
                        <strong>{{ folderBootstrapPreview?.assignments.length || 0 }}</strong>
                        <span>{{ $t('report.myReports.bootstrap.assignments') }}</span>
                    </div>
                    <p v-if="folderBootstrapPreview?.skipped_assignments" class="bootstrap-warning">
                        {{ $t('report.myReports.bootstrap.skipped', {
                            count: folderBootstrapPreview.skipped_assignments
                        }) }}
                    </p>
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" :disabled="isInitializingFolders"
                        @click="showFolderBootstrapDialog = false">
                        {{ $t('report.myReports.folder.cancel') }}
                    </button>
                    <button class="dialog-btn btn-confirm" :disabled="isInitializingFolders || !isOnline"
                        @click="initializeSharedFolders">
                        <v-progress-circular v-if="isInitializingFolders" indeterminate :size="16" :width="2" />
                        <span v-else>{{ $t('report.myReports.bootstrap.confirm') }}</span>
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <!-- Delete Confirmation Dialog -->
        <div v-if="showDeleteDialog" class="dialog-overlay" @click="closeDialogs">
            <div class="dialog dialog-confirm" @click.stop>
                <h2 class="dialog-title">{{ $t('report.myReports.deleteConfirm.title') }}</h2>
                <p class="dialog-message">
                    {{ deleteConfirmMessage }}
                </p>
                <div class="dialog-actions">
                    <button @click="performDelete" class="btn btn-danger">{{ $t('report.myReports.deleteConfirm.delete')
                        }}</button>
                    <button @click="closeDialogs" class="btn btn-secondary">{{
                        $t('report.myReports.deleteConfirm.cancel') }}</button>
                </div>
            </div>
        </div>

        <!-- Share Dialog -->
        <ShareDialog v-if="showShareDialog" :report="selectedReport" @close="showShareDialog = false" />

        <!-- Download Selection Dialog -->
        <v-dialog v-model="downloadSelectionDialog" max-width="480" scrollable>
            <div class="download-selection-card">
                <div class="dsc-header">
                    <span class="dsc-title">{{ t('report.myReports.download.title') }}</span>
                    <v-btn icon size="small" flat @click="downloadSelectionDialog = false">
                        <v-icon>mdi-close</v-icon>
                    </v-btn>
                </div>
                <div class="dsc-select-all" @click="toggleSelectAll">
                    <v-checkbox-btn :model-value="allSelected" :indeterminate="someSelected && !allSelected"
                        @click.stop="toggleSelectAll" />
                    <span class="dsc-select-all-label">{{ t('report.myReports.download.selectAll') }}</span>
                    <span class="dsc-count">{{ selectedReportUuids.size }} / {{ downloadableReports.length }}</span>
                </div>
                <v-divider />
                <div class="dsc-list">
                    <div v-if="downloadableReports.length === 0" class="dsc-empty">{{ t('report.myReports.download.empty') }}</div>
                    <div v-for="report in downloadableReports" :key="report.uuid" class="dsc-item"
                        @click="toggleReportSelection(report.uuid)">
                        <v-checkbox-btn :model-value="selectedReportUuids.has(report.uuid)"
                            @click.stop="toggleReportSelection(report.uuid)" />
                        <div class="dsc-item-info">
                            <span class="dsc-item-title">{{ report.file_name || report.title }}</span>
                        </div>
                    </div>
                </div>
                <div class="dsc-footer">
                    <button class="btn-dsc btn-dsc-cancel" @click="downloadSelectionDialog = false">{{ t('report.myReports.deleteConfirm.cancel') }}</button>
                    <button class="btn-dsc btn-dsc-selected" :disabled="selectedReportUuids.size === 0"
                        @click="startDownloadSelected">
                        {{ t('report.myReports.download.downloadSelected', { count: selectedReportUuids.size }) }}
                    </button>
                    <button class="btn-dsc btn-dsc-all" @click="startDownloadAll">{{ t('report.myReports.download.downloadAll') }}</button>
                </div>
            </div>
        </v-dialog>

        <!-- Download progress dialog -->
        <v-dialog v-model="downloadDialog" persistent max-width="360">
            <div class="download-dialog-card">
                <div class="download-dialog-title">{{ t('report.myReports.download.inProgress') }}</div>
                <div class="download-overall-progress">
                    <v-icon size="18" color="#667eea">mdi-cloud-download-outline</v-icon>
                    {{ t('report.myReports.download.progress', { current: downloadOverallCurrent, total: downloadOverallTotal }) }}
                </div>
                <div class="download-dialog-subtitle">{{ downloadingReportTitle }}</div>
                <v-progress-linear
                    :model-value="downloadProgress.total > 0 ? (downloadProgress.current / downloadProgress.total) * 100 : 0"
                    color="primary" height="8" rounded class="download-dialog-bar" />
                <div class="download-dialog-status">
                    {{ downloadProgress.current }} / {{ downloadProgress.total }}
                </div>
                <div class="download-cancel-row">
                    <button class="btn-download-cancel" @click="cancelDownload">{{ t('report.myReports.download.cancel') }}</button>
                </div>
            </div>
        </v-dialog>

        <!-- Clear all local reports confirmation dialog -->
        <div v-if="clearLocalDialog" class="dialog-overlay" @click="!clearingLocal && (clearLocalDialog = false)">
            <div class="dialog dialog-confirm" @click.stop>
                <h2 class="dialog-title">{{ $t('report.download.clearAllTitle') }}</h2>
                <p class="dialog-message">{{ $t('report.download.clearAllConfirm') }}</p>
                <div class="dialog-actions">
                    <button @click="performClearLocal" class="btn btn-danger" :disabled="clearingLocal">
                        <v-progress-circular v-if="clearingLocal" indeterminate :size="16" :width="2" color="white" />
                        <span v-else>{{ $t('report.download.clearAllAction') }}</span>
                    </button>
                    <button @click="clearLocalDialog = false" class="btn btn-secondary" :disabled="clearingLocal">
                        {{ $t('common.cancel') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Capacitor } from '@capacitor/core'
import { FileSpreadsheet, FileUp, FolderPlus } from 'lucide-vue-next'
import { useReportStore } from '../stores/report'
import { useResponseReportStore } from '../stores/responseReport'
import { useWorkLogStore } from '../stores/workLog'
import { useSupervisionReportStore } from '../stores/supervisionReport'
import { useMeetingSummaryStore } from '../stores/meetingSummary'
import { useQuotesStore } from '../stores/quotes'
import { useAuthStore } from '../stores/auth'
import { useFoldersStore } from '../stores/folders'
import { useSnackbar } from '@/composables/useSnackbar'
import ShareDialog from '../components/ShareDialog.vue'
import SearchBox from '../components/SearchBox.vue'
import FolderGrid from '@/components/FolderGrid.vue'
import FolderPickerDialog from '@/components/FolderPickerDialog.vue'
import databaseService from '@/services/DatabaseService'
import foldersService from '@/services/FoldersService'
import organizationFolderSyncService from '@/services/OrganizationFolderSyncService'
import { listFolderFileCounts, uploadFolderFile, validateFolderPdf } from '@/services/FolderFilesService'
import { collectDescendantFolderUuids, getFolderMoveTargets } from '@/utils/folderHierarchy'
import { exportReportsToExcel } from '@/services/ReportExcelExportService'

const NO_PDF_FOLDER_ID = 'no-pdf-folder'

const router = useRouter()
const { t } = useI18n()
const reportStore = useReportStore()
const responseReportStore = useResponseReportStore()
const workLogStore = useWorkLogStore()
const supervisionReportStore = useSupervisionReportStore()
const meetingSummaryStore = useMeetingSummaryStore()
const quotesStore = useQuotesStore()
const authStore = useAuthStore()
const foldersStore = useFoldersStore()
const { showSnackbar } = useSnackbar()

// State
const showCreateFolderDialog = ref(false)
const showMoveFolderDialog = ref(false)
const showDeleteDialog = ref(false)
const showShareDialog = ref(false)
const folderName = ref('')
const editingFolder = ref(null)
const selectedReport = ref(null)
const deleteTarget = ref(null)
const folders = ref([])
const folderCounts = ref({})
const currentUserId = ref(null)
const isLoadingCounts = ref(true)
const showFolderMoveDialog = ref(false)
const folderToMove = ref(null)
const folderBootstrapPreview = ref(null)
const showFolderBootstrapDialog = ref(false)
const isInitializingFolders = ref(false)
const folderPdfInput = ref(null)
const pendingFolderPdf = ref(null)
const showFolderPdfDestinationDialog = ref(false)
const uploadingFolderPdf = ref(false)
const folderFileCounts = ref({})
const showExcelExportDialog = ref(false)
const excelExportTarget = ref(null)
const exportingExcel = ref(false)

// Device data management
const isNativePlatform = computed(() => Capacitor.isNativePlatform())
const isOnline = computed(() => reportStore.isOnline)
const canUploadFolderFiles = computed(() =>
    isOnline.value && authStore.canCreateReports && authStore.canAssignFolders
)
const downloadAllDialog = ref(false)
const downloadAllProgress = ref({ index: 0, total: 0, title: '' })
const downloadDialog = ref(false)
const downloadingReportTitle = ref('')
const downloadProgress = ref({ phase: '', current: 0, total: 0 })
const clearLocalDialog = ref(false)
const clearingLocal = ref(false)

const isDownloaded = (report) => {
    if (!isNativePlatform.value) return true
    return report.is_downloaded === 1 || report.is_downloaded === true
}

const downloadableReports = computed(() =>
    reportStore.reports.filter(r => !r.deleted_at && !isDownloaded(r))
)

const hasDownloadedReports = computed(() =>
    reportStore.reports.some(r => !r.deleted_at && isDownloaded(r))
)
const bootstrapFolderCount = computed(() =>
    folderBootstrapPreview.value?.folders.filter(folder => folder.is_default !== 1).length || 0
)

const downloadAllReports = async () => {
    if (!isNativePlatform.value || !isOnline.value) return
    const targets = downloadableReports.value.slice()
    if (targets.length === 0) { showSnackbar(t('report.download.allAlready'), 'info'); return }
    downloadAllProgress.value = { index: 0, total: targets.length, title: '' }
    downloadAllDialog.value = true
    let failed = 0
    for (let i = 0; i < targets.length; i++) {
        const report = targets[i]
        downloadAllProgress.value = { index: i + 1, total: targets.length, title: report.file_name || '' }
        try {
            const result = await reportStore.downloadReport(report.uuid)
            if (result.success) { report.is_downloaded = 1 } else { failed++ }
        } catch { failed++ }
    }
    downloadAllDialog.value = false
    failed === 0
        ? showSnackbar(t('report.download.allDone'), 'success')
        : showSnackbar(t('report.download.allPartial', { failed }), 'warning')
}

const confirmClearLocal = () => { clearLocalDialog.value = true }

const performClearLocal = async () => {
    if (clearingLocal.value) return
    clearingLocal.value = true
    try {
        const result = await reportStore.clearAllLocalReports()
        if (result.success) { showSnackbar(t('report.download.clearedAll'), 'success') }
        else { showSnackbar(result.error || t('common.error'), 'error') }
    } catch { showSnackbar(t('common.error'), 'error') }
    finally { clearingLocal.value = false; clearLocalDialog.value = false }
}

// ── Download Selection ──────────────────────────────────────────────────────
const downloadSelectionDialog = ref(false)
const selectedReportUuids = ref(new Set())
const downloadCancelled = ref(false)
const downloadOverallCurrent = ref(0)
const downloadOverallTotal = ref(0)

const allSelected = computed(() =>
    downloadableReports.value.length > 0 &&
    downloadableReports.value.every(r => selectedReportUuids.value.has(r.uuid))
)
const someSelected = computed(() => selectedReportUuids.value.size > 0)

const openDownloadSelection = () => {
    selectedReportUuids.value = new Set()
    downloadSelectionDialog.value = true
}

const toggleSelectAll = () => {
    if (allSelected.value) {
        selectedReportUuids.value = new Set()
    } else {
        selectedReportUuids.value = new Set(downloadableReports.value.map(r => r.uuid))
    }
}

const toggleReportSelection = (uuid) => {
    const s = new Set(selectedReportUuids.value)
    if (s.has(uuid)) s.delete(uuid)
    else s.add(uuid)
    selectedReportUuids.value = s
}

const startDownloadAll = () => {
    downloadSelectionDialog.value = false
    executeDownload([...downloadableReports.value])
}

const startDownloadSelected = () => {
    const toDownload = downloadableReports.value.filter(r => selectedReportUuids.value.has(r.uuid))
    downloadSelectionDialog.value = false
    executeDownload(toDownload)
}

const cancelDownload = () => {
    downloadCancelled.value = true
}

const executeDownload = async (reports) => {
    if (reports.length === 0) return

    downloadCancelled.value = false
    downloadOverallCurrent.value = 0
    downloadOverallTotal.value = reports.length
    downloadingReportTitle.value = ''
    downloadProgress.value = { phase: '', current: 0, total: 0 }
    downloadDialog.value = true

    const { default: syncService } = await import('@/services/SyncService')

    for (let i = 0; i < reports.length; i++) {
        if (downloadCancelled.value) break

        const report = reports[i]
        downloadOverallCurrent.value = i + 1
        downloadingReportTitle.value = report.file_name || report.title || ''
        downloadProgress.value = { phase: '', current: 0, total: 0 }

        try {
            await syncService.downloadReportToDevice(report.uuid, (phase, current, total) => {
                downloadProgress.value = { phase, current, total }
            })
        } catch (error) {
            console.error('[Download] Failed to download report:', report.uuid, error)
        }
    }

    downloadDialog.value = false
    if (!downloadCancelled.value) {
        await reportStore.loadReports()
        showSnackbar(t('report.myReports.download.success', { count: Math.min(downloadOverallCurrent.value, reports.length) }), 'success', { icon: 'mdi-cloud-check-outline' })
    } else {
        await reportStore.loadReports()
        showSnackbar(t('report.myReports.download.cancelled'), 'info')
    }
}

// Computed
const pendingReports = computed(() => {
    return reportStore.reports.filter(r => r.status === 'draft' && !r.deleted_at)
})

const specialFolders = computed(() => {
    return folders.value.filter(f => f.is_special === true || f.is_default === 1)
})

const regularFolders = computed(() => {
    return folders.value.filter(f => !f.is_special && f.is_default !== 1 && !f.parent_uuid)
})

const availableFolders = computed(() => {
    return foldersStore.folderTree
})
const availableFolderMoveTargets = computed(() => {
    if (!folderToMove.value) return []
    return getFolderMoveTargets(folderToMove.value.uuid, foldersStore.folders)
        .filter(folder => folder.uuid !== folderToMove.value.parent_uuid)
})
const deleteConfirmMessage = computed(() => {
    if (deleteTarget.value?.type === 'folder') {
        return t('report.myReports.deleteConfirm.folderMessage', { name: deleteTarget.value.data.name })
    } else if (deleteTarget.value?.type === 'report') {
        const name = deleteTarget.value.data.title || t('report.myReports.noTitle')
        return t('report.myReports.deleteConfirm.reportMessage', { name })
    }
    return ''
})

const isReportWithoutPdf = (report) => {
    if (!report || report.deleted_at) return false
    // רק דוחות עם סטטוס draft צריכים להיות ב"ממתינים לביצוע"
    return report.status === 'draft'
}

// Methods
const getCurrentUserId = () => {
    // קבלת ID משתמש מ-authStore (עובד גם ב-Web וגם ב-Capacitor)
    return authStore.user?.id || 'demo-user'
}

const getAllFolderReports = () => [
    ...reportStore.reports.map(report => ({ ...report, reportType: 'regular' })),
    ...responseReportStore.reports.map(report => ({ ...report, reportType: 'response' })),
    ...workLogStore.workLogs.map(report => ({ ...report, reportType: 'worklog' })),
    ...supervisionReportStore.reports.map(report => ({ ...report, reportType: 'supervision' })),
    ...meetingSummaryStore.reports.map(report => ({ ...report, reportType: 'meeting' })),
    ...quotesStore.quotes.map(quote => ({ ...quote, reportType: 'quote' })),
]

const loadFolders = async () => {
    try {
        const userId = getCurrentUserId()
        await foldersStore.loadFolders(userId)
        folders.value = [...foldersStore.folders]

        // הוספת תיקיית "ממתינים לביצוע" וירטואלית שתמיד מופיעה
        folders.value.push({
            uuid: NO_PDF_FOLDER_ID,
            name: t('report.myReports.noPdfFolder'),
            is_default: 0,
            isOffline: false,
            is_special: true
        })

        folderCounts.value = {
            ...foldersStore.calculateFolderCounts(getAllFolderReports()),
        }

        // ספירת דוחות שממתינים לביצוע לתיקיה הוירטואלית
        // רק דוחות עם סטטוס draft
        const pendingCount = reportStore.reports.filter(r => r.status === 'draft' && !r.deleted_at).length
        folderCounts.value[NO_PDF_FOLDER_ID] = pendingCount
    } catch (error) {
        console.error('Error loading folders:', error)
    }
}

// פונקציה נפרדת לעדכון מספרי הדוחות - נקראת אחרי טעינת דוחות
const updateFolderCounts = async () => {
    try {
        folderCounts.value = {
            ...foldersStore.calculateFolderCounts(getAllFolderReports()),
            [NO_PDF_FOLDER_ID]: pendingReports.value.length,
        }
        isLoadingCounts.value = false
    } catch (error) {
        console.error('Error updating folder counts:', error)
        isLoadingCounts.value = false
    }
}

const loadFolderBootstrapPreview = async () => {
    if (!authStore.canManageFolders || !isOnline.value) return
    try {
        const preview = await foldersService.getLegacyBootstrapPreview(
            getCurrentUserId(),
            getAllFolderReports(),
        )
        folderBootstrapPreview.value = preview.initialized ? null : preview
    } catch (error) {
        console.info('[Folders] Bootstrap preview is unavailable:', error.message)
    }
}

const initializeSharedFolders = async () => {
    if (!authStore.canManageFolders || !isOnline.value || !folderBootstrapPreview.value) return
    isInitializingFolders.value = true
    try {
        await organizationFolderSyncService.bootstrap(authStore.user.organization_id, {
            folders: folderBootstrapPreview.value.folders,
            assignments: folderBootstrapPreview.value.assignments,
            defaultFolderName: t('report.myReports.title'),
        })
        folderBootstrapPreview.value = null
        showFolderBootstrapDialog.value = false
        await loadFolders()
        await updateFolderCounts()
        showSnackbar(t('report.myReports.bootstrap.success'), 'success')
    } catch (error) {
        console.error('[Folders] Bootstrap failed:', error)
        try {
            const statusResponse = await organizationFolderSyncService.getServerStatus()
            if (statusResponse.status && statusResponse.data?.initialized) {
                await organizationFolderSyncService.refreshSnapshot(authStore.user.organization_id)
                folderBootstrapPreview.value = null
                showFolderBootstrapDialog.value = false
                await loadFolders()
                await updateFolderCounts()
                return
            }
        } catch (refreshError) {
            console.info('[Folders] Could not recover authoritative bootstrap state:', refreshError.message)
        }
        showSnackbar(error.message || t('report.myReports.bootstrap.error'), 'error')
    } finally {
        isInitializingFolders.value = false
    }
}

const getFolderReportCount = (folderId) => {
    if (folderId === NO_PDF_FOLDER_ID) return pendingReports.value.length
    return foldersStore.getFolderReportCount(folderId)
}

const loadFolderFileCounts = async () => {
    if (!isOnline.value) {
        folderFileCounts.value = {}
        return
    }
    try {
        folderFileCounts.value = await listFolderFileCounts() || {}
    } catch (error) {
        console.warn('Could not load folder PDF counts:', error)
        folderFileCounts.value = {}
    }
}

const getFolderContentCount = (folderId) => {
    const descendantUuids = collectDescendantFolderUuids(folderId, foldersStore.folders)
    const pdfCount = descendantUuids.reduce(
        (total, uuid) => total + Number(folderFileCounts.value[uuid] || 0),
        0,
    )
    return getFolderReportCount(folderId) + pdfCount
}

const getExportableReportsForFolder = (folderId) => {
    const reportsByUuid = new Map()
    for (const folderUuid of collectDescendantFolderUuids(folderId, foldersStore.folders)) {
        for (const report of foldersStore.getReportsByFolderId(folderUuid, reportStore.reports)) {
            if (!report.deleted_at) reportsByUuid.set(report.uuid, report)
        }
    }
    return [...reportsByUuid.values()]
}

const canExportFolderExcel = (folder) =>
    isOnline.value && getExportableReportsForFolder(folder?.uuid).length > 0

const excelExportReadyText = computed(() => {
    const count = excelExportTarget.value?.reports.length || 0
    return count === 1
        ? t('report.folder.excelExport.readySingle')
        : t('report.folder.excelExport.ready', { count })
})

const openFolderExcelExport = (folder) => {
    const reports = getExportableReportsForFolder(folder?.uuid)
    if (!isOnline.value || reports.length === 0) return
    excelExportTarget.value = {
        reports,
        label: folder.name,
        fileName: `${folder.name}_${t('report.folder.excelExport.fileSuffix')}`,
    }
    showExcelExportDialog.value = true
}

const closeExcelExportDialog = () => {
    if (exportingExcel.value) return
    showExcelExportDialog.value = false
    window.setTimeout(() => {
        if (!showExcelExportDialog.value) excelExportTarget.value = null
    }, 250)
}

const performExcelExport = async () => {
    if (exportingExcel.value || !excelExportTarget.value) return
    if (!isOnline.value) {
        showSnackbar(t('report.folder.excelExport.offlineError'), 'warning')
        return
    }

    exportingExcel.value = true
    try {
        const result = await exportReportsToExcel(
            excelExportTarget.value.reports.map(report => report.uuid),
            excelExportTarget.value.fileName,
        )
        showExcelExportDialog.value = false
        window.setTimeout(() => {
            if (!showExcelExportDialog.value) excelExportTarget.value = null
        }, 250)
        showSnackbar(
            result.native
                ? t('report.folder.excelExport.savedNative')
                : t('report.folder.excelExport.success'),
            'success',
        )
    } catch (error) {
        console.error('Excel export failed:', error)
        showSnackbar(error.message || t('report.folder.excelExport.error'), 'error')
    } finally {
        exportingExcel.value = false
    }
}

const openFolder = (folderId) => {
    // כל התיקיות (כולל דוחות תגובה) נפתחות דרך FolderView
    router.push({ name: 'FolderView', params: { folderId } })
}

const openFolderPdfPicker = () => {
    if (!canUploadFolderFiles.value || uploadingFolderPdf.value) return
    folderPdfInput.value?.click()
}

const uploadSelectedFolderPdf = async (event) => {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file) return
    chooseFolderForPdf(file)
}

const validatePdfForUpload = (file) => {
    try {
        validateFolderPdf(file)
        return true
    } catch (error) {
        const key = error.message === 'invalid_size' ? 'sizeError' : 'typeError'
        showSnackbar(t(`report.folder.folderFiles.${key}`), 'error')
        return false
    }
}

const chooseFolderForPdf = (file) => {
    if (!canUploadFolderFiles.value || uploadingFolderPdf.value || !validatePdfForUpload(file)) return
    pendingFolderPdf.value = file
    showFolderPdfDestinationDialog.value = true
}

const closeFolderPdfDestinationDialog = () => {
    if (uploadingFolderPdf.value) return
    showFolderPdfDestinationDialog.value = false
    pendingFolderPdf.value = null
}

const uploadPdfToFolder = async (file, folder) => {
    if (!file || !folder || uploadingFolderPdf.value || !validatePdfForUpload(file)) return

    uploadingFolderPdf.value = true
    try {
        await uploadFolderFile(folder.uuid, file)
        await loadFolderFileCounts()
        showSnackbar(t('report.folder.folderFiles.uploadSuccess'), 'success')
        showFolderPdfDestinationDialog.value = false
        pendingFolderPdf.value = null
    } catch (error) {
        const key = error.message === 'invalid_size' ? 'sizeError'
            : error.message === 'invalid_type' ? 'typeError'
                : 'uploadError'
        showSnackbar(t(`report.folder.folderFiles.${key}`), 'error')
    } finally {
        uploadingFolderPdf.value = false
    }
}

const uploadPendingPdfToFolder = (folder) => uploadPdfToFolder(pendingFolderPdf.value, folder)

const uploadDroppedPdfToFolder = ({ folder, file }) => uploadPdfToFolder(file, folder)

const reorderRootFolders = async (orderedFolders) => {
    if (!authStore.canManageFolders) return
    try {
        await foldersStore.reorderFolders(null, orderedFolders.map(folder => folder.uuid))
        await loadFolders()
    } catch (error) {
        console.error('Error reordering folders:', error)
        showSnackbar(t('report.folder.hierarchy.reorderError'), 'error')
    }
}

const openMoveFolderDialog = (folder) => {
    if (!authStore.canManageFolders) return
    folderToMove.value = folder
    showFolderMoveDialog.value = true
}

const closeFolderMoveDialog = () => {
    showFolderMoveDialog.value = false
    folderToMove.value = null
}

const moveFolderTo = async (targetParentUuid) => {
    if (!authStore.canManageFolders) return
    if (!folderToMove.value) return
    try {
        await foldersStore.moveFolder(folderToMove.value.uuid, targetParentUuid)
        closeFolderMoveDialog()
        await loadFolders()
    } catch (error) {
        console.error('Error moving folder:', error)
        showSnackbar(t('report.folder.hierarchy.moveError'), 'error')
    }
}

const editFolder = (folder) => {
    if (!authStore.canManageFolders) return
    editingFolder.value = folder
    folderName.value = folder.name
}

const updateFolderIcon = async (folder, icon) => {
    if (!authStore.canManageFolders) return
    try {
        await foldersStore.updateFolderIcon(folder.uuid, icon)
        await loadFolders()
    } catch (error) {
        console.error('Error updating folder icon:', error)
        showSnackbar(t('report.folder.hierarchy.iconError'), 'error')
    }
}

const saveFolder = async () => {
    if (!authStore.canManageFolders) return
    if (!folderName.value.trim()) return

    try {
        if (editingFolder.value) {
            await foldersStore.updateFolder(editingFolder.value.uuid, folderName.value)
        } else {
            await foldersStore.createFolder(folderName.value)
        }

        await loadFolders()
        closeDialogs()
    } catch (error) {
        console.error('Error saving folder:', error)
        alert(t('report.myReports.folder.errorSaving'))
    }
}

const confirmDeleteFolder = (folder) => {
    if (!authStore.canManageFolders) return
    // לא ניתן למחוק תיקיית ברירת מחדל
    if (folder.is_default === 1) {
        alert(t('report.myReports.folder.cannotDeleteDefault'))
        return
    }

    deleteTarget.value = { type: 'folder', data: folder }
    showDeleteDialog.value = true
}

const confirmDeleteReport = (report) => {
    deleteTarget.value = { type: 'report', data: report }
    showDeleteDialog.value = true
}

const performDelete = async () => {
    try {
        if (deleteTarget.value?.type === 'folder') {
            await foldersStore.deleteFolder(deleteTarget.value.data.uuid)
            await loadFolders()
        } else if (deleteTarget.value?.type === 'report') {
            const report = deleteTarget.value.data
            await reportStore.deleteReport(report.uuid, report.uuid)
            await foldersStore.removeReportFromFolder(report.uuid)
            await reportStore.loadReports()
            await loadFolders()
        }

        closeDialogs()
    } catch (error) {
        console.error('Error performing delete:', error)
        alert(t('report.myReports.deleteConfirm.error') + error.message)
    }
}

const viewReport = (report) => {
    const reportId = report?.uuid || report?.id
    if (!reportId) return
    // נווט למסך ניהול הדוח (צפייה/עריכה)
    router.push({ name: 'ReportManagement', params: { reportId } })
}

const editReport = (report) => {
    // שמירת הדוח ב-store כדי שיהיה זמין עם ה-ID לקריאות שרת
    reportStore.setCurrentReport(report)
    // תמיד משתמשים ב-UUID לניווט - עובד גם online וגם offline
    router.push({ name: 'ReportCreateBaseInfo', params: { reportId: report.uuid } })
}

const shareReport = (report) => {
    selectedReport.value = report
    showShareDialog.value = true
}

const moveToFolder = (report) => {
    if (!authStore.canAssignFolders || !authStore.canEditReports) return
    selectedReport.value = report
    showMoveFolderDialog.value = true
}

const moveReportToFolder = async (folderId) => {
    if (!authStore.canAssignFolders || !authStore.canEditReports) return
    try {
        if (selectedReport.value && selectedReport.value.uuid) {
            await foldersStore.moveReport(
                selectedReport.value.uuid,
                folderId,
                selectedReport.value.reportType || 'regular',
            )

            await loadFolders()
        }
        closeDialogs()
    } catch (error) {
        console.error('Error moving report to folder:', error)
        alert(t('report.myReports.folder.errorMoving'))
    }
}

const formatDate = (dateString) => {
    if (!dateString) return ''
    const date = new Date(dateString)
    return date.toLocaleDateString('he-IL')
}

const closeDialogs = () => {
    showCreateFolderDialog.value = false
    showMoveFolderDialog.value = false
    showDeleteDialog.value = false
    editingFolder.value = null
    folderName.value = ''
    deleteTarget.value = null
}

const handleOrganizationFoldersUpdated = async () => {
    await loadFolders()
    await updateFolderCounts()
}

const handleOrganizationFolderFilesUpdated = () => loadFolderFileCounts()

// Lifecycle
onMounted(async () => {
    window.addEventListener('organization-folders-updated', handleOrganizationFoldersUpdated)
    window.addEventListener('organization-folder-files-updated', handleOrganizationFolderFilesUpdated)
    try {
        // אתחול Database
        await databaseService.initialize()

        // וידוא שה-authStore מאותחל (טעינת טוקן ונתוני משתמש)
        if (!authStore.user?.id) {
            await authStore.initAuth()
        }

        // קבלת משתמש נוכחי
        currentUserId.value = getCurrentUserId()
        console.log('📌 Current user ID:', currentUserId.value)

        // וידוא שיש תיקיית ברירת מחדל
        await foldersService.ensureDefaultFolder(currentUserId.value)

        // טעינה מקבילית: תיקיות מופיעות מיד, דוחות נטענים ברקע
        // התיקיות יוצגו מיד עם מספרים מה-DB, והמספרים יתעדכנו אחרי טעינת הדוחות
        await Promise.all([
            loadFolders(),
            reportStore.loadReports(),
            responseReportStore.listReports(),
            workLogStore.loadWorkLogs(),
            supervisionReportStore.loadReports(),
            meetingSummaryStore.loadReports(),
            quotesStore.loadQuotes(),
            loadFolderFileCounts(),
        ])

        await foldersStore.migrateLegacyAssignments(getAllFolderReports())
        await updateFolderCounts()
        await loadFolderBootstrapPreview()

        console.log('✅ MyReports initialized with SQLite folders')
        console.log('Reports loaded:', reportStore.reports.length)
        console.log('Response reports loaded:', responseReportStore.reports.length)
    } catch (error) {
        console.error('Error initializing MyReports:', error)
    }
})

onUnmounted(() => {
    window.removeEventListener('organization-folders-updated', handleOrganizationFoldersUpdated)
    window.removeEventListener('organization-folder-files-updated', handleOrganizationFolderFilesUpdated)
})
</script>

<style scoped>
.my-reports-view {
    padding: 18px 20px 28px;
    max-width: 800px;
    margin: 0 auto;
}

.page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px 14px;
    margin-bottom: 16px;
    padding: 16px 18px;
    border: 1px solid #e5e9ed;
    border-radius: 8px;
    background: #fff;
    box-shadow: 0 3px 12px rgba(22, 34, 51, 0.06);
}

.page-heading {
    display: flex;
    align-items: center;
    gap: 12px;
    flex: 1;
    min-width: 0;
}

.page-heading-icon {
    display: grid;
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    place-items: center;
    border-radius: 8px;
    background: #eaf7ee;
    color: #26964b;
}

.page-title {
    margin: 0;
    color: #172033;
    font-size: 22px;
    font-weight: 750;
}

.page-subtitle {
    margin: 2px 0 0;
    color: #8993a4;
    font-size: 12px;
}

.header-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    flex: 0 0 auto;
}

.header-create-folder,
.header-upload-file {
    display: grid;
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    place-items: center;
    align-self: center;
    padding: 0;
    border: 1px solid transparent;
    border-radius: 8px;
    cursor: pointer;
    transition: transform 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease;
}

.header-create-folder {
    border-color: #f0d79e;
    background: #fff7e3;
    color: #ad6815;
    box-shadow: 0 3px 9px rgba(173, 104, 21, 0.13);
}

.header-upload-file {
    border-color: #c8d9f6;
    background: #edf4ff;
    color: #316fc4;
    box-shadow: 0 3px 9px rgba(49, 111, 196, 0.13);
}

.header-create-folder:not(:disabled):hover,
.header-upload-file:not(:disabled):hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 13px rgba(37, 72, 110, 0.17);
}

.header-create-folder:focus-visible,
.header-upload-file:focus-visible {
    outline: 3px solid rgba(64, 132, 216, 0.2);
    outline-offset: 2px;
}

.header-upload-file:disabled {
    cursor: wait;
    opacity: 0.7;
}

.header-device-action {
    display: grid;
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    place-items: center;
    padding: 0;
    border: 1px solid #e2e8e5;
    border-radius: 8px;
    background: #f7faf8;
    cursor: pointer;
}

.header-device-action--download {
    color: #437b5a;
}

.header-device-action--clear {
    border-color: #f2dfbf;
    background: #fff8eb;
    color: #c97816;
}

.header-device-action:active {
    transform: translateY(1px);
}

.header-search {
    order: 3;
    width: 100%;
    padding: 2px 56px 0 0;
}

.header-search :deep(.search-box-wrapper) {
    margin: 0;
}

.header-search :deep(.search-box) {
    min-height: 38px;
    padding: 3px 11px;
    border: 1px solid #dfe6e2;
    border-radius: 8px;
    background: #f7faf8;
    box-shadow: none;
}

.header-search :deep(.search-box:focus-within) {
    border-color: #76bd8a;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(46, 175, 85, 0.1);
}

.header-search :deep(.search-input) {
    min-width: 0;
    padding: 5px 3px;
    font-family: inherit;
    font-size: 14px;
}

.header-search :deep(.search-btn) {
    width: 28px;
    height: 28px;
    font-size: 16px;
}

.section {
    margin-bottom: 24px;
}

.pending-section {
    background: #fff3cd;
    padding: 16px;
    border-radius: 12px;
    border: 1px solid #ffc107;
}

.pending-reports-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.pending-report-item {
    background: white;
    border-radius: 10px;
    padding: 14px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    transition: all 0.2s ease;
}

.pending-report-item:hover {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
    transform: translateY(-1px);
}

.report-header-small {
    margin-bottom: 10px;
}

.report-title-small {
    font-size: 15px;
    font-weight: 600;
    color: #333;
    margin: 0 0 4px 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.report-date-small {
    font-size: 12px;
    color: #999;
    margin: 0;
}

.pending-report-actions {
    display: flex;
    gap: 8px;
}

.btn-view-small,
.btn-edit-small {
    flex: 1;
    padding: 8px 12px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
}

.btn-view-small {
    background: #e3f2fd;
    color: #1976d2;
}

.btn-view-small:hover {
    background: #bbdefb;
}

.btn-edit-small {
    background: #fff3e0;
    color: #f57c00;
}

.btn-edit-small:hover {
    background: #ffe0b2;
}

.pending-section {
    background: #fff3cd;
    padding: 16px;
    border-radius: 12px;
    border: 1px solid #ffc107;
}

.pending-info {
    color: #856404;
}

/* ── Download Selection Dialog ─────────────────────────────────────── */
.download-selection-card {
    background: #fff;
    border-radius: 16px;
    overflow: hidden;
}

.dsc-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px 16px 12px;
    border-bottom: 1px solid #f0f0f0;
}

.dsc-title {
    font-size: 17px;
    font-weight: 700;
    color: #333;
}

.dsc-select-all {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 10px 16px;
    cursor: pointer;
    background: #f9f9f9;
}

.dsc-select-all-label {
    font-size: 14px;
    font-weight: 600;
    color: #333;
    flex: 1;
}

.dsc-count {
    font-size: 12px;
    color: #888;
}

.dsc-list {
    max-height: 320px;
    overflow-y: auto;
    padding: 4px 0;
}

.dsc-item {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 6px 16px;
    cursor: pointer;
    transition: background 0.15s;
}

.dsc-item:hover {
    background: #f5f5f5;
}

.dsc-item-info {
    flex: 1;
    min-width: 0;
}

.dsc-item-title {
    font-size: 14px;
    color: #333;
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dsc-empty {
    padding: 24px;
    text-align: center;
    color: #aaa;
    font-size: 14px;
}

.dsc-footer {
    display: flex;
    gap: 8px;
    padding: 12px 16px;
    border-top: 1px solid #f0f0f0;
    flex-wrap: wrap;
}

.btn-dsc {
    flex: 1;
    min-width: 80px;
    padding: 9px 12px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
    border: none;
    transition: background 0.15s;
}

.btn-dsc:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

.btn-dsc-cancel {
    background: #f0f0f0;
    color: #555;
}

.btn-dsc-cancel:hover {
    background: #e4e4e4;
}

.btn-dsc-selected {
    background: rgba(102, 126, 234, 0.12);
    color: #5c6bc0;
}

.btn-dsc-selected:hover:not(:disabled) {
    background: rgba(102, 126, 234, 0.2);
}

.btn-dsc-all {
    background: #667eea;
    color: #fff;
}

.btn-dsc-all:hover {
    background: #5c6fd4;
}

/* ── Modified progress dialog ───────────────────────────────────────── */
.download-overall-progress {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 14px;
    font-weight: 600;
    color: #667eea;
    margin-bottom: 6px;
}

.download-cancel-row {
    display: flex;
    justify-content: center;
    margin-top: 14px;
}

.btn-download-cancel {
    padding: 7px 28px;
    border-radius: 8px;
    background: #f5f5f5;
    color: #d97706;
    font-size: 13px;
    font-weight: 600;
    font-family: inherit;
    border: 1px solid #f1d6b0;
    cursor: pointer;
    transition: background 0.15s;
}

.btn-download-cancel:hover {
    background: #fff4e8;
    border-color: #e8b97f;
}

/* Download-all progress dialog */
.download-dialog-card {
    background: #fff;
    border-radius: 16px;
    padding: 24px;
    text-align: center;
}

.download-dialog-title {
    font-size: 1.1rem;
    font-weight: 600;
    color: #1a1a1a;
    margin-bottom: 6px;
}

.download-dialog-subtitle {
    font-size: 0.9rem;
    color: #666;
    margin-bottom: 8px;
    word-break: break-word;
}

.download-dialog-bar {
    margin: 16px 0 8px;
}

.download-dialog-status {
    font-size: 0.85rem;
    color: #888;
    min-height: 18px;
}

.special-folders-row {
    display: flex;
    flex-direction: row;
    gap: 12px;
    margin-bottom: 12px;
}

.quick-create-row {
    display: flex;
    flex-direction: row;
    gap: 10px;
    margin-bottom: 14px;
}

.folder-bootstrap-notice {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 14px;
    padding: 12px 14px;
    border-inline-start: 4px solid #2eaf55;
    background: #f1faf4;
    color: #24422e;
}

.folder-bootstrap-notice p {
    margin: 2px 0 0;
    color: #577061;
    font-size: 12px;
}

.quick-create-btn {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 12px 6px 10px;
    background: white;
    border: 1.5px solid #e0e0e0;
    border-radius: 12px;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.2s ease;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
}

.quick-create-btn:hover {
    transform: translateY(-1px);
}

/* Report-type tiles: same icons and colours as the Select Report Type page */
.qc-icon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 4px 10px rgba(16, 24, 40, 0.14);
}

.quick-create-btn--check .qc-icon {
    background: linear-gradient(135deg, #81c784 0%, #43a047 100%);
}

.quick-create-btn--reply .qc-icon {
    background: linear-gradient(135deg, #7986cb 0%, #5c6bc0 100%);
}

.quick-create-btn--work .qc-icon {
    background: linear-gradient(135deg, #FF8A65 0%, #F4511E 100%);
}

.quick-create-btn--supervision .qc-icon {
    background: linear-gradient(135deg, #26C6DA 0%, #00838F 100%);
}

.quick-create-btn--meeting .qc-icon {
    background: linear-gradient(135deg, #5c6bc0 0%, #3949ab 100%);
}

.quick-create-btn--quote .qc-icon {
    background: linear-gradient(135deg, #fbbf24 0%, #d97706 100%);
}

.quick-create-btn--check:hover {
    border-color: #43a047;
    box-shadow: 0 2px 8px rgba(67, 160, 71, 0.2);
}

.quick-create-btn--reply:hover {
    border-color: #5c6bc0;
    box-shadow: 0 2px 8px rgba(92, 107, 192, 0.2);
}

.quick-create-btn--work:hover {
    border-color: #F4511E;
    box-shadow: 0 2px 8px rgba(244, 81, 30, 0.2);
}

.quick-create-btn--supervision:hover {
    border-color: #00838F;
    box-shadow: 0 2px 8px rgba(0, 131, 143, 0.2);
}

.quick-create-btn--meeting:hover {
    border-color: #3949ab;
    box-shadow: 0 2px 8px rgba(57, 73, 171, 0.2);
}

.quick-create-btn--quote:hover {
    border-color: #d97706;
    box-shadow: 0 2px 8px rgba(217, 119, 6, 0.2);
}

.qc-label {
    font-size: 12px;
    font-weight: 600;
    color: #444;
    line-height: 1.25;
    text-align: center;
    max-width: 100%;
    overflow-wrap: break-word;
}

/* Narrow phones: the six document types must fit in one row */
@media (max-width: 480px) {
    .quick-create-row {
        gap: 5px;
    }

    .quick-create-btn {
        min-width: 0;
        padding: 10px 2px 8px;
    }

    .qc-icon {
        width: 32px;
        height: 32px;
        border-radius: 10px;
    }

    .qc-label {
        font-size: 10px;
    }
}

.folder-item-special {
    flex: 1;
}

.folder-name-special {
    font-size: 14px !important;
}

.folders-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-bottom: 24px;
}

.folders-section {
    margin: 20px 0 26px;
    padding: 14px 12px 16px;
    border-top: 1px solid #e6eaee;
    border-bottom: 1px solid #e6eaee;
    background: rgba(255, 255, 255, 0.56);
}

.content-section-heading {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 10px;
    color: #475467;
}

.content-section-heading h2 {
    margin: 0;
    font-size: 14px;
    font-weight: 750;
}

.modern-dialog-card {
    overflow: hidden;
    border-radius: 16px !important;
}

.modern-dialog-header {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 20px 22px 15px;
    border-bottom: 1px solid #edf0f3;
}

.modern-dialog-icon-wrap {
    display: grid;
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    place-items: center;
    border-radius: 10px;
}

.icon-primary {
    background: #2eaf55;
}

.icon-excel {
    background: #168443;
}

.modern-dialog-title {
    margin: 0;
    color: #222;
    font-size: 17px;
    font-weight: 700;
}

.modern-dialog-subtitle {
    margin: 2px 0 0;
    color: #7d8796;
    font-size: 12px;
}

.modern-dialog-body {
    padding: 16px 22px 6px;
}

.modern-dialog-actions {
    display: flex;
    justify-content: flex-end;
    padding: 14px 22px 20px;
}

.dialog-btn {
    min-width: 90px;
    padding: 10px 18px;
    border: 0;
    border-radius: 8px;
    font-family: inherit;
    font-weight: 700;
    cursor: pointer;
}

.btn-cancel {
    border: 1px solid #e0e5ea;
    background: #f4f6f7;
    color: #4b5565;
}

.btn-confirm {
    margin-inline-start: 8px;
    background: #2eaf55;
    color: #fff;
}

.dialog-btn:disabled {
    cursor: default;
    opacity: 0.55;
}

.excel-export-summary {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 15px;
    border: 1px solid #d7eadf;
    border-radius: 8px;
    background: #f5fbf7;
}

.excel-export-summary-icon {
    display: grid;
    width: 46px;
    height: 46px;
    flex: 0 0 46px;
    place-items: center;
    border-radius: 8px;
    background: #dff3e6;
    color: #168443;
}

.excel-export-summary strong,
.excel-export-summary span {
    display: block;
}

.excel-export-summary strong {
    color: #173d27;
    font-size: 14px;
}

.excel-export-summary div>span {
    margin-top: 3px;
    color: #5f7468;
    font-size: 12px;
}

.excel-export-online-note {
    display: flex;
    align-items: center;
    gap: 7px;
    margin: 13px 2px 0;
    color: #64748b;
    font-size: 12px;
}

.btn-excel-confirm {
    margin-inline-start: 8px;
    background: #168443;
    color: #fff;
}

.btn-excel-confirm:disabled {
    cursor: wait;
    opacity: 0.65;
}

.bootstrap-preview {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.bootstrap-stat {
    display: grid;
    min-height: 72px;
    place-content: center;
    border: 1px solid #e2e8e5;
    border-radius: 8px;
    text-align: center;
}

.bootstrap-stat strong {
    color: #1f6f38;
    font-size: 22px;
}

.bootstrap-stat span,
.bootstrap-warning {
    color: #69766d;
    font-size: 12px;
}

.bootstrap-warning {
    grid-column: 1 / -1;
    margin: 0;
    color: #9a5c0a;
}

.folder-destination-list {
    display: grid;
    gap: 6px;
    max-height: 310px;
    overflow-y: auto;
}

.folder-destination {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: 10px;
    min-height: 48px;
    padding: 8px 10px;
    border: 1px solid #e8ebef;
    border-radius: 8px;
    background: #fff;
    color: #344054;
    font-family: inherit;
    font-size: 13px;
    font-weight: 650;
    text-align: start;
    cursor: pointer;
}

.folder-destination:hover {
    border-color: #b9ddc4;
    background: #f4fbf6;
}

.folder-destination-empty {
    margin: 18px 0;
    color: #7d8796;
    font-size: 13px;
    text-align: center;
}

@media (max-width: 600px) {
    .my-reports-view {
        padding: 12px 10px 24px;
    }

    .page-header {
        padding: 13px 14px;
    }

    .header-search {
        padding-inline-start: 0;
    }

    .page-title {
        font-size: 19px;
    }

    .folder-bootstrap-notice {
        align-items: stretch;
        flex-direction: column;
    }

    .folders-section {
        margin-inline: -2px;
        padding-inline: 5px;
    }
}

.folder-item {
    background: white;
    border-radius: 12px;
    padding: 6px 10px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
    position: relative;
}

.folder-item:hover {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    transform: translateY(-2px);
}

.folder-item.offline-folder {
    background: #fff9e6;
    border: 2px solid #ffd700;
}

.folder-content {
    display: flex;
    align-items: center;
    gap: 16px;
    flex: 1;
    cursor: pointer;
}

.folder-icon {
    width: 44px;
    height: 44px;
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    box-shadow: 0 4px 10px rgba(16, 24, 40, 0.14);
}

.folder-icon--all {
    background: linear-gradient(135deg, #60a5fa 0%, #2563eb 100%);
}

.folder-icon--pending {
    background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
}

.folder-info {
    flex: 1;
    text-align: start;
}

.folder-name {
    font-size: 17px;
    font-weight: bold;
    color: #333;
    margin-bottom: -5px;
}

.folder-count {
    font-size: 14px;
    color: #666;
}

.loading-dots {
    display: inline-block;
    color: #999;
    animation: pulse 1.5s ease-in-out infinite;
}

@keyframes pulse {

    0%,
    100% {
        opacity: 0.4;
    }

    50% {
        opacity: 1;
    }
}

.folder-actions {
    display: flex;
    gap: 8px;
}

.btn-icon {
    background: none;
    border: none;
    font-size: 20px;
    cursor: pointer;
    padding: 8px;
    border-radius: 50%;
    transition: all 0.2s ease;
}

.btn-icon:hover {
    background: #f0f0f0;
}

.btn-delete {
    background: #fff4e8;
}

.btn-delete:hover {
    background: #ffe2c2;
}

.offline-indicator {
    position: absolute;
    top: 8px;
    inset-inline-end: 8px;
    font-size: 20px;
}

.reports-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.report-item {
    background: white;
    border-radius: 12px;
    padding: 16px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.report-header {
    margin-bottom: 12px;
}

.report-title {
    font-size: 16px;
    font-weight: bold;
    color: #333;
    margin-bottom: 4px;
}

.report-date {
    font-size: 14px;
    color: #666;
}

.report-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.btn-action {
    padding: 8px 16px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    transition: all 0.2s ease;
}

.btn-view {
    background: #e3f2fd;
    color: #1976d2;
}

.btn-view:hover {
    background: #bbdefb;
}

.btn-edit {
    background: #fff3e0;
    color: #f57c00;
}

.btn-edit:hover {
    background: #ffe0b2;
}

.btn-share {
    background: #f3e5f5;
    color: #7b1fa2;
}

.btn-share:hover {
    background: #e1bee7;
}

.btn-folder {
    background: #e8f5e9;
    color: #388e3c;
}

.btn-folder:hover {
    background: #c8e6c9;
}

.btn-action.btn-delete {
    background: #fff4e8;
    color: #c26a00;
}

.btn-action.btn-delete:hover {
    background: #ffe2c2;
}

/* Dialog Styles */
.dialog-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 1000;
}

.dialog {
    background: white;
    border-radius: 16px;
    padding: 24px;
    min-width: 300px;
    max-width: 90%;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.2);
}

.dialog-title {
    font-size: 20px;
    font-weight: bold;
    margin-bottom: 16px;
    text-align: center;
}

.dialog-input {
    width: 100%;
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 8px;
    font-size: 16px;
    margin-bottom: 16px;
    box-sizing: border-box;
}

.dialog-message {
    margin-bottom: 16px;
    text-align: center;
    color: #666;
}

.dialog-actions {
    display: flex;
    gap: 12px;
    justify-content: center;
}

.btn {
    padding: 10px 24px;
    border: none;
    border-radius: 8px;
    font-size: 16px;
    cursor: pointer;
    transition: all 0.2s ease;
}

.btn-primary {
    background: #4caf50;
    color: white;
}

.btn-primary:hover {
    background: #45a049;
}

.btn-secondary {
    background: #e0e0e0;
    color: #333;
}

.btn-secondary:hover {
    background: #d0d0d0;
}

.btn-danger {
    background: #f29f2d;
    color: white;
}

.btn-danger:hover {
    background: #e08911;
}

.folder-select-list {
    margin-bottom: 16px;
}

.folder-select-item {
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 8px;
    margin-bottom: 8px;
    cursor: pointer;
    transition: all 0.2s ease;
}

.folder-select-item:hover {
    background: #f5f5f5;
    border-color: #4caf50;
}
</style>
