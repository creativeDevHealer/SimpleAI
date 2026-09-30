import { Capacitor } from '@capacitor/core'
import { Preferences } from '@capacitor/preferences'

/**
 * Locale policy
 * -------------
 * The end-user application defaults to English / LTR, and each user can switch
 * it to Hebrew / RTL from Settings — the whole app moves together, rather than
 * mixing languages on one screen.
 * The admin back-office always stays in Hebrew / RTL, whatever the user picked.
 *
 * Locale and direction are therefore resolved from the ROUTE plus the user's
 * saved preference; `resolveLocaleForRoute` is the single source of truth.
 */
export const APP_LOCALE = 'en'
export const ADMIN_LOCALE = 'he'

/** Languages a user can choose for the app itself. */
export const SUPPORTED_APP_LOCALES = ['en', 'he']

const RTL_LOCALES = ['he', 'ar']

export function isRtlLocale(lang) {
  return RTL_LOCALES.includes(lang)
}

/**
 * Admin routes keep Hebrew; everything else follows the user's chosen language.
 *
 * @param {object} route            the route being entered
 * @param {string} [preferred]      the user's saved app language
 */
export function resolveLocaleForRoute(route, preferred = APP_LOCALE) {
  const isAdmin =
    route?.meta?.requiresAdmin === true ||
    String(route?.path || '').startsWith('/admin')
  if (isAdmin) return ADMIN_LOCALE
  return SUPPORTED_APP_LOCALES.includes(preferred) ? preferred : APP_LOCALE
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
  let lang = null
  try {
    lang = localStorage.getItem('language')
  } catch {
    // Private browsing or blocked site data: fall back to the default.
  }
  if (!lang && Capacitor.isNativePlatform()) {
    const { value } = await Preferences.get({ key: 'language' })
    lang = value
  }
  return SUPPORTED_APP_LOCALES.includes(lang) ? lang : APP_LOCALE
}
