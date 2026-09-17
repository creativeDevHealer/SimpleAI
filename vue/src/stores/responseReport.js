import { t } from '@/plugins/i18n'
import { defineStore } from "pinia";
import * as serverApi from "@/services/ResponseReportService";
import deviceApi from "@/services/ResponseReportDeviceService";
import { Capacitor } from "@capacitor/core";
import networkService from "@/services/NetworkService";
import fileStorageService from "@/services/FileStorageService";
import databaseService from "@/services/DatabaseService";
import { useAuthStore } from "@/stores/auth";

/**
 * Response Report Store
 *
 * ניהול state + ניתוב בין שרת (API) למכשיר (SQLite).
 * Pattern:
 *   web + online  → server בלבד
 *   web + offline → { status: false }
 *   native + online  → server + device
 *   native + offline → device בלבד (synced=0)
 *
 * פעולות server-only (PDF, AI) תמיד דורשות חיבור.
 */
export const useResponseReportStore = defineStore("responseReport", {
  state: () => ({
    currentReport: null,
    claims: [],
    pdfPageImages: [],
    reports: [],
    isLoading: false,
    isExtracting: false,
    isConverting: false,
  }),

  getters: {
    claimsCount: (state) => state.claims.length,
    hasClaims: (state) => state.claims.length > 0,
    sortedClaims: (state) =>
      [...state.claims].sort((a, b) => a.display_order - b.display_order),
    isWeb: () => Capacitor.getPlatform() === "web",
    isNative: () => Capacitor.getPlatform() !== "web",
    isOnline: () => networkService.isConnected(),
  },

  actions: {
    // ─── Helpers ───────────────────────────────────────────

    /** בדיקה: האם יש חיבור? אם לא (web) - מחזיר false response */
    _requireOnline() {
      if (!this.isOnline) {
        return { status: false, message: t('common.noInternet') };
      }
      return null;
    },

    // ─── Reports CRUD ─────────────────────────────────────

    /**
     * יצירת דוח תגובה חדש עם PDF
     * Native+offline: שמירה מקומית עם synced=0
     */
    async createReport(formData) {
      if (this.isWeb) {
        const offline = this._requireOnline();
        if (offline) return offline;
      }

      this.isLoading = true;
      try {
        if (networkService.isConnected()) {
          // Online: שליחה לשרת (כולל UUID מקומי ל-native)
          if (this.isNative) {
            const uuid = databaseService.generateUUID();
            formData.append("uuid", uuid);
          }
          console.log("[Store] createReport: sending to server...");
          const response = await serverApi.createResponseReport(formData);
          console.log(
            "[Store] createReport server response:",
            JSON.stringify(response),
          );
          if (response.status) {
            const now = new Date().toISOString();
            const authStore = useAuthStore();
            const reportData = {
              uuid: response.data.uuid,
              user_id: authStore.user?.id || null,
              title: formData.get("title") || "",
              original_pdf_path: response.data.pdf_path || null,
              mode: formData.get("mode") || "ai",
              status: "draft",
              claims_count: 0,
              numbering_enabled: 1,
              folder_uuid: null,
              created_at: now,
              updated_at: now,
              deleted_at: null,
            };
            this.currentReport = reportData;
            if (this.isNative) {
              try {
                await deviceApi.saveReport({ ...reportData, synced: 1 });
              } catch (cacheErr) {
                console.error(
                  "[Store] deviceApi.saveReport failed (non-fatal):",
                  cacheErr,
                );
              }
            }
          }
          return response;
        } else if (this.isNative) {
          // Native + Offline: יצירה מקומית
          console.log("[Store] createReport: offline mode, creating locally");
          return await this._createReportOffline(formData);
        } else {
          return { status: false, message: t('common.noInternet') };
        }
      } finally {
        this.isLoading = false;
      }
    },

    /**
     * יצירה מקומית של דוח — native + offline
     */
    async _createReportOffline(formData) {
      const authStore = useAuthStore();
      const uuid = databaseService.generateUUID();
      const title = formData.get("title");
      const mode = formData.get("mode") || "ai";
      const pdfFile = formData.get("pdf_file");
      const now = new Date().toISOString();

      // שמירת PDF למכשיר
      let pdfDevicePath = null;
      if (pdfFile) {
        const base64 = await this._fileToBase64(pdfFile);
        pdfDevicePath = await fileStorageService.savePdf(base64, uuid);
      }

      const reportData = {
        uuid,
        user_id: authStore.user?.id || null,
        title,
        original_pdf_path: pdfDevicePath,
        mode,
        status: "draft",
        claims_count: 0,
        numbering_enabled: 1,
        folder_uuid: null,
        synced: 0,
        created_at: now,
        updated_at: now,
        deleted_at: null,
      };

      await deviceApi.saveReport(reportData);
      this.currentReport = reportData;

      return {
        status: true,
        data: { uuid, title, mode, pdf_path: pdfDevicePath },
        synced: false,
      };
    },

    _buildReportData(serverData) {
      return {
        uuid: serverData.uuid,
        ...serverData,
      };
    },

    /**
     * המרת File object ל-base64 data URI
     */
    _fileToBase64(file) {
      return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onloadend = () => resolve(reader.result);
        reader.onerror = reject;
        reader.readAsDataURL(file);
      });
    },

    /**
     * טעינת דוח תגובה מלא עם טענות
     */
    async getReport(uuid) {
      this.isLoading = true;
      try {
        if (this.isWeb) {
          // Web: שרת בלבד
          const offline = this._requireOnline();
          if (offline) return offline;
          return await this._getReportFromServer(uuid);
        } else {
          // Native
          if (networkService.isConnected()) {
            const response = await this._getReportFromServer(uuid);
            // Save to device cache (non-fatal)
            if (response.status && this.isNative) {
              try {
                await deviceApi.saveReport(response.data.report);
                await deviceApi.saveClaims(response.data.claims || []);
              } catch (cacheErr) {
                console.error(
                  "[Store] getReport device cache failed (non-fatal):",
                  cacheErr,
                );
              }
            }
            return response;
          } else {
            // Offline: load from device
            return await this._getReportFromDevice(uuid);
          }
        }
      } finally {
        this.isLoading = false;
      }
    },

    async _getReportFromServer(uuid) {
      const response = await serverApi.getResponseReport(uuid);
      if (response.status) {
        this.currentReport = response.data.report;
        this.claims = response.data.claims || [];
        this.pdfPageImages = response.data.pageImages || [];
      }
      return response;
    },

    async _getReportFromDevice(uuid) {
      const data = await deviceApi.getFullReport(uuid);
      if (data) {
        this.currentReport = data.report;
        this.claims = data.claims || [];
        // שחזור תמונות עמודים מהדיסק (אם כבר הומרו בעבר — אין צורך בהמרה מחדש)
        this.pdfPageImages = await fileStorageService.loadPageImagesFromDisk(
          uuid,
        );
        return { status: true, data, fromCache: true };
      }
      return { status: false, message: t('report.notFoundOnDevice') };
    },

    /**
     * עדכון מטא-דאטא של דוח תגובה
     */
    async updateReport(uuid, data) {
      if (this.isWeb) {
        const offline = this._requireOnline();
        if (offline) return offline;
        const response = await serverApi.updateResponseReport(uuid, data);
        if (response.status) this._updateReportInState(uuid, data);
        return response;
      } else {
        if (this.isOnline) {
          const response = await serverApi.updateResponseReport(uuid, data);
          if (response.status) {
            this._updateReportInState(uuid, data);
            await deviceApi.updateReport(uuid, data);
          }
          return response;
        } else {
          this._updateReportInState(uuid, data);
          await deviceApi.updateReport(uuid, data);
          return {
            status: true,
            message: t('sync.updatedPendingSync'),
            synced: false,
          };
        }
      }
    },

    _updateReportInState(uuid, data) {
      if (this.currentReport?.uuid === uuid) {
        Object.assign(this.currentReport, data);
      }
      const idx = this.reports.findIndex((r) => r.uuid === uuid);
      if (idx !== -1) {
        Object.assign(this.reports[idx], data);
      }
    },

    /**
     * יצירת דוח תגובה חדש עם נתוני BaseInfo (ללא PDF)
     * משמש את הטופס הגנרי ReportCreateBaseInfo
     */
    async createReportWithBaseInfo(reportData) {
      if (this.isWeb) {
        const offline = this._requireOnline();
        if (offline) return offline;
      }

      this.isLoading = true;
      try {
        const authStore = useAuthStore();
        const now = new Date().toISOString();
        const uuid = databaseService.generateUUID();

        if (networkService.isConnected()) {
          // Online: send as FormData (POST endpoint uses getPost)
          const formData = new FormData();
          formData.append("uuid", uuid);
          formData.append("title", reportData.title || "");
          formData.append("mode", reportData.mode || "ai");

          // BaseInfo fields
          const baseFields = [
            "file_name",
            "client_name",
            "phone",
            "purpose",
            "address",
            "visit_date",
            "revisit_date",
            "editor_name",
            "inspector_name",
            "show_inspector_details",
            "include_testimony",
            "testimony_text",
            "structure_description",
            "structure_image",
            "documents_reviewed",
            "notes",
            "client_signature",
          ];
          for (const field of baseFields) {
            if (reportData[field] !== undefined && reportData[field] !== null) {
              formData.append(field, reportData[field]);
            }
          }

          const response = await serverApi.createResponseReport(formData);
          if (response.status) {
            const savedReport = {
              uuid: response.data.uuid,
              user_id: authStore.user?.id || null,
              ...reportData,
              original_pdf_path: null,
              status: "draft",
              claims_count: 0,
              numbering_enabled: 1,
              folder_uuid: null,
              created_at: now,
              updated_at: now,
              deleted_at: null,
            };
            this.currentReport = savedReport;
            if (this.isNative) {
              try {
                await deviceApi.saveReport({ ...savedReport, synced: 1 });
              } catch (e) {
                /* non-fatal */
              }
            }
          }
          return response;
        } else if (this.isNative) {
          // Offline: save locally
          const savedReport = {
            uuid,
            user_id: authStore.user?.id || null,
            ...reportData,
            original_pdf_path: null,
            status: "draft",
            claims_count: 0,
            numbering_enabled: 1,
            folder_uuid: null,
            synced: 0,
            created_at: now,
            updated_at: now,
            deleted_at: null,
          };
          await deviceApi.saveReport(savedReport);
          this.currentReport = savedReport;
          return { status: true, data: { uuid }, synced: false };
        } else {
          return { status: false, message: t('common.noInternet') };
        }
      } finally {
        this.isLoading = false;
      }
    },

    /**
     * עדכון נתוני BaseInfo של דוח תגובה קיים
     * Wrapper סביב updateReport עם הודעה מתאימה
     */
    async updateReportBaseInfo(uuid, data) {
      return await this.updateReport(uuid, data);
    },

    /**
     * טעינת דוח תגובה לטופס עריכה (מחזיר אובייקט report בלבד)
     */
    async loadReportForEdit(uuid) {
      this.isLoading = true;
      try {
        if (networkService.isConnected()) {
          const response = await serverApi.getResponseReport(uuid);
          if (response.status) {
            return response.data.report;
          }
          return null;
        } else if (this.isNative) {
          return await deviceApi.getReport(uuid);
        }
        return null;
      } finally {
        this.isLoading = false;
      }
    },

    /**
     * העלאת PDF לדוח תגובה קיים (endpoint נפרד)
     */
    async uploadSourcePdf(uuid, file) {
      const offline = this._requireOnline();
      if (offline && this.isWeb) return offline;

      this.isLoading = true;
      try {
        if (networkService.isConnected()) {
          const formData = new FormData();
          formData.append("pdf_file", file);
          const response = await serverApi.uploadResponseReportPdf(
            uuid,
            formData,
          );
          if (response.status) {
            this._updateReportInState(uuid, {
              original_pdf_path: response.data.pdf_path,
            });
            if (this.isNative) {
              await deviceApi.updateReport(uuid, {
                original_pdf_path: response.data.pdf_path,
              });
            }
          }
          return response;
        } else if (this.isNative) {
          // Offline: save PDF locally
          const base64 = await this._fileToBase64(file);
          const pdfDevicePath = await fileStorageService.savePdf(base64, uuid);
          this._updateReportInState(uuid, { original_pdf_path: pdfDevicePath });
          await deviceApi.updateReport(uuid, {
            original_pdf_path: pdfDevicePath,
          });
          return {
            status: true,
            data: { pdf_path: pdfDevicePath },
            synced: false,
          };
        }
        return { status: false, message: t('common.noInternet') };
      } finally {
        this.isLoading = false;
      }
    },

    /**
     * מחיקת דוח תגובה
     */
    async deleteReport(uuid) {
      if (this.isWeb) {
        const offline = this._requireOnline();
        if (offline) return offline;
        const response = await serverApi.deleteResponseReport(uuid);
        if (response.status) this._removeReportFromState(uuid);
        return response;
      } else {
        if (this.isOnline) {
          const response = await serverApi.deleteResponseReport(uuid);
          if (response.status) {
            this._removeReportFromState(uuid);
            await deviceApi.deleteReport(uuid);
          }
          return response;
        } else {
          this._removeReportFromState(uuid);
          await deviceApi.deleteReport(uuid);
          return {
            status: true,
            message: t('sync.deletedPendingSync'),
            synced: false,
          };
        }
      }
    },

    _removeReportFromState(uuid) {
      this.reports = this.reports.filter((r) => r.uuid !== uuid);
      if (this.currentReport?.uuid === uuid) {
        this.currentReport = null;
        this.claims = [];
      }
    },

    /**
     * רשימת דוחות תגובה
     */
    async listReports() {
      this.isLoading = true;
      try {
        if (this.isWeb) {
          // Web: שרת בלבד, ללא cache
          const response = await serverApi.listResponseReports();
          if (response.status) {
            this.reports = (response.data || []).filter((r) => !r.deleted_at);
          } else {
            this.reports = [];
          }
          return response;
        } else {
          // Native: שרת + device cache
          const localReports = await deviceApi.loadReports();

          if (this.isOnline) {
            const response = await serverApi.listResponseReports();
            if (response.status) {
              const activeReports = (response.data || []).filter(
                (r) => !r.deleted_at,
              );
              this.reports = activeReports;
              await deviceApi.saveReports(activeReports);
            } else {
              this.reports = localReports;
            }
            return response;
          } else {
            this.reports = localReports;
            return { status: true, data: localReports, fromCache: true };
          }
        }
      } finally {
        this.isLoading = false;
      }
    },

    // ─── Claims CRUD ──────────────────────────────────────

    /**
     * הוספת טענה
     * Native+offline: שמירה מקומית עם synced=0
     */
    async addClaim(reportUuid, formData) {
      if (this.isWeb) {
        const offline = this._requireOnline();
        if (offline) return offline;
      }

      if (this.isOnline) {
        const response = await serverApi.addClaim(reportUuid, formData);
        if (response.status) {
          this.claims.push(response.data);
          this.renumberClaims();
          if (this.isNative) {
            await deviceApi.saveClaim(response.data);
          }
        }
        return response;
      } else if (this.isNative) {
        return await this._addClaimOffline(reportUuid, formData);
      } else {
        return { status: false, message: t('common.noInternet') };
      }
    },

    async _addClaimOffline(reportUuid, formData) {
      const uuid = databaseService.generateUUID();
      const type = formData.get("type") || "text";
      const contentText = formData.get("content_text") || null;
      const contentImageBase64 = formData.get("content_image_base64") || null;
      const now = new Date().toISOString();

      // שמירת תמונה למכשיר אם זו טענת תמונה
      let contentImagePath = null;
      if (type === "image" && contentImageBase64) {
        contentImagePath = await fileStorageService.saveImage(
          contentImageBase64,
          `response-reports/${reportUuid}/claims`,
          `${uuid}.jpg`,
        );
      }

      const claimData = {
        uuid,
        response_report_id: null,
        response_report_uuid: reportUuid,
        type,
        content_text: contentText,
        content_image_path: contentImagePath || contentImageBase64,
        response_text: null,
        custom_standard: null,
        display_order: this.claims.length + 1,
        status: "pending",
        has_cost: 0,
        price_per_unit: 0,
        quantity: 1,
        unit: 'יחידה',
        synced: 0,
        created_at: now,
        updated_at: now,
        deleted_at: null,
      };

      await deviceApi.saveClaim(claimData);
      this.claims.push(claimData);
      this.renumberClaims();

      return { status: true, data: claimData, synced: false };
    },

    /**
     * עדכון טענה
     */
    async updateClaim(claimUuid, data) {
      if (this.isWeb) {
        const offline = this._requireOnline();
        if (offline) return offline;
        const response = await serverApi.updateClaim(claimUuid, data);
        if (response.status && response.data) {
          this._updateClaimInState(claimUuid, response.data);
        }
        return response;
      } else {
        if (this.isOnline) {
          const response = await serverApi.updateClaim(claimUuid, data);
          if (response.status && response.data) {
            this._updateClaimInState(claimUuid, response.data);
            await deviceApi.updateClaim(claimUuid, data);
          }
          return response;
        } else {
          this._updateClaimInState(claimUuid, data);
          await deviceApi.updateClaim(claimUuid, data);
          return {
            status: true,
            message: t('sync.updatedPendingSync'),
            synced: false,
          };
        }
      }
    },

    _updateClaimInState(claimUuid, data) {
      const index = this.claims.findIndex((c) => c.uuid === claimUuid);
      if (index !== -1) {
        this.claims[index] = { ...this.claims[index], ...data };
      }
    },

    /**
     * מחיקת טענה
     */
    async deleteClaim(claimUuid) {
      if (this.isWeb) {
        const offline = this._requireOnline();
        if (offline) return offline;
        const response = await serverApi.deleteClaim(claimUuid);
        if (response.status) {
          this._removeClaimFromState(claimUuid);
        }
        return response;
      } else {
        if (this.isOnline) {
          const response = await serverApi.deleteClaim(claimUuid);
          if (response.status) {
            this._removeClaimFromState(claimUuid);
            await deviceApi.deleteClaim(claimUuid);
          }
          return response;
        } else {
          this._removeClaimFromState(claimUuid);
          await deviceApi.deleteClaim(claimUuid);
          return {
            status: true,
            message: t('sync.deletedPendingSync'),
            synced: false,
          };
        }
      }
    },

    _removeClaimFromState(claimUuid) {
      this.claims = this.claims.filter((c) => c.uuid !== claimUuid);
      this.renumberClaims();
    },

    /**
     * סידור מחדש של טענות
     */
    async reorderClaims(reportUuid, claimUuids) {
      // Optimistic update
      const reordered = [];
      claimUuids.forEach((uuid, index) => {
        const claim = this.claims.find((c) => c.uuid === uuid);
        if (claim) {
          claim.display_order = index + 1;
          reordered.push(claim);
        }
      });
      this.claims = reordered;

      if (this.isOnline) {
        const response = await serverApi.reorderClaims(reportUuid, claimUuids);
        if (!response.status) {
          await this.getReport(reportUuid);
        }
        if (this.isNative) {
          await deviceApi.reorderClaims(reportUuid, claimUuids);
        }
        return response;
      } else if (this.isNative) {
        await deviceApi.reorderClaims(reportUuid, claimUuids);
        return {
          status: true,
          message: t('sync.updatedPendingSync'),
          synced: false,
        };
      } else {
        return { status: false, message: t('common.noInternet') };
      }
    },

    /**
     * העלאת תמונת תגובה לטענה
     * Native+offline: שמירה מקומית עם synced=0
     */
    async uploadClaimImage(claimUuid, formData) {
      if (this.isWeb) {
        const offline = this._requireOnline();
        if (offline) return offline;
      }

      if (this.isOnline) {
        const response = await serverApi.uploadClaimImage(claimUuid, formData);
        if (response.status) {
          const claim = this.claims.find((c) => c.uuid === claimUuid);
          if (claim) {
            if (!claim.images) claim.images = [];
            claim.images.push(response.data);
          }
          if (this.isNative) {
            const now = new Date().toISOString();
            await deviceApi.saveClaimImage({
              response_claim_id: null,
              response_claim_uuid: claimUuid,
              caption: formData.get?.("caption") || null,
              display_order: 0,
              synced: 1,
              created_at: now,
              updated_at: now,
              deleted_at: null,
              ...response.data,
            });
          }
        }
        return response;
      } else if (this.isNative) {
        return await this._uploadClaimImageOffline(claimUuid, formData);
      } else {
        return { status: false, message: t('common.noInternet') };
      }
    },

    /**
     * עדכון תמונה ערוכה של טענה
     * Online: שרת. Native+offline: שמירה מקומית
     */
    async updateClaimImage(claimUuid, imageUuid, formData) {
      if (this.isWeb) {
        const offline = this._requireOnline();
        if (offline) return offline;
      }

      if (this.isOnline) {
        const response = await serverApi.updateClaimImage(imageUuid, formData);
        if (response.status) {
          const claim = this.claims.find((c) => c.uuid === claimUuid);
          if (claim && claim.images) {
            const idx = claim.images.findIndex((i) => i.uuid === imageUuid);
            if (idx !== -1) {
              claim.images[idx] = { ...claim.images[idx], ...response.data };
            }
          }
          if (this.isNative) {
            const now = new Date().toISOString();
            await deviceApi.saveClaimImage({
              response_claim_uuid: claimUuid,
              response_claim_id: null,
              caption: null,
              display_order: 0,
              synced: 1,
              created_at: now,
              updated_at: now,
              deleted_at: null,
              ...response.data,
              uuid: imageUuid,
            });
          }
        }
        return response;
      } else if (this.isNative) {
        // שמירה מקומית של הגרסה הערוכה
        const imageFile = formData.get("image");
        let localPath = null;
        if (imageFile) {
          const base64 = await this._fileToBase64(imageFile);
          localPath = await fileStorageService.saveImage(
            base64,
            `response-reports/claim-images`,
            `${imageUuid}_edited.jpg`,
          );
        }

        const claim = this.claims.find((c) => c.uuid === claimUuid);
        if (claim && claim.images) {
          const idx = claim.images.findIndex((i) => i.uuid === imageUuid);
          if (idx !== -1) {
            const existing = claim.images[idx];
            const updated = {
              ...existing,
              image_path: localPath || existing.image_path,
              original_path: existing.original_path || existing.image_path,
              is_edited: 1,
              synced: 0,
            };
            claim.images[idx] = updated;
            await deviceApi.saveClaimImage(updated);
          }
        }

        return { status: true, synced: false };
      } else {
        return { status: false, message: t('common.noInternet') };
      }
    },

    async _uploadClaimImageOffline(claimUuid, formData) {
      const uuid = databaseService.generateUUID();
      const now = new Date().toISOString();

      // חילוץ תמונה מ-FormData
      const imageFile = formData.get("image");
      let imagePath = null;
      if (imageFile) {
        const base64 = await this._fileToBase64(imageFile);
        imagePath = await fileStorageService.saveImage(
          base64,
          `response-reports/claim-images`,
          `${uuid}.jpg`,
        );
      }

      const imageData = {
        uuid,
        response_claim_id: null,
        response_claim_uuid: claimUuid,
        image_path: imagePath,
        caption: formData.get("caption") || null,
        display_order: 0,
        synced: 0,
        created_at: now,
        updated_at: now,
        deleted_at: null,
      };

      await deviceApi.saveClaimImage(imageData);

      const claim = this.claims.find((c) => c.uuid === claimUuid);
      if (claim) {
        if (!claim.images) claim.images = [];
        claim.images.push(imageData);
      }

      return { status: true, data: imageData, synced: false };
    },

    /**
     * מחיקת תמונת טענה (soft-delete)
     * Web/online: קריאה לשרת. Native+offline: deleted_at מקומי.
     */
    async deleteClaimImage(claimUuid, imageUuid) {
      if (this.isWeb) {
        const offline = this._requireOnline();
        if (offline) return offline;
      }

      // הסרה מה-state מיידית
      const claim = this.claims.find((c) => c.uuid === claimUuid);
      if (claim && claim.images) {
        claim.images = claim.images.filter((i) => i.uuid !== imageUuid);
      }

      if (this.isOnline) {
        const response = await serverApi.deleteClaimImage(imageUuid);
        if (this.isNative) {
          await deviceApi.deleteClaimImage(imageUuid);
        }
        return response;
      } else if (this.isNative) {
        await deviceApi.deleteClaimImage(imageUuid);
        return { status: true, synced: false };
      } else {
        return { status: false, message: t('common.noInternet') };
      }
    },

    // ─── Server-Only Operations ───────────────────────────

    /**
     * המרת PDF לתמונות עמודים
     * Online: שרת (Imagick). Native+offline: pdfjs-dist בצד הלקוח
     */
    async convertPdfToImages(uuid) {
      if (this.isOnline) {
        // Online path — server renders via Imagick
        this.isConverting = true;
        try {
          const response = await serverApi.pdfToImages(uuid);
          if (response.status) {
            this.pdfPageImages = response.data.pageImages || [];
          }
          return response;
        } finally {
          this.isConverting = false;
        }
      } else if (this.isNative) {
        // Offline native — client-side rendering via pdfjs-dist
        return await this._convertPdfOnDevice(uuid);
      } else {
        return { status: false, message: t('common.noInternet') };
      }
    },

    async _convertPdfOnDevice(uuid) {
      this.isConverting = true;
      try {
        const { renderPdfToImages } = await import(
          "@/services/PdfRendererService"
        );

        // קריאת PDF מהמכשיר
        const pdfBase64 = await fileStorageService.readPdfAsBase64(uuid);
        if (!pdfBase64) {
          return { status: false, message: t('responseReport.pdfNotFoundOnDevice') };
        }

        const pageImages = await renderPdfToImages(pdfBase64);

        // שמירת תמונות עמודים למכשיר + המרה ל-display URLs (capacitor://)
        const displayUrls = [];
        for (let i = 0; i < pageImages.length; i++) {
          await fileStorageService.savePageImage(pageImages[i], uuid, i + 1);
          // getPageImageUrl מחזיר capacitor:// URL (נדרש ל-WebView — לא נתיב גולמי)
          const displayUrl = await fileStorageService.getPageImageUrl(
            uuid,
            i + 1,
          );
          displayUrls.push(displayUrl || pageImages[i]); // fallback לbase64 אם נכשל
        }

        this.pdfPageImages = displayUrls;
        return {
          status: true,
          data: { pageImages: displayUrls, totalPages: displayUrls.length },
        };
      } catch (e) {
        console.error("[Store] _convertPdfOnDevice error:", e);
        return { status: false, message: t('responseReport.pdfToImagesError') };
      } finally {
        this.isConverting = false;
      }
    },

    /**
     * חילוץ טענות באמצעות AI (server-only)
     */
    async extractClaims(uuid) {
      const offline = this._requireOnline();
      if (offline) return offline;

      this.isExtracting = true;
      try {
        const response = await serverApi.extractClaims(uuid);
        if (response.status) {
          // Reload the full report from server to get complete claim objects
          // (with images, standards, and all DB fields) and ensure Vue reactivity
          await this._getReportFromServer(uuid);
          // Native: cache fresh claims locally
          if (this.isNative) {
            await deviceApi.saveClaims(this.claims);
          }
        }
        return response;
      } finally {
        this.isExtracting = false;
      }
    },

    /**
     * הפקת PDF לדוח תגובה (server-only)
     */
    async generatePdf(uuid) {
      const offline = this._requireOnline();
      if (offline) return offline;

      const response = await serverApi.generateResponseReportPdf(uuid);
      if (response.status && this.currentReport?.uuid === uuid) {
        this.currentReport.status = "completed";
      }
      return response;
    },

    // ─── Utilities ────────────────────────────────────────

    /**
     * מספור מחדש של טענות (לפי display_order)
     */
    renumberClaims() {
      this.claims
        .sort((a, b) => a.display_order - b.display_order)
        .forEach((claim, index) => {
          claim.display_order = index + 1;
        });
    },
  },
});
