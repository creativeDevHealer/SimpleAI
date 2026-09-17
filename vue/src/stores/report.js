import { t } from '@/plugins/i18n'
// stores/report.js
import { defineStore } from "pinia";
import { fetchApi } from "@/plugins/axios";
import syncService from "@/services/SyncService";
import databaseService from "@/services/DatabaseService";
import networkService from "@/services/NetworkService";
import { Capacitor } from "@capacitor/core";
import { useAuthStore } from "./auth";

export const useReportStore = defineStore("report", {
  state: () => ({
    currentReport: null,
    reports: [],
    issues: [],
    categories: [],
    reportCategories: [], // קטגוריות של הדוח הנוכחי בסדר נכון
    categoriesCount: 0,
    reportsGenerated: parseInt(localStorage.getItem("reportsGenerated") || "0"),
    isLoading: false,
    error: null,
    isOnline: true,
    platform: Capacitor.getPlatform(),
    lastFolderId: null, // שמירת התיקייה האחרונה
    currentCategory: null, // הקטגוריה הנוכחית להוספת תקלה
  }),

  getters: {
    getIssueById: (state) => (id) => {
      return state.issues.find((issue) => issue.id === id);
    },

    issuesCount: (state) => state.issues.length,

    hasIssues: (state) => state.issues.length > 0,

    reportsCount: (state) => state.reportsGenerated,
  },

  actions: {
    // שמירת קטגוריה נוכחית
    setCurrentCategory(category) {
      this.currentCategory = category;
    },

    // ניקוי קטגוריה נוכחית
    clearCurrentCategory() {
      this.currentCategory = null;
    },
    // אתחול Store
    async initialize() {
      try {
        // 1. DB קודם - לפני כל שאר השירותים
        if (this.platform !== "web") {
          await databaseService.initialize();
        }

        // 2. רשת ו-Sync אחרי שה-DB מוכן
        await networkService.initialize();
        await syncService.initialize();

        this.isOnline = networkService.isConnected();

        // האזנה לשינויים ברשת
        networkService.addListener((isOnline) => {
          this.isOnline = isOnline;
          if (isOnline) {
            // כאשר חוזרים online - מסנכרנים
            this.syncPendingChanges();
          }
        });

        // 3. טעינת קטגוריות (online = מהשרת, offline = מה-DB)
        await this.loadCategories();
      } catch (error) {
        console.error("Error initializing report store:", error);
      }
    },

    // טעינת קטגוריות - תומך גם באופליין דרך SyncService
    async loadCategories() {
      try {
        const response = await syncService.loadCategories();
        if (response.status) {
          this.categories = response.data;
        }
      } catch (error) {
        console.error("Error loading categories:", error);
      }
    },

    // יצירת דוח חדש - עם לוגיקת סנכרון חכמה
    async createReport(reportData) {
      this.isLoading = true;
      this.error = null;

      try {
        // הוספת user_id מה-authStore
        const authStore = useAuthStore();
        if (authStore.user?.id) {
          reportData.user_id = authStore.user.id;
        }

        // יצירת UUID אם אין
        if (!reportData.uuid) {
          reportData.uuid = databaseService.generateUUID();
        }

        console.log("📝 Creating report with user_id:", reportData.user_id);

        // שמירה דרך SyncService (יטפל באסטרטגיה הנכונה)
        const response = await syncService.saveReport(reportData);

        if (response.status) {
          // שמירת הדוח הנוכחי
          this.currentReport = response.data;

          // הוספה לרשימת הדוחות
          this.reports.push(response.data);

          return response;
        } else {
          throw new Error(response.message || "Failed to create report");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error creating report:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // עדכון דוח - עם לוגיקת סנכרון חכמה
    async updateReport(reportId, reportData) {
      this.isLoading = true;
      this.error = null;

      try {
        const response = await syncService.updateReport(reportId, reportData);

        if (response.status) {
          // עדכון הדוח הנוכחי
          if (
            this.currentReport &&
            (this.currentReport.id === reportId ||
              this.currentReport.uuid === reportId ||
              this.currentReport.uuid === reportData.uuid)
          ) {
            this.currentReport = { ...this.currentReport, ...response.data };
          }

          // עדכון ברשימת הדוחות
          const index = this.reports.findIndex(
            (r) => r.id === reportId || r.uuid === reportData.uuid,
          );
          if (index !== -1) {
            this.reports[index] = response.data;
          }

          return response;
        } else {
          throw new Error(response.message || "Failed to update report");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error updating report:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // עדכון סטטוס הדוח בלבד (partial update - לא דורס שאר השדות)
    // שימוש: סימון שהדוח הופק (status = 'completed')
    async updateReportStatus(reportUuid, status) {
      try {
        const response = await syncService.updateReportStatus(
          reportUuid,
          status,
        );

        // עדכון ה-Store המקומי
        if (this.currentReport && this.currentReport.uuid === reportUuid) {
          this.currentReport = { ...this.currentReport, status };
        }
        const index = this.reports.findIndex((r) => r.uuid === reportUuid);
        if (index !== -1) {
          this.reports[index] = { ...this.reports[index], status };
        }

        return response;
      } catch (error) {
        console.error("Error updating report status:", error);
        throw error;
      }
    },

    // טעינת דוח נוכחי - רק מידע כללי (ללא תקלות)
    // שימוש: עריכת מידע כללי, רשימות
    async loadReport(reportId) {
      this.isLoading = true;
      this.error = null;

      try {
        const response = await syncService.loadReport(reportId);
        if (response.status) {
          this.currentReport = response.data;
          return response.data;
        } else {
          throw new Error(response.message || "Failed to load report");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error loading report:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // טעינת דוח מלא - עם כל התקלות והחלקים
    // שימוש: דף ניהול דוח, תצוגה מקדימה, PDF
    async getFullReport(reportId) {
      // מניעת קריאות עם reportId לא תקין
      if (!reportId || reportId === "undefined") {
        console.warn(
          "[ReportStore] getFullReport called with invalid reportId:",
          reportId,
        );
        return { status: false, message: "Invalid report ID" };
      }

      this.isLoading = true;
      this.error = null;

      try {
        const response = await syncService.getFullReport(reportId);
        if (response.status) {
          this.currentReport = response.data.report;
          this.issues = response.data.issues || [];
          this.reportCategories = response.data.reportCategories || [];
          this.renumberIssues();
          return response.data;
        } else {
          throw new Error(response.message || "Failed to load full report");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error loading full report:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // טעינת תקלות של דוח - בלי הדוח עצמו
    // שימוש: רענון תקלות בלבד
    async loadIssues(reportId) {
      // מניעת קריאות עם reportId לא תקין
      if (!reportId || reportId === "undefined") {
        console.warn(
          "[ReportStore] loadIssues called with invalid reportId:",
          reportId,
        );
        return { status: false, message: "Invalid report ID" };
      }

      this.isLoading = true;
      this.error = null;

      try {
        const response = await syncService.loadIssues(reportId);
        if (response.status) {
          this.issues = response.data;
          this.renumberIssues();
          return response.data;
        } else {
          throw new Error(response.message || "Failed to load issues");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error loading issues:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // טעינת כל הדוחות - רק מידע כללי (ללא תקלות)
    // שימוש: רשימת דוחות, dashboard
    async loadReports() {
      this.isLoading = true;
      this.error = null;

      try {
        const response = await syncService.loadReports();
        if (response.status) {
          this.reports = Array.isArray(response.data) ? response.data : [];
          return this.reports;
        } else {
          throw new Error(response.message || "Failed to load reports");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error loading reports:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // הוספת תקלה - עם לוגיקת סנכרון חכמה
    async addIssue(issueData) {
      this.isLoading = true;
      this.error = null;

      try {
        // יצירת UUID אם אין
        if (!issueData.uuid) {
          issueData.uuid = databaseService.generateUUID();
        }

        // שמירה דרך SyncService (יטפל באסטרטגיה הנכונה)
        const response = await syncService.saveIssue(issueData);

        if (response.status) {
          this.issues.push(response.data);
          this.renumberIssues();
          return response;
        } else {
          throw new Error(response.message || "Failed to add issue");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error adding issue:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // עדכון תקלה - עם לוגיקת סנכרון חכמה
    async updateIssue(issueId, issueData) {
      this.isLoading = true;
      this.error = null;

      try {
        const response = await syncService.updateIssue(issueId, issueData);

        if (response.status) {
          const index = this.issues.findIndex(
            (i) => i.id === issueId || i.uuid === issueData.uuid,
          );
          if (index !== -1) {
            // שמירת category_name הקיים אם השרת לא מחזיר אותו
            const existingIssue = this.issues[index];
            const updatedIssue = {
              ...existingIssue, // שמירת כל השדות הקיימים
              ...response.data, // עדכון עם נתונים חדשים מהשרת
              // וידוא ש-category_name נשאר אם הוא לא הוחזר מהשרת
              category_name:
                response.data.category_name || existingIssue.category_name,
              category_icon:
                response.data.category_icon || existingIssue.category_icon,
            };
            this.issues[index] = updatedIssue;
          }
          this.renumberIssues();
          return response;
        } else {
          throw new Error(response.message || "Failed to update issue");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error updating issue:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // מחיקת תקלה - עם לוגיקת סנכרון חכמה
    async deleteIssue(issueId, issueUuid) {
      this.isLoading = true;
      this.error = null;

      try {
        const response = await syncService.deleteIssue(issueId, issueUuid);

        if (response.status) {
          const index = this.issues.findIndex(
            (i) => i.id === issueId || i.uuid === issueUuid,
          );
          if (index !== -1) {
            this.issues.splice(index, 1);
          }
          this.renumberIssues();
          return true;
        } else {
          throw new Error(response.message || "Failed to delete issue");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error deleting issue:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // מחיקת דוח - עם לוגיקת סנכרון חכמה
    async deleteReport(reportId, reportUuid) {
      this.isLoading = true;
      this.error = null;

      try {
        // אם לא קיבלנו UUID, ננסה למצוא אותו מרשימת הדוחות
        if (!reportUuid) {
          const report = this.reports.find(
            (r) => r.id === reportId || r.uuid === reportId,
          );
          reportUuid = report?.uuid;
        }

        const response = await syncService.deleteReport(reportId, reportUuid);

        if (response.status) {
          // הסרה מרשימת הדוחות
          const index = this.reports.findIndex(
            (r) =>
              r.id === reportId || r.uuid === reportId || r.uuid === reportUuid,
          );
          if (index !== -1) {
            this.reports.splice(index, 1);
          }

          // ניקוי דוח נוכחי אם זה הוא שנמחק
          if (
            this.currentReport &&
            (this.currentReport.id === reportId ||
              this.currentReport.uuid === reportUuid)
          ) {
            this.currentReport = null;
          }

          return response;
        } else {
          throw new Error(response.message || "Failed to delete report");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error deleting report:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // שכפול דוח - עם לוגיקת סנכרון חכמה
    async duplicateReport(reportUuid, newTitle = null, onProgress = null) {
      this.isLoading = true;
      this.error = null;

      try {
        const response = await syncService.duplicateReport(
          reportUuid,
          newTitle,
          onProgress,
        );

        if (response.status) {
          // רענון רשימת הדוחות לכלול את הדוח החדש
          await this.loadReports();
          return response;
        } else {
          throw new Error(response.message || "Failed to duplicate report");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error duplicating report:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // הורדת דוח בודד למכשיר (On-Demand Download) - אייקון ענן
    async downloadReport(reportUuid, onProgress = null) {
      try {
        const result = await syncService.downloadReportToDevice(
          reportUuid,
          onProgress,
        );

        if (result.success) {
          // סימון מקומי ברשימת הדוחות שהדוח מורד
          const report = this.reports.find((r) => r.uuid === reportUuid);
          if (report) {
            report.is_downloaded = 1;
          }
        }

        return result;
      } catch (error) {
        console.error("Error downloading report:", error);
        return { success: false, issuesCount: 0, error: error.message };
      }
    },

    // מחיקת כל הדוחות מהמכשיר (ניקוי מלא של ה-SQLite המקומי)
    async clearAllLocalReports() {
      try {
        await syncService.clearAllLocalReports();
        // סימון כל הדוחות ברשימה כלא-מורדים (יורדו מחדש לפי דרישה)
        this.reports.forEach((r) => {
          r.is_downloaded = 0;
        });
        // רענון הרשימה מהמקור (שרת/מקומי)
        await this.loadReports();
        return { success: true };
      } catch (error) {
        console.error("Error clearing all local reports:", error);
        return { success: false, error: error.message };
      }
    },

    // סנכרון שינויים ממתינים
    // עכשיו מתבצע אוטומטית דרך Delta Sync (syncAll)
    async syncPendingChanges() {
      try {
        if (this.platform !== "web" && this.isOnline) {
          console.log(
            "Network online - Delta Sync will handle synchronization",
          );
          // רענון תקלות מהמכשיר/שרת - רק אם יש דוח נוכחי עם ID תקין
          if (this.currentReport && this.currentReport.id) {
            await this.loadIssues(this.currentReport.id);
          }
        }
      } catch (error) {
        console.error("Error syncing pending changes:", error);
      }
    },

    // קבלת מספר תקלות שממתינות לסנכרון
    async getPendingSyncCount() {
      try {
        return await syncService.getPendingIssuesCount();
      } catch (error) {
        console.error("Error getting pending sync count:", error);
        return 0;
      }
    },

    // עדכון נתיבי תמונות בתקלה לאחר העלאה ברקע
    // נקרא מ-SyncService לאחר שהתמונות הועלו לשרת
    patchIssueImages(issueUuid, imagePathMap) {
      const issue = this.issues.find((i) => i.uuid === issueUuid);
      if (!issue?.images) return;
      issue.images.forEach((img) => {
        if (imagePathMap[img.uuid]) {
          img.image_path = imagePathMap[img.uuid];
        }
      });
    },

    // מספור מחדש של תקלות
    renumberIssues() {
      // בניית סדר קטגוריות לפי reportCategories (created_at ASC) - כמו ReportManagement
      // אם אין reportCategories, נשתמש בסדר ההופעה הראשון בתקלות
      const categoryOrderMap = new Map(); // categoryName -> order index

      if (this.reportCategories && this.reportCategories.length > 0) {
        // קיבוץ לפי שם (כמו ב-ReportManagement), מספור רציף רק לקטגוריות עם תקלות
        const categoryNames = [];
        this.reportCategories.forEach((cat) => {
          if (!categoryNames.includes(cat.name)) {
            categoryNames.push(cat.name);
          }
        });

        // קיבוץ שמות קטגוריות שיש להן תקלות פעילות
        const categoriesWithIssues = new Set(
          this.issues.map((i) => i.category_name || "no-category"),
        );

        let orderCounter = 0;
        categoryNames.forEach((name) => {
          if (categoriesWithIssues.has(name)) {
            orderCounter++;
            categoryOrderMap.set(name, orderCounter);
          }
        });

        // קטגוריות שאין להן רשומה ב-reportCategories (נדיר) - בסוף
        categoriesWithIssues.forEach((name) => {
          if (!categoryOrderMap.has(name)) {
            orderCounter++;
            categoryOrderMap.set(name, orderCounter);
          }
        });
      }

      // מיפוי מונה תקלות לפי קטגוריה
      const issueCounterMap = new Map();
      let categoryCounter = 0;

      this.issues.forEach((issue) => {
        const categoryKey = issue.category_name || "no-category";

        let categoryNumber;
        if (categoryOrderMap.size > 0) {
          // שימוש בסדר מ-reportCategories
          categoryNumber = categoryOrderMap.get(categoryKey) || 0;
        } else {
          // fallback: סדר ראשון-הופעה
          if (!issueCounterMap.has(categoryKey)) {
            categoryCounter++;
            issueCounterMap.set(categoryKey, {
              number: categoryCounter,
              issueCounter: 0,
            });
          }
          categoryNumber = issueCounterMap.get(categoryKey).number;
        }

        if (!issueCounterMap.has(categoryKey)) {
          issueCounterMap.set(categoryKey, {
            number: categoryNumber,
            issueCounter: 0,
          });
          if (categoryOrderMap.size === 0)
            categoryCounter = Math.max(categoryCounter, categoryNumber);
        }

        const categoryData = issueCounterMap.get(categoryKey);
        categoryData.issueCounter++;

        issue.categoryNumber = categoryNumber;
        issue.issueNumberInCategory = categoryData.issueCounter;
        issue.issueNumber = `${categoryNumber}.${categoryData.issueCounter}`;

        if (issue.defects && Array.isArray(issue.defects)) {
          issue.defectNumbers = issue.defects.map(
            (_, defectIndex) => `${issue.issueNumber}.${defectIndex + 1}`,
          );
        } else {
          issue.defectNumbers = [];
        }
      });

      // שמירת מספר הקטגוריות הייחודיות
      this.categoriesCount = categoryOrderMap.size || categoryCounter;
    },

    // =====================================================================
    // Drag & Drop — סידור מחדש (קטגוריות / תקלות / תמונות)
    // עדכון אופטימי של המערכים הריאקטיביים + התמדה וסנכרון דרך SyncService.
    // =====================================================================

    /**
     * סידור מחדש של קטגוריות הדוח הנוכחי.
     * @param {string[]} orderedUuids - UUIDs של הקטגוריות בסדר החדש
     */
    async reorderCategories(orderedUuids) {
      if (!this.currentReport?.uuid || !Array.isArray(orderedUuids)) {
        return { status: false, message: t('report.noActiveReport') };
      }
      const reportUuid = this.currentReport.uuid;

      // עדכון אופטימי של המערך הריאקטיבי
      const byUuid = new Map(this.reportCategories.map((c) => [c.uuid, c]));
      const reordered = orderedUuids.map((u) => byUuid.get(u)).filter(Boolean);
      // כל קטגוריה שלא נכללה ברשימה — נצרף בסוף (בטיחות)
      this.reportCategories.forEach((c) => {
        if (!orderedUuids.includes(c.uuid)) reordered.push(c);
      });
      reordered.forEach((c, i) => (c.display_order = i));
      this.reportCategories = reordered;
      this.renumberIssues();

      return await syncService.reorder(
        "categories",
        reportUuid,
        reordered.map((c) => c.uuid),
      );
    },

    /**
     * סידור מחדש של תקלות בתוך קטגוריה.
     * @param {string} categoryUuid - UUID של הקטגוריה
     * @param {string[]} orderedUuids - UUIDs של התקלות בסדר החדש
     */
    async reorderIssues(categoryUuid, orderedUuids) {
      if (!categoryUuid || !Array.isArray(orderedUuids)) {
        return { status: false, message: t('common.missingParams') };
      }

      const inSet = new Set(orderedUuids);
      const posInNew = new Map(orderedUuids.map((u, i) => [u, i]));

      // איסוף תקלות הקטגוריה ומיונן לפי הסדר החדש
      const catIssues = this.issues.filter((i) => inSet.has(i.uuid));
      catIssues.sort((a, b) => posInNew.get(a.uuid) - posInNew.get(b.uuid));
      catIssues.forEach((iss, idx) => (iss.display_order = idx));

      // הצבה מחדש בתוך אותם מקומות שהתקלות תפסו (שומר על שאר הקטגוריות)
      let ptr = 0;
      this.issues = this.issues.map((iss) =>
        inSet.has(iss.uuid) ? catIssues[ptr++] : iss,
      );
      this.renumberIssues();

      return await syncService.reorder("issues", categoryUuid, orderedUuids);
    },

    /**
     * סידור מחדש של תמונות בתוך תקלה (למשל תמונות להמחשה).
     * @param {string} issueUuid - UUID של התקלה
     * @param {string[]} orderedUuids - UUIDs של התמונות בסדר החדש
     */
    async reorderImages(issueUuid, orderedUuids) {
      if (!issueUuid || !Array.isArray(orderedUuids)) {
        return { status: false, message: t('common.missingParams') };
      }

      // עדכון אופטימי של מערך התמונות של התקלה (אם קיים ב-Store)
      const issue = this.issues.find((i) => i.uuid === issueUuid);
      if (issue && Array.isArray(issue.images)) {
        const byUuid = new Map(issue.images.map((im) => [im.uuid, im]));
        const reordered = orderedUuids
          .map((u) => byUuid.get(u))
          .filter(Boolean);
        issue.images.forEach((im) => {
          if (!orderedUuids.includes(im.uuid)) reordered.push(im);
        });
        reordered.forEach((im, i) => (im.display_order = i));
        issue.images = reordered;
      }

      return await syncService.reorder("images", issueUuid, orderedUuids);
    },

    // יצירת תצוגה מקדימה
    async generatePreview(reportId) {
      this.isLoading = true;
      this.error = null;

      try {
        const response = await fetchApi(`api/reports/${reportId}/preview`);
        if (response.status) {
          return response.data.html;
        } else {
          throw new Error(response.message || "Failed to generate preview");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error generating preview:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // יצירת דוח PDF
    async generatePDF(reportId, onProgress) {
      this.isLoading = true;
      this.error = null;

      try {
        // סימולציה של Progress - להחליף בקריאת API אמיתית
        if (onProgress) {
          const steps = [
            { progress: 20, delay: 500 },
            { progress: 40, delay: 800 },
            { progress: 60, delay: 600 },
            { progress: 80, delay: 700 },
            { progress: 100, delay: 500 },
          ];

          for (const step of steps) {
            await new Promise((resolve) => setTimeout(resolve, step.delay));
            onProgress(step.progress);
          }
        }

        const response = await fetchApi(`api/reports/${reportId}/generate`, {
          method: "POST",
        });

        if (response.status) {
          // עדכון מונה דוחות - רק אם זה דוח חדש ולא עריכה
          this.incrementReportsGenerated();
          return response.data;
        } else {
          throw new Error(response.message || "Failed to generate PDF");
        }
      } catch (error) {
        this.error = error.message;
        console.error("Error generating PDF:", error);
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    // הגדלת מונה דוחות
    incrementReportsGenerated() {
      this.reportsGenerated++;
      localStorage.setItem(
        "reportsGenerated",
        this.reportsGenerated.toString(),
      );
    },

    // איפוס מונה דוחות (למטרות בדיקה)
    resetReportsCounter() {
      this.reportsGenerated = 0;
      localStorage.setItem("reportsGenerated", "0");
    },

    // בדיקת חיבור לאינטרנט
    checkInternetConnection() {
      return this.isOnline;
    },

    // קבלת מצב הפלטפורמה
    getPlatform() {
      return this.platform;
    },

    // בדיקה האם Native App
    isNativeApp() {
      return this.platform !== "web";
    },

    // איפוס שגיאות
    clearError() {
      this.error = null;
    },

    // הגדרת תקלות מקומיות (לצורך דמו)
    setLocalIssues(issues) {
      this.issues = issues;
    },

    // הגדרת דוח נוכחי (למניעת טעינה כפולה)
    setCurrentReport(report) {
      this.currentReport = report;
      this.issues = report.issues || [];
    },

    async setCurrentUserPdfMetadata(reportUuid, metadata) {
      const fields = {
        has_current_user_pdf: !!metadata?.has_current_user_pdf,
        current_user_pdf_record_uuid:
          metadata?.current_user_pdf_record_uuid || null,
        current_user_pdf_share_url:
          metadata?.current_user_pdf_share_url || null,
      };

      const index = this.reports.findIndex(
        (report) => report.uuid === reportUuid,
      );
      if (index >= 0) {
        this.reports[index] = { ...this.reports[index], ...fields };
      }
      if (this.currentReport?.uuid === reportUuid) {
        this.currentReport = { ...this.currentReport, ...fields };
      }

      if (this.platform !== "web") {
        await databaseService.ensureInitialized();
        await databaseService.safeRun(
          `UPDATE reports SET
            has_current_user_pdf = ?, current_user_pdf_record_uuid = ?, current_user_pdf_share_url = ?
          WHERE uuid = ?`,
          [
            fields.has_current_user_pdf ? 1 : 0,
            fields.current_user_pdf_record_uuid,
            fields.current_user_pdf_share_url,
            reportUuid,
          ],
        );
      }
    },

    // שמירת התיקייה האחרונה
    setLastFolderId(folderId) {
      this.lastFolderId = folderId;
    },

    // קבלת התיקייה האחרונה
    getLastFolderId() {
      return this.lastFolderId;
    },

    // ניקוי התיקייה האחרונה
    clearLastFolderId() {
      this.lastFolderId = null;
    },
  },
});
