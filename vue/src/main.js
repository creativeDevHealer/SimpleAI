import { createApp } from "vue";
import "./style.css";
import App from "./App.vue";
import { createPinia } from "pinia";

import router from "./router";

import {
  loadLanguage,
  resolveLocaleForRoute,
  updateDirection,
} from "./utils/language";
import { initAppLanguage } from "./composables/useAppLanguage";

import createMyVuetify from "./plugins/vuetify";
import i18n from "./plugins/i18n";

// Import global components
import BrandButton from "./components/BrandButton.vue";

import { keyboardHandler } from "./utils/keyboardHandler";

// Import auth store to initialize token from storage
import { useAuthStore } from "./stores/auth";
import { Capacitor } from "@capacitor/core";
import databaseService from "./services/DatabaseService";

const app = createApp(App);
const pinia = createPinia();

app.use(i18n);
app.use(router);
app.use(pinia);

// Register global components
app.component("BrandButton", BrandButton);

async function initLanguage() {
  // The app follows the language chosen in Settings (English by default);
  // only the admin back-office is always Hebrew/RTL. The initial locale is
  // resolved from the entry URL and the saved preference together, so a deep
  // link straight into /admin renders correctly on first paint, with no flash
  // of the wrong direction.
  await router.isReady();
  let preferred = await loadLanguage();
  const lang = resolveLocaleForRoute(router.currentRoute.value, preferred);
  i18n.global.locale.value = lang;
  updateDirection(lang);

  const vuetify = createMyVuetify(lang);

  const applyLocale = (next) => {
    if (i18n.global.locale.value === next) return;
    i18n.global.locale.value = next;
    vuetify.locale.current.value = next;
    updateDirection(next);
  };

  // Keep i18n, Vuetify and the document direction in step with the route.
  router.afterEach((to) => {
    applyLocale(resolveLocaleForRoute(to, preferred));
  });

  // Settings switches the language for the app; admin screens stay Hebrew, so
  // the new choice is applied only when the user isn't inside /admin.
  initAppLanguage(preferred, (next) => {
    preferred = next;
    applyLocale(resolveLocaleForRoute(router.currentRoute.value, preferred));
  });

  app.use(vuetify);

  // אתחול DB מקומי לפני כל דבר אחר (Native בלבד)
  if (Capacitor.isNativePlatform()) {
    try {
      await databaseService.initialize();
      console.log("[main] Database initialized");
    } catch (e) {
      console.error("[main] Database initialization failed:", e);
    }
  }

  // Initialize auth token from storage
  const authStore = useAuthStore();
  await authStore.initAuth();

  app.mount("#app");

  // אתחול מטפל המקלדת עבור iOS/Android - אחרי שה-DOM נטען
  keyboardHandler.initializeForIOS();
}

initLanguage();
