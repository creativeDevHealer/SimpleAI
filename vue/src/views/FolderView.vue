<template>
    <div class="folder-view" :class="{
        'folder-view--file-over': viewFileDragActive,
        'folder-view--transitioning': isFolderTransitioning,
    }" @dragenter="onViewFileDragEnter" @dragover="onViewFileDragOver" @dragleave="onViewFileDragLeave"
        @drop="onViewFileDrop">
        <div class="page-header">
            <div class="folder-heading">
                <span class="folder-heading-icon" :class="folderHeaderIndicator.className">
                    <span v-if="folderHeaderIndicator.emoji" class="folder-heading-emoji" aria-hidden="true">
                        {{ folderHeaderIndicator.emoji }}
                    </span>
                    <v-icon v-else size="25">{{ folderHeaderIndicator.mdi }}</v-icon>
                </span>
                <div class="header-info">
                    <h1 class="page-title">{{ folderName }}</h1>
                    <p class="page-subtitle">{{ allReportsInFolder.length + folderFiles.length }} {{
                        $t('report.folder.reports') }}</p>
                </div>
            </div>
            <div class="folder-header-actions">
                <button v-if="canExportFolderExcel" type="button" class="btn-export-folder-excel"
                    :title="$t('report.folder.excelExport.folderAction')"
                    :aria-label="$t('report.folder.excelExport.folderAction')" @click="openFolderExcelExport">
                    <FileSpreadsheet :size="21" :stroke-width="2" aria-hidden="true" />
                </button>
                <button v-if="canUploadFolderFiles" type="button" class="btn-upload-folder-file"
                    :title="$t('report.folder.folderFiles.uploadAction')"
                    :aria-label="$t('report.folder.folderFiles.uploadAction')" :disabled="uploadingFolderPdf"
                    @click="openFolderPdfPicker()">
                    <v-progress-circular v-if="uploadingFolderPdf" indeterminate :size="19" :width="2" />
                    <FileUp v-else :size="21" :stroke-width="2" aria-hidden="true" />
                </button>
                <button v-if="canCreateSubfolder" type="button" class="btn-create-subfolder"
                    :title="$t('report.folder.hierarchy.create')" :aria-label="$t('report.folder.hierarchy.create')"
                    @click="openCreateSubfolderDialog">
                    <FolderPlus :size="21" :stroke-width="2" aria-hidden="true" />
                </button>
                <input ref="folderPdfInput" hidden type="file" accept="application/pdf,.pdf"
                    @change="uploadSelectedFolderPdf" />
            </div>
            <nav v-if="folderBreadcrumbs.length" class="folder-breadcrumbs"
                :aria-label="$t('report.folder.hierarchy.breadcrumb')">
                <button class="breadcrumb-item" @click="router.push({ name: 'MyReports' })">
                    {{ $t('report.myReports.title') }}
                </button>
                <template v-for="(breadcrumb, index) in folderBreadcrumbs" :key="breadcrumb.uuid">
                    <v-icon size="15" class="breadcrumb-separator">mdi-chevron-right</v-icon>
                    <button class="breadcrumb-item"
                        :class="{ 'breadcrumb-item--current': index === folderBreadcrumbs.length - 1 }"
                        :disabled="index === folderBreadcrumbs.length - 1" @click="navigateToFolder(breadcrumb.uuid)">
                        {{ breadcrumb.name }}
                    </button>
                </template>
            </nav>
            <div class="header-search">
                <SearchBox :key="folderId" :reports="allReportsInFolder"
                    :placeholder="$t('report.folder.searchPlaceholder')" @select="viewReport"
                    @submit="applyReportSearch" />
            </div>
        </div>

        <Transition name="folder-entry-loader">
            <div v-if="isFolderTransitioning" class="folder-entry-loader" role="status" aria-live="polite">
                <v-progress-circular indeterminate :size="18" :width="2" color="primary" />
                <span>{{ $t('report.folder.loading') }}</span>
                <span class="folder-entry-loader-track" aria-hidden="true">
                    <span></span>
                </span>
            </div>
        </Transition>

        <section v-if="!submittedSearchQuery && childFolders.length" class="subfolders-section">
            <div class="subfolders-heading">
                <v-icon size="19">mdi-folder-multiple-outline</v-icon>
                <h2>{{ $t('report.folder.hierarchy.folders') }}</h2>
            </div>
            <FolderGrid :folders="childFolders" :count-for-folder="getFolderContentCount"
                :reports-label="$t('report.folder.reports')" :manageable="authStore.canManageFolders"
                :uploadable="canUploadFolderFiles" :draggable="authStore.canManageFolders"
                :can-export="canExportFolderFromActions"
                @open="folder => openSubfolder(folder.uuid)" @file-drop="uploadDroppedPdfToFolder"
                @board-file-drop="file => uploadPdfToFolder(file, currentFolder)" @move="openMoveSubfolderDialog"
                @export-excel="openFolderActionExcelExport" @edit="openEditSubfolderDialog"
                @icon="updateSubfolderIcon" @delete="confirmDeleteSubfolder" @reorder="reorderChildFolders" />
        </section>

        <div class="files-heading">
            <v-icon size="19">mdi-file-document-outline</v-icon>
            <h2>{{ $t('report.folder.hierarchy.files') }}</h2>
            <span>{{ submittedSearchQuery ? displayedReports.length : allReportsInFolder.length + folderFiles.length }}</span>
            <v-select v-if="displayedReports.length > 1" v-model="reportSort" class="report-sort-select"
                :items="reportSortOptions" item-title="title" item-value="value" variant="outlined" density="compact"
                hide-details :aria-label="$t('report.folder.sort.label')" prepend-inner-icon="mdi-sort" />
        </div>

        <div v-if="!submittedSearchQuery && folderFiles.length" class="folder-pdf-list">
            <button v-for="file in folderFiles" :key="file.uuid" type="button" class="folder-pdf-card"
                @click="openFolderPdf(file)" @contextmenu.prevent="openFolderFileActions(file)"
                @pointerdown="startFolderFileLongPress($event, file)" @pointermove="trackFolderFileLongPress"
                @pointerup="cancelFolderFileLongPress" @pointercancel="cancelFolderFileLongPress"
                @pointerleave="cancelFolderFileLongPress">
                <span class="folder-pdf-icon"><v-icon size="27">mdi-file-pdf-box</v-icon></span>
                <span class="folder-pdf-details">
                    <strong>{{ file.original_name }}</strong>
                    <span class="folder-pdf-meta">
                        <span class="folder-pdf-badge folder-pdf-badge--size" dir="ltr">
                            <HardDrive :size="12" :stroke-width="2" aria-hidden="true" />
                            {{ formatFileSize(file.file_size) }}
                        </span>
                        <span class="folder-pdf-badge folder-pdf-badge--date">
                            <CalendarDays :size="12" :stroke-width="2" aria-hidden="true" />
                            {{ formatDate(file.created_at) }}
                        </span>
                    </span>
                </span>
                <v-icon size="19" color="#98a2b3">mdi-open-in-new</v-icon>
            </button>
        </div>

        <div class="reports-list">
            <div v-if="!isFolderTransitioning && submittedSearchQuery && displayedReports.length === 0"
                class="empty-state">
                <p>{{ $t('search.noResults') }}</p>
            </div>

            <div v-else-if="!isFolderTransitioning && allReportsInFolder.length === 0 && folderFiles.length === 0 && childFolders.length === 0"
                class="empty-state">
                <p>{{ $t('report.folder.empty') }}</p>
            </div>

            <div v-for="report in displayedReports" :key="report.uuid" :class="['report-card', {
                'report-card--response': report.reportType === 'response',
                'report-card--regular': report.reportType === 'regular'
            }]">
                <div class="report-header">
                    <div class="report-title-row">
                        <div class="title-with-icon">
                            <button class="expand-btn" :class="{ 'expanded': isReportExpanded(report.uuid) }"
                                :aria-expanded="isReportExpanded(report.uuid)"
                                :title="isReportExpanded(report.uuid) ? $t('report.folder.actions.collapse') : $t('report.folder.actions.expand')"
                                @click.stop="toggleReport(report.uuid)">
                                <v-icon size="22">mdi-chevron-down</v-icon>
                            </button>
                            <div class="title-date-container"
                                @click="authStore.canEditReports ? editReportByType(report) : toggleReport(report.uuid)">
                                <h3 class="report-title">{{ report.reportType === 'response' ? (report.file_name ||
                                    report.title || $t('report.folder.noTitle')) :
                                    report.reportType === 'worklog' ? (report.file_name || report.project_name ||
                                        $t('report.folder.noTitle')) :
                                        report.reportType === 'quote' ? (report.title || report.file_name ||
                                            $t('report.folder.noTitle')) :
                                            (report.file_name || $t('report.folder.noTitle')) }}</h3>
                                <div class="meta-row">
                                    <p class="report-date">{{ $t('report.folder.updatedAt') }}{{
                                        formatDate(report.updated_at || report.created_at) }}</p>
                                    <div class="report-badges">
                                        <button
                                            v-if="report.reportType === 'regular' && isNativePlatform && isOnline && !isDownloaded(report)"
                                            @click.stop="downloadReportToLocal(report)" class="btn-cloud-download"
                                            :title="$t('report.download.title')">
                                            <v-progress-circular v-if="downloadingReports.has(report.uuid)"
                                                indeterminate :size="18" :width="2" color="primary" />
                                            <v-icon v-else :size="20">mdi-cloud-download-outline</v-icon>
                                        </button>
                                        <span v-if="report.reportType === 'response'" class="response-tag-badge">{{ t('report.folder.typeLabels.response') }}</span>
                                        <span v-else-if="report.reportType === 'worklog'" class="worklog-tag-badge">{{ t('report.folder.typeLabels.worklog') }}</span>
                                        <span v-else-if="report.reportType === 'supervision'"
                                            class="supervision-tag-badge">{{ t('report.folder.typeLabels.supervision') }}</span>
                                        <span v-else-if="report.reportType === 'meeting'"
                                            class="meeting-tag-badge">{{ t('report.folder.typeLabels.meeting') }}</span>
                                        <span v-else-if="report.reportType === 'quote'"
                                            class="quote-tag-badge">{{ t('report.folder.typeLabels.quote') }}</span>
                                        <span v-else class="regular-tag-badge">{{ t('report.folder.typeLabels.regular') }}</span>
                                        <span v-if="report.status" :class="['status-badge', `status-${report.status}`]">
                                            {{ getStatusText(report.status, report.reportType) }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Actions - מוצג רק כשמורחב -->
                <div class="report-actions-wrapper" :class="{ 'expanded': isReportExpanded(report.uuid) }">
                    <div class="report-actions-container">
                        <div class="report-actions" v-if="report.reportType === 'regular'">
                            <button v-if="hasGeneratedPdf(report)" @click.stop="viewReportPdf(report)"
                                class="btn-action btn-view" :title="$t('report.folder.actions.view')">
                                <v-icon size="20">mdi-magnify</v-icon>
                                <span>{{ $t('report.folder.actions.view') }}</span>
                            </button>

                            <button v-if="hasGeneratedPdf(report)" @click.stop="downloadReportPdf(report)"
                                class="btn-action btn-download" :title="$t('report.folder.actions.download')">
                                <v-icon size="20">mdi-file-download-outline</v-icon>
                                <span>{{ $t('report.folder.actions.download') }}</span>
                            </button>

                            <button v-if="isOnline" @click.stop="openReportExcelExport(report)"
                                class="btn-action btn-excel" :title="$t('report.folder.excelExport.reportAction')">
                                <FileSpreadsheet :size="20" :stroke-width="2" aria-hidden="true" />
                                <span>{{ $t('report.folder.excelExport.shortAction') }}</span>
                            </button>

                            <button v-if="hasGeneratedPdf(report) && authStore.canShareReports"
                                @click.stop="shareReport(report)" class="btn-action btn-share"
                                :title="$t('report.folder.actions.share')">
                                <v-icon size="20">mdi-share-variant-outline</v-icon>
                                <span>{{ $t('report.folder.actions.share') }}</span>
                            </button>

                            <button v-if="authStore.canDuplicateReports" @click.stop="duplicateReport(report)"
                                class="btn-action btn-duplicate" :title="$t('report.folder.actions.duplicate')">
                                <v-icon size="20">mdi-content-copy</v-icon>
                                <span>{{ $t('report.folder.actions.duplicate') }}</span>
                            </button>

                            <button v-if="authStore.canAssignFolders && authStore.canEditReports"
                                @click.stop="moveReport(report)" class="btn-action btn-move"
                                :title="$t('report.folder.actions.move')">
                                <v-icon size="20">mdi-folder-move-outline</v-icon>
                                <span>{{ $t('report.folder.actions.move') }}</span>
                            </button>

                            <button v-if="isNativePlatform && isOnline" @click.stop="syncSingleReport(report)"
                                class="btn-action btn-sync" :title="$t('report.folder.actions.sync')"
                                :disabled="isSyncing">
                                <v-progress-circular v-if="isSyncing" indeterminate :size="14" :width="2"
                                    color="primary" />
                                <template v-else>
                                    <v-icon size="20">mdi-sync</v-icon>
                                    <span>{{ $t('report.folder.actions.sync') }}</span>
                                </template>
                            </button>

                            <template v-if="isNativePlatform && !isProductionEnvironment">
                                <button @click.stop="markIssuesAsUnsynced(report)" class="btn-action btn-test-sync"
                                    :title="t('report.folder.debug.markIssues')">
                                    🧪 {{ t('common.issues') }}
                                </button>
                                <button @click.stop="markImagesAsUnsynced(report)" class="btn-action btn-test-sync"
                                    :title="t('report.folder.debug.markImages')">
                                    🧪 {{ t('common.images') }}
                                </button>
                                <button @click.stop="markStandardsAsUnsynced(report)" class="btn-action btn-test-sync"
                                    :title="t('report.folder.debug.markStandards')">
                                    🧪 {{ t('common.standards') }}
                                </button>
                                <button @click.stop="markReportCategoriesAsUnsynced(report)"
                                    class="btn-action btn-test-sync" :title="t('report.folder.debug.markCategories')">
                                    🧪 {{ t('common.categories') }}
                                </button>
                            </template>

                            <button v-if="authStore.canDeleteReports" @click.stop="confirmDelete(report)"
                                class="btn-action btn-delete" :title="$t('report.folder.actions.delete')">
                                <v-icon size="20">mdi-delete-outline</v-icon>
                                <span>{{ $t('report.folder.actions.delete') }}</span>
                            </button>
                        </div>
                        <div class="report-actions" v-else-if="report.reportType === 'worklog'">
                            <button v-if="hasGeneratedPdf(report)" @click.stop="viewReportPdf(report)"
                                class="btn-action btn-view" :title="$t('report.folder.actions.view')">
                                <v-icon size="20">mdi-magnify</v-icon>
                                <span>{{ $t('report.folder.actions.view') }}</span>
                            </button>
                            <button v-if="hasGeneratedPdf(report)" @click.stop="downloadReportPdf(report)"
                                class="btn-action btn-download" :title="$t('report.folder.actions.download')">
                                <v-icon size="20">mdi-file-download-outline</v-icon>
                                <span>{{ $t('report.folder.actions.download') }}</span>
                            </button>
                            <button v-if="authStore.canShareReports" @click.stop="shareWorkLog(report)"
                                class="btn-action btn-share" :title="t('report.folder.shareWorkLog')">
                                <v-icon size="20">mdi-share-variant-outline</v-icon>
                                <span>{{ $t('report.folder.actions.share') }}</span>
                            </button>
                            <button v-if="authStore.canDuplicateReports" @click.stop="duplicateWorkLog(report)"
                                class="btn-action btn-duplicate" :title="t('report.folder.duplicateWorkLog')">
                                <v-icon size="20">mdi-content-copy</v-icon>
                                <span>{{ $t('report.folder.actions.duplicate') }}</span>
                            </button>
                            <button v-if="authStore.canAssignFolders && authStore.canEditReports"
                                @click.stop="moveReport(report)" class="btn-action btn-move"
                                :title="$t('report.folder.actions.move')">
                                <v-icon size="20">mdi-folder-move-outline</v-icon>
                                <span>{{ $t('report.folder.actions.move') }}</span>
                            </button>
                            <button v-if="authStore.canDeleteReports" @click.stop="confirmDelete(report)"
                                class="btn-action btn-delete" :title="$t('report.folder.actions.delete')">
                                <v-icon size="20">mdi-delete-outline</v-icon>
                                <span>{{ $t('report.folder.actions.delete') }}</span>
                            </button>
                        </div>
                        <div class="report-actions" v-else-if="report.reportType === 'supervision'">
                            <button v-if="hasGeneratedPdf(report)" @click.stop="viewReportPdf(report)"
                                class="btn-action btn-view" :title="$t('report.folder.actions.view')">
                                <v-icon size="20">mdi-magnify</v-icon>
                                <span>{{ $t('report.folder.actions.view') }}</span>
                            </button>
                            <button v-if="hasGeneratedPdf(report)" @click.stop="downloadReportPdf(report)"
                                class="btn-action btn-download" :title="$t('report.folder.actions.download')">
                                <v-icon size="20">mdi-file-download-outline</v-icon>
                                <span>{{ $t('report.folder.actions.download') }}</span>
                            </button>
                            <button v-if="authStore.canShareReports" @click.stop="shareSupervision(report)"
                                class="btn-action btn-share">
                                <v-icon size="20">mdi-share-variant-outline</v-icon>
                                <span>{{ $t('report.folder.actions.share') }}</span>
                            </button>
                            <button v-if="authStore.canDuplicateReports" @click.stop="duplicateSupervision(report)"
                                class="btn-action btn-duplicate">
                                <v-icon size="20">mdi-content-copy</v-icon>
                                <span>{{ $t('report.folder.actions.duplicate') }}</span>
                            </button>
                            <button v-if="authStore.canAssignFolders && authStore.canEditReports"
                                @click.stop="moveReport(report)" class="btn-action btn-move"
                                :title="$t('report.folder.actions.move')">
                                <v-icon size="20">mdi-folder-move-outline</v-icon>
                                <span>{{ $t('report.folder.actions.move') }}</span>
                            </button>
                            <button v-if="authStore.canDeleteReports" @click.stop="confirmDelete(report)"
                                class="btn-action btn-delete" :title="$t('report.folder.actions.delete')">
                                <v-icon size="20">mdi-delete-outline</v-icon>
                                <span>{{ $t('report.folder.actions.delete') }}</span>
                            </button>
                        </div>
                        <div class="report-actions" v-else-if="report.reportType === 'meeting'">
                            <button v-if="hasGeneratedPdf(report)" @click.stop="viewReportPdf(report)"
                                class="btn-action btn-view" :title="$t('report.folder.actions.view')">
                                <v-icon size="20">mdi-magnify</v-icon>
                                <span>{{ $t('report.folder.actions.view') }}</span>
                            </button>
                            <button v-if="hasGeneratedPdf(report)" @click.stop="downloadReportPdf(report)"
                                class="btn-action btn-download" :title="$t('report.folder.actions.download')">
                                <v-icon size="20">mdi-file-download-outline</v-icon>
                                <span>{{ $t('report.folder.actions.download') }}</span>
                            </button>
                            <button v-if="authStore.canShareReports" @click.stop="shareMeetingSummary(report)"
                                class="btn-action btn-share">
                                <v-icon size="20">mdi-share-variant-outline</v-icon>
                                <span>{{ $t('report.folder.actions.share') }}</span>
                            </button>
                            <button v-if="authStore.canDuplicateReports" @click.stop="duplicateMeetingSummary(report)"
                                class="btn-action btn-duplicate">
                                <v-icon size="20">mdi-content-copy</v-icon>
                                <span>{{ $t('report.folder.actions.duplicate') }}</span>
                            </button>
                            <button v-if="authStore.canAssignFolders && authStore.canEditReports"
                                @click.stop="moveReport(report)" class="btn-action btn-move"
                                :title="$t('report.folder.actions.move')">
                                <v-icon size="20">mdi-folder-move-outline</v-icon>
                                <span>{{ $t('report.folder.actions.move') }}</span>
                            </button>
                            <button v-if="authStore.canDeleteReports" @click.stop="confirmDelete(report)"
                                class="btn-action btn-delete" :title="$t('report.folder.actions.delete')">
                                <v-icon size="20">mdi-delete-outline</v-icon>
                                <span>{{ $t('report.folder.actions.delete') }}</span>
                            </button>
                        </div>
                        <div class="report-actions" v-else-if="report.reportType === 'quote'">
                            <button v-if="hasGeneratedPdf(report)" @click.stop="viewReportPdf(report)"
                                class="btn-action btn-view" :title="$t('report.folder.actions.view')">
                                <v-icon size="20">mdi-magnify</v-icon>
                                <span>{{ $t('report.folder.actions.view') }}</span>
                            </button>
                            <button v-if="hasGeneratedPdf(report)" @click.stop="downloadReportPdf(report)"
                                class="btn-action btn-download" :title="$t('report.folder.actions.download')">
                                <v-icon size="20">mdi-file-download-outline</v-icon>
                                <span>{{ $t('report.folder.actions.download') }}</span>
                            </button>
                            <button v-if="authStore.canDuplicateReports" @click.stop="duplicateQuote(report)"
                                class="btn-action btn-duplicate" :title="$t('report.folder.actions.duplicate')">
                                <v-icon size="20">mdi-content-copy</v-icon>
                                <span>{{ $t('report.folder.actions.duplicate') }}</span>
                            </button>
                            <button v-if="authStore.canAssignFolders && authStore.canEditReports"
                                @click.stop="moveReport(report)" class="btn-action btn-move"
                                :title="$t('report.folder.actions.move')">
                                <v-icon size="20">mdi-folder-move-outline</v-icon>
                                <span>{{ $t('report.folder.actions.move') }}</span>
                            </button>
                            <button v-if="authStore.canDeleteReports" @click.stop="confirmDelete(report)"
                                class="btn-action btn-delete" :title="$t('report.folder.actions.delete')">
                                <v-icon size="20">mdi-delete-outline</v-icon>
                                <span>{{ $t('report.folder.actions.delete') }}</span>
                            </button>
                        </div>
                        <div class="report-actions" v-else>
                            <button v-if="hasGeneratedPdf(report)" @click.stop="viewReportPdf(report)"
                                class="btn-action btn-view" :title="$t('report.folder.actions.view')">
                                <v-icon size="20">mdi-magnify</v-icon>
                                <span>{{ $t('report.folder.actions.view') }}</span>
                            </button>
                            <button v-if="hasGeneratedPdf(report)" @click.stop="downloadReportPdf(report)"
                                class="btn-action btn-download" :title="$t('report.folder.actions.download')">
                                <v-icon size="20">mdi-file-download-outline</v-icon>
                                <span>{{ $t('report.folder.actions.download') }}</span>
                            </button>
                            <button v-if="authStore.canAssignFolders && authStore.canEditReports"
                                @click.stop="moveReport(report)" class="btn-action btn-move"
                                :title="$t('report.folder.actions.move')">
                                <v-icon size="20">mdi-folder-move-outline</v-icon>
                                <span>{{ $t('report.folder.actions.move') }}</span>
                            </button>
                            <button v-if="authStore.canDeleteReports" @click.stop="confirmDelete(report)"
                                class="btn-action btn-delete" :title="$t('report.folder.actions.delete')">
                                <v-icon size="20">mdi-delete-outline</v-icon>
                                <span>{{ $t('report.folder.actions.delete') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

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

        <v-dialog v-model="showFolderFileActions" max-width="380">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-primary">
                        <v-icon size="24" color="white">mdi-file-pdf-box</v-icon>
                    </div>
                    <h3 class="modern-dialog-title folder-file-dialog-title">{{ selectedFolderFile?.original_name }}
                    </h3>
                </div>
                <div class="folder-action-list">
                    <button v-if="canRenameFolderFiles" type="button" class="folder-action-row"
                        @click="openFolderFileRenameDialog">
                        <v-icon size="21">mdi-rename-outline</v-icon>
                        <span>{{ $t('report.folder.folderFiles.rename') }}</span>
                    </button>
                    <button v-if="canMoveFolderFiles" type="button" class="folder-action-row"
                        @click="openFolderFileMoveDialog">
                        <v-icon size="21">mdi-folder-move-outline</v-icon>
                        <span>{{ $t('report.folder.folderFiles.move') }}</span>
                    </button>
                    <button v-if="canDeleteFolderFile(selectedFolderFile)" type="button"
                        class="folder-action-row folder-action-row--danger" @click="openFolderFileDeleteDialog">
                        <v-icon size="21">mdi-delete-outline</v-icon>
                        <span>{{ $t('report.folder.folderFiles.delete') }}</span>
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <v-dialog v-model="showFolderFileRename" max-width="480">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-primary">
                        <v-icon size="24" color="white">mdi-rename-outline</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ $t('report.folder.folderFiles.renameTitle') }}</h3>
                </div>
                <div class="modern-dialog-body">
                    <v-text-field v-model="folderFileName" variant="outlined" density="comfortable" hide-details
                        class="modern-field" :placeholder="$t('report.folder.folderFiles.renamePlaceholder')" autofocus
                        @keyup.enter="renameSelectedFolderFile" />
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" :disabled="renamingFolderFile"
                        @click="closeFolderFileDialogs">
                        {{ $t('common.cancel') }}
                    </button>
                    <button class="dialog-btn btn-primary" :disabled="renamingFolderFile"
                        @click="renameSelectedFolderFile">
                        <v-progress-circular v-if="renamingFolderFile" indeterminate :size="16" :width="2" />
                        <span v-else>{{ $t('common.save') }}</span>
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <FolderPickerDialog :model-value="showFolderFileMove" :folders="foldersStore.folders"
            :title="$t('report.folder.folderFiles.moveTitle')" :subtitle="selectedFolderFile?.original_name || ''"
            :unselectable-folder-uuids="[folderId]" :loading="movingFolderFile"
            @update:model-value="value => value ? showFolderFileMove = true : closeFolderFileDialogs()"
            @select="folder => moveSelectedFolderFile(folder.uuid)" />

        <v-dialog v-model="showFolderFileDelete" max-width="460">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-danger">
                        <v-icon size="24" color="white">mdi-file-remove-outline</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ $t('report.folder.folderFiles.deleteTitle') }}</h3>
                </div>
                <div class="modern-dialog-body">
                    <p>{{ $t('report.folder.folderFiles.deleteMessage', { name: selectedFolderFile?.original_name }) }}
                    </p>
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" :disabled="deletingFolderFile"
                        @click="closeFolderFileDialogs">
                        {{ $t('common.cancel') }}
                    </button>
                    <button class="dialog-btn btn-danger" :disabled="deletingFolderFile"
                        @click="deleteSelectedFolderFile">
                        <v-progress-circular v-if="deletingFolderFile" indeterminate :size="16" :width="2" />
                        <span v-else>{{ $t('report.folder.folderFiles.delete') }}</span>
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <FolderPickerDialog :model-value="showMoveDialog" :folders="foldersStore.folders"
            :title="$t('report.folder.moveDialog.title')" :subtitle="selectedReportDisplayName"
            :selected-folder-uuid="selectedReportCurrentFolderUuid" allow-clear
            :loading="isMoveDialogLoading || movingReportFolder"
            @update:model-value="value => value ? showMoveDialog = true : closeMoveDialog()"
            @select="folder => setReportFolderAssignment(folder.uuid)" @clear="setReportFolderAssignment(null)" />

        <v-dialog v-model="showFolderDialog" max-width="480">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-primary">
                        <v-icon size="24" color="white">{{ editingSubfolder ? 'mdi-folder-edit-outline' :
                            'mdi-folder-plus-outline' }}</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">
                        {{ editingSubfolder ? $t('report.folder.hierarchy.editTitle') :
                            $t('report.folder.hierarchy.createTitle') }}
                    </h3>
                </div>
                <div class="modern-dialog-body">
                    <v-text-field v-model="subfolderName" variant="outlined" density="comfortable" hide-details
                        class="modern-field" :placeholder="$t('report.folder.hierarchy.name')"
                        @keyup.enter="saveSubfolder" />
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" :disabled="savingSubfolder" @click="closeFolderDialog">
                        {{ $t('report.folder.hierarchy.cancel') }}
                    </button>
                    <button class="dialog-btn btn-primary" :disabled="savingSubfolder" @click="saveSubfolder">
                        <v-progress-circular v-if="savingSubfolder" indeterminate :size="16" :width="2" color="white" />
                        <span v-else>{{ $t('report.folder.hierarchy.save') }}</span>
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <v-dialog v-model="showFolderDeleteDialog" max-width="480">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-danger">
                        <v-icon size="24" color="white">mdi-folder-remove-outline</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ $t('report.folder.hierarchy.deleteTitle') }}</h3>
                </div>
                <div class="modern-dialog-body">
                    <p class="folder-delete-message">
                        {{ $t('report.folder.hierarchy.deleteMessage', { name: folderToDelete?.name }) }}
                    </p>
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" :disabled="deletingFolder"
                        @click="showFolderDeleteDialog = false">
                        {{ $t('report.folder.hierarchy.cancel') }}
                    </button>
                    <button class="dialog-btn btn-danger" :disabled="deletingFolder" @click="deleteSubfolder">
                        <v-progress-circular v-if="deletingFolder" indeterminate :size="16" :width="2" color="white" />
                        <span v-else>{{ $t('report.folder.hierarchy.deleteAction') }}</span>
                    </button>
                </div>
            </v-card>
        </v-dialog>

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
                    <button v-if="folderToMove?.parent_uuid" type="button" class="folder-destination"
                        @click="moveSubfolderTo(null)">
                        <v-icon size="22" color="#26964b">mdi-home-folder-outline</v-icon>
                        <span>{{ $t('report.folder.hierarchy.rootDestination') }}</span>
                        <v-icon size="18" color="#98a2b3">mdi-chevron-right</v-icon>
                    </button>
                    <button v-for="target in availableFolderMoveTargets" :key="target.uuid" type="button"
                        class="folder-destination" @click="moveSubfolderTo(target.uuid)">
                        <v-icon size="22" color="#e6a91e">mdi-folder</v-icon>
                        <span>{{ target.name }}</span>
                        <v-icon size="18" color="#98a2b3">mdi-chevron-right</v-icon>
                    </button>
                    <p v-if="!folderToMove?.parent_uuid && availableFolderMoveTargets.length === 0"
                        class="folder-destination-empty">
                        {{ $t('report.folder.hierarchy.noMoveTargets') }}
                    </p>
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="closeMoveSubfolderDialog">
                        {{ $t('report.folder.hierarchy.cancel') }}
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <!-- Delete Confirmation Dialog -->
        <div v-if="showDeleteDialog" class="dialog-overlay" @click="closeDeleteDialog">
            <div class="dialog dialog-confirm" @click.stop>
                <h2 class="dialog-title">{{ t('report.folder.deleteConfirm.title') }}</h2>
                <p class="dialog-message">
                    {{ getDeleteConfirmMessage() }}
                </p>
                <div class="dialog-actions">
                    <button @click="performDelete" class="btn btn-danger">{{ t('report.folder.actions.delete') }}</button>
                    <button @click="closeDeleteDialog" class="btn btn-secondary">{{ t('report.folder.deleteConfirm.cancel') }}</button>
                </div>
            </div>
        </div>

        <!-- Duplicate Confirmation Dialog -->
        <div v-if="showDuplicateDialog" class="dialog-overlay" @click="closeDuplicateDialog">
            <div class="dialog dialog-confirm" @click.stop>
                <h2 class="dialog-title">{{ t('report.folder.duplicateConfirm.title') }}</h2>
                <p class="dialog-message">
                    {{ t('report.folder.duplicateConfirm.message', { name: reportToDuplicate?.file_name || t('common.untitled') }) }}
                </p>
                <div class="dialog-actions">
                    <button @click="performDuplicate" class="btn btn-primary">{{ t('report.folder.actions.duplicate') }}</button>
                    <button @click="closeDuplicateDialog" class="btn btn-secondary">{{ t('report.folder.deleteConfirm.cancel') }}</button>
                </div>
            </div>
        </div>

        <!-- Share Dialog -->
        <ShareDialog v-if="showShareDialog" :report="selectedReport" :share-url="shareDialogCustomUrl"
            @close="showShareDialog = false; shareDialogCustomUrl = null" />

        <!-- Download to device progress dialog (Slim Sync) -->
        <v-dialog v-model="downloadDialog" persistent max-width="340">
            <div class="download-dialog-card">
                <div class="download-dialog-title">{{ $t('report.download.inProgress') }}</div>
                <div class="download-dialog-subtitle">{{ downloadingReportTitle }}</div>
                <v-progress-linear :indeterminate="downloadProgress.total === 0"
                    :model-value="downloadProgress.total > 0 ? (downloadProgress.current / downloadProgress.total) * 100 : 0"
                    color="primary" height="8" rounded class="download-dialog-bar" />
                <div class="download-dialog-status">
                    <span v-if="downloadProgress.phase === 'issues' && downloadProgress.total > 0">
                        {{ downloadProgress.current }} / {{ downloadProgress.total }}
                    </span>
                </div>
            </div>
        </v-dialog>

    </div>
</template>

<script setup>
import { ref, computed, onMounted, inject, onUnmounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Capacitor } from '@capacitor/core'
import { CalendarDays, FileSpreadsheet, FileUp, FolderPlus, HardDrive } from 'lucide-vue-next'
import { useFoldersStore } from '../stores/folders'
import { useReportStore } from '../stores/report'
import { useResponseReportStore } from '@/stores/responseReport'
import { useWorkLogStore } from '@/stores/workLog'
import { useSupervisionReportStore } from '@/stores/supervisionReport'
import { useMeetingSummaryStore } from '@/stores/meetingSummary'
import { useQuotesStore } from '@/stores/quotes'
import { useAuthStore } from '../stores/auth'
import { useSnackbar } from '@/composables/useSnackbar'
import ShareDialog from '../components/ShareDialog.vue'
import FolderGrid from '@/components/FolderGrid.vue'
import FolderPickerDialog from '@/components/FolderPickerDialog.vue'
import { getApiBaseUrl } from '@/config/baseUrl'
import SearchBox from '../components/SearchBox.vue'
import foldersService from '@/services/FoldersService'
import {
    deleteFolderFile,
    getFolderFileViewUrl,
    listFolderFileCounts,
    listFolderFiles,
    moveFolderFile,
    renameFolderFile,
    uploadFolderFile,
} from '@/services/FolderFilesService'
import { useSyncStatus } from '@/composables/useSyncStatus'
import { openPdf, downloadPdf } from '@/utils/pdfActions'
import { appConfig } from '@/config/env'
import { collectDescendantFolderUuids, getDocumentKey, getFolderMoveTargets } from '@/utils/folderHierarchy'
import { getToken } from '@/utils/tokenStorage'
import { exportReportsToExcel } from '@/services/ReportExcelExportService'
import { quotePdfUrl } from '@/services/QuoteService'

const NO_PDF_FOLDER_ID = 'no-pdf-folder'
const REGULAR_REPORTS_FOLDER_ID = 'regular-reports-folder'
const RESPONSE_REPORTS_FOLDER_ID = 'response-reports-folder'
const WORKLOGS_FOLDER_ID = 'worklogs-folder'
const SUPERVISION_REPORTS_FOLDER_ID = 'supervision-reports-folder'
const MEETING_SUMMARY_FOLDER_ID = 'meeting-summary-folder'
const QUOTES_FOLDER_ID = 'quotes-folder'

const router = useRouter()
const route = useRoute()
const { t } = useI18n()
const foldersStore = useFoldersStore()
const reportStore = useReportStore()
const responseReportStore = useResponseReportStore()
const workLogStore = useWorkLogStore()
const supervisionStore = useSupervisionReportStore()
const meetingSummaryStore = useMeetingSummaryStore()
const quotesStore = useQuotesStore()
const authStore = useAuthStore()
const { showSnackbar } = useSnackbar()
const { syncSingleReport, isSyncing } = useSyncStatus()
const setBackButton = inject('setBackButton')

// Slim sync - on-demand report download
const isNativePlatform = computed(() => Capacitor.isNativePlatform())
const isOnline = computed(() => reportStore.isOnline)
const isProductionEnvironment = computed(() => appConfig?.name === 'production')
const downloadingReports = ref(new Set())
const downloadDialog = ref(false)
const downloadingReportTitle = ref('')
const downloadProgress = ref({ phase: '', current: 0, total: 0 })

const isDownloaded = (report) => {
    // ב-Web כל הדוחות נחשבים זמינים אופליין
    if (!isNativePlatform.value) return true
    return report.is_downloaded === 1 || report.is_downloaded === true
}

const downloadReportToLocal = async (report) => {
    if (!report?.uuid || downloadingReports.value.has(report.uuid)) return

    const next = new Set(downloadingReports.value)
    next.add(report.uuid)
    downloadingReports.value = next

    downloadingReportTitle.value = report.file_name || report.title || ''
    downloadProgress.value = { phase: 'report', current: 0, total: 0 }
    downloadDialog.value = true

    try {
        const result = await reportStore.downloadReport(report.uuid, (phase, current, total) => {
            downloadProgress.value = { phase, current, total }
        })

        if (result.success) {
            report.is_downloaded = 1
            showSnackbar(t('report.download.done'), 'success')
        } else {
            showSnackbar(result.error || t('common.error'), 'error')
        }
    } catch (error) {
        console.error('Error downloading report to device:', error)
        showSnackbar(t('common.error'), 'error')
    } finally {
        downloadDialog.value = false
        const after = new Set(downloadingReports.value)
        after.delete(report.uuid)
        downloadingReports.value = after
    }
}



// State
const showMoveDialog = ref(false)
const selectedReportCurrentFolderUuid = ref(null)
const isMoveDialogLoading = ref(false)
const movingReportFolder = ref(false)
const showDeleteDialog = ref(false)
const showDuplicateDialog = ref(false)
const showShareDialog = ref(false)
const shareDialogCustomUrl = ref(null)
const selectedReport = ref(null)
const reportToDelete = ref(null)
const reportToDuplicate = ref(null)
const currentFolder = ref(null)
const folderReportUuids = ref([]) // מפתחות type:uuid במודל הארגוני, UUIDs ב-legacy
const isUnassignedFolder = ref(false) // האם זו תיקיית "ללא תיקייה"
const isFolderTransitioning = ref(false)
const expandedReports = ref(new Set()) // Set של report IDs שמורחבים
const showFolderDialog = ref(false)
const showFolderDeleteDialog = ref(false)
const subfolderName = ref('')
const editingSubfolder = ref(null)
const folderToDelete = ref(null)
const savingSubfolder = ref(false)
const deletingFolder = ref(false)
const showFolderMoveDialog = ref(false)
const folderToMove = ref(null)
const folderFiles = ref([])
const folderPdfInput = ref(null)
const folderPdfTarget = ref(null)
const uploadingFolderPdf = ref(false)
const selectedFolderFile = ref(null)
const showFolderFileActions = ref(false)
const showFolderFileRename = ref(false)
const showFolderFileMove = ref(false)
const showFolderFileDelete = ref(false)
const folderFileName = ref('')
const renamingFolderFile = ref(false)
const movingFolderFile = ref(false)
const deletingFolderFile = ref(false)
const folderFileCounts = ref({})
const viewFileDragActive = ref(false)
const suppressedFolderFileUuid = ref(null)
const folderFileLongPressStart = ref(null)
const showExcelExportDialog = ref(false)
const excelExportTarget = ref(null)
const exportingExcel = ref(false)
const reportSort = ref('updated')
const submittedSearchQuery = ref('')
let folderFileLongPressTimer = null
const isNoPdfFolder = computed(() => folderId.value === NO_PDF_FOLDER_ID)
const isRegularReportsFolder = computed(() => folderId.value === REGULAR_REPORTS_FOLDER_ID)
const isResponseReportsFolder = computed(() => folderId.value === RESPONSE_REPORTS_FOLDER_ID)
const isWorklogsFolder = computed(() => folderId.value === WORKLOGS_FOLDER_ID)
const isSupervisionReportsFolder = computed(() => folderId.value === SUPERVISION_REPORTS_FOLDER_ID)
const isMeetingSummaryFolder = computed(() => folderId.value === MEETING_SUMMARY_FOLDER_ID)
const isQuotesFolder = computed(() => folderId.value === QUOTES_FOLDER_ID)
const isTypeVirtualFolder = computed(() =>
    isRegularReportsFolder.value || isResponseReportsFolder.value ||
    isWorklogsFolder.value || isSupervisionReportsFolder.value || isMeetingSummaryFolder.value ||
    isQuotesFolder.value
)

const SYSTEM_FOLDER_INDICATORS = {
    [REGULAR_REPORTS_FOLDER_ID]: { emoji: '📋', className: 'folder-heading-icon--check' },
    [RESPONSE_REPORTS_FOLDER_ID]: { emoji: '💬', className: 'folder-heading-icon--response' },
    [WORKLOGS_FOLDER_ID]: { emoji: '📄', className: 'folder-heading-icon--worklog' },
    [SUPERVISION_REPORTS_FOLDER_ID]: { emoji: '🔍', className: 'folder-heading-icon--supervision' },
    [MEETING_SUMMARY_FOLDER_ID]: { emoji: '📝', className: 'folder-heading-icon--meeting' },
    [QUOTES_FOLDER_ID]: { emoji: '🧾', className: 'folder-heading-icon--quote' },
    [NO_PDF_FOLDER_ID]: { emoji: '⏳', className: 'folder-heading-icon--pending' },
}

const FOLDER_MDI_ICONS = {
    folder: 'mdi-folder-open-outline',
    building: 'mdi-office-building',
    home: 'mdi-home',
}

const folderHeaderIndicator = computed(() => {
    if (SYSTEM_FOLDER_INDICATORS[folderId.value]) {
        return SYSTEM_FOLDER_INDICATORS[folderId.value]
    }
    if (currentFolder.value?.is_default === 1) {
        return { emoji: '📁', className: 'folder-heading-icon--all' }
    }
    return { mdi: FOLDER_MDI_ICONS[currentFolder.value?.icon] || FOLDER_MDI_ICONS.folder, className: '' }
})

const childFolders = computed(() => {
    if (isFolderTransitioning.value || isTypeVirtualFolder.value || isNoPdfFolder.value || currentFolder.value?.is_default === 1) return []
    return foldersStore.getChildFolders(folderId.value)
})

const folderBreadcrumbs = computed(() =>
    isTypeVirtualFolder.value || isNoPdfFolder.value || !currentFolder.value?.uuid
        ? []
        : foldersStore.getBreadcrumbs(currentFolder.value.uuid)
)

const canCreateSubfolder = computed(() =>
    authStore.canManageFolders &&
    !isTypeVirtualFolder.value &&
    !isNoPdfFolder.value &&
    foldersStore.canCreateSubfolder(currentFolder.value?.uuid)
)
const canUploadFolderFiles = computed(() =>
    isOnline.value && authStore.canCreateReports && authStore.canAssignFolders &&
    !isTypeVirtualFolder.value && !isNoPdfFolder.value &&
    !!currentFolder.value?.uuid && currentFolder.value.is_default !== 1
)
const canMoveFolderFiles = computed(() =>
    isOnline.value && authStore.canEditReports && authStore.canAssignFolders
)
const canRenameFolderFiles = computed(() => isOnline.value && authStore.canEditReports)
const getFolderContentCount = (targetFolderUuid) => {
    const descendantUuids = collectDescendantFolderUuids(targetFolderUuid, foldersStore.folders)
    const pdfCount = descendantUuids.reduce(
        (total, uuid) => total + Number(folderFileCounts.value[uuid] || 0),
        0,
    )
    return foldersStore.getFolderReportCount(targetFolderUuid) + pdfCount
}

const availableFolderMoveTargets = computed(() => {
    if (!folderToMove.value) return []
    return getFolderMoveTargets(folderToMove.value.uuid, foldersStore.folders)
        .filter(folder => folder.uuid !== folderToMove.value.parent_uuid)
})

// Computed - דוחות התיקייה מחושבים מה-Store לפי UUIDs
const folderReports = computed(() => {
    // תיקיית ברירת מחדל - כל הדוחות הרגילים
    if (currentFolder.value?.is_default === 1) {
        return reportStore.reports
    }
    // תיקייה רגילה - לפי UUIDs שחזרו מה-Service
    return reportStore.reports.filter(r => isDocumentInCurrentFolder(r, 'regular'))
})

const folderReportUuidSet = computed(() => new Set(folderReportUuids.value))
const isDocumentInCurrentFolder = (report, documentType) =>
    folderReportUuidSet.value.has(getDocumentKey(report.uuid, documentType)) ||
    folderReportUuidSet.value.has(report.uuid)

// Computed
const folderId = computed(() => route.params.folderId)

const folder = computed(() => {
    return currentFolder.value
})

const folderName = computed(() => {
    return folder.value?.name || t('common.folder')
})

const reportsInFolder = computed(() => {
    // Filter out deleted reports (soft deleted)
    return folderReports.value.filter(report => !report.deleted_at)
})

// דוחות תגובה השייכים לתיקייה זו
const responseReportsInFolder = computed(() => {
    if (isNoPdfFolder.value) return []

    // תיקיית ברירת מחדל - כל דוחות התגובה
    if (currentFolder.value?.is_default === 1) {
        return responseReportStore.reports.filter(r => !r.deleted_at)
    }

    return responseReportStore.reports.filter(r => isDocumentInCurrentFolder(r, 'response') && !r.deleted_at)
})

// יומני עבודה השייכים לתיקייה זו
const workLogsInFolder = computed(() => {
    if (isNoPdfFolder.value) return []
    if (currentFolder.value?.is_default === 1) {
        return workLogStore.workLogs.filter(r => !r.deleted_at)
    }
    return workLogStore.workLogs.filter(r => isDocumentInCurrentFolder(r, 'worklog') && !r.deleted_at)
})

// דוחות פיקוח השייכים לתיקייה זו
const supervisionReportsInFolder = computed(() => {
    if (isNoPdfFolder.value) return []
    if (currentFolder.value?.is_default === 1) {
        return supervisionStore.reports.filter(r => !r.deleted_at)
    }
    return supervisionStore.reports.filter(r => isDocumentInCurrentFolder(r, 'supervision') && !r.deleted_at)
})

// סיכומי פגישה השייכים לתיקייה זו
const meetingSummariesInFolder = computed(() => {
    if (isNoPdfFolder.value) return []
    if (currentFolder.value?.is_default === 1) {
        return meetingSummaryStore.reports.filter(r => !r.deleted_at)
    }
    return meetingSummaryStore.reports.filter(r => isDocumentInCurrentFolder(r, 'meeting') && !r.deleted_at)
})

// הצעות מחיר השייכות לתיקייה זו
const quotesInFolder = computed(() => {
    if (isNoPdfFolder.value) return []
    if (currentFolder.value?.is_default === 1) {
        return quotesStore.quotes.filter(r => !r.deleted_at)
    }
    return quotesStore.quotes.filter(r => isDocumentInCurrentFolder(r, 'quote') && !r.deleted_at)
})

const reportSortOptions = computed(() => [
    { title: t('report.folder.sort.updated'), value: 'updated' },
    { title: t('report.folder.sort.created'), value: 'created' },
    { title: t('report.folder.sort.name'), value: 'name' },
])

const getReportName = (report) =>
    report.file_name || report.title || report.project_name || ''

const getReportTimestamp = (report, field) => {
    const timestamp = Date.parse(report[field] || '')
    return Number.isNaN(timestamp) ? 0 : timestamp
}

const compareReports = (firstReport, secondReport) => {
    if (reportSort.value === 'name') {
        return getReportName(firstReport).localeCompare(getReportName(secondReport), 'he', {
            sensitivity: 'base',
            numeric: true,
        })
    }

    const field = reportSort.value === 'created' ? 'created_at' : 'updated_at'
    const firstTimestamp = getReportTimestamp(firstReport, field) || getReportTimestamp(firstReport, 'created_at')
    const secondTimestamp = getReportTimestamp(secondReport, field) || getReportTimestamp(secondReport, 'created_at')
    return secondTimestamp - firstTimestamp
}

// רשימה משולבת של כל הדוחות (רגילים + תגובה + יומן עבודה + פיקוח) - לתיקיות כלליות
const allReportsInFolder = computed(() => {
    if (isRegularReportsFolder.value) {
        return reportStore.reports.filter(r => !r.deleted_at)
            .map(r => ({ ...r, reportType: 'regular' }))
            .sort(compareReports)
    }
    if (isResponseReportsFolder.value) {
        return responseReportStore.reports.filter(r => !r.deleted_at)
            .map(r => ({ ...r, reportType: 'response' }))
            .sort(compareReports)
    }
    if (isWorklogsFolder.value) {
        return workLogStore.workLogs.filter(r => !r.deleted_at)
            .map(r => ({ ...r, reportType: 'worklog' }))
            .sort(compareReports)
    }
    if (isSupervisionReportsFolder.value) {
        return supervisionStore.reports.filter(r => !r.deleted_at)
            .map(r => ({ ...r, reportType: 'supervision' }))
            .sort(compareReports)
    }
    if (isMeetingSummaryFolder.value) {
        return meetingSummaryStore.reports.filter(r => !r.deleted_at)
            .map(r => ({ ...r, reportType: 'meeting' }))
            .sort(compareReports)
    }
    if (isQuotesFolder.value) {
        return quotesStore.quotes.filter(r => !r.deleted_at)
            .map(r => ({ ...r, reportType: 'quote' }))
            .sort(compareReports)
    }

    const regular = reportsInFolder.value.map(r => ({ ...r, reportType: 'regular' }))
    const response = responseReportsInFolder.value.map(r => ({ ...r, reportType: 'response' }))
    const worklogs = workLogsInFolder.value.map(r => ({ ...r, reportType: 'worklog' }))
    const supervision = supervisionReportsInFolder.value.map(r => ({ ...r, reportType: 'supervision' }))
    const meeting = meetingSummariesInFolder.value.map(r => ({ ...r, reportType: 'meeting' }))
    const quotes = quotesInFolder.value.map(r => ({ ...r, reportType: 'quote' }))

    return [...regular, ...response, ...worklogs, ...supervision, ...meeting, ...quotes]
        .sort(compareReports)
})

const displayedReports = computed(() => {
    if (!submittedSearchQuery.value) return allReportsInFolder.value

    const query = submittedSearchQuery.value.toLocaleLowerCase()
    return allReportsInFolder.value.filter(report => {
        const searchTarget = report.file_name || report.project_name || report.title || ''
        return searchTarget.toLocaleLowerCase().includes(query)
    })
})

const applyReportSearch = (query) => {
    submittedSearchQuery.value = query
    expandedReports.value = new Set()
}

const exportableRegularReports = computed(() =>
    allReportsInFolder.value.filter(report => report.reportType === 'regular' && !report.deleted_at)
)
const canExportFolderExcel = computed(() => isOnline.value && exportableRegularReports.value.length > 0)
const getExportableReportsForFolder = (targetFolderUuid) => {
    const reportsByUuid = new Map()
    for (const folderUuid of collectDescendantFolderUuids(targetFolderUuid, foldersStore.folders)) {
        for (const report of foldersStore.getReportsByFolderId(folderUuid, reportStore.reports)) {
            if (!report.deleted_at) reportsByUuid.set(report.uuid, report)
        }
    }
    return [...reportsByUuid.values()]
}
const canExportFolderFromActions = (targetFolder) =>
    isOnline.value && getExportableReportsForFolder(targetFolder?.uuid).length > 0
const excelExportReportCount = computed(() => excelExportTarget.value?.reports.length || 0)
const excelExportReadyText = computed(() =>
    excelExportReportCount.value === 1
        ? t('report.folder.excelExport.readySingle')
        : t('report.folder.excelExport.ready', { count: excelExportReportCount.value })
)

const openFolderExcelExport = () => {
    if (!canExportFolderExcel.value) return
    excelExportTarget.value = {
        reports: exportableRegularReports.value,
        label: folderName.value,
        fileName: `${folderName.value}_${t('report.folder.excelExport.fileSuffix')}`,
    }
    showExcelExportDialog.value = true
}

const openFolderActionExcelExport = (targetFolder) => {
    const reports = getExportableReportsForFolder(targetFolder?.uuid)
    if (!isOnline.value || reports.length === 0) return
    excelExportTarget.value = {
        reports,
        label: targetFolder.name,
        fileName: `${targetFolder.name}_${t('report.folder.excelExport.fileSuffix')}`,
    }
    showExcelExportDialog.value = true
}

const openReportExcelExport = (report) => {
    if (!isOnline.value || !report?.uuid) return
    const label = report.file_name || report.title || t('report.folder.noTitle')
    excelExportTarget.value = { reports: [report], label, fileName: label }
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

const selectedReportDisplayName = computed(() => {
    const r = selectedReport.value
    if (!r) return ''
    return r.file_name || r.title || r.project_name || t('report.folder.noTitle')
})

const isReportWithoutPdf = (report) => {
    if (!report || report.deleted_at) return false
    // רק דוחות עם סטטוס draft צריכים להיות ב"ממתינים לביצוע"
    return report.status === 'draft'
}

// Methods
const toggleReport = (reportId) => {
    if (expandedReports.value.has(reportId)) {
        // אם הדוח כבר פתוח, נסגור אותו
        expandedReports.value.delete(reportId)
    } else {
        // אם הדוח סגור, נסגור את כל האחרים ונפתח רק אותו
        expandedReports.value.clear()
        expandedReports.value.add(reportId)
    }
    // Force reactivity update
    expandedReports.value = new Set(expandedReports.value)
}

const isReportExpanded = (reportId) => {
    return expandedReports.value.has(reportId)
}

const clearVisibleFolderContent = (targetFolderUuid = null) => {
    isFolderTransitioning.value = true
    const targetFolder = targetFolderUuid
        ? foldersStore.getFolderById(targetFolderUuid)
        : null
    if (targetFolder) currentFolder.value = targetFolder
    folderReportUuids.value = []
    isUnassignedFolder.value = false
    expandedReports.value = new Set()
}

const navigateToFolder = (targetFolderUuid) => {
    clearVisibleFolderContent(targetFolderUuid)
    router.push({ name: 'FolderView', params: { folderId: targetFolderUuid } })
}

const goBack = () => {
    if (currentFolder.value?.parent_uuid) {
        navigateToFolder(currentFolder.value.parent_uuid)
        return
    }
    router.push({ name: 'MyReports' })
}

const openSubfolder = navigateToFolder

const openFolderPdfPicker = (folder = currentFolder.value) => {
    if (!canUploadFolderFiles.value || uploadingFolderPdf.value) return
    folderPdfTarget.value = folder
    folderPdfInput.value?.click()
}

const uploadSelectedFolderPdf = async (event) => {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file || !folderPdfTarget.value || uploadingFolderPdf.value) return
    uploadingFolderPdf.value = true
    try {
        await uploadFolderFile(folderPdfTarget.value.uuid, file)
        await loadFolderFileCounts()
        if (folderPdfTarget.value.uuid === folderId.value) await loadFolderFiles(folderId.value)
        showSnackbar(t('report.folder.folderFiles.uploadSuccess'), 'success')
    } catch (error) {
        const key = error.message === 'invalid_size' ? 'sizeError'
            : error.message === 'invalid_type' ? 'typeError'
                : 'uploadError'
        showSnackbar(t(`report.folder.folderFiles.${key}`), 'error')
    } finally {
        uploadingFolderPdf.value = false
        folderPdfTarget.value = null
    }
}

const uploadPdfToFolder = async (file, folder) => {
    if (!file || !folder || !canUploadFolderFiles.value || uploadingFolderPdf.value) return
    folderPdfTarget.value = folder
    const syntheticEvent = { target: { files: [file], value: '' } }
    await uploadSelectedFolderPdf(syntheticEvent)
}

const uploadDroppedPdfToFolder = ({ folder, file }) => uploadPdfToFolder(file, folder)

const hasDraggedFiles = (event) =>
    canUploadFolderFiles.value && Array.from(event.dataTransfer?.types || []).includes('Files')

const onViewFileDragEnter = (event) => {
    if (!hasDraggedFiles(event)) return
    event.preventDefault()
    viewFileDragActive.value = true
}

const onViewFileDragOver = (event) => {
    if (!hasDraggedFiles(event)) return
    event.preventDefault()
    event.dataTransfer.dropEffect = 'copy'
    viewFileDragActive.value = true
}

const onViewFileDragLeave = (event) => {
    if (event.currentTarget.contains(event.relatedTarget)) return
    viewFileDragActive.value = false
}

const onViewFileDrop = (event) => {
    if (!hasDraggedFiles(event)) return
    event.preventDefault()
    viewFileDragActive.value = false
    const file = event.dataTransfer?.files?.[0]
    if (file) uploadPdfToFolder(file, currentFolder.value)
}

const loadFolderFiles = async (targetFolderUuid, loadSequence = null) => {
    folderFiles.value = []
    if (!isOnline.value || currentFolder.value?.is_default === 1) return
    try {
        const files = await listFolderFiles(targetFolderUuid)
        if (loadSequence !== null && loadSequence !== routeLoadSequence) return
        folderFiles.value = files || []
    } catch (error) {
        console.warn('Could not load folder PDFs:', error)
    }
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

const canDeleteFolderFile = (file) => !!file && isOnline.value && (
    Number(file.created_by) === Number(authStore.user?.id) || authStore.canDeleteReports
)

const clearFolderFileLongPress = () => {
    if (folderFileLongPressTimer) window.clearTimeout(folderFileLongPressTimer)
    folderFileLongPressTimer = null
    folderFileLongPressStart.value = null
}

const startFolderFileLongPress = (event, file) => {
    if (event.pointerType !== 'touch' || (
        !canRenameFolderFiles.value && !canMoveFolderFiles.value && !canDeleteFolderFile(file)
    )) return
    clearFolderFileLongPress()
    folderFileLongPressStart.value = { x: event.clientX, y: event.clientY }
    folderFileLongPressTimer = window.setTimeout(() => {
        suppressedFolderFileUuid.value = file.uuid
        openFolderFileActions(file)
        navigator.vibrate?.(18)
        clearFolderFileLongPress()
    }, 520)
}

const trackFolderFileLongPress = (event) => {
    if (!folderFileLongPressStart.value) return
    if (Math.hypot(
        event.clientX - folderFileLongPressStart.value.x,
        event.clientY - folderFileLongPressStart.value.y,
    ) > 9) clearFolderFileLongPress()
}

const cancelFolderFileLongPress = () => clearFolderFileLongPress()

const openFolderFileActions = (file) => {
    if (!canRenameFolderFiles.value && !canMoveFolderFiles.value && !canDeleteFolderFile(file)) return
    selectedFolderFile.value = file
    showFolderFileActions.value = true
}

const openFolderPdf = async (file) => {
    if (suppressedFolderFileUuid.value === file.uuid) {
        suppressedFolderFileUuid.value = null
        return
    }
    try {
        await openPdf(await getFolderFileViewUrl(file.uuid))
    } catch (error) {
        console.error('Could not open folder PDF:', error)
        showSnackbar(t('report.folder.folderFiles.viewError'), 'error')
    }
}

const openFolderFileMoveDialog = () => {
    showFolderFileActions.value = false
    showFolderFileMove.value = true
}

const openFolderFileRenameDialog = () => {
    folderFileName.value = selectedFolderFile.value?.original_name || ''
    showFolderFileActions.value = false
    showFolderFileRename.value = true
}

const openFolderFileDeleteDialog = () => {
    showFolderFileActions.value = false
    showFolderFileDelete.value = true
}

const closeFolderFileDialogs = () => {
    showFolderFileActions.value = false
    showFolderFileRename.value = false
    showFolderFileMove.value = false
    showFolderFileDelete.value = false
    folderFileName.value = ''
    selectedFolderFile.value = null
}

const renameSelectedFolderFile = async () => {
    const name = folderFileName.value.trim()
    if (!name) {
        showSnackbar(t('report.folder.folderFiles.nameRequired'), 'error')
        return
    }
    if (!selectedFolderFile.value || !canRenameFolderFiles.value || renamingFolderFile.value) return

    renamingFolderFile.value = true
    try {
        await renameFolderFile(selectedFolderFile.value.uuid, name)
        closeFolderFileDialogs()
        await loadFolderFiles(folderId.value)
        showSnackbar(t('report.folder.folderFiles.renameSuccess'), 'success')
    } catch (error) {
        showSnackbar(t('report.folder.folderFiles.renameError'), 'error')
    } finally {
        renamingFolderFile.value = false
    }
}

const moveSelectedFolderFile = async (targetFolderUuid) => {
    if (!selectedFolderFile.value || !canMoveFolderFiles.value || movingFolderFile.value) return
    movingFolderFile.value = true
    try {
        await moveFolderFile(selectedFolderFile.value.uuid, targetFolderUuid)
        closeFolderFileDialogs()
        await Promise.all([loadFolderFiles(folderId.value), loadFolderFileCounts()])
        showSnackbar(t('report.folder.folderFiles.moveSuccess'), 'success')
    } catch (error) {
        showSnackbar(t('report.folder.folderFiles.moveError'), 'error')
    } finally {
        movingFolderFile.value = false
    }
}

const deleteSelectedFolderFile = async () => {
    if (!selectedFolderFile.value || !canDeleteFolderFile(selectedFolderFile.value)) return
    deletingFolderFile.value = true
    try {
        await deleteFolderFile(selectedFolderFile.value.uuid)
        closeFolderFileDialogs()
        await Promise.all([loadFolderFiles(folderId.value), loadFolderFileCounts()])
        showSnackbar(t('report.folder.folderFiles.deleteSuccess'), 'success')
    } catch (error) {
        showSnackbar(t('report.folder.folderFiles.deleteError'), 'error')
    } finally {
        deletingFolderFile.value = false
    }
}

const formatFileSize = (bytes) => `${(Number(bytes) / (1024 * 1024)).toFixed(1)} MB`

const reorderChildFolders = async (orderedFolders) => {
    if (!authStore.canManageFolders) return
    try {
        await foldersStore.reorderFolders(folderId.value, orderedFolders.map(folder => folder.uuid))
        await loadFolderData()
    } catch (error) {
        console.error('Could not reorder folders:', error)
        showSnackbar(t('report.folder.hierarchy.reorderError'), 'error')
    }
}

const openMoveSubfolderDialog = (folder) => {
    if (!authStore.canManageFolders) return
    folderToMove.value = folder
    showFolderMoveDialog.value = true
}

const closeMoveSubfolderDialog = () => {
    showFolderMoveDialog.value = false
    folderToMove.value = null
}

const moveSubfolderTo = async (targetParentUuid) => {
    if (!authStore.canManageFolders) return
    if (!folderToMove.value) return
    try {
        await foldersStore.moveFolder(folderToMove.value.uuid, targetParentUuid)
        closeMoveSubfolderDialog()
        await loadFolderData()
    } catch (error) {
        console.error('Could not move folder:', error)
        showSnackbar(t('report.folder.hierarchy.moveError'), 'error')
    }
}

const openCreateSubfolderDialog = () => {
    if (!authStore.canManageFolders) return
    editingSubfolder.value = null
    subfolderName.value = ''
    showFolderDialog.value = true
}

const openEditSubfolderDialog = (folderToEdit) => {
    if (!authStore.canManageFolders) return
    editingSubfolder.value = folderToEdit
    subfolderName.value = folderToEdit.name
    showFolderDialog.value = true
}

const updateSubfolderIcon = async (folderToUpdate, icon) => {
    if (!authStore.canManageFolders) return
    try {
        await foldersStore.updateFolderIcon(folderToUpdate.uuid, icon)
        await loadFolderData()
    } catch (error) {
        console.error('Could not update folder icon:', error)
        showSnackbar(t('report.folder.hierarchy.iconError'), 'error')
    }
}

const closeFolderDialog = () => {
    if (savingSubfolder.value) return
    showFolderDialog.value = false
    editingSubfolder.value = null
    subfolderName.value = ''
}

const saveSubfolder = async () => {
    if (!authStore.canManageFolders) return
    const name = subfolderName.value.trim()
    if (!name) {
        showSnackbar(t('report.folder.hierarchy.nameRequired'), 'warning')
        return
    }

    savingSubfolder.value = true
    try {
        if (editingSubfolder.value) {
            await foldersStore.updateFolder(editingSubfolder.value.uuid, name)
        } else {
            await foldersStore.createFolder(name, folderId.value)
        }
        closeFolderDialog()
        await loadFolderData()
    } catch (error) {
        console.error('Could not save subfolder:', error)
        showSnackbar(t('report.folder.hierarchy.saveError'), 'error')
    } finally {
        savingSubfolder.value = false
        showFolderDialog.value = false
    }
}

const confirmDeleteSubfolder = (folder) => {
    if (!authStore.canManageFolders) return
    folderToDelete.value = folder
    showFolderDeleteDialog.value = true
}

const deleteSubfolder = async () => {
    if (!authStore.canManageFolders) return
    if (!folderToDelete.value || deletingFolder.value) return
    deletingFolder.value = true
    try {
        await foldersStore.deleteFolder(folderToDelete.value.uuid)
        await loadFolderData()
        showFolderDeleteDialog.value = false
        folderToDelete.value = null
    } catch (error) {
        console.error('Could not delete subfolder:', error)
        showSnackbar(t('report.folder.hierarchy.deleteError'), 'error')
    } finally {
        deletingFolder.value = false
    }
}

const viewReport = (report) => {
    const reportId = report?.uuid || report?.id
    if (!reportId) return
    // ניווט לפי סוג הדוח
    if (report.reportType === 'response') {
        router.push(`/response-report/${reportId}/claims`)
    } else if (report.reportType === 'worklog') {
        router.push(`/work-log/${reportId}/edit`)
    } else if (report.reportType === 'quote') {
        router.push(`/quotes/${reportId}/document`)
    } else {
        router.push({ name: 'ReportManagement', params: { reportId } })
    }
}

const editReport = (report) => {
    // Slim sync: דוח שלא הורד למכשיר אינו זמין לעריכה במצב אופליין
    if (isNativePlatform.value && !isOnline.value && !isDownloaded(report)) {
        showSnackbar(t('report.download.notAvailableOffline'), 'warning')
        return
    }
    // שמירת הדוח ב-store כדי שלא נצטרך לטעון אותו שוב
    reportStore.setCurrentReport(report)
    // שמירת התיקייה האחרונה ב-store
    reportStore.setLastFolderId(folderId.value)
    // תמיד משתמשים ב-UUID לניווט - עובד גם online וגם offline
    router.push({ name: 'ReportManagement', params: { reportId: report.uuid } })
}

const shareReport = (report) => {
    if (!report.current_user_pdf_share_url) return
    selectedReport.value = report
    shareDialogCustomUrl.value = report.current_user_pdf_share_url
    showShareDialog.value = true
}

const downloadReport = async (report) => {
    try {
        // TODO: Implement PDF download
        console.log('Downloading report:', report.id)
        alert(t('report.folder.download.comingSoon'))
    } catch (error) {
        console.error('Error downloading report:', error)
        alert(t('report.folder.download.comingSoon'))
    }
}

const hasGeneratedPdf = (report) => {
    if (report?.reportType === 'regular') {
        return report?.has_current_user_pdf === true || report?.has_current_user_pdf === 1
    }
    // A quote keeps its own PDF: it exists as soon as the user produced it once.
    if (report?.reportType === 'quote') {
        return report?.has_pdf === true || report?.has_pdf === 1
    }
    return report?.status === 'completed'
}

const pdfViewUrl = async (report) => {
    const base = getApiBaseUrl()
    const u = report.uuid
    switch (report.reportType) {
        case 'worklog': return `${base}/work-logs/view/${u}`
        case 'supervision': return `${base}/supervision-reports/view/${u}`
        case 'meeting': return `${base}/meeting-summaries/view/${u}`
        case 'response': return `${base}/response-reports/view/${u}`
        case 'quote': return quotePdfUrl(u)
        default: {
            const token = await getToken()
            return `${base}/pdf/mine/${u}?token=${encodeURIComponent(token || '')}`
        }
    }
}

const pdfFileName = (report) =>
    report.file_name || report.project_name || report.title || 'report'

const viewReportPdf = async (report) => {
    try {
        await openPdf(await pdfViewUrl(report))
    } catch (e) {
        console.error('viewReportPdf error:', e)
        showSnackbar(t('report.folder.actions.viewError'), 'error')
    }
}

const downloadReportPdf = async (report) => {
    try {
        const result = await downloadPdf(await pdfViewUrl(report), pdfFileName(report))
        if (result?.native) {
            showSnackbar(t('report.folder.actions.downloadedNative'), 'success')
        }
    } catch (e) {
        console.error('downloadReportPdf error:', e)
        showSnackbar(t('report.folder.actions.downloadError'), 'error')
    }
}

const moveReport = async (report) => {
    if (!authStore.canAssignFolders || !authStore.canEditReports) return
    selectedReport.value = report
    isMoveDialogLoading.value = true
    showMoveDialog.value = true
    try {
        await foldersStore.loadFolders(getCurrentUserId())
    } catch (e) {
        console.warn('Could not reload folders:', e)
    }
    await loadReportFolderAssignment(report)
    isMoveDialogLoading.value = false
}

const loadReportFolderAssignment = async (report) => {
    if (!report) {
        selectedReportCurrentFolderUuid.value = null
        return
    }
    selectedReportCurrentFolderUuid.value = foldersStore.getReportFolderId(
        report.uuid,
        report.reportType || 'regular',
    )
}

const setReportFolderAssignment = async (targetFolderUuid) => {
    if (!authStore.canAssignFolders || !authStore.canEditReports) return
    if (!selectedReport.value?.uuid || movingReportFolder.value) return

    const report = selectedReport.value
    const previousFolderUuid = selectedReportCurrentFolderUuid.value
    if (previousFolderUuid === targetFolderUuid) {
        closeMoveDialog()
        return
    }
    const previousFolderReportUuids = folderReportUuids.value
    const documentType = report.reportType || 'regular'
    const documentKey = getDocumentKey(report.uuid, documentType)

    // עדכון אופטימיסטי מיידי
    movingReportFolder.value = true
    selectedReportCurrentFolderUuid.value = targetFolderUuid
    if (currentFolder.value?.is_default !== 1) {
        if (previousFolderUuid === folderId.value && targetFolderUuid !== folderId.value) {
            folderReportUuids.value = folderReportUuids.value.filter(
                key => key !== documentKey && key !== report.uuid,
            )
        } else if (
            targetFolderUuid === folderId.value &&
            !folderReportUuids.value.includes(documentKey)
        ) {
            folderReportUuids.value = [...folderReportUuids.value, documentKey]
        }
    }

    try {
        await foldersStore.moveReport(
            report.uuid,
            targetFolderUuid,
            documentType,
        )
        await loadFolderData()
        closeMoveDialog()
    } catch (error) {
        console.error('❌ setReportFolderAssignment error:', error)
        // ביטול עדכון אופטימיסטי במקרה של כשל
        selectedReportCurrentFolderUuid.value = previousFolderUuid
        folderReportUuids.value = previousFolderReportUuids
        showSnackbar(t('report.folder.moveDialog.error'), 'error')
    } finally {
        movingReportFolder.value = false
    }
}

const duplicateReport = (report) => {
    reportToDuplicate.value = report
    showDuplicateDialog.value = true
}

const duplicateWorkLog = async (workLog) => {
    try {
        const response = await workLogStore.duplicateWorkLog(workLog.uuid)
        if (response.status) {
            await loadFolderData()
        } else {
            alert(t('workLog.duplicateError'))
        }
    } catch (error) {
        console.error('Error duplicating work log:', error)
        alert(t('workLog.duplicateError'))
    }
}

const shareWorkLog = (workLog) => {
    selectedReport.value = { title: workLog.project_name || t('report.folder.typeLabels.worklog'), uuid: workLog.uuid }
    shareDialogCustomUrl.value = `${getApiBaseUrl()}/work-logs/view/${workLog.uuid}`
    showShareDialog.value = true
}

const closeDuplicateDialog = () => {
    showDuplicateDialog.value = false
    reportToDuplicate.value = null
}

const performDuplicate = async () => {
    try {
        if (!reportToDuplicate.value) return

        const response = await reportStore.duplicateReport(reportToDuplicate.value.uuid)

        if (response.status) {
            // הצלחה - רענון התיקייה
            await loadFolderData()
        } else {
            alert(t('report.folder.duplicateConfirm.error'))
        }
    } catch (error) {
        console.error('Error duplicating report:', error)
        alert(t('report.folder.duplicateConfirm.error'))
    } finally {
        closeDuplicateDialog()
    }
}

const getCurrentUserId = () => {
    // קבלת ID משתמש מ-authStore (עובד גם ב-Web וגם ב-Capacitor)
    return authStore.user?.id || 'demo-user'
}

const loadFolderData = async (
    targetFolderId = folderId.value,
    loadSequence = null,
    folderAssetsAlreadyLoading = false,
) => {
    try {
        // תיקייה וירטואלית: דוחות ללא PDF
        if (isNoPdfFolder.value) {
            currentFolder.value = { uuid: NO_PDF_FOLDER_ID, name: t('report.myReports.noPdfFolder') }
            folderReportUuids.value = reportStore.reports
                .filter(isReportWithoutPdf)
                .map(r => r.uuid)
            isUnassignedFolder.value = false
            return
        }

        // תיקיות וירטואליות לפי סוג דוח
        if (isTypeVirtualFolder.value) {
            const nameMap = {
                [REGULAR_REPORTS_FOLDER_ID]: t('report.folder.virtualFolders.regular'),
                [RESPONSE_REPORTS_FOLDER_ID]: t('common.responseReports'),
                [WORKLOGS_FOLDER_ID]: t('common.workLogs'),
                [SUPERVISION_REPORTS_FOLDER_ID]: t('report.folder.virtualFolders.supervision'),
                [MEETING_SUMMARY_FOLDER_ID]: t('report.folder.virtualFolders.meeting'),
                [QUOTES_FOLDER_ID]: t('report.folder.virtualFolders.quote'),
            }
            currentFolder.value = { uuid: folderId.value, name: nameMap[folderId.value] || t('common.folder') }
            folderReportUuids.value = []
            isUnassignedFolder.value = false
            return
        }

        const targetFolder = foldersStore.getFolderById(targetFolderId)

        if (!targetFolder) {
            console.warn('Folder not found:', targetFolderId)
            router.push({ name: 'MyReports' })
            return
        }

        const reportsResult = await foldersService.getFolderReports(targetFolderId)
        if (
            route.params.folderId !== targetFolderId ||
            (loadSequence !== null && loadSequence !== routeLoadSequence)
        ) return
        currentFolder.value = targetFolder
        folderReportUuids.value = reportsResult.isDefault ? [] : reportsResult.data || []

        // סימון אם זו תיקיית ברירת מחדל (למקרה שצריך ב-UI)
        isUnassignedFolder.value = currentFolder.value.is_default === 1
        if (!folderAssetsAlreadyLoading) {
            await Promise.all([
                loadFolderFiles(targetFolderId, loadSequence),
                loadFolderFileCounts(),
            ])
        }

    } catch (error) {
        console.error('Error loading folder data:', error)
        router.push({ name: 'MyReports' })
    }
}

const confirmDelete = (report) => {
    reportToDelete.value = report
    showDeleteDialog.value = true
}

const performDelete = async () => {
    if (reportToDelete.value) {
        try {
            // זיהוי סוג הדוח ומחיקה בהתאם
            if (reportToDelete.value.reportType === 'response') {
                await responseReportStore.deleteReport(reportToDelete.value.uuid)
                await responseReportStore.listReports()
            } else if (reportToDelete.value.reportType === 'worklog') {
                await workLogStore.deleteWorkLog(reportToDelete.value.uuid)
            } else if (reportToDelete.value.reportType === 'supervision') {
                await supervisionStore.deleteReport(reportToDelete.value.uuid)
            } else if (reportToDelete.value.reportType === 'meeting') {
                await meetingSummaryStore.deleteReport(reportToDelete.value.uuid)
            } else if (reportToDelete.value.reportType === 'quote') {
                await quotesStore.deleteQuote(reportToDelete.value.uuid)
            } else {
                await reportStore.deleteReport(reportToDelete.value.uuid, reportToDelete.value.uuid)
            }
            await foldersStore.removeReportFromFolder(
                reportToDelete.value.uuid,
                reportToDelete.value.reportType || 'regular',
            )
            // Reload folder reports after delete
            await loadFolderData()
        } catch (error) {
            console.error('Error deleting report:', error)
            alert(t('report.folder.deleteConfirm.error'))
        }
    }
    closeDeleteDialog()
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

const getStatusText = (status, reportType = null) => {
    // A quote has its own life cycle (draft, sent, signed, cancelled).
    return reportType === 'quote'
        ? t(`quotes.status.${status}`, status)
        : t(`report.folder.status.${status}`, status)
}

const closeMoveDialog = () => {
    showMoveDialog.value = false
    showFolderMoveDialog.value = false
    selectedReport.value = null
    selectedReportCurrentFolderUuid.value = null
}

const closeDeleteDialog = () => {
    showDeleteDialog.value = false
    reportToDelete.value = null
}

const getDeleteConfirmMessage = () => {
    if (!reportToDelete.value) return ''

    const type = reportToDelete.value.reportType
    const reportName = type === 'response'
        ? reportToDelete.value.title
        : type === 'worklog'
            ? (reportToDelete.value.project_name || reportToDelete.value.file_name || t('common.untitled'))
            : type === 'quote'
                ? (reportToDelete.value.title || reportToDelete.value.file_name || t('common.untitled'))
                : (reportToDelete.value.file_name || t('common.untitled'))

    const reportType = type === 'response'
        ? t('report.folder.reportTypeNames.response')
        : type === 'worklog'
            ? t('report.folder.reportTypeNames.worklog')
            : type === 'quote'
                ? t('report.folder.reportTypeNames.quote')
                : t('report.folder.reportTypeNames.regular')

    return t('report.folder.deleteTypedConfirm', { type: reportType, name: reportName })
}

// פעולות על דוחות תגובה
const openResponseReport = (report) => {
    router.push(`/response-report/${report.uuid}/claims`)
}

const editWorkLog = (report) => {
    router.push(`/work-log/${report.uuid}/edit`)
}

const editSupervision = (report) => {
    router.push(`/supervision/${report.uuid}/edit`)
}

const editMeetingSummary = (report) => {
    router.push(`/meeting-summary/${report.uuid}/edit`)
}

const editQuote = (report) => {
    router.push(`/quotes/${report.uuid}/document`)
}

const duplicateQuote = async (report) => {
    try {
        const response = await quotesStore.duplicateQuote(report.uuid)
        if (response?.status) {
            await loadFolderData()
        } else {
            showSnackbar(response?.message || t('quotes.errors.generic'), 'error')
        }
    } catch (error) {
        console.error('Error duplicating quote:', error)
        showSnackbar(t('quotes.errors.generic'), 'error')
    }
}

const editReportByType = (report) => {
    if (report.reportType === 'response') {
        openResponseReport(report)
    } else if (report.reportType === 'worklog') {
        editWorkLog(report)
    } else if (report.reportType === 'supervision') {
        editSupervision(report)
    } else if (report.reportType === 'meeting') {
        editMeetingSummary(report)
    } else if (report.reportType === 'quote') {
        editQuote(report)
    } else {
        editReport(report)
    }
}

const shareSupervision = (report) => {
    selectedReport.value = { title: report.project_name || t('report.folder.typeLabels.supervision'), uuid: report.uuid }
    shareDialogCustomUrl.value = `${getApiBaseUrl()}/supervision-reports/view/${report.uuid}`
    showShareDialog.value = true
}

const shareMeetingSummary = (report) => {
    selectedReport.value = { title: report.project_name || t('report.folder.typeLabels.meeting'), uuid: report.uuid }
    shareDialogCustomUrl.value = `${getApiBaseUrl()}/meeting-summaries/view/${report.uuid}`
    showShareDialog.value = true
}

const duplicateSupervision = async (report) => {
    try {
        const response = await supervisionStore.duplicateReport(report.uuid)
        if (response.status) {
            await loadFolderData()
        } else {
            showSnackbar(t('supervisionReport.duplicateError'), 'error')
        }
    } catch (error) {
        console.error('Error duplicating supervision report:', error)
        showSnackbar(t('supervisionReport.duplicateError'), 'error')
    }
}

const duplicateMeetingSummary = async (report) => {
    try {
        const response = await meetingSummaryStore.duplicateReport(report.uuid)
        if (response.status) {
            await loadFolderData()
        } else {
            showSnackbar(t('meetingSummary.duplicateError'), 'error')
        }
    } catch (error) {
        console.error('Error duplicating meeting summary:', error)
        showSnackbar(t('meetingSummary.duplicateError'), 'error')
    }
}

// [DEV] helpers — מייבא את DatabaseService ומחזיר אותו מאותחל
const _getDb = async () => {
    const { default: databaseService } = await import('@/services/DatabaseService')
    if (databaseService.ensureInitialized) await databaseService.ensureInitialized()
    return databaseService.db
}
const _queryCount = async (db, sql, params) => {
    const r = await db.query(sql, params)
    return r.values?.[0]?.cnt ?? r.values?.[0]?.[0] ?? 0
}

// [DEV] סמן תקלות של דוח כלא מסונכרנות
const markIssuesAsUnsynced = async (report) => {
    try {
        const db = await _getDb()
        const count = await _queryCount(db, 'SELECT COUNT(*) as cnt FROM issues WHERE report_uuid = ?', [report.uuid])
        await db.run('UPDATE issues SET synced = 0 WHERE report_uuid = ?', [report.uuid])
        showSnackbar(`🧪 ${t('report.folder.debug.issuesMarked', { count })}`, 'success')
    } catch (error) {
        console.error('[Dev] markIssuesAsUnsynced error:', error)
        showSnackbar(t('report.folder.debug.markIssuesError'), 'error')
    }
}

// [DEV] סמן תמונות של דוח כלא מסונכרנות
// חשוב: syncPendingImages מחפש תמונות שגם התקלה שלהן synced=0 — חייבים לסמן גם את התקלות
const markImagesAsUnsynced = async (report) => {
    try {
        const db = await _getDb()
        const count = await _queryCount(
            db,
            'SELECT COUNT(*) as cnt FROM issue_images WHERE issue_uuid IN (SELECT uuid FROM issues WHERE report_uuid = ?)',
            [report.uuid]
        )
        // סמן גם את התקלות ההורים כלא מסונכרנות (נדרש ע"י syncPendingImages)
        await db.run(
            'UPDATE issues SET synced = 0 WHERE uuid IN (SELECT DISTINCT issue_uuid FROM issue_images WHERE issue_uuid IN (SELECT uuid FROM issues WHERE report_uuid = ?))',
            [report.uuid]
        )
        await db.run(
            'UPDATE issue_images SET synced = 0 WHERE issue_uuid IN (SELECT uuid FROM issues WHERE report_uuid = ?)',
            [report.uuid]
        )
        showSnackbar(`🧪 ${t('report.folder.debug.imagesMarked', { count })}`, 'success')
    } catch (error) {
        console.error('[Dev] markImagesAsUnsynced error:', error)
        showSnackbar(t('report.folder.debug.markImagesError'), 'error')
    }
}

// [DEV] סמן תקנים של דוח כלא מסונכרנים
// חשוב: syncPendingImages מחפש תקנים שגם התקלה שלהם synced=0 — חייבים לסמן גם את התקלות
const markStandardsAsUnsynced = async (report) => {
    try {
        const db = await _getDb()
        const count = await _queryCount(
            db,
            'SELECT COUNT(*) as cnt FROM issue_standards WHERE issue_uuid IN (SELECT uuid FROM issues WHERE report_uuid = ?)',
            [report.uuid]
        )
        // סמן גם את התקלות ההורים כלא מסונכרנות (נדרש ע"י syncPendingImages)
        await db.run(
            'UPDATE issues SET synced = 0 WHERE uuid IN (SELECT DISTINCT issue_uuid FROM issue_standards WHERE issue_uuid IN (SELECT uuid FROM issues WHERE report_uuid = ?))',
            [report.uuid]
        )
        await db.run(
            'UPDATE issue_standards SET synced = 0 WHERE issue_uuid IN (SELECT uuid FROM issues WHERE report_uuid = ?)',
            [report.uuid]
        )
        showSnackbar(`🧪 ${t('report.folder.debug.standardsMarked', { count })}`, 'success')
    } catch (error) {
        console.error('[Dev] markStandardsAsUnsynced error:', error)
        showSnackbar(t('report.folder.debug.markStandardsError'), 'error')
    }
}

// [DEV] סמן קטגוריות דוח כלא מסונכרנות
const markReportCategoriesAsUnsynced = async (report) => {
    try {
        const db = await _getDb()
        const count = await _queryCount(
            db,
            'SELECT COUNT(*) as cnt FROM report_categories WHERE report_uuid = ?',
            [report.uuid]
        )
        await db.run(
            'UPDATE report_categories SET synced = 0 WHERE report_uuid = ?',
            [report.uuid]
        )
        showSnackbar(`🧪 ${t('report.folder.debug.categoriesMarked', { count })}`, 'success')
    } catch (error) {
        console.error('[Dev] markReportCategoriesAsUnsynced error:', error)
        showSnackbar(t('report.folder.debug.markCategoriesError'), 'error')
    }
}

// Lifecycle
let routeLoadSequence = 0

const loadRouteData = async () => {
    const loadSequence = ++routeLoadSequence
    const id = route.params.folderId
    const loads = []

    showFolderDialog.value = false
    showFolderDeleteDialog.value = false
    showMoveDialog.value = false
    showDeleteDialog.value = false
    editingSubfolder.value = null
    folderToDelete.value = null
    folderToMove.value = null
    selectedReport.value = null
    selectedReportCurrentFolderUuid.value = null
    submittedSearchQuery.value = ''
    folderFiles.value = []
    closeFolderFileDialogs()
    clearFolderFileLongPress()
    clearVisibleFolderContent(id)

    const cachedTargetFolder = foldersStore.getFolderById(id)
    const canLoadFolderAssetsEarly = isOnline.value
        && cachedTargetFolder
        && Number(cachedTargetFolder.is_default) !== 1
    if (canLoadFolderAssetsEarly) {
        void Promise.all([
            loadFolderFiles(id, loadSequence),
            loadFolderFileCounts(),
        ])
    }

    if (id === WORKLOGS_FOLDER_ID) {
        loads.push(workLogStore.loadWorkLogs())
    } else if (id === SUPERVISION_REPORTS_FOLDER_ID) {
        loads.push(supervisionStore.loadReports())
    } else if (id === RESPONSE_REPORTS_FOLDER_ID) {
        loads.push(responseReportStore.listReports())
    } else if (id === REGULAR_REPORTS_FOLDER_ID || id === NO_PDF_FOLDER_ID) {
        loads.push(reportStore.loadReports())
    } else if (id === MEETING_SUMMARY_FOLDER_ID) {
        loads.push(meetingSummaryStore.loadReports())
    } else if (id === QUOTES_FOLDER_ID) {
        loads.push(quotesStore.loadQuotes())
    } else {
        loads.push(
            reportStore.loadReports(),
            responseReportStore.listReports(),
            workLogStore.loadWorkLogs(),
            supervisionStore.loadReports(),
            meetingSummaryStore.loadReports(),
            quotesStore.loadQuotes(),
        )
    }

    await Promise.all(loads)
    if (loadSequence !== routeLoadSequence) return
    await foldersStore.loadFolders(getCurrentUserId())
    if (loadSequence !== routeLoadSequence) return

    if (!isTypeVirtualFolder.value && !isNoPdfFolder.value) {
        await foldersStore.migrateLegacyAssignments([
            ...reportStore.reports,
            ...responseReportStore.reports,
            ...workLogStore.workLogs,
            ...supervisionStore.reports,
            ...meetingSummaryStore.reports,
        ])
    }
    if (loadSequence !== routeLoadSequence) return
    foldersStore.calculateFolderCounts([
        ...reportStore.reports,
        ...responseReportStore.reports,
        ...workLogStore.workLogs,
        ...supervisionStore.reports,
        ...meetingSummaryStore.reports,
        ...quotesStore.quotes.map(quote => ({ ...quote, reportType: 'quote' })),
    ])
    await loadFolderData(id, loadSequence, canLoadFolderAssetsEarly)
    if (loadSequence === routeLoadSequence) isFolderTransitioning.value = false
}

const handleOrganizationFoldersUpdated = () => loadRouteData(folderId.value)
const handleOrganizationFolderFilesUpdated = (event) => {
    const changedFolders = event.detail?.folderUuids || []
    loadFolderFileCounts()
    if (changedFolders.length === 0 || changedFolders.includes(folderId.value)) {
        loadFolderFiles(folderId.value)
    }
}

onMounted(() => {
    setBackButton(true, goBack)
    window.addEventListener('organization-folders-updated', handleOrganizationFoldersUpdated)
    window.addEventListener('organization-folder-files-updated', handleOrganizationFolderFilesUpdated)
})

watch(() => route.params.folderId, loadRouteData, { immediate: true })
watch(isOnline, (online) => {
    if (!online) {
        folderFiles.value = []
        folderFileCounts.value = {}
        closeFolderFileDialogs()
        return
    }
    if (!isTypeVirtualFolder.value && !isNoPdfFolder.value && currentFolder.value?.is_default !== 1) {
        Promise.all([loadFolderFiles(folderId.value), loadFolderFileCounts()])
    }
})

onUnmounted(() => {
    // Clear back button when leaving
    setBackButton(false, null)
    window.removeEventListener('organization-folders-updated', handleOrganizationFoldersUpdated)
    window.removeEventListener('organization-folder-files-updated', handleOrganizationFolderFilesUpdated)
    clearFolderFileLongPress()
    viewFileDragActive.value = false
})
</script>

<style scoped>
.folder-view {
    padding: 18px 20px 28px;
    max-width: 800px;
    margin: 0 auto;
    border: 2px dashed transparent;
    border-radius: 8px;
    transition: border-color 0.16s ease, background-color 0.16s ease;
}

.folder-entry-loader {
    display: grid;
    grid-template-columns: 20px auto minmax(70px, 1fr);
    height: 34px;
    align-items: center;
    gap: 9px;
    margin: 10px 0 2px;
    overflow: hidden;
    color: #526174;
    font-size: 13px;
    font-weight: 650;
}

.folder-entry-loader-track {
    position: relative;
    height: 3px;
    overflow: hidden;
    border-radius: 3px;
    background: #e3e9e5;
}

.folder-entry-loader-track span {
    position: absolute;
    inset-block: 0;
    width: 38%;
    border-radius: inherit;
    background: #2eaf55;
    animation: folder-loading-slide 1.05s ease-in-out infinite;
}

.folder-entry-loader-enter-active,
.folder-entry-loader-leave-active {
    transition: opacity 0.2s ease, transform 0.2s ease, max-height 0.24s ease, margin 0.24s ease;
}

.folder-entry-loader-enter-from,
.folder-entry-loader-leave-to {
    max-height: 0;
    margin-block: 0;
    opacity: 0;
    transform: translateY(-4px);
}

.folder-entry-loader-enter-to,
.folder-entry-loader-leave-from {
    max-height: 34px;
}

.subfolders-section,
.files-heading,
.folder-pdf-list,
.reports-list {
    transition: opacity 0.28s ease, transform 0.28s ease;
}

.folder-view--transitioning .subfolders-section,
.folder-view--transitioning .files-heading,
.folder-view--transitioning .folder-pdf-list,
.folder-view--transitioning .reports-list {
    opacity: 0.58;
    transform: translateY(4px);
}

@keyframes folder-loading-slide {
    from {
        inset-inline-start: -38%;
    }

    to {
        inset-inline-start: 100%;
    }
}

.folder-view--file-over {
    border-color: #2eaf55;
    background: rgba(46, 175, 85, 0.05);
}

.folder-pdf-list {
    display: grid;
    gap: 8px;
    margin-bottom: 14px;
}

.folder-pdf-card {
    display: flex;
    width: 100%;
    min-height: 64px;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border: 1px solid #e5e9ef;
    border-radius: 8px;
    background: #fff;
    color: #263142;
    font-family: inherit;
    text-align: start;
    cursor: pointer;
    touch-action: manipulation;
    transition: border-color 0.16s ease, box-shadow 0.16s ease, transform 0.16s ease;
}

.folder-pdf-card:hover {
    border-color: #d6dee9;
    box-shadow: 0 4px 12px rgba(47, 62, 82, 0.08);
    transform: translateY(-1px);
}

.folder-pdf-icon {
    display: grid;
    width: 40px;
    height: 40px;
    flex: 0 0 40px;
    place-items: center;
    border-radius: 8px;
    background: #fff1f1;
    color: #cf3f3f;
}

.folder-pdf-details {
    display: flex;
    min-width: 0;
    flex: 1;
    flex-direction: column;
    gap: 6px;
}

.folder-pdf-details strong {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.folder-pdf-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 5px;
}

.folder-pdf-badge {
    display: inline-flex;
    min-height: 21px;
    align-items: center;
    gap: 4px;
    padding: 2px 6px;
    border: 1px solid transparent;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
    line-height: 1;
    white-space: nowrap;
}

.folder-pdf-badge--size {
    border-color: #d7e4f8;
    background: #f0f6ff;
    color: #4677b8;
}

.folder-pdf-badge--date {
    border-color: #d4e9dd;
    background: #f0f8f3;
    color: #3f7d59;
}

.folder-file-dialog-title {
    min-width: 0;
    overflow-wrap: anywhere;
}

.folder-action-list {
    display: grid;
    padding: 8px 14px 16px;
}

.folder-action-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: #344054;
    font-family: inherit;
    cursor: pointer;
}

.folder-action-row--danger {
    color: #c62828;
}

.page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px 16px;
    margin-bottom: 14px;
    padding: 15px 17px 10px;
    border: 1px solid #e5e9ed;
    border-radius: 8px;
    background: #fff;
    box-shadow: 0 3px 12px rgba(22, 34, 51, 0.06);
}

.btn-back {
    background: #f5f5f5;
    border: none;
    padding: 10px 20px;
    border-radius: 8px;
    font-size: 16px;
    cursor: pointer;
    transition: all 0.2s ease;
}

.btn-back:hover {
    background: #e0e0e0;
}

.header-info {
    flex: 1;
    min-width: 0;
}

.folder-heading {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.folder-heading-icon {
    display: grid;
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    place-items: center;
    border-radius: 8px;
    background: #eaf7ee;
    color: #26964b;
}

.folder-heading-emoji {
    font-size: 25px;
    line-height: 1;
}

.folder-heading-icon--check {
    background: #eef6ff;
}

.folder-heading-icon--response {
    background: #f4efff;
}

.folder-heading-icon--worklog {
    background: #fff4e8;
}

.folder-heading-icon--supervision {
    background: #eaf8f8;
}

.folder-heading-icon--meeting {
    background: #eef0ff;
}

.folder-heading-icon--quote {
    background: #fff7e0;
}

.folder-heading-icon--pending {
    background: #fff7df;
}

.folder-heading-icon--all {
    background: #eaf7ee;
}

.page-title {
    overflow: hidden;
    font-size: 21px;
    font-weight: 750;
    color: #0f172a;
    margin: 0;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.page-subtitle {
    margin: 2px 0 0;
    font-size: 14px;
    color: #64748b;
}

.folder-header-actions {
    display: flex;
    align-items: center;
    gap: 6px;
}

.btn-create-subfolder,
.btn-export-folder-excel,
.btn-upload-folder-file {
    display: inline-flex;
    align-items: center;
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    padding: 0;
    align-self: center;
    justify-content: center;
    border: 1px solid transparent;
    border-radius: 8px;
    font-family: inherit;
    cursor: pointer;
    transition: transform 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease;
}

.btn-create-subfolder {
    border-color: #f0d79e;
    background: #fff7e3;
    color: #ad6815;
    box-shadow: 0 3px 9px rgba(173, 104, 21, 0.13);
}

.btn-upload-folder-file {
    border-color: #c8d9f6;
    background: #edf4ff;
    color: #316fc4;
    box-shadow: 0 3px 9px rgba(49, 111, 196, 0.13);
}

.btn-export-folder-excel {
    border-color: #b9dfc6;
    background: #eaf8ef;
    color: #168443;
    box-shadow: 0 3px 9px rgba(22, 132, 67, 0.13);
}

.btn-create-subfolder:not(:disabled):hover,
.btn-export-folder-excel:not(:disabled):hover,
.btn-upload-folder-file:not(:disabled):hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 13px rgba(37, 72, 110, 0.17);
}

.btn-create-subfolder:focus-visible,
.btn-export-folder-excel:focus-visible,
.btn-upload-folder-file:focus-visible {
    outline: 3px solid rgba(64, 132, 216, 0.2);
    outline-offset: 2px;
}

.btn-upload-folder-file:disabled {
    cursor: wait;
    opacity: 0.7;
}

.folder-breadcrumbs {
    display: flex;
    align-items: center;
    gap: 3px;
    order: 3;
    width: 100%;
    margin: 0;
    padding: 0 56px 0 0;
    overflow-x: auto;
    white-space: nowrap;
}

.breadcrumb-item {
    border: 0;
    background: transparent;
    color: #368b4c;
    font-family: inherit;
    font-size: 13px;
    cursor: pointer;
}

.breadcrumb-item--current {
    color: #475569;
    font-weight: 700;
    cursor: default;
}

.breadcrumb-separator {
    color: #94a3b8;
    flex-shrink: 0;
}

.header-search {
    order: 4;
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

.subfolders-section {
    margin: 18px 0 22px;
    padding: 13px 10px 15px;
    border-top: 1px solid #e5e9ed;
    border-bottom: 1px solid #e5e9ed;
    background: rgba(255, 255, 255, 0.58);
}

.subfolders-heading {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 9px;
    color: #475569;
    font-size: 13px;
    font-weight: 700;
}

.subfolders-heading h2,
.files-heading h2 {
    margin: 0;
    font-size: 14px;
    font-weight: 750;
}

.files-heading {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
    margin: 20px 0 9px;
    color: #475569;
}

.files-heading span {
    display: grid;
    min-width: 23px;
    height: 21px;
    margin-inline-start: 2px;
    padding: 0 6px;
    place-items: center;
    border-radius: 10px;
    background: #edf1f4;
    color: #667085;
    font-size: 11px;
    font-weight: 700;
}

.report-sort-select {
    width: 210px;
    max-width: 210px;
    margin-inline-start: auto;
}

.report-sort-select :deep(.v-field) {
    border-radius: 8px;
    background: #fff;
    font-size: 13px;
}

.subfolders-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}

.subfolder-item {
    display: flex;
    align-items: stretch;
    min-width: 0;
    border: 1px solid #e3e8ee;
    border-radius: 8px;
    background: #fff;
    overflow: hidden;
}

.subfolder-main {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto auto;
    align-items: center;
    gap: 8px;
    flex: 1;
    min-width: 0;
    padding: 11px 12px;
    border: 0;
    background: transparent;
    font-family: inherit;
    text-align: start;
    cursor: pointer;
}

.subfolder-name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: #1e293b;
    font-size: 14px;
    font-weight: 700;
}

.subfolder-count {
    color: #64748b;
    font-size: 12px;
    white-space: nowrap;
}

.subfolder-actions {
    display: flex;
    flex-direction: column;
    justify-content: center;
    border-inline-start: 1px solid #edf0f3;
}

.subfolder-action {
    display: grid;
    place-items: center;
    width: 34px;
    height: 32px;
    border: 0;
    background: transparent;
    color: #64748b;
    cursor: pointer;
}

.subfolder-action--delete {
    color: #c2414c;
}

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
    display: flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border-radius: 12px;
    flex-shrink: 0;
}

.icon-primary {
    background: #2eaf55;
}

.icon-danger {
    background: #d74755;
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
    padding: 20px 24px 8px;
}

.modern-field :deep(.v-field) {
    border-radius: 10px;
    background: #f8f9fa;
    font-size: 14px;
}

.modern-dialog-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding: 16px 24px 20px;
}

.dialog-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-width: 88px;
    padding: 10px 18px;
    border: 0;
    border-radius: 8px;
    font-family: inherit;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
}

.dialog-btn:disabled {
    cursor: not-allowed;
    opacity: 0.65;
}

.folder-delete-message {
    margin: 0;
    color: #475569;
    line-height: 1.7;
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

.reports-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #999;
    font-size: 18px;
}

.report-card {
    background: #ffffff;
    border: 1px solid #e7eaee;
    border-radius: 14px;
    padding: 10px 12px;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    overflow: hidden;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.report-card:hover {
    border-color: #d5dae1;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.07);
}

.response-tag-badge,
.regular-tag-badge,
.worklog-tag-badge,
.supervision-tag-badge,
.meeting-tag-badge,
.quote-tag-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    background: #f8fafc;
    border: 1px solid #e7eaee;
    color: #475569;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.01em;
    white-space: nowrap;
}

.response-tag-badge::before,
.regular-tag-badge::before,
.worklog-tag-badge::before,
.supervision-tag-badge::before,
.meeting-tag-badge::before,
.quote-tag-badge::before {
    content: '';
    width: 8px;
    height: 8px;
    border-radius: 50%;
    flex-shrink: 0;
}

.response-tag-badge::before {
    background: #6366f1;
}

.regular-tag-badge::before {
    background: #22c55e;
}

.worklog-tag-badge::before {
    background: #f97316;
}

.supervision-tag-badge::before {
    background: #06b6d4;
}

.meeting-tag-badge::before {
    background: #a855f7;
}

.quote-tag-badge::before {
    background: #eab308;
}

.report-header {
    user-select: none;
}

.title-date-container {
    cursor: pointer;
}

.report-title-row {
    display: flex;
    align-items: center;
}

.report-badges {
    display: flex;
    flex-direction: row;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
}

.meta-row {
    display: flex;
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 4px;
    margin-top: 1px;
}

.btn-cloud-download {
    background: none;
    border: none;
    padding: 4px;
    cursor: pointer;
    color: #1976d2;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    transition: background-color 0.2s ease;
}

.btn-cloud-download:hover {
    background-color: rgba(25, 118, 210, 0.1);
}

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

.title-with-icon {
    display: flex;
    align-items: center;
    gap: 8px;
    flex: 1;
    min-width: 0;
}

.expand-btn {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    background: transparent;
    border: none;
    padding: 0;
    cursor: pointer;
    color: #94a3b8;
    transition: background-color 0.15s ease, color 0.15s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
}

.expand-btn:hover {
    background: #f1f5f9;
    color: #334155;
}

.expand-btn.expanded {
    background: #f1f5f9;
    color: #0f172a;
}

.expand-btn :deep(.v-icon) {
    transition: transform 0.3s ease;
}

.expand-btn.expanded :deep(.v-icon) {
    transform: rotate(180deg);
}

.title-date-container {
    flex: 1;
    min-width: 0;
    text-align: start;
}

.quick-edit-btn {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    padding: 0;
    border: none;
    border-radius: 10px;
    background: transparent;
    color: #64748b;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: background-color 0.15s ease, color 0.15s ease;
}

.quick-edit-btn:hover {
    background: #f1f5f9;
    color: #0f172a;
}

.quick-edit-btn:active {
    background: #e2e8f0;
}

.report-title {
    font-size: 14px;
    font-weight: 650;
    letter-spacing: -0.01em;
    color: #0f172a;
    margin: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    line-height: 1.3;
}

.report-date {
    font-size: 11px;
    color: #94a3b8;
    margin: 0;
}

.status-badge {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.01em;
}

.status-pending {
    background: #fefce8;
    color: #a16207;
    border: 1px solid #fde68a;
}

.status-processing {
    background: #eff6ff;
    color: #1d4ed8;
    border: 1px solid #bfdbfe;
}

.status-completed {
    background: #f0fdf4;
    color: #15803d;
    border: 1px solid #bbf7d0;
}

.status-draft {
    background: #f8fafc;
    color: #64748b;
    border: 1px solid #e2e8f0;
}

.report-actions-wrapper {
    max-height: 0;
    overflow: hidden;
    transition: max-height 0.25s ease;
}

.report-actions-wrapper.expanded {
    max-height: 1000px;
}

.report-actions-container {
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid #eef1f4;
}


/* Secondary Actions */
.report-actions {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 4px;
}

.btn-action {
    min-height: 56px;
    padding: 8px 4px;
    background: transparent;
    border: none;
    border-radius: 10px;
    cursor: pointer;
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    color: #475569;
    transition: background-color 0.15s ease;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
}

.btn-action span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 100%;
}

.btn-action :deep(.v-icon) {
    color: #64748b;
}

.btn-action:hover {
    background: #f1f5f9;
}

.btn-action:active {
    background: #e2e8f0;
}

.btn-delete {
    color: #dc2626;
}

.btn-delete :deep(.v-icon) {
    color: #dc2626;
}

.btn-delete:hover {
    background: #fef2f2;
}

.btn-excel,
.btn-excel :deep(.v-icon) {
    color: #168443;
}

.btn-excel:hover {
    background: #edf9f1;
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
    background: #168443;
    color: #fff;
}

.btn-excel-confirm:disabled {
    cursor: wait;
    opacity: 0.65;
}

.btn-sync:disabled {
    opacity: 0.6;
    cursor: default;
}

.btn-test-sync {
    color: #b45309;
    border: 1px dashed #d6a25c;
    background: #fffbeb;
}

@media (max-width: 600px) {
    .folder-view {
        padding: 14px 10px 24px;
    }

    .page-header {
        margin-bottom: 14px;
        padding: 13px 14px 9px;
    }

    .folder-breadcrumbs,
    .header-search {
        padding-inline-start: 0;
    }

    .page-title {
        font-size: 19px;
    }

    .subfolders-section {
        margin-inline: -2px;
        padding-inline: 5px;
    }

    .report-sort-select {
        width: 100%;
        max-width: none;
        margin-top: 3px;
    }

    .report-card {
        padding: 8px 10px;
        border-radius: 12px;
    }

    .report-title {
        font-size: 13px;
    }

    .report-date {
        font-size: 11px;
    }

    .expand-btn {
        width: 36px;
        height: 36px;
        flex: 0 0 36px;
    }

    .reports-list {
        gap: 7px;
    }

    .report-actions-container {
        padding-top: 8px;
        margin-top: 8px;
    }

    .btn-action {
        min-height: 48px;
        font-size: 10px;
    }

    .title-with-icon {
        gap: 8px;
    }

    .quick-edit-btn {
        min-width: 76px;
        padding: 0 10px;
    }

    .report-date {
        font-size: 12px;
    }

    .report-actions-container {
        margin-top: 10px;
        padding-top: 10px;
    }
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
    min-width: 320px;
    max-width: 90%;
    max-height: 80vh;
    overflow-y: auto;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.2);
}

.dialog-title {
    font-size: 20px;
    font-weight: bold;
    margin-bottom: 16px;
    text-align: center;
}

.dialog-message {
    margin-bottom: 20px;
    text-align: center;
    color: #666;
    line-height: 1.6;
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
    background: #f44336;
    color: white;
}

.btn-danger:hover {
    background: #da190b;
}

.folder-select-list {
    margin-bottom: 16px;
    max-height: 300px;
    overflow-y: auto;
}

.folder-select-item {
    padding: 14px;
    border: 1px solid #ddd;
    border-radius: 8px;
    margin-bottom: 8px;
    cursor: pointer;
    transition: all 0.2s ease;
    font-size: 16px;
}

.folder-select-item:hover {
    background: #f5f5f5;
    border-color: #4caf50;
}

.folder-select-item.remove-item {
    color: #c62828;
    border-color: #ffcdd2;
}

.folder-select-item.remove-item:hover {
    background: #ffebee;
    border-color: #c62828;
}

@media (max-width: 600px) {
    .page-header {
        align-items: flex-start;
    }

    .btn-create-subfolder span {
        display: none;
    }

    .btn-create-subfolder {
        width: 44px;
        height: 44px;
        justify-content: center;
        padding: 0;
    }

    .subfolders-list {
        grid-template-columns: 1fr;
    }
}
</style>
