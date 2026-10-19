import { createRouter, createWebHistory } from "vue-router";
import { useAuthStore } from "../stores/auth";

import RegisterView from "../views/RegisterView.vue";
import CompleteProfileView from "../views/CompleteProfileView.vue";
import LoginView from "../views/LoginView.vue";
import ResetPasswordView from "../views/ResetPasswordView.vue";
import Home from "../views/Home.vue";
import Contact from "../views/Contact.vue";
import ReportCreateBaseInfo from "../views/ReportCreateBaseInfo.vue";
import ReportManagement from "../views/ReportManagement.vue";
import MyReportsView from "../views/MyReportsView.vue";
import FolderView from "../views/FolderView.vue";
import SelectCategory from "../views/SelectCategory.vue";
import MyCategories from "../views/MyCategories.vue";
import AddIssue from "../views/AddIssue.vue";
import ImageEditor from "../components/ImageEditor.vue";
import ImageEditorDemo from "../views/ImageEditorDemo.vue";

import InspectorsList from "../views/InspectorsList.vue";
import InspectorForm from "../views/InspectorForm.vue";
import ProfileView from "../views/ProfileView.vue";
import ProfileEdit from "../views/ProfileEdit.vue";
import SubscriptionView from "../views/SubscriptionView.vue";
import ReportTypeSelection from "../views/ReportTypeSelection.vue";

// Admin Views
import AdminLayout from "../layouts/AdminLayout.vue";
import AdminDashboard from "../views/admin/AdminDashboard.vue";
import AdminUsers from "../views/admin/Users.vue";
import AdminOrganizations from "../views/admin/Organizations.vue";
import AdminSubscriptions from "../views/admin/Subscriptions.vue";
import AdminPlans from "../views/admin/Plans.vue";
import GlobalCategories from "../views/admin/GlobalCategories.vue";
import GlobalStandards from "../views/admin/GlobalStandards.vue";
import AdminTags from "../views/admin/Tags.vue";
import GlobalAreas from "../views/admin/GlobalAreas.vue";
import AdminSettings from "../views/admin/AdminSettings.vue";

const routes = [
  // {
  //   path: '/:pathMatch(.*)*',
  //   redirect: '/'
  // },
  {
    path: "/login",
    name: "Login",
    component: LoginView,
    meta: {
      title: "inspectoAI |Login",
      hideHeader: true,
      hideBottomNavigation: true,
      requiresGuest: true,
    },
  },
  {
    path: "/register",
    name: "Register",
    component: RegisterView,
    meta: {
      title: "inspectoAI |Register",
      hideHeader: true,
      hideBottomNavigation: true,
      requiresGuest: true,
    },
  },
  {
    path: "/reset-password",
    name: "ResetPassword",
    component: ResetPasswordView,
    meta: {
      title: "inspectoAI |Reset Password",
      hideHeader: true,
      hideBottomNavigation: true,
      requiresGuest: true,
    },
  },
  {
    path: "/complete-profile",
    name: "CompleteProfile",
    component: CompleteProfileView,
    meta: {
      title: "inspectoAI |Complete Profile",
      hideHeader: true,
      hideBottomNavigation: true,
      requiresAuth: true,
    },
  },
  {
    path: "/policy",
    name: "Policy",
    component: () => import("../views/PolicyView.vue"),
    meta: {
      title: "inspectoAI |Privacy Policy",
      hideBottomNavigation: true,
    },
  },
  {
    path: "/",
    name: "Home",
    component: Home,
    meta: {
      title: "inspectoAI |Home",
      requiresAuth: true,
    },
  },
  {
    path: "/contact",
    name: "Contact",
    component: Contact,
    meta: {
      title: "inspectoAI |Contact",
      requiresAuth: true,
    },
  },
  {
    path: "/report/select-type",
    name: "ReportTypeSelection",
    component: ReportTypeSelection,
    meta: {
      title: "inspectoAI |Select Report Type",
      requiresAuth: true,
      pageBackground:
        "linear-gradient(to bottom, #e8f5e9 0%, #f1f8e9 50%, #fff9c4 100%)",
    },
  },

  {
    path: "/inspectors",
    name: "InspectorsList",
    component: InspectorsList,
    meta: {
      title: "inspectoAI |Manage Inspectors",
      requiresAuth: true,
      hideBottomNavigation: true,
    },
  },
  {
    path: "/inspectors/add",
    name: "InspectorAdd",
    component: InspectorForm,
    meta: {
      title: "inspectoAI |Add Inspector",
      requiresAuth: true,
      hideBottomNavigation: true,
    },
  },
  {
    path: "/inspectors/edit/:uuid",
    name: "InspectorEdit",
    component: InspectorForm,
    meta: {
      title: "inspectoAI |Edit Inspector",
      requiresAuth: true,
      hideBottomNavigation: true,
    },
  },
  {
    path: "/profile",
    name: "Profile",
    component: ProfileView,
    meta: {
      title: "inspectoAI |My Profile",
      requiresAuth: true,
      requiresPermission: "view_profile",
    },
  },
  {
    path: "/profile/edit",
    name: "ProfileEdit",
    component: ProfileEdit,
    meta: {
      title: "inspectoAI |Edit Profile",
      requiresAuth: true,
      requiresPermission: "view_profile",
      hideBottomNavigation: true,
    },
  },
  {
    path: "/settings",
    name: "SettingsHub",
    component: () => import("../views/SettingsHub.vue"),
    meta: {
      title: "inspectoAI |Settings",
      requiresAuth: true,
      // Open to anyone with at least one org-management permission.
      requiresPermission: [
        "control_header",
        "manage_employees",
        "manage_roles",
      ],
      hideHeader: true,
      hideBottomNavigation: true,
      heroPage: true,
    },
  },
  {
    // Legacy route — redirect to the new hub (backward-compat for existing links)
    path: "/report-settings",
    redirect: "/settings",
  },
  {
    path: "/organization",
    name: "OrganizationHub",
    component: () => import("../views/OrganizationHub.vue"),
    meta: {
      title: "inspectoAI |Organisation Management",
      requiresAuth: true,
      requiresPermission: [
        "control_header",
        "manage_employees",
        "manage_roles",
      ],
      hideBottomNavigation: true,
    },
  },
  {
    path: "/invite/:token",
    name: "InviteAccept",
    component: () => import("../views/InviteAccept.vue"),
    meta: {
      title: "inspectoAI |Join Organisation",
      hideHeader: true,
      hideBottomNavigation: true,
    },
  },
  {
    path: "/subscription",
    name: "Subscription",
    component: SubscriptionView,
    meta: {
      title: "inspectoAI |Subscription",
      requiresAuth: true,
      requiresPermission: "view_subscription",
    },
  },
  {
    path: "/report/base-info/:reportId?",
    name: "ReportCreateBaseInfo",
    component: ReportCreateBaseInfo,
    meta: {
      title: "inspectoAI |New Report - Details",
      requiresAuth: true,
      requiresPermission: ["create_reports", "edit_reports"],
      hideBottomNavigation: true,
    },
  },
  {
    path: "/report/management/:reportId?",
    name: "ReportManagement",
    component: ReportManagement,
    meta: {
      title: "inspectoAI |Report Management",
      requiresAuth: true,
      requiresPermission: ["create_reports", "edit_reports"],
    },
  },
  {
    path: "/my-reports",
    name: "MyReports",
    component: MyReportsView,
    meta: {
      title: "inspectoAI |My Reports",
      requiresAuth: true,
    },
  },
  {
    path: "/folder/:folderId",
    name: "FolderView",
    component: FolderView,
    meta: {
      title: "inspectoAI |Folder",
      requiresAuth: true,
    },
  },
  {
    path: "/report/:reportId/select-category",
    name: "SelectCategory",
    component: SelectCategory,
    meta: {
      title: "inspectoAI |Select Category",
      requiresAuth: true,
    },
  },
  {
    path: "/report/:reportId/my-categories",
    name: "MyCategories",
    component: MyCategories,
    meta: {
      title: "inspectoAI |My Categories",
      requiresAuth: true,
    },
  },
  {
    path: "/report/:reportId/category-form/:categoryId?",
    name: "CategoryForm",
    component: () => import("../views/CategoryForm.vue"),
    meta: {
      title: "inspectoAI |Category Form",
      requiresAuth: true,
      hideBottomNavigation: true,
    },
  },
  {
    path: "/report/:reportId/add-issue/:issueId?",
    name: "AddIssue",
    component: AddIssue,
    meta: {
      title: "inspectoAI |Add Issue",
      requiresAuth: true,
      hideBottomNavigation: true,
    },
  },
  {
    path: "/image-editor",
    name: "ImageEditor",
    component: ImageEditor,
    meta: {
      title: "inspectoAI |Edit Image",
      requiresAuth: true,
      hideHeader: true,
      hideBottomNavigation: true,
    },
  },
  {
    path: "/image-editor-demo",
    name: "ImageEditorDemo",
    component: ImageEditorDemo,
    meta: {
      title: "inspectoAI |Image Editor Demo",
      requiresAuth: true,
      hideHeader: true,
      hideBottomNavigation: true,
    },
  },

  // Work Log Routes (יומן עבודה)
  {
    path: "/work-log/create",
    name: "WorkLogCreate",
    component: () => import("../views/WorkLogCreate.vue"),
    meta: {
      title: "inspectoAI |New Work Log",
      requiresAuth: true,
      requiresPermission: ["create_reports"],
      hideBottomNavigation: true,
    },
  },
  {
    path: "/work-log/:workLogId/edit",
    name: "WorkLogEdit",
    component: () => import("../views/WorkLogCreate.vue"),
    meta: {
      title: "inspectoAI |Edit Work Log",
      requiresAuth: true,
      requiresPermission: ["edit_reports"],
      hideBottomNavigation: true,
    },
  },

  // Supervision Report Routes (סיכום ממצאים)
  {
    path: "/supervision/create",
    name: "SupervisionCreate",
    component: () => import("../views/SupervisionCreate.vue"),
    meta: {
      title: "inspectoAI |New Findings Summary",
      requiresAuth: true,
      requiresPermission: ["create_reports"],
      hideBottomNavigation: true,
    },
  },
  {
    path: "/supervision/:reportId/edit",
    name: "SupervisionEdit",
    component: () => import("../views/SupervisionCreate.vue"),
    meta: {
      title: "inspectoAI |Edit Findings Summary",
      requiresAuth: true,
      requiresPermission: ["edit_reports"],
      hideBottomNavigation: true,
    },
  },

  // Meeting Summary Routes (סיכום פגישה)
  {
    path: "/meeting-summary/create",
    name: "MeetingSummaryCreate",
    component: () => import("../views/MeetingSummaryCreate.vue"),
    meta: {
      title: "inspectoAI |New Meeting Summary",
      requiresAuth: true,
      requiresPermission: ["create_reports"],
      hideBottomNavigation: true,
    },
  },
  {
    path: "/meeting-summary/:reportId/edit",
    name: "MeetingSummaryEdit",
    component: () => import("../views/MeetingSummaryCreate.vue"),
    meta: {
      title: "inspectoAI |Edit Meeting Summary",
      requiresAuth: true,
      requiresPermission: ["edit_reports"],
      hideBottomNavigation: true,
    },
  },
  {
    path: "/response-report/create",
    name: "ResponseReportCreate",
    component: ReportCreateBaseInfo,
    meta: {
      title: "inspectoAI |New Response Report",
      requiresAuth: true,
      requiresPermission: ["create_reports"],
      hideBottomNavigation: true,
    },
    props: { reportType: "response" },
  },
  {
    path: "/response-report/:reportId/edit",
    name: "ResponseReportEdit",
    component: ReportCreateBaseInfo,
    meta: {
      title: "inspectoAI |Edit Response Report Details",
      requiresAuth: true,
      requiresPermission: ["edit_reports"],
      hideBottomNavigation: true,
    },
    props: (route) => ({
      reportType: "response",
      reportId: route.params.reportId,
    }),
  },
  {
    path: "/response-report/:reportId/claims",
    name: "ResponseReportClaims",
    component: () => import("../views/ResponseReportClaims.vue"),
    meta: {
      title: "inspectoAI |Report Claims",
      requiresAuth: true,
      requiresPermission: ["edit_reports"],
    },
  },
  {
    path: "/response-report/:reportId/claim/:claimId?",
    name: "ClaimEdit",
    component: () => import("../views/ClaimEdit.vue"),
    meta: {
      title: "inspectoAI |Edit Claim",
      requiresAuth: true,
      requiresPermission: ["edit_reports"],
      hideBottomNavigation: true,
    },
  },

  // ===========================================================================
  // Price quotes (simpleai.pdf, chapters 2–4)
  // ===========================================================================
  {
    path: "/quotes",
    name: "QuotesHub",
    component: () => import("../views/quotes/QuotesHub.vue"),
    meta: {
      title: "inspectoAI |Price Quotes",
      requiresAuth: true,
      pageBackground:
        "linear-gradient(to bottom, #e8f5e9 0%, #f1f8e9 50%, #fff9c4 100%)",
    },
  },
  {
    path: "/quotes/new/:type(standard|drawing|pdf_plan|photo)",
    name: "QuoteCreate",
    component: () => import("../views/quotes/QuoteDetails.vue"),
    meta: {
      title: "inspectoAI |New Quote",
      requiresAuth: true,
      requiresPermission: ["create_reports"],
      hideBottomNavigation: true,
    },
  },
  {
    path: "/quotes/:quoteId/details",
    name: "QuoteDetails",
    component: () => import("../views/quotes/QuoteDetails.vue"),
    meta: { title: "inspectoAI |Quote Details", requiresAuth: true, hideBottomNavigation: true },
  },
  {
    path: "/quotes/:quoteId/drawing",
    name: "QuoteDrawing",
    component: () => import("../views/quotes/QuoteDrawing.vue"),
    meta: { title: "inspectoAI |Drawing", requiresAuth: true, hideBottomNavigation: true },
  },
  {
    path: "/quotes/:quoteId/3d",
    name: "QuoteView3D",
    component: () => import("../views/quotes/QuoteView3D.vue"),
    meta: { title: "inspectoAI |3D View", requiresAuth: true, hideBottomNavigation: true },
  },
  {
    path: "/quotes/:quoteId/quantities",
    name: "QuoteQuantities",
    component: () => import("../views/quotes/QuoteQuantities.vue"),
    meta: { title: "inspectoAI |Quantities", requiresAuth: true, hideBottomNavigation: true },
  },
  {
    path: "/quotes/:quoteId/document",
    name: "QuoteDocument",
    component: () => import("../views/quotes/QuoteDocument.vue"),
    meta: { title: "inspectoAI |Price Quote", requiresAuth: true, hideBottomNavigation: true },
  },
  {
    path: "/quotes/:quoteId/pricing",
    name: "QuotePricing",
    component: () => import("../views/quotes/QuotePriceSettings.vue"),
    meta: { title: "inspectoAI |Price Settings", requiresAuth: true, hideBottomNavigation: true },
  },
  {
    path: "/quotes/:quoteId/scan",
    name: "QuoteScan",
    component: () => import("../views/quotes/QuoteScan.vue"),
    meta: { title: "inspectoAI |Scan", requiresAuth: true, hideBottomNavigation: true },
  },
  {
    path: "/quotes/:quoteId/scan-result",
    name: "QuoteScanResult",
    component: () => import("../views/quotes/QuoteScanResult.vue"),
    meta: { title: "inspectoAI |Scan Result", requiresAuth: true, hideBottomNavigation: true },
  },
  {
    path: "/quotes/:quoteId/plan",
    name: "QuotePlan",
    component: () => import("../views/quotes/QuotePlan.vue"),
    meta: { title: "inspectoAI |Plan", requiresAuth: true, hideBottomNavigation: true },
  },
  {
    path: "/price-settings",
    name: "PriceSettings",
    component: () => import("../views/quotes/QuotePriceSettings.vue"),
    meta: { title: "inspectoAI |Price Settings", requiresAuth: true },
  },

  // Customer invoices (screen 3.5)
  {
    path: "/invoices",
    name: "Invoices",
    component: () => import("../views/invoices/InvoicesList.vue"),
    meta: { title: "inspectoAI |Invoices", requiresAuth: true },
  },
  {
    path: "/invoices/:invoiceId",
    name: "InvoiceEditor",
    component: () => import("../views/invoices/InvoiceEditor.vue"),
    meta: { title: "inspectoAI |Invoice", requiresAuth: true, hideBottomNavigation: true },
  },

  // Documents a client opens from a link — no login (remote quote signing)
  {
    path: "/q/:token",
    name: "PublicQuote",
    component: () => import("../views/public/PublicDocument.vue"),
    props: { kind: "quote" },
    meta: { title: "Price Quote", hideHeader: true, hideBottomNavigation: true },
  },
  {
    path: "/i/:token",
    name: "PublicInvoice",
    component: () => import("../views/public/PublicDocument.vue"),
    props: { kind: "invoice" },
    meta: { title: "Invoice", hideHeader: true, hideBottomNavigation: true },
  },

  // Admin Routes
  {
    path: "/admin",
    component: AdminLayout,
    meta: {
      requiresAuth: true,
      requiresAdmin: true,
      hideHeader: true,
      hideBottomNavigation: true,
    },
    children: [
      {
        path: "",
        name: "AdminDashboard",
        component: AdminDashboard,
        meta: {
          title: "inspectoAI |לוח בקרה",
        },
      },
      {
        path: "users",
        name: "AdminUsers",
        component: AdminUsers,
        meta: {
          title: "inspectoAI |ניהול משתמשים",
        },
      },
      {
        path: "users/:userId",
        name: "AdminUserControl",
        component: () => import("../views/admin/UserControl.vue"),
        meta: {
          title: "inspectoAI |בקרת משתמש",
        },
      },
      {
        path: "organizations",
        name: "AdminOrganizations",
        component: AdminOrganizations,
        meta: {
          title: "inspectoAI |ניהול ארגונים",
        },
      },
      {
        path: "subscriptions",
        name: "AdminSubscriptions",
        component: AdminSubscriptions,
        meta: {
          title: "inspectoAI |ניהול מנויים",
        },
      },
      {
        path: "plans",
        name: "AdminPlans",
        component: AdminPlans,
        meta: {
          title: "inspectoAI |ניהול תוכניות",
        },
      },
      {
        path: "categories",
        name: "AdminCategories",
        component: GlobalCategories,
        meta: {
          title: "inspectoAI |ניהול קטגוריות",
        },
      },
      {
        path: "areas",
        name: "AdminAreas",
        component: GlobalAreas,
        meta: {
          title: "inspectoAI |ניהול אזורים",
        },
      },
      {
        path: "standards",
        name: "AdminStandards",
        component: GlobalStandards,
        meta: {
          title: "inspectoAI |ניהול תקנים",
        },
      },
      {
        path: "tags",
        name: "AdminTags",
        component: AdminTags,
        meta: {
          title: "inspectoAI |ניהול תגיות",
        },
      },
      {
        path: "coupons",
        name: "AdminCoupons",
        component: () => import("../views/admin/Coupons.vue"),
        meta: {
          title: "inspectoAI |ניהול קופונים",
        },
      },
      {
        path: "settings",
        name: "AdminSettings",
        component: AdminSettings,
        meta: {
          title: "inspectoAI |הגדרות מערכת",
        },
      },
      {
        path: "quote-pricing",
        name: "AdminQuotePricing",
        component: () => import("../views/admin/QuotePricingAdmin.vue"),
        meta: {
          title: "inspectoAI |תמחור הצעות",
        },
      },
    ],
  },
];

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior(to, from, savedPosition) {
    // תמיד גלול לראש העמוד
    return { top: 0 };
  },
});

// Import for checking token in storage
import { getToken } from "@/utils/tokenStorage";

router.beforeEach(async (to, from, next) => {
  const requiresAuth = to.matched.some((record) => record.meta.requiresAuth);
  const requiresAdmin = to.matched.some((record) => record.meta.requiresAdmin);
  const requiresGuest = to.matched.some((record) => record.meta.requiresGuest);

  // Block subscription and settings pages in offline mode
  const offlineBlockedPaths = [
    "/subscription",
    "/settings",
    "/profile/edit",
    "/inspectors",
    "/organization",
  ];

  if (
    !navigator.onLine &&
    offlineBlockedPaths.some((path) => to.path.startsWith(path))
  ) {
    return next("/");
  }

  // Prevent authenticated users from accessing guest-only pages (login/register/reset-password)
  if (requiresGuest) {
    const auth = useAuthStore();
    const tokenInStorage = await getToken();
    const isAddingAccount = to.name === "Login" && to.query.addAccount === "1";
    if ((auth.token || tokenInStorage) && !isAddingAccount) {
      return next("/");
    }
  }

  if (requiresAuth) {
    const auth = useAuthStore();

    // בדיקה שהטוקן קיים ב-storage (לא רק ב-state)
    const tokenInStorage = await getToken();

    // אם יש טוקן ב-storage אבל לא ב-state, נטען אותו
    if (tokenInStorage && !auth.token) {
      await auth.initAuth();
    }

    // עכשיו בודקים שוב - אם אין טוקן, הפניה ל-login
    if (!auth.token && !tokenInStorage) return next("/login");

    // אם הנתיב דורש admin – תמיד נוודא מול השרת שהתפקיד עדיין תקף (כשיש חיבור)
    // Skip server check when impersonating (token belongs to the impersonated user)
    if (requiresAdmin && navigator.onLine && !auth.isImpersonating) {
      await auth.me(true);
    } else if (!auth.user?.id && navigator.onLine) {
      // אין נתוני משתמש בכלל – ננסה לטעון מהשרת
      await auth.me();
    } else if (navigator.onLine && !auth.isAdmin && !auth.isImpersonating) {
      // throttled (60s) — מבטיח שהרשאות ארגוניות מתעדכנות בכל ניווט
      // כך שאחרי רענון עמוד או שינוי הרשאות ע"י מנהל, אין צורך ב-logout
      await auth.me();
      // אם אין טלפון ב-cache (נתונים ישנים) – רענן פעם אחת מהשרת
      const cachedPhone = auth.user?.phone_mobile || auth.user?.phone;
      if (!cachedPhone) {
        console.log("[Router] No phone in cache, fetching from server...");
        await auth.me(true);
      }
    }

    // בדיקת הרשאות admin - אם הנתיב דורש admin והמשתמש לא admin
    if (requiresAdmin && !auth.isAdmin) {
      // If impersonating, redirect to home instead of logging out
      if (auth.isImpersonating) {
        return next("/");
      }
      // משתמש רגיל מנסה לגשת לאזור admin - מנתקים ומפנים ל-login
      await auth.logout();
      return next("/login");
    }

    // בדיקת הרשאה ארגונית לפי meta.requiresPermission
    const requiredPermission = to.meta.requiresPermission;
    if (requiredPermission) {
      // רענון נתוני המשתמש כדי לוודא שההרשאות עדכניות (throttled)
      if (navigator.onLine) {
        await auth.me();
      }
      // Accept either a single permission string or an array (any-of).
      const perms = Array.isArray(requiredPermission)
        ? requiredPermission
        : [requiredPermission];
      const hasAny = perms.some((p) => auth.hasPermission(p));
      if (!hasAny) {
        console.warn(
          `[Router] Missing permission(s) ${JSON.stringify(
            perms,
          )} → redirecting home`,
        );
        return next("/");
      }
    }

    // לקוח ללא טלפון נייד חייב להשלים פרופיל לפני גישה לכל עמוד
    const hasPhone = auth.user?.phone_mobile || auth.user?.phone;
    console.log(
      `[Router] Guard → to: ${to.name} | phone_mobile: ${
        auth.user?.phone_mobile
      } | phone: ${auth.user?.phone} | hasPhone: ${!!hasPhone} | isAdmin: ${
        auth.isAdmin
      }`,
    );
    if (
      !auth.isAdmin &&
      !auth.isImpersonating &&
      !hasPhone &&
      to.name !== "CompleteProfile"
    ) {
      console.warn("[Router] No phone → redirecting to /complete-profile");
      return next("/complete-profile");
    }
  }

  next();
});

export default router;
