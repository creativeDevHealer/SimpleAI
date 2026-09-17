import { defineStore } from "pinia";
import { fetchApi } from "@/plugins/axios";

/**
 * Supervision Report Store
 * ניהול state של דוחות פיקוח (web-only)
 */
export const useSupervisionReportStore = defineStore("supervisionReport", {
  state: () => ({
    currentReport: null,
    reports: [],
    isLoading: false,
    isSaving: false,
    isGenerating: false,
  }),

  actions: {
    async loadReports() {
      this.isLoading = true;
      try {
        const res = await fetchApi("api/supervision-reports", {
          method: "GET",
        });
        if (res.status) {
          this.reports = res.data || [];
        }
        return res;
      } catch (e) {
        console.error("Failed to load supervision reports:", e);
        return { status: false, message: e.message };
      } finally {
        this.isLoading = false;
      }
    },

    async createReport(data) {
      this.isSaving = true;
      try {
        const res = await fetchApi("api/supervision-reports", {
          method: "POST",
          data,
        });
        if (res.status && res.data) {
          const report = res.data.report || res.data;
          if (report && !report.uuid && res.data.uuid) {
            report.uuid = res.data.uuid;
          }
          this.currentReport = report || null;
          if (res.data.uuid && res.data.uuid !== data.uuid) {
            data.uuid = res.data.uuid;
          }
        }
        return res;
      } catch (e) {
        console.error("Failed to create supervision report:", e);
        return { status: false, message: e.message };
      } finally {
        this.isSaving = false;
      }
    },

    async loadFullReport(uuid) {
      this.isLoading = true;
      try {
        const res = await fetchApi(`api/supervision-reports/${uuid}/full`, {
          method: "GET",
        });
        if (res.status && res.data) {
          this.currentReport = res.data.report;
        }
        return res;
      } catch (e) {
        console.error("Failed to load supervision report:", e);
        return { status: false, message: e.message };
      } finally {
        this.isLoading = false;
      }
    },

    async updateReport(uuid, data) {
      this.isSaving = true;
      try {
        const res = await fetchApi(`api/supervision-reports/${uuid}`, {
          method: "PUT",
          data,
        });
        if (res.status && res.data) {
          this.currentReport = res.data;
        }
        return res;
      } catch (e) {
        console.error("Failed to update supervision report:", e);
        return { status: false, message: e.message };
      } finally {
        this.isSaving = false;
      }
    },

    async deleteReport(uuid) {
      try {
        const res = await fetchApi(`api/supervision-reports/${uuid}`, {
          method: "DELETE",
        });
        if (res.status) {
          this.reports = this.reports.filter((r) => r.uuid !== uuid);
        }
        return res;
      } catch (e) {
        console.error("Failed to delete supervision report:", e);
        return { status: false, message: e.message };
      }
    },

    async duplicateReport(uuid) {
      this.isLoading = true;
      try {
        const res = await fetchApi(
          `api/supervision-reports/${uuid}/duplicate`,
          {
            method: "POST",
          },
        );
        if (res.status) {
          await this.loadReports();
        }
        return res;
      } catch (e) {
        console.error("Failed to duplicate supervision report:", e);
        return { status: false, message: e.message };
      } finally {
        this.isLoading = false;
      }
    },

    async uploadNoteImage(uuid, file) {
      try {
        const formData = new FormData();
        formData.append("image", file);
        const res = await fetchApi(
          `api/supervision-reports/${uuid}/upload-note-image`,
          {
            method: "POST",
            data: formData,
            headers: { "Content-Type": "multipart/form-data" },
          },
        );
        return res;
      } catch (e) {
        console.error("Failed to upload note image:", e);
        return { status: false, message: e.message };
      }
    },

    async generatePdf(uuid) {
      this.isGenerating = true;
      try {
        const res = await fetchApi(
          `api/supervision-reports/${uuid}/generate-pdf`,
          { method: "POST" },
        );
        if (res.status && this.currentReport) {
          this.currentReport.status = "completed";
        }
        return res;
      } catch (e) {
        console.error("Failed to generate supervision PDF:", e);
        return { status: false, message: e.message };
      } finally {
        this.isGenerating = false;
      }
    },

    setCurrentReport(report) {
      this.currentReport = report;
    },

    clearCurrent() {
      this.currentReport = null;
    },
  },
});
