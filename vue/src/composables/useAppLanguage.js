import { computed, ref } from "vue";

import {
  APP_LOCALE,
  SUPPORTED_APP_LOCALES,
  saveLanguage,
} from "../utils/language";

/**
 * The user's chosen app language.
 *
 * The state lives at module scope so every screen sees the same value, while
 * the work of applying a language — i18n, Vuetify and the document direction —
 * stays in main.js, which owns the Vuetify instance. main.js registers that
 * work once via `initAppLanguage`; components only call `setLanguage`.
 */
const preferredLanguage = ref(APP_LOCALE);
let applyLanguage = null;

export function initAppLanguage(initial, apply) {
  preferredLanguage.value = SUPPORTED_APP_LOCALES.includes(initial)
    ? initial
    : APP_LOCALE;
  applyLanguage = apply;
}

export function useAppLanguage() {
  /** Switch the whole app to `lang` and remember the choice. */
  async function setLanguage(lang) {
    if (!SUPPORTED_APP_LOCALES.includes(lang)) return;
    if (lang === preferredLanguage.value) return;

    preferredLanguage.value = lang;
    await saveLanguage(lang);
    applyLanguage?.(lang);
  }

  return {
    language: computed(() => preferredLanguage.value),
    availableLanguages: SUPPORTED_APP_LOCALES,
    setLanguage,
  };
}
