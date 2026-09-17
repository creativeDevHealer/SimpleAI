import { createI18n } from "vue-i18n";

import en from "../locales/en.json";
import he from "../locales/he.json";
import { APP_LOCALE } from "../utils/language";

/**
 * Single i18n instance, shared by the Vue app and by plain modules
 * (services, stores, composables) that have no component context and
 * therefore cannot call `useI18n()`.
 */
const i18n = createI18n({
  legacy: false,
  globalInjection: true,
  locale: APP_LOCALE,
  fallbackLocale: APP_LOCALE,
  messages: { en, he },
});

/** Translate from outside a component. Mirrors the `t` from `useI18n()`. */
export function t(key, ...args) {
  return i18n.global.t(key, ...args);
}

export function setLocale(lang) {
  i18n.global.locale.value = lang;
}

export function currentLocale() {
  return i18n.global.locale.value;
}

export default i18n;
