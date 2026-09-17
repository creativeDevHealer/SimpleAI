import { defineStore } from "pinia";
import foldersService from "@/services/FoldersService";
import {
  calculateFolderCounts,
  flattenFolderTree,
  getDocumentKey,
  getFolderBreadcrumbs,
  getFolderDepth,
} from "@/utils/folderHierarchy";

export const useFoldersStore = defineStore("folders", {
  state: () => ({
    folders: [],
    assignments: [],
    folderCounts: {},
    userId: null,
    isLoaded: false,
    countReports: [],
    hasCountSnapshot: false,
  }),

  getters: {
    getAllFolders: (state) => state.folders,

    getFolderById: (state) => (id) =>
      state.folders.find((folder) => folder.id === id || folder.uuid === id),

    rootFolders: (state) =>
      state.folders.filter(
        (folder) => folder.is_default !== 1 && !folder.parent_uuid,
      ),

    defaultFolder: (state) =>
      state.folders.find((folder) => folder.is_default === 1) || null,

    getChildFolders: (state) => (parentUuid) =>
      state.folders.filter((folder) => folder.parent_uuid === parentUuid),

    getFolderDepth: (state) => (folderUuid) => {
      try {
        return getFolderDepth(folderUuid, state.folders);
      } catch {
        return Number.POSITIVE_INFINITY;
      }
    },

    canCreateSubfolder() {
      return (folderUuid) => {
        const folder = this.getFolderById(folderUuid);
        return (
          !!folder &&
          folder.is_default !== 1 &&
          this.getFolderDepth(folderUuid) < foldersService.maxFolderDepth
        );
      };
    },

    folderTree: (state) => flattenFolderTree(state.folders),

    getBreadcrumbs: (state) => (folderUuid) =>
      getFolderBreadcrumbs(folderUuid, state.folders),

    getReportFolderId:
      (state) =>
      (reportUuid, documentType = "regular") =>
        state.assignments.find(
          (assignment) =>
            (assignment.document_uuid || assignment.report_uuid) ===
              reportUuid &&
            (!assignment.document_type ||
              getDocumentKey(reportUuid, assignment.document_type) ===
                getDocumentKey(reportUuid, documentType)),
        )?.folder_uuid || null,

    getReportsByFolderId: (state) => (folderUuid, reports) => {
      const reportUuids = new Set(
        state.assignments
          .filter((assignment) => assignment.folder_uuid === folderUuid)
          .map((assignment) =>
            assignment.document_type
              ? getDocumentKey(
                  assignment.document_uuid || assignment.report_uuid,
                  assignment.document_type,
                )
              : assignment.report_uuid,
          ),
      );
      return reports.filter(
        (report) =>
          reportUuids.has(
            getDocumentKey(
              report.uuid,
              report.reportType || report.document_type,
            ),
          ) || reportUuids.has(report.uuid),
      );
    },

    getFolderReportCount: (state) => (folderUuid) =>
      state.folderCounts[folderUuid] || 0,
  },

  actions: {
    async loadFolders(userId = this.userId) {
      if (!userId) return;
      this.userId = userId;
      const [foldersResult, assignmentsResult] = await Promise.all([
        foldersService.getUserFolders(userId),
        foldersService.getAllReportAssignments(userId),
      ]);
      this.folders = foldersResult.data || [];
      this.assignments = assignmentsResult.data || [];
      this.isLoaded = true;
      if (this.hasCountSnapshot) this.refreshFolderCounts();
    },

    async createFolder(name, parentUuid = null) {
      const result = await foldersService.createFolder(
        this.userId,
        name,
        false,
        parentUuid,
      );
      await this.loadFolders();
      return result;
    },

    async updateFolder(folderUuid, name) {
      const result = await foldersService.updateFolder(folderUuid, name);
      await this.loadFolders();
      return result;
    },

    async updateFolderIcon(folderUuid, icon) {
      const result = await foldersService.updateFolderIcon(folderUuid, icon);
      await this.loadFolders();
      return result;
    },

    async deleteFolder(folderUuid) {
      const result = await foldersService.deleteFolder(folderUuid);
      await this.loadFolders();
      return result;
    },

    async reorderFolders(parentUuid, orderedFolderUuids) {
      const result = await foldersService.reorderFolders(
        parentUuid,
        orderedFolderUuids,
      );
      await this.loadFolders();
      return result;
    },

    async moveFolder(folderUuid, targetParentUuid = null) {
      const result = await foldersService.moveFolder(
        folderUuid,
        targetParentUuid,
      );
      await this.loadFolders();
      return result;
    },

    async addReportToFolder(reportUuid, folderUuid, documentType = "regular") {
      const result = await foldersService.addReportToFolder(
        reportUuid,
        folderUuid,
        documentType,
      );
      await this.loadFolders();
      return result;
    },

    async removeReportFromFolder(reportUuid, documentType = "regular") {
      const result = await foldersService.removeReportFromAllFolders(
        reportUuid,
        this.userId,
        documentType,
      );
      await this.loadFolders();
      return result;
    },

    async moveReport(reportUuid, targetFolderUuid, documentType = "regular") {
      if (targetFolderUuid) {
        return this.addReportToFolder(
          reportUuid,
          targetFolderUuid,
          documentType,
        );
      }
      return this.removeReportFromFolder(reportUuid, documentType);
    },

    async migrateLegacyAssignments(reports) {
      const result = await foldersService.migrateLegacyReportAssignments(
        this.userId,
        reports,
      );
      if (result.migrated > 0) await this.loadFolders();
      return result;
    },

    calculateFolderCounts(reports) {
      this.countReports = reports;
      this.hasCountSnapshot = true;
      return this.refreshFolderCounts();
    },

    refreshFolderCounts() {
      const counts = calculateFolderCounts(
        this.folders,
        this.assignments,
        this.countReports,
      );
      this.folderCounts = counts;
      return counts;
    },
  },
});
