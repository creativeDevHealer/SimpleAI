import { t } from '@/plugins/i18n'
import { ref, computed, reactive } from "vue";
import { useSnackbar } from "@/composables/useSnackbar";
import networkService from "@/services/NetworkService";
import syncService from "@/services/SyncService";
import { Capacitor } from "@capacitor/core";
import { useReportStore } from "@/stores/report";
import { useAuthStore } from "@/stores/auth";
import { getFirstInstallDone, setFirstInstallDone } from "@/utils/tokenStorage";

// State גלובלי משותף
const showSyncOverlay = ref(false);
const isOnline = ref(true);
const isSyncing = ref(false);
const isSyncInBackground = ref(false);
const isInitialized = ref(false);
const syncReportTitle = ref(""); // שם הדוח בסנכרון בודד (ריק = סנכרון כללי)
const deltaInfo = ref(null); // תוצאת calculateDelta - אחסון לתצוגת overlay

// פירוט התקדמות לשלב הנוכחי (איזו רשומה מתעדכנת + מונה)
const syncDetail = reactive({
  active: false,
  stepId: null,
  label: "",
  sublabel: "",
  current: 0,
  total: 0,
  // ── Push לפי דוח (Report-Centric) ──
  reportTitle: "",
  reportIndex: 0,
  reportTotal: 0,
  // מפת פריטי הדוח הנוכחי: כל ערך = { current, total, status } או null אם לא רלוונטי
  items: {
    categories: null,
    faults: null,
    standards: null,
    images: null,
    category_order: null,
    issue_order: null,
    image_order: null,
  },
});

// צ'קליסט שלבי סנכרון - מסונכרן עם syncAll() ב-SyncService
const syncSteps = reactive([
  {
    id: "connect",
    label: t('sync.steps.connecting'),
    icon: "mdi-server-network",
    status: "pending",
  },
  {
    id: "categories",
    label: t('sync.steps.globalCategories'),
    icon: "mdi-shape",
    status: "pending",
  },
  {
    id: "standards",
    label: t('sync.steps.globalStandards'),
    icon: "mdi-shield-check",
    status: "pending",
  },
  {
    id: "tags",
    label: t('common.tags'),
    icon: "mdi-tag-multiple",
    status: "pending",
  },
  {
    id: "my_categories",
    label: t('category.my.title'),
    icon: "mdi-star",
    status: "pending",
  },
  {
    id: "reports",
    label: t('common.reports'),
    icon: "mdi-file-document-multiple",
    status: "pending",
  },
  {
    id: "user",
    label: t('sync.steps.userProfile'),
    icon: "mdi-account-sync",
    status: "pending",
  },
  {
    id: "complete",
    label: t('sync.steps.finishing'),
    icon: "mdi-check-circle",
    status: "pending",
  },
]);

/**
 * פריטי Delta לתצוגת ה-overlay - מה שצריך לסנכרן עם כמות לכל סוג
 * מחושב מ-deltaInfo ומוצג ב-SyncOverlay עם סטטוס לפי syncSteps
 */
const deltaItems = computed(() => {
  const d = deltaInfo.value;
  if (!d) return [];

  const items = [];

  const reportCount =
    (d.reports?.toSync?.length || 0) + (d.reports?.toPush || 0);
  // withPendingIssues לא נכלל כאן — הדוח עצמו לא שונה, רק תקלות שלו שונו
  if (reportCount > 0) {
    items.push({
      id: "reports",
      icon: "mdi-file-document-multiple",
      count: reportCount,
      labelHe: t('common.reports'),
      stepIds: ["reports"],
    });
  }

  const issueCount = d.issues?.toPush || 0;
  if (issueCount > 0) {
    items.push({
      id: "issues",
      icon: "mdi-clipboard-list",
      count: issueCount,
      labelHe: t('common.defects'),
      stepIds: ["issues"],
    });
  }

  const imageCount = d.images?.toPush || 0;
  if (imageCount > 0) {
    items.push({
      id: "images",
      icon: "mdi-image-multiple",
      count: imageCount,
      labelHe: t('common.images'),
      stepIds: ["issues"],
    });
  }

  const catCount = d.reportCategories?.toPush || 0;
  if (catCount > 0) {
    items.push({
      id: "report_cats",
      icon: "mdi-folder-outline",
      count: catCount,
      labelHe: t('sync.steps.reportCategories'),
      stepIds: ["report_categories"],
    });
  }

  // תלויות מערכת — מוצגות רק אם יש עדכונים
  const depsCount =
    (d.dependencies?.standards?.count || 0) +
    (d.dependencies?.tags?.count || 0);
  // תקנים ותגים מוצגים בנפרד (נוסף מעל) — לא מוסיפים פריט כפול

  return items;
});

/**
 * איפוס כל שלבי הסנכרון למצב ממתין
 */
const resetSyncSteps = () => {
  syncSteps.forEach((step) => {
    step.status = "pending";
  });
  resetSyncDetail();
};

/**
 * איפוס פירוט ההתקדמות
 */
const resetSyncDetail = () => {
  syncDetail.active = false;
  syncDetail.stepId = null;
  syncDetail.label = "";
  syncDetail.sublabel = "";
  syncDetail.current = 0;
  syncDetail.total = 0;
  syncDetail.reportTitle = "";
  syncDetail.reportIndex = 0;
  syncDetail.reportTotal = 0;
  syncDetail.items = {
    categories: null,
    faults: null,
    standards: null,
    images: null,
    category_order: null,
    issue_order: null,
    image_order: null,
  };
};

/**
 * עדכון פירוט ההתקדמות של השלב הנוכחי.
 * detail = null מסתיר את חלון הפירוט; אובייקט { label, sublabel?, current?, total?, stepId? } מציג אותו.
 */
const updateSyncDetail = (detail) => {
  if (!detail) {
    syncDetail.active = false;
    return;
  }
  syncDetail.active = true;

  // ── מצב Push לפי דוח: itemType מגדיר איזה סוג פריט מתעדכן בדוח הנוכחי ──
  if (detail.itemType) {
    // מעבר לדוח חדש → איפוס מפת הפריטים
    if (
      (detail.reportIndex !== undefined &&
        detail.reportIndex !== syncDetail.reportIndex) ||
      (detail.reportTitle !== undefined &&
        detail.reportTitle !== syncDetail.reportTitle)
    ) {
      syncDetail.items = {
        categories: null,
        faults: null,
        standards: null,
        images: null,
        category_order: null,
        issue_order: null,
        image_order: null,
      };
    }
    if (detail.reportTitle !== undefined)
      syncDetail.reportTitle = detail.reportTitle;
    if (detail.reportIndex !== undefined)
      syncDetail.reportIndex = detail.reportIndex;
    if (detail.reportTotal !== undefined)
      syncDetail.reportTotal = detail.reportTotal;
    syncDetail.items[detail.itemType] = {
      current: detail.current || 0,
      total: detail.total || 0,
      status: detail.itemStatus || "in-progress",
    };
    // ניקוי הפירוט הקלאסי כדי שלא יוצג במקביל
    syncDetail.label = "";
    syncDetail.sublabel = "";
    return;
  }

  // ── מצב פירוט קלאסי (תלויות / משיכה) — לתאימות אחורה ──
  if (detail.stepId !== undefined) syncDetail.stepId = detail.stepId;
  if (detail.label !== undefined) syncDetail.label = detail.label;
  if (detail.sublabel !== undefined) syncDetail.sublabel = detail.sublabel;
  if (detail.current !== undefined) syncDetail.current = detail.current;
  if (detail.total !== undefined) syncDetail.total = detail.total;
};

/**
 * עדכון סטטוס של שלב ספציפי
 * @param {string} stepId - מזהה השלב
 * @param {string} status - 'pending' | 'in-progress' | 'completed' | 'error'
 */
const updateStepStatus = (stepId, status) => {
  const step = syncSteps.find((s) => s.id === stepId);
  if (step) {
    step.status = status;
  }
};

/**
 * Callback מאוחד שמועבר ל-SyncService: מעדכן סטטוס שלב + פירוט התקדמות אופציונלי.
 * detail (פרמטר שלישי): null מסתיר את חלון הפירוט; אובייקט מציג אותו.
 */
const onSyncProgress = (stepId, status, detail) => {
  updateStepStatus(stepId, status);
  if (detail !== undefined) {
    // עדכון פירוט רק כשהוא מועבר במפורש— לא מסתירים בין שלבים
    updateSyncDetail(detail);
  }
  // detail === undefined = עדכון סטטוס בלבד — לא נגעים בפירוט כדי למנוע קפיצות
};

/**
 * רענון ה-Stores אחרי סנכרון מוצלח
 * מעדכן את כל הנתונים הרלוונטיים ללא רענון עמוד
 */
const refreshStoresAfterSync = async () => {
  console.log("[SyncStatus] Refreshing stores after sync...");

  try {
    const reportStore = useReportStore();
    const authStore = useAuthStore();

    // 1. עדכון פרטי משתמש
    if (authStore.isAuthenticated) {
      console.log("[SyncStatus] Refreshing user data...");
      await authStore.me();
    }

    // 2. עדכון דוח נוכחי אם קיים
    if (reportStore.currentReport?.uuid) {
      const currentUuid = reportStore.currentReport.uuid;
      console.log("[SyncStatus] Refreshing current report:", currentUuid);

      try {
        // טעינת הדוח המלא מחדש (יעבוד גם online וגם offline)
        await reportStore.getFullReport(currentUuid);
        console.log("[SyncStatus] Current report refreshed successfully");
      } catch (error) {
        console.error("[SyncStatus] Error refreshing current report:", error);
      }
    }

    // 3. עדכון רשימת הדוחות
    console.log("[SyncStatus] Refreshing reports list...");
    try {
      await reportStore.loadReports();
      console.log("[SyncStatus] Reports list refreshed successfully");
    } catch (error) {
      console.error("[SyncStatus] Error refreshing reports list:", error);
    }

    window.dispatchEvent(new CustomEvent("organization-folders-updated"));

    console.log("[SyncStatus] ✅ All stores refreshed successfully");
  } catch (error) {
    console.error("[SyncStatus] Error refreshing stores:", error);
  }
};

/**
 * useSyncStatus - ניהול מצב סנכרון וחיבור לרשת
 *
 * תכונות:
 * - זיהוי מעבר בין Online/Offline
 * - הצגת Snackbar עם הודעה מתאימה
 * - טריגר אוטומטי ושקט לסנכרון כשחוזרים online
 */
export function useSyncStatus() {
  const { showSnackbar } = useSnackbar();

  /**
   * אתחול השירות - רק פעם אחת
   */
  const initialize = async () => {
    if (isInitialized.value) return;

    try {
      // אתחול NetworkService
      await networkService.initialize();

      // קבלת מצב התחלתי
      isOnline.value = networkService.isConnected();

      // רישום listener למעברים
      networkService.addListener(async (online, wasOnline) => {
        console.log(
          `[SyncStatus] Network changed: ${online ? "Online" : "Offline"}`,
        );

        // עדכון state
        isOnline.value = online;

        if (online && !wasOnline) {
          // מעבר לאונליין
          await handleGoingOnline();
        } else if (!online && wasOnline) {
          // מעבר לאופליין
          await handleGoingOffline();
        }
      });

      isInitialized.value = true;
      console.log("[SyncStatus] Initialized successfully");
    } catch (error) {
      console.error("[SyncStatus] Initialization error:", error);
    }
  };

  /**
   * טיפול במעבר לאונליין
   *
    * בדיקת ה-Delta מתבצעת בשקט; overlay מוצג רק אם נמצאו עדכונים.
   */
  const handleGoingOnline = async () => {
    // סנכרון רלוונטי רק באפליקציית מובייל ולמשתמשים שאינם אדמין
    const authStore = useAuthStore();
    if (!Capacitor.isNativePlatform() || authStore.isAdmin) {
      console.log("[SyncStatus] Skipping sync - web platform or admin user");
      return;
    }

    // הודעת חיבור קצרה; בדיקת הצורך בסנכרון מתבצעת ברקע
    showSnackbar(t('sync.onlineDetected'), "success", {
      icon: "mdi-wifi",
      timeout: 2000,
    });

    await handleLoginSync({ silent: true });
  };

  /**
   * טיפול בסנכרון לאחר התחברות (Slim Sync)
   *
   * מכשיר חדש (first_install !== 'done'):
   *   - מסנכרן תלויות בלבד (קטגוריות/תקנים/תגיות/אזורים) עם overlay.
   *   - לא מוריד שום דוח.
   *   - מסמן first_install='done' בסיום.
   *
   * מכשיר חוזר (first_install === 'done'):
   *   - מחשב Delta (read-only). אם יש עדכונים לדוחות שכבר הורדו או שינויים
   *     מקומיים שטרם נשלחו → מציג overlay ומריץ syncAll (ממוקד is_downloaded).
   *   - אם אין עדכונים → מרענן תלויות ברקע בשקט (ללא overlay).
   *   - לעולם לא מוריד דוחות חדשים אוטומטית.
   */
  const handleLoginSync = async ({ silent = false } = {}) => {
    const authStore = useAuthStore();
    if (!Capacitor.isNativePlatform() || authStore.isAdmin) {
      console.log("[SyncStatus] Skipping login sync - web platform or admin");
      return;
    }

    if (isSyncing.value) {
      console.log(
        "[SyncStatus] Sync already in progress - skipping login sync",
      );
      return;
    }

    if (!isOnline.value) {
      console.log("[SyncStatus] Offline - skipping login sync");
      return;
    }

    try {
      const firstInstallDone = await getFirstInstallDone();

      // ── מכשיר חדש: סנכרון תלויות בלבד ──
      if (!firstInstallDone) {
        console.log("[SyncStatus] New device - syncing dependencies only");
        _buildDepsOnlySteps();
        isSyncInBackground.value = false;
        showSyncOverlay.value = !silent;
        isSyncing.value = true;

        await syncService.syncDependenciesOnly(silent ? null : onSyncProgress);

        await setFirstInstallDone();

        showSyncOverlay.value = false;
        isSyncing.value = false;
        isSyncInBackground.value = false;

        await refreshStoresAfterSync();
        return;
      }

      // ── מכשיר חוזר: חישוב Delta read-only ──
      console.log("[SyncStatus] Returning device - calculating delta");
      const delta = await syncService.calculateDelta();

      if (delta.total > 0) {
        // יש עדכונים לדוחות שהורדו / שינויים מקומיים → סנכרון ממוקד עם overlay
        console.log(
          `[SyncStatus] Updates found (total=${delta.total}) - running scoped sync`,
        );
        if (!silent) {
          showSnackbar(t('sync.updatesFound'), "info", {
            icon: "mdi-cloud-sync",
            timeout: 2500,
          });
        }

        deltaInfo.value = delta;
        _rebuildSyncSteps(delta);
        isSyncInBackground.value = false;
        showSyncOverlay.value = true;
        isSyncing.value = true;
        resetSyncSteps();

        await syncService.syncAll(onSyncProgress, deltaInfo.value);

        showSyncOverlay.value = false;
        isSyncing.value = false;
        isSyncInBackground.value = false;

        await refreshStoresAfterSync();
      } else {
        // אין עדכונים לדוחות → רענון תלויות בשקט ברקע (ללא overlay)
        console.log(
          "[SyncStatus] No report updates - refreshing dependencies silently",
        );
        await syncService.syncDependenciesOnly();
        await refreshStoresAfterSync();
      }
    } catch (error) {
      console.error("[SyncStatus] Error in login sync:", error);
      showSyncOverlay.value = false;
      isSyncing.value = false;
      isSyncInBackground.value = false;
    }
  };

  const continueSyncInBackground = () => {
    if (!isSyncing.value || !showSyncOverlay.value) return;

    isSyncInBackground.value = true;
    showSyncOverlay.value = false;
  };

  /**
   * טיפול במעבר לאופליין
   */
  const handleGoingOffline = async () => {
    try {
      // הצגת Snackbar
      showSnackbar(t('sync.connectionLost'), "warning", {
        icon: "mdi-wifi-off",
        timeout: 7000,
      });

      // רענון האפליקציה לעבודה במצב אופליין
      console.log("[SyncStatus] Going offline - reloading app...");
      // window.location.reload();
    } catch (error) {
      console.error("[SyncStatus] Error handling offline transition:", error);
    }
  };

  /**
   * בנייה דינמית של שלבי הסנכרון לפי מה שבאמת צריך לסנכרן
   * מונע הצגת שלבי תלויות כשאין עדכונים לתלויות
   */
  /**
   * מגדיר שלבים עבור סנכרון תלויות בלבד (מכשיר חדש).
   * מציג רק: קטגוריות, תקנים, תגיות, קטגוריות אישיות.
   * ללא: התחברות לשרת, דוחות, פרופיל משתמש.
   */
  const _buildDepsOnlySteps = () => {
    syncSteps.splice(
      0,
      syncSteps.length,
      {
        id: "categories",
        label: t('common.categories'),
        icon: "mdi-folder-outline",
        status: "pending",
      },
      {
        id: "standards",
        label: t('common.standards'),
        icon: "mdi-clipboard-check",
        status: "pending",
      },
      { id: "tags", label: t('common.tags'), icon: "mdi-tag", status: "pending" },
      {
        id: "my_categories",
        label: t('common.personalCategories'),
        icon: "mdi-folder-star",
        status: "pending",
      },
    );
  };

  const _rebuildSyncSteps = (delta) => {
    const hasDeps = (delta.dependencies?.toUpdate?.length || 0) > 0;
    const hasReportCats = (delta.reportCategories?.toPush || 0) > 0;
    // withPendingIssues משמש רק לצ'יפ — לא לשלב בצ'קליסט
    // דוחות שמוסקנים רק בגלל תקלות ממתינות — לא מוסיפים שלב דוחות
    const directlyDirtyReports = Math.max(
      0,
      (delta.reports?.toPush || 0) - (delta.reports?.withPendingIssues || 0),
    );
    const hasReports =
      (delta.reports?.toSync?.length || 0) + directlyDirtyReports > 0;
    const hasIssues =
      (delta.issues?.toPush || 0) > 0 ||
      (delta.reports?.withPendingIssues || 0) > 0;
    const hasImages = (delta.images?.toPush || 0) > 0;
    const hasReorders = (delta.reorder?.pending || 0) > 0;
    const hasWorkLogs = (delta.workLogs?.toPush || 0) > 0;
    const hasResponseReports = (delta.responseReports?.toPush || 0) > 0;

    const steps = [];
    if (hasDeps) {
      steps.push({
        id: "categories",
        label: t('common.categories'),
        icon: "mdi-folder-outline",
        status: "pending",
      });
      steps.push({
        id: "my_categories",
        label: t('common.personalCategories'),
        icon: "mdi-folder-star",
        status: "pending",
      });
      steps.push({
        id: "standards",
        label: t('common.standards'),
        icon: "mdi-clipboard-check",
        status: "pending",
      });
      steps.push({
        id: "tags",
        label: t('common.tags'),
        icon: "mdi-tag",
        status: "pending",
      });
    }
    // כל פריטי הדוח (קטגוריות, תקלות, תמונות, דוחות ישירים) → שלב t('common.reports') אחד
    // הפירוט (sublabel) מציג את סוג הרשומה הנוכחי בחלון הפירוט
    if (hasReports || hasIssues || hasImages || hasReportCats || hasReorders) {
      steps.push({
        id: "reports",
        label: t('common.reports'),
        icon: "mdi-file-document-multiple",
        status: "pending",
      });
    }
    if (hasResponseReports) {
      steps.push({
        id: "response_reports",
        label: t('common.responseReports'),
        icon: "mdi-file-reply-outline",
        status: "pending",
      });
    }
    if (hasWorkLogs) {
      steps.push({
        id: "work_logs",
        label: t('common.workLogs'),
        icon: "mdi-hard-hat",
        status: "pending",
      });
    }
    if (steps.length === 0) {
      steps.push({
        id: "reports",
        label: t('common.reports'),
        icon: "mdi-file-document-multiple",
        status: "pending",
      });
    }
    syncSteps.splice(0, syncSteps.length, ...steps);
  };

  /**
   * סנכרון ידני
   */
  const manualSync = async () => {
    // סנכרון רלוונטי רק באפליקציית מובייל ולמשתמשים שאינם אדמין
    const authStore = useAuthStore();
    if (!Capacitor.isNativePlatform() || authStore.isAdmin) {
      console.log(
        "[SyncStatus] Skipping manual sync - web platform or admin user",
      );
      return false;
    }

    if (!isOnline.value) {
      showSnackbar(t('common.noInternet'), "warning", {
        icon: "mdi-wifi-off",
      });
      return false;
    }

    if (isSyncing.value) {
      showSnackbar(t('sync.alreadyRunning'), "info");
      return false;
    }

    try {
      // חישוב delta לפני הסנכרון — מציג רק שלבים רלוונטיים
      deltaInfo.value = await syncService.calculateDelta();
      _rebuildSyncSteps(deltaInfo.value);

      isSyncInBackground.value = false;
      showSyncOverlay.value = true;
      isSyncing.value = true;
      resetSyncSteps();

      // קריאה ל-syncAll עם callback לעדכון התקדמות
      await syncService.syncAll(onSyncProgress, deltaInfo.value);

      showSyncOverlay.value = false;
      isSyncing.value = false;
      isSyncInBackground.value = false;

      // רענון ה-Stores
      await refreshStoresAfterSync();

      showSnackbar(t('sync.completed'), "success", {
        icon: "mdi-check-circle",
      });

      return true;
    } catch (error) {
      console.error("[SyncStatus] Manual sync error:", error);
      showSyncOverlay.value = false;
      isSyncing.value = false;
      isSyncInBackground.value = false;

      showSnackbar(t('sync.error'), "error", {
        icon: "mdi-alert-circle",
      });

      return false;
    }
  };

  /**
   * סנכרון דוח בודד - מציג מסך סנכרון מותאם עם שלבי הדוח בלבד
   */
  const syncSingleReport = async (report) => {
    const authStore = useAuthStore();
    if (!Capacitor.isNativePlatform() || authStore.isAdmin) return false;

    if (!isOnline.value) {
      showSnackbar(t('common.noInternet'), "warning", { icon: "mdi-wifi-off" });
      return false;
    }

    if (isSyncing.value) {
      showSnackbar(t('sync.alreadyRunning'), "info");
      return false;
    }

    // שמירת שלבים מקוריים לשחזור לאחר מכן
    const originalSteps = syncSteps.map((s) => ({ ...s }));

    // החלפת שלבים לשלבי דוח בודד
    syncSteps.splice(
      0,
      syncSteps.length,
      {
        id: "push",
        label: t('sync.steps.savingLocalChanges'),
        icon: "mdi-upload",
        status: "pending",
      },
      {
        id: "report",
        label: t('sync.steps.reportData'),
        icon: "mdi-file-document",
        status: "pending",
      },
      {
        id: "categories",
        label: t('common.categories'),
        icon: "mdi-folder-outline",
        status: "pending",
      },
      {
        id: "issues",
        label: t('common.issuesAndDefects'),
        icon: "mdi-clipboard-list",
        status: "pending",
      },
      {
        id: "images",
        label: t('common.images'),
        icon: "mdi-image-multiple",
        status: "pending",
      },
    );

    syncReportTitle.value = report.file_name || report.title || "";
    resetSyncDetail();
    showSyncOverlay.value = true;
    isSyncing.value = true;

    try {
      await syncService.syncReportById(report.uuid, onSyncProgress);

      showSyncOverlay.value = false;
      isSyncing.value = false;
      syncReportTitle.value = "";
      syncSteps.splice(0, syncSteps.length, ...originalSteps);
      resetSyncSteps();

      await refreshStoresAfterSync();

      showSnackbar(t('sync.completed'), "success", {
        icon: "mdi-check-circle",
      });
      return true;
    } catch (error) {
      console.error("[SyncStatus] syncSingleReport error:", error);
      showSyncOverlay.value = false;
      isSyncing.value = false;
      syncReportTitle.value = "";
      syncSteps.splice(0, syncSteps.length, ...originalSteps);
      resetSyncSteps();

      showSnackbar(t('sync.error'), "error", { icon: "mdi-alert-circle" });
      return false;
    }
  };

  /**
   * בדיקת מצב חיבור נוכחי
   */
  const checkConnection = () => {
    return networkService.isConnected();
  };

  /**
   * ניקוי משאבים
   */
  const cleanup = () => {
    showSyncOverlay.value = false;
    isSyncing.value = false;
    isSyncInBackground.value = false;
  };

  return {
    // State
    showSyncOverlay,
    isOnline,
    isSyncing,
    isSyncInBackground,
    syncSteps,
    syncDetail,
    syncReportTitle,

    // Computed
    isConnected: computed(() => isOnline.value),
    canSync: computed(() => isOnline.value && !isSyncing.value),
    deltaItems,

    // Methods
    initialize,
    manualSync,
    syncSingleReport,
    handleLoginSync,
    continueSyncInBackground,
    checkConnection,
    cleanup,
    resetSyncSteps,
    updateStepStatus,
    updateSyncDetail,
    refreshStoresAfterSync,
  };
}
