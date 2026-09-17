// stores/auth.js
import { defineStore } from "pinia";
import { fetchApi } from "@/plugins/axios";
import { disconnectSocket } from "@/plugins/socket";
import { Capacitor } from "@capacitor/core";
import networkService from "@/services/NetworkService";
import {
  saveToken,
  getToken,
  saveUser,
  getUser,
  saveSubscription,
  getSubscription,
  clearAllData,
  saveRefreshToken,
  getRefreshToken,
  savePermissions,
  getPermissions,
  getSavedAccounts,
  upsertSavedAccount,
  removeSavedAccount,
} from "@/utils/tokenStorage";
import ProfileService from "@/services/ProfileService";
// Import the router instance so the store can navigate on logout
import router from "@/router";

export const useAuthStore = defineStore("auth", {
  id: "auth",
  state: () => ({
    token: null,
    user: {
      id: null,
      name: null,
      email: null,
      role: null,
      is_blocked: 0,
      is_free: 0,
      organization_id: null,
      organization: null, // ╫á╫¬╫ò╫á╫Ö ╫ö╫É╫¿╫Æ╫ò╫ƒ (╫¢╫ò╫£╫£ ╫£╫ò╫Æ╫ò)
      is_owner: false, // ╫ö╫É╫¥ ╫ö╫₧╫⌐╫¬╫₧╫⌐ ╫ö╫ò╫É ╫æ╫ó╫£ ╫ö╫É╫¿╫Æ╫ò╫ƒ
      organization_role: null, // ╫¬╫ñ╫º╫Ö╫ô ╫É╫¿╫Æ╫ò╫á╫Ö { id, slug, name }
    },
    permissions: [],
    subscription: null,
    savedAccounts: [],
    isLoading: false,
    _lastMeCall: 0,
    // Admin impersonation state
    isImpersonating: false,
    originalAdminToken: null,
    originalAdminUser: null,
  }),
  getters: {
    isAuthenticated: (state) => !!state.token,
    isAdmin: (state) => state.user.role === "admin",
    // Organization role / permissions
    isOwner: (state) => !!state.user.is_owner,
    organizationRole: (state) => state.user.organization_role || null,
    hasPermission: (state) => (perm) =>
      !!state.user.is_owner || (state.permissions || []).includes(perm),
    // Owner-only capability (never grantable to a custom role).
    canManageRoles: (state) => !!state.user.is_owner,
    canManageEmployees: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("manage_employees"),
    canManageFolders: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("manage_folders"),
    canAssignFolders: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("assign_folders"),
    canControlHeader: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("control_header"),
    canViewAllReports: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("view_all_reports"),
    canViewAllIssues: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("view_all_issues"),
    // Invoices/billing are an owner-only concern.
    canViewInvoices: (state) => !!state.user.is_owner,
    canViewProfile: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("view_profile") ||
      (state.permissions || []).includes("control_header"),
    canViewSubscription: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("view_subscription"),
    // Free organizations inherit Expert capabilities; paid plans use their own flag.
    planHasOrganization: (state) =>
      !!Number(state.user.is_free) ||
      !!Number(state.user.organization?.has_free_access) ||
      !!Number(state.subscription?.plan?.has_organization),
    // Report action capabilities (server-enforced; these gate the UI).
    canCreateReports: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("create_reports"),
    canEditReports: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("edit_reports"),
    canDuplicateReports: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("duplicate_reports"),
    canDeleteReports: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("delete_reports"),
    canShareReports: (state) =>
      !!state.user.is_owner ||
      (state.permissions || []).includes("send_reports"),
  },
  actions: {
    buildUser(data) {
      return {
        id: String(data.id),
        email: data.email,
        name: data.name || data.email,
        role: data.role,
        status: data.status || "active",
        is_blocked: data.is_blocked || 0,
        is_free: data.is_free || 0,
        organization_id: data.organization_id || null,
        organization: data.organization || null,
        organization_logo: data.organization?.logo || null,
        organization_name: data.organization?.name || null,
        phone_mobile: data.phone_mobile || data.phone || null,
        phone: data.phone || null,
        website_url: data.website_url || null,
        profile_image_url: data.profile_image_url || null,
        is_owner: !!data.is_owner,
        organization_role: data.organization_role || null,
        pdf_usage: data.pdf_usage || null,
      };
    },

    async persistActiveSession({
      token,
      refreshToken,
      user,
      permissions,
      subscription,
    }) {
      this.token = token;
      this.user = user;
      this.permissions = permissions || [];
      this.subscription = subscription || null;

      await saveToken(token);
      if (refreshToken) await saveRefreshToken(refreshToken);
      await saveUser(user);
      await saveSubscription(this.subscription);
      await savePermissions(this.permissions);
    },

    async saveCurrentAccount(refreshToken = null) {
      if (!this.token || !this.user?.id || this.isImpersonating) return;

      const storedRefreshToken = refreshToken || (await getRefreshToken());
      this.savedAccounts = await upsertSavedAccount({
        token: this.token,
        refreshToken: storedRefreshToken,
        user: this.user,
        permissions: this.permissions,
        subscription: this.subscription,
      });
    },

    async applyLoginData(data) {
      await this.resetUserScopedState();
      disconnectSocket();

      const user = this.buildUser(data);
      await this.persistActiveSession({
        token: data.token,
        refreshToken: data.refresh_token || null,
        user,
        permissions: data.permissions || [],
        subscription: data.subscription || null,
      });
      await this.saveCurrentAccount(data.refresh_token || null);

      if (data.organization) {
        await ProfileService.saveUserAndOrganization(data, data.organization);
      }
    },

    async loadSavedAccounts() {
      this.savedAccounts = await getSavedAccounts();
      return this.savedAccounts;
    },

    async switchAccount(userId) {
      if (!networkService.isConnected() || this.isImpersonating) return false;

      const account = this.savedAccounts.find(
        (item) => String(item.user?.id) === String(userId),
      );
      if (!account || String(account.user.id) === String(this.user?.id)) {
        return false;
      }

      this.isLoading = true;
      const previousAccount = {
        token: this.token,
        refreshToken: await getRefreshToken(),
        user: { ...this.user },
        permissions: [...this.permissions],
        subscription: this.subscription,
      };
      try {
        await this.saveCurrentAccount();
        await this.resetUserScopedState();
        disconnectSocket();
        await this.persistActiveSession({
          token: account.token,
          refreshToken: account.refreshToken,
          user: account.user,
          permissions: account.permissions,
          subscription: account.subscription,
        });
        this._lastMeCall = 0;
        const sessionIsValid = await this.me(true);
        if (
          sessionIsValid !== true ||
          !this.token ||
          String(this.user?.id) !== String(userId)
        ) {
          throw new Error("Saved account session is no longer valid");
        }
        await this.saveCurrentAccount();
        this.triggerInitialSync("account-switch");
        return true;
      } catch (error) {
        this.savedAccounts = await removeSavedAccount(userId);
        await this.persistActiveSession(previousAccount);
        this._lastMeCall = 0;
        await router.replace(
          previousAccount.user.role === "admin" ? "/admin" : "/",
        );
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    async removeAccount(userId) {
      if (String(userId) === String(this.user?.id)) return false;
      this.savedAccounts = await removeSavedAccount(userId);
      return true;
    },

    async resetUserScopedState() {
      const [
        { useReportStore },
        { useResponseReportStore },
        { useWorkLogStore },
        { useSupervisionReportStore },
        { useMeetingSummaryStore },
        { useFoldersStore },
        { default: organizationFolderSyncService },
      ] = await Promise.all([
        import("@/stores/report"),
        import("@/stores/responseReport"),
        import("@/stores/workLog"),
        import("@/stores/supervisionReport"),
        import("@/stores/meetingSummary"),
        import("@/stores/folders"),
        import("@/services/OrganizationFolderSyncService"),
      ]);

      useReportStore().$patch({
        currentReport: null,
        reports: [],
        issues: [],
        reportCategories: [],
        currentCategory: null,
        error: null,
      });
      useResponseReportStore().$patch({
        currentReport: null,
        claims: [],
        pdfPageImages: [],
        reports: [],
      });
      useWorkLogStore().$patch({ currentWorkLog: null, workLogs: [] });
      useSupervisionReportStore().$patch({
        currentReport: null,
        reports: [],
      });
      useMeetingSummaryStore().$patch({
        currentReport: null,
        reports: [],
      });
      useFoldersStore().$reset();
      organizationFolderSyncService.resetSession();
    },

    async initAuth() {
      console.log("[Auth.initAuth] Starting...");
      await this.loadSavedAccounts();
      const token = await getToken();
      if (token) {
        this.token = token;

        // ╫ÿ╫ó╫Ö╫á╫¬ ╫á╫¬╫ò╫á╫Ö ╫ö╫₧╫⌐╫¬╫₧╫⌐ ╫ò╫ö╫₧╫á╫ò╫Ö ╫ö╫⌐╫₧╫ò╫¿╫Ö╫¥
        const savedUser = await getUser();
        const savedSubscription = await getSubscription();

        if (savedUser) {
          this.user = savedUser;
          console.log(
            "[Auth.initAuth] Γ£à User loaded:",
            savedUser.email,
            "| role:",
            savedUser.role,
            "| pdf_usage:",
            savedUser.pdf_usage ? savedUser.pdf_usage.plan_name : "null",
          );
        } else {
          console.log("[Auth.initAuth] ΓÜá∩╕Å No saved user found");
        }
        if (savedSubscription) {
          this.subscription = savedSubscription;
          console.log(
            "[Auth.initAuth] Γ£à Subscription loaded:",
            savedSubscription.plan?.name ||
              savedSubscription.status ||
              "unknown",
          );
        } else {
          console.log("[Auth.initAuth] ΓÜá∩╕Å No saved subscription found");
        }

        // ╫ÿ╫ó╫Ö╫á╫¬ ╫ö╫¿╫⌐╫É╫ò╫¬ ╫É╫¿╫Æ╫ò╫á╫Ö╫ò╫¬ ╫₧╫ö╫É╫ù╫í╫ò╫ƒ ╫ö╫₧╫º╫ò╫₧╫Ö
        const savedPermissions = await getPermissions();
        if (savedPermissions.length > 0) {
          this.permissions = savedPermissions;
          console.log(
            `[Auth.initAuth] Γ£à Permissions loaded from storage: ${savedPermissions.length} permissions`,
          );
        }

        await this.saveCurrentAccount();

        // Restore impersonation state
        const impersonationData = localStorage.getItem("impersonation");
        if (impersonationData) {
          try {
            const parsed = JSON.parse(impersonationData);
            this.isImpersonating = true;
            this.originalAdminToken = parsed.adminToken;
            this.originalAdminUser = parsed.adminUser;
            console.log("[Auth.initAuth] Γ£à Impersonation state restored");
          } catch (e) {
            localStorage.removeItem("impersonation");
          }
        }
      } else {
        console.log("[Auth.initAuth] No token found ΓÇö not authenticated");
      }
    },
    async me(force = false) {
      if (!this.token) return;
      if (!networkService.isConnected()) {
        console.log("[Auth.me] Offline ΓÇö skipping server fetch");
        return null;
      }
      // throttle: ╫£╫É ╫Ö╫ò╫¬╫¿ ╫₧╫ñ╫ó╫¥ ╫É╫ù╫¬ ╫æ-15 ╫⌐╫á╫Ö╫ò╫¬ ╫É╫£╫É ╫É╫¥ force=true
      // (15s ╫₧╫É╫ñ╫⌐╫¿ ╫Æ╫Ö╫£╫ò╫Ö ╫⌐╫Ö╫á╫ò╫Ö ╫ö╫¿╫⌐╫É╫ò╫¬ ╫¬╫ò╫Ü ╫á╫Ö╫ò╫ò╫ÿ ╫É╫ù╫ô ╫É╫ù╫¿╫Ö ╫⌐╫Ö╫á╫ò╫Ö)
      const now = Date.now();
      if (!force && now - this._lastMeCall < 15_000) {
        console.log("[Auth.me] Skipped ΓÇö called less than 15s ago");
        return;
      }
      this._lastMeCall = now;
      this.isLoading = true;
      try {
        console.log("[Auth.me] Fetching /api/user/permissions...");
        const response = await fetchApi("/api/user/permissions");
        if (response?.status === true && response?.message === "Success") {
          const data = response.data;

          console.log(
            `[Auth.me] Server returned ΓåÆ phone: ${data.phone} | phone_mobile: ${data.phone_mobile}`,
          );

          // update reactive objects safely
          this.user = {
            id: String(data.id || this.user.id),
            email: data.email || this.user.email,
            name: data.name || this.user.name,
            role: data.role || this.user.role,
            is_blocked: data.is_blocked || this.user.is_blocked,
            is_free: data.is_free || 0,
            organization_id: data.organization_id || this.user.organization_id,
            organization: data.organization || null,
            organization_logo: data.organization?.logo || null,
            organization_name: data.organization?.name || null,
            phone_mobile:
              data.phone_mobile || data.phone || this.user.phone_mobile || null,
            phone: data.phone || this.user.phone || null,
            website_url: data.website_url || null,
            is_owner: !!data.is_owner,
            organization_role: data.organization_role || null,
            // ╫⌐╫₧╫Ö╫¿╫¬ pdf_usage ╫ö╫º╫Ö╫Ö╫¥ ╫¢╫ô╫Ö ╫⌐╫£╫É ╫Ö╫É╫æ╫ô ╫æ╫Ö╫ƒ ╫º╫¿╫Ö╫É╫ò╫¬ me()
            pdf_usage: this.user.pdf_usage || null,
          };
          this.permissions = data.permissions || [];
          this.subscription = data.subscription || null;

          console.log(
            "[Auth.me] Γ£à User updated:",
            this.user.email,
            "| phone_mobile:",
            this.user.phone_mobile,
            "| phone:",
            this.user.phone,
            "| subscription:",
            this.subscription?.plan?.name || "none",
            "| pdf_usage preserved:",
            !!this.user.pdf_usage,
          );

          // ╫⌐╫₧╫Ö╫¿╫¬ ╫ö╫á╫¬╫ò╫á╫Ö╫¥ ╫£╫É╫ù╫í╫ò╫ƒ ╫₧╫É╫ò╫æ╫ÿ╫ù
          await saveUser(this.user);
          await saveSubscription(this.subscription);
          await savePermissions(this.permissions);
          await this.saveCurrentAccount();

          // ╫⌐╫₧╫Ö╫¿╫¬ ╫á╫¬╫ò╫á╫Ö ╫₧╫⌐╫¬╫₧╫⌐ ╫ò╫É╫¿╫Æ╫ò╫ƒ ╫æ-SQLite (users + organizations tables)
          try {
            await ProfileService.saveUserAndOrganization(
              data,
              data.organization || null,
            );
          } catch (e) {
            console.warn("[Auth.me] Failed to persist profile to SQLite:", e);
          }

          // disconnect if Trial subscription is done
          if (
            this.subscription?.plan?.name === "Trial" &&
            this.subscription?.status === "done"
          ) {
            return "/checkout";
          }
          return true;
        }
        return false;
      } catch (error) {
        this.logout();
        throw error;
      } finally {
        this.isLoading = false;
      }
    },

    async login(email, password) {
      this.isLoading = true;
      try {
        console.log("[Auth.login] Attempting login for:", email);
        const response = await fetchApi("/api/login", {
          method: "POST",
          data: { email, password },
        });

        if (response?.status === true && response?.message === "Success") {
          const data = response.data;
          await this.applyLoginData(data);

          console.log(
            "[Auth.login] Γ£à Login success:",
            data.email,
            "| phone_mobile:",
            data.phone_mobile,
            "| phone:",
            data.phone,
            "| org:",
            data.organization_id,
            "| subscription:",
            this.subscription?.plan?.name || "none",
          );

          // ╫⌐╫₧╫Ö╫¿╫¬ ╫ñ╫¿╫ÿ╫Ö ╫ö╫₧╫⌐╫¬╫₧╫⌐ ╫ò╫ö╫É╫¿╫Æ╫ò╫ƒ ╫æ-SQLite/localStorage ╫£╫ª╫ò╫¿╫Ü ╫É╫ò╫ñ╫£╫Ö╫Ö╫ƒ
          if (data.organization && password) {
            await ProfileService.saveUserAndOrganization(
              data,
              data.organization,
              password,
            );
            console.log(
              "[Auth.login] Γ£à Profile saved to SQLite (users + organizations tables)",
            );
          }

          // redirect to checkout if Trial subscription is done
          if (
            (this.subscription?.plan?.name === "Trial" &&
              this.subscription?.status === "done") ||
            this.subscription?.status === "non_renewing" ||
            this.subscription?.status === "payment_failed"
          ) {
            return "/checkout";
          }

          // ╫⌐╫£╫Ö╫ù╫¬ ╫É╫Ö╫¿╫ò╫ó ╫£╫í╫á╫¢╫¿╫ò╫ƒ ╫¿╫É╫⌐╫ò╫á╫Ö ╫æ╫¿╫º╫ó (╫£╫É ╫ù╫ò╫í╫¥ ╫É╫¬ ╫ö╫á╫Ö╫ò╫ò╫ÿ)
          this.triggerInitialSync();

          // normal redirect by role
          return this.user.role === "admin" ? "/admin" : "/";
        } else {
          return response;
        }
      } finally {
        this.isLoading = false;
      }
    },

    async logout() {
      const loggedOutUserId = this.user?.id;
      await this.resetUserScopedState();

      // If impersonating, clean up impersonation state
      if (this.isImpersonating) {
        this.isImpersonating = false;
        this.originalAdminToken = null;
        this.originalAdminUser = null;
        localStorage.removeItem("impersonation");
      }

      // Fire-and-forget server-side logout to revoke the refresh token
      try {
        const refreshToken = await getRefreshToken();
        if (refreshToken) {
          const { fetchApi } = await import("@/plugins/axios");
          fetchApi("/api/auth/logout", {
            method: "POST",
            data: { refresh_token: refreshToken },
          }).catch(() => {});
        }
      } catch (_) {}

      // ╫á╫Ö╫¬╫ò╫º ╫₧-Google Sign-In ╫É╫¥ ╫û╫ö ╫₧╫ò╫æ╫Ö╫Ö╫£
      if (Capacitor.isNativePlatform()) {
        try {
          const { SocialLogin } = await import("@capgo/capacitor-social-login");
          await SocialLogin.logout({ provider: "google" });
        } catch (error) {
          console.log("Google logout error:", error.message);
        }
      }

      this.token = null;
      this.user = {
        id: null,
        email: null,
        role: null,
        organization_id: null,
        organization: null,
      };
      this.permissions = [];
      this.subscription = null;

      await clearAllData();
      if (loggedOutUserId) {
        this.savedAccounts = await removeSavedAccount(loggedOutUserId);
      }

      // ╫á╫Ö╫º╫ò╫Ö ╫á╫¬╫ò╫á╫Ö ╫ö╫ñ╫¿╫ò╫ñ╫Ö╫£ ╫₧-SQLite/localStorage
      await ProfileService.clearProfile();

      // ╫á╫Ö╫¬╫ò╫º ╫₧-WebSocket
      disconnectSocket();

      // ╫É╫Ö╫ƒ ╫£╫ù╫ÿ╫ò╫ú ╫ó╫₧╫ò╫ô╫Ö╫¥ ╫ª╫Ö╫æ╫ò╫¿╫Ö╫Ö╫¥ (╫£╫₧╫⌐╫£ ╫ô╫ú ╫ö╫û╫₧╫á╫ö) ΓÇö ╫⌐╫¥ ╫ö╫₧╫⌐╫¬╫₧╫⌐ ╫₧╫₧╫⌐╫Ö╫Ü ╫É╫¬ ╫ö╫û╫¿╫Ö╫₧╫ö.
      // ╫₧╫⌐╫¬╫₧╫⌐╫Ö╫¥ ╫æ-window.location ╫⌐╫¬╫₧╫Ö╫ô ╫₧╫ô╫ò╫Ö╫º, ╫Æ╫¥ ╫æ╫û╫₧╫ƒ ╫É╫¬╫ù╫ò╫£ ╫£╫ñ╫á╫Ö ╫⌐╫ö-router ╫₧╫í╫Ö╫Ö╫¥ ╫£╫á╫ò╫ò╫ÿ.
      const currentPath =
        (typeof window !== "undefined" && window.location?.pathname) ||
        router.currentRoute.value?.fullPath ||
        "";
      // Public pages opened from a link (invitation, shared quote /q/, shared invoice /i/)
      // must stay open for visitors who are not signed in.
      if (["/invite/", "/q/", "/i/"].some((p) => currentPath.startsWith(p))) {
        // ╫á╫⌐╫É╫¿╫Ö╫¥ ╫æ╫ô╫ú ╫ö╫ö╫û╫₧╫á╫ö ╫æ╫₧╫ª╫æ ╫₧╫á╫ò╫¬╫º (╫Ö╫ò╫ª╫Æ ╫₧╫í╫Ü ╫ö╫¿╫⌐╫₧╫ö / ╫ö╫¬╫ù╫æ╫¿╫ò╫¬ ╫₧╫¬╫É╫Ö╫¥)
        return;
      }
      router.push("/login");
    },

    async updateUser(userData) {
      // ╫ó╫ô╫¢╫ò╫ƒ ╫á╫¬╫ò╫á╫Ö ╫ö╫₧╫⌐╫¬╫₧╫⌐ ╫æ-store ╫ò╫æ╫É╫ù╫í╫ò╫ƒ + ╫í╫á╫¢╫¿╫ò╫ƒ ╫£╫É╫ò╫ñ╫£╫Ö╫Ö╫ƒ
      this.user = {
        ...this.user,
        ...userData,
      };
      await saveUser(this.user);

      // ╫⌐╫₧╫Ö╫¿╫ö ╫Æ╫¥ ╫æ╫₧╫¢╫⌐╫Ö╫¿ (SQLite / localStorage) ╫ó╫¥ ╫É╫ò╫¬╫¥ ╫⌐╫₧╫ò╫¬ ╫⌐╫ô╫ò╫¬ ╫¢╫₧╫ò ╫æ╫⌐╫¿╫¬
      try {
        // Persist both user and organization data to local storage
        const organizationData =
          userData.organization || this.user.organization;
        await ProfileService.saveUserAndOrganization(
          this.user,
          organizationData || null,
        );
        console.log("Γ£à User profile synced to local storage");
      } catch (error) {
        console.warn("Failed to persist profile locally:", error);
      }
    },

    /**
     * Start impersonating a user (admin only)
     * Saves admin token/user, switches to target user
     */
    async startImpersonation(targetUserData) {
      await this.resetUserScopedState();

      // Save current admin state
      const adminToken = this.token;
      const adminUser = { ...this.user };

      // Store impersonation data in localStorage (not tokenStorage ΓÇö admin-only, web-only)
      localStorage.setItem(
        "impersonation",
        JSON.stringify({
          adminToken,
          adminUser,
        }),
      );

      // Switch to target user
      this.token = targetUserData.token;
      await saveToken(targetUserData.token);

      this.user = {
        id: String(targetUserData.id),
        email: targetUserData.email,
        name: targetUserData.name,
        role: targetUserData.role,
        is_free: targetUserData.is_free || 0,
        organization_id: targetUserData.organization_id || null,
        organization: targetUserData.organization || null,
        organization_logo: targetUserData.organization?.logo || null,
        organization_name: targetUserData.organization?.name || null,
        is_owner: !!targetUserData.is_owner,
        organization_role: targetUserData.organization_role || null,
      };
      this.permissions = targetUserData.permissions || [];
      this.subscription = targetUserData.subscription || null;
      this.isImpersonating = true;
      this.originalAdminToken = adminToken;
      this.originalAdminUser = adminUser;

      await saveUser(this.user);
      await saveSubscription(this.subscription);
      await savePermissions(this.permissions);

      console.log(
        "[Auth] Γ£à Impersonation started for user:",
        targetUserData.email,
      );
    },

    /**
     * Stop impersonating and return to admin session
     */
    async stopImpersonation() {
      if (!this.isImpersonating || !this.originalAdminToken) {
        console.warn("[Auth] Cannot stop impersonation ΓÇö not impersonating");
        return;
      }

      await this.resetUserScopedState();

      // Restore admin state
      this.token = this.originalAdminToken;
      await saveToken(this.originalAdminToken);

      this.user = { ...this.originalAdminUser };
      this.permissions = [];
      this.subscription = null;
      this.isImpersonating = false;
      this.originalAdminToken = null;
      this.originalAdminUser = null;

      localStorage.removeItem("impersonation");

      await saveUser(this.user);

      console.log("[Auth] Γ£à Impersonation stopped, admin session restored");

      // Refresh admin data from server
      this._lastMeCall = 0;
      await this.me(true);

      // Navigate back to admin users page
      router.push("/admin/users");
    },

    /**
     * ╫ö╫ñ╫ó╫£╫¬ ╫í╫á╫¢╫¿╫ò╫ƒ ╫¿╫É╫⌐╫ò╫á╫Ö ╫æ╫¿╫º╫ó
     * ╫⌐╫ò╫£╫ù ╫É╫Ö╫¿╫ò╫ó ╫Æ╫£╫ò╫æ╫£╫Ö ╫⌐-App.vue ╫₧╫É╫û╫Ö╫ƒ ╫£╫ò
     */
    triggerInitialSync(source = "regular-login") {
      window.dispatchEvent(
        new CustomEvent("auth:initial-sync-needed", {
          detail: { source },
        }),
      );
      console.log("[Auth] Initial sync event triggered");
    },
  },
});
