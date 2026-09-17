import { t } from '@/plugins/i18n'
import { defineStore } from "pinia";
import { fetchApi } from "@/plugins/axios";
import syncService from "@/services/SyncService";
import databaseService from "@/services/DatabaseService";

/**
 * Work Log Store
 * ניהול state של יומני עבודה - offline-first
 */
export const useWorkLogStore = defineStore("workLog", {
  state: () => ({
    currentWorkLog: null,
    workLogs: [],
    isLoading: false,
    isSaving: false,
    isGenerating: false,
  }),

  actions: {
    /**
     * טעינת רשימת יומני עבודה (web→שרת, native→מכשיר או שרת)
     */
    async loadWorkLogs() {
      this.isLoading = true;
      try {
        const res = await syncService.loadWorkLogs();
        if (res.status) {
          this.workLogs = res.data || [];
        }
        return res;
      } catch (e) {
        console.error("Failed to load work logs:", e);
        return { status: false, message: e.message };
      } finally {
        this.isLoading = false;
      }
    },

    /**
     * יצירת יומן עבודה חדש (offline-first)
     */
    async createWorkLog(data) {
      this.isSaving = true;
      try {
        // יצירת UUID מקומי לפני שליחה
        if (!data.uuid) {
          data.uuid = databaseService.generateUUID();
        }
        const res = await syncService.saveWorkLog(data);
        if (res.status && res.data) {
          // תמיכה בשני פורמטים: { uuid, work_log } או { work_log }
          const workLog = res.data.work_log || res.data;
          if (workLog && !workLog.uuid && res.data.uuid) {
            workLog.uuid = res.data.uuid;
          }
          this.currentWorkLog = workLog || null;
          // עדכן uuid מהתשובה אם שונה
          if (res.data.uuid && res.data.uuid !== data.uuid) {
            data.uuid = res.data.uuid;
          }
        }
        return res;
      } catch (e) {
        console.error("Failed to create work log:", e);
        return { status: false, message: e.message };
      } finally {
        this.isSaving = false;
      }
    },

    /**
     * טעינת יומן עבודה מלא (web→שרת, native→מכשיר או שרת)
     */
    async loadFullWorkLog(uuid) {
      this.isLoading = true;
      try {
        const res = await syncService.loadFullWorkLog(uuid);
        if (res.status && res.data) {
          this.currentWorkLog = res.data.work_log;
          return res;
        }
        return res;
      } catch (e) {
        console.error("Failed to load work log:", e);
        return { status: false, message: e.message };
      } finally {
        this.isLoading = false;
      }
    },

    /**
     * עדכון יומן עבודה (offline-first)
     */
    async updateWorkLog(uuid, data) {
      this.isSaving = true;
      try {
        const res = await syncService.updateWorkLog(uuid, data);
        if (res.status && res.data) {
          this.currentWorkLog = res.data;
        }
        return res;
      } catch (e) {
        console.error("Failed to update work log:", e);
        return { status: false, message: e.message };
      } finally {
        this.isSaving = false;
      }
    },

    /**
     * מחיקת יומן עבודה (offline-first soft delete)
     */
    async deleteWorkLog(uuid) {
      try {
        const isOnline = await syncService.isConnectedToNetwork();
        const isWeb = syncService.platform === "web";

        if (isWeb || isOnline) {
          const res = await fetchApi(`api/work-logs/${uuid}`, {
            method: "DELETE",
          });
          if (res.status) {
            this.workLogs = this.workLogs.filter((w) => w.uuid !== uuid);
          }
          // גם מחיקה מקומית
          if (!isWeb) {
            await syncService.deleteLocalWorkLog(uuid);
          }
          return res;
        } else {
          // אופליין: רק מחיקה מקומית
          await syncService.deleteLocalWorkLog(uuid);
          this.workLogs = this.workLogs.filter((w) => w.uuid !== uuid);
          return { status: true, message: t('common.deletedLocallyPendingSync') };
        }
      } catch (e) {
        console.error("Failed to delete work log:", e);
        return { status: false, message: e.message };
      }
    },

    /**
     * שכפול יומן עבודה (offline-first)
     */
    async duplicateWorkLog(uuid) {
      this.isLoading = true;
      try {
        const res = await syncService.duplicateWorkLog(uuid);
        if (res.status) {
          await this.loadWorkLogs();
        }
        return res;
      } catch (e) {
        console.error("Failed to duplicate work log:", e);
        return { status: false, message: e.message };
      } finally {
        this.isLoading = false;
      }
    },

    /**
     * העלאת תמונה להערה (דורש חיבור)
     */
    async uploadNoteImage(uuid, file) {
      try {
        const formData = new FormData();
        formData.append("image", file);
        const res = await fetchApi(`api/work-logs/${uuid}/upload-note-image`, {
          method: "POST",
          data: formData,
          headers: { "Content-Type": "multipart/form-data" },
        });
        return res;
      } catch (e) {
        console.error("Failed to upload note image:", e);
        return { status: false, message: e.message };
      }
    },

    /**
     * הפקת PDF (דורש חיבור)
     */
    async generatePdf(uuid) {
      this.isGenerating = true;
      try {
        const res = await fetchApi(`api/work-logs/${uuid}/generate-pdf`, {
          method: "POST",
        });
        if (res.status && this.currentWorkLog) {
          this.currentWorkLog.status = "completed";
        }
        return res;
      } catch (e) {
        console.error("Failed to generate PDF:", e);
        return { status: false, message: e.message };
      } finally {
        this.isGenerating = false;
      }
    },

    setCurrentWorkLog(workLog) {
      this.currentWorkLog = workLog;
    },

    clearCurrent() {
      this.currentWorkLog = null;
    },
  },
});
