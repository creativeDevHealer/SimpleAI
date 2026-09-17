import { Capacitor } from '@capacitor/core'
import { Preferences } from '@capacitor/preferences'

/**
 * Locale policy
 * -------------
 * The end-user application runs in English / LTR.
 * The admin back-office stays in Hebrew / RTL.
 *
 * Locale and direction are therefore driven by the ROUTE, not by a single
 * boot-time preference. `resolveLocaleForRoute` is the single source of truth.
 */
export const APP_LOCALE = 'en'
export const ADMIN_LOCALE = 'he'

const RTL_LOCALES = ['he', 'ar']

export function isRtlLocale(lang) {
  return RTL_LOCALES.includes(lang)
}

/** Admin routes keep Hebrew; everything else is the English app. */
export function resolveLocaleForRoute(route) {
  const isAdmin =
    route?.meta?.requiresAdmin === true ||
    String(route?.path || '').startsWith('/admin')
  return isAdmin ? ADMIN_LOCALE : APP_LOCALE
}

export async function saveLanguage(lang) {
  localStorage.setItem('language', lang)
  if (Capacitor.isNativePlatform()) {
    await Preferences.set({ key: 'language', value: lang })
  }
}

export function updateDirection(lang) {
  const dir = isRtlLocale(lang) ? 'rtl' : 'ltr'
  document.documentElement.setAttribute('dir', dir)
  document.documentElement.setAttribute('lang', lang)
  document.body.classList.remove('rtl', 'ltr')
  document.body.classList.add(dir)
}

export async function loadLanguage() {
  let lang = localStorage.getItem('language')
  if (!lang && Capacitor.isNativePlatform()) {
    const { value } = await Preferences.get({ key: 'language' })
    lang = value
  }
  return lang || APP_LOCALE
}
