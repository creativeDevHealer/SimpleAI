import { t } from '@/plugins/i18n'
import { ref } from "vue";
import { useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import { useSnackbar } from "@/composables/useSnackbar";
import { fetchApi } from "@/plugins/axios";
import { Capacitor } from "@capacitor/core";
import { SocialLogin } from "@capgo/capacitor-social-login";
import { SignInWithApple } from "@capacitor-community/apple-sign-in";
import { appConfig } from "@/config/env";

export function useAppleAuth() {
  const router = useRouter();
  const authStore = useAuthStore();
  const { showSnackbar } = useSnackbar();
  const isLoading = ref(false);

  const APPLE_CLIENT_ID = appConfig.apple.clientIdApp;
  const APPLE_CLIENT_ID_WEB = appConfig.apple.clientIdWeb;
  const APPLE_REDIRECT_URL = appConfig.apple.callbackURL;

  /**
   * הפעלת סנכרון ראשוני ברקע
   * מופעל על ידי window event כדי שהסנכרון יקרה אחרי הניווט
   */
  function triggerInitialSyncAfterLogin() {
    // שליחת אירוע גלובלי שמאזינים לו ב-App.vue או בעמוד הראשי
    window.dispatchEvent(
      new CustomEvent("auth:initial-sync-needed", {
        detail: { source: "apple-oauth" },
      }),
    );
    console.log("[Apple] Initial sync event triggered");
  }

  async function handleAppleToken(idToken, user, type = "app") {
    isLoading.value = true;
    try {
      console.log("[Apple] handleAppleToken called with:", {
        idToken: idToken,
        idTokenType: typeof idToken,
        idTokenLength: idToken?.length,
        user: user,
        userType: typeof user,
        type: type,
      });

      const payload = {
        id_token: idToken,
        user: user,
        type: type, // "app" (iOS native) | "web" (browser)
      };

      console.log(
        "[Apple] Sending payload to server:",
        JSON.stringify(payload),
      );
      console.log("[Apple] Request URL: api/auth/apple/token");

      const data = await fetchApi("api/auth/apple/token", {
        method: "POST",
        data: payload,
      });

      console.log("[Apple] Server response:", data);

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
        triggerInitialSyncAfterLogin();
      } else {
        showSnackbar(data.message || t('auth.loginError'), "error");
      }
    } catch (error) {
      console.error("Apple token verification error:", error);
      showSnackbar(t('auth.loginError'), "error");
    } finally {
      isLoading.value = false;
    }
  }

  async function loginWithApple(state = "login") {
    if (isLoading.value) return;
    isLoading.value = true;
    try {
      // If state is an event object (from Vue click), use default "login"
      if (typeof state === "object" && state.isTrusted !== undefined) {
        state = "login";
      }

      console.log("[Apple] loginWithApple called", { state });
      const isNative = Capacitor.isNativePlatform();
      const platform = Capacitor.getPlatform();

      console.log("[Apple] Platform info", { isNative, platform });

      if (isNative) {
        // iOS: Use native SignInWithApple plugin
        if (platform === "ios") {
          try {
            console.log("[Apple][iOS] Calling SignInWithApple.authorize...");
            console.log("[Apple][iOS] Using clientId:", APPLE_CLIENT_ID);
            const result = await SignInWithApple.authorize({
              clientId: APPLE_CLIENT_ID,
              scopes: "email name",
              state: state,
              nonce: "nonce",
            });

            console.log("[Apple][iOS] authorize result:", result);
            console.log(
              "[Apple][iOS] Full result stringified:",
              JSON.stringify(result, null, 2),
            );

            const idToken = result.response?.identityToken;
            console.log("[Apple][iOS] Extracted identityToken:", {
              token: idToken,
              tokenType: typeof idToken,
              tokenLength: idToken?.length,
              hasResponseObject: !!result.response,
              responseKeys: result.response ? Object.keys(result.response) : [],
            });

            const user = result.response?.user
              ? {
                  name: {
                    firstName: result.response.givenName,
                    lastName: result.response.familyName,
                  },
                  email: result.response.email,
                }
              : null;

            if (idToken) {
              console.log("[Apple][iOS] identityToken received");
              await handleAppleToken(idToken, user, "app");
            } else {
              console.warn("[Apple][iOS] identityToken missing", {
                response: result.response,
              });
              showSnackbar(t('auth.appleError'), "error");
            }
          } catch (error) {
            console.error("Apple login error (iOS):", error);
            console.error("[Apple][iOS] Error details:", {
              message: error?.message,
              code: error?.code,
              name: error?.name,
            });
            if (error.code !== 1001) {
              // 1001 = user cancelled
              showSnackbar(t('auth.appleError'), "error");
            }
          }
        }
        // Android: Use SocialLogin with Web OAuth + Deep Link
        else if (platform === "android") {
          // Re-initialize before every login attempt to reset any stuck "Last call is not null" state
          try {
            await SocialLogin.initialize({
              apple: {
                clientId: APPLE_CLIENT_ID,
                redirectUrl: appConfig.apple.callbackURL,
              },
            });
          } catch (initError) {
            console.warn("[Apple][Android] Re-initialize warning:", initError);
          }

          // לא ממתינים — האפליקציה עוברת לרקע, התוצאה מגיעה via Deep Link ב-App.vue
          SocialLogin.login({
            provider: "apple",
            options: {
              scopes: ["email", "name"],
            },
          }).catch((error) => {
            console.error("Apple login error (Android):", error);
            if (
              error.message !== "popup_closed_by_user" &&
              error.code !== "1001" &&
              !error.message?.includes("Last call is not null")
            ) {
              showSnackbar(t('auth.appleError'), "error");
            }
          });
          console.log(
            "[Apple][Android] SocialLogin.login triggered (browser opening...)",
          );
        }
      } else {
        // Web - use Apple JS SDK
        if (!window.AppleID) {
          console.warn("[Apple][Web] AppleID SDK not loaded");
          showSnackbar(t('auth.appleSdkNotLoaded'), "error");
          return;
        }

        console.log("[Apple][Web] Initializing AppleID SDK...");
        await window.AppleID.auth.init({
          clientId: APPLE_CLIENT_ID_WEB,
          scope: "name email",
          redirectURI: APPLE_REDIRECT_URL,
          usePopup: true,
        });

        console.log("[Apple][Web] Calling AppleID.auth.signIn...");
        const data = await window.AppleID.auth.signIn();

        console.log("[Apple][Web] signIn result:", data);

        if (data.authorization) {
          await handleAppleToken(data.authorization.id_token, data.user, "web");
        }
      }
    } catch (error) {
      console.error("Apple login error:", error);
      console.error("[Apple] Error details:", {
        message: error?.message,
        code: error?.code,
        name: error?.name,
      });
      if (error.error !== "popup_closed_by_user") {
        showSnackbar(t('auth.appleError'), "error");
      }
    } finally {
      isLoading.value = false;
    }
  }

  return {
    loginWithApple,
    isLoading,
  };
}
