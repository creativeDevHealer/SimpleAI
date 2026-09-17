/**
 * ResponseReportSyncService — סנכרון דוחות תגובה
 *
 * נקרא מ-SyncService.syncAll() כשלב 4.7.
 * מבצע push של דוחות/טענות/תמונות שנוצרו אופליין (synced=0),
 * ואז pull של עדכונים מהשרת.
 */
import databaseService from "./DatabaseService";
import responseReportDeviceService from "./ResponseReportDeviceService";
import fileStorageService from "./FileStorageService";
import { fetchApi } from "@/plugins/axios";

class ResponseReportSyncService {
  get db() {
    return databaseService;
  }

  /**
   * Main sync entry point — called from SyncService.syncAll()
   * @returns {{ pushed: object, pulled: object }}
   */
  async syncAll() {
    console.log("[ResponseReportSync] Starting...");

    const pushed = await this.pushUnsynced();
    const pulled = await this.pullFromServer();

    console.log("[ResponseReportSync] Done", { pushed, pulled });
    return { pushed, pulled };
  }

  // ─── PUSH ─────────────────────────────────────────────────

  async pushUnsynced() {
    const result = { reports: 0, claims: 0, claim_images: 0, pdfs: 0 };

    try {
      const reports = await this._getUnsyncedReports();
      const claims = await this._getUnsyncedClaims();
      const claimImages = await this._getUnsyncedClaimImages();

      if (!reports.length && !claims.length && !claimImages.length) {
        console.log("[ResponseReportSync] Nothing to push");
        return result;
      }

      // ─── Step 1: Build claims payload
      //     Image-type claims carry the crop/content image as base64 so the
      //     server can save it and store a real server path instead of a
      //     meaningless device path.
      const claimsPayload = [];
      for (const c of claims) {
        const payload = {
          uuid: c.uuid,
          response_report_uuid: c.response_report_uuid,
          type: c.type,
          content_text: c.content_text,
          content_image_path: c.content_image_path,
          response_text: c.response_text,
          custom_standard: c.custom_standard,
          display_order: c.display_order,
          status: c.status,
          has_cost: c.has_cost,
          price_per_unit: c.price_per_unit,
          quantity: c.quantity,
          unit: c.unit,
          created_at: c.created_at,
          updated_at: c.updated_at,
          deleted_at: c.deleted_at,
        };
        if (c.type === "image" && c.content_image_path) {
          const base64 = await fileStorageService.readAsBase64(
            c.content_image_path,
          );
          if (base64) payload.content_image_base64 = base64;
        }
        claimsPayload.push(payload);
      }

      // ─── Step 2: Build claim-images payload (response photos inline base64)
      const claimImagesPayload = [];
      for (const img of claimImages) {
        const base64 = await fileStorageService.readAsBase64(img.image_path);
        if (base64) {
          claimImagesPayload.push({
            uuid: img.uuid,
            claim_uuid: img.response_claim_uuid,
            base64,
            caption: img.caption,
            display_order: img.display_order,
            created_at: img.created_at,
            updated_at: img.updated_at,
          });
        }
      }

      // ─── Step 3: Push metadata to server
      //     Device-local PDF paths (simpleai/...) are intentionally sent as
      //     null — the upload-pdf endpoint will set the real server path.
      const pushRes = await fetchApi("api/sync/response-reports/push", {
        method: "POST",
        data: {
          reports: reports.map((r) => ({
            uuid: r.uuid,
            title: r.title,
            file_name: r.file_name || null,
            client_name: r.client_name || null,
            phone: r.phone || null,
            purpose: r.purpose || null,
            address: r.address || null,
            visit_date: r.visit_date || null,
            revisit_date: r.revisit_date || null,
            editor_name: r.editor_name || null,
            inspector_name: r.inspector_name || null,
            show_inspector_details: r.show_inspector_details || 0,
            include_testimony: r.include_testimony || 0,
            testimony_text: r.testimony_text || null,
            structure_description: r.structure_description || null,
            structure_image: r.structure_image || null,
            documents_reviewed: r.documents_reviewed || null,
            notes: r.notes || null,
            client_signature: r.client_signature || null,
            mode: r.mode,
            status: r.status,
            numbering_enabled: r.numbering_enabled,
            claims_count: r.claims_count,
            folder_uuid: r.folder_uuid,
            original_pdf_path: r.original_pdf_path?.startsWith("simpleai/")
              ? null
              : r.original_pdf_path || null,
            created_at: r.created_at,
            updated_at: r.updated_at,
            deleted_at: r.deleted_at,
          })),
          claims: claimsPayload,
          claim_images: claimImagesPayload,
        },
      });

      if (!pushRes.status) {
        console.error("[ResponseReportSync] Push failed:", pushRes.message);
        return result;
      }

      const data = pushRes.data || {};
      result.reports = data.reports || 0;
      result.claims = data.claims || 0;
      result.claim_images = data.claim_images || 0;

      // Claims and images have no binary dependency — mark synced immediately
      for (const c of claims) {
        await this._markSynced("response_claims", c.uuid);
      }
      for (const img of claimImages) {
        await this._markSynced("response_claim_images", img.uuid);
      }

      // ─── Step 4: Upload PDFs
      //     Reports are marked synced ONLY AFTER their PDF is confirmed on the
      //     server. If upload fails the report stays synced=0 and retries next
      //     sync. The server record already exists (created in step 3), so
      //     upload-pdf can always find it by uuid.
      for (const report of reports) {
        if (report.deleted_at) {
          await this._markSynced("response_reports", report.uuid);
          continue;
        }

        try {
          const pdfBlob = await fileStorageService.readPdfAsBlob(report.uuid);
          if (!pdfBlob) {
            // No PDF in device storage (shouldn't happen normally) — mark synced
            await this._markSynced("response_reports", report.uuid);
            continue;
          }

          const formData = new FormData();
          formData.append("uuid", report.uuid);
          formData.append("pdf_file", pdfBlob, "original.pdf");

          const uploadRes = await fetchApi(
            "api/sync/response-reports/upload-pdf",
            {
              method: "POST",
              data: formData,
              headers: { "Content-Type": "multipart/form-data" },
            },
          );

          if (uploadRes.status) {
            result.pdfs++;
            // Update local PDF path via direct SQL so we don't reset synced=0
            if (uploadRes.data?.pdf_path) {
              await this._updateLocalPdfPath(
                report.uuid,
                uploadRes.data.pdf_path,
              );
            }
            // Mark synced only after PDF is confirmed on server
            await this._markSynced("response_reports", report.uuid);
          } else {
            console.error(
              `[ResponseReportSync] PDF upload failed for ${report.uuid}:`,
              uploadRes.message,
            );
            // Leave synced=0 — will retry on next sync
          }
        } catch (e) {
          console.error(
            `[ResponseReportSync] PDF upload error for ${report.uuid}:`,
            e,
          );
          // Leave synced=0 for retry
        }
      }
    } catch (e) {
      console.error("[ResponseReportSync] Push error:", e);
    }

    return result;
  }

  // ─── PULL ─────────────────────────────────────────────────

  async pullFromServer() {
    const result = { reports: 0, claims: 0, claim_images: 0 };

    try {
      const lastSync = await this._getLastSyncTime();

      const pullRes = await fetchApi("api/sync/response-reports/pull", {
        method: "POST",
        data: { last_sync: lastSync },
      });

      if (!pullRes.status) {
        console.error("[ResponseReportSync] Pull failed:", pullRes.message);
        return result;
      }

      const {
        reports = [],
        claims = [],
        claim_images = [],
      } = pullRes.data || {};

      // Save reports to device (LWW handled locally)
      for (const report of reports) {
        const local = await responseReportDeviceService.getReport(report.uuid);
        if (!local || this._serverIsNewer(local, report)) {
          await responseReportDeviceService.saveReport({
            ...report,
            synced: 1,
          });
          result.reports++;
        }
      }

      // Save claims
      for (const claim of claims) {
        await responseReportDeviceService.saveClaim({
          ...claim,
          synced: 1,
        });
        result.claims++;
      }

      // Save claim images (metadata only — actual images come from server URLs)
      for (const img of claim_images) {
        await responseReportDeviceService.saveClaimImage({
          ...img,
          response_claim_uuid: img.claim_uuid,
          synced: 1,
        });
        result.claim_images++;
      }

      await this._setLastSyncTime();
    } catch (e) {
      console.error("[ResponseReportSync] Pull error:", e);
    }

    return result;
  }

  // ─── Helpers ──────────────────────────────────────────────

  async _getUnsyncedReports() {
    if (!this.db.isInitialized) return [];
    const res = await this.db.safeQuery(
      "SELECT * FROM response_reports WHERE synced = 0",
      [],
    );
    return res.values || [];
  }

  async _getUnsyncedClaims() {
    if (!this.db.isInitialized) return [];
    const res = await this.db.safeQuery(
      "SELECT * FROM response_claims WHERE synced = 0",
      [],
    );
    return res.values || [];
  }

  async _getUnsyncedClaimImages() {
    if (!this.db.isInitialized) return [];
    const res = await this.db.safeQuery(
      "SELECT * FROM response_claim_images WHERE synced = 0",
      [],
    );
    return res.values || [];
  }

  async _markSynced(table, uuid) {
    try {
      await this.db.db.run(`UPDATE ${table} SET synced = 1 WHERE uuid = ?`, [
        uuid,
      ]);
    } catch (e) {
      console.error(`[ResponseReportSync] Mark synced failed (${table}):`, e);
    }
  }

  /**
   * Update local original_pdf_path without touching updated_at or synced.
   * Using updateReport() would reset synced=0, so we go direct.
   */
  async _updateLocalPdfPath(uuid, pdfPath) {
    try {
      await this.db.db.run(
        "UPDATE response_reports SET original_pdf_path = ? WHERE uuid = ?",
        [pdfPath, uuid],
      );
    } catch (e) {
      console.error("[ResponseReportSync] Update local PDF path failed:", e);
    }
  }

  _serverIsNewer(local, server) {
    const localTime = new Date(local.updated_at).getTime();
    const serverTime = new Date(server.updated_at).getTime();
    return serverTime > localTime;
  }

  async _getLastSyncTime() {
    try {
      const res = await this.db.db.query(
        "SELECT value FROM settings WHERE key = ?",
        ["last_sync_response_reports"],
      );
      return res.values?.[0]?.value || null;
    } catch {
      return null;
    }
  }

  async _setLastSyncTime() {
    const now = new Date().toISOString();
    try {
      await this.db.db.run(
        "INSERT OR REPLACE INTO settings (key, value, synced, updated_at) VALUES (?, ?, 1, ?)",
        ["last_sync_response_reports", now, now],
      );
    } catch (e) {
      console.error("[ResponseReportSync] Set last sync time failed:", e);
    }
  }
}

const responseReportSyncService = new ResponseReportSyncService();
export default responseReportSyncService;
