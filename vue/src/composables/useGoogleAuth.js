import { ref } from "vue";
import { useRouter } from "vue-router";
import { useI18n } from "vue-i18n";
import { useAuthStore } from "@/stores/auth";
import { useSnackbar } from "@/composables/useSnackbar";
import { fetchApi } from "@/plugins/axios";
import { Capacitor } from "@capacitor/core";
import { SocialLogin } from "@capgo/capacitor-social-login";

export function useGoogleAuth() {
  const router = useRouter();
  const { t } = useI18n();
  const authStore = useAuthStore();
  const { showSnackbar } = useSnackbar();
  const isLoading = ref(false);

  const GOOGLE_WEB_CLIENT_ID =
    "1007629425056-ikg9ic38tj1ii0efd0rvrcd9ig3uk168.apps.googleusercontent.com";
  const GOOGLE_IOS_CLIENT_ID =
    "1007629425056-5unvksum05qp6eaa7pkgm9jcdnh4pr79.apps.googleusercontent.com";

  async function handleGoogleToken(accessToken) {
    isLoading.value = true;
    try {
      const data = await fetchApi("api/auth/google/token", {
        method: "POST",
        data: { access_token: accessToken },
      });

      if (data.status && data.data) {
        await authStore.applyLoginData(data.data);

        // אם חסר טלפון נייד → השלמת פרופיל
        if (!data.data.phone_mobile && !data.data.phone && !authStore.isAdmin) {
          await router.push("/complete-profile");
          return;
        }

        // Navigate to home or admin (לא ממתינים לסנכרון)
        await router.push(authStore.isAdmin ? "/admin" : "/");

        // סנכרון ראשוני ברקע - לא חוסם את הניווט
        // הסנכרון יופעל אחרי שהמשתמש כבר בעמוד הבית
        triggerInitialSyncAfterLogin();
      } else {
        showSnackbar(data.message || t("login.error"), "error");
      }
    } catch (error) {
      console.error("Token verification error:", error);
      showSnackbar(t("login.error"), "error");
    } finally {
      isLoading.value = false;
    }
  }

  /**
   * הפעלת סנכרון ראשוני ברקע
   * מופעל על ידי window event כדי שהסנכרון יקרה אחרי הניווט
   */
  function triggerInitialSyncAfterLogin() {
    // שליחת אירוע גלובלי שמאזינים לו ב-App.vue או בעמוד הראשי
    window.dispatchEvent(
      new CustomEvent("auth:initial-sync-needed", {
        detail: { source: "google-oauth" },
      }),
    );
    console.log("[Google] Initial sync event triggered");
  }

  /**
   * ניקוי credentials קודמים מ-Credential Manager
   * קריטי בעת מעבר בין APK עם חתימות שונות (חנות vs debug)
   * מונע fallback לממשק הישן של Google Sign-In
   */
  async function clearGoogleCredentials() {
    try {
      console.log("[Google] Clearing cached credentials...");
      await SocialLogin.logout({ provider: "google" });
      console.log("[Google] ✓ Credentials cleared");
    } catch (error) {
      // Expected to fail if no previous session - non-fatal
      console.log("[Google] Clear credentials note:", error?.message);
    }
  }

  /**
   * ביצוע ניסיון התחברות עם Google
   * @param {Object} options - אופציות התחברות
   * @returns {Object} תוצאת ה-login
   */
  async function attemptGoogleLogin(options) {
    console.log(
      "[Google] Attempting login with options:",
      JSON.stringify(options, null, 2),
    );

    const result = await SocialLogin.login({
      provider: "google",
      options,
    });

    console.log("[Google] Login result:", JSON.stringify(result, null, 2));
    return result;
  }

  /**
   * חילוץ טוקן מתוצאת ההתחברות
   * @param {Object} result - תוצאת SocialLogin.login
   * @returns {string|null} הטוקן או null
   */
  function extractToken(result) {
    return (
      result?.result?.accessToken?.token ||
      result?.result?.accessToken ||
      result?.result?.idToken ||
      result?.accessToken?.token ||
      result?.accessToken ||
      result?.idToken ||
      null
    );
  }

  /**
   * התחברות עם Google
   *
   * התהליך:
   * 1. איפוס (logout) - ניקוי credentials מהזיכרון למניעת בעיות חתימה
   * 2. אתחול מחדש של הפרובידר
   * 3. ניסיון ראשון - bottom sheet עם חשבונות מורשים בלבד
   * 4. אם נכשל - ניסיון שני עם כל החשבונות (Graceful Degradation)
   *
   * מקור: https://github.com/Cap-go/capacitor-social-login
   */
  async function loginWithGoogle() {
    if (isLoading.value) return;
    isLoading.value = true;
    try {
      const isNative = Capacitor.isNativePlatform();

      if (isNative) {
        // Mobile (Capacitor) - use SocialLogin plugin
        const platform = Capacitor.getPlatform();
        console.log(`[Google] Platform: ${platform}`);

        // Step 1: Clear stale credentials (critical when switching between signed APKs)
        await clearGoogleCredentials();

        // Step 2: Re-initialize to ensure provider is registered
        console.log("[Google] Initializing provider...");
        try {
          await SocialLogin.initialize({
            google: {
              webClientId: GOOGLE_WEB_CLIENT_ID,
              iOSClientId: GOOGLE_IOS_CLIENT_ID,
              iOSServerClientId: GOOGLE_WEB_CLIENT_ID,
            },
          });
          console.log("[Google] Provider ready");
        } catch (initError) {
          console.warn(
            "[Google] Initialize warning (non-fatal):",
            initError?.message,
          );
        }

        // Step 3: Attempt login with Graceful Degradation
        console.log("[Google] Opening login...");
        try {
          // First attempt: bottom sheet with authorized accounts only (secure)
          let result;
          let retried = false;

          try {
            result = await attemptGoogleLogin({
              style: "bottom",
              filterByAuthorizedAccounts: true,
            });
          } catch (firstError) {
            const errMsg = firstError?.message || "";
            const errCode = firstError?.code || "";

            // User cancelled - don't retry
            if (
              errMsg.includes("popup_closed_by_user") ||
              errMsg.includes("User cancelled") ||
              errCode === 12501
            ) {
              console.log("[Google] User cancelled on first attempt");
              return;
            }

            // Error [16] or any credential error - retry with permissive options
            console.warn(
              `[Google] First attempt failed (${errMsg}), retrying with all accounts...`,
            );

            // Clear credentials again before retry
            await clearGoogleCredentials();

            retried = true;
            result = await attemptGoogleLogin({
              style: "bottom",
              filterByAuthorizedAccounts: false,
            });
          }

          const token = extractToken(result);

          if (token) {
            console.log(
              `[Google] ✓ Token found${
                retried ? " (after retry)" : ""
              }, sending to server...`,
            );
            await handleGoogleToken(token);
          } else {
            console.error("[Google] ✗ No token found in result");
            showSnackbar(t('auth.googleError'), "error");
          }
        } catch (error) {
          console.error("[Google] Login error:", error);
          console.error("[Google] Error details:", {
            message: error?.message,
            code: error?.code,
            name: error?.name,
          });

          const errorMessage = error?.message || "";
          const errorCode = error?.code || "";

          // User cancelled - silent
          if (
            errorMessage.includes("popup_closed_by_user") ||
            errorMessage.includes("User cancelled") ||
            errorCode === 12501
          ) {
            console.log("[Google] User cancelled");
            return;
          }

          // Any other error
          showSnackbar(t('auth.googleError'), "error");
        }
      } else {
        // Web - use Google Identity Services
        if (!window.google) {
          showSnackbar(t("auth.google.errors.sdkNotLoaded"), "error");
          return;
        }

        const client = window.google.accounts.oauth2.initTokenClient({
          client_id: GOOGLE_WEB_CLIENT_ID,
          scope: "openid email profile",
          callback: async (response) => {
            if (response.access_token) {
              await handleGoogleToken(response.access_token);
            }
          },
        });

        client.requestAccessToken();
      }
    } catch (error) {
      console.error("Google login error:", error);
      showSnackbar(t("auth.google.error"), "error");
    } finally {
      isLoading.value = false;
    }
  }

  return {
    loginWithGoogle,
    isLoading,
  };
}
