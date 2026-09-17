import { t } from '@/plugins/i18n'
/**
 * Response Report Device Service — SQLite layer
 *
 * מקביל ל-ResponseReportService.js (API layer).
 * כל פעולות ה-SQLite עבור דוחות תגובה, טענות ותמונות.
 * משמש רק ב-Native (Capacitor) לתמיכה אופליין.
 */
import databaseService from "./DatabaseService";

class ResponseReportDeviceService {
  get db() {
    return databaseService;
  }

  get isReady() {
    return databaseService.isInitialized;
  }

  // ─── Reports ──────────────────────────────────────────────

  async saveReport(report) {
    if (!this.isReady) return;
    await this.db.safeRun(
      `INSERT OR REPLACE INTO response_reports (
        uuid, user_id, title, file_name, client_name, phone, purpose,
        address, visit_date, revisit_date, editor_name, inspector_name,
        show_inspector_details, include_testimony, testimony_text,
        structure_description, structure_image, documents_reviewed, notes, client_signature,
        original_pdf_path, mode, status,
        claims_count, numbering_enabled, folder_uuid, synced, is_downloaded,
        created_at, updated_at, deleted_at
      ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        report.uuid,
        report.user_id,
        report.title,
        report.file_name || null,
        report.client_name || null,
        report.phone || null,
        report.purpose || null,
        report.address || null,
        report.visit_date || null,
        report.revisit_date || null,
        report.editor_name || null,
        report.inspector_name || null,
        report.show_inspector_details || 0,
        report.include_testimony || 0,
        report.testimony_text || null,
        report.structure_description || null,
        report.structure_image || null,
        report.documents_reviewed || null,
        report.notes || null,
        report.client_signature || null,
        report.original_pdf_path || null,
        report.mode || "ai",
        report.status || "draft",
        report.claims_count || 0,
        report.numbering_enabled !== undefined ? report.numbering_enabled : 1,
        report.folder_uuid || null,
        report.synced !== undefined ? report.synced : 1,
        report.is_downloaded !== undefined ? report.is_downloaded : 1,
        report.created_at,
        report.updated_at,
        report.deleted_at || null,
      ],
    );
  }

  async saveReports(reports) {
    if (!this.isReady) return;
    for (const report of reports) {
      await this.saveReport(report);
    }
  }

  async updateReport(uuid, data) {
    if (!this.isReady) return;
    const fields = [];
    const values = [];
    for (const [key, value] of Object.entries(data)) {
      fields.push(`${key} = ?`);
      values.push(value);
    }
    fields.push("synced = 0");
    fields.push("updated_at = ?");
    values.push(new Date().toISOString());
    values.push(uuid);
    await this.db.safeRun(
      `UPDATE response_reports SET ${fields.join(", ")} WHERE uuid = ?`,
      values,
    );
  }

  async deleteReport(uuid) {
    if (!this.isReady) return;
    await this.db.safeRun(
      `UPDATE response_reports SET deleted_at = ?, synced = 0 WHERE uuid = ?`,
      [new Date().toISOString(), uuid],
    );
  }

  async loadReports() {
    if (!this.isReady) return [];
    const result = await this.db.safeQuery(
      `SELECT * FROM response_reports WHERE deleted_at IS NULL AND is_downloaded = 1 ORDER BY created_at DESC`,
      [],
    );
    return result.values || [];
  }

  async getReport(uuid) {
    if (!this.isReady) return null;
    const result = await this.db.safeQuery(
      `SELECT * FROM response_reports WHERE uuid = ? AND deleted_at IS NULL`,
      [uuid],
    );
    return result.values?.[0] || null;
  }

  async getFullReport(uuid) {
    if (!this.isReady) return null;
    const report = await this.getReport(uuid);
    if (!report) return null;
    const claims = await this.loadClaims(uuid);
    // Load images and standards for each claim
    for (const claim of claims) {
      claim.images = await this.loadClaimImages(claim.uuid);
      claim.standards = await this.loadClaimStandards(claim.uuid);
    }
    return { report, claims };
  }

  // ─── Claims ───────────────────────────────────────────────

  async saveClaim(claim) {
    if (!this.isReady) return;
    await this.db.safeRun(
      `INSERT OR REPLACE INTO response_claims (
        uuid, response_report_id, response_report_uuid,
        type, content_text, content_image_path, response_text,
        location, custom_standard, display_order, status,
        has_cost, price_per_unit, quantity, unit,
        synced, created_at, updated_at, deleted_at
      ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        claim.uuid,
        claim.response_report_id || null,
        claim.response_report_uuid,
        claim.type || "text",
        claim.content_text || null,
        claim.content_image_path || null,
        claim.response_text || null,
        claim.location || null,
        claim.custom_standard || null,
        claim.display_order || 0,
        claim.status || "pending",
        claim.has_cost ? 1 : 0,
        claim.price_per_unit || 0,
        claim.quantity || 1,
        claim.unit || 'יחידה',
        claim.synced !== undefined ? claim.synced : 1,
        claim.created_at,
        claim.updated_at,
        claim.deleted_at || null,
      ],
    );
  }

  async saveClaims(claims) {
    if (!this.isReady) return;
    for (const claim of claims) {
      await this.saveClaim(claim);
    }
  }

  async updateClaim(claimUuid, data) {
    if (!this.isReady) return;
    // Extract standards and image_captions — stored in separate tables
    const { standards, image_captions, ...claimData } = data;
    const fields = [];
    const values = [];
    const CLAIM_COLUMNS = new Set([
      "content_text",
      "response_text",
      "location",
      "custom_standard",
      "has_cost",
      "price_per_unit",
      "quantity",
      "unit",
      "status",
      "display_order",
      "type",
      "content_image_path",
      "synced",
      "deleted_at",
    ]);
    for (const [key, value] of Object.entries(claimData)) {
      if (!CLAIM_COLUMNS.has(key)) continue;
      fields.push(`${key} = ?`);
      values.push(value);
    }
    fields.push("synced = 0");
    fields.push("updated_at = ?");
    values.push(new Date().toISOString());
    values.push(claimUuid);
    await this.db.safeRun(
      `UPDATE response_claims SET ${fields.join(", ")} WHERE uuid = ?`,
      values,
    );
    // Save standards separately if provided
    if (Array.isArray(standards)) {
      await this.saveClaimStandards(claimUuid, standards);
    }
    // Update image captions separately if provided
    if (Array.isArray(image_captions)) {
      for (const img of image_captions) {
        if (img.uuid) {
          await this.db.safeRun(
            `UPDATE response_claim_images SET caption = ?, synced = 0, updated_at = ? WHERE uuid = ?`,
            [img.caption || "", new Date().toISOString(), img.uuid],
          );
        }
      }
    }
  }

  async deleteClaim(claimUuid) {
    if (!this.isReady) return;
    await this.db.safeRun(`DELETE FROM response_claims WHERE uuid = ?`, [
      claimUuid,
    ]);
    await this.db.safeRun(
      `DELETE FROM response_claim_standards WHERE claim_uuid = ?`,
      [claimUuid],
    );
  }

  // ─── Claim Standards ──────────────────────────────────────

  async saveClaimStandards(claimUuid, standards) {
    if (!this.isReady) return;
    // Soft-sync: delete existing then re-insert
    await this.db.safeRun(
      `DELETE FROM response_claim_standards WHERE claim_uuid = ?`,
      [claimUuid],
    );
    const now = new Date().toISOString();
    for (const std of standards) {
      await this.db.safeRun(
        `INSERT OR REPLACE INTO response_claim_standards (
          uuid, claim_uuid, standard_uuid, standard_image,
          synced, created_at, updated_at, deleted_at
        ) VALUES (?, ?, ?, ?, 0, ?, ?, NULL)`,
        [
          std.uuid,
          claimUuid,
          std.standard_uuid || null,
          std.standard_image || null,
          now,
          now,
        ],
      );
    }
  }

  async loadClaimStandards(claimUuid) {
    if (!this.isReady) return [];
    const result = await this.db.safeQuery(
      `SELECT * FROM response_claim_standards WHERE claim_uuid = ? AND deleted_at IS NULL`,
      [claimUuid],
    );
    return result.values || [];
  }

  async loadClaims(reportUuid) {
    if (!this.isReady) return [];
    const result = await this.db.safeQuery(
      `SELECT * FROM response_claims WHERE response_report_uuid = ? AND deleted_at IS NULL ORDER BY display_order ASC`,
      [reportUuid],
    );
    return result.values || [];
  }

  async reorderClaims(reportUuid, claimUuids) {
    if (!this.isReady) return;
    for (let i = 0; i < claimUuids.length; i++) {
      await this.db.safeRun(
        `UPDATE response_claims SET display_order = ?, synced = 0 WHERE uuid = ?`,
        [i + 1, claimUuids[i]],
      );
    }
  }

  // ─── Claim Images ─────────────────────────────────────────

  async saveClaimImage(image) {
    if (!this.isReady) return;
    await this.db.safeRun(
      `INSERT OR REPLACE INTO response_claim_images (
        uuid, response_claim_id, response_claim_uuid,
        image_path, caption, display_order,
        synced, created_at, updated_at, deleted_at
      ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        image.uuid,
        image.response_claim_id || null,
        image.response_claim_uuid,
        image.image_path,
        image.caption || null,
        image.display_order || 0,
        image.synced !== undefined ? image.synced : 1,
        image.created_at,
        image.updated_at,
        image.deleted_at || null,
      ],
    );
  }

  async deleteClaimImage(imageUuid) {
    if (!this.isReady) return;
    await this.db.safeRun(
      `UPDATE response_claim_images SET deleted_at = ?, synced = 0 WHERE uuid = ?`,
      [new Date().toISOString(), imageUuid],
    );
  }

  async loadClaimImages(claimUuid) {
    if (!this.isReady) return [];
    const result = await this.db.safeQuery(
      `SELECT * FROM response_claim_images WHERE response_claim_uuid = ? AND deleted_at IS NULL ORDER BY display_order ASC`,
      [claimUuid],
    );
    return result.values || [];
  }
}

const responseReportDeviceService = new ResponseReportDeviceService();
export default responseReportDeviceService;
