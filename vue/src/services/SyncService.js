import { t } from '@/plugins/i18n'
import databaseService from "./DatabaseService";
import crudService from "./CRUDService";
import fileStorageService from "./FileStorageService";
import { Network } from "@capacitor/network";
import { Capacitor } from "@capacitor/core";
import { fetchApi } from "@/plugins/axios";
import { getApiBaseUrl } from "@/config/baseUrl";
import { useAuthStore } from "@/stores/auth";
import networkService from "./NetworkService";
import { useUploadStatus } from "@/composables/useUploadStatus";
import organizationFolderSyncService from "./OrganizationFolderSyncService";

/**
 * SyncService - מנגנון סנכרון דו-כיווני עם השרת
 *
 * תכונות:
 * - Two-way sync (שרת ⇄ מקומי)
 * - Conflict resolution מבוסס timestamp
 * - Retry mechanism עם backoff
 * - Batch sync לביצועים
 * - Network status monitoring
 * - שמירה חכמה: Web (שרת בלבד), Native+Online (שרת+מכשיר), Offline (מכשיר בלבד)
 */

class SyncService {
  constructor() {
    this.db = databaseService;
    this.crud = crudService;
    this.apiBaseUrl = getApiBaseUrl();
    this.syncInterval = null;
    this.isSyncing = false;
    this.maxRetries = 3;
    this.syncTables = [
      "reports",
      "users",
      "settings",
      "categories",
      "global_standards",
      "tags",
      "my_categories",
      "issues",
      "defects",
      "issue_standards",
      "issue_images",
    ]; // טבלאות לסנכרון
    this.platform = Capacitor.getPlatform();
    this.isInitialized = false;
  }

  async syncOrganizationFolders(phase = "pull") {
    const authStore = useAuthStore();
    const organizationId = authStore.user?.organization_id;
    if (!organizationId) {
      return { skipped: true, reason: "No organization" };
    }

    const statusResponse =
      await organizationFolderSyncService.getServerStatus();
    if (!statusResponse.status) {
      throw new Error(statusResponse.message || "Folder status failed");
    }

    if (statusResponse.data?.status !== "active") {
      await organizationFolderSyncService.refreshSnapshot(organizationId);
      return { skipped: true, reason: "Organization folders are pending" };
    }

    const localState = await organizationFolderSyncService.getLocalState(
      organizationId,
    );
    if (!localState.initialized) {
      await organizationFolderSyncService.refreshSnapshot(organizationId);
    }

    return organizationFolderSyncService.sync(organizationId, phase);
  }

  getLocalReportScope(authStore, alias = "") {
    const prefix = alias ? `${alias}.` : "";
    const organizationId = authStore.user?.organization_id;

    if (authStore.canViewAllReports && organizationId) {
      return {
        clause: `${prefix}organization_id = ?`,
        value: organizationId,
      };
    }

    return {
      clause: `${prefix}user_id = ?`,
      value: authStore.user?.id,
    };
  }

  async repairLegacyLocalReportOwnership(authStore) {
    const userId = authStore.user?.id;
    const organizationId = authStore.user?.organization_id;

    if (!authStore.canViewAllReports || !userId || !organizationId) return;

    await this.db.db.run(
      `UPDATE reports
       SET organization_id = ?
       WHERE organization_id IS NULL AND user_id = ?`,
      [organizationId, userId],
    );
  }

  /**
   * ========================================
   * רשימת כל הפונקציות בקובץ (73 פונקציות)
   * ========================================
   *
   * 1. constructor()
   * 2. initialize()
   * 3. startAutoSync()
   * 4. stopAutoSync()
   * 5. syncAll()
   * 6. syncTable()
   * 7. syncReports()
   * 8. syncIssues()
   * 9. getFullLocalIssue()
   * 10. getIssuesReconciliationPlan()
   * 11. downloadImageToLocal()
   * 12. updateLocalIssue()
   * 13. getReconciliationPlan()
   * 14. checkConflict()
   * 15. updateLocalReport()
   * 16. deleteLocalReport()
   * 17. syncCategories()
   * 18. syncMyCategories()
   * 19. syncGlobalStandards()
   * 20. pullUserProfile()
   * 21. pushLocalChanges()
   * 22. pullServerChanges()
   * 23. resolveConflict()
   * 24. markAsSynced()
   * 25. getLastSyncTime()
   * 26. updateLastSyncTime()
   * 27. sendToServer()
   * 28. manualSync()
   * 29. getSyncStatus()
   * 30. saveReport()
   * 31. updateReport()
   * 32. deleteReport()
   * 33. saveReportToServer()
   * 34. updateReportOnServer()
   * 35. deleteReportOnServer()
   * 36. saveReportToDevice()
   * 37. updateReportOnDevice()
   * 38. deleteReportOnDevice()
   * 39. saveIssue()
   * 40. updateIssue()
   * 41. deleteIssue()
   * 42. saveIssueToServer()
   * 43. updateIssueOnServer()
   * 44. deleteIssueOnServer()
   * 45. ensureReportCategoryExists()
   * 46. saveGlobalCategory()
   * 47. saveIssueToDevice()
   * 48. updateIssueOnDevice()
   * 49. deleteIssueOnDevice()
   * 50. loadMyCategories()
   * 51. saveMyCategory()
   * 52. updateMyCategory()
   * 53. deleteMyCategory()
   * 54. loadMyCategoriesFromServer()
   * 55. saveMyCategoryToServer()
   * 56. updateMyCategoryOnServer()
   * 57. deleteMyCategoryOnServer()
   * 58. loadMyCategoriesFromDevice()
   * 59. saveMyCategoryToDevice()
   * 60. updateMyCategoryOnDevice()
   * 61. deleteMyCategoryOnDevice()
   * 62. isConnectedToNetwork()
   * 63. getRecordId()
   * 64. getPendingIssuesCount()
   * 65. saveImageOffline()
   * 66. syncPendingImages()
   * 67. syncImageToServer()
   * 68. getPendingImagesCount()
   * 69. loadReport()
   * 70. getFullReport()
   * 71. loadIssues()
   * 72. loadReports()
   * 73. loadStandards()
   * ========================================
   */

  /**
   * אתחול SyncService
   */
  async initialize() {
    if (this.isInitialized) {
      return;
    }

    try {
      console.log("Initializing SyncService...");

      // אתחול DB אם Native
      if (this.platform !== "web") {
        await this.db.ensureInitialized();
      }

      this.isInitialized = true;
      console.log("SyncService initialized successfully");
    } catch (error) {
      console.error("Error initializing SyncService:", error);
      throw error;
    }
  }

  /**
   * סנכרון ראשוני בהתחברות - משיכת תקנים, קטגוריות ותגיות
   * מתבצע באופליין בלבד (Native) אחרי התחברות ראשונה
   */
  async initialSync() {
    // Web: לא צריך סנכרון
    if (this.platform === "web") {
      console.log("[Initial Sync] Web platform - no sync needed");
      return { success: true, message: "Web mode" };
    }

    try {
      console.log("[Initial Sync] ========== Starting Initial Sync ==========");

      await this.db.ensureInitialized();

      const results = {
        categories: null,
        standards: null,
        tags: null,
        errors: [],
      };

      // משיכת קטגוריות גלובליות
      try {
        console.log("[Initial Sync] Syncing categories...");
        results.categories = await this.syncCategories();
      } catch (error) {
        console.error("[Initial Sync] Categories error:", error);
        results.errors.push(`Categories: ${error.message}`);
      }

      // משיכת תקנים גלובליים
      try {
        console.log("[Initial Sync] Syncing global standards...");
        results.standards = await this.syncGlobalStandards();
      } catch (error) {
        console.error("[Initial Sync] Global standards error:", error);
        results.errors.push(`Standards: ${error.message}`);
      }

      // משיכת תגיות
      try {
        console.log("[Initial Sync] Syncing tags...");
        results.tags = await this.syncTags();
      } catch (error) {
        console.error("[Initial Sync] Tags error:", error);
        results.errors.push(`Tags: ${error.message}`);
      }

      // משיכת אזורים
      try {
        console.log("[Initial Sync] Syncing areas...");
        results.areas = await this.syncAreas();
      } catch (error) {
        console.error("[Initial Sync] Areas error:", error);
        results.errors.push(`Areas: ${error.message}`);
      }

      console.log("[Initial Sync] ========== Initial Sync Complete ==========");
      console.log("[Initial Sync] Results:", results);

      return {
        success: results.errors.length === 0,
        results,
        errors: results.errors,
      };
    } catch (error) {
      console.error("[Initial Sync] Fatal error:", error);
      return {
        success: false,
        message: error.message,
        errors: [error.message],
      };
    }
  }

  /**
   * התחלת מעקב אחר חיבור לאינטרנט וסנכרון אוטומטי
   *
   * Slim Sync: אין יותר סנכרון תקופתי (setInterval) — סנכרון מתבצע רק
   * בהתחברות (handleLoginSync) ובמעבר חזרה לאונליין (network listener).
   * לעולם לא נמשכים דוחות חדשים אוטומטית.
   */
  async startAutoSync() {
    try {
      // בדיקת סטטוס רשת
      const status = await Network.getStatus();
      console.log("Network status:", status);

      // האזנה לשינויים בחיבור — סנכרון ממוקד בעת חזרה לאונליין
      Network.addListener("networkStatusChange", async (status) => {
        console.log("Network status changed:", status);
        if (status.connected && !this.isSyncing) {
          await this.syncAll();
        }
      });

      console.log("Auto-sync started (network listener only, no interval)");
    } catch (error) {
      console.error("Error starting auto-sync:", error);
    }
  }

  /**
   * עצירת סנכרון אוטומטי
   */
  stopAutoSync() {
    if (this.syncInterval) {
      clearInterval(this.syncInterval);
      this.syncInterval = null;
      console.log("Auto-sync stopped");
    }
    Network.removeAllListeners();
  }

  /**
   * ========================================
   * חישוב Delta - READ ONLY (Slim Sync)
   * ========================================
   *
   * בודק האם יש מה לסנכרן מבלי לבצע שום כתיבה ל-DB או הורדה.
   * משמש את לוגיקת ההתחברות כדי להחליט אם להציג overlay סנכרון בכלל.
   *
   * מחזיר:
   *   { dependencies: { toUpdate: [] }, reports: { toSync: [uuid...] }, total: number }
   *
   * חשוב: נספרים רק דוחות שכבר הורדו למכשיר (is_downloaded=1) +
   * דוחות מקומיים שטרם נשלחו לשרת (synced=0). לעולם לא נספרים דוחות
   * חדשים מהשרת - הורדה היא יזומה בלבד (downloadReportToDevice).
   */
  /**
   * ========================================
   * שליפת כל העמודים מנקודת קצה של Delta (Cursor Pagination)
   * ========================================
   *
   * מבצע לולאה על endpoint שתומך ב-cursor/limit ומאחד את כל העמודים
   * לתשובה אחת בעלת אותו מבנה כמו קריאה בודדת:
   *   { status, data: { all, to_download, to_update, total } }
   *
   * @param {string} endpoint - נתיב ה-API (POST)
   * @param {Object} baseData - גוף הבקשה הקבוע (ללא limit/cursor)
   * @param {number} pageSize - גודל עמוד (ברירת מחדל 100)
   */
  async fetchAllPages(endpoint, baseData = {}, pageSize = 100) {
    const all = [];
    const toDownload = [];
    const toUpdate = [];
    let cursor = 0;
    let hasMore = true;
    let guard = 0;

    while (hasMore && guard < 1000) {
      guard++;
      const resp = await fetchApi(endpoint, {
        method: "POST",
        data: { ...baseData, limit: pageSize, cursor },
      });

      if (!resp.status) {
        return {
          status: false,
          message: resp.message,
          data: {
            all,
            to_download: toDownload,
            to_update: toUpdate,
            total: all.length,
          },
        };
      }

      const d = resp.data || {};
      const page = Array.isArray(d.all) ? d.all : [];
      all.push(...page);
      if (Array.isArray(d.to_download)) toDownload.push(...d.to_download);
      if (Array.isArray(d.to_update)) toUpdate.push(...d.to_update);

      hasMore = d.has_more === true;
      if (d.next_cursor !== undefined && d.next_cursor !== null) {
        cursor = d.next_cursor;
      }

      // הגנה: אם השרת לא מחזיר עמודים (תאימות לאחור) — עוצרים אחרי עמוד אחד
      if (page.length === 0) break;
    }

    return {
      status: true,
      data: {
        all,
        to_download: toDownload,
        to_update: toUpdate,
        total: all.length,
      },
    };
  }

  /**
   * משיכת תקלות מלאות מהשרת ב-batches (limit 50 לכל בקשה).
   * מונע payload ענק כשמושכים דוח עם הרבה תקלות.
   *
   * @param {string[]} uuids - רשימת UUIDs של תקלות למשיכה
   * @param {string|null} reportUuid - סינון אופציונלי לדוח בודד
   * @param {number} chunkSize - גודל batch (ברירת מחדל 50)
   * @returns {Promise<Object[]>} רשימת תקלות מלאות
   */
  async pullIssuesInChunks(uuids, reportUuid = null, chunkSize = 50) {
    const all = [];
    for (let i = 0; i < uuids.length; i += chunkSize) {
      const chunk = uuids.slice(i, i + chunkSize);
      const data = { uuids: chunk };
      if (reportUuid) data.report_uuid = reportUuid;

      const resp = await fetchApi("api/sync/issues/pull", {
        method: "POST",
        data,
      });

      if (resp.status && Array.isArray(resp.data)) {
        all.push(...resp.data);
      }
    }
    return all;
  }

  async calculateDelta() {
    const result = {
      dependencies: { toUpdate: [] },
      reports: { toSync: [], toPush: 0 },
      issues: { toPush: 0 },
      reportCategories: { toPush: 0 },
      images: { toPush: 0 },
      reorder: { pending: 0 },
      folders: { structurePending: 0, assignmentPending: 0, toPull: 0 },
      total: 0,
    };

    if (this.platform === "web") {
      return result;
    }

    try {
      await this.db.ensureInitialized();

      const authStore = useAuthStore();
      const userId = authStore.user?.id;
      if (!userId) {
        return result;
      }

      await this.repairLegacyLocalReportOwnership(authStore);
      const reportScope = this.getLocalReportScope(authStore);

      // דוחות שהורדו למכשיר בלבד
      const localResult = await this.db.db.query(
        `SELECT uuid, updated_at, current_user_pdf_record_uuid FROM reports WHERE ${reportScope.clause} AND is_downloaded = 1 AND deleted_at IS NULL`,
        [reportScope.value],
      );
      const localReports = localResult.values || [];
      const localUuids = localReports.map((r) => r.uuid);
      const localTimestamps = {};
      const localPdfRecordUuids = {};
      localReports.forEach((r) => {
        localTimestamps[r.uuid] = r.updated_at;
        localPdfRecordUuids[r.uuid] = r.current_user_pdf_record_uuid || null;
      });

      // ספירת שינויים מקומיים שטרם נשלחו (Push)
      const unsyncedResult = await this.db.db.query(
        `SELECT COUNT(*) as cnt FROM reports WHERE ${reportScope.clause} AND synced = 0`,
        [reportScope.value],
      );
      const unsyncedCount =
        unsyncedResult.values?.[0]?.cnt ?? unsyncedResult.values?.[0]?.[0] ?? 0;

      // ספירת תקלות מקומיות שטרם נשלחו (כולל עריכות אופליין של תקלות)
      // חשוב: בלי זה עריכת תקלה במצב אופליין לא תיספר ב-delta והדחיפה לא תתבצע בעלייה לאוויר.
      const unsyncedIssuesResult = await this.db.db.query(
        "SELECT COUNT(*) as cnt FROM issues WHERE synced = 0",
      );
      const unsyncedIssuesCount =
        unsyncedIssuesResult.values?.[0]?.cnt ??
        unsyncedIssuesResult.values?.[0]?.[0] ??
        0;

      // ספירת דוחות שמושפעים מתקלות ממתינות (לתצוגת הדלתא)
      const affectedReportsResult = await this.db.db.query(
        "SELECT COUNT(DISTINCT report_uuid) as cnt FROM issues WHERE synced = 0 AND deleted_at IS NULL",
      );
      const affectedReportsCount =
        affectedReportsResult.values?.[0]?.cnt ??
        affectedReportsResult.values?.[0]?.[0] ??
        0;

      // ספירת קטגוריות-דוח מקומיות שטרם נשלחו
      const unsyncedReportCatsResult = await this.db.db.query(
        "SELECT COUNT(*) as cnt FROM report_categories WHERE synced = 0",
      );
      const unsyncedReportCatsCount =
        unsyncedReportCatsResult.values?.[0]?.cnt ??
        unsyncedReportCatsResult.values?.[0]?.[0] ??
        0;

      // ספירת תמונות תקלות שטרם הועלו לשרת
      const unsyncedImagesResult = await this.db.db.query(
        "SELECT COUNT(*) as cnt FROM issue_images WHERE synced = 0",
      );
      const unsyncedImagesCount =
        unsyncedImagesResult.values?.[0]?.cnt ??
        unsyncedImagesResult.values?.[0]?.[0] ??
        0;

      // פעולות drag & drop שנשמרו אופליין וממתינות לניקוז לשרת.
      // בלי הספירה הזו delta.total נשאר 0 כשהסידור הוא השינוי היחיד,
      // ולכן מסך הסנכרון ו-syncAll כלל לא מופעלים במעבר לאונליין.
      const pendingReorderResult = await this.db.db.query(
        `SELECT COUNT(*) as cnt
         FROM sync_queue q
         WHERE
           (q.operation = 'REORDER_CATEGORIES' AND EXISTS (
             SELECT 1 FROM reports r
             WHERE r.uuid = q.record_uuid AND ${
               this.getLocalReportScope(authStore, "r").clause
             }
           )) OR
           (q.operation = 'REORDER_ISSUES' AND EXISTS (
             SELECT 1 FROM report_categories rc
             JOIN reports r ON r.uuid = rc.report_uuid
             WHERE rc.uuid = q.record_uuid AND ${
               this.getLocalReportScope(authStore, "r").clause
             }
           )) OR
           (q.operation = 'REORDER_IMAGES' AND EXISTS (
             SELECT 1 FROM issues i
             JOIN reports r ON r.uuid = i.report_uuid
               WHERE i.uuid = q.record_uuid AND ${
                 this.getLocalReportScope(authStore, "r").clause
               }
           ))`,
        [reportScope.value, reportScope.value, reportScope.value],
      );
      const pendingReorderCount =
        pendingReorderResult.values?.[0]?.cnt ??
        pendingReorderResult.values?.[0]?.[0] ??
        0;

      const organizationId = authStore.user?.organization_id;
      if (organizationId) {
        try {
          const [
            structurePending,
            assignmentPending,
            localFolderState,
            statusResponse,
          ] = await Promise.all([
            organizationFolderSyncService.pendingCount(
              organizationId,
              "structure",
            ),
            organizationFolderSyncService.pendingCount(
              organizationId,
              "assignments",
            ),
            organizationFolderSyncService.getLocalState(organizationId),
            organizationFolderSyncService.getServerStatus(),
          ]);
          result.folders.structurePending = structurePending;
          result.folders.assignmentPending = assignmentPending;

          const serverFolderState = statusResponse.status
            ? statusResponse.data
            : null;
          if (
            serverFolderState?.status === "active" &&
            (!localFolderState.initialized ||
              Number(serverFolderState.latest_revision) >
                Number(localFolderState.latest_revision))
          ) {
            result.folders.toPull = 1;
          }
        } catch (error) {
          console.warn("[calculateDelta] folder delta failed:", error.message);
        }
      }

      const localPendingPush =
        Number(unsyncedCount || 0) +
        Number(unsyncedIssuesCount || 0) +
        Number(unsyncedReportCatsCount || 0);

      // Delta מהשרת - נסנן רק לדוחות שכבר קיימים אצלנו (is_downloaded=1)
      if (localUuids.length > 0) {
        try {
          const deltaResponse = await this.fetchAllPages(
            "api/sync/reports/delta",
            {
              user_id: userId,
              local_uuids: localUuids,
              local_timestamps: localTimestamps,
              local_pdf_record_uuids: localPdfRecordUuids,
            },
          );

          if (deltaResponse.status) {
            const toUpdate = Array.isArray(deltaResponse.data?.to_update)
              ? deltaResponse.data.to_update
              : [];
            // רק דוחות שבאמת הורדנו - לא מושכים דוחות חדשים אוטומטית
            result.reports.toSync = toUpdate.filter((uuid) =>
              localUuids.includes(uuid),
            );
          }
        } catch (e) {
          console.warn("[calculateDelta] reports delta failed:", e.message);
        }
      }

      // עדכון ספירות לפי סוג
      result.reports.toPush = Number(unsyncedCount || 0);
      result.reports.withPendingIssues = Number(affectedReportsCount || 0);
      result.issues.toPush = Number(unsyncedIssuesCount || 0);
      result.reportCategories.toPush = Number(unsyncedReportCatsCount || 0);
      result.images.toPush = Number(unsyncedImagesCount || 0);
      result.reorder.pending = Number(pendingReorderCount || 0);

      result.total =
        result.reports.toSync.length +
        localPendingPush +
        Number(unsyncedImagesCount || 0) +
        result.reorder.pending +
        result.folders.structurePending +
        result.folders.assignmentPending +
        result.folders.toPull;

      console.log(
        `[calculateDelta] reportsToSync=${result.reports.toSync.length}, unsyncedReports=${unsyncedCount}, unsyncedIssues=${unsyncedIssuesCount}, unsyncedReportCats=${unsyncedReportCatsCount}, unsyncedImages=${unsyncedImagesCount}, pendingReorders=${pendingReorderCount}, pendingFolderStructure=${result.folders.structurePending}, pendingFolderAssignments=${result.folders.assignmentPending}, folderPull=${result.folders.toPull}, total=${result.total}`,
      );
    } catch (error) {
      console.error("[calculateDelta] Error:", error);
    }

    return result;
  }

  /**
   * ========================================
   * סנכרון תלויות בלבד (Slim Sync)
   * ========================================
   *
   * מסנכרן רק את הנתונים הגלובליים הדרושים לעבודה אופליין:
   * קטגוריות, תקנים, תגיות, אזורים, קטגוריות מותאמות אישית.
   * לא מוריד דוחות / תקלות / תמונות. משמש בהתחברות ראשונה במכשיר חדש.
   *
   * @param {Function} onProgress - callback: (stepId, status) => void
   */
  async syncDependenciesOnly(onProgress = null) {
    const updateProgress = (stepId, status) => {
      if (onProgress && typeof onProgress === "function") {
        onProgress(stepId, status);
      }
    };

    if (this.platform === "web") {
      return { success: true, message: "Web mode" };
    }

    const results = { errors: [] };

    try {
      await this.db.ensureInitialized();

      const isOnline = await this.isConnectedToNetwork();
      if (!isOnline) {
        return { success: false, message: "No connection" };
      }

      try {
        results.folders = await this.syncOrganizationFolders("pull");
      } catch (error) {
        results.errors.push(`Folders: ${error.message}`);
      }

      // קטגוריות גלובליות
      updateProgress("categories", "in-progress");
      try {
        results.categories = await this.syncCategories();
        updateProgress("categories", "completed");
      } catch (error) {
        updateProgress("categories", "error");
        results.errors.push(`Categories: ${error.message}`);
      }

      // תקנים גלובליים
      updateProgress("standards", "in-progress");
      try {
        results.standards = await this.syncGlobalStandards();
        updateProgress("standards", "completed");
      } catch (error) {
        updateProgress("standards", "error");
        results.errors.push(`Standards: ${error.message}`);
      }

      // תגיות
      updateProgress("tags", "in-progress");
      try {
        results.tags = await this.syncTags();
        updateProgress("tags", "completed");
      } catch (error) {
        updateProgress("tags", "error");
        results.errors.push(`Tags: ${error.message}`);
      }

      // אזורים
      updateProgress("areas", "in-progress");
      try {
        results.areas = await this.syncAreas();
        updateProgress("areas", "completed");
      } catch (error) {
        updateProgress("areas", "error");
        results.errors.push(`Areas: ${error.message}`);
      }

      // קטגוריות מותאמות אישית (נדרשות ליצירת דוחות אופליין)
      updateProgress("my_categories", "in-progress");
      try {
        results.my_categories = await this.syncMyCategories();
        updateProgress("my_categories", "completed");
      } catch (error) {
        updateProgress("my_categories", "error");
        results.errors.push(`My Categories: ${error.message}`);
      }

      console.log("[syncDependenciesOnly] Completed:", results);
    } catch (error) {
      console.error("[syncDependenciesOnly] Fatal error:", error);
      results.errors.push(error.message);
    }

    return {
      success: results.errors.length === 0,
      results,
      errors: results.errors,
    };
  }

  /**
   * ========================================
   * הורדת דוח בודד למכשיר (On-Demand Download)
   * ========================================
   *
   * מושך את הדוח, הקטגוריות שלו, והתקלות (כולל תמונות) ומסמן is_downloaded=1.
   * משמש את אייקון הענן ב-FolderView. לעולם לא נקרא אוטומטית.
   *
   * @param {string} reportUuid - UUID של הדוח להורדה
   * @param {Function} onProgress - callback: (phase, current, total) => void
   *   phase: 'report' | 'categories' | 'issues' | 'done'
   * @returns {Promise<{ success: boolean, issuesCount: number, error?: string }>}
   */
  async downloadReportToDevice(reportUuid, onProgress = null) {
    // ב-Web אין SQLite — דוחות תמיד נחשבים "מורדים"
    if (!Capacitor.isNativePlatform()) {
      return { success: true, issuesCount: 0 };
    }

    await this.db.ensureInitialized();

    const report = (phase, current = 0, total = 0) => {
      if (typeof onProgress === "function") onProgress(phase, current, total);
    };

    try {
      // ── שלב 1: הורדת הדוח עצמו ──
      report("report", 0, 1);
      const reportResponse = await fetchApi("api/sync/reports/pull", {
        method: "POST",
        data: { uuids: [reportUuid] },
      });

      if (
        !reportResponse.status ||
        !reportResponse.data ||
        reportResponse.data.length === 0
      ) {
        throw new Error("Report not found on server");
      }

      await this.updateLocalReport(reportResponse.data[0]);

      // סימון הדוח כמורד למכשיר
      await this.db.db.run(
        `UPDATE reports SET is_downloaded = 1 WHERE uuid = ?`,
        [reportUuid],
      );
      report("report", 1, 1);

      // ── שלב 2: הורדת קטגוריות הדוח ──
      report("categories", 0, 1);
      const catResponse = await fetchApi("api/sync/report-categories/delta", {
        method: "POST",
        data: { report_uuids: [reportUuid] },
      });

      if (catResponse.status && catResponse.data) {
        const serverCategories = catResponse.data.all || [];
        for (const cat of serverCategories) {
          const existsCat = await this.db.db.query(
            `SELECT uuid FROM report_categories WHERE uuid = ?`,
            [cat.uuid],
          );
          if (existsCat.values && existsCat.values.length > 0) {
            await this.db.db.run(
              `UPDATE report_categories
               SET name = ?, icon = ?, display_order = ?, updated_at = ?, deleted_at = ?, synced = 1
               WHERE uuid = ?`,
              [
                cat.name,
                cat.icon || null,
                cat.display_order ?? 0,
                cat.updated_at,
                cat.deleted_at || null,
                cat.uuid,
              ],
            );
          } else {
            await this.db.db.run(
              `INSERT INTO report_categories
               (uuid, report_uuid, name, icon, display_order, synced, created_at, updated_at, deleted_at)
               VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)`,
              [
                cat.uuid,
                cat.report_uuid,
                cat.name,
                cat.icon || null,
                cat.display_order ?? 0,
                cat.created_at,
                cat.updated_at,
                cat.deleted_at || null,
              ],
            );
          }
        }
      }
      report("categories", 1, 1);

      // ── שלב 3: רשימת התקלות של הדוח ──
      const deltaResponse = await this.fetchAllPages("api/sync/issues/delta", {
        report_uuids: [reportUuid],
        local_uuids: [],
      });

      const allIssues =
        deltaResponse.status && deltaResponse.data?.all
          ? deltaResponse.data.all
          : [];
      const issueUuids = allIssues
        .filter((i) => !i.deleted_at)
        .map((i) => i.uuid);

      const total = issueUuids.length;
      report("issues", 0, total);

      if (total > 0) {
        // ── שלב 4: משיכת התקלות המלאות (כולל תמונות) ── ב-batches של 50
        const serverIssues = await this.pullIssuesInChunks(
          issueUuids,
          reportUuid,
        );

        // עיבוד עם בריכת קונקרנטיות = 5 (הורדת תמונות מקבילית)
        const CONCURRENCY = 5;
        let index = 0;
        let done = 0;

        const worker = async () => {
          while (index < serverIssues.length) {
            const current = serverIssues[index++];
            try {
              await this.updateLocalIssue(current);
            } catch (e) {
              console.error(
                `[downloadReportToDevice] Failed issue ${current.uuid}:`,
                e,
              );
            }
            done++;
            report("issues", done, total);
          }
        };

        const workers = [];
        for (let i = 0; i < Math.min(CONCURRENCY, serverIssues.length); i++) {
          workers.push(worker());
        }
        await Promise.all(workers);
      }

      report("done", total, total);
      console.log(
        `[downloadReportToDevice] ✅ Report ${reportUuid} downloaded (${total} issues)`,
      );

      return { success: true, issuesCount: total };
    } catch (error) {
      console.error(
        `[downloadReportToDevice] Error downloading ${reportUuid}:`,
        error,
      );
      return { success: false, issuesCount: 0, error: error.message };
    }
  }

  /**
   * ========================================
   * סנכרון דוח בודד מול השרת
   * ========================================
   *
   * דוחף שינויים מקומיים (דוח + קטגוריות + תקלות) ומושך גרסה מעודכנת מהשרת.
   * אינו מוריד דוחות חדשים ואינו מעדכן תלויות גלובליות.
   *
   * @param {string} reportUuid - UUID של הדוח
   * @param {Function} onProgress - callback: (stepId, status, detail?) => void
   *   stepId: 'push' | 'report' | 'categories' | 'issues' | 'images'
   *   status: 'pending' | 'in-progress' | 'completed' | 'error'
   *   detail: { label, current, total } (אופציונלי)
   */
  async syncReportById(reportUuid, onProgress = null) {
    if (!Capacitor.isNativePlatform()) {
      return { success: true };
    }

    await this.db.ensureInitialized();

    const emit = (stepId, status, detail) => {
      if (typeof onProgress === "function") onProgress(stepId, status, detail);
    };

    try {
      const isOnline = await this.isConnectedToNetwork();
      if (!isOnline) return { success: false, error: "No connection" };

      // ── שלב 1: דחיפת שינויים מקומיים ──
      emit("push", "in-progress");

      // דוח עצמו (אם לא מסונכרן)
      const unsyncedReport = await this.db.db.query(
        "SELECT * FROM reports WHERE uuid = ? AND synced = 0",
        [reportUuid],
      );
      if (unsyncedReport.values?.length > 0) {
        try {
          await fetchApi("api/sync/reports/push", {
            method: "POST",
            data: { reports: [unsyncedReport.values[0]] },
          });
          await this.db.db.run("UPDATE reports SET synced = 1 WHERE uuid = ?", [
            reportUuid,
          ]);
        } catch (e) {
          console.warn("[syncReportById] Failed to push report:", e.message);
        }
      }

      // קטגוריות הדוח (אם לא מסונכרנות)
      const unsyncedCats = await this.db.db.query(
        "SELECT * FROM report_categories WHERE report_uuid = ? AND synced = 0",
        [reportUuid],
      );
      if (unsyncedCats.values?.length > 0) {
        const categoriesToPush = unsyncedCats.values.map((cat) => ({
          uuid: cat.uuid,
          report_uuid: cat.report_uuid,
          name: cat.name,
          icon: cat.icon || null,
          display_order: cat.display_order ?? 0,
          created_at: cat.created_at,
          updated_at: cat.updated_at,
          deleted_at: cat.deleted_at || null,
        }));
        try {
          const catPushResp = await fetchApi(
            "api/sync/report-categories/push",
            { method: "POST", data: { categories: categoriesToPush } },
          );
          if (catPushResp.status) {
            for (const cat of unsyncedCats.values) {
              await this.db.db.run(
                "UPDATE report_categories SET synced = 1 WHERE uuid = ?",
                [cat.uuid],
              );
            }
          }
        } catch (e) {
          console.warn(
            "[syncReportById] Failed to push categories:",
            e.message,
          );
        }
      }

      // תקלות הדוח (אם לא מסונכרנות)
      const unsyncedIssuesResult = await this.db.db.query(
        "SELECT * FROM issues WHERE report_uuid = ? AND synced = 0",
        [reportUuid],
      );
      const unsyncedIssues = unsyncedIssuesResult.values || [];
      const N = unsyncedIssues.length;
      if (N > 0) {
        const issuesToPush = [];
        for (let i = 0; i < N; i++) {
          emit("push", "in-progress", {
            label: unsyncedIssues[i].name || "",
            current: i + 1,
            total: N,
          });
          const fullIssue = await this.getFullLocalIssue(unsyncedIssues[i]);
          issuesToPush.push(fullIssue);
        }
        try {
          const pushResp = await fetchApi("api/sync/issues/push", {
            method: "POST",
            data: { issues: issuesToPush },
          });
          if (pushResp.status) {
            const failedUuids = new Set();
            if (pushResp.data?.errors?.length > 0) {
              for (const error of pushResp.data.errors) {
                const match = error.match(/Issue ([a-f0-9-]{36}):/i);
                if (match) failedUuids.add(match[1]);
              }
            }
            for (const issue of issuesToPush) {
              if (!failedUuids.has(issue.uuid)) {
                await this.db.db.run(
                  "UPDATE issues SET synced = 1 WHERE uuid = ?",
                  [issue.uuid],
                );
                await this.db.db.run(
                  "UPDATE defects SET synced = 1 WHERE issue_uuid = ?",
                  [issue.uuid],
                );
                await this.db.db.run(
                  "UPDATE issue_images SET synced = 1 WHERE issue_uuid = ? AND deleted_at IS NOT NULL",
                  [issue.uuid],
                );
                await this.db.db.run(
                  "UPDATE issue_standards SET synced = 1 WHERE issue_uuid = ? AND deleted_at IS NOT NULL",
                  [issue.uuid],
                );
              }
            }
          }
        } catch (e) {
          console.warn("[syncReportById] Failed to push issues:", e.message);
        }
      }
      // העלאת תמונות בינארי לפני משיכה — כך שה-updateLocalIssue יראה image_path תקין בשרת
      const pendingBinaryImagesResult = await this.db.db.query(
        `SELECT ii.* FROM issue_images ii
         JOIN issues iss ON ii.issue_uuid = iss.uuid
         WHERE iss.report_uuid = ? AND ii.synced = 0 AND ii.deleted_at IS NULL
         ORDER BY ii.created_at ASC`,
        [reportUuid],
      );
      const pendingBinaryImages = pendingBinaryImagesResult.values || [];
      if (pendingBinaryImages.length > 0) {
        const totalBinaryImages = pendingBinaryImages.length;
        emit("push", "in-progress", {
          label: t('common.images'),
          current: 0,
          total: totalBinaryImages,
        });
        for (let imgIdx = 0; imgIdx < pendingBinaryImages.length; imgIdx++) {
          emit("push", "in-progress", {
            label: t('common.image'),
            current: imgIdx + 1,
            total: totalBinaryImages,
          });
          try {
            await this._uploadImageBinary(pendingBinaryImages[imgIdx]);
          } catch (e) {
            console.warn(
              "[syncReportById] Image binary upload failed:",
              e.message,
            );
          }
        }
      }
      emit("push", "completed");

      // ── שלב 2: משיכת נתוני הדוח מהשרת ──
      emit("report", "in-progress");
      const reportResponse = await fetchApi("api/sync/reports/pull", {
        method: "POST",
        data: { uuids: [reportUuid] },
      });
      if (reportResponse.status && reportResponse.data?.length > 0) {
        await this.updateLocalReport(reportResponse.data[0]);
      }
      emit("report", "completed");

      // ── שלב 3: משיכת קטגוריות הדוח מהשרת ──
      emit("categories", "in-progress");
      const catResponse = await fetchApi("api/sync/report-categories/delta", {
        method: "POST",
        data: { report_uuids: [reportUuid] },
      });
      if (catResponse.status && catResponse.data) {
        const serverCategories = catResponse.data.all || [];
        for (const cat of serverCategories) {
          const existsCat = await this.db.db.query(
            "SELECT uuid FROM report_categories WHERE uuid = ?",
            [cat.uuid],
          );
          if (existsCat.values?.length > 0) {
            await this.db.db.run(
              "UPDATE report_categories SET name = ?, icon = ?, display_order = ?, updated_at = ?, deleted_at = ?, synced = 1 WHERE uuid = ?",
              [
                cat.name,
                cat.icon || null,
                cat.display_order ?? 0,
                cat.updated_at,
                cat.deleted_at || null,
                cat.uuid,
              ],
            );
          } else {
            await this.db.db.run(
              "INSERT INTO report_categories (uuid, report_uuid, name, icon, display_order, synced, created_at, updated_at, deleted_at) VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)",
              [
                cat.uuid,
                cat.report_uuid,
                cat.name,
                cat.icon || null,
                cat.display_order ?? 0,
                cat.created_at,
                cat.updated_at,
                cat.deleted_at || null,
              ],
            );
          }
        }
      }
      emit("categories", "completed");

      // ── שלב 4: משיכת תקלות מהשרת — השוואת timestamps (LWW) ──
      emit("issues", "in-progress");

      // שליחת UUIDs + timestamps מקומיים לדלתא — רק מה שהשרת עדכן יותר יגיע
      const localIssuesForDelta = await this.db.db.query(
        "SELECT uuid, updated_at, synced, deleted_at FROM issues WHERE report_uuid = ? AND deleted_at IS NULL",
        [reportUuid],
      );
      const localIssuesList = localIssuesForDelta.values || [];
      const localIssueUuids = localIssuesList.map((i) => i.uuid);
      const localIssueTimestamps = {};
      localIssuesList.forEach((i) => {
        localIssueTimestamps[i.uuid] = i.updated_at;
      });

      const deltaResponse = await this.fetchAllPages("api/sync/issues/delta", {
        report_uuids: [reportUuid],
        local_uuids: localIssueUuids,
        local_timestamps: localIssueTimestamps,
      });
      const allServerIssues =
        deltaResponse.status && deltaResponse.data?.all
          ? deltaResponse.data.all
          : [];

      // תכנית פיוס — LWW: מה לשלוף, מה למחוק מקומית
      const reconciliationPlan = await this.getIssuesReconciliationPlan(
        allServerIssues,
      );
      const issueUuidsToFetch = reconciliationPlan.toPull;

      const totalIssues = issueUuidsToFetch.length;
      emit("issues", "in-progress", {
        label: "",
        current: 0,
        total: totalIssues,
      });
      if (totalIssues > 0) {
        const serverIssues = await this.pullIssuesInChunks(
          issueUuidsToFetch,
          reportUuid,
        );
        for (let i = 0; i < serverIssues.length; i++) {
          emit("issues", "in-progress", {
            label: serverIssues[i].name || "",
            current: i + 1,
            total: serverIssues.length,
          });
          await this.updateLocalIssue(serverIssues[i]);
        }
      }
      // מחיקת תקלות שנמחקו בשרת
      for (const uuid of reconciliationPlan.toDeleteLocally) {
        await this.deleteLocalIssue(uuid).catch(() => {});
      }
      emit("issues", "completed");

      // ── שלב 5: סנכרון תמונות (retry לתמונות שנכשלו בשלב 1) ──
      emit("images", "in-progress");
      try {
        const pendingImagesResult = await this.db.db.query(
          `SELECT ii.* FROM issue_images ii
           JOIN issues iss ON ii.issue_uuid = iss.uuid
           WHERE iss.report_uuid = ? AND ii.synced = 0 AND ii.deleted_at IS NULL`,
          [reportUuid],
        );
        const pendingImages = pendingImagesResult.values || [];
        const totalImages = pendingImages.length;
        for (let i = 0; i < pendingImages.length; i++) {
          emit("images", "in-progress", {
            label: "",
            current: i + 1,
            total: totalImages,
          });
          try {
            await this._uploadImageBinary(pendingImages[i]);
          } catch (e) {
            console.warn("[syncReportById] Image upload failed:", e.message);
          }
        }
      } catch (e) {
        console.warn("[syncReportById] Images sync error:", e.message);
      }
      emit("images", "completed");

      console.log(
        `[syncReportById] ✅ Report ${reportUuid} synced successfully`,
      );
      return { success: true };
    } catch (error) {
      console.error("[syncReportById] Error:", error);
      return { success: false, error: error.message };
    }
  }

  /**
   * סנכרון כל הטבלאות - V2 עם Client-Side Reconciliation
   * @param {Function} onProgress - callback לעדכון התקדמות: (stepId, status) => void
   *   stepId: 'connect' | 'categories' | 'standards' | 'tags' | 'my_categories' |
   *           'reports' | 'issues' | 'report_categories' | 'images' | 'user' | 'complete'
   *   status: 'pending' | 'in-progress' | 'completed' | 'error'
   */
  async syncAll(onProgress = null, delta = null) {
    // Helper לעדכון התקדמות
    const updateProgress = (stepId, status) => {
      if (onProgress && typeof onProgress === "function") {
        onProgress(stepId, status);
      }
    };

    // Helper לעדכון פירוט התקדמות (איזו רשומה מתעדכנת + מונה)
    const emitDetail = (stepId, detail) => {
      if (onProgress && typeof onProgress === "function") {
        onProgress(stepId, "in-progress", detail);
      }
    };

    if (this.isSyncing) {
      console.log("[Sync] Already in progress, skipping...");
      return { success: false, message: "Sync in progress" };
    }

    // Web: לא צריך סנכרון
    if (this.platform === "web") {
      console.log("[Sync] Web platform - no sync needed");
      return { success: true, message: "Web mode" };
    }

    // בדיקת חיבור
    updateProgress("connect", "in-progress");
    const isOnline = await this.isConnectedToNetwork();
    if (!isOnline) {
      console.log("[Sync] No internet connection");
      updateProgress("connect", "error");
      return { success: false, message: "No connection" };
    }
    updateProgress("connect", "completed");

    this.isSyncing = true;

    // דגלים לפי הדלתא — מאפשרים דילוג על שלבים שאינם נדרשים
    const _hasReportsToSync =
      !delta || (delta.reports?.toSync?.length || 0) > 0;
    const _hasReportsToPush = !delta || (delta.reports?.toPush || 0) > 0;
    const _hasReportCats = !delta || (delta.reportCategories?.toPush || 0) > 0;
    const _hasIssues =
      !delta ||
      (delta.issues?.toPush || 0) > 0 ||
      (delta.reports?.withPendingIssues || 0) > 0;
    const _hasImages = !delta || (delta.images?.toPush || 0) > 0;
    const _hasReorders = !delta || (delta.reorder?.pending || 0) > 0;
    const _hasFolderStructure =
      !delta ||
      (delta.folders?.structurePending || 0) > 0 ||
      (delta.folders?.toPull || 0) > 0;
    const _hasFolderAssignments =
      !delta || (delta.folders?.assignmentPending || 0) > 0;
    // תלויות (קטגוריות/תקנים/תגיות) נדרשות רק כשמורידים דוחות חדשים מהשרת
    const _runDeps = !delta || _hasReportsToSync;

    const results = {
      success: true,
      reports: null,
      issues: null,
      images: null,
      reorder: null,
      response_reports: null,
      folder_structure: null,
      folder_assignments: null,
      user: null,
      errors: [],
    };

    try {
      console.log("[Sync] ========== Starting Full Sync ==========");

      if (_hasFolderStructure) {
        console.log("[Sync] Phase 0: Syncing folder structure...");
        try {
          results.folder_structure = await this.syncOrganizationFolders(
            "structure",
          );
        } catch (error) {
          console.error("[Sync] Folder structure error:", error);
          results.errors.push(`Folder Structure: ${error.message}`);
        }
      }

      if (_runDeps) {
        // שלב 1: סנכרון קטגוריות גלובליות (חד-כיווני מהשרת)
        console.log("[Sync] Phase 1: Syncing categories...");
        updateProgress("categories", "in-progress");
        try {
          results.categories = await this.syncCategories();
          updateProgress("categories", "completed");
        } catch (error) {
          console.error("[Sync] Categories error:", error);
          updateProgress("categories", "error");
          results.errors.push(`Categories: ${error.message}`);
        }

        // שלב 2: סנכרון תקנים גלובליים (חד-כיווני מהשרת)
        console.log("[Sync] Phase 2: Syncing global standards...");
        updateProgress("standards", "in-progress");
        try {
          results.standards = await this.syncGlobalStandards();
          updateProgress("standards", "completed");
        } catch (error) {
          console.error("[Sync] Global standards error:", error);
          updateProgress("standards", "error");
          results.errors.push(`Standards: ${error.message}`);
        }

        // שלב 2.4: סנכרון תגיות (חד-כיווני מהשרת)
        console.log("[Sync] Phase 2.4: Syncing tags...");
        updateProgress("tags", "in-progress");
        try {
          results.tags = await this.syncTags();
          updateProgress("tags", "completed");
        } catch (error) {
          console.error("[Sync] Tags error:", error);
          updateProgress("tags", "error");
          results.errors.push(`Tags: ${error.message}`);
        }

        // שלב 2.45: סנכרון אזורים (חד-כיווני מהשרת)
        console.log("[Sync] Phase 2.45: Syncing areas...");
        updateProgress("areas", "in-progress");
        try {
          results.areas = await this.syncAreas();
          updateProgress("areas", "completed");
        } catch (error) {
          console.error("[Sync] Areas error:", error);
          updateProgress("areas", "error");
          results.errors.push(`Areas: ${error.message}`);
        }

        // שלב 2.5: סנכרון קטגוריות מותאמות אישית (דו-כיווני)
        console.log("[Sync] Phase 2.5: Syncing my categories...");
        updateProgress("my_categories", "in-progress");
        try {
          results.my_categories = await this.syncMyCategories();
          updateProgress("my_categories", "completed");
        } catch (error) {
          console.error("[Sync] My categories error:", error);
          updateProgress("my_categories", "error");
          results.errors.push(`My Categories: ${error.message}`);
        }
      } else {
        console.log(
          "[Sync] Skipping dep phases (no server reports to download)",
        );
      }

      // שלב 3: סנכרון שורות הדוח (דו-כיווני, Reconciliation)
      // הפירוט המפורט לכל פריט מגיע ב-3.5 (Push לפי דוח) — כאן בלי פירוט.
      const _anyReportWork =
        _hasReportsToSync ||
        _hasReportsToPush ||
        _hasIssues ||
        _hasImages ||
        _hasReportCats ||
        _hasReorders;
      if (_anyReportWork) {
        updateProgress("reports", "in-progress");
      }

      if (_hasReportsToSync || _hasReportsToPush) {
        console.log("[Sync] Phase 3: Syncing report rows...");
        try {
          results.reports = await this.syncReports();
        } catch (error) {
          console.error("[Sync] Reports error:", error);
          updateProgress("reports", "error");
          results.errors.push(`Reports: ${error.message}`);
        }
      } else {
        console.log("[Sync] Skipping report rows phase (nothing to sync)");
      }

      // שלב 3.5: Push מאורגן לפי דוח — קטגוריות → תקלות → תקנים → תמונות
      // מציג למשתמש כל דוח בתורו, ולכל דוח את סוגי הפריטים עם מונה וסטטוס.
      console.log("[Sync] Phase 3.5: Report-centric push...");
      try {
        const emitReport = (
          reportIndex,
          reportTotal,
          reportTitle,
          itemType,
          current,
          total,
          itemStatus,
        ) =>
          emitDetail("reports", {
            reportIndex,
            reportTotal,
            reportTitle,
            itemType,
            current,
            total,
            itemStatus,
          });
        results.push_by_report = await this.syncPushByReport(emitReport);
      } catch (error) {
        console.error("[Sync] Report-centric push error:", error);
        results.errors.push(`Push: ${error.message}`);
      }

      // שלב 4: משיכת קטגוריות-דוח מהשרת (ה-Push כבר בוצע ב-3.5)
      if (_runDeps || _hasReportsToSync) {
        console.log("[Sync] Phase 4: Pulling report categories...");
        try {
          results.report_categories = await this.syncReportCategories();
        } catch (error) {
          console.error("[Sync] Report categories error:", error);
          results.errors.push(`Report Categories: ${error.message}`);
        }
      } else {
        console.log("[Sync] Skipping report categories pull (nothing to pull)");
      }

      // שלב 4.5: משיכת תקלות מהשרת לדוחות שהורדו (ה-Push כבר בוצע ב-3.5)
      if (_runDeps || _hasReportsToSync) {
        console.log("[Sync] Phase 4.5: Pulling issues...");
        try {
          results.issues = await this.syncIssues();
        } catch (error) {
          console.error("[Sync] Issues error:", error);
          results.errors.push(`Issues: ${error.message}`);
        }
      } else {
        console.log("[Sync] Skipping issues pull (nothing to pull)");
      }

      // שלב 4.6: רשת ביטחון לתמונות שנותרו (בד"כ no-op אחרי 3.5)
      console.log("[Sync] Phase 4.6: Syncing pending images (safety net)...");
      try {
        results.images = await this.syncPendingImages();
      } catch (error) {
        console.error("[Sync] Images error:", error);
        results.errors.push(`Images: ${error.message}`);
      }

      // שלב 4.65: ניקוז תור סידור מחדש (drag & drop אופליין) — אחרי שהאבות נדחפו
      console.log("[Sync] Phase 4.65: Draining reorder queue...");
      try {
        results.reorder = await this.drainReorderQueue(
          (
            reportIndex,
            reportTotal,
            reportTitle,
            itemType,
            current,
            total,
            itemStatus,
          ) =>
            emitDetail("reports", {
              reportIndex,
              reportTotal,
              reportTitle,
              itemType,
              current,
              total,
              itemStatus,
            }),
        );
      } catch (error) {
        console.error("[Sync] Reorder drain error:", error);
        results.errors.push(`Reorder: ${error.message}`);
      }

      // סיום שלב t('common.reports') — לאחר כל פריטי הדוח
      updateProgress("reports", "completed");

      // שלב 4.7: סנכרון דוחות תגובה
      console.log("[Sync] Phase 4.7: Syncing response reports...");
      updateProgress("response_reports", "in-progress");
      try {
        const { default: responseReportSyncService } = await import(
          "@/services/ResponseReportSyncService"
        );
        results.response_reports = await responseReportSyncService.syncAll();
        updateProgress("response_reports", "completed");
      } catch (error) {
        console.error("[Sync] Response reports error:", error);
        updateProgress("response_reports", "error");
        results.errors.push(`Response Reports: ${error.message}`);
      }

      // שלב 4.8: סנכרון יומני עבודה
      console.log("[Sync] Phase 4.8: Syncing work logs...");
      try {
        results.work_logs = await this.syncWorkLogs();
      } catch (error) {
        console.error("[Sync] Work logs error:", error);
        results.errors.push(`Work Logs: ${error.message}`);
      }

      if (_hasFolderAssignments) {
        console.log("[Sync] Phase 4.9: Syncing folder assignments...");
        try {
          results.folder_assignments = await this.syncOrganizationFolders(
            "assignments",
          );
        } catch (error) {
          console.error("[Sync] Folder assignment error:", error);
          results.errors.push(`Folder Assignments: ${error.message}`);
        }
      }

      // שלב 5: קבלת פרטי משתמש (חד-כיווני)
      console.log("[Sync] Phase 5: Pulling user profile...");
      updateProgress("user", "in-progress");
      try {
        results.user = await this.pullUserProfile();
        updateProgress("user", "completed");
      } catch (error) {
        console.error("[Sync] User profile error:", error);
        updateProgress("user", "error");
        results.errors.push(`User: ${error.message}`);
      }

      // שלב 6: סיום
      updateProgress("complete", "in-progress");
      console.log("[Sync] ========== Sync Completed ==========");
      console.log("[Sync] Results:", results);
      updateProgress("complete", "completed");
    } catch (error) {
      console.error("[Sync] Error:", error);
      results.success = false;
      results.errors.push(error.message);
      updateProgress("complete", "error");
    } finally {
      this.isSyncing = false;
    }

    return results;
  }

  /**
   * סנכרון טבלה ספציפית - V2 Client-Side Reconciliation
   */
  async syncTable(tableName) {
    console.log(`[Sync] Syncing table: ${tableName}`);

    // רק reports נתמך כרגע עם Reconciliation
    if (tableName === "reports") {
      return await this.syncReports();
    }

    // טבלאות אחרות - גרסה ישנה (להמשיך תמיכה)
    const result = {
      pushed: 0,
      pulled: 0,
      conflicts: 0,
      errors: [],
    };

    try {
      const pushResult = await this.pushLocalChanges(tableName);
      result.pushed = pushResult.count;

      const pullResult = await this.pullServerChanges(tableName);
      result.pulled = pullResult.count;
      result.conflicts = pullResult.conflicts;
    } catch (error) {
      console.error(`[Sync] Error syncing table ${tableName}:`, error);
      result.errors.push(error.message);
    }

    return result;
  }

  /**
   * ========================================
   * סנכרון יומני עבודה - Client-Side Reconciliation
   * ========================================
   */
  async syncWorkLogs() {
    await this.db.ensureInitialized();

    const result = {
      pushed: 0,
      pulled: 0,
      deletedLocally: 0,
      errors: [],
    };

    try {
      const authStore = useAuthStore();
      const userId = authStore.user?.id;
      if (!userId) {
        throw new Error("User ID not found - authentication required");
      }

      console.log(`[Sync] Syncing work logs for user: ${userId}`);

      // שלב 1: קבלת רשימת יומני עבודה מקומיים
      const localResult = await this.db.db.query(
        "SELECT uuid, updated_at, synced, deleted_at FROM work_logs WHERE user_id = ?",
        [userId],
      );
      const localLogs = localResult.values || [];
      const localUuids = localLogs.map((r) => r.uuid);
      const localTimestamps = {};
      localLogs.forEach((r) => {
        localTimestamps[r.uuid] = r.updated_at;
      });

      // שלב 2: Delta מהשרת
      const deltaResponse = await fetchApi("api/sync/work-logs/delta", {
        method: "POST",
        data: {
          user_id: userId,
          local_uuids: localUuids,
          local_timestamps: localTimestamps,
        },
      });

      if (!deltaResponse.status) {
        throw new Error("Failed to get work logs delta from server");
      }

      const serverData = deltaResponse.data || {};
      const serverLogs = Array.isArray(serverData.all) ? serverData.all : [];
      const toDelete = Array.isArray(serverData.to_delete)
        ? serverData.to_delete
        : [];

      // שלב 3: Push - יומנים לא מסונכרנים
      const unsyncedResult = await this.db.db.query(
        "SELECT uuid FROM work_logs WHERE user_id = ? AND synced = 0 AND deleted_at IS NULL",
        [userId],
      );
      const unsyncedUuids = (unsyncedResult.values || []).map((r) => r.uuid);

      if (unsyncedUuids.length > 0) {
        const logsToPush = [];
        for (const uuid of unsyncedUuids) {
          const logResult = await this.db.db.query(
            "SELECT * FROM work_logs WHERE uuid = ?",
            [uuid],
          );
          if (!logResult.values || logResult.values.length === 0) continue;
          const log = logResult.values[0];

          const workersResult = await this.db.db.query(
            "SELECT * FROM work_log_workers WHERE work_log_uuid = ? ORDER BY sort_order ASC",
            [uuid],
          );
          const notesResult = await this.db.db.query(
            "SELECT * FROM work_log_notes WHERE work_log_uuid = ? ORDER BY sort_order ASC",
            [uuid],
          );

          logsToPush.push({
            ...log,
            workers: workersResult.values || [],
            notes: notesResult.values || [],
          });
        }

        if (logsToPush.length > 0) {
          const pushResponse = await fetchApi("api/sync/work-logs/push", {
            method: "POST",
            data: { work_logs: logsToPush },
          });

          if (pushResponse.status) {
            for (const log of logsToPush) {
              await this.db.safeRun(
                "UPDATE work_logs SET synced = 1 WHERE uuid = ?",
                [log.uuid],
              );
              result.pushed++;
            }
          }
        }
      }

      // שלב 3ב: Push deletions - יומנים שנמחקו אופליין → העלאה לשרת
      const deletedUnsyncedResult = await this.db.db.query(
        "SELECT uuid FROM work_logs WHERE user_id = ? AND synced = 0 AND deleted_at IS NOT NULL",
        [userId],
      );
      const deletedUnsyncedUuids = (deletedUnsyncedResult.values || []).map(
        (r) => r.uuid,
      );

      for (const uuid of deletedUnsyncedUuids) {
        try {
          const delResponse = await fetchApi(`api/work-logs/${uuid}`, {
            method: "DELETE",
          });
          if (
            delResponse.status ||
            delResponse.message?.includes("not found")
          ) {
            // Hard delete locally once confirmed deleted on server
            await this.db.safeRun(
              "DELETE FROM work_log_workers WHERE work_log_uuid = ?",
              [uuid],
            );
            await this.db.safeRun(
              "DELETE FROM work_log_notes WHERE work_log_uuid = ?",
              [uuid],
            );
            await this.db.safeRun("DELETE FROM work_logs WHERE uuid = ?", [
              uuid,
            ]);
            result.pushed++;
          }
        } catch (err) {
          console.warn(
            `[Sync] Failed to push deletion for work log ${uuid}:`,
            err,
          );
        }
      }

      // שלב 4: Pull - יומנים חדשים/מעודכנים מהשרת
      const serverUuids = serverLogs.map((r) => r.uuid);
      const toPull = serverUuids.filter((uuid) => {
        if (!localTimestamps[uuid]) return true; // חדש
        const serverTime = serverLogs.find((r) => r.uuid === uuid)?.updated_at;
        if (!serverTime) return false;
        return new Date(serverTime) > new Date(localTimestamps[uuid]);
      });

      if (toPull.length > 0) {
        const pullResponse = await fetchApi("api/sync/work-logs/pull", {
          method: "POST",
          data: { uuids: toPull },
        });

        if (pullResponse.status && pullResponse.data) {
          for (const serverLog of pullResponse.data) {
            await this.updateLocalWorkLog(serverLog);
            result.pulled++;
          }
        }
      }

      // שלב 5: מחיקה מקומית - יומנים שנמחקו בשרת
      for (const uuid of toDelete) {
        await this.deleteLocalWorkLog(uuid);
        result.deletedLocally++;
      }

      console.log(
        `[Sync] ✅ Work logs: pushed=${result.pushed} (incl. deletions), pulled=${result.pulled}, deletedLocally=${result.deletedLocally}`,
      );
    } catch (error) {
      console.error("[Sync] syncWorkLogs error:", error);
      result.errors.push(error.message);
    }

    return result;
  }

  /**
   * עדכון/הכנסת יומן עבודה מקומי מנתוני שרת
   */
  async updateLocalWorkLog(serverLog) {
    const now = this.db.getCurrentTimestamp
      ? this.db.getCurrentTimestamp()
      : new Date().toISOString();

    await this.db.safeRun(
      `INSERT OR REPLACE INTO work_logs (
        uuid, user_id, organization_id, project_name, file_name, log_date,
        serial_number, address, weather, work_hours, project_manager, site_manager,
        additional_roles, author_name, receiver_signature, equipment_materials, status, folder_uuid,
        synced, created_at, updated_at, deleted_at
      ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)`,
      [
        serverLog.uuid,
        serverLog.user_id,
        serverLog.organization_id,
        serverLog.project_name,
        serverLog.file_name,
        serverLog.log_date,
        serverLog.serial_number,
        serverLog.address,
        serverLog.weather,
        serverLog.work_hours,
        serverLog.project_manager,
        serverLog.site_manager,
        serverLog.additional_roles,
        serverLog.author_name,
        serverLog.receiver_signature,
        serverLog.equipment_materials,
        serverLog.status,
        serverLog.folder_uuid,
        serverLog.created_at || now,
        serverLog.updated_at || now,
        serverLog.deleted_at || null,
      ],
    );

    // עדכון workers
    if (Array.isArray(serverLog.workers)) {
      await this.db.safeRun(
        "DELETE FROM work_log_workers WHERE work_log_uuid = ?",
        [serverLog.uuid],
      );
      for (const worker of serverLog.workers) {
        await this.db.safeRun(
          `INSERT INTO work_log_workers (work_log_uuid, contractor_name, workers_count, work_location, work_description, sort_order, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
          [
            serverLog.uuid,
            worker.contractor_name || null,
            worker.workers_count || null,
            worker.work_location || null,
            worker.work_description || null,
            worker.sort_order || 0,
            worker.created_at || now,
            worker.updated_at || now,
          ],
        );
      }
    }

    // עדכון notes
    if (Array.isArray(serverLog.notes)) {
      await this.db.safeRun(
        "DELETE FROM work_log_notes WHERE work_log_uuid = ?",
        [serverLog.uuid],
      );
      for (const note of serverLog.notes) {
        await this.db.safeRun(
          `INSERT INTO work_log_notes (work_log_uuid, note_type, description, image_path, sort_order, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?)`,
          [
            serverLog.uuid,
            note.note_type || null,
            note.description || null,
            note.image_path || null,
            note.sort_order || 0,
            note.created_at || now,
            note.updated_at || now,
          ],
        );
      }
    }
  }

  /**
   * מחיקה מקומית של יומן עבודה
   */
  async deleteLocalWorkLog(uuid) {
    await this.db.safeRun(
      "UPDATE work_logs SET deleted_at = ?, synced = 0 WHERE uuid = ?",
      [new Date().toISOString(), uuid],
    );
  }

  /**
   * ========================================
   * סנכרון דוחות - Client-Side Reconciliation (V2)
   * ========================================
   *
   * שלבים:
   * 1. Delta: קבלת רשימת כל הדוחות מהשרת
   * 2. Compare: השוואה מקומית - מה חסר / מה לעדכן
   * 3. Push: העלאת שינויים מקומיים
   * 4. Pull: הורדת דוחות חדשים/מעודכנים מהשרת
   * 5. Cleanup: עדכון timestamps וסימון מסונכרן
   */
  async syncReports(detailCb = null) {
    await this.db.ensureInitialized();

    const result = {
      pushed: 0,
      pulled: 0,
      deletedLocally: 0,
      conflicts: 0,
      errors: [],
    };

    try {
      // קבלת user_id מהאימות
      const authStore = useAuthStore();
      const userId = authStore.user?.id;

      if (!userId) {
        throw new Error("User ID not found - authentication required");
      }

      console.log(`[Sync] Syncing reports for user: ${userId}`);
      await this.repairLegacyLocalReportOwnership(authStore);
      const reportScope = this.getLocalReportScope(authStore);

      // ============================================
      // שלב 1: קבלת רשימת דוחות מקומיים (רק של המשתמש!)
      // ============================================
      console.log("[Sync] Step 1: Getting local reports...");

      const localResult = await this.db.db.query(
        `SELECT uuid, updated_at, synced, deleted_at, current_user_pdf_record_uuid FROM reports WHERE ${reportScope.clause}`,
        [reportScope.value],
      );
      const localReports = localResult.values || [];
      const localUuids = localReports.map((r) => r.uuid);
      const localTimestamps = {};
      const localPdfRecordUuids = {};
      localReports.forEach((r) => {
        localTimestamps[r.uuid] = r.updated_at;
        localPdfRecordUuids[r.uuid] = r.current_user_pdf_record_uuid || null;
      });

      console.log(
        `[Sync] Found ${localReports.length} local reports for user ${userId}`,
      );

      // ============================================
      // שלב 2: Delta - קבלת רשימת דוחות מהשרת (רק של המשתמש!)
      // ============================================
      console.log("[Sync] Step 2: Getting delta from server...");

      const deltaResponse = await this.fetchAllPages("api/sync/reports/delta", {
        user_id: userId,
        local_uuids: localUuids,
        local_timestamps: localTimestamps,
        local_pdf_record_uuids: localPdfRecordUuids,
      });

      if (!deltaResponse.status) {
        throw new Error("Failed to get delta from server");
      }

      const serverData = deltaResponse.data || {};
      const serverReports = Array.isArray(serverData.all) ? serverData.all : [];
      const toDownload = Array.isArray(serverData.to_download)
        ? serverData.to_download
        : [];
      const toUpdate = Array.isArray(serverData.to_update)
        ? serverData.to_update
        : [];

      console.log("[Sync] serverData:", serverData);

      console.log(`[Sync] Server has ${serverReports.length} reports total`);
      console.log(
        `[Sync] Need to download: ${toDownload.length}, update: ${toUpdate.length}`,
      );

      // ============================================
      // שלב 3: הכנת תוכנית סנכרון
      // ============================================
      console.log("[Sync] Step 3: Building reconciliation plan...");

      const plan = await this.getReconciliationPlan(serverReports);
      console.log("[Sync] Reconciliation plan:", plan);

      // ============================================
      // שלב 4: Push - העלאת שינויים מקומיים
      // ============================================
      if (plan.toPush.length > 0) {
        console.log(
          `[Sync] Step 4: Pushing ${plan.toPush.length} local changes...`,
        );
        // הצגת פירוט: כמה דוחות בתור העלאה
        if (typeof detailCb === "function") {
          detailCb(0, plan.toPush.length, null);
        }

        const pushResponse = await fetchApi("api/sync/reports/push", {
          method: "POST",
          data: { reports: plan.toPush },
        });

        if (pushResponse.status) {
          // איסוף UUIDs שנכשלו
          const failedUuids = new Set();
          if (pushResponse.data && pushResponse.data.errors) {
            for (const error of pushResponse.data.errors) {
              // ניסיון לחלץ UUID מההודעה
              const match = error.match(/Report ([a-f0-9-]{36}):/i);
              if (match) {
                failedUuids.add(match[1]);
              }
            }
          }

          // סימון רק דוחות שהצליחו
          for (const report of plan.toPush) {
            if (!failedUuids.has(report.uuid)) {
              await this.markAsSynced("reports", report.uuid);
              result.pushed++;
            } else {
              console.warn(`[Sync] ⚠️ Report ${report.uuid} failed to sync`);
              result.errors.push(`Report ${report.uuid} failed to sync`);
            }
          }
          console.log(`[Sync] ✅ Pushed ${result.pushed} reports`);
        }
      } else {
        console.log("[Sync] Step 4: No local changes to push");
      }

      // ============================================
      // שלב 5: Pull - הורדת שינויים מהשרת
      // ============================================
      if (plan.toPull.length > 0) {
        console.log(
          `[Sync] Step 5: Pulling ${plan.toPull.length} reports from server...`,
        );

        const pullResponse = await fetchApi("api/sync/reports/pull", {
          method: "POST",
          data: { uuids: plan.toPull },
        });

        if (pullResponse.status && pullResponse.data) {
          // עדכון/הכנסת דוחות מהשרת
          const total = pullResponse.data.length;
          let idx = 0;
          for (const serverReport of pullResponse.data) {
            idx++;
            if (typeof detailCb === "function") {
              detailCb(
                idx,
                total,
                serverReport.file_name || serverReport.title || "",
              );
            }
            await this.updateLocalReport(serverReport);
          }
          result.pulled = pullResponse.data.length;
          console.log(`[Sync] ✅ Pulled ${result.pulled} reports`);
        }
      } else {
        console.log("[Sync] Step 5: No server changes to pull");
      }

      // ============================================
      // שלב 6: Delete Locally - מחיקת דוחות שנמחקו בשרת
      // ============================================
      if (plan.toDeleteLocally && plan.toDeleteLocally.length > 0) {
        console.log(
          `[Sync] Step 6: Deleting ${plan.toDeleteLocally.length} reports locally (deleted on server)...`,
        );

        for (const uuid of plan.toDeleteLocally) {
          await this.deleteLocalReport(uuid);
        }
        result.deletedLocally = plan.toDeleteLocally.length;
        console.log(
          `[Sync] ✅ Deleted ${result.deletedLocally} reports locally`,
        );
      }

      // ============================================
      // שלב 7: Cleanup - עדכון timestamp
      // ============================================
      console.log("[Sync] Step 7: Updating last sync time...");
      await this.updateLastSyncTime("reports");

      // דיווח על קונפליקטים
      result.conflicts = plan.conflicts.length;
      if (result.conflicts > 0) {
        console.warn(`[Sync] ⚠️ ${result.conflicts} conflicts detected`);
      }
    } catch (error) {
      console.error("[Sync] Error in syncReports:", error);
      result.errors.push(error.message);
    }

    return result;
  }

  /**
   * ========================================
   * Push מאורגן לפי דוח (Report-Centric Push)
   * ========================================
   *
   * עובר דוח-דוח על כל הדוחות שיש בהם שינויים מקומיים שטרם נשלחו,
   * ולכל דוח מסנכרן את פריטיו לפי הסדר: קטגוריות → תקלות → תקנים → תמונות.
   * מדווח התקדמות מפורטת לכל דוח ולכל סוג פריט (מונה + סטטוס), כך שממשק
   * הסנכרון מציג בכל רגע בדיוק מה מתעדכן ובאיזה דוח.
   *
   * הערה: דחיפת *שורת הדוח* עצמה (טבלת reports) נשארת ב-syncReports,
   * ולכן יש להריץ פונקציה זו אחרי syncReports (כדי שהדוח קיים בשרת לפני תקלותיו).
   *
   * @param {Function} emitReport - callback:
   *   (reportIndex, reportTotal, reportTitle, itemType, current, total, status) => void
   *   itemType: 'categories' | 'faults' | 'standards' | 'images'
   *   status:   'in-progress' | 'completed' | 'error'
   */
  async syncPushByReport(emitReport = null) {
    const result = {
      reports: 0,
      categories: 0,
      faults: 0,
      standards: 0,
      images: 0,
      errors: [],
    };

    if (this.platform === "web") return result;

    await this.db.ensureInitialized();

    const authStore = useAuthStore();
    const userId = authStore.user?.id;
    if (!userId) return result;

    // רשימת דוחות עם פריטים שטרם נשלחו (Bulk — ללא N+1)
    const pending = await this.getPendingPushByReport(userId);
    if (pending.length === 0) {
      console.log("[Push By Report] Nothing pending to push");
      return result;
    }

    const reportTotal = pending.length;
    console.log(
      `[Push By Report] ${reportTotal} report(s) have local changes to push`,
    );

    for (let r = 0; r < pending.length; r++) {
      const rep = pending[r];
      const reportIndex = r + 1;
      const title = rep.title || "";

      const emit = (itemType, current, total, status) => {
        if (typeof emitReport === "function") {
          emitReport(
            reportIndex,
            reportTotal,
            title,
            itemType,
            current,
            total,
            status,
          );
        }
      };

      console.log(
        `[Push By Report] (${reportIndex}/${reportTotal}) "${title}" — cats=${rep.counts.categories}, faults=${rep.counts.faults}, standards=${rep.counts.standards}, images=${rep.counts.images}`,
      );

      // א. קטגוריות דוח
      if (rep.counts.categories > 0) {
        emit("categories", 0, rep.counts.categories, "in-progress");
        try {
          const n = await this._pushReportCategoriesForReport(rep.uuid);
          result.categories += n;
          emit(
            "categories",
            rep.counts.categories,
            rep.counts.categories,
            "completed",
          );
        } catch (e) {
          console.error(`[Push By Report] categories error (${title}):`, e);
          result.errors.push(`Categories ${rep.uuid}: ${e.message}`);
          emit("categories", 0, rep.counts.categories, "error");
        }
      }

      // ב. תקלות וליקויים
      if (rep.counts.faults > 0) {
        emit("faults", 0, rep.counts.faults, "in-progress");
        try {
          const n = await this._pushIssuesForReport(
            rep.uuid,
            (current, total) => emit("faults", current, total, "in-progress"),
          );
          result.faults += n;
          emit("faults", rep.counts.faults, rep.counts.faults, "completed");
        } catch (e) {
          console.error(`[Push By Report] faults error (${title}):`, e);
          result.errors.push(`Issues ${rep.uuid}: ${e.message}`);
          emit("faults", 0, rep.counts.faults, "error");
        }
      }

      // ג. תקנים (תמונות תקן)
      if (rep.counts.standards > 0) {
        emit("standards", 0, rep.counts.standards, "in-progress");
        try {
          const n = await this._uploadStandardsForReport(
            rep.uuid,
            (current, total) =>
              emit("standards", current, total, "in-progress"),
          );
          result.standards += n;
          emit(
            "standards",
            rep.counts.standards,
            rep.counts.standards,
            "completed",
          );
        } catch (e) {
          console.error(`[Push By Report] standards error (${title}):`, e);
          result.errors.push(`Standards ${rep.uuid}: ${e.message}`);
          emit("standards", 0, rep.counts.standards, "error");
        }
      }

      // ד. תמונות
      if (rep.counts.images > 0) {
        emit("images", 0, rep.counts.images, "in-progress");
        try {
          const n = await this._uploadImagesForReport(
            rep.uuid,
            (current, total) => emit("images", current, total, "in-progress"),
          );
          result.images += n;
          emit("images", rep.counts.images, rep.counts.images, "completed");
        } catch (e) {
          console.error(`[Push By Report] images error (${title}):`, e);
          result.errors.push(`Images ${rep.uuid}: ${e.message}`);
          emit("images", 0, rep.counts.images, "error");
        }
      }

      result.reports++;
    }

    console.log(
      `[Push By Report] Done — reports=${result.reports}, categories=${result.categories}, faults=${result.faults}, standards=${result.standards}, images=${result.images}, errors=${result.errors.length}`,
    );
    return result;
  }

  /**
   * בניית רשימת דוחות עם פריטים מקומיים שטרם נשלחו, מקובצת לפי דוח.
   * שימוש בשאילתות Bulk עם GROUP BY בלבד — ללא N+1.
   *
   * @returns {Promise<Array<{uuid:string,title:string,counts:{categories:number,faults:number,standards:number,images:number}}>>}
   */
  async getPendingPushByReport(userId) {
    // קטגוריות-דוח לא מסונכרנות, לכל דוח
    const catRows = await this.db.db.query(
      `SELECT report_uuid AS ruid, COUNT(*) AS cnt
       FROM report_categories WHERE synced = 0 GROUP BY report_uuid`,
    );
    // תקלות לא מסונכרנות, לכל דוח
    const faultRows = await this.db.db.query(
      `SELECT report_uuid AS ruid, COUNT(*) AS cnt
       FROM issues WHERE synced = 0 GROUP BY report_uuid`,
    );
    // תקנים לא מסונכרנים (עם תמונה), לכל דוח
    const stdRows = await this.db.db.query(
      `SELECT i.report_uuid AS ruid, COUNT(*) AS cnt
       FROM issue_standards s
       JOIN issues i ON s.issue_uuid = i.uuid
       WHERE s.synced = 0 AND s.deleted_at IS NULL
         AND (s.image_path IS NOT NULL OR s.standard_image IS NOT NULL)
       GROUP BY i.report_uuid`,
    );
    // תמונות לא מסונכרנות, לכל דוח
    const imgRows = await this.db.db.query(
      `SELECT i.report_uuid AS ruid, COUNT(*) AS cnt
       FROM issue_images im
       JOIN issues i ON im.issue_uuid = i.uuid
       WHERE im.synced = 0 AND im.deleted_at IS NULL
       GROUP BY i.report_uuid`,
    );
    // כותרות דוחות (לתצוגה)
    const reportRows = await this.db.db.query(
      `SELECT uuid, file_name, title FROM reports
       WHERE user_id = ? AND deleted_at IS NULL`,
      [userId],
    );

    const titleByUuid = {};
    (reportRows.values || []).forEach((r) => {
      titleByUuid[r.uuid] = r.file_name || r.title || "";
    });

    const map = new Map();
    const merge = (rows, key) => {
      (rows.values || []).forEach((row) => {
        const ruid = row.ruid;
        if (!ruid) return;
        if (!map.has(ruid)) {
          map.set(ruid, {
            uuid: ruid,
            title: titleByUuid[ruid] || "",
            counts: { categories: 0, faults: 0, standards: 0, images: 0 },
          });
        }
        map.get(ruid).counts[key] = Number(row.cnt || 0);
      });
    };

    merge(catRows, "categories");
    merge(faultRows, "faults");
    merge(stdRows, "standards");
    merge(imgRows, "images");

    return Array.from(map.values());
  }

  /**
   * Push קטגוריות-דוח של דוח בודד (synced=0). מחזיר כמות שנדחפה.
   */
  async _pushReportCategoriesForReport(reportUuid) {
    const local = await this.db.db.query(
      `SELECT * FROM report_categories WHERE report_uuid = ? AND synced = 0`,
      [reportUuid],
    );
    const rows = local.values || [];
    if (rows.length === 0) return 0;

    const categoriesToPush = rows.map((cat) => ({
      uuid: cat.uuid,
      report_uuid: cat.report_uuid,
      name: cat.name,
      icon: cat.icon || null,
      display_order: cat.display_order ?? 0,
      created_at: cat.created_at,
      updated_at: cat.updated_at,
      deleted_at: cat.deleted_at || null,
    }));

    const response = await fetchApi("api/sync/report-categories/push", {
      method: "POST",
      data: { categories: categoriesToPush },
    });

    if (!response.status) {
      throw new Error(response.message || "report-categories push failed");
    }

    let pushed = 0;
    for (const cat of rows) {
      await this.db.db.run(
        `UPDATE report_categories SET synced = 1 WHERE uuid = ?`,
        [cat.uuid],
      );
      pushed++;
    }
    return pushed;
  }

  /**
   * Push תקלות של דוח בודד (synced=0). מסמן כמסונכרן את התקלה, הליקויים,
   * ותמונות/תקנים שנמחקו. מחזיר כמות שנדחפה.
   *
   * @param {Function} onEach - callback(current, total) אחרי כל תקלה שסומנה
   */
  async _pushIssuesForReport(reportUuid, onEach = null) {
    const unsyncedResult = await this.db.db.query(
      `SELECT * FROM issues WHERE report_uuid = ? AND synced = 0`,
      [reportUuid],
    );
    const unsyncedIssues = unsyncedResult.values || [];
    if (unsyncedIssues.length === 0) return 0;

    const issuesToPush = [];
    for (const issue of unsyncedIssues) {
      issuesToPush.push(await this.getFullLocalIssue(issue));
    }

    const pushResponse = await fetchApi("api/sync/issues/push", {
      method: "POST",
      data: { issues: issuesToPush },
    });

    if (!pushResponse.status) {
      throw new Error(pushResponse.message || "issues push failed");
    }

    const failedUuids = new Set();
    if (pushResponse.data?.errors?.length > 0) {
      for (const error of pushResponse.data.errors) {
        const match = error.match(/Issue ([a-f0-9-]{36}):/i);
        if (match) failedUuids.add(match[1]);
      }
    }

    let marked = 0;
    for (const issue of issuesToPush) {
      if (failedUuids.has(issue.uuid)) continue;
      marked++;
      if (typeof onEach === "function") onEach(marked, issuesToPush.length);

      await this.db.db.run(`UPDATE issues SET synced = 1 WHERE uuid = ?`, [
        issue.uuid,
      ]);
      await this.db.db.run(
        `UPDATE defects SET synced = 1 WHERE issue_uuid = ?`,
        [issue.uuid],
      );
      // תמונות/תקנים שנמחקו — סומנו כנשלחו (deleted_at נשלח ב-issues/push).
      // חדשים (לא מחוקים) נשארים synced=0 לטיפול בשלב התקנים/תמונות.
      await this.db.db.run(
        `UPDATE issue_images SET synced = 1 WHERE issue_uuid = ? AND deleted_at IS NOT NULL`,
        [issue.uuid],
      );
      await this.db.db.run(
        `UPDATE issue_standards SET synced = 1 WHERE issue_uuid = ? AND deleted_at IS NOT NULL`,
        [issue.uuid],
      );
    }
    return marked;
  }

  /**
   * העלאת תמונות תקנים (issue_standards) של דוח בודד, עם בריכת מקביליות.
   * מחזיר כמות שעובדה.
   */
  async _uploadStandardsForReport(reportUuid, onProgress = null) {
    const rowsResult = await this.db.db.query(
      `SELECT s.uuid, s.issue_uuid, s.standard_uuid, s.standard_image,
              s.image_path, s.description, s.display_order
       FROM issue_standards s
       JOIN issues i ON s.issue_uuid = i.uuid
       WHERE s.synced = 0 AND s.deleted_at IS NULL
         AND (s.image_path IS NOT NULL OR s.standard_image IS NOT NULL)
         AND i.report_uuid = ?`,
      [reportUuid],
    );
    const standards = rowsResult.values || [];
    const total = standards.length;
    if (total === 0) return 0;

    let done = 0;
    let index = 0;
    const CONCURRENCY = 5;
    const worker = async () => {
      while (index < standards.length) {
        const std = standards[index++];
        try {
          await this._uploadStandardBinary(std);
        } catch (e) {
          console.error(
            `[Push By Report] standard upload failed ${std.uuid}:`,
            e,
          );
        }
        done++;
        if (typeof onProgress === "function") onProgress(done, total);
      }
    };
    await Promise.all(
      Array.from({ length: Math.min(CONCURRENCY, total) }, () => worker()),
    );
    return done;
  }

  /**
   * העלאת תמונות תקלות (issue_images) של דוח בודד, עם בריכת מקביליות.
   * מחזיר כמות שעובדה.
   */
  async _uploadImagesForReport(reportUuid, onProgress = null) {
    const rowsResult = await this.db.db.query(
      `SELECT im.uuid, im.issue_uuid, im.image_path, im.image_type,
              im.description, im.is_edited, im.original_path, im.display_order
       FROM issue_images im
       JOIN issues i ON im.issue_uuid = i.uuid
       WHERE im.synced = 0 AND im.deleted_at IS NULL
         AND i.report_uuid = ?`,
      [reportUuid],
    );
    const images = rowsResult.values || [];
    const total = images.length;
    if (total === 0) return 0;

    let done = 0;
    let index = 0;
    const CONCURRENCY = 5;
    const worker = async () => {
      while (index < images.length) {
        const img = images[index++];
        try {
          await this._uploadImageBinary(img);
        } catch (e) {
          console.error(`[Push By Report] image upload failed ${img.uuid}:`, e);
        }
        done++;
        if (typeof onProgress === "function") onProgress(done, total);
      }
    };
    await Promise.all(
      Array.from({ length: Math.min(CONCURRENCY, total) }, () => worker()),
    );
    return done;
  }

  /**
   * ========================================
   * סנכרון תקלות - דו-כיווני (Push + Delta + Pull)
   * ========================================
   *
   * שלבים:
   * 1. Push: העלאת תקלות לא מסונכרנות (synced=0) לשרת
   * 2. Delta: קבלת רשימת כל התקלות מהשרת
   * 3. Reconciliation: השוואה מקומית - מה חסר / מה לעדכן
   * 4. Pull: הורדת תקלות חדשות/מעודכנות מהשרת
   * 5. Delete Locally: מחיקת תקלות שנמחקו בשרת
   * 6. Cleanup: עדכון timestamps
   */
  async syncIssues(detailCb = null) {
    await this.db.ensureInitialized();

    const result = {
      pushed: 0,
      pulled: 0,
      deletedLocally: 0,
      conflicts: 0,
      errors: [],
    };

    try {
      const authStore = useAuthStore();
      const userId = authStore.user?.id;

      if (!userId) {
        throw new Error("User ID not found - authentication required");
      }

      console.log(
        `[Sync Issues] ========== Starting Issues Sync for user: ${userId} ==========`,
      );

      // ============================================
      // שלב 1: Push - העלאת שינויים מקומיים (רק synced=0)
      // ============================================
      const unsyncedResult = await this.db.db.query(
        `SELECT issues.*, reports.title AS report_title
         FROM issues
         LEFT JOIN reports ON issues.report_uuid = reports.uuid
         WHERE issues.synced = 0`,
      );
      const unsyncedIssues = unsyncedResult.values || [];

      if (unsyncedIssues.length > 0) {
        console.log(
          `[Sync Issues] Step 1: Pushing ${unsyncedIssues.length} unsynced issues...`,
        );

        const issuesToPush = [];
        // מיפוי uuid → שם דוח לשימוש בשלב הסימון
        const reportTitleByUuid = {};
        for (let i = 0; i < unsyncedIssues.length; i++) {
          const issue = unsyncedIssues[i];
          reportTitleByUuid[issue.uuid] = issue.report_title || "";
          const fullIssue = await this.getFullLocalIssue(issue);
          issuesToPush.push(fullIssue);
        }

        const pushResponse = await fetchApi("api/sync/issues/push", {
          method: "POST",
          data: { issues: issuesToPush },
        });

        console.log(
          `[Sync Issues] Push response:`,
          JSON.stringify({
            status: pushResponse.status,
            message: pushResponse.message,
            processed: pushResponse.data?.processed,
            errors: pushResponse.data?.errors,
          }),
        );

        if (pushResponse.status) {
          // איסוף UUIDs שנכשלו
          const failedUuids = new Set();
          if (pushResponse.data?.errors?.length > 0) {
            console.log(
              `[Sync Issues] Server reported ${pushResponse.data.errors.length} per-issue errors:`,
              pushResponse.data.errors,
            );
            for (const error of pushResponse.data.errors) {
              const match = error.match(/Issue ([a-f0-9-]{36}):/i);
              if (match) {
                failedUuids.add(match[1]);
              }
            }
          }

          // סימון רק issues שהצליחו
          let markedCount = 0;
          for (const issue of issuesToPush) {
            if (!failedUuids.has(issue.uuid)) {
              markedCount++;
              // עדכון פירוט אחרי כל תקלה שמסומנת — המשתמש רואה התקדמות אמיתית
              if (typeof detailCb === "function") {
                detailCb(
                  markedCount,
                  issuesToPush.length,
                  reportTitleByUuid[issue.uuid] || "",
                );
              }
              console.log(
                `[Sync Issues] Marking issue ${issue.uuid} as synced...`,
              );

              // סימון התקלה עצמה
              await this.db.db.run(
                `UPDATE issues SET synced = 1 WHERE uuid = ?`,
                [issue.uuid],
              );

              // סימון ליקויים כמסונכרנים (טקסט בלבד, אין העלאה בינארית)
              await this.db.db.run(
                `UPDATE defects SET synced = 1 WHERE issue_uuid = ?`,
                [issue.uuid],
              );
              // סימון תמונות/תקנים שנמחקו כמסונכרנים (deleted_at נשלח ב-issuesPush)
              // תמונות/תקנים חדשים (לא מחוקים) נשארים synced=0 לטיפול ב-syncPendingImagesAsBinary
              await this.db.db.run(
                `UPDATE issue_images SET synced = 1 WHERE issue_uuid = ? AND deleted_at IS NOT NULL`,
                [issue.uuid],
              );
              await this.db.db.run(
                `UPDATE issue_standards SET synced = 1 WHERE issue_uuid = ? AND deleted_at IS NOT NULL`,
                [issue.uuid],
              );

              // אימות שהסימון הצליח
              const verifyResult = await this.db.db.query(
                `SELECT synced FROM issues WHERE uuid = ?`,
                [issue.uuid],
              );
              const verifiedSynced = verifyResult.values?.[0]?.synced;
              console.log(
                `[Sync Issues] ✅ Issue ${issue.uuid} synced flag after update: ${verifiedSynced}`,
              );

              result.pushed++;
            } else {
              console.warn(
                `[Sync Issues] ⚠️ Issue ${issue.uuid} failed to sync (in failedUuids)`,
              );
              result.errors.push(`Issue ${issue.uuid} failed to sync`);
            }
          }
          console.log(`[Sync Issues] ✅ Pushed ${result.pushed} issues`);
        } else {
          console.error(
            `[Sync Issues] ❌ Push failed - server returned status=false. Message: ${pushResponse.message}`,
          );
          result.errors.push(
            `Push failed: ${pushResponse.message || "unknown error"}`,
          );
        }
      } else {
        console.log("[Sync Issues] Step 1: No unsynced issues to push");
      }

      // ============================================
      // שלב 1.5: Push תמונות שהשתנו (binary multipart)
      // ============================================
      console.log("[Sync Issues] Step 1.5: Syncing pending images (binary)...");
      const imgSyncResult = await this.syncPendingImagesAsBinary();
      if (imgSyncResult.synced > 0) {
        console.log(
          `[Sync Issues] ✅ Synced ${imgSyncResult.synced} images/standards`,
        );
      }
      if (imgSyncResult.errors?.length > 0) {
        console.warn(
          `[Sync Issues] ⚠️ ${imgSyncResult.errors.length} image sync errors`,
        );
      }

      // ============================================
      // שלב 2: Delta - קבלת רשימת תקלות מהשרת
      // ============================================
      console.log("[Sync Issues] Step 2: Getting delta from server...");

      // קבלת UUIDs ו-timestamps מקומיים
      const localResult = await this.db.db.query(
        "SELECT uuid, updated_at FROM issues WHERE deleted_at IS NULL",
      );
      const localIssues = localResult.values || [];
      const localUuids = localIssues.map((i) => i.uuid);
      const localTimestamps = {};
      localIssues.forEach((i) => {
        localTimestamps[i.uuid] = i.updated_at;
      });

      // קבלת רשימת דוחות במכשיר שהורדו בלבד (Slim Sync)
      // כך השרת מחזיר תקלות רק עבור דוחות שהמשתמש הוריד למכשיר,
      // ולעולם לא נמשכות תקלות של דוחות שלא הורדו.
      const reportsResult = await this.db.db.query(
        "SELECT uuid FROM reports WHERE deleted_at IS NULL AND is_downloaded = 1",
      );
      const reportUuids = (reportsResult.values || []).map((r) => r.uuid);

      // Slim Sync guard: אם אין דוחות שהורדו למכשיר אין מה למשוך.
      // חשוב: שליחת report_uuids ריק לשרת תגרום לו להחזיר את *כל* התקלות
      // של המשתמש (ה-delta מסנן רק כשהרשימה לא ריקה) - בדיוק התקיעה שמנסים למנוע.
      if (reportUuids.length === 0) {
        console.log(
          "[Sync Issues] No downloaded reports - skipping issues Pull (Push only)",
        );
        await this.updateLastSyncTime("issues");
        console.log(
          `[Sync Issues] ========== Issues Sync Complete (push-only): pushed=${result.pushed} ==========`,
        );
        return result;
      }

      const deltaResponse = await this.fetchAllPages("api/sync/issues/delta", {
        user_id: userId,
        local_uuids: localUuids,
        local_timestamps: localTimestamps,
        report_uuids: reportUuids,
      });

      if (!deltaResponse.status) {
        throw new Error("Failed to get issues delta from server");
      }

      const serverData = deltaResponse.data || {};
      const serverIssues = Array.isArray(serverData.all) ? serverData.all : [];

      console.log(
        `[Sync Issues] Server has ${serverIssues.length} issues, local has ${localIssues.length}`,
      );

      // ============================================
      // שלב 3: Reconciliation - השוואה מקומית מול שרת
      // ============================================
      console.log("[Sync Issues] Step 3: Building reconciliation plan...");

      const plan = await this.getIssuesReconciliationPlan(serverIssues);
      console.log(
        `[Sync Issues] Plan: toPull=${plan.toPull.length}, toDeleteLocally=${plan.toDeleteLocally.length}, conflicts=${plan.conflicts.length}`,
      );

      // ============================================
      // שלב 4: Pull - הורדת תקלות חדשות/מעודכנות מהשרת
      // ============================================
      if (plan.toPull.length > 0) {
        console.log(
          `[Sync Issues] Step 4: Pulling ${plan.toPull.length} issues from server...`,
        );

        const serverIssues = await this.pullIssuesInChunks(plan.toPull);

        if (serverIssues.length > 0) {
          const total = serverIssues.length;
          let idx = 0;
          for (const serverIssue of serverIssues) {
            idx++;
            if (typeof detailCb === "function") {
              detailCb(idx, total, serverIssue.name || "");
            }
            await this.updateLocalIssue(serverIssue);
          }
          result.pulled = serverIssues.length;
          console.log(`[Sync Issues] ✅ Pulled ${result.pulled} issues`);
        }
      } else {
        console.log("[Sync Issues] Step 4: No server changes to pull");
      }

      // ============================================
      // שלב 5: Delete Locally - מחיקת תקלות שנמחקו בשרת
      // ============================================
      if (plan.toDeleteLocally.length > 0) {
        console.log(
          `[Sync Issues] Step 5: Deleting ${plan.toDeleteLocally.length} issues locally...`,
        );

        for (const uuid of plan.toDeleteLocally) {
          await this.db.db.run(
            `DELETE FROM issue_images WHERE issue_uuid = ?`,
            [uuid],
          );
          await this.db.db.run(`DELETE FROM defects WHERE issue_uuid = ?`, [
            uuid,
          ]);
          await this.db.db.run(
            `DELETE FROM issue_standards WHERE issue_uuid = ?`,
            [uuid],
          );
          await this.db.db.run(`DELETE FROM issues WHERE uuid = ?`, [uuid]);
        }
        result.deletedLocally = plan.toDeleteLocally.length;
        console.log(
          `[Sync Issues] ✅ Deleted ${result.deletedLocally} issues locally`,
        );
      }

      // ============================================
      // שלב 6: Cleanup - עדכון timestamp
      // ============================================
      result.conflicts = plan.conflicts.length;
      console.log("[Sync Issues] Step 6: Updating last sync time...");
      await this.updateLastSyncTime("issues");

      console.log(
        `[Sync Issues] ========== Issues Sync Complete: pushed=${result.pushed}, pulled=${result.pulled}, deleted=${result.deletedLocally} ==========`,
      );
    } catch (error) {
      console.error("[Sync Issues] Error in syncIssues:", error);
      result.errors.push(error.message);
    }

    return result;
  }

  /**
   * ========================================
   * קבלת תקלה מלאה מהמכשיר (עם defects, standards, images)
   * כולל גם רשומות מחוקות (עם deleted_at) לסנכרון לשרת
   * כולל מידע על הקטגוריה
   * ========================================
   */
  async getFullLocalIssue(issue) {
    // קבלת מידע על הקטגוריה (מ-report_categories)
    let categoryInfo = {};
    if (issue.category_uuid) {
      const categoryResult = await this.db.db.query(
        `SELECT uuid, name, icon, color FROM report_categories WHERE uuid = ?`,
        [issue.category_uuid],
      );
      if (categoryResult.values && categoryResult.values.length > 0) {
        const cat = categoryResult.values[0];
        categoryInfo = {
          category_uuid: cat.uuid, // שליחת UUID לשרת - שיוך ל-report_categories
          category_name: cat.name,
          category_icon: cat.icon,
          category_color: cat.color,
        };
      }
    }

    // קבלת ליקויים (כולל מחוקים - נשלח עם deleted_at לשרת)
    const defectsResult = await this.db.db.query(
      `SELECT * FROM defects WHERE issue_uuid = ? ORDER BY display_order`,
      [issue.uuid],
    );
    const defects = defectsResult.values || [];

    // קבלת תקנים — מטא-דאטא בלבד (ללא תמונות!)
    // תמונות תקנים מסתנכרנות בנפרד ב-syncPendingImagesAsBinary
    const standardsResult = await this.db.db.query(
      `SELECT uuid, standard_uuid, deleted_at FROM issue_standards WHERE issue_uuid = ? ORDER BY display_order`,
      [issue.uuid],
    );
    const standards = (standardsResult.values || []).map((std) => ({
      uuid: std.uuid,
      standard_uuid: std.standard_uuid,
      deleted_at: std.deleted_at || null,
    }));

    // קבלת תמונות — מטא-דאטא בלבד (ללא base64/נתיבים!)
    // תמונות מסתנכרנות בנפרד ב-syncPendingImagesAsBinary (multipart binary)
    const imagesResult = await this.db.db.query(
      `SELECT uuid, image_type, description, is_edited, display_order, deleted_at 
       FROM issue_images WHERE issue_uuid = ? ORDER BY display_order`,
      [issue.uuid],
    );
    const images = (imagesResult.values || []).map((img) => ({
      uuid: img.uuid,
      image_type: img.image_type,
      caption: img.description || "",
      is_edited: img.is_edited,
      display_order: img.display_order,
      deleted_at: img.deleted_at || null,
    }));

    return {
      ...issue,
      ...categoryInfo, // הוספת מידע על הקטגוריה
      defects,
      standards,
      images,
    };
  }

  /**
   * ========================================
   * הכנת תוכנית סנכרון לתקלות (Pull + Delete בלבד)
   * Push כבר מטופל ב-syncIssues שלב 1
   * ========================================
   */
  async getIssuesReconciliationPlan(serverIssues) {
    const plan = {
      toPull: [],
      toDeleteLocally: [],
      conflicts: [],
    };

    // כל ה-UUIDs המקומיים (כולל synced) לזיהוי תקלות חדשות מהשרת
    const allLocalResult = await this.db.db.query(
      "SELECT uuid, updated_at, synced, deleted_at FROM issues",
    );
    const localMap = new Map(
      (allLocalResult.values || []).map((i) => [i.uuid, i]),
    );

    const serverMap = new Map(serverIssues.map((i) => [i.uuid, i]));

    // מעבר על תקלות מקומיות - בדיקה אם שרת מחק או עדכן
    for (const [uuid, localIssue] of localMap) {
      const serverIssue = serverMap.get(uuid);

      // תקלה מחוקה מקומית - דלג (כבר נשלחה ב-Push)
      if (localIssue.deleted_at) {
        continue;
      }

      if (!serverIssue) {
        // תקלה קיימת רק מקומית - לא צריך לעשות כלום (Push כבר טיפל)
        continue;
      }

      // תקלה נמחקה בשרת → מחק מקומית
      if (serverIssue.deleted_at) {
        plan.toDeleteLocally.push(uuid);
        continue;
      }

      // תקלה קיימת בשני המקומות → בדוק האם השרת עדכני יותר
      const conflict = await this.checkConflict(localIssue, serverIssue);

      if (conflict.hasConflict) {
        plan.conflicts.push({
          uuid: uuid,
          localTime: localIssue.updated_at,
          serverTime: serverIssue.updated_at,
          resolution: conflict.winner,
        });
      }

      if (conflict.winner === "server") {
        plan.toPull.push(uuid);
      }
    }

    // מעבר על תקלות שרת - חדשות שלא קיימות מקומית
    for (const serverIssue of serverIssues) {
      if (!localMap.has(serverIssue.uuid)) {
        if (!serverIssue.deleted_at) {
          plan.toPull.push(serverIssue.uuid);
        }
      }
    }

    return plan;
  }

  /**
   * ========================================
   * הורדת תמונה מהשרת לבסיס הנתונים המקומי
   * ========================================
   */
  async downloadImageToLocal(imageUrl) {
    try {
      // אם זה כבר base64, נחזיר כמו שהוא
      if (imageUrl && imageUrl.startsWith("data:")) {
        return imageUrl;
      }

      // בנייה של URL מלא
      const fullUrl = imageUrl.startsWith("http")
        ? imageUrl
        : `${this.apiBaseUrl}${imageUrl.startsWith("/") ? "" : "/"}${imageUrl}`;

      // הורדת התמונה
      const response = await fetch(fullUrl);
      if (!response.ok) {
        throw new Error(`Failed to download image: ${response.statusText}`);
      }

      const blob = await response.blob();
      return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onloadend = () => resolve(reader.result);
        reader.onerror = reject;
        reader.readAsDataURL(blob);
      });
    } catch (error) {
      console.error("[Sync] Error downloading image:", error);
      return imageUrl; // מחזירים את ה-URL המקורי במקרה של שגיאה
    }
  }

  /**
   * ========================================
   * עדכון תקלה מקומית מהשרת
   * ========================================
   */
  async updateLocalIssue(serverIssue) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();

    // בדיקה אם קיים
    const exists = await this.db.db.query(
      "SELECT uuid FROM issues WHERE uuid = ?",
      [serverIssue.uuid],
    );

    // issue_number: מזהה הסדר מהשרת (MySQL id) — ערך ייחודי ועולה, משמש למיון ב-SQLite
    const issueOrderKey = String(
      serverIssue.id || serverIssue.issue_number || 0,
    );

    if (exists.values && exists.values.length > 0) {
      // עדכון — כולל issue_number כדי לתקן מיון לקוי על מכשירים ישנים
      await this.db.db.run(
        `UPDATE issues SET
          name = ?, recommendation = ?, location = ?,
          custom_standard = ?, has_cost = ?, price_per_unit = ?, quantity = ?,
          unit = ?, status = ?, control_status = ?, assigned_user_id = ?,
          issue_number = ?, display_order = ?, updated_at = ?, synced = 1
        WHERE uuid = ?`,
        [
          serverIssue.name,
          serverIssue.recommendation,
          serverIssue.location,
          serverIssue.custom_standard,
          serverIssue.has_cost ? 1 : 0,
          serverIssue.price_per_unit || 0,
          serverIssue.quantity || 1,
          serverIssue.unit || 'יחידה',
          serverIssue.status,
          serverIssue.control_status || "not-display",
          serverIssue.assigned_user_id || null,
          issueOrderKey,
          serverIssue.display_order ?? 0,
          serverIssue.updated_at,
          serverIssue.uuid,
        ],
      );
    } else {
      // וידוא שקטגוריה קיימת - אם אין, ניצור קטגוריית ברירת מחדל
      let categoryUuid = serverIssue.category_uuid;
      const reportUuid = serverIssue.report_uuid;

      if (!categoryUuid) {
        // יצירת קטגוריית ברירת מחדל אם אין
        categoryUuid = await this.ensureReportCategoryExists(
          reportUuid,
          t('common.noCategory'),
          "mdi-help-circle",
        );
      } else {
        categoryUuid = await this.ensureReportCategoryExists(
          reportUuid,
          serverIssue.category_name,
          serverIssue.category_icon,
        );
      }

      // הכנסה
      await this.db.db.run(
        `INSERT INTO issues (
          uuid, report_uuid, category_uuid, issue_number, name,
          recommendation, location, custom_standard,
          has_cost, price_per_unit, quantity, unit, status, control_status,
          assigned_user_id, display_order, synced,
          created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)`,
        [
          serverIssue.uuid,
          serverIssue.report_uuid,
          categoryUuid,
          issueOrderKey,
          serverIssue.name,
          serverIssue.recommendation,
          serverIssue.location,
          serverIssue.custom_standard,
          serverIssue.has_cost ? 1 : 0,
          serverIssue.price_per_unit || 0,
          serverIssue.quantity || 1,
          serverIssue.unit || 'יחידה',
          serverIssue.status,
          serverIssue.control_status || "not-display",
          serverIssue.assigned_user_id || null,
          serverIssue.display_order ?? 0,
          serverIssue.created_at || timestamp,
          serverIssue.updated_at,
        ],
      );
    }

    // עדכון defects, standards, images עם UPSERT (מחיקה רכה)
    if (serverIssue.defects && serverIssue.defects.length > 0) {
      // ליקויים: UPSERT עם מחיקה רכה
      for (const defect of serverIssue.defects) {
        await this.db.db.run(
          `INSERT OR REPLACE INTO defects 
           (uuid, issue_uuid, defect_number, description, display_order, deleted_at, synced, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, 1, COALESCE((SELECT created_at FROM defects WHERE uuid = ?), ?), ?)`,
          [
            defect.uuid || this.db.generateUUID(),
            serverIssue.uuid,
            defect.defect_number,
            defect.description,
            defect.display_order || 0,
            defect.deleted_at || null,
            defect.uuid || this.db.generateUUID(),
            timestamp,
            timestamp,
          ],
        );
      }
    }

    if (serverIssue.standards && serverIssue.standards.length > 0) {
      // תקנים: UPSERT — הורדת תמונות כקבצים פיזיים
      for (const standard of serverIssue.standards) {
        const standardImagePath = standard.standard_image || standard.image;
        const standardUuid = standard.uuid || this.db.generateUUID();
        let localImagePath = null;

        if (
          standardImagePath &&
          !fileStorageService.isBase64(standardImagePath)
        ) {
          // הורדה מהשרת ושמירה כקובץ מקומי
          const existingPath = fileStorageService.getStandardPath(standardUuid);
          if (await fileStorageService.exists(existingPath)) {
            localImagePath = existingPath;
            console.log(
              `[Sync] Standard ${standardUuid} already exists locally`,
            );
          } else {
            console.log(
              `[Sync] Downloading standard image: ${standardImagePath}`,
            );
            localImagePath = await fileStorageService.downloadAndSave(
              standardImagePath,
              "standards",
              `${standardUuid}.jpg`,
            );
          }
        }

        // Fallback — לעולם לא לשמור נתיב שרת ב-SQLite המקומי
        if (
          !localImagePath &&
          standardImagePath &&
          !fileStorageService.isLocalFile(standardImagePath)
        ) {
          console.warn(
            `[Sync] Standard ${standardUuid}: download failed, storing null (will retry)`,
          );
        }
        const imageToStore = localImagePath || null;

        await this.db.db.run(
          `INSERT OR REPLACE INTO issue_standards 
           (uuid, issue_uuid, standard_uuid, standard_image, image_path, display_order, deleted_at, synced, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, 1, COALESCE((SELECT created_at FROM issue_standards WHERE uuid = ?), ?), ?)`,
          [
            standardUuid,
            serverIssue.uuid,
            standard.standard_uuid || null,
            imageToStore,
            imageToStore,
            standard.display_order || 0,
            standard.deleted_at || null,
            standardUuid,
            timestamp,
            timestamp,
          ],
        );
      }
    }

    if (serverIssue.images !== undefined) {
      // איסוף תמונות קיימות מקומית (לזיהוי מה כבר הורד)
      const existingImagesResult = await this.db.db.query(
        `SELECT uuid, image_path, original_path, synced FROM issue_images WHERE issue_uuid = ?`,
        [serverIssue.uuid],
      );
      const existingImagesMap = new Map(
        (existingImagesResult.values || []).map((img) => [img.uuid, img]),
      );

      // איסוף UUIDs מהשרת לזיהוי תמונות שנמחקו בשרת
      // (השרת מחזיר רק תמונות פעילות — deleted_at IS NULL)
      const serverImageUuids = new Set(
        serverIssue.images.map((img) => img.uuid).filter(Boolean),
      );

      // מחיקת תמונות שלא קיימות יותר בשרת (DB + קובץ)
      // חשוב: רץ גם כשהמערך ריק (כל התמונות נמחקו)
      for (const [localUuid, localImg] of existingImagesMap) {
        if (!serverImageUuids.has(localUuid)) {
          // מחיקת קובץ מהמכשיר
          if (fileStorageService.isLocalFile(localImg.image_path)) {
            await fileStorageService.deleteImage(localImg.image_path);
          }
          if (fileStorageService.isLocalFile(localImg.original_path)) {
            await fileStorageService.deleteImage(localImg.original_path);
          }
          await this.db.db.run(`DELETE FROM issue_images WHERE uuid = ?`, [
            localUuid,
          ]);
        }
      }

      for (const image of serverIssue.images) {
        const imageUuid = image.uuid || this.db.generateUUID();
        const imagePath = image.image_path || image.path;
        const existingLocal = existingImagesMap.get(imageUuid);

        let localImagePath = null;
        let localOriginalPath = null;

        // === תמונה ראשית ===
        const expectedFilePath = fileStorageService.getIssuePath(imageUuid);
        if (
          existingLocal &&
          fileStorageService.isLocalFile(existingLocal.image_path)
        ) {
          // כבר יש קובץ מקומי — דלג על הורדה
          console.log(
            `[Sync] Image ${imageUuid} file exists locally — skipping download`,
          );
          localImagePath = existingLocal.image_path;
        } else if (imagePath && !fileStorageService.isBase64(imagePath)) {
          // הורדה מהשרת ושמירה כקובץ
          if (await fileStorageService.exists(expectedFilePath)) {
            localImagePath = expectedFilePath;
          } else {
            console.log(`[Sync] Downloading issue image: ${imagePath}`);
            localImagePath = await fileStorageService.downloadAndSave(
              imagePath,
              "issues",
              `${imageUuid}.jpg`,
            );
          }
        }

        // Fallback — לעולם לא לשמור נתיב שרת ב-SQLite המקומי!
        // אם ההורדה נכשלה, שומרים null — בסנכרון הבא ננסה שוב
        if (
          !localImagePath &&
          imagePath &&
          !fileStorageService.isLocalFile(imagePath)
        ) {
          console.warn(
            `[Sync] Image ${imageUuid}: download failed, storing null (will retry)`,
          );
        }

        // === תמונה מקורית ===
        const originalPath = image.original_path;
        if (
          existingLocal &&
          fileStorageService.isLocalFile(existingLocal.original_path)
        ) {
          localOriginalPath = existingLocal.original_path;
        } else if (originalPath && !fileStorageService.isBase64(originalPath)) {
          const expectedOrigPath = fileStorageService.getIssuePath(
            imageUuid,
            true,
          );
          if (await fileStorageService.exists(expectedOrigPath)) {
            localOriginalPath = expectedOrigPath;
          } else {
            console.log(`[Sync] Downloading original image: ${originalPath}`);
            localOriginalPath = await fileStorageService.downloadAndSave(
              originalPath,
              "issues",
              `original_${imageUuid}.jpg`,
            );
          }
        }
        // Fallback — לעולם לא לשמור נתיב שרת ב-SQLite המקומי
        if (
          localOriginalPath &&
          !fileStorageService.isLocalFile(localOriginalPath)
        ) {
          console.warn(
            `[Sync] Original ${imageUuid}: not a local file, storing null`,
          );
          localOriginalPath = null;
        }

        // UPSERT — שמירת נתיב קובץ מקומי בלבד (לא נתיבי שרת!)
        // description (כותרת) תמיד מגיע מהשרת — מבטיח סנכרון בין מכשירים
        // אם השרת לא העלה תמונה (image_path ריק) ויש לנו קובץ מקומי שטרם הועלה → שמור synced=0
        const serverHasImage = !!(image.image_path || image.path);
        const keepSynced0 =
          !serverHasImage &&
          existingLocal &&
          fileStorageService.isLocalFile(existingLocal.image_path) &&
          existingLocal.synced === 0;
        const imageSyncedValue = keepSynced0 ? 0 : 1;
        await this.db.db.run(
          `INSERT OR REPLACE INTO issue_images 
           (uuid, issue_uuid, image_path, image_type, is_edited, description, original_path, display_order, synced, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, COALESCE((SELECT created_at FROM issue_images WHERE uuid = ?), ?), ?)`,
          [
            imageUuid,
            serverIssue.uuid,
            localImagePath,
            image.image_type || image.type || "photo",
            Number(image.is_edited) ? 1 : 0,
            image.caption || image.description || "",
            localOriginalPath,
            image.display_order || 0,
            imageSyncedValue,
            imageUuid,
            timestamp,
            timestamp,
          ],
        );
      }
    }

    console.log(`[Sync Issues] Updated issue: ${serverIssue.uuid}`);
  }

  /**
   * ========================================
   * הכנת תוכנית סנכרון (Reconciliation Plan)
   * ========================================
   *
   * משווה דוחות מקומיים מול שרת ומחליט:
   * - מה להעלות (toPush)
   * - מה להוריד (toPull)
   * - מה למחוק מקומית (toDeleteLocally)
   * - מה בקונפליקט (conflicts)
   */
  async getReconciliationPlan(serverReports) {
    const plan = {
      toPush: [], // דוחות להעלאה
      toPull: [], // UUIDs להורדה
      toDeleteLocally: [], // UUIDs למחיקה מקומית (נמחקו בשרת)
      conflicts: [], // קונפליקטים
    };

    // משיכת רשומות לא מסונכרנות בלבד לצורך Push (אופטימיזציה)
    // + דוחות שהורדו למכשיר (is_downloaded=1) לצורך עדכון LWW מהשרת
    const authStore = useAuthStore();
    const reportScope = this.getLocalReportScope(authStore);
    const localResult = await this.db.db.query(
      `SELECT * FROM reports WHERE ${reportScope.clause} AND (synced = 0 OR deleted_at IS NOT NULL OR is_downloaded = 1)`,
      [reportScope.value],
    );
    const localReports = localResult.values || [];

    // יצירת Map לגישה מהירה
    const serverMap = new Map(serverReports.map((r) => [r.uuid, r]));

    // ============================================
    // מעבר על דוחות מקומיים
    // ============================================
    for (const localReport of localReports) {
      const serverReport = serverMap.get(localReport.uuid);

      // דלג על דוחות שכבר מחוקים מקומית
      if (localReport.deleted_at) {
        // אם נמחק מקומית ועדיין לא סונכרן → העלה את המחיקה
        if (localReport.synced === 0) {
          plan.toPush.push(localReport);
        }
        continue;
      }

      if (!serverReport) {
        // דוח קיים רק מקומית
        if (localReport.synced === 0) {
          // יש שינויים → העלה
          plan.toPush.push(localReport);
        }
        // אם synced=1 זה אומר שהדוח כבר בשרת, פשוט השרת לא החזיר אותו (לא השתנה)
      } else {
        // בדיקה אם הדוח נמחק בשרת
        if (serverReport.deleted_at) {
          // דוח נמחק בשרת → מחק מקומית
          plan.toDeleteLocally.push(localReport.uuid);
          continue;
        }

        if (
          (serverReport.current_user_pdf_record_uuid || null) !==
          (localReport.current_user_pdf_record_uuid || null)
        ) {
          if (localReport.is_downloaded === 1) {
            plan.toPull.push(localReport.uuid);
          }
          continue;
        }

        // דוח קיים בשני המקומות → בדוק קונפליקט
        const conflict = await this.checkConflict(localReport, serverReport);

        if (conflict.hasConflict) {
          plan.conflicts.push({
            uuid: localReport.uuid,
            localTime: localReport.updated_at,
            serverTime: serverReport.updated_at,
            resolution: conflict.winner,
          });
        }

        // checkConflict כבר החליט מי מנצח
        if (conflict.winner === "server") {
          // שרת ניצח → הורד, אך ורק אם הדוח כבר הורד למכשיר (Slim Sync)
          if (localReport.is_downloaded === 1) {
            plan.toPull.push(localReport.uuid);
          }
        } else if (localReport.synced === 0) {
          // מקומי ניצח או יש שינויים מקומיים → העלה
          plan.toPush.push(localReport);
        }
        // אם synced=1 ו-winner=local (אותם timestamps) → לא צריך לעשות כלום
      }
    }

    // ============================================
    // מעבר על דוחות שרת חדשים
    // ============================================
    // Slim Sync: לעולם לא מורידים דוחות חדשים מהשרת אוטומטית.
    // הורדה מתבצעת אך ורק ביוזמת המשתמש דרך downloadReportToDevice().
    // (הלוגיקה הישנה שהוסיפה דוחות שרת חדשים ל-toPull הוסרה בכוונה.)

    return plan;
  }

  /**
   * ========================================
   * בדיקת קונפליקט בין מקומי לשרת
   * ========================================
   *
   * Last-Write-Wins (LWW) לפי updated_at
   * אם אין שינויים מקומיים (synced=1) - בודק אם השרת עדכני יותר
   * אם יש שינויים מקומיים (synced=0) - משווה timestamps
   */
  async checkConflict(localRecord, serverRecord) {
    const result = {
      hasConflict: false,
      winner: "local", // ברירת מחדל: לא צריך לעשות כלום
    };

    const localTime = new Date(localRecord.updated_at).getTime();
    const serverTime = new Date(serverRecord.updated_at).getTime();

    if (localRecord.synced === 1) {
      // אין שינויים מקומיים - בדוק אם השרת עדכני יותר
      if (serverTime > localTime + 1000) {
        // שרת עדכני יותר (הפרש > 1 שניה) → משוך מהשרת
        result.winner = "server";
      }
      // אחרת: timestamps זהים → לא צריך לעשות כלום (winner נשאר "local")
      return result;
    }

    // יש שינויים מקומיים (synced=0) - השוואת timestamps
    if (Math.abs(localTime - serverTime) > 1000) {
      // הפרש > 1 שניה
      result.hasConflict = true;
      result.winner = serverTime > localTime ? "server" : "local";
      console.log(
        `[Sync] Conflict detected for ${localRecord.uuid}: localTime=${localRecord.updated_at}, serverTime=${serverRecord.updated_at}, winner=${result.winner}`,
      );
    }

    return result;
  }

  /**
   * ========================================
   * עדכון דוח מקומי מהשרת
   * ========================================
   */
  async updateLocalReport(serverReport) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();

    // בדיקה אם קיים
    const exists = await this.db.db.query(
      "SELECT uuid FROM reports WHERE uuid = ?",
      [serverReport.uuid],
    );

    if (exists.values && exists.values.length > 0) {
      // עדכון - כולל user_id
      await this.db.db.run(
        `UPDATE reports SET
          user_id = ?, organization_id = ?, title = ?, file_name = ?, client_name = ?, claim_number = ?, phone = ?,
          purpose = ?, address = ?, visit_date = ?, revisit_date = ?, editor_name = ?, inspector_name = ?,
          include_testimony = ?, testimony_text = ?, structure_description = ?, structure_image = ?,
          documents_reviewed = ?, notes = ?, conclusions = ?, client_signature = ?, status = ?,
          has_current_user_pdf = ?, current_user_pdf_record_uuid = ?, current_user_pdf_share_url = ?,
          updated_at = ?, synced = 1
        WHERE uuid = ?`,
        [
          serverReport.user_id,
          serverReport.organization_id,
          serverReport.title,
          serverReport.file_name,
          serverReport.client_name,
          serverReport.claim_number || null,
          serverReport.phone,
          serverReport.purpose,
          serverReport.address,
          serverReport.visit_date,
          serverReport.revisit_date,
          serverReport.editor_name,
          serverReport.inspector_name,
          serverReport.include_testimony ? 1 : 0,
          serverReport.testimony_text,
          serverReport.structure_description,
          serverReport.structure_image,
          serverReport.documents_reviewed,
          serverReport.notes,
          serverReport.conclusions || null,
          serverReport.client_signature,
          serverReport.status,
          serverReport.has_current_user_pdf ? 1 : 0,
          serverReport.current_user_pdf_record_uuid || null,
          serverReport.current_user_pdf_share_url || null,
          serverReport.updated_at,
          serverReport.uuid,
        ],
      );
    } else {
      // הכנסה - כולל user_id וגם organization_id
      await this.db.db.run(
        `INSERT INTO reports (
          uuid, user_id, organization_id, title, file_name, client_name, claim_number, phone, purpose, address,
          visit_date, revisit_date, editor_name, inspector_name, include_testimony, testimony_text,
          structure_description, structure_image, documents_reviewed, notes, conclusions, client_signature,
          status, has_current_user_pdf, current_user_pdf_record_uuid, current_user_pdf_share_url,
          synced, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)`,
        [
          serverReport.uuid,
          serverReport.user_id,
          serverReport.organization_id,
          serverReport.title,
          serverReport.file_name,
          serverReport.client_name,
          serverReport.claim_number || null,
          serverReport.phone,
          serverReport.purpose,
          serverReport.address,
          serverReport.visit_date,
          serverReport.revisit_date,
          serverReport.editor_name,
          serverReport.inspector_name,
          serverReport.include_testimony ? 1 : 0,
          serverReport.testimony_text,
          serverReport.structure_description,
          serverReport.structure_image,
          serverReport.documents_reviewed,
          serverReport.notes,
          serverReport.conclusions || null,
          serverReport.client_signature,
          serverReport.status,
          serverReport.has_current_user_pdf ? 1 : 0,
          serverReport.current_user_pdf_record_uuid || null,
          serverReport.current_user_pdf_share_url || null,
          serverReport.created_at || timestamp,
          serverReport.updated_at,
        ],
      );
    }
  }

  /**
   * ========================================
   * מחיקת דוח מקומי (Hard Delete)
   * ========================================
   *
   * נקרא כאשר דוח נמחק בשרת וצריך לסנכרן את המחיקה למכשיר
   */
  async deleteLocalReport(uuid) {
    await this.db.ensureInitialized();

    try {
      // מחיקה פיזית של הדוח ושל כל הנתונים הקשורים
      console.log(`[Sync] Deleting report locally: ${uuid}`);

      // מחיקת תמונות תקלות
      await this.db.db.run(
        `DELETE FROM issue_images WHERE issue_uuid IN (SELECT uuid FROM issues WHERE report_uuid = ?)`,
        [uuid],
      );

      // מחיקת ליקויים
      await this.db.db.run(
        `DELETE FROM defects WHERE issue_uuid IN (SELECT uuid FROM issues WHERE report_uuid = ?)`,
        [uuid],
      );

      // מחיקת תקנים
      await this.db.db.run(
        `DELETE FROM issue_standards WHERE issue_uuid IN (SELECT uuid FROM issues WHERE report_uuid = ?)`,
        [uuid],
      );

      // מחיקת תקלות
      await this.db.db.run(`DELETE FROM issues WHERE report_uuid = ?`, [uuid]);

      // מחיקת קטגוריות הדוח
      await this.db.db.run(
        `DELETE FROM report_categories WHERE report_uuid = ?`,
        [uuid],
      );

      // מחיקת הדוח עצמו
      await this.db.db.run(`DELETE FROM reports WHERE uuid = ?`, [uuid]);

      console.log(
        `[Sync] ✅ Report ${uuid} deleted locally with all related data`,
      );
    } catch (error) {
      console.error(`[Sync] Error deleting report ${uuid}:`, error);
      throw error;
    }
  }

  /**
   * ========================================
   * מחיקת כל הדוחות מהמכשיר (Hard Delete מלא)
   * ========================================
   *
   * מנקה את כל נתוני הדוחות מה-SQLite המקומי (דוחות, קטגוריות, תקלות, ליקויים,
   * תקנים ותמונות). דוחות שיורדו מחדש לפי דרישה דרך אייקון הענן.
   * אינו נוגע בתלויות גלובליות (קטגוריות/תקנים/תגיות).
   */
  async clearAllLocalReports() {
    await this.db.ensureInitialized();

    try {
      console.log("[Sync] Clearing ALL local reports from device...");

      await this.db.db.run(`DELETE FROM issue_images`);
      await this.db.db.run(`DELETE FROM defects`);
      await this.db.db.run(`DELETE FROM issue_standards`);
      await this.db.db.run(`DELETE FROM issues`);
      await this.db.db.run(`DELETE FROM report_categories`);
      await this.db.db.run(`DELETE FROM reports`);

      console.log("[Sync] ✅ All local reports cleared from device");
    } catch (error) {
      console.error("[Sync] Error clearing all local reports:", error);
      throw error;
    }
  }

  /**
   * ========================================
   * סנכרון קטגוריות דוח (report_categories) - דו-כיווני
   * ========================================
   */
  async syncReportCategories() {
    await this.db.ensureInitialized();

    const result = {
      pushed: 0,
      pulled: 0,
      errors: [],
    };

    try {
      console.log("[Sync] ========== Syncing Report Categories ==========");

      // שלב 1: Push - העלאת קטגוריות מקומיות לשרת
      console.log("[Sync] Phase 1: Pushing local report_categories...");
      const localCategories = await this.db.db.query(
        `SELECT rc.*, r.uuid as report_uuid 
         FROM report_categories rc 
         JOIN reports r ON rc.report_uuid = r.uuid
         WHERE rc.synced = 0`,
      );

      console.log(
        `[Sync] Found ${
          localCategories.values?.length || 0
        } unsynced report categories`,
      );

      if (localCategories.values && localCategories.values.length > 0) {
        const categoriesToPush = localCategories.values.map((cat) => ({
          uuid: cat.uuid,
          report_uuid: cat.report_uuid,
          name: cat.name,
          icon: cat.icon || null,
          display_order: cat.display_order ?? 0,
          created_at: cat.created_at,
          updated_at: cat.updated_at,
          deleted_at: cat.deleted_at || null,
        }));

        try {
          const response = await fetchApi("api/sync/report-categories/push", {
            method: "POST",
            data: { categories: categoriesToPush },
          });

          if (response.status) {
            // סימון כמסונכרן
            for (const category of localCategories.values) {
              await this.db.db.run(
                `UPDATE report_categories SET synced = 1 WHERE uuid = ?`,
                [category.uuid],
              );
              result.pushed++;
            }
            console.log(`[Sync] ✅ Pushed ${result.pushed} report categories`);
          }
        } catch (error) {
          console.error("[Sync] Error pushing report_categories:", error);
          result.errors.push({
            operation: "push",
            error: error.message,
          });
        }
      }

      // שלב 2: Pull - הורדת קטגוריות מהשרת
      console.log("[Sync] Phase 2: Pulling report_categories from server...");

      // קבלת רשימת הדוחות במכשיר
      const reportsResult = await this.db.db.query(
        `SELECT uuid FROM reports WHERE deleted_at IS NULL`,
      );
      const reportUuids = reportsResult.values?.map((r) => r.uuid) || [];

      if (reportUuids.length > 0) {
        const pullResponse = await fetchApi(
          "api/sync/report-categories/delta",
          {
            method: "POST",
            data: { report_uuids: reportUuids },
          },
        );

        if (pullResponse.status && pullResponse.data) {
          const serverCategories = pullResponse.data.all || [];
          console.log(
            `[Sync] Received ${serverCategories.length} report categories from server`,
          );

          for (const serverCategory of serverCategories) {
            try {
              // בדיקה ראשונה: האם קיימת כפילות פעילה (אותו report_uuid + name)
              const duplicateCheck = await this.db.db.query(
                `SELECT uuid, updated_at FROM report_categories 
                 WHERE report_uuid = ? AND name = ? AND deleted_at IS NULL
                 ORDER BY created_at ASC LIMIT 1`,
                [serverCategory.report_uuid, serverCategory.name],
              );

              const localDuplicate =
                duplicateCheck.values && duplicateCheck.values.length > 0
                  ? duplicateCheck.values[0]
                  : null;

              if (
                localDuplicate &&
                localDuplicate.uuid !== serverCategory.uuid
              ) {
                // קיימת קטגוריה פעילה בשם זהה עם UUID אחר.
                // לא ממזגים UUID כדי לא לשחזר/למחוק זהות קטגוריה שנוצרה מחדש.
                if (!serverCategory.deleted_at) {
                  await this.db.db.run(
                    `UPDATE report_categories SET synced = 0 WHERE uuid = ?`,
                    [localDuplicate.uuid],
                  );
                }
                continue;
              }

              // בדיקה שנייה: האם קיים לפי UUID
              const uuidCheck = await this.db.db.query(
                `SELECT * FROM report_categories WHERE uuid = ?`,
                [serverCategory.uuid],
              );

              const exists =
                uuidCheck.values && uuidCheck.values.length > 0
                  ? uuidCheck.values[0]
                  : null;

              if (exists) {
                // עדכון אם השרת חדש יותר
                const serverTime = new Date(serverCategory.updated_at);
                const localTime = new Date(exists.updated_at);

                if (serverTime > localTime) {
                  await this.db.db.run(
                    `UPDATE report_categories 
                     SET name = ?, icon = ?, display_order = ?, updated_at = ?, deleted_at = ?, synced = 1 
                     WHERE uuid = ?`,
                    [
                      serverCategory.name,
                      serverCategory.icon || null,
                      serverCategory.display_order ?? 0,
                      serverCategory.updated_at,
                      serverCategory.deleted_at || null,
                      serverCategory.uuid,
                    ],
                  );
                  console.log(
                    `[Sync] ✅ Report category updated: ${serverCategory.name}`,
                  );
                }
              } else {
                // הוספה חדשה רק אם אין כפילות
                await this.db.db.run(
                  `INSERT INTO report_categories 
                   (uuid, report_uuid, name, icon, display_order, synced, created_at, updated_at, deleted_at) 
                   VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)`,
                  [
                    serverCategory.uuid,
                    serverCategory.report_uuid,
                    serverCategory.name,
                    serverCategory.icon || null,
                    serverCategory.display_order ?? 0,
                    serverCategory.created_at,
                    serverCategory.updated_at,
                    serverCategory.deleted_at || null,
                  ],
                );
                result.pulled++;
                console.log(
                  `[Sync] ✅ Report category added: ${serverCategory.name}`,
                );
              }
            } catch (error) {
              console.error(
                `[Sync] Error processing category ${serverCategory.uuid}:`,
                error,
              );
              result.errors.push({
                uuid: serverCategory.uuid,
                operation: "pull",
                error: error.message,
              });
            }
          }
        }
      }

      console.log(
        `[Sync] Report categories sync complete: pushed=${result.pushed}, pulled=${result.pulled}`,
      );
      return result;
    } catch (error) {
      console.error("[Sync] Failed to sync report categories:", error);
      throw error;
    }
  }

  /**
   * ========================================
   * סנכרון קטגוריות גלובליות (חד-כיווני מהשרת)
   * ========================================
   */
  async syncCategories() {
    try {
      console.log("[Sync] Pulling categories from server...");

      // קבלת כל הקטגוריות מהשרת
      const response = await fetchApi("api/categories");

      if (!response.status || !response.data) {
        throw new Error("Failed to fetch categories from server");
      }

      const serverCategories = response.data;
      console.log(
        `[Sync] Received ${serverCategories.length} categories from server`,
      );

      // רק native - שומרים ב-SQLite
      if (Capacitor.isNativePlatform()) {
        await this.db.ensureInitialized();

        // מחיקת כל הקטגוריות הקיימות (full refresh)
        await this.db.db.run(`DELETE FROM categories`);

        // הכנסת קטגוריות חדשות
        const now = new Date().toISOString();
        for (const category of serverCategories) {
          await this.db.db.run(
            `INSERT INTO categories (id, uuid, name, icon, color, is_active, created_at, updated_at) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
            [
              category.id ?? null,
              category.uuid,
              category.name,
              category.icon || "",
              category.color || null,
              category.is_active || 1,
              category.created_at || now,
              category.updated_at || now,
            ],
          );
        }

        console.log("[Sync] ✅ Categories synced to device");
      }

      return { count: serverCategories.length };
    } catch (error) {
      console.error("[Sync] Failed to sync categories:", error);
      throw error;
    }
  }

  /**
   * ========================================
   * סנכרון קטגוריות מותאמות אישית (דו-כיווני)
   * ========================================
   */
  async syncMyCategories() {
    await this.db.ensureInitialized();

    const result = {
      pushed: 0,
      pulled: 0,
      errors: [],
    };

    try {
      console.log("[Sync] ========== Syncing My Categories ==========");

      // שלב 1: Push - העלאת קטגוריות מקומיות לשרת
      console.log("[Sync] Phase 1: Pushing local my_categories...");
      const localCategories = await this.db.db.query(
        `SELECT * FROM my_categories WHERE synced = 0 OR synced IS NULL`,
      );

      if (localCategories.values && localCategories.values.length > 0) {
        for (const category of localCategories.values) {
          try {
            console.log(
              `[Sync] Pushing my_category: ${category.name} (${category.uuid})`,
            );

            const response = await fetchApi("api/sync/my-categories", {
              method: "POST",
              data: {
                uuid: category.uuid,
                name: category.name,
                description: category.description,
                icon: category.icon,
                color: category.color,
                is_active: category.is_active,
                created_at: category.created_at,
                updated_at: category.updated_at,
                deleted_at: category.deleted_at,
              },
            });

            if (response.status) {
              // סימון כמסונכרן
              await this.db.db.run(
                `UPDATE my_categories SET synced = 1 WHERE uuid = ?`,
                [category.uuid],
              );
              result.pushed++;
              console.log(
                `[Sync] ✅ My category pushed: ${category.name} (${category.uuid})`,
              );
            }
          } catch (error) {
            console.error(
              `[Sync] Error pushing my_category ${category.uuid}:`,
              error,
            );
            result.errors.push({
              uuid: category.uuid,
              operation: "push",
              error: error.message,
            });
          }
        }
      }

      // שלב 2: Pull - הורדת קטגוריות מהשרת
      // שימוש ב-sync endpoint שמחזיר כולל deleted_at לסנכרון מלא
      console.log("[Sync] Phase 2: Pulling my_categories from server...");
      const pullResponse = await fetchApi("api/sync/my-categories");

      if (pullResponse.status && pullResponse.data) {
        const serverCategories = pullResponse.data;
        console.log(
          `[Sync] Received ${serverCategories.length} my_categories from server`,
        );

        for (const serverCategory of serverCategories) {
          try {
            // בדיקה אם קיים מקומית
            const localCheck = await this.db.db.query(
              `SELECT * FROM my_categories WHERE uuid = ?`,
              [serverCategory.uuid],
            );

            const exists =
              localCheck.values && localCheck.values.length > 0
                ? localCheck.values[0]
                : null;

            if (exists) {
              // עדכון אם השרת חדש יותר
              const serverTime = new Date(serverCategory.updated_at);
              const localTime = new Date(exists.updated_at);

              if (serverTime > localTime) {
                await this.db.db.run(
                  `UPDATE my_categories 
                   SET name = ?, description = ?, icon = ?, color = ?, 
                       is_active = ?, updated_at = ?, deleted_at = ?, synced = 1 
                   WHERE uuid = ?`,
                  [
                    serverCategory.name,
                    serverCategory.description || null,
                    serverCategory.icon || null,
                    serverCategory.color || null,
                    serverCategory.is_active,
                    serverCategory.updated_at,
                    serverCategory.deleted_at || null,
                    serverCategory.uuid,
                  ],
                );
                console.log(
                  `[Sync] ✅ My category updated: ${serverCategory.name}`,
                );
              }
            } else {
              // הוספה חדשה
              await this.db.db.run(
                `INSERT INTO my_categories 
                 (uuid, user_id, name, description, icon, color, is_active, synced, created_at, updated_at, deleted_at) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)`,
                [
                  serverCategory.uuid,
                  serverCategory.user_id,
                  serverCategory.name,
                  serverCategory.description || null,
                  serverCategory.icon || null,
                  serverCategory.color || null,
                  serverCategory.is_active,
                  serverCategory.created_at,
                  serverCategory.updated_at,
                  serverCategory.deleted_at || null,
                ],
              );
              result.pulled++;
              console.log(
                `[Sync] ✅ My category added: ${serverCategory.name}`,
              );
            }
          } catch (error) {
            console.error(
              `[Sync] Error pulling my_category ${serverCategory.uuid}:`,
              error,
            );
            result.errors.push({
              uuid: serverCategory.uuid,
              operation: "pull",
              error: error.message,
            });
          }
        }
      }

      console.log(
        `[Sync] My Categories sync completed: Pushed=${result.pushed}, Pulled=${result.pulled}`,
      );
      return result;
    } catch (error) {
      console.error("[Sync] Failed to sync my_categories:", error);
      throw error;
    }
  }

  /**
   * ========================================
   * סנכרון תקנים גלובליים (חד-כיווני מהשרת)
   * ========================================
   */
  async syncGlobalStandards() {
    try {
      console.log("[Sync] Pulling global standards from server...");

      // 1. קבלת קטגוריות תקנים (קלות משקל - אין תמונות, full refresh)
      const categoriesResponse = await fetchApi("api/standard-categories");
      if (!categoriesResponse.status || !categoriesResponse.data) {
        throw new Error("Failed to fetch standard categories from server");
      }
      const standardCategories = categoriesResponse.data;
      console.log(
        `[Sync] Received ${standardCategories.length} standard categories from server`,
      );

      // רק native - שומרים ב-SQLite
      if (Capacitor.isNativePlatform()) {
        await this.db.ensureInitialized();
        const now = new Date().toISOString();

        // מחיקת קטגוריות תקנים קיימות (full refresh - אין תמונות)
        await this.db.db.run(`DELETE FROM standard_categories`);

        // הכנסת קטגוריות תקנים
        for (const category of standardCategories) {
          await this.db.db.run(
            `INSERT INTO standard_categories (uuid, name, is_active, created_at, updated_at) 
             VALUES (?, ?, ?, ?, ?)`,
            [
              category.uuid,
              category.name,
              category.is_active || 1,
              category.created_at || now,
              category.updated_at || now,
            ],
          );
        }
        console.log("[Sync] ✅ Standard categories synced to device");

        // ---- Delta Sync לתקנים גלובליים ----
        // שלב 2: איסוף UUIDs + timestamps מקומיים (created_at כי אין updated_at בשרת)
        const localStandardsResult = await this.db.db.query(
          `SELECT uuid, created_at FROM global_standards`,
        );
        const localStandards = {};
        (localStandardsResult.values || []).forEach((s) => {
          localStandards[s.uuid] = s.created_at;
        });

        const localCount = Object.keys(localStandards).length;
        console.log(`[Sync] Local standards count: ${localCount}`);

        // שלב 3: בקשת Delta מהשרת - רק שינויים
        const deltaResponse = await fetchApi("api/standards/delta", {
          method: "POST",
          data: { local_standards: localStandards },
        });

        if (!deltaResponse.status || !deltaResponse.data) {
          throw new Error("Failed to get standards delta from server");
        }

        const { to_download: toDownload = [], to_delete: toDelete = [] } =
          deltaResponse.data;

        console.log(
          `[Sync] Delta: ${toDownload.length} to download, ${toDelete.length} to delete`,
        );

        // שלב 4: מחיקת תקנים שהוסרו מהשרת
        if (toDelete.length > 0) {
          for (const uuid of toDelete) {
            await this.db.db.run(
              `DELETE FROM global_standards WHERE uuid = ?`,
              [uuid],
            );
          }
          console.log(
            `[Sync] 🗑️ Deleted ${toDelete.length} standards no longer on server`,
          );
        }

        // שלב 5: הורדה ושמירה של תקנים חדשים/מעודכנים (עם תמונות)
        let inserted = 0;
        let updated = 0;

        for (const standard of toDownload) {
          // בדיקה אם קיים מקומית (עדכון vs הכנסה)
          const isExisting = localStandards[standard.uuid] !== undefined;

          // הורדת תמונה — כקובץ פיזי (native) או base64 (fallback)
          let imageLocalPath = null;
          if (standard.standard_image) {
            try {
              imageLocalPath = await fileStorageService.downloadAndSave(
                standard.standard_image,
                "global-standards",
                `${standard.uuid}.jpg`,
              );
              if (!imageLocalPath) {
                // fallback: אם downloadAndSave לא הצליח (web fallback), נשמור URL
                imageLocalPath = standard.standard_image;
              }
            } catch (error) {
              console.error(
                `[Sync] ❌ Failed to download image for standard ${standard.name}:`,
                error,
              );
              imageLocalPath = standard.standard_image; // fallback to server URL
            }
          }

          if (isExisting) {
            // עדכון תקן קיים — standard_image = file path
            await this.db.db.run(
              `UPDATE global_standards 
               SET name = ?, description = ?, category_uuid = ?, standard_image = ?, 
                   is_active = ?, synced = 1, updated_at = ?
               WHERE uuid = ?`,
              [
                standard.name,
                standard.description || "",
                standard.category_uuid || "",
                imageLocalPath || standard.standard_image || "",
                standard.is_active || 1,
                standard.updated_at || now,
                standard.uuid,
              ],
            );
            updated++;
          } else {
            // הכנסת תקן חדש — standard_image = file path
            await this.db.db.run(
              `INSERT INTO global_standards (uuid, name, description, category_uuid, standard_image, is_active, synced, created_at, updated_at) 
               VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)`,
              [
                standard.uuid,
                standard.name,
                standard.description || "",
                standard.category_uuid || "",
                imageLocalPath || standard.standard_image || "",
                standard.is_active || 1,
                standard.created_at || now,
                standard.updated_at || now,
              ],
            );
            inserted++;
          }
        }

        const skipped = localCount - updated - toDelete.length;
        console.log(
          `[Sync] ✅ Global standards delta sync complete — inserted: ${inserted}, updated: ${updated}, deleted: ${
            toDelete.length
          }, skipped (unchanged): ${Math.max(0, skipped)}`,
        );

        return {
          categories: standardCategories.length,
          downloaded: toDownload.length,
          deleted: toDelete.length,
        };
      }

      return {
        categories: standardCategories.length,
        downloaded: 0,
      };
    } catch (error) {
      console.error("[Sync] Failed to sync global standards:", error);
      throw error;
    }
  }

  /**
   * ========================================
   * סנכרון תגיות (חד-כיווני מהשרת)
   * ========================================
   *
   * משוך תגיות מהשרת ושמור במסד נתונים המקומי באופליין.
   * לא כמו תקנים וקטגוריות - תגיות נמשכות באופליין בלבד (לא באונליין).
   */
  async syncTags() {
    try {
      console.log("[Sync] Pulling tags from server...");

      // קבלת כל התגיות הפעילות מהשרת
      const tagsResponse = await fetchApi("api/tags");
      if (!tagsResponse.status || !tagsResponse.data) {
        throw new Error("Failed to fetch tags from server");
      }
      const serverTags = tagsResponse.data;
      console.log(`[Sync] Received ${serverTags.length} tags from server`);

      // רק native - שומרים ב-SQLite
      if (Capacitor.isNativePlatform()) {
        await this.db.ensureInitialized();
        const now = new Date().toISOString();

        // וידוא שטבלת tags קיימת (הגנה מפני מחיקה/כשל אתחול)
        await this.db.db.execute(`
          CREATE TABLE IF NOT EXISTS tags (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            uuid TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            issue_name TEXT,
            category_name TEXT,
            area_name TEXT,
            defect_text TEXT,
            recommendation_text TEXT,
            custom_standard_text TEXT,
            is_active INTEGER DEFAULT 1,
            synced INTEGER DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT
          )
        `);

        // מחיקת כל התגיות הקיימות (full refresh)
        await this.db.db.run(`DELETE FROM tags`);

        // הכנסת תגיות חדשות
        console.log(`[Sync] Inserting ${serverTags.length} tags to device...`);
        for (const tag of serverTags) {
          await this.db.db.run(
            `INSERT INTO tags (uuid, name, issue_name, category_name, area_name, defect_text, recommendation_text, custom_standard_text, is_active, synced, created_at, updated_at) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
            [
              tag.uuid,
              tag.name,
              tag.issue_name || null,
              tag.category_name || null,
              tag.area_name || null,
              tag.defect_text || "",
              tag.recommendation_text || "",
              tag.custom_standard_text || "",
              tag.is_active || 1,
              1, // מסומן כמסונכרן
              tag.created_at || now,
              tag.updated_at || now,
            ],
          );
        }
        console.log("[Sync] ✅ Tags synced to device");
      }

      return { tags: serverTags.length };
    } catch (error) {
      console.error("[Sync] Failed to sync tags:", error);
      throw error;
    }
  }

  /**
   * ========================================
   * סנכרון אזורים גלובאליים (חד-כיווני מהשרת)
   * ========================================
   */
  async syncAreas() {
    try {
      console.log("[Sync] Pulling areas from server...");

      const response = await fetchApi("api/areas");
      if (!response.status || !response.data) {
        throw new Error("Failed to fetch areas from server");
      }
      const serverAreas = response.data;
      console.log(`[Sync] Received ${serverAreas.length} areas from server`);

      if (Capacitor.isNativePlatform()) {
        await this.db.ensureInitialized();
        const now = new Date().toISOString();

        await this.db.db.execute(`
          CREATE TABLE IF NOT EXISTS areas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            uuid TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            icon TEXT,
            color TEXT,
            is_active INTEGER DEFAULT 1,
            synced INTEGER DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT
          )
        `);

        await this.db.db.run(`DELETE FROM areas`);

        for (const area of serverAreas) {
          await this.db.db.run(
            `INSERT INTO areas (id, uuid, name, icon, color, is_active, synced, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`,
            [
              area.id ?? null,
              area.uuid,
              area.name,
              area.icon || "",
              area.color || null,
              area.is_active || 1,
              1,
              area.created_at || now,
              area.updated_at || now,
            ],
          );
        }
        console.log("[Sync] ✅ Areas synced to device");
      }

      return { count: serverAreas.length };
    } catch (error) {
      console.error("[Sync] Failed to sync areas:", error);
      throw error;
    }
  }

  /**
   * ========================================
   * קבלת פרטי משתמש (חד-כיווני)
   * ========================================
   */
  async pullUserProfile() {
    try {
      const response = await fetchApi("api/profile");

      if (response.status && response.data) {
        const { saveUser, getUser, saveSubscription, savePdfUsage } =
          await import("@/utils/tokenStorage");

        const serverUser = response.data.user;
        const serverOrg = response.data.organization;

        // Preserve existing pdf_usage so it doesn't get erased
        const existingUser = await getUser();
        if (existingUser?.pdf_usage && serverUser) {
          serverUser.pdf_usage = existingUser.pdf_usage;
        }

        // Merge organization data into user for consistency with authStore shape
        if (serverUser && serverOrg) {
          serverUser.organization = serverOrg;
          serverUser.organization_id = serverOrg.id;
          serverUser.organization_logo = serverOrg.logo || null;
          serverUser.organization_name = serverOrg.name || null;
        }

        await saveUser(serverUser);

        // Also save to SQLite users + organizations tables
        try {
          const ProfileService = (await import("@/services/ProfileService"))
            .default;
          await ProfileService.saveUserAndOrganization(serverUser, serverOrg);
        } catch (e) {
          console.warn("[Sync] Failed to save profile to SQLite tables:", e);
        }

        // Fetch and save pdf_usage from dedicated endpoint
        try {
          const pdfResponse = await fetchApi("api/profile/pdf-usage", {
            method: "GET",
          });
          if (pdfResponse.status && pdfResponse.data) {
            await savePdfUsage(pdfResponse.data);
            console.log(
              "[Sync] ✅ PDF usage saved:",
              pdfResponse.data.plan_name,
            );
          }
        } catch (e) {
          console.warn("[Sync] Failed to fetch pdf_usage during sync:", e);
        }

        console.log("[Sync] ✅ User profile updated from server");
        return response.data;
      }
    } catch (error) {
      console.error("[Sync] Failed to pull user profile:", error);
      throw error;
    }
  }

  /**
   * Push - שליחת שינויים מקומיים לשרת
   */
  async pushLocalChanges(tableName) {
    await this.db.ensureInitialized();

    const result = { count: 0, errors: [] };

    try {
      // קבלת רשומות שלא סונכרנו
      const unsyncedRecords = await this.crud.select(tableName, {
        where: { synced: 0 },
        includeDeleted: true, // כולל מחוקים
      });

      if (!unsyncedRecords.data || unsyncedRecords.data.length === 0) {
        console.log(`No unsynced records in ${tableName}`);
        return result;
      }

      console.log(
        `Pushing ${unsyncedRecords.data.length} records from ${tableName}`,
      );

      // שליחה ב-batches
      const batchSize = 50;
      for (let i = 0; i < unsyncedRecords.data.length; i += batchSize) {
        const batch = unsyncedRecords.data.slice(i, i + batchSize);

        try {
          const response = await this.sendToServer(`/sync/${tableName}/push`, {
            records: batch,
          });

          if (response.success) {
            // עדכון שהרשומות סונכרנו
            for (const record of batch) {
              await this.markAsSynced(tableName, record.uuid);
            }
            result.count += batch.length;
          }
        } catch (error) {
          console.error(`Error pushing batch to ${tableName}:`, error);
          result.errors.push(error.message);
        }
      }
    } catch (error) {
      console.error(`Error in pushLocalChanges for ${tableName}:`, error);
      result.errors.push(error.message);
    }

    return result;
  }

  /**
   * Pull - קבלת שינויים מהשרת
   */
  async pullServerChanges(tableName) {
    await this.db.ensureInitialized();

    const result = { count: 0, conflicts: 0, errors: [] };

    try {
      // קבלת timestamp של עדכון אחרון
      const lastSyncTime = await this.getLastSyncTime(tableName);

      console.log(`Pulling changes from ${tableName} since ${lastSyncTime}`);

      // קבלת שינויים מהשרת
      const response = await this.sendToServer(`/sync/${tableName}/pull`, {
        since: lastSyncTime,
      });

      if (!response.success || !response.records) {
        return result;
      }

      console.log(`Received ${response.records.length} records from server`);

      // עדכון מקומי
      for (const serverRecord of response.records) {
        try {
          // בדיקה אם הרשומה קיימת מקומית
          const localRecord = await this.crud.selectOne(
            tableName,
            serverRecord.uuid,
          );

          if (!localRecord.data) {
            // רשומה חדשה - הכנסה
            await this.crud.insert(
              tableName,
              {
                ...serverRecord,
                synced: 1, // כבר מסונכרן
              },
              false,
            ); // לא ליצור UUID חדש
            result.count++;
          } else {
            // רשומה קיימת - בדיקת קונפליקט
            const conflict = await this.resolveConflict(
              tableName,
              localRecord.data,
              serverRecord,
            );

            if (conflict.hasConflict) {
              result.conflicts++;
              console.warn(
                `Conflict detected in ${tableName}:`,
                serverRecord.uuid,
              );
            }

            // עדכון עם הרשומה שזכתה
            if (conflict.winner === "server") {
              const { uuid, ...updateData } = serverRecord;
              await this.crud.update(tableName, uuid, {
                ...updateData,
                synced: 1,
              });
              result.count++;
            }
          }
        } catch (error) {
          console.error(`Error processing record from server:`, error);
          result.errors.push(error.message);
        }
      }

      // עדכון זמן סנכרון אחרון
      await this.updateLastSyncTime(tableName);
    } catch (error) {
      console.error(`Error in pullServerChanges for ${tableName}:`, error);
      result.errors.push(error.message);
    }

    return result;
  }

  /**
   * פתרון קונפליקטים בין גרסה מקומית לשרת
   * אסטרטגיה: Last Write Wins (LWW) - מבוסס על updated_at
   */
  async resolveConflict(tableName, localRecord, serverRecord) {
    const result = {
      hasConflict: false,
      winner: "local",
    };

    // אם הרשומה המקומית כבר סונכרנה, אין קונפליקט
    if (localRecord.synced === 1) {
      result.winner = "server";
      return result;
    }

    // השוואת timestamps
    const localTime = new Date(localRecord.updated_at).getTime();
    const serverTime = new Date(serverRecord.updated_at).getTime();

    if (localTime !== serverTime) {
      result.hasConflict = true;

      // Last Write Wins
      if (serverTime > localTime) {
        result.winner = "server";
      } else {
        result.winner = "local";
      }
    }

    return result;
  }

  /**
   * סימון רשומה כמסונכרנת
   */
  async markAsSynced(tableName, uuid) {
    if (this.db.platform === "web") return;

    try {
      const query = `UPDATE ${tableName} SET synced = 1 WHERE uuid = ?`;
      await this.db.db.run(query, [uuid]);
    } catch (error) {
      console.error(`Error marking record as synced:`, error);
    }
  }

  /**
   * קבלת זמן סנכרון אחרון
   */
  async getLastSyncTime(tableName) {
    if (this.db.platform === "web") {
      return (
        localStorage.getItem(`last_sync_${tableName}`) ||
        "1970-01-01T00:00:00.000Z"
      );
    }

    try {
      const result = await this.db.db.query(
        `SELECT value FROM settings WHERE key = ?`,
        [`last_sync_${tableName}`],
      );

      if (result.values && result.values.length > 0) {
        return result.values[0].value;
      }
    } catch (error) {
      console.error("Error getting last sync time:", error);
    }

    return "1970-01-01T00:00:00.000Z"; // ברירת מחדל
  }

  /**
   * עדכון זמן סנכרון אחרון
   */
  async updateLastSyncTime(tableName) {
    const now = this.db.getCurrentTimestamp();

    if (this.db.platform === "web") {
      localStorage.setItem(`last_sync_${tableName}`, now);
      return;
    }

    try {
      await this.db.db.run(
        `INSERT OR REPLACE INTO settings (key, value, synced, updated_at) VALUES (?, ?, 1, ?)`,
        [`last_sync_${tableName}`, now, now],
      );
    } catch (error) {
      console.error("Error updating last sync time:", error);
    }
  }

  /**
   * שליחת בקשה לשרת
   */
  async sendToServer(endpoint, data) {
    try {
      // קבלת טוקן מהאחסון
      const token = localStorage.getItem("auth_token");

      const response = await fetch(`${this.apiBaseUrl}${endpoint}`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Authorization: `Bearer ${token}`,
        },
        body: JSON.stringify(data),
      });

      if (!response.ok) {
        throw new Error(`Server responded with ${response.status}`);
      }

      return await response.json();
    } catch (error) {
      console.error("Error sending to server:", error);
      throw error;
    }
  }

  /**
   * סנכרון ידני של טבלה ספציפית
   */
  async manualSync(tableName) {
    const status = await Network.getStatus();

    if (!status.connected) {
      return {
        success: false,
        message: "No internet connection",
      };
    }

    try {
      const result = await this.syncTable(tableName);
      return {
        success: true,
        ...result,
      };
    } catch (error) {
      return {
        success: false,
        message: error.message,
      };
    }
  }

  /**
   * בדיקת סטטוס סנכרון
   */
  async getSyncStatus() {
    await this.db.ensureInitialized();

    const status = {
      isOnline: false,
      lastSync: {},
      pendingSync: {},
    };

    try {
      const networkStatus = await Network.getStatus();
      status.isOnline = networkStatus.connected;

      for (const tableName of this.syncTables) {
        // זמן סנכרון אחרון
        status.lastSync[tableName] = await this.getLastSyncTime(tableName);

        // כמות רשומות שממתינות לסנכרון
        const pending = await this.crud.select(tableName, {
          where: { synced: 0 },
        });
        status.pendingSync[tableName] = pending.count || 0;
      }
    } catch (error) {
      console.error("Error getting sync status:", error);
    }

    return status;
  }

  // ====================================
  // פונקציות ספציפיות לדוחות
  // ====================================

  /**
   * שמירת דוח - לוגיקה מרכזית
   * @param {Object} reportData - נתוני הדוח
   * @returns {Object} - התוצאה של השמירה
   */
  async saveReport(reportData) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    console.log(
      `Saving report - Platform: ${this.platform}, Online: ${isOnline}`,
    );

    // וידוא שיש user_id - חובה לשמירה
    const authStore = useAuthStore();
    if (!reportData.user_id && authStore.user?.id) {
      reportData.user_id = authStore.user.id;
    }
    if (!reportData.organization_id && authStore.user?.organization_id) {
      reportData.organization_id = authStore.user.organization_id;
    }

    if (isWeb) {
      // Web: שמירה ישירות לשרת
      return await this.saveReportToServer(reportData);
    } else {
      // Native
      if (isOnline) {
        // Native + Online: שמירה גם לשרת וגם למכשיר
        try {
          const serverResult = await this.saveReportToServer(reportData);
          const localResult = await this.saveReportToDevice(
            reportData,
            serverResult.data,
            { isDownloaded: true },
          );
          return {
            ...serverResult,
            data: { ...serverResult.data, ...localResult.data },
          };
        } catch (error) {
          console.error(
            "Error saving report to server, saving to device only:",
            error,
          );
          // אם נכשלה שמירה לשרת, שומרים רק למכשיר עם synced=0
          const localResult = await this.saveReportToDevice(reportData);
          return {
            status: true,
            data: localResult.data,
            message: t('sync.savedPendingSync'),
            synced: false,
          };
        }
      } else {
        // Native + Offline: שמירה למכשיר בלבד עם synced=0
        const localResult = await this.saveReportToDevice(reportData);
        return {
          status: true,
          data: localResult.data,
          message: t('sync.savedPendingSync'),
          synced: false,
        };
      }
    }
  }

  /**
   * עדכון דוח
   */
  async updateReport(reportId, reportData) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    // וידוא שיש user_id - חובה לשמירה
    const authStore = useAuthStore();
    if (!reportData.user_id && authStore.user?.id) {
      reportData.user_id = authStore.user.id;
    }
    if (!reportData.organization_id && authStore.user?.organization_id) {
      reportData.organization_id = authStore.user.organization_id;
    }

    if (isWeb) {
      return await this.updateReportOnServer(reportId, reportData);
    } else {
      if (isOnline) {
        try {
          const serverResult = await this.updateReportOnServer(
            reportId,
            reportData,
          );
          const localResult = await this.updateReportOnDevice(
            reportData.uuid,
            reportData,
            { synced: true },
          );
          return {
            ...serverResult,
            data: { ...(serverResult.data || {}), ...localResult.data },
          };
        } catch (error) {
          console.error(
            "Error updating report on server, updating device only:",
            error,
          );
          const localResult = await this.updateReportOnDevice(
            reportData.uuid,
            reportData,
          );
          return {
            status: true,
            data: localResult.data,
            message: t('sync.updatedPendingSync'),
            synced: false,
          };
        }
      } else {
        const localResult = await this.updateReportOnDevice(
          reportData.uuid,
          reportData,
        );
        return {
          status: true,
          data: localResult.data,
          message: t('sync.updatedPendingSync'),
          synced: false,
        };
      }
    }
  }

  /**
   * ========================================
   * עדכון סטטוס דוח בלבד (partial update)
   * ========================================
   * משמש לסימון שהדוח הופק (status = 'completed') מבלי לדרוס שאר השדות.
   * מעדכן SQLite ישירות (שדה status בלבד) ושולח לשרת אם יש חיבור.
   *
   * @param {string} reportUuid
   * @param {string} status  - 'completed' | 'draft' | ...
   */
  async updateReportStatus(reportUuid, status) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    // עדכון מקומי ב-SQLite (partial - רק status)
    const updateLocalStatus = async () => {
      await this.db.ensureInitialized();
      const timestamp = this.db.getCurrentTimestamp();
      await this.db.db.run(
        `UPDATE reports SET status = ?, synced = 0, updated_at = ? WHERE uuid = ?`,
        [status, timestamp, reportUuid],
      );
      console.log(
        `[SyncService] Report status updated locally: ${reportUuid} → ${status}`,
      );
    };

    if (isWeb) {
      // Web: שרת בלבד
      const response = await fetchApi(`api/reports/${reportUuid}`, {
        method: "PUT",
        data: { status },
      });
      return response;
    } else {
      // Native: עדכון מקומי תמיד
      await updateLocalStatus();

      if (isOnline) {
        try {
          const response = await fetchApi(`api/reports/${reportUuid}`, {
            method: "PUT",
            data: { status },
          });
          if (response.status) {
            // סימון כמסונכרן
            await this.db.ensureInitialized();
            const timestamp = this.db.getCurrentTimestamp();
            await this.db.db.run(
              `UPDATE reports SET synced = 1, updated_at = ? WHERE uuid = ?`,
              [timestamp, reportUuid],
            );
          }
          return response;
        } catch (error) {
          console.warn(
            "[SyncService] Failed to sync status to server, will retry on next sync:",
            error,
          );
          return {
            status: true,
            data: { status },
            message: t('sync.updatedPendingSync'),
            synced: false,
          };
        }
      } else {
        return {
          status: true,
          data: { status },
          message: t('sync.updatedPendingSync'),
          synced: false,
        };
      }
    }
  }

  // ====================================
  // Server Operations for Reports
  // ====================================

  async saveReportToServer(reportData) {
    const response = await fetchApi("api/reports", {
      method: "POST",
      data: reportData,
    });
    return response;
  }

  async updateReportOnServer(reportId, reportData) {
    const response = await fetchApi(`api/reports/${reportId}`, {
      method: "PUT",
      data: reportData,
    });
    return response;
  }

  /**
   * מחיקה רכה של דוח בשרת (Soft Delete)
   * משתמש ב-UUID ולא ב-ID כי זה הסנכרון API
   * @param {string} reportUuid - UUID של הדוח למחיקה
   */
  async deleteReportOnServer(reportUuid) {
    const response = await fetchApi("api/sync/reports/delete", {
      method: "POST",
      data: { uuid: reportUuid },
    });
    return response;
  }

  // ====================================
  // Device Operations for Reports (SQLite)
  // ====================================

  async saveReportToDevice(reportData, serverData = null, options = {}) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();
    const isDownloaded = options.isDownloaded ?? !serverData;
    const storedReport = {
      ...reportData,
      ...(serverData || {}),
      synced: serverData ? true : false,
      is_downloaded: isDownloaded ? 1 : 0,
      created_at: serverData?.created_at || reportData.created_at || timestamp,
      updated_at: serverData?.updated_at || reportData.updated_at || timestamp,
      deleted_at: serverData?.deleted_at || reportData.deleted_at || null,
    };

    await this.db.db.run(
      `INSERT INTO reports (
        uuid, user_id, organization_id, title, file_name, client_name, claim_number, phone, purpose, address,
        visit_date, revisit_date, editor_name, inspector_name, show_inspector_details, include_testimony, testimony_text,
        structure_description, structure_image, documents_reviewed, notes, conclusions, client_signature,
        status, synced, is_downloaded, created_at, updated_at, deleted_at
      ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        storedReport.uuid,
        storedReport.user_id || null,
        storedReport.organization_id || null,
        storedReport.title,
        storedReport.file_name,
        storedReport.client_name || null,
        storedReport.claim_number || null,
        storedReport.phone || null,
        storedReport.purpose || null,
        storedReport.address || null,
        storedReport.visit_date || null,
        storedReport.revisit_date || null,
        storedReport.editor_name || null,
        storedReport.inspector_name || null,
        storedReport.show_inspector_details ? 1 : 0,
        storedReport.include_testimony ? 1 : 0,
        storedReport.testimony_text || null,
        storedReport.structure_description || null,
        storedReport.structure_image || null,
        storedReport.documents_reviewed || null,
        storedReport.notes || null,
        storedReport.conclusions || null,
        storedReport.client_signature || null,
        storedReport.status || "draft",
        serverData ? 1 : 0,
        storedReport.is_downloaded,
        storedReport.created_at,
        storedReport.updated_at,
        storedReport.deleted_at,
      ],
    );

    return {
      status: true,
      data: storedReport,
    };
  }

  async updateReportOnDevice(reportUuid, reportData, options = {}) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();
    const synced = options.synced ? 1 : 0;

    await this.db.db.run(
      `UPDATE reports SET
        user_id = ?, organization_id = ?, title = ?, file_name = ?, client_name = ?, claim_number = ?, phone = ?, purpose = ?,
        address = ?, visit_date = ?, revisit_date = ?, editor_name = ?, inspector_name = ?, show_inspector_details = ?, include_testimony = ?,
        testimony_text = ?, structure_description = ?, structure_image = ?, documents_reviewed = ?,
        notes = ?, conclusions = ?, client_signature = ?, status = COALESCE(?, status), synced = ?, updated_at = ?
      WHERE uuid = ?`,
      [
        reportData.user_id || null,
        reportData.organization_id || null,
        reportData.title,
        reportData.file_name,
        reportData.client_name || null,
        reportData.claim_number || null,
        reportData.phone || null,
        reportData.purpose || null,
        reportData.address || null,
        reportData.visit_date || null,
        reportData.revisit_date || null,
        reportData.editor_name || null,
        reportData.inspector_name || null,
        reportData.show_inspector_details ? 1 : 0,
        reportData.include_testimony ? 1 : 0,
        reportData.testimony_text || null,
        reportData.structure_description || null,
        reportData.structure_image || null,
        reportData.documents_reviewed || null,
        reportData.notes || null,
        reportData.conclusions || null,
        reportData.client_signature || null,
        reportData.status ?? null,
        synced,
        timestamp,
        reportUuid,
      ],
    );

    const updated = await this.db.db.query(
      "SELECT * FROM reports WHERE uuid = ? LIMIT 1",
      [reportUuid],
    );

    return {
      status: true,
      data: updated.values?.[0] || {
        ...reportData,
        synced: !!synced,
        updated_at: timestamp,
      },
    };
  }

  async deleteReportOnDevice(reportUuid) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();

    // Soft delete
    await this.db.db.run(
      `UPDATE reports SET deleted_at = ?, synced = 0 WHERE uuid = ?`,
      [timestamp, reportUuid],
    );

    console.log("Report deleted on device successfully");
  }

  /**
   * מחיקת דוח (Soft Delete)
   * @param {number} reportId - ID מספרי (לא בשימוש יותר, נשמר לתאימות)
   * @param {string} reportUuid - UUID של הדוח
   */
  async deleteReport(reportId, reportUuid) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    if (isWeb) {
      // Web: מחיקה רכה בשרת
      return await this.deleteReportOnServer(reportUuid);
    } else {
      if (isOnline) {
        try {
          // Native + Online: מחיקה רכה בשרת ובמכשיר
          const serverResult = await this.deleteReportOnServer(reportUuid);
          await this.deleteReportOnDevice(reportUuid);
          return serverResult;
        } catch (error) {
          console.error(
            "Error deleting report on server, deleting on device only:",
            error,
          );
          await this.deleteReportOnDevice(reportUuid);
          return {
            status: true,
            message: t('sync.deletedPendingSync'),
            synced: false,
          };
        }
      } else {
        // Native + Offline: מחיקה רכה במכשיר בלבד עם synced=0
        await this.deleteReportOnDevice(reportUuid);
        return {
          status: true,
          message: t('sync.deletedPendingSync'),
          synced: false,
        };
      }
    }
  }

  /**
   * ========================================
   * שכפול דוח מלא - כולל קטגוריות, תקלות וכל הנתונים הקשורים
   * ========================================
   * @param {string} reportUuid - UUID של הדוח לשכפול
   * @param {string} newTitle - כותרת חדשה לדוח (אופציונלי)
   * @returns {Object} - תוצאה עם נתוני הדוח החדש
   */
  async duplicateReport(reportUuid, newTitle = null, onProgress = null) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    console.log(
      `📋 Duplicating report ${reportUuid} - Platform: ${this.platform}, Online: ${isOnline}`,
    );

    if (isWeb) {
      // Web: שכפול ישירות בשרת
      return await this.duplicateReportOnServer(reportUuid, newTitle);
    } else {
      // Native
      if (isOnline) {
        // Native + Online: שכפול בשרת ואז שמירה מקומית
        try {
          const serverResult = await this.duplicateReportOnServer(
            reportUuid,
            newTitle,
          );
          if (serverResult.status) {
            // טעינת הדוח המלא מהשרת ושמירה מקומית
            await this.syncDuplicatedReportToDevice(serverResult.data.uuid);
          }
          return serverResult;
        } catch (error) {
          console.error(
            "Error duplicating on server, duplicating on device only:",
            error,
          );
          // אם נכשל בשרת, שכפול מקומי עם synced=0
          return await this.duplicateReportOnDevice(
            reportUuid,
            newTitle,
            onProgress,
          );
        }
      } else {
        // Native + Offline: שכפול מקומי בלבד עם synced=0
        return await this.duplicateReportOnDevice(
          reportUuid,
          newTitle,
          onProgress,
        );
      }
    }
  }

  /**
   * שכפול דוח בשרת
   */
  async duplicateReportOnServer(reportUuid, newTitle = null) {
    const response = await fetchApi(`api/reports/${reportUuid}/duplicate`, {
      method: "POST",
      data: newTitle ? { new_title: newTitle } : {},
    });
    return response;
  }

  /**
   * סנכרון דוח משוכפל מהשרת למכשיר
   */
  async syncDuplicatedReportToDevice(reportUuid) {
    try {
      // טעינת הדוח המלא מהשרת
      const response = await fetchApi(`api/reports/${reportUuid}/full`);
      if (!response.status) {
        console.error("Failed to load duplicated report from server");
        return;
      }

      const { report, issues, reportCategories } = response.data;

      // שמירת הדוח למכשיר
      await this.saveReportToDevice(report, report, { isDownloaded: true });

      // שמירת קטגוריות הדוח
      for (const category of reportCategories || []) {
        await this.saveReportCategoryToDevice(category, true);
      }

      // שמירת התקלות עם כל הנתונים הקשורים
      for (const issue of issues || []) {
        const issueData = {
          ...issue,
          report_uuid: report.uuid,
          category_name: issue.category_name,
          category_icon: issue.category_icon,
        };
        await this.saveIssueToDevice(issueData, issue);
      }

      console.log("✅ Duplicated report synced to device successfully");
    } catch (error) {
      console.error("Error syncing duplicated report to device:", error);
    }
  }

  /**
   * שמירת קטגוריית דוח למכשיר
   */
  async saveReportCategoryToDevice(categoryData, synced = false) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();

    // בדיקה אם הקטגוריה כבר קיימת
    const checkResult = await this.db.db.query(
      `SELECT uuid FROM report_categories WHERE uuid = ?`,
      [categoryData.uuid],
    );

    if (checkResult.values && checkResult.values.length > 0) {
      // עדכון קטגוריה קיימת
      await this.db.db.run(
        `UPDATE report_categories SET 
          name = ?, icon = ?, color = ?, display_order = COALESCE(?, display_order), synced = ?, updated_at = ?
         WHERE uuid = ?`,
        [
          categoryData.name,
          categoryData.icon || "",
          categoryData.color || "",
          categoryData.display_order ?? null,
          synced ? 1 : 0,
          timestamp,
          categoryData.uuid,
        ],
      );
    } else {
      // יצירת קטגוריה חדשה
      await this.db.db.run(
        `INSERT INTO report_categories (uuid, report_uuid, name, icon, color, display_order, synced, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`,
        [
          categoryData.uuid,
          categoryData.report_uuid,
          categoryData.name,
          categoryData.icon || "",
          categoryData.color || "",
          categoryData.display_order ?? 0,
          synced ? 1 : 0,
          timestamp,
          timestamp,
        ],
      );
    }
  }

  /**
   * שכפול דוח מקומי (אופליין)
   * @param {Function} onProgress - callback(phase, current, total)
   *   phase: 'categories' | 'issues' | 'done'
   */
  async duplicateReportOnDevice(
    originalReportUuid,
    newTitle = null,
    onProgress = null,
  ) {
    const emit = (phase, current, total) => {
      if (typeof onProgress === "function") onProgress(phase, current, total);
    };
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();

    try {
      // 1. טעינת הדוח המקורי
      const reportResult = await this.db.db.query(
        `SELECT * FROM reports WHERE uuid = ? AND deleted_at IS NULL`,
        [originalReportUuid],
      );

      if (!reportResult.values || reportResult.values.length === 0) {
        return { status: false, message: t('report.notFound') };
      }

      const originalReport = reportResult.values[0];
      const newReportUuid = this.db.generateUUID();
      const reportTitle = newTitle || `${originalReport.title} - ${t('common.copySuffix')}`;

      // 2. יצירת דוח חדש — is_downloaded=1 כי כל הנתונים מועתקים מקומית
      await this.db.db.run(
        `INSERT INTO reports (
          uuid, user_id, organization_id, title, file_name, client_name, claim_number, phone, purpose, address,
          visit_date, revisit_date, editor_name, inspector_name, show_inspector_details, include_testimony, testimony_text,
          structure_description, documents_reviewed, notes, conclusions, client_signature,
          status, synced, is_downloaded, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)`,
        [
          newReportUuid,
          originalReport.user_id,
          originalReport.organization_id,
          reportTitle,
          originalReport.file_name + "_copy",
          originalReport.client_name,
          originalReport.claim_number,
          originalReport.phone,
          originalReport.purpose,
          originalReport.address,
          originalReport.visit_date,
          originalReport.revisit_date,
          originalReport.editor_name,
          originalReport.inspector_name,
          originalReport.show_inspector_details,
          originalReport.include_testimony,
          originalReport.testimony_text,
          originalReport.structure_description,
          originalReport.documents_reviewed,
          originalReport.notes,
          originalReport.conclusions,
          originalReport.client_signature,
          "draft", // דוח חדש תמיד מתחיל כטיוטה
          0, // synced = 0 כי נוצר אופליין
          timestamp,
          timestamp,
        ],
      );

      // 3. מיפוי קטגוריות (UUID ישן -> UUID חדש)
      const categoryMapping = {};

      // טעינת קטגוריות המקור
      const categoriesResult = await this.db.db.query(
        `SELECT * FROM report_categories WHERE report_uuid = ? AND deleted_at IS NULL`,
        [originalReportUuid],
      );

      // שכפול קטגוריות
      const totalCats = (categoriesResult.values || []).length;
      for (let ci = 0; ci < totalCats; ci++) {
        const category = categoriesResult.values[ci];
        emit("categories", ci + 1, totalCats);
        const newCategoryUuid = this.db.generateUUID();
        categoryMapping[category.uuid] = newCategoryUuid;

        await this.db.db.run(
          `INSERT INTO report_categories (uuid, report_uuid, name, icon, color, display_order, synced, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)`,
          [
            newCategoryUuid,
            newReportUuid,
            category.name,
            category.icon || "",
            category.color || "",
            category.display_order ?? 0,
            timestamp,
            timestamp,
          ],
        );
      }

      // 4. שכפול תקלות
      const issuesResult = await this.db.db.query(
        `SELECT * FROM issues WHERE report_uuid = ? AND deleted_at IS NULL`,
        [originalReportUuid],
      );

      const totalIssues = (issuesResult.values || []).length;
      for (let ii = 0; ii < totalIssues; ii++) {
        const issue = issuesResult.values[ii];
        emit("issues", ii + 1, totalIssues);
        const newIssueUuid = this.db.generateUUID();
        const newCategoryUuid = categoryMapping[issue.category_uuid] || null;

        await this.db.db.run(
          `INSERT INTO issues (
            uuid, report_uuid, category_uuid, issue_number, name,
            recommendation, location, custom_standard,
            has_cost, price_per_unit, quantity, unit, status, control_status,
            assigned_user_id, display_order, synced,
            created_at, updated_at
          ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)`,
          [
            newIssueUuid,
            newReportUuid,
            newCategoryUuid,
            issue.issue_number,
            issue.name,
            issue.recommendation,
            issue.location,
            issue.custom_standard,
            issue.has_cost,
            issue.price_per_unit,
            issue.quantity,
            issue.unit,
            issue.status,
            issue.control_status || "not-display",
            issue.assigned_user_id || null,
            issue.display_order ?? 0,
            timestamp,
            timestamp,
          ],
        );

        // 5. שכפול ליקויים של התקלה
        const defectsResult = await this.db.db.query(
          `SELECT * FROM defects WHERE issue_uuid = ? AND deleted_at IS NULL`,
          [issue.uuid],
        );

        for (const defect of defectsResult.values || []) {
          await this.db.db.run(
            `INSERT INTO defects (uuid, issue_uuid, defect_number, description, display_order, synced, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?)`,
            [
              this.db.generateUUID(),
              newIssueUuid,
              defect.defect_number,
              defect.description,
              defect.display_order,
              timestamp,
              timestamp,
            ],
          );
        }

        // 6. שכפול תקנים של התקלה
        const standardsResult = await this.db.db.query(
          `SELECT * FROM issue_standards WHERE issue_uuid = ? AND deleted_at IS NULL`,
          [issue.uuid],
        );

        for (const standard of standardsResult.values || []) {
          const newStandardUuid = this.db.generateUUID();
          let newStandardImage = standard.standard_image;

          // Native: העתקת קובץ מקומי עם UUID חדש
          if (
            fileStorageService.isNative &&
            fileStorageService.isLocalFile(standard.standard_image)
          ) {
            const destPath =
              fileStorageService.getStandardPath(newStandardUuid);
            const copied = await fileStorageService.copyImage(
              standard.standard_image,
              destPath,
            );
            if (copied) {
              newStandardImage = destPath;
            }
          }

          await this.db.db.run(
            `INSERT INTO issue_standards (uuid, issue_uuid, standard_uuid, standard_image, image_path, description, display_order, synced, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?)`,
            [
              newStandardUuid,
              newIssueUuid,
              standard.standard_uuid,
              newStandardImage,
              standard.image_path,
              standard.description,
              standard.display_order,
              timestamp,
              timestamp,
            ],
          );
        }

        // 7. שכפול תמונות של התקלה
        const imagesResult = await this.db.db.query(
          `SELECT * FROM issue_images WHERE issue_uuid = ? AND deleted_at IS NULL`,
          [issue.uuid],
        );

        for (const image of imagesResult.values || []) {
          const newImageUuid = this.db.generateUUID();
          let newImagePath = image.image_path;
          let newOriginalPath = image.original_path;

          // Native: העתקת קבצים מקומיים עם UUID חדש
          if (fileStorageService.isNative) {
            if (fileStorageService.isLocalFile(image.image_path)) {
              const destPath = fileStorageService.getIssuePath(newImageUuid);
              const copied = await fileStorageService.copyImage(
                image.image_path,
                destPath,
              );
              if (copied) {
                newImagePath = destPath;
              }
            }
            if (fileStorageService.isLocalFile(image.original_path)) {
              const destPath = fileStorageService.getIssuePath(
                newImageUuid,
                true,
              );
              const copied = await fileStorageService.copyImage(
                image.original_path,
                destPath,
              );
              if (copied) {
                newOriginalPath = destPath;
              }
            }
          }

          await this.db.db.run(
            `INSERT INTO issue_images (uuid, issue_uuid, image_path, image_type, description, is_edited, original_path, display_order, synced, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)`,
            [
              newImageUuid,
              newIssueUuid,
              newImagePath,
              image.image_type,
              image.description,
              image.is_edited,
              newOriginalPath,
              image.display_order,
              timestamp,
              timestamp,
            ],
          );
        }
      }

      console.log(`✅ Report duplicated on device: ${newReportUuid}`);
      emit("done", 1, 1);

      return {
        status: true,
        data: {
          report_id: null, // אין ID מספרי כי זה אופליין
          uuid: newReportUuid,
          title: reportTitle,
        },
        message: t('report.duplicatedOffline'),
        synced: false,
      };
    } catch (error) {
      console.error("Error duplicating report on device:", error);
      return {
        status: false,
        message: t('report.duplicateError') + ': ' + error.message,
      };
    }
  }

  // ====================================
  // פונקציות ספציפיות לשמירת תקלות
  // ====================================

  /**
   * שמירת תקלה - לוגיקה מרכזית
   * @param {Object} issueData - נתוני התקלה
   * @returns {Object} - התוצאה של השמירה
   */
  async saveIssue(issueData) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    console.log(
      `Saving issue - Platform: ${this.platform}, Online: ${isOnline}`,
    );

    if (isWeb) {
      // Web: חילוץ תמונות עם base64 לפני שליחה
      const webImages = (issueData.images || [])
        .map((img, idx) => ({ img, displayOrder: img.display_order ?? idx }))
        .filter(({ img }) => !img.deleted_at && img.data)
        .map(({ img, displayOrder }) => ({
          uuid: img.uuid,
          issue_uuid: issueData.uuid,
          image_path: img.data,
          original_path: img.original_data || null,
          is_edited: img.is_edited || 0,
          description: img.caption || "",
          image_type: "photo",
          display_order: displayOrder,
        }));

      // שליחה לשרת ללא base64 ב-JSON
      const serverDataWeb = {
        ...issueData,
        images: (issueData.images || []).map((img) => ({
          ...img,
          data: null,
          original_data: null,
        })),
      };

      // העלאת תמונות ברקע — מעלים ספינר לפני קריאה לשרת כדי שיהיה גלוי בעת הניווט
      const { increment, decrement } = useUploadStatus();
      if (webImages.length > 0) increment(issueData.uuid);

      const serverResult = await this.saveIssueToServer(serverDataWeb);

      if (webImages.length > 0) {
        if (serverResult.status) {
          this.syncIssueImagesNow(issueData.uuid, webImages)
            .then(async ({ imagePathMap } = {}) => {
              if (imagePathMap && Object.keys(imagePathMap).length > 0) {
                const { useReportStore } = await import("@/stores/report");
                useReportStore().patchIssueImages(issueData.uuid, imagePathMap);
              }
            })
            .catch((e) =>
              console.warn("[saveIssue] Web image upload failed:", e),
            )
            .finally(() => decrement(issueData.uuid));
        } else {
          decrement(issueData.uuid); // שמירה נכשלה — אין העלאת תמונות
        }
      }
      return serverResult;
    } else {
      // Native
      if (isOnline) {
        // Native + Online: שמירה גם לשרת וגם למכשיר
        try {
          const serverIssueData = this.prepareIssueDataForServer(issueData);
          const serverResult = await this.saveIssueToServer(serverIssueData);
          await this.saveIssueToDevice(issueData, serverResult.data);
          // העלאת תמונות ברקע — חזור מידי למשתמש, תמונות עולות ספינר בכותרת
          const { increment: inc1, decrement: dec1 } = useUploadStatus();
          inc1(issueData.uuid);
          this.syncIssueImagesNow(issueData.uuid)
            .catch((e) =>
              console.warn(
                "[saveIssue] syncIssueImagesNow failed (will retry on next sync):",
                e,
              ),
            )
            .finally(() => dec1(issueData.uuid));
          return serverResult;
        } catch (error) {
          console.error(
            "Error saving to server, saving to device only:",
            error,
          );
          // אם נכשלה שמירה לשרת, שומרים רק למכשיר עם synced=0
          await this.saveIssueToDevice(issueData);
          return {
            status: true,
            data: issueData,
            message: t('sync.savedPendingSync'),
            synced: false,
          };
        }
      } else {
        // Native + Offline: שמירה למכשיר בלבד עם synced=0
        await this.saveIssueToDevice(issueData);
        return {
          status: true,
          data: issueData,
          message: t('sync.savedPendingSync'),
          synced: false,
        };
      }
    }
  }

  /**
   * הכנת נתוני תקלה לשרת ללא תמונות תקן שקיימות רק במכשיר
   */
  prepareIssueDataForServer(issueData) {
    return {
      ...issueData,
      deleted_standard_ids: [],
      standards: (issueData.standards || []).filter((standard) => {
        if (standard.deleted_at) return true;

        const imagePath = standard.standard_image || "";
        const hasLocalImage =
          !!standard.localPath ||
          fileStorageService.isLocalFile(imagePath) ||
          imagePath.includes("/_capacitor_file_/");

        return !hasLocalImage;
      }),
    };
  }

  /**
   * עדכון תקלה
   */
  async updateIssue(issueId, issueData) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    if (isWeb) {
      const webImages = (issueData.images || [])
        .map((img, idx) => ({ img, displayOrder: img.display_order ?? idx }))
        .filter(({ img }) => !img.deleted_at && img.data)
        .map(({ img, displayOrder }) => ({
          uuid: img.uuid,
          issue_uuid: issueData.uuid,
          image_path: img.data,
          original_path: img.original_data || null,
          is_edited: img.is_edited || 0,
          description: img.caption || "",
          image_type: "photo",
          display_order: displayOrder,
        }));

      const serverDataWeb = {
        ...issueData,
        images: (issueData.images || []).map((img) => ({
          ...img,
          data: null,
          original_data: null,
        })),
      };
      // ספינר לפני קריאה לשרת — גלוי בעת הניווט
      const { increment, decrement } = useUploadStatus();
      if (webImages.length > 0) increment(issueData.uuid);

      const serverResult = await this.updateIssueOnServer(
        issueId,
        serverDataWeb,
      );

      if (webImages.length > 0) {
        if (serverResult.status) {
          this.syncIssueImagesNow(issueData.uuid, webImages)
            .then(async ({ imagePathMap } = {}) => {
              if (imagePathMap && Object.keys(imagePathMap).length > 0) {
                const { useReportStore } = await import("@/stores/report");
                useReportStore().patchIssueImages(issueData.uuid, imagePathMap);
              }
            })
            .catch((e) =>
              console.warn("[updateIssue] Web image upload failed:", e),
            )
            .finally(() => decrement(issueData.uuid));
        } else {
          decrement(issueData.uuid); // עדכון נכשל — אין העלאת תמונות
        }
      }
      return serverResult;
    } else {
      if (isOnline) {
        try {
          const serverIssueData = this.prepareIssueDataForServer(issueData);
          const serverResult = await this.updateIssueOnServer(
            issueId,
            serverIssueData,
          );
          await this.updateIssueOnDevice(issueData.uuid, issueData);
          // העלאת תמונות ברקע — חזור מידי למשתמש, תמונות עולות ספינר בכותרת
          const { increment: inc2, decrement: dec2 } = useUploadStatus();
          inc2(issueData.uuid);
          this.syncIssueImagesNow(issueData.uuid)
            .catch((e) =>
              console.warn(
                "[updateIssue] syncIssueImagesNow failed (will retry on next sync):",
                e,
              ),
            )
            .finally(() => dec2(issueData.uuid));
          return serverResult;
        } catch (error) {
          console.error(
            "Error updating on server, updating device only:",
            error,
          );
          await this.updateIssueOnDevice(issueData.uuid, issueData);
          return {
            status: true,
            data: issueData,
            message: t('sync.updatedPendingSync'),
            synced: false,
          };
        }
      } else {
        await this.updateIssueOnDevice(issueData.uuid, issueData);
        return {
          status: true,
          data: issueData,
          message: t('sync.updatedPendingSync'),
          synced: false,
        };
      }
    }
  }

  /**
   * מחיקת תקלה
   */
  async deleteIssue(issueId, issueUuid) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    if (isWeb) {
      return await this.deleteIssueOnServer(issueId, issueUuid);
    } else {
      if (isOnline) {
        try {
          const serverResult = await this.deleteIssueOnServer(
            issueId,
            issueUuid,
          );
          await this.deleteIssueOnDevice(issueUuid);
          return serverResult;
        } catch (error) {
          console.error(
            "Error deleting on server, deleting on device only:",
            error,
          );
          await this.deleteIssueOnDevice(issueUuid);
          return {
            status: true,
            message: t('sync.deletedPendingSync'),
            synced: false,
          };
        }
      } else {
        await this.deleteIssueOnDevice(issueUuid);
        return {
          status: true,
          message: t('sync.deletedPendingSync'),
          synced: false,
        };
      }
    }
  }

  // ====================================
  // Server Operations for Issues
  // ====================================

  async saveIssueToServer(issueData) {
    const response = await fetchApi("api/issues", {
      method: "POST",
      data: issueData,
    });
    return response;
  }

  async updateIssueOnServer(issueIdOrUuid, issueData) {
    // עדיפות ל-UUID כי הוא זמין תמיד (גם באופליין)
    const identifier = issueData?.uuid || issueIdOrUuid;
    const response = await fetchApi(`api/issues/${identifier}`, {
      method: "PUT",
      data: issueData,
    });
    return response;
  }

  async deleteIssueOnServer(issueIdOrUuid, issueUuid = null) {
    // עדיפות ל-UUID כי הוא זמין תמיד (גם באופליין)
    const identifier = issueUuid || issueIdOrUuid;
    const response = await fetchApi(`api/issues/${identifier}`, {
      method: "DELETE",
    });
    return response;
  }

  // ====================================
  // Device Operations for Issues (SQLite)
  // ====================================

  /**
   * ווידוא שקטגוריית דוח קיימת ב-SQLite (report_categories)
   *
   * report_categories - קטגוריות שנוצרות לדוח ספציפי.
   * כל תקלה מקושרת ל-category_uuid מתוך report_categories.
   *
   * @param {string} reportUuid - UUID של הדוח
   * @param {string} categoryName - שם הקטגוריה
   * @param {string} categoryIcon - אייקון הקטגוריה
   * @returns {Promise<string>} - UUID של הקטגוריה (קיימת או חדשה)
   */
  async ensureReportCategoryExists(reportUuid, categoryName, categoryIcon) {
    await this.db.ensureInitialized();

    try {
      // בדיקה אם הקטגוריה כבר קיימת לדוח זה (רק פעילות)
      // אם קיימת רק קטגוריה מחוקה בשם זה - ניצור קטגוריה חדשה
      const checkQuery = `SELECT uuid FROM report_categories 
                          WHERE report_uuid = ? AND name = ? AND deleted_at IS NULL
                          ORDER BY created_at ASC LIMIT 1`;
      const result = await this.db.db.query(checkQuery, [
        reportUuid,
        categoryName,
      ]);

      if (result.values && result.values.length > 0) {
        const existingCategory = result.values[0];

        // קטגוריה פעילה קיימת - מחזירים את ה-UUID שלה
        return existingCategory.uuid;
      } else {
        // הקטגוריה לא קיימת כפעילה - יוצרים חדשה עם UUID חדש
        const timestamp = this.db.getCurrentTimestamp();
        const newUuid = this.db.generateUUID();

        await this.db.db.run(
          `INSERT INTO report_categories (uuid, report_uuid, name, icon, display_order, synced, created_at, updated_at)
           VALUES (?, ?, ?, ?, (SELECT COALESCE(MAX(display_order) + 1, 0) FROM report_categories WHERE report_uuid = ? AND deleted_at IS NULL), 0, ?, ?)`,
          [
            newUuid,
            reportUuid,
            categoryName || t('common.noName'),
            categoryIcon || "",
            reportUuid,
            timestamp,
            timestamp,
          ],
        );
        console.log(
          `[Sync] Report category created: ${categoryName} (${newUuid}) for report ${reportUuid}`,
        );
        return newUuid;
      }
    } catch (error) {
      console.error("[Sync] Error ensuring report category exists:", error);
      throw error;
    }
  }

  /**
   * שמירת קטגוריה גלובלית (מהאדמין) ב-SQLite (categories)
   * נקרא בטעינה ראשונית של הקטגוריות מהשרת
   */
  async saveGlobalCategory(categoryUuid, categoryName, categoryIcon) {
    await this.db.ensureInitialized();

    try {
      const checkQuery = `SELECT uuid FROM categories WHERE uuid = ? LIMIT 1`;
      const result = await this.db.db.query(checkQuery, [categoryUuid]);

      if (!result.values || result.values.length === 0) {
        const timestamp = this.db.getCurrentTimestamp();
        await this.db.db.run(
          `INSERT INTO categories (uuid, name, icon, is_active, synced, created_at, updated_at)
           VALUES (?, ?, ?, 1, 1, ?, ?)`,
          [
            categoryUuid,
            categoryName || t('common.noName'),
            categoryIcon || "",
            timestamp,
            timestamp,
          ],
        );
        console.log(
          `[Sync] Global category saved: ${categoryName} (${categoryUuid})`,
        );
      }
    } catch (error) {
      console.error("[Sync] Error saving global category:", error);
    }
  }

  async saveIssueToDevice(issueData, serverData = null) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();
    const reportUuid = issueData.report_uuid || issueData.report_id;

    // שמירת הקטגוריה ב-report_categories אם לא קיימת וקבלת UUID
    const categoryUuid = await this.ensureReportCategoryExists(
      reportUuid,
      issueData.category_name,
      issueData.category_icon,
    );

    // שמירת התקלה
    await this.db.db.run(
      `INSERT INTO issues (
        uuid, report_uuid, category_uuid, issue_number, name,
        recommendation, location, custom_standard,
        has_cost, price_per_unit, quantity, unit, status, control_status,
        assigned_user_id, display_order, synced,
        created_at, updated_at
      ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        issueData.uuid,
        issueData.report_uuid || issueData.report_id,
        categoryUuid, // משתמשים ב-UUID שקיבלנו מ-ensureReportCategoryExists
        issueData.issue_number,
        issueData.name,
        issueData.recommendation,
        issueData.location,
        issueData.custom_standard,
        issueData.has_cost ? 1 : 0,
        issueData.price_per_unit || 0,
        issueData.quantity || 1,
        issueData.unit || 'יחידה',
        issueData.status || "not-handled",
        issueData.control_status || "not-display",
        issueData.assigned_user_id || null,
        issueData.display_order ?? 0,
        serverData ? 1 : 0,
        timestamp,
        timestamp,
      ],
    );

    // שמירת ליקויים (כולל מחיקה רכה)
    if (issueData.defects && Array.isArray(issueData.defects)) {
      for (const defect of issueData.defects) {
        if (defect.description || defect.deleted_at) {
          await this.db.db.run(
            `INSERT INTO defects (uuid, issue_uuid, defect_number, description, display_order, deleted_at, synced, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`,
            [
              defect.uuid || this.db.generateUUID(),
              issueData.uuid,
              defect.defect_number,
              defect.description,
              defect.display_order || 0,
              defect.deleted_at || null,
              serverData ? 1 : 0,
              timestamp,
              timestamp,
            ],
          );
        }
      }
    }

    // שמירת תקנים (כולל מחיקה רכה)
    if (issueData.standards && Array.isArray(issueData.standards)) {
      for (const standard of issueData.standards) {
        let stdImg =
          standard.localPath || standard.standard_image || standard.image;
        // Native: רק נתיב מקומי! לעולם לא נתיב שרת ב-SQLite
        if (
          stdImg &&
          !fileStorageService.isLocalFile(stdImg) &&
          fileStorageService.isNative
        ) {
          stdImg = null;
        }
        // synced=0 — תמיד צריך להעלות תמונות חדשות לשרת
        const stdSynced =
          serverData &&
          !standard.localPath &&
          !fileStorageService.isBase64(stdImg)
            ? 1
            : 0;
        await this.db.db.run(
          `INSERT INTO issue_standards (uuid, issue_uuid, standard_uuid, standard_image, display_order, deleted_at, synced, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`,
          [
            standard.uuid || this.db.generateUUID(),
            issueData.uuid,
            standard.standard_uuid || null, // UUID של התקן הגלובלי - חשוב למניעת כפילויות!
            stdImg,
            standard.display_order || 0,
            standard.deleted_at || null,
            stdSynced,
            timestamp,
            timestamp,
          ],
        );
      }
    }

    // שמירת תמונות (כולל מחיקה רכה + קבצים מקומיים)
    if (issueData.images && Array.isArray(issueData.images)) {
      for (const image of issueData.images) {
        // Native: רק נתיב מקומי! לעולם לא נתיב שרת ב-SQLite
        let imagePath = image.localPath || image.image_path || image.path;
        if (
          imagePath &&
          !fileStorageService.isLocalFile(imagePath) &&
          fileStorageService.isNative
        ) {
          console.warn(
            `[saveIssueToDevice] Skipping server path for image ${image.uuid}: ${imagePath}`,
          );
          imagePath = null;
        }
        let originalPath =
          image.originalLocalPath ||
          image.original_data ||
          image.original_path ||
          null;
        if (
          originalPath &&
          !fileStorageService.isLocalFile(originalPath) &&
          fileStorageService.isNative
        ) {
          originalPath = null;
        }

        console.log("📸 Saving image to SQLite:", {
          uuid: image.uuid,
          caption: image.caption,
          hasLocalPath: !!image.localPath,
          imagePath,
          is_edited: image.is_edited,
          hasOriginalPath: !!originalPath,
        });
        // synced=0 — תמונות חדשות/מקומיות צריכות להיות מועלות לשרת
        const imgSynced = serverData && !image.localPath ? 1 : 0;
        await this.db.db.run(
          `INSERT INTO issue_images (uuid, issue_uuid, image_path, description, image_type, is_edited, original_path, display_order, deleted_at, synced, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
          [
            image.uuid || this.db.generateUUID(),
            issueData.uuid,
            imagePath,
            image.caption || image.description || "",
            image.image_type || image.type || "photo",
            Number(image.is_edited) ? 1 : 0,
            originalPath,
            image.display_order || 0,
            image.deleted_at || null,
            imgSynced,
            timestamp,
            timestamp,
          ],
        );
      }
    }

    console.log("Issue saved to device successfully");
  }

  async updateIssueOnDevice(issueUuid, issueData) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();

    // אם נשלח category_name - וודא שקטגוריה קיימת ב-SQLite וקבל את ה-UUID שלה
    let categoryUuid = null;
    if (issueData.category_name) {
      const reportUuid = issueData.report_uuid;
      if (reportUuid) {
        categoryUuid = await this.ensureReportCategoryExists(
          reportUuid,
          issueData.category_name,
          issueData.category_icon || null,
        );
      }
    }

    // עדכון התקלה
    if (categoryUuid) {
      await this.db.db.run(
        `UPDATE issues SET 
          category_uuid = ?, name = ?, recommendation = ?, location = ?,
          custom_standard = ?, has_cost = ?, price_per_unit = ?, quantity = ?,
          unit = ?, status = ?, control_status = ?, assigned_user_id = ?, synced = 0, updated_at = ?
         WHERE uuid = ?`,
        [
          categoryUuid,
          issueData.name,
          issueData.recommendation,
          issueData.location,
          issueData.custom_standard,
          issueData.has_cost ? 1 : 0,
          issueData.price_per_unit || 0,
          issueData.quantity || 1,
          issueData.unit || 'יחידה',
          issueData.status || "not-handled",
          issueData.control_status || "not-display",
          issueData.assigned_user_id || null,
          timestamp,
          issueUuid,
        ],
      );
    } else {
      await this.db.db.run(
        `UPDATE issues SET 
          name = ?, recommendation = ?, location = ?,
          custom_standard = ?, has_cost = ?, price_per_unit = ?, quantity = ?,
          unit = ?, status = ?, control_status = ?, assigned_user_id = ?, synced = 0, updated_at = ?
         WHERE uuid = ?`,
        [
          issueData.name,
          issueData.recommendation,
          issueData.location,
          issueData.custom_standard,
          issueData.has_cost ? 1 : 0,
          issueData.price_per_unit || 0,
          issueData.quantity || 1,
          issueData.unit || 'יחידה',
          issueData.status || "not-handled",
          issueData.control_status || "not-display",
          issueData.assigned_user_id || null,
          timestamp,
          issueUuid,
        ],
      );
    }

    // שמירה מחדש של הפריטים המשויכים עם UPSERT (מחיקה רכה)

    // ליקויים - UPSERT עם מחיקה רכה
    if (issueData.defects) {
      for (const defect of issueData.defects) {
        if (defect.description || defect.deleted_at) {
          await this.db.db.run(
            `INSERT OR REPLACE INTO defects 
             (uuid, issue_uuid, defect_number, description, display_order, deleted_at, synced, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, COALESCE((SELECT created_at FROM defects WHERE uuid = ?), ?), ?)`,
            [
              defect.uuid || this.db.generateUUID(),
              issueUuid,
              defect.defect_number,
              defect.description,
              defect.display_order || 0,
              defect.deleted_at || null,
              defect.uuid || this.db.generateUUID(),
              timestamp,
              timestamp,
            ],
          );
        }
      }
    }

    // תקנים - UPSERT עם מחיקה רכה (INSERT OR REPLACE)
    if (issueData.standards) {
      for (const standard of issueData.standards) {
        let stdImg =
          standard.localPath || standard.standard_image || standard.image;
        // Native: רק נתיב מקומי! לעולם לא נתיב שרת ב-SQLite
        if (
          stdImg &&
          !fileStorageService.isLocalFile(stdImg) &&
          fileStorageService.isNative
        ) {
          stdImg = null;
        }
        await this.db.db.run(
          `INSERT OR REPLACE INTO issue_standards 
           (uuid, issue_uuid, standard_uuid, standard_image, display_order, deleted_at, synced, created_at, updated_at)
           VALUES (?, ?, ?, COALESCE(?, (SELECT standard_image FROM issue_standards WHERE uuid = ?)), ?, ?, 0, COALESCE((SELECT created_at FROM issue_standards WHERE uuid = ?), ?), ?)`,
          [
            standard.uuid || this.db.generateUUID(),
            issueUuid,
            standard.standard_uuid || null, // UUID של התקן הגלובלי
            stdImg,
            standard.uuid, // for COALESCE subquery
            standard.display_order || 0,
            standard.deleted_at || null,
            standard.uuid || this.db.generateUUID(),
            timestamp,
            timestamp,
          ],
        );
      }
    }

    // תמונות - UPSERT עם מחיקה רכה + קבצים מקומיים
    if (issueData.images) {
      for (const image of issueData.images) {
        let imagePath =
          image.localPath || image.image_path || image.path || null;
        // Native: רק נתיב מקומי! לעולם לא נתיב שרת ב-SQLite
        if (
          imagePath &&
          !fileStorageService.isLocalFile(imagePath) &&
          fileStorageService.isNative
        ) {
          console.warn(
            `[updateIssueOnDevice] Skipping server path for image ${image.uuid}: ${imagePath}`,
          );
          imagePath = null;
        }
        let originalPath =
          image.originalLocalPath ||
          image.original_data ||
          image.original_path ||
          null;
        if (
          originalPath &&
          !fileStorageService.isLocalFile(originalPath) &&
          fileStorageService.isNative
        ) {
          originalPath = null;
        }

        // INSERT OR REPLACE דורס את כל השורה — שמירת נתיב קיים אם אין חדש
        // כדי למנוע דריסת נתיב מקומי קיים עם null
        await this.db.db.run(
          `INSERT OR REPLACE INTO issue_images 
           (uuid, issue_uuid, image_path, description, image_type, is_edited, original_path, display_order, deleted_at, synced, created_at, updated_at)
           VALUES (?, ?, COALESCE(?, (SELECT image_path FROM issue_images WHERE uuid = ?)), ?, ?, ?, COALESCE(?, (SELECT original_path FROM issue_images WHERE uuid = ?)), ?, ?, 0, COALESCE((SELECT created_at FROM issue_images WHERE uuid = ?), ?), ?)`,
          [
            image.uuid || this.db.generateUUID(),
            issueUuid,
            imagePath,
            image.uuid, // for COALESCE subquery
            image.caption || image.description || "",
            image.image_type || image.type || "photo",
            image.isEdited || Number(image.is_edited) ? 1 : 0,
            originalPath,
            image.uuid, // for COALESCE subquery
            image.display_order || 0,
            image.deleted_at || null,
            image.uuid || this.db.generateUUID(),
            timestamp,
            timestamp,
          ],
        );
      }
    }

    console.log("Issue updated on device successfully");
  }

  async deleteIssueOnDevice(issueUuid) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();

    // שליפת category_uuid לפני מחיקת התקלה
    const issueResult = await this.db.db.query(
      `SELECT category_uuid FROM issues WHERE uuid = ? LIMIT 1`,
      [issueUuid],
    );
    const categoryUuid = issueResult.values?.[0]?.category_uuid || null;

    // Soft delete של התקלה
    await this.db.db.run(
      `UPDATE issues SET deleted_at = ?, synced = 0 WHERE uuid = ?`,
      [timestamp, issueUuid],
    );

    // אם זו היתה התקלה האחרונה בקטגוריה - מחיקה רכה של הקטגוריה
    if (categoryUuid) {
      const activeIssuesInCategory = await this.db.db.query(
        `SELECT COUNT(*) as count FROM issues
         WHERE category_uuid = ? AND deleted_at IS NULL`,
        [categoryUuid],
      );

      const remaining = activeIssuesInCategory.values?.[0]?.count || 0;
      if (remaining === 0) {
        await this.db.db.run(
          `UPDATE report_categories
           SET deleted_at = ?, updated_at = ?, synced = 0
           WHERE uuid = ? AND deleted_at IS NULL`,
          [timestamp, timestamp, categoryUuid],
        );
      }
    }

    console.log("Issue deleted on device successfully");
  }

  // ====================================
  // פונקציות ספציפיות לקטגוריות מותאמות אישית (My Categories)
  // ====================================

  /**
   * טעינת קטגוריות מותאמות אישית - לוגיקה מרכזית
   * @param {string} userId - ID של המשתמש
   * @returns {Promise<Object>}
   */
  async loadMyCategories(userId) {
    if (!userId) {
      throw new Error("User ID is required");
    }

    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    if (isWeb) {
      // Web: תמיד מהשרת
      return await this.loadMyCategoriesFromServer();
    } else {
      // Native: אם אונליין - מהשרת, אם אופליין - מהמכשיר
      if (isOnline) {
        try {
          return await this.loadMyCategoriesFromServer();
        } catch (error) {
          console.warn(
            "[MyCategories] Failed to load from server, loading from device:",
            error,
          );
          return await this.loadMyCategoriesFromDevice(userId);
        }
      } else {
        return await this.loadMyCategoriesFromDevice(userId);
      }
    }
  }

  /**
   * שמירת קטגוריה מותאמת - לוגיקה מרכזית
   * @param {Object} categoryData - נתוני הקטגוריה
   * @param {string} userId - ID של המשתמש
   * @returns {Promise<Object>}
   */
  async saveMyCategory(categoryData, userId) {
    if (!userId) {
      throw new Error("User ID is required");
    }

    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    // וידוא שיש UUID
    if (!categoryData.uuid) {
      categoryData.uuid = this.db.generateUUID();
    }

    // הוספת user_id
    categoryData.user_id = userId;

    if (isWeb) {
      // Web: שמירה ישירות לשרת
      return await this.saveMyCategoryToServer(categoryData);
    } else {
      // Native: שמירה למכשיר + שרת אם אונליין
      if (isOnline) {
        try {
          const serverResult = await this.saveMyCategoryToServer(categoryData);
          await this.saveMyCategoryToDevice(categoryData, serverResult.data);
          return serverResult;
        } catch (error) {
          console.error(
            "[MyCategories] Error saving to server, saving to device only:",
            error,
          );
          await this.saveMyCategoryToDevice(categoryData);
          return {
            status: true,
            data: categoryData,
            message: t('sync.savedPendingSync'),
            synced: false,
          };
        }
      } else {
        // Offline: שמירה רק למכשיר
        await this.saveMyCategoryToDevice(categoryData);
        return {
          status: true,
          data: categoryData,
          message: t('sync.savedPendingSync'),
          synced: false,
        };
      }
    }
  }

  /**
   * עדכון קטגוריה מותאמת - לוגיקה מרכזית
   * @param {string} categoryUuid - UUID של הקטגוריה
   * @param {Object} categoryData - נתוני הקטגוריה
   * @param {string} userId - ID של המשתמש
   * @returns {Promise<Object>}
   */
  async updateMyCategory(categoryUuid, categoryData, userId) {
    if (!userId) {
      throw new Error("User ID is required");
    }

    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    categoryData.uuid = categoryUuid;
    categoryData.user_id = userId;
    categoryData.updated_at = new Date().toISOString();

    if (isWeb) {
      // Web: עדכון ישירות בשרת
      return await this.updateMyCategoryOnServer(categoryData);
    } else {
      // Native: עדכון במכשיר + שרת אם אונליין
      if (isOnline) {
        try {
          const serverResult = await this.updateMyCategoryOnServer(
            categoryData,
          );
          await this.updateMyCategoryOnDevice(categoryUuid, categoryData);
          return serverResult;
        } catch (error) {
          console.error(
            "[MyCategories] Error updating on server, updating device only:",
            error,
          );
          await this.updateMyCategoryOnDevice(categoryUuid, categoryData);
          return {
            status: true,
            data: categoryData,
            message: t('sync.updatedPendingSync'),
            synced: false,
          };
        }
      } else {
        // Offline: עדכון רק במכשיר
        await this.updateMyCategoryOnDevice(categoryUuid, categoryData);
        return {
          status: true,
          data: categoryData,
          message: t('sync.updatedPendingSync'),
          synced: false,
        };
      }
    }
  }

  /**
   * מחיקת קטגוריה מותאמת (Soft Delete)
   * @param {string} categoryUuid - UUID של הקטגוריה
   * @param {string} userId - ID של המשתמש
   * @returns {Promise<Object>}
   */
  async deleteMyCategory(categoryUuid, userId) {
    if (!userId) {
      throw new Error("User ID is required");
    }

    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    if (isWeb) {
      // Web: מחיקה רכה בשרת
      return await this.deleteMyCategoryOnServer(categoryUuid, userId);
    } else {
      // Native: מחיקה במכשיר + שרת אם אונליין
      if (isOnline) {
        try {
          const serverResult = await this.deleteMyCategoryOnServer(
            categoryUuid,
            userId,
          );
          await this.deleteMyCategoryOnDevice(categoryUuid);
          return serverResult;
        } catch (error) {
          console.error(
            "[MyCategories] Error deleting on server, deleting on device only:",
            error,
          );
          await this.deleteMyCategoryOnDevice(categoryUuid);
          return {
            status: true,
            message: t('sync.deletedPendingSync'),
            synced: false,
          };
        }
      } else {
        // Offline: מחיקה רק במכשיר
        await this.deleteMyCategoryOnDevice(categoryUuid);
        return {
          status: true,
          message: t('sync.deletedPendingSync'),
          synced: false,
        };
      }
    }
  }

  // ====================================
  // Server Operations for My Categories
  // ====================================

  async loadMyCategoriesFromServer() {
    // שימוש ב-endpoint הרגיל (לא sync) - מחזיר רק פעילות
    const response = await fetchApi("api/my-categories");
    if (!response.status) {
      throw new Error("Failed to load categories from server");
    }
    return {
      status: true,
      data: response.data || [],
    };
  }

  async saveMyCategoryToServer(categoryData) {
    // שימוש ב-endpoint הרגיל (לא sync) ליצירה/עדכון
    const response = await fetchApi("api/my-categories", {
      method: "POST",
      data: categoryData,
    });
    return response;
  }

  async updateMyCategoryOnServer(categoryData) {
    // שימוש ב-endpoint הרגיל (לא sync) לעדכון
    const response = await fetchApi(`api/my-categories/${categoryData.uuid}`, {
      method: "PUT",
      data: categoryData,
    });
    return response;
  }

  async deleteMyCategoryOnServer(categoryUuid, userId) {
    // שימוש ב-endpoint הרגיל (לא sync) למחיקה
    const response = await fetchApi(`api/my-categories/${categoryUuid}`, {
      method: "DELETE",
      data: {
        uuid: categoryUuid,
        user_id: userId,
        deleted_at: new Date().toISOString(),
        updated_at: new Date().toISOString(),
      },
    });
    return response;
  }

  // ====================================
  // Device Operations for My Categories (SQLite)
  // ====================================

  async loadMyCategoriesFromDevice(userId) {
    await this.db.ensureInitialized();

    const result = await this.db.db.query(
      `SELECT * FROM my_categories 
       WHERE user_id = ? AND deleted_at IS NULL 
       ORDER BY created_at DESC`,
      [userId],
    );

    return {
      status: true,
      data: result.values || [],
    };
  }

  async saveMyCategoryToDevice(categoryData, serverData = null) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();
    const synced = serverData ? 1 : 0;

    await this.db.db.run(
      `INSERT INTO my_categories 
       (uuid, user_id, name, description, icon, color, is_active, synced, created_at, updated_at, deleted_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        categoryData.uuid,
        categoryData.user_id,
        categoryData.name,
        categoryData.description || null,
        categoryData.icon || "mdi-folder-outline",
        categoryData.color || "#2196F3",
        categoryData.is_active !== undefined ? categoryData.is_active : 1,
        synced,
        categoryData.created_at || timestamp,
        categoryData.updated_at || timestamp,
        categoryData.deleted_at || null,
      ],
    );

    console.log("[MyCategories] Category saved to device:", categoryData.uuid);
    return { status: true, data: categoryData };
  }

  async updateMyCategoryOnDevice(categoryUuid, categoryData) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();

    await this.db.db.run(
      `UPDATE my_categories 
       SET name = ?, description = ?, icon = ?, color = ?, 
           is_active = ?, synced = 0, updated_at = ?
       WHERE uuid = ?`,
      [
        categoryData.name,
        categoryData.description || null,
        categoryData.icon || "mdi-folder-outline",
        categoryData.color || "#2196F3",
        categoryData.is_active !== undefined ? categoryData.is_active : 1,
        categoryData.updated_at || timestamp,
        categoryUuid,
      ],
    );

    console.log("[MyCategories] Category updated on device:", categoryUuid);
  }

  async deleteMyCategoryOnDevice(categoryUuid) {
    await this.db.ensureInitialized();

    const timestamp = this.db.getCurrentTimestamp();

    // Soft delete
    await this.db.db.run(
      `UPDATE my_categories SET deleted_at = ?, synced = 0 WHERE uuid = ?`,
      [timestamp, categoryUuid],
    );

    console.log("[MyCategories] Category deleted on device:", categoryUuid);
  }

  // ====================================
  // Sync Queue Management - REMOVED
  // ====================================
  // All sync now handled by Delta Sync API (syncIssues, syncReports)
  // No need for local queue anymore

  /**
   * בדיקת חיבור לרשת
   * משתמש ב-NetworkService כדי שסימולציית אופליין (DEV) תעבוד נכון
   */
  async isConnectedToNetwork() {
    return networkService.isConnected();
  }

  /**
   * קבלת ID המתאים מאובייקט דוח/תקלה
   * במצב אונליין - מעדיף id מספרי (אופטימלי לשרת)
   * במצב אופליין - משתמש ב-uuid (SQLite)
   * @param {Object} record - אובייקט דוח או תקלה
   * @returns {string|number} - ID או UUID המתאים
   */
  getRecordId(record) {
    if (!record) return null;

    // במצב Web - תמיד יש id
    if (this.platform === "web") {
      return record.id || record.uuid;
    }

    // במצב Native - בודקים אם יש id (אונליין) או uuid (אופליין)
    // העדפה: id > uuid
    return record.id || record.uuid;
  }

  /**
   * קבלת מספר תקלות שממתינות לסנכרון
   * עכשיו מבוסס על synced flag במקום sync_queue
   */
  async getPendingIssuesCount() {
    if (this.platform === "web") return 0;

    await this.db.ensureInitialized();

    const result = await this.db.db.query(
      `SELECT COUNT(*) as count FROM issues WHERE synced = 0 AND deleted_at IS NULL`,
    );

    return result.values[0].count;
  }

  /**
   * שמירת תמונה במצב אופליין
   * @param {Object} imageData - נתוני התמונה
   * @param {string} imageData.base64 - תמונה כ-Base64
   * @param {string} imageData.issue_uuid - UUID של התקלה
   * @param {string} imageData.type - סוג התמונה (issue_image, standard_image, illustration)
   * @param {string} imageData.description - תיאור התמונה (אופציונלי)
   * @returns {Promise<Object>}
   */
  async saveImageOffline(imageData) {
    await this.db.ensureInitialized();

    const uuid = this.generateUUID();
    const timestamp = this.db.getCurrentTimestamp();

    // שמירה לפי סוג התמונה
    if (imageData.type === "standard_image") {
      // תמונה של תקן - שמירה בטבלת issue_standards
      await this.db.db.run(
        `INSERT INTO issue_standards (
          uuid, issue_uuid, standard_uuid, image_path, description,
          synced, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
        [
          uuid,
          imageData.issue_uuid,
          imageData.standard_uuid || null,
          imageData.image_path || null,
          imageData.description || null,
          0,
          timestamp,
          timestamp,
        ],
      );
    } else {
      // תמונה רגילה - שמירה בטבלת issue_images
      await this.db.db.run(
        `INSERT INTO issue_images (
          uuid, issue_uuid, image_path, description, image_type,
          synced, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
        [
          uuid,
          imageData.issue_uuid,
          imageData.image_path || null,
          imageData.description || null,
          imageData.type || "issue_image",
          0,
          timestamp,
          timestamp,
        ],
      );
    }

    // התמונה תסונכרן אוטומטית ב-Delta Sync (synced=0)

    return {
      status: true,
      data: { uuid, ...imageData, synced: false },
    };
  }

  /**
   * ========================================
   * העלאת תמונות של תקלה ספציפית לשרת — מיידית
   * ========================================
   *
   * נקרא מ-saveIssue/updateIssue כשאנחנו אונליין כדי שהשרת יקבל את
   * התמונות מיד ולא רק בסנכרון הבא.
   * אסינכרוני — לא חוסם את החזרת התוצאה למשתמש.
   *
   * @param {string} issueUuid - UUID של התקלה
   * @returns {Promise<Object>} { synced, errors }
   */
  async syncIssueImagesNow(issueUuid, webImages = null) {
    const isOnline = await this.isConnectedToNetwork();
    if (!isOnline) return { synced: 0, message: "offline" };

    // מקבילות מקסימלית — מאזנת בין מהירות לבין עומס על השרת ועל Wi-Fi חלש
    // 3 העלאות במקביל זה sweet-spot: pipeline של 3 בקשות HTTP/2 זולל פחות
    // CPU בשרת מאשר 5+ במקביל (php-fpm workers מתחרים), ועדיין מהיר משמעותית מ-sequential.
    const CONCURRENCY = 3;
    const runWithConcurrency = async (items, worker) => {
      const results = [];
      const queue = [...items];
      const runners = Array(Math.min(CONCURRENCY, queue.length))
        .fill(null)
        .map(async () => {
          while (queue.length > 0) {
            const item = queue.shift();
            try {
              const data = await worker(item);
              results.push({ ok: true, uuid: item.uuid, data });
            } catch (e) {
              console.error(
                `[syncIssueImagesNow] Failed to upload ${item.uuid}: ${e.message}`,
                {
                  uuid: item.uuid,
                  issue_uuid: item.issue_uuid,
                  image_path: item.image_path,
                  error: e.message,
                },
              );
              results.push({ ok: false, uuid: item.uuid, error: e.message });
            }
          }
        });
      await Promise.all(runners);
      return results;
    };

    let syncedCount = 0;
    const errors = [];

    // Web: מקבל תמונות ישירות (אין SQLite)
    if (this.platform === "web" || webImages !== null) {
      const results = await runWithConcurrency(webImages || [], (img) =>
        this._uploadImageBinary(img),
      );
      const imagePathMap = {};
      results.forEach((r) => {
        if (r.ok) {
          syncedCount++;
          if (r.data?.imagePath) imagePathMap[r.uuid] = r.data.imagePath;
        } else {
          errors.push({ uuid: r.uuid, error: r.error });
        }
      });
      console.log(
        `[syncIssueImagesNow] Web - Issue ${issueUuid}: synced=${syncedCount}, errors=${errors.length}`,
      );
      return { synced: syncedCount, errors, imagePathMap };
    }

    // Native: קריאה מ-SQLite
    await this.db.ensureInitialized();

    // issue_images — רק של התקלה הנוכחית
    const imagesResult = await this.db.db.query(
      `SELECT uuid, issue_uuid, image_path, image_type,
              description, is_edited, original_path, display_order
       FROM issue_images
       WHERE issue_uuid = ? AND synced = 0 AND deleted_at IS NULL`,
      [issueUuid],
    );

    const imagesResults = await runWithConcurrency(
      imagesResult.values || [],
      (img) => this._uploadImageBinary(img),
    );
    imagesResults.forEach((r) => {
      if (r.ok) syncedCount++;
      else errors.push({ uuid: r.uuid, error: r.error });
    });

    // issue_standards — רק של התקלה הנוכחית
    const standardsResult = await this.db.db.query(
      `SELECT uuid, issue_uuid, standard_uuid, standard_image,
              image_path, description, display_order
       FROM issue_standards
       WHERE issue_uuid = ? AND synced = 0 AND deleted_at IS NULL
       AND (image_path IS NOT NULL OR standard_image IS NOT NULL)`,
      [issueUuid],
    );

    const standardsResults = await runWithConcurrency(
      standardsResult.values || [],
      (std) => this._uploadStandardBinary(std),
    );
    standardsResults.forEach((r) => {
      if (r.ok) syncedCount++;
      else errors.push({ uuid: r.uuid, error: r.error });
    });

    console.log(
      `[syncIssueImagesNow] Issue ${issueUuid}: synced=${syncedCount}, errors=${errors.length}`,
    );
    return { synced: syncedCount, errors };
  }

  /**
   * ========================================
   * סנכרון תמונות כ-binary multipart/form-data
   * ========================================
   *
   * מעלה רק תמונות שהשתנו (synced=0) כ-binary blobs — לא base64-in-JSON.
   * - issue_images → api/sync/issues/upload-image
   * - issue_standards → api/sync/issues/upload-standard
   *
   * @returns {Promise<Object>} { status, synced, errors }
   */
  async syncPendingImagesAsBinary() {
    if (this.platform === "web") return { status: true, synced: 0 };

    const isOnline = await this.isConnectedToNetwork();
    if (!isOnline) return { status: false, message: t('common.offline') };

    await this.db.ensureInitialized();

    let syncedCount = 0;
    const errors = [];

    // ============================================
    // 1. סנכרון תמונות של תקלות (issue_images)
    // ============================================
    const unsyncedImagesResult = await this.db.db.query(
      `SELECT uuid, issue_uuid, image_path, image_type, 
              description, is_edited, original_path, display_order
       FROM issue_images 
       WHERE synced = 0 AND deleted_at IS NULL`,
    );
    const unsyncedImages = unsyncedImagesResult.values || [];

    if (unsyncedImages.length > 0) {
      console.log(
        `[Sync Images Binary] Uploading ${unsyncedImages.length} issue images...`,
      );

      for (const image of unsyncedImages) {
        try {
          await this._uploadImageBinary(image, "issue_images");
          syncedCount++;
        } catch (e) {
          console.error(
            `[Sync Images Binary] Failed to upload image ${image.uuid}:`,
            e,
          );
          errors.push({ uuid: image.uuid, error: e.message });
        }
      }
    }

    // ============================================
    // 2. סנכרון תמונות תקנים (issue_standards)
    // ============================================
    const unsyncedStandardsResult = await this.db.db.query(
      `SELECT uuid, issue_uuid, standard_uuid, standard_image, 
              image_path, description, display_order
       FROM issue_standards 
       WHERE synced = 0 AND deleted_at IS NULL 
       AND (image_path IS NOT NULL OR standard_image IS NOT NULL)`,
    );
    const unsyncedStandards = unsyncedStandardsResult.values || [];

    if (unsyncedStandards.length > 0) {
      console.log(
        `[Sync Images Binary] Uploading ${unsyncedStandards.length} standard images...`,
      );

      for (const standard of unsyncedStandards) {
        try {
          await this._uploadStandardBinary(standard);
          syncedCount++;
        } catch (e) {
          console.error(
            `[Sync Images Binary] Failed to upload standard ${standard.uuid}:`,
            e,
          );
          errors.push({ uuid: standard.uuid, error: e.message });
        }
      }
    }

    // ============================================
    // 3. סימון יתומות — רק תמונות מהשרת (לא קבצים מקומיים או base64)
    // ============================================
    // תמונות עם server URL — לא צריך העלאה
    await this.db.db.run(
      `UPDATE issue_images SET synced = 1 
       WHERE synced = 0 
       AND image_path IS NOT NULL 
       AND image_path LIKE '/uploads/%'
       AND issue_uuid IN (SELECT uuid FROM issues WHERE synced = 1)`,
    );
    // תקנים עם server URL — לא צריך העלאה
    await this.db.db.run(
      `UPDATE issue_standards SET synced = 1 
       WHERE synced = 0 
       AND standard_image IS NOT NULL 
       AND standard_image LIKE '/uploads/%'
       AND issue_uuid IN (SELECT uuid FROM issues WHERE synced = 1)`,
    );
    // ליקויים — אלה טקסט בלבד, אין תמונות, אפשר לסמן
    await this.db.db.run(
      `UPDATE defects SET synced = 1 
       WHERE synced = 0 AND issue_uuid IN (SELECT uuid FROM issues WHERE synced = 1)`,
    );

    if (syncedCount > 0 || errors.length > 0) {
      console.log(
        `[Sync Images Binary] Done: synced=${syncedCount}, errors=${errors.length}`,
      );
    }

    return {
      status: true,
      synced: syncedCount,
      errors: errors.length > 0 ? errors : null,
    };
  }

  /**
   * העלאת תמונה בודדת כ-binary multipart
   * @param {Object} image - שורה מ-issue_images
   * @param {string} table - שם הטבלה
   */
  async _uploadImageBinary(image) {
    const formData = new FormData();

    // מטא-דאטא
    formData.append("uuid", image.uuid);
    formData.append("issue_uuid", image.issue_uuid);
    formData.append("image_type", image.image_type || "photo");
    formData.append("caption", image.description || "");
    formData.append("is_edited", Number(image.is_edited) ? "1" : "0");
    formData.append("display_order", String(image.display_order || 0));

    // קבלת blob של התמונה — מקובץ מקומי, base64, או URL שרת
    const imageBlob = await this._getImageBlob(image.image_path, null);
    if (!imageBlob) {
      console.warn(`[Sync Images Binary] No image data for ${image.uuid}`);
      // אין נתוני תמונה — סמן כמסונכרן רק ב-native (ב-web אין SQLite)
      if (this.platform !== "web") {
        await this.db.db.run(
          `UPDATE issue_images SET synced = 1 WHERE uuid = ?`,
          [image.uuid],
        );
      }
      return;
    }
    formData.append("image", imageBlob, `${image.uuid}.jpg`);

    // תמונה מקורית (לתמונות ערוכות)
    if (Number(image.is_edited) && image.original_path) {
      const originalBlob = await this._getImageBlob(image.original_path, null);
      if (originalBlob) {
        formData.append("original", originalBlob, `original_${image.uuid}.jpg`);
      }
    }

    // שליחה לשרת
    const response = await fetchApi("api/sync/issues/upload-image", {
      method: "POST",
      data: formData,
    });

    if (!response.status) {
      const errMsg = response.message || "Upload failed";
      console.error(
        `[_uploadImageBinary] Server rejected image ${image.uuid}:`,
        {
          serverMessage: errMsg,
          issue_uuid: image.issue_uuid,
          image_path: image.image_path,
        },
      );
      throw new Error(errMsg);
    }

    // Web: אין SQLite לעדכן — מחזירים נתיב שרת לעדכון ה-Store
    if (this.platform === "web") {
      return {
        imagePath: response.data?.image_path || null,
        originalPath: response.data?.original_path || null,
      };
    }

    // Native: עדכון SQLite — שמירת נתיב שרת רק אם אין קובץ מקומי
    const timestamp = this.db.getCurrentTimestamp();
    const hasLocalFile = fileStorageService.isLocalFile(image.image_path);
    const hasLocalOriginal = fileStorageService.isLocalFile(
      image.original_path,
    );

    if (hasLocalFile) {
      // Native: שומרים את הנתיב המקומי — לא דורסים עם URL שרת (לגישה אופליין)
      await this.db.db.run(
        `UPDATE issue_images 
         SET synced = 1, 
             updated_at = ?
         WHERE uuid = ?`,
        [timestamp, image.uuid],
      );
    } else {
      // Web / legacy: שומרים את ה-URL מהשרת
      await this.db.db.run(
        `UPDATE issue_images 
         SET image_path = COALESCE(?, image_path),
             original_path = COALESCE(?, original_path),
             synced = 1, 
             updated_at = ?
         WHERE uuid = ?`,
        [
          response.data?.image_path || null,
          hasLocalOriginal ? null : response.data?.original_path || null,
          timestamp,
          image.uuid,
        ],
      );
    }
  }

  /**
   * העלאת תמונת תקן כ-binary multipart
   * @param {Object} standard - שורה מ-issue_standards
   */
  async _uploadStandardBinary(standard) {
    const formData = new FormData();

    formData.append("uuid", standard.uuid);
    formData.append("issue_uuid", standard.issue_uuid);
    formData.append("standard_uuid", standard.standard_uuid || "");
    formData.append("description", standard.description || "");
    formData.append("display_order", String(standard.display_order || 0));

    // קבלת blob — מנסה image_path, standard_image
    const blob = await this._getImageBlob(
      standard.image_path || standard.standard_image,
      null,
    );
    if (!blob) {
      await this.db.db.run(
        `UPDATE issue_standards SET synced = 1 WHERE uuid = ?`,
        [standard.uuid],
      );
      return;
    }
    formData.append("image", blob, `${standard.uuid}.jpg`);

    const response = await fetchApi("api/sync/issues/upload-standard", {
      method: "POST",
      data: formData,
    });

    if (!response.status) {
      throw new Error(response.message || "Upload failed");
    }

    const timestamp = this.db.getCurrentTimestamp();
    const hasLocalFile =
      fileStorageService.isLocalFile(standard.standard_image) ||
      fileStorageService.isLocalFile(standard.image_path);

    if (hasLocalFile) {
      // Native: שומרים את הנתיב המקומי — לא דורסים עם URL שרת
      await this.db.db.run(
        `UPDATE issue_standards 
         SET synced = 1, 
             updated_at = ?
         WHERE uuid = ?`,
        [timestamp, standard.uuid],
      );
    } else {
      // Web / legacy
      await this.db.db.run(
        `UPDATE issue_standards 
         SET image_path = COALESCE(?, image_path),
             standard_image = COALESCE(?, standard_image),
             synced = 1, 
             updated_at = ?
         WHERE uuid = ?`,
        [
          response.data?.image_path || null,
          response.data?.image_path || null,
          timestamp,
          standard.uuid,
        ],
      );
    }
  }

  /**
   * קבלת Blob מנתיב — קובץ מקומי, base64, או URL שרת
   *
   * @param {string} path - נתיב (local file / server URL / base64)
   * @param {string} base64Fallback - גיבוי base64 (אם path ריק)
   * @returns {Promise<Blob|null>}
   */
  async _getImageBlob(path, base64Fallback) {
    // 1. קובץ מקומי (FileStorageService)
    if (fileStorageService.isLocalFile(path)) {
      const blob = await fileStorageService.readAsBlob(path);
      if (blob) return blob;
    }

    // 2. base64 ישיר — בנתיב או בגיבוי
    const base64Source = fileStorageService.isBase64(path)
      ? path
      : fileStorageService.isBase64(base64Fallback)
      ? base64Fallback
      : null;

    if (base64Source) {
      return fileStorageService._base64ToBlob(base64Source);
    }

    // 3. URL שרת — להורדה (fallback — לא אמור לקרות בדרך כלל)
    if (fileStorageService.isServerUrl(path)) {
      try {
        const { getImgUrl } = await import("@/utils/urlHelper");
        const fullUrl = path.startsWith("http") ? path : getImgUrl(path);
        const response = await fetch(fullUrl);
        if (response.ok) return await response.blob();
      } catch (e) {
        console.warn("[_getImageBlob] Server fetch failed:", path, e);
      }
    }

    return null;
  }

  /**
   * סנכרון כל התמונות שממתינות (Legacy — נשמר לתאימות אחורה)
   * @deprecated Use syncPendingImagesAsBinary instead
   * @returns {Promise<Object>}
   */
  async syncPendingImages(detailCb = null) {
    if (this.platform === "web") return { status: true, synced: 0 };

    const isOnline = await this.isConnectedToNetwork();
    if (!isOnline) {
      return { status: false, message: t('common.offline') };
    }

    await this.db.ensureInitialized();

    // סימון תמונות יתומות כמסונכרנות - תמונות ששייכות לתקלות שכבר סונכרנו
    // (הועלו כ-inline base64 בתוך syncIssues אבל לא סומנו)
    const orphanedImagesResult = await this.db.db.run(
      `UPDATE issue_images SET synced = 1 
       WHERE synced = 0 AND issue_uuid IN (SELECT uuid FROM issues WHERE synced = 1)`,
    );
    const orphanedImagesCount = orphanedImagesResult?.changes?.changes || 0;

    const orphanedStandardsResult = await this.db.db.run(
      `UPDATE issue_standards SET synced = 1 
       WHERE synced = 0 AND issue_uuid IN (SELECT uuid FROM issues WHERE synced = 1)`,
    );
    const orphanedStandardsCount =
      orphanedStandardsResult?.changes?.changes || 0;

    const orphanedDefectsResult = await this.db.db.run(
      `UPDATE defects SET synced = 1 
       WHERE synced = 0 AND issue_uuid IN (SELECT uuid FROM issues WHERE synced = 1)`,
    );
    const orphanedDefectsCount = orphanedDefectsResult?.changes?.changes || 0;

    if (
      orphanedImagesCount > 0 ||
      orphanedStandardsCount > 0 ||
      orphanedDefectsCount > 0
    ) {
      console.log(
        `[Sync Images] ✅ Marked orphaned records as synced — images: ${orphanedImagesCount}, standards: ${orphanedStandardsCount}, defects: ${orphanedDefectsCount}`,
      );
    }

    // בדיקה אם נשארו תמונות לא מסונכרנות (רק של תקלות שגם הן לא מסונכרנות)
    const unsyncedImages = await this.db.db.query(
      `SELECT ii.* FROM issue_images ii 
       INNER JOIN issues i ON ii.issue_uuid = i.uuid 
       WHERE ii.synced = 0 AND i.synced = 0`,
    );

    const unsyncedStandards = await this.db.db.query(
      `SELECT ist.* FROM issue_standards ist 
       INNER JOIN issues i ON ist.issue_uuid = i.uuid 
       WHERE ist.synced = 0 AND i.synced = 0 AND (ist.image_path IS NOT NULL OR ist.standard_image IS NOT NULL)`,
    );

    const imageCount = (unsyncedImages.values || []).length;
    const standardCount = (unsyncedStandards.values || []).length;

    if (imageCount === 0 && standardCount === 0) {
      console.log("[Sync Images] ✅ No pending images to sync individually");
      return { status: true, synced: 0 };
    }

    let syncedCount = 0;
    let errors = [];
    const totalImages = imageCount + standardCount;
    let processedImages = 0;

    // סנכרון תמונות רגילות
    for (const image of unsyncedImages.values || []) {
      try {
        processedImages++;
        if (typeof detailCb === "function") {
          detailCb(processedImages, totalImages);
        }
        await this.syncImageToServer(image, "issue_images");
        syncedCount++;
      } catch (error) {
        console.error("Error syncing image:", error);
        errors.push({ uuid: image.uuid, error: error.message });
      }
    }

    // סנכרון תמונות תקנים
    for (const standard of unsyncedStandards.values || []) {
      try {
        processedImages++;
        if (typeof detailCb === "function") {
          detailCb(processedImages, totalImages);
        }
        await this.syncImageToServer(standard, "issue_standards");
        syncedCount++;
      } catch (error) {
        console.error("Error syncing standard image:", error);
        errors.push({ uuid: standard.uuid, error: error.message });
      }
    }

    return {
      status: true,
      synced: syncedCount,
      errors: errors.length > 0 ? errors : null,
    };
  }

  /**
   * סנכרון תמונה בודדת לשרת
   * @param {Object} imageData - נתוני התמונה מ-SQLite
   * @param {string} table - שם הטבלה (issue_images או issue_standards)
   */
  async syncImageToServer(imageData, table) {
    // Legacy method — get blob from file path
    const imageBlob = await this._getImageBlob(
      imageData.image_path || imageData.standard_image,
      null,
    );
    if (!imageBlob) {
      console.warn(`[syncImageToServer] No image data for ${imageData.uuid}`);
      await this.db.db.run(`UPDATE ${table} SET synced = 1 WHERE uuid = ?`, [
        imageData.uuid,
      ]);
      return;
    }

    // יצירת FormData
    const formData = new FormData();
    formData.append("image", imageBlob, `${imageData.uuid}.jpg`);
    formData.append("issue_uuid", imageData.issue_uuid);
    formData.append("description", imageData.description || "");
    formData.append("type", imageData.type || "issue_image");
    formData.append("uuid", imageData.uuid);
    formData.append("is_edited", imageData.is_edited ? "1" : "0");
    if (table === "issue_standards" && imageData.standard_uuid) {
      formData.append("standard_uuid", imageData.standard_uuid);
    }

    // הוספת תמונה מקורית נקייה אם קיימת (לצורך עריכה חוזרת)
    if (
      imageData.original_path &&
      imageData.original_path.startsWith("data:")
    ) {
      const originalBlob = ImageService.base64ToBlob(imageData.original_path);
      formData.append(
        "original_image",
        originalBlob,
        `original_${imageData.uuid}.jpg`,
      );
    }

    // שליחה לשרת
    const endpoint =
      table === "issue_standards"
        ? "api/issues/upload-standard-image"
        : "api/issues/upload-image";

    const response = await fetchApi(endpoint, {
      method: "POST",
      data: formData,
      headers: {
        "Content-Type": "multipart/form-data",
      },
    });

    if (response.status) {
      // עדכון ב-SQLite - שמירת ה-path מהשרת
      await this.db.db.run(
        `UPDATE ${table} 
         SET image_path = ?,
             original_path = COALESCE(?, original_path),
             synced = 1, 
             updated_at = ?
         WHERE uuid = ?`,
        [
          response.data.image_path,
          response.data.original_path || null,
          this.db.getCurrentTimestamp(),
          imageData.uuid,
        ],
      );

      // הסרה מתור הסנכרון
      await this.removeFromSyncQueue(table, imageData.uuid);
    } else {
      throw new Error(response.message || "Failed to sync image");
    }
  }

  /**
   * קבלת מספר תמונות שממתינות לסנכרון
   */
  async getPendingImagesCount() {
    if (this.platform === "web") return 0;

    await this.db.ensureInitialized();

    const images = await this.db.db.query(
      `SELECT COUNT(*) as count FROM issue_images WHERE synced = 0`,
    );

    const standards = await this.db.db.query(
      `SELECT COUNT(*) as count FROM issue_standards WHERE synced = 0 AND (image_path IS NOT NULL OR standard_image IS NOT NULL)`,
    );

    return (images.values[0]?.count || 0) + (standards.values[0]?.count || 0);
  }

  // ====================================
  // פונקציות טעינה - Load Operations
  // ====================================

  /**
   * טעינת דוח בודד - רק מידע כללי (ללא תקלות)
   * שימוש: רשימות, עריכת מידע כללי
   * @param {string|number} reportId - ID או UUID של הדוח
   * @returns {Promise<Object>}
   */
  async loadReport(reportId) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    console.log(
      `Loading report (general info only) - Platform: ${this.platform}, Online: ${isOnline}`,
    );

    if (isWeb) {
      // Web - תמיד מהשרת
      return await this.loadReportFromServer(reportId);
    } else if (isOnline) {
      // Native+Online - טעינה מהשרת + שמירה במכשיר
      try {
        const response = await this.loadReportFromServer(reportId);

        return response;
      } catch (error) {
        // אם השרת נכשל, ננסה מהמכשיר
        console.warn(
          "[SyncService] Failed to load from server, trying device:",
          error,
        );
        return await this.loadReportFromDevice(reportId);
      }
    } else {
      // Native+Offline - טעינה מהמכשיר
      return await this.loadReportFromDevice(reportId);
    }
  }

  // =========================================================================
  // Drag & Drop reordering — persist display_order + sync
  // =========================================================================

  /**
   * מיפוי סוג ישות -> נקודת קצה של reorder
   * @param {'categories'|'issues'|'images'} entity
   * @param {string} parentUuid
   */
  _reorderEndpoint(entity, parentUuid) {
    switch (entity) {
      case "categories":
        return `api/reports/${parentUuid}/categories/reorder`;
      case "issues":
        return `api/categories/${parentUuid}/issues/reorder`;
      case "images":
        return `api/issues/${parentUuid}/images/reorder`;
      default:
        throw new Error(`Unknown reorder entity: ${entity}`);
    }
  }

  _reorderOperation(entity) {
    return `REORDER_${entity.toUpperCase()}`;
  }

  /**
   * עדכון display_order מקומי (SQLite) לפי הסדר שהתקבל — 0..n-1 לפי מיקום במערך.
   * web = no-op (אין SQLite). לא משנה synced — הסדר מופץ דרך נקודת הקצה / התור.
   */
  async _persistReorderLocally(entity, orderedUuids) {
    if (this.platform === "web") return;
    await this.db.ensureInitialized();

    const table =
      entity === "categories"
        ? "report_categories"
        : entity === "issues"
        ? "issues"
        : "issue_images";

    const timestamp = this.db.getCurrentTimestamp();
    const tasks = orderedUuids.map((uuid, index) => ({
      statement: `UPDATE ${table} SET display_order = ?, updated_at = ? WHERE uuid = ?`,
      values: [index, timestamp, uuid],
    }));

    await this.db.safeTransaction(tasks);
  }

  /**
   * הוספת פעולת reorder לתור (sync_queue) — dedupe לפי (operation, parentUuid),
   * כך שנשמרת רק הגרסה האחרונה של הסדר לכל פריט אב.
   */
  async _enqueueReorder(entity, parentUuid, orderedUuids) {
    if (this.platform === "web") return;
    await this.db.ensureInitialized();
    const operation = this._reorderOperation(entity);
    await this.db.safeTransaction([
      {
        statement:
          "DELETE FROM sync_queue WHERE operation = ? AND record_uuid = ?",
        values: [operation, parentUuid],
      },
      {
        statement: `INSERT INTO sync_queue
          (table_name, record_uuid, operation, data, created_at)
          VALUES (?, ?, ?, ?, ?)`,
        values: [
          entity,
          parentUuid,
          operation,
          JSON.stringify({ ordered_uuids: orderedUuids }),
          this.db.getCurrentTimestamp(),
        ],
      },
    ]);
  }

  /**
   * Reorder ראשי: עדכון סדר מקומי מיידי + סנכרון לשרת (online)
   * או הוספה לתור (offline, native).
   * @param {'categories'|'issues'|'images'} entity
   * @param {string} parentUuid  report_uuid | category_uuid | issue_uuid
   * @param {string[]} orderedUuids  הסדר החדש
   */
  async reorder(entity, parentUuid, orderedUuids) {
    if (!Array.isArray(orderedUuids) || orderedUuids.length === 0) {
      return { status: false, message: t('sync.emptyIdList') };
    }

    // 1. עדכון מקומי מיידי (native) — ה-UI/PDF/אופליין מציגים את הסדר הנכון
    try {
      await this._persistReorderLocally(entity, orderedUuids);
    } catch (e) {
      console.error("[reorder] local persist failed:", e);
    }

    const isOnline = await this.isConnectedToNetwork();
    const endpoint = this._reorderEndpoint(entity, parentUuid);

    // 2. online — קריאה ישירה לנקודת הקצה
    if (isOnline) {
      try {
        const resp = await fetchApi(endpoint, {
          method: "POST",
          data: { ordered_uuids: orderedUuids },
        });
        if (resp.status) {
          return { status: true, data: resp.data };
        }
        // כשל בשרת — נשמור בתור לניסיון חוזר (native בלבד)
        await this._enqueueReorder(entity, parentUuid, orderedUuids);
        return { status: false, message: resp.message || "reorder failed" };
      } catch (e) {
        console.warn("[reorder] endpoint failed, queueing:", e.message);
        await this._enqueueReorder(entity, parentUuid, orderedUuids);
        return { status: false, message: e.message, queued: true };
      }
    }

    // 3. offline — הוספה לתור, ינוקז בהתחברות הבאה
    await this._enqueueReorder(entity, parentUuid, orderedUuids);
    return { status: true, queued: true };
  }

  /**
   * ניקוז תור ה-reorder (sync_queue) — נקרא בהתחברות מחדש / סנכרון מלא.
   * מוחק רק בהצלחה; פעולות שנכשלו נשארות לניסיון הבא.
   */
  async drainReorderQueue(emitReport = null) {
    if (this.platform === "web") return { status: true, drained: 0 };
    const isOnline = await this.isConnectedToNetwork();
    if (!isOnline) return { status: false, message: t('common.offline') };
    await this.db.ensureInitialized();

    const authStore = useAuthStore();
    const userId = authStore.user?.id;
    if (!userId) return { status: false, message: t('common.userNotSignedIn') };
    const reportScope = this.getLocalReportScope(authStore, "r");

    const pending = await this.db.db.query(
      `SELECT * FROM (
         SELECT q.id, q.table_name, q.record_uuid, q.operation, q.data,
                q.created_at, r.uuid AS report_uuid,
                COALESCE(NULLIF(r.file_name, ''), r.title, '') AS report_title
         FROM sync_queue q
         JOIN reports r ON r.uuid = q.record_uuid
         WHERE q.operation = 'REORDER_CATEGORIES' AND ${reportScope.clause}

         UNION ALL

         SELECT q.id, q.table_name, q.record_uuid, q.operation, q.data,
                q.created_at, r.uuid AS report_uuid,
                COALESCE(NULLIF(r.file_name, ''), r.title, '') AS report_title
         FROM sync_queue q
         JOIN report_categories rc ON rc.uuid = q.record_uuid
         JOIN reports r ON r.uuid = rc.report_uuid
         WHERE q.operation = 'REORDER_ISSUES' AND ${reportScope.clause}

         UNION ALL

         SELECT q.id, q.table_name, q.record_uuid, q.operation, q.data,
                q.created_at, r.uuid AS report_uuid,
                COALESCE(NULLIF(r.file_name, ''), r.title, '') AS report_title
         FROM sync_queue q
         JOIN issues i ON i.uuid = q.record_uuid
         JOIN reports r ON r.uuid = i.report_uuid
         WHERE q.operation = 'REORDER_IMAGES' AND ${reportScope.clause}
       ) pending_reorders
       ORDER BY created_at ASC`,
      [reportScope.value, reportScope.value, reportScope.value],
    );
    const rows = pending.values || [];
    const reportUuids = [...new Set(rows.map((row) => row.report_uuid))];
    const reportIndexByUuid = new Map(
      reportUuids.map((uuid, index) => [uuid, index + 1]),
    );
    rows.sort((left, right) => {
      const reportOrder =
        (reportIndexByUuid.get(left.report_uuid) || 0) -
        (reportIndexByUuid.get(right.report_uuid) || 0);
      if (reportOrder !== 0) return reportOrder;
      return String(left.created_at || "").localeCompare(
        String(right.created_at || ""),
      );
    });
    const operationItemType = {
      REORDER_CATEGORIES: "category_order",
      REORDER_ISSUES: "issue_order",
      REORDER_IMAGES: "image_order",
    };
    const totals = new Map();
    const completed = new Map();
    for (const row of rows) {
      const itemType = operationItemType[row.operation];
      const key = `${row.report_uuid}:${itemType}`;
      totals.set(key, (totals.get(key) || 0) + 1);
    }

    const emit = (row, status) => {
      if (typeof emitReport !== "function") return;
      const itemType = operationItemType[row.operation];
      const key = `${row.report_uuid}:${itemType}`;
      emitReport(
        reportIndexByUuid.get(row.report_uuid) || 1,
        reportUuids.length,
        row.report_title || "",
        itemType,
        completed.get(key) || 0,
        totals.get(key) || 0,
        status,
      );
    };

    let drained = 0;
    for (const row of rows) {
      const itemType = operationItemType[row.operation];
      const progressKey = `${row.report_uuid}:${itemType}`;
      emit(row, "in-progress");
      try {
        const entity = row.table_name; // 'categories'|'issues'|'images'
        const parsed = JSON.parse(row.data || "{}");
        const orderedUuids = parsed.ordered_uuids || [];
        if (orderedUuids.length === 0) {
          await this.db.safeRun(`DELETE FROM sync_queue WHERE id = ?`, [
            row.id,
          ]);
          completed.set(progressKey, (completed.get(progressKey) || 0) + 1);
          emit(
            row,
            completed.get(progressKey) === totals.get(progressKey)
              ? "completed"
              : "in-progress",
          );
          continue;
        }
        const endpoint = this._reorderEndpoint(entity, row.record_uuid);
        const resp = await fetchApi(endpoint, {
          method: "POST",
          data: { ordered_uuids: orderedUuids },
        });
        if (resp.status) {
          await this.db.safeRun(`DELETE FROM sync_queue WHERE id = ?`, [
            row.id,
          ]);
          drained++;
          completed.set(progressKey, (completed.get(progressKey) || 0) + 1);
          emit(
            row,
            completed.get(progressKey) === totals.get(progressKey)
              ? "completed"
              : "in-progress",
          );
        } else {
          // השרת דחה (למשל האב טרם נדחף) — נשאיר לניסיון הבא
          console.warn(
            `[drainReorderQueue] server rejected reorder ${row.id}:`,
            resp.message,
          );
          emit(row, "error");
        }
      } catch (e) {
        console.warn(`[drainReorderQueue] failed op ${row.id}:`, e.message);
        emit(row, "error");
        // שגיאת רשת — נשאיר בתור לניסיון הבא
      }
    }
    return { status: true, drained };
  }

  /**
   * טעינת דוח מלא עם כל החלקים (תקלות, ליקויים, תקנים, תמונות)
   * שימוש: דף ניהול דוח, תצוגה מקדימה, יצירת PDF
   * @param {string|number} reportId - ID או UUID של הדוח
   * @returns {Promise<Object>}
   */
  async getFullReport(reportId) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    // console.log(
    //   `[getFullReport] Loading full report - Platform: ${
    //     this.platform
    //   }, Online: ${isOnline}, reportId: ${reportId}, type: ${typeof reportId}`
    // );

    if (isWeb) {
      // Web - תמיד מהשרת
      return await this.getFullReportFromServer(reportId);
    } else if (isOnline) {
      // Native+Online - טעינה מהשרת + שמירה במכשיר
      try {
        const response = await this.getFullReportFromServer(reportId);

        return response;
      } catch (error) {
        // אם השרת נכשל, ננסה מהמכשיר
        console.warn(
          "[SyncService] Failed to load from server, trying device:",
          error,
        );
        return await this.getFullReportFromDevice(reportId);
      }
    } else {
      // Native+Offline - טעינה מהמכשיר
      return await this.getFullReportFromDevice(reportId);
    }
  }

  /**
   * טעינת תקלות של דוח (ללא הדוח עצמו)
   * שימוש: רענון תקלות בלבד
   * @param {string|number} reportId - ID או UUID של הדוח
   * @returns {Promise<Object>}
   */
  async loadIssues(reportId) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    console.log(
      `Loading issues - Platform: ${this.platform}, Online: ${isOnline}`,
    );

    if (isWeb) {
      // Web - תמיד מהשרת
      return await this.loadIssuesFromServer(reportId);
    } else {
      // Native+Offline - טעינה מהמכשיר
      return await this.loadIssuesFromDevice(reportId);
    }
  }

  /**
   * טעינת כל הדוחות - רק מידע כללי (ללא תקלות)
   * שימוש: רשימת דוחות, dashboard
   * @returns {Promise<Object>}
   */
  async loadReports() {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    console.log(
      `Loading reports list - Platform: ${this.platform}, Online: ${isOnline}`,
    );

    if (isWeb) {
      // Web: כל הדוחות נחשבים "מורדים"
      const response = await this.loadReportsFromServer();
      if (response.status && Array.isArray(response.data)) {
        response.data.forEach((r) => (r.is_downloaded = 1));
      }
      return response;
    }

    if (isOnline) {
      // Native + Online: רשימה מהשרת, מועשרת בדגל is_downloaded מקומי
      const response = await this.loadReportsFromServer();
      if (response.status && Array.isArray(response.data)) {
        await this.enrichReportsWithDownloadState(response.data);
      }
      return response;
    }

    // Native + Offline: רק דוחות מורדים
    return await this.loadReportsFromDevice();
  }

  /**
   * העשרת רשימת דוחות מהשרת בדגל is_downloaded לפי מצב מקומי (Native בלבד).
   * משמש את אייקון הענן ב-FolderView כדי לדעת אילו דוחות כבר הורדו למכשיר.
   */
  async enrichReportsWithDownloadState(reports) {
    try {
      await this.db.ensureInitialized();
      const localResult = await this.db.db.query(
        `SELECT uuid FROM reports WHERE is_downloaded = 1`,
      );
      const downloadedSet = new Set(
        (localResult.values || []).map((r) => r.uuid),
      );
      reports.forEach((r) => {
        r.is_downloaded = downloadedSet.has(r.uuid) ? 1 : 0;
      });
    } catch (error) {
      console.error(
        "[SyncService] Error enriching reports with download state:",
        error,
      );
      // במקרה כשל — לא חוסמים את הרשימה, פשוט לא מסמנים הורדה
      reports.forEach((r) => {
        if (r.is_downloaded === undefined) r.is_downloaded = 0;
      });
    }
  }

  // ====================================
  // Server Load Operations
  // ====================================

  /**
   * טעינת דוח מהשרת - מידע כללי בלבד
   */
  async loadReportFromServer(reportId) {
    const response = await fetchApi(`api/reports/${reportId}`, {
      method: "GET",
    });
    return response;
  }

  /**
   * טעינת דוח מלא מהשרת - עם כל החלקים
   */
  async getFullReportFromServer(reportId) {
    if (!reportId || reportId === "undefined") {
      console.warn(
        "[SyncService] getFullReportFromServer called with invalid reportId:",
        reportId,
      );
      return { status: false, message: "Invalid report ID" };
    }
    const response = await fetchApi(`api/reports/${reportId}/full`, {
      method: "GET",
    });
    return response;
  }

  /**
   * טעינת תקלות מהשרת
   */
  async loadIssuesFromServer(reportId) {
    if (!reportId || reportId === "undefined") {
      console.warn(
        "[SyncService] loadIssuesFromServer called with invalid reportId:",
        reportId,
      );
      return { status: false, data: [], message: "Invalid report ID" };
    }
    const response = await fetchApi(`api/reports/${reportId}/issues`, {
      method: "GET",
    });
    return response;
  }

  /**
   * טעינת כל הדוחות מהשרת
   */
  async loadReportsFromServer() {
    const response = await fetchApi("api/reports", {
      method: "GET",
    });
    return response;
  }

  /**
   * טעינת תקנים גלובליים - לוגיקה מרכזית
   * @returns {Promise<Object>}
   */
  async loadStandards() {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    // console.log(
    //   `[SyncService] Loading standards - Platform: ${this.platform}, Online: ${isOnline}`
    // );

    if (isWeb || isOnline) {
      // Web או Native+Online - טעינה מהשרת
      return await this.loadStandardsFromServer();
    } else {
      // Native+Offline - טעינה מהמכשיר
      return await this.loadStandardsFromDevice();
    }
  }

  /**
   * טעינת תקנים מהשרת
   */
  async loadStandardsFromServer() {
    try {
      const response = await fetchApi("api/standards", {
        method: "GET",
      });
      console.log(
        `[SyncService] ✅ Loaded ${
          response.data?.length || 0
        } standards from server`,
      );
      return response;
    } catch (error) {
      console.error(
        "[SyncService] ❌ Failed to load standards from server:",
        error,
      );
      return { status: false, data: [], message: error.message };
    }
  }

  /**
   * טעינת תקנים מהמכשיר
   */
  async loadStandardsFromDevice() {
    await this.db.ensureInitialized();

    try {
      // טעינת קטגוריות תקנים
      const categoriesResult = await this.db.db.query(
        "SELECT * FROM standard_categories WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name",
      );
      const categories = categoriesResult.values || [];

      // טעינת תקנים - standard_image עכשיו מכיל נתיב קובץ (לא base64) — בטוח לטעון
      const standardsResult = await this.db.db.query(
        `SELECT uuid, name, description, category_uuid, standard_image, is_active, created_at, updated_at
         FROM global_standards WHERE is_active = 1 AND deleted_at IS NULL ORDER BY name`,
      );
      const standards = standardsResult.values || [];

      // ארגון התקנים לפי קטגוריות (כמו בשרת)
      const standardsWithCategories = standards.map((standard) => {
        const category = categories.find(
          (c) => c.uuid === standard.category_uuid,
        );
        return {
          ...standard,
          category_name: category ? category.name : null,
          // standard_image כולל נתיב קובץ מקומי (אחרי migration v13)
        };
      });

      console.log(
        `[SyncService] ✅ Loaded ${standards.length} standards and ${categories.length} categories from device (without base64 images - load on demand)`,
      );

      return { status: true, data: standardsWithCategories };
    } catch (error) {
      console.error(
        "[SyncService] ❌ Failed to load standards from device:",
        error,
      );
      return { status: false, data: [], message: error.message };
    }
  }

  /**
   * טעינת תמונת תקן בודד לפי דרישה (למניעת OOM בטעינת כולם)
   * מחזיר base64 — אם הנתון שמור כקובץ, קורא מהקובץ
   * @param {string} standardUuid
   * @returns {Promise<string|null>} base64 image string, file path, or null
   */
  async getStandardImage(standardUuid) {
    await this.db.ensureInitialized();
    try {
      const result = await this.db.db.query(
        `SELECT standard_image FROM global_standards WHERE uuid = ? LIMIT 1`,
        [standardUuid],
      );
      const row = result.values?.[0];
      if (!row) return null;

      const imgPath = row.standard_image;
      if (!imgPath) return null;

      // קובץ מקומי — קרא כ-base64
      if (fileStorageService.isLocalFile(imgPath)) {
        return await fileStorageService.readAsBase64(imgPath);
      }

      // server URL או ערך אחר — החזר כמו שהוא
      return imgPath;
    } catch (error) {
      console.error("[SyncService] getStandardImage error:", error);
      return null;
    }
  }

  /**
   * טעינת קטגוריות גלובליות (אוטומטית מהשרת/מכשיר)
   */
  async loadCategories() {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    console.log(
      `[SyncService] Loading categories - Platform: ${this.platform}, Online: ${isOnline}`,
    );

    if (isWeb || isOnline) {
      // Web או Native+Online - טעינה מהשרת
      return await this.loadCategoriesFromServer();
    } else {
      // Native+Offline - טעינה מהמכשיר
      return await this.loadCategoriesFromDevice();
    }
  }

  /**
   * טעינת קטגוריות מהשרת
   */
  async loadCategoriesFromServer() {
    try {
      const response = await fetchApi("api/categories", {
        method: "GET",
      });
      console.log(
        `[SyncService] ✅ Loaded ${
          response.data?.length || 0
        } categories from server`,
      );
      return response;
    } catch (error) {
      console.error(
        "[SyncService] ❌ Failed to load categories from server:",
        error,
      );
      return { status: false, data: [], message: error.message };
    }
  }

  /**
   * טעינת קטגוריות מהמכשיר
   */
  async loadCategoriesFromDevice() {
    await this.db.ensureInitialized();

    try {
      const result = await this.db.db.query(
        "SELECT * FROM categories WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id ASC",
      );
      const categories = result.values || [];

      console.log(
        `[SyncService] ✅ Loaded ${categories.length} categories from device`,
      );
      return { status: true, data: categories };
    } catch (error) {
      console.error(
        "[SyncService] ❌ Failed to load categories from device:",
        error,
      );
      return { status: false, data: [], message: error.message };
    }
  }

  /**
   * טעינת אזורים גלובאליים (אוטומטית מהשרת/מכשיר)
   */
  async loadAreas() {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    console.log(
      `[SyncService] Loading areas - Platform: ${this.platform}, Online: ${isOnline}`,
    );

    if (isWeb || isOnline) {
      try {
        const response = await fetchApi("api/areas", { method: "GET" });
        console.log(
          `[SyncService] ✅ Loaded ${
            response.data?.length || 0
          } areas from server`,
        );
        return response;
      } catch (error) {
        console.error(
          "[SyncService] ❌ Failed to load areas from server:",
          error,
        );
        return { status: false, data: [], message: error.message };
      }
    } else {
      await this.db.ensureInitialized();
      try {
        const result = await this.db.db.query(
          "SELECT * FROM areas WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id ASC",
        );
        const areas = result.values || [];
        console.log(
          `[SyncService] ✅ Loaded ${areas.length} areas from device`,
        );
        return { status: true, data: areas };
      } catch (error) {
        console.error(
          "[SyncService] ❌ Failed to load areas from device:",
          error,
        );
        return { status: false, data: [], message: error.message };
      }
    }
  }

  // ====================================
  // Device Load Operations (SQLite)
  // ====================================

  /**
   * טעינת דוח מהמכשיר - מידע כללי בלבד
   * תומך בחיפוש לפי UUID (מומלץ) או ID מספרי
   */
  async loadReportFromDevice(reportId) {
    await this.db.ensureInitialized();

    try {
      // קבלת user_id מהאימות
      const authStore = useAuthStore();
      const userId = authStore.user?.id;

      if (!userId) {
        console.warn("[loadReportFromDevice] No user_id found");
        return {
          status: false,
          message: t('common.authRequired'),
        };
      }

      console.log(
        `[loadReportFromDevice] Searching for report: ${reportId} (user: ${userId})`,
      );

      await this.repairLegacyLocalReportOwnership(authStore);
      const reportScope = this.getLocalReportScope(authStore);
      const assignedScope = authStore.canViewAllReports
        ? ""
        : " OR uuid IN (SELECT report_uuid FROM issues WHERE assigned_user_id = ? AND deleted_at IS NULL)";
      const query = `SELECT * FROM reports WHERE uuid = ? AND (${reportScope.clause}${assignedScope}) LIMIT 1`;
      const params = authStore.canViewAllReports
        ? [reportId, reportScope.value]
        : [reportId, reportScope.value, userId];
      const result = await this.db.db.query(query, params);

      console.log(
        `[loadReportFromDevice] Query result:`,
        result.values?.length || 0,
        "rows",
      );

      if (result.values && result.values.length > 0) {
        return {
          status: true,
          data: result.values[0],
        };
      } else {
        return {
          status: false,
          message: t('report.notFoundOnDevice'),
        };
      }
    } catch (error) {
      console.error("Error loading report from device:", error);
      return {
        status: false,
        message: error.message,
      };
    }
  }

  /**
   * טעינת דוח מלא מהמכשיר - עם JOIN של כל החלקים
   * תומך בחיפוש לפי UUID (מומלץ) או ID מספרי
   */
  async getFullReportFromDevice(reportId) {
    await this.db.ensureInitialized();

    try {
      // קבלת user_id מהאימות
      const authStore = useAuthStore();
      const userId = authStore.user?.id;

      if (!userId) {
        console.warn("[getFullReportFromDevice] No user_id found");
        return {
          status: false,
          message: t('common.authRequired'),
        };
      }

      // console.log(
      //   `[getFullReportFromDevice] Searching for report: ${reportId} (user: ${userId})`
      // );

      await this.repairLegacyLocalReportOwnership(authStore);
      const reportScope = this.getLocalReportScope(authStore);
      const assignedScope = authStore.canViewAllReports
        ? ""
        : " OR uuid IN (SELECT report_uuid FROM issues WHERE assigned_user_id = ? AND deleted_at IS NULL)";
      const reportQuery = `SELECT * FROM reports WHERE uuid = ? AND (${reportScope.clause}${assignedScope}) LIMIT 1`;
      const reportParams = authStore.canViewAllReports
        ? [reportId, reportScope.value]
        : [reportId, reportScope.value, userId];
      const reportResult = await this.db.db.query(reportQuery, reportParams);

      console.log(
        `[getFullReportFromDevice] Query result:`,
        reportResult.values?.length || 0,
        "rows",
      );

      // בדיקה: אילו דוחות בכלל יש במכשיר?
      const allReportsCheck = await this.db.db.query(
        "SELECT uuid, title FROM reports WHERE deleted_at IS NULL LIMIT 5",
      );
      console.log(
        `[getFullReportFromDevice] Available reports in device:`,
        allReportsCheck.values?.map((r) => ({ uuid: r.uuid, title: r.title })),
      );

      if (!reportResult.values || reportResult.values.length === 0) {
        console.error(
          `[getFullReportFromDevice] ❌ Report NOT FOUND: ${reportId}`,
        );
        return {
          status: false,
          message: t('report.notFoundOnDevice'),
        };
      }

      console.log(
        `[getFullReportFromDevice] ✅ Report found:`,
        reportResult.values[0].uuid,
        reportResult.values[0].title,
      );

      const report = reportResult.values[0];

      // 2. טעינת תקלות עם כל החלקים (רק תקלות שלא נמחקו ושייכות לקטגוריות לא מחוקות)
      const issuesQuery = `
        SELECT 
          i.*,
          rc.name as category_name,
          rc.icon as category_icon
        FROM issues i
        INNER JOIN report_categories rc ON i.category_uuid = rc.uuid
        WHERE i.report_uuid = ? 
          AND i.deleted_at IS NULL 
          AND rc.deleted_at IS NULL
          ${authStore.canViewAllIssues ? "" : "AND i.assigned_user_id = ?"}
        ORDER BY i.display_order ASC, CAST(i.issue_number AS INTEGER) ASC, i.created_at ASC
      `;

      const issuesParams = authStore.canViewAllIssues
        ? [report.uuid]
        : [report.uuid, userId];
      const issuesResult = await this.db.db.query(issuesQuery, issuesParams);
      const issues = issuesResult.values || [];

      // 3. טעינת קטגוריות הדוח (לפי סדר הרשומות ב-DB)
      const categoriesQuery = `
        SELECT * FROM report_categories 
        WHERE report_uuid = ? AND deleted_at IS NULL
        ${
          authStore.canViewAllIssues
            ? ""
            : "AND uuid IN (SELECT category_uuid FROM issues WHERE report_uuid = ? AND assigned_user_id = ? AND deleted_at IS NULL)"
        }
        ORDER BY display_order ASC, id ASC
      `;
      const categoryParams = authStore.canViewAllIssues
        ? [report.uuid]
        : [report.uuid, report.uuid, userId];
      const categoriesResult = await this.db.db.query(
        categoriesQuery,
        categoryParams,
      );
      const reportCategories = categoriesResult.values || [];

      // 4. לכל תקלה - טען ליקויים, תקנים, תמונות
      for (const issue of issues) {
        // טעינת ליקויים (רק לא מחוקים)
        const defectsQuery = `SELECT * FROM defects WHERE issue_uuid = ? AND deleted_at IS NULL`;
        const defectsResult = await this.db.db.query(defectsQuery, [
          issue.uuid,
        ]);
        issue.defects = defectsResult.values || [];

        // טעינת תקנים - standard_image עכשיו מכיל נתיב קובץ (לא base64) — בטוח לטעון
        const standardsQuery = `SELECT uuid, issue_uuid, standard_uuid, standard_image, display_order,
                                        deleted_at, synced, created_at, updated_at
                                 FROM issue_standards WHERE issue_uuid = ? AND deleted_at IS NULL`;
        const standardsResult = await this.db.db.query(standardsQuery, [
          issue.uuid,
        ]);
        issue.standards = standardsResult.values || [];

        // טעינת תמונות - image_path עכשיו מכיל נתיב קובץ (לא base64) — בטוח לטעון
        // original_path לא נטען (legacy data)
        const imagesQuery = `SELECT uuid, issue_uuid, image_path, image_type, is_edited,
                                    display_order, deleted_at, synced, created_at, updated_at, description
                             FROM issue_images WHERE issue_uuid = ? AND deleted_at IS NULL
                             ORDER BY display_order`;
        const imagesResult = await this.db.db.query(imagesQuery, [issue.uuid]);
        issue.images = imagesResult.values || [];
        issue.images_count = issue.images.length;
      }

      return {
        status: true,
        data: {
          report,
          issues,
          reportCategories,
        },
      };
    } catch (error) {
      console.error("Error loading full report from device:", error);
      return {
        status: false,
        message: error.message,
      };
    }
  }

  /**
   * טעינת תקלות מהמכשיר
   * תומך בחיפוש לפי UUID (מומלץ) או ID מספרי
   */
  async loadIssuesFromDevice(reportId) {
    await this.db.ensureInitialized();

    try {
      // SQLite משתמש רק ב-UUID (אין עמודת id)
      const reportQuery = `SELECT uuid FROM reports WHERE uuid = ? LIMIT 1`;
      const reportResult = await this.db.db.query(reportQuery, [reportId]);

      if (!reportResult.values || reportResult.values.length === 0) {
        return {
          status: false,
          message: t('report.notFound'),
        };
      }

      const reportUuid = reportResult.values[0].uuid;

      // טעינת תקלות (רק תקלות שלא נמחקו ושקטגוריה שלהן לא נמחקה)
      const issuesQuery = `
        SELECT 
          i.*,
          rc.name as category_name,
          rc.icon as category_icon
        FROM issues i
        INNER JOIN report_categories rc ON i.category_uuid = rc.uuid
        WHERE i.report_uuid = ? AND i.deleted_at IS NULL AND rc.deleted_at IS NULL
        ORDER BY i.display_order ASC, CAST(i.issue_number AS INTEGER) ASC, i.created_at ASC
      `;

      const issuesResult = await this.db.db.query(issuesQuery, [reportUuid]);
      const issues = issuesResult.values || [];

      // טעינת חלקים לכל תקלה
      for (const issue of issues) {
        // קבלת ליקויים (רק לא מחוקים)
        const defectsResult = await this.db.db.query(
          `SELECT * FROM defects WHERE issue_uuid = ? AND deleted_at IS NULL`,
          [issue.uuid],
        );
        issue.defects = defectsResult.values || [];

        const standardsResult = await this.db.db.query(
          // ללא standard_image (באסב64) - מונע OOM כשטוענים כל התקלות בבת אחת
          `SELECT uuid, issue_uuid, standard_uuid, display_order,
                  deleted_at, synced, created_at, updated_at
           FROM issue_standards WHERE issue_uuid = ? AND deleted_at IS NULL`,
          [issue.uuid],
        );
        issue.standards = standardsResult.values || [];

        // קבלת תמונות (רק לא מחוקות) - ללא original_path (באסב64) - מונע OOM
        const imagesResult = await this.db.db.query(
          `SELECT uuid, issue_uuid, image_path, image_type, is_edited,
                  display_order, deleted_at, synced, created_at, updated_at, description
           FROM issue_images WHERE issue_uuid = ? AND deleted_at IS NULL
           ORDER BY display_order`,
          [issue.uuid],
        );
        issue.images = imagesResult.values || [];
        issue.images_count = issue.images.length;
      }

      return {
        status: true,
        data: issues,
      };
    } catch (error) {
      console.error("Error loading issues from device:", error);
      return {
        status: false,
        message: error.message,
      };
    }
  }

  /**
   * טעינת תמונות ותקנים מלאים (כולל base64) לתקלה בודדת בעת עריכה
   * נפרד מ-loadIssuesFromDevice כדי להימנע OOM בטעינת כל התקלות
   */
  async getIssueImagesForEdit(issueUuid) {
    await this.db.ensureInitialized();
    try {
      // ⚡ SELECT עמודות ספציפיות - original_path נטען רק כשצריך (אופליין)
      // סינון: רק תמונות שלא נמחקו (deleted_at IS NULL)
      const imagesResult = await this.db.db.query(
        `SELECT uuid, id, issue_uuid, image_path, original_path,
                image_type, is_edited, description, display_order,
                deleted_at, synced, created_at, updated_at
         FROM issue_images WHERE issue_uuid = ? AND deleted_at IS NULL ORDER BY display_order`,
        [issueUuid],
      );
      const standardsResult = await this.db.db.query(
        `SELECT * FROM issue_standards WHERE issue_uuid = ? AND deleted_at IS NULL`,
        [issueUuid],
      );
      return {
        status: true,
        images: imagesResult.values || [],
        standards: standardsResult.values || [],
      };
    } catch (error) {
      console.error("[SyncService] getIssueImagesForEdit error:", error);
      return { status: false, error: error.message };
    }
  }

  /**
   * טעינת כל הדוחות מהמכשיר
   */
  async loadReportsFromDevice() {
    await this.db.ensureInitialized();

    try {
      // קבלת user_id מהאימות
      const authStore = useAuthStore();
      const userId = authStore.user?.id;

      if (!userId) {
        console.warn("[loadReportsFromDevice] No user_id found");
        return {
          status: true,
          data: [],
        };
      }

      await this.repairLegacyLocalReportOwnership(authStore);
      const reportScope = this.getLocalReportScope(authStore);
      const assignedScope = authStore.canViewAllReports
        ? ""
        : " OR uuid IN (SELECT report_uuid FROM issues WHERE assigned_user_id = ? AND deleted_at IS NULL)";
      const query = `
        SELECT * FROM reports 
        WHERE deleted_at IS NULL 
        AND (${reportScope.clause}${assignedScope})
        AND is_downloaded = 1
        ORDER BY created_at DESC
      `;

      const reportParams = authStore.canViewAllReports
        ? [reportScope.value]
        : [reportScope.value, userId];
      const result = await this.db.db.query(query, reportParams);

      return {
        status: true,
        data: result.values || [],
      };
    } catch (error) {
      console.error("Error loading reports from device:", error);
      return {
        status: false,
        message: error.message,
      };
    }
  }

  // ====================================
  // פונקציות יומן עבודה - Device Operations (SQLite)
  // ====================================

  /**
   * שמירת יומן עבודה - לוגיקה מרכזית (Web→שרת, Native→שרת+מכשיר, Offline→מכשיר)
   */
  async saveWorkLog(workLogData) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    const authStore = useAuthStore();
    if (!workLogData.user_id && authStore.user?.id) {
      workLogData.user_id = authStore.user.id;
    }

    if (isWeb) {
      return await this._saveWorkLogToServer(workLogData);
    } else {
      if (isOnline) {
        try {
          const serverResult = await this._saveWorkLogToServer(workLogData);
          if (serverResult.status) {
            // עדכן uuid מהשרת אם הוחזר
            const uuid = serverResult.data?.uuid || workLogData.uuid;
            await this._saveWorkLogToDevice({ ...workLogData, uuid }, true);
          }
          return serverResult;
        } catch (error) {
          console.error(
            "[WorkLog] Server save failed, saving to device only:",
            error,
          );
          await this._saveWorkLogToDevice(workLogData, false);
          return {
            status: true,
            data: workLogData,
            message: t('sync.savedPendingSync'),
            synced: false,
          };
        }
      } else {
        await this._saveWorkLogToDevice(workLogData, false);
        return {
          status: true,
          data: { uuid: workLogData.uuid, work_log: workLogData },
          message: t('sync.savedPendingSync'),
          synced: false,
        };
      }
    }
  }

  /**
   * עדכון יומן עבודה - לוגיקה מרכזית
   */
  async updateWorkLog(uuid, workLogData) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    if (isWeb) {
      return await this._updateWorkLogOnServer(uuid, workLogData);
    } else {
      if (isOnline) {
        try {
          const serverResult = await this._updateWorkLogOnServer(
            uuid,
            workLogData,
          );
          await this._updateWorkLogOnDevice(uuid, workLogData);
          return serverResult;
        } catch (error) {
          console.error(
            "[WorkLog] Server update failed, updating device only:",
            error,
          );
          await this._updateWorkLogOnDevice(uuid, workLogData);
          return {
            status: true,
            data: workLogData,
            message: t('sync.updatedPendingSync'),
            synced: false,
          };
        }
      } else {
        await this._updateWorkLogOnDevice(uuid, workLogData);
        return {
          status: true,
          data: workLogData,
          message: t('sync.updatedPendingSync'),
          synced: false,
        };
      }
    }
  }

  /**
   * טעינת רשימת יומני עבודה - לוגיקה מרכזית
   */
  async loadWorkLogs() {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    if (isWeb || isOnline) {
      return await this._loadWorkLogsFromServer();
    } else {
      return await this._loadWorkLogsFromDevice();
    }
  }

  /**
   * טעינת יומן עבודה מלא (כולל workers + notes) - לוגיקה מרכזית
   */
  async loadFullWorkLog(uuid) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    if (isWeb || isOnline) {
      return await this._loadFullWorkLogFromServer(uuid);
    } else {
      return await this._loadFullWorkLogFromDevice(uuid);
    }
  }

  /**
   * שמירת יומן עבודה לשרת
   */
  async _saveWorkLogToServer(data) {
    return await fetchApi("api/work-logs", { method: "POST", data });
  }

  /**
   * עדכון יומן עבודה בשרת
   */
  async _updateWorkLogOnServer(uuid, data) {
    return await fetchApi(`api/work-logs/${uuid}`, { method: "PUT", data });
  }

  /**
   * טעינת רשימת יומני עבודה מהשרת
   */
  async _loadWorkLogsFromServer() {
    return await fetchApi("api/work-logs");
  }

  /**
   * טעינת יומן עבודה מלא מהשרת
   */
  async _loadFullWorkLogFromServer(uuid) {
    return await fetchApi(`api/work-logs/${uuid}/full`);
  }

  /**
   * שמירת יומן עבודה ב-SQLite
   */
  async _saveWorkLogToDevice(data, synced = false) {
    await this.db.ensureInitialized();
    const timestamp = this.db.getCurrentTimestamp();

    // בדיקה אם כבר קיים
    const existing = await this.db.db.query(
      "SELECT uuid FROM work_logs WHERE uuid = ?",
      [data.uuid],
    );

    if (existing.values && existing.values.length > 0) {
      return await this._updateWorkLogOnDevice(data.uuid, data);
    }

    await this.db.safeRun(
      `INSERT INTO work_logs (
        uuid, user_id, organization_id, project_name, file_name, log_date,
        serial_number, address, weather, work_hours, project_manager, site_manager,
        additional_roles, author_name, receiver_signature, equipment_materials, status, folder_uuid,
        synced, created_at, updated_at, deleted_at
      ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        data.uuid,
        data.user_id || null,
        data.organization_id || null,
        data.project_name || null,
        data.file_name || null,
        data.log_date || null,
        data.serial_number || null,
        data.address || null,
        data.weather || null,
        data.work_hours || null,
        data.project_manager || null,
        data.site_manager || null,
        data.additional_roles || null,
        data.author_name || null,
        data.receiver_signature || null,
        data.equipment_materials || null,
        data.status || "draft",
        data.folder_uuid || null,
        synced ? 1 : 0,
        timestamp,
        timestamp,
        null,
      ],
    );

    // שמירת workers
    if (Array.isArray(data.workers)) {
      await this.db.safeRun(
        "DELETE FROM work_log_workers WHERE work_log_uuid = ?",
        [data.uuid],
      );
      for (const [i, w] of data.workers.entries()) {
        await this.db.safeRun(
          `INSERT INTO work_log_workers (work_log_uuid, contractor_name, workers_count, work_location, work_description, sort_order, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
          [
            data.uuid,
            w.contractor_name || null,
            w.workers_count || null,
            w.work_location || null,
            w.work_description || null,
            i,
            timestamp,
            timestamp,
          ],
        );
      }
    }

    // שמירת notes
    if (Array.isArray(data.notes)) {
      await this.db.safeRun(
        "DELETE FROM work_log_notes WHERE work_log_uuid = ?",
        [data.uuid],
      );
      for (const [i, n] of data.notes.entries()) {
        await this.db.safeRun(
          `INSERT INTO work_log_notes (work_log_uuid, note_type, description, image_path, sort_order, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?)`,
          [
            data.uuid,
            n.note_type || null,
            n.description || null,
            n.image_path || null,
            i,
            timestamp,
            timestamp,
          ],
        );
      }
    }

    return { status: true, data: { ...data, synced } };
  }

  /**
   * עדכון יומן עבודה ב-SQLite
   */
  async _updateWorkLogOnDevice(uuid, data) {
    await this.db.ensureInitialized();
    const timestamp = this.db.getCurrentTimestamp();

    // עדכון חלקי - רק שדות שמועברים ב-data (מניעת NULL על שדות חסרים)
    const fieldMap = {
      project_name: "project_name",
      file_name: "file_name",
      log_date: "log_date",
      serial_number: "serial_number",
      address: "address",
      weather: "weather",
      work_hours: "work_hours",
      project_manager: "project_manager",
      site_manager: "site_manager",
      additional_roles: "additional_roles",
      author_name: "author_name",
      receiver_signature: "receiver_signature",
      equipment_materials: "equipment_materials",
      status: "status",
      folder_uuid: "folder_uuid",
    };

    const setClauses = ["synced = 0", "updated_at = ?"];
    const values = [timestamp];

    for (const [key, col] of Object.entries(fieldMap)) {
      if (Object.prototype.hasOwnProperty.call(data, key)) {
        setClauses.push(`${col} = ?`);
        values.push(data[key] !== undefined ? data[key] : null);
      }
    }

    values.push(uuid);

    await this.db.safeRun(
      `UPDATE work_logs SET ${setClauses.join(", ")} WHERE uuid = ?`,
      values,
    );

    // עדכון workers
    if (Array.isArray(data.workers)) {
      await this.db.safeRun(
        "DELETE FROM work_log_workers WHERE work_log_uuid = ?",
        [uuid],
      );
      for (const [i, w] of data.workers.entries()) {
        await this.db.safeRun(
          `INSERT INTO work_log_workers (work_log_uuid, contractor_name, workers_count, work_location, work_description, sort_order, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
          [
            uuid,
            w.contractor_name || null,
            w.workers_count || null,
            w.work_location || null,
            w.work_description || null,
            i,
            timestamp,
            timestamp,
          ],
        );
      }
    }

    // עדכון notes
    if (Array.isArray(data.notes)) {
      await this.db.safeRun(
        "DELETE FROM work_log_notes WHERE work_log_uuid = ?",
        [uuid],
      );
      for (const [i, n] of data.notes.entries()) {
        await this.db.safeRun(
          `INSERT INTO work_log_notes (work_log_uuid, note_type, description, image_path, sort_order, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?)`,
          [
            uuid,
            n.note_type || null,
            n.description || null,
            n.image_path || null,
            i,
            timestamp,
            timestamp,
          ],
        );
      }
    }

    return { status: true, data: { ...data, synced: false } };
  }

  /**
   * טעינת רשימת יומני עבודה מ-SQLite
   */
  async _loadWorkLogsFromDevice() {
    await this.db.ensureInitialized();
    const authStore = useAuthStore();
    const userId = authStore.user?.id;

    if (!userId) {
      return { status: true, data: [] };
    }

    const result = await this.db.db.query(
      "SELECT * FROM work_logs WHERE deleted_at IS NULL AND user_id = ? ORDER BY created_at DESC",
      [userId],
    );

    return { status: true, data: result.values || [] };
  }

  /**
   * טעינת יומן עבודה מלא מ-SQLite (כולל workers + notes)
   */
  async _loadFullWorkLogFromDevice(uuid) {
    await this.db.ensureInitialized();

    const logResult = await this.db.db.query(
      "SELECT * FROM work_logs WHERE uuid = ?",
      [uuid],
    );

    if (!logResult.values || logResult.values.length === 0) {
      return { status: false, message: t('workLog.notFound') };
    }

    const workLog = logResult.values[0];

    const workersResult = await this.db.db.query(
      "SELECT * FROM work_log_workers WHERE work_log_uuid = ? ORDER BY sort_order ASC",
      [uuid],
    );

    const notesResult = await this.db.db.query(
      "SELECT * FROM work_log_notes WHERE work_log_uuid = ? ORDER BY sort_order ASC",
      [uuid],
    );

    return {
      status: true,
      data: {
        work_log: workLog,
        workers: workersResult.values || [],
        notes: notesResult.values || [],
      },
    };
  }

  // ====================================
  // שכפול יומן עבודה - Duplicate Work Log
  // ====================================

  /**
   * שכפול יומן עבודה - לוגיקה מרכזית
   * Web → שרת בלבד
   * Native + Online → שרת + מכשיר
   * Native + Offline → מכשיר בלבד עם synced=0
   */
  async duplicateWorkLog(uuid, newTitle = null) {
    const isWeb = this.platform === "web";
    const isOnline = await this.isConnectedToNetwork();

    console.log(
      `📋 Duplicating work log ${uuid} - Platform: ${this.platform}, Online: ${isOnline}`,
    );

    if (isWeb) {
      return await this._duplicateWorkLogOnServer(uuid, newTitle);
    } else {
      if (isOnline) {
        try {
          const serverResult = await this._duplicateWorkLogOnServer(
            uuid,
            newTitle,
          );
          if (serverResult.status) {
            await this._syncDuplicatedWorkLogToDevice(serverResult.data.uuid);
          }
          return serverResult;
        } catch (error) {
          console.error(
            "Error duplicating work log on server, falling back to device:",
            error,
          );
          return await this._duplicateWorkLogOnDevice(uuid, newTitle);
        }
      } else {
        return await this._duplicateWorkLogOnDevice(uuid, newTitle);
      }
    }
  }

  /**
   * שכפול יומן עבודה בשרת
   */
  async _duplicateWorkLogOnServer(uuid, newTitle = null) {
    return await fetchApi(`api/work-logs/${uuid}/duplicate`, {
      method: "POST",
      data: newTitle ? { new_title: newTitle } : {},
    });
  }

  /**
   * משיכת יומן עבודה משוכפל מהשרת ושמירה מקומית
   */
  async _syncDuplicatedWorkLogToDevice(uuid) {
    try {
      const response = await fetchApi(`api/work-logs/${uuid}/full`);
      if (!response.status) {
        console.error("Failed to load duplicated work log from server");
        return;
      }
      const { work_log, workers, notes } = response.data;
      await this._saveWorkLogToDevice(
        { ...work_log, workers: workers || [], notes: notes || [] },
        true,
      );
      console.log(`✅ Duplicated work log synced to device: ${uuid}`);
    } catch (error) {
      console.error("Error syncing duplicated work log to device:", error);
    }
  }

  /**
   * שכפול יומן עבודה מקומי (אופליין) עם synced=0
   */
  async _duplicateWorkLogOnDevice(uuid, newTitle = null) {
    await this.db.ensureInitialized();
    const authStore = useAuthStore();
    const timestamp = this.db.getCurrentTimestamp();

    try {
      // 1. טעינת יומן המקור
      const logResult = await this.db.db.query(
        "SELECT * FROM work_logs WHERE uuid = ? AND deleted_at IS NULL",
        [uuid],
      );

      if (!logResult.values || logResult.values.length === 0) {
        return { status: false, message: t('workLog.notFound') };
      }

      const original = logResult.values[0];
      const newUuid = this.db.generateUUID();
      const title = newTitle || `${original.project_name || t('common.log')} - ${t('common.copySuffix')}`;

      // 2. יצירת יומן חדש עם synced=0
      await this.db.safeRun(
        `INSERT INTO work_logs (
          uuid, user_id, organization_id, project_name, file_name, log_date,
          serial_number, address, weather, work_hours, project_manager, site_manager,
          additional_roles, author_name, receiver_signature, equipment_materials, status, folder_uuid,
          synced, created_at, updated_at, deleted_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, NULL)`,
        [
          newUuid,
          original.user_id,
          original.organization_id,
          title,
          original.file_name ? original.file_name + "_copy" : null,
          original.log_date,
          original.serial_number,
          original.address,
          original.weather,
          original.work_hours,
          original.project_manager,
          original.site_manager,
          original.additional_roles,
          original.author_name,
          null, // receiver_signature לא מועתק
          original.equipment_materials,
          "draft",
          original.folder_uuid,
          timestamp,
          timestamp,
        ],
      );

      // 3. שכפול workers
      const workersResult = await this.db.db.query(
        "SELECT * FROM work_log_workers WHERE work_log_uuid = ? ORDER BY sort_order ASC",
        [uuid],
      );
      for (const w of workersResult.values || []) {
        await this.db.safeRun(
          `INSERT INTO work_log_workers (work_log_uuid, contractor_name, workers_count, work_location, work_description, sort_order, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
          [
            newUuid,
            w.contractor_name,
            w.workers_count,
            w.work_location,
            w.work_description,
            w.sort_order,
            timestamp,
            timestamp,
          ],
        );
      }

      // 4. שכפול notes
      const notesResult = await this.db.db.query(
        "SELECT * FROM work_log_notes WHERE work_log_uuid = ? ORDER BY sort_order ASC",
        [uuid],
      );
      for (const n of notesResult.values || []) {
        await this.db.safeRun(
          `INSERT INTO work_log_notes (work_log_uuid, note_type, description, image_path, sort_order, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?)`,
          [
            newUuid,
            n.note_type,
            n.description,
            n.image_path,
            n.sort_order,
            timestamp,
            timestamp,
          ],
        );
      }

      console.log(`✅ Work log duplicated on device: ${newUuid}`);

      return {
        status: true,
        data: { uuid: newUuid, project_name: title },
        message: t('workLog.duplicatedOffline'),
        synced: false,
      };
    } catch (error) {
      console.error("Error duplicating work log on device:", error);
      return {
        status: false,
        message: t('workLog.duplicateError') + ': ' + error.message,
      };
    }
  }
}

// יצירת instance יחיד
const syncService = new SyncService();

export default syncService;
