import { defineStore } from "pinia";
import { fetchApi } from "@/plugins/axios";

/**
 * Meeting Summary Store
 * ניהול state של סיכומי פגישה (web-only)
 */
export const useMeetingSummaryStore = defineStore("meetingSummary", {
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
        const res = await fetchApi("api/meeting-summaries", {
          method: "GET",
        });
        if (res.status) {
          this.reports = res.data || [];
        }
        return res;
      } catch (e) {
        console.error("Failed to load meeting summaries:", e);
        return { status: false, message: e.message };
      } finally {
        this.isLoading = false;
      }
    },

    async createReport(data) {
      this.isSaving = true;
      try {
        const res = await fetchApi("api/meeting-summaries", {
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
        console.error("Failed to create meeting summary:", e);
        return { status: false, message: e.message };
      } finally {
        this.isSaving = false;
      }
    },

    async loadFullReport(uuid) {
      this.isLoading = true;
      try {
        const res = await fetchApi(`api/meeting-summaries/${uuid}/full`, {
          method: "GET",
        });
        if (res.status && res.data) {
          this.currentReport = res.data.report;
        }
        return res;
      } catch (e) {
        console.error("Failed to load meeting summary:", e);
        return { status: false, message: e.message };
      } finally {
        this.isLoading = false;
      }
    },

    async updateReport(uuid, data) {
      this.isSaving = true;
      try {
        const res = await fetchApi(`api/meeting-summaries/${uuid}`, {
          method: "PUT",
          data,
        });
        if (res.status && res.data) {
          this.currentReport = res.data;
        }
        return res;
      } catch (e) {
        console.error("Failed to update meeting summary:", e);
        return { status: false, message: e.message };
      } finally {
        this.isSaving = false;
      }
    },

    async deleteReport(uuid) {
      try {
        const res = await fetchApi(`api/meeting-summaries/${uuid}`, {
          method: "DELETE",
        });
        if (res.status) {
          this.reports = this.reports.filter((r) => r.uuid !== uuid);
        }
        return res;
      } catch (e) {
        console.error("Failed to delete meeting summary:", e);
        return { status: false, message: e.message };
      }
    },

    async duplicateReport(uuid) {
      this.isLoading = true;
      try {
        const res = await fetchApi(`api/meeting-summaries/${uuid}/duplicate`, {
          method: "POST",
        });
        if (res.status) {
          await this.loadReports();
        }
        return res;
      } catch (e) {
        console.error("Failed to duplicate meeting summary:", e);
        return { status: false, message: e.message };
      } finally {
        this.isLoading = false;
      }
    },

    async generatePdf(uuid) {
      this.isGenerating = true;
      try {
        const res = await fetchApi(
          `api/meeting-summaries/${uuid}/generate-pdf`,
          {
            method: "POST",
          },
        );
        if (res.status && this.currentReport) {
          this.currentReport.status = "completed";
        }
        return res;
      } catch (e) {
        console.error("Failed to generate meeting summary PDF:", e);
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
