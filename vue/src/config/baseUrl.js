import { Capacitor } from "@capacitor/core";
import { appConfig } from "@/config/env";

/**
 * מחזיר את ה-baseURL לפי הסביבה שהוגדרה ב-vue/.env.local
 */
export function getBaseUrl() {
  return appConfig.baseURL;
}

/**
 * מחזיר את ה-WebSocket URL המתאים
 */
export function getSocketUrl() {
  return getBaseUrl();
}

/**
 * מחזיר את ה-API baseURL (ללא סלאש סופי)
 */
export function getApiBaseUrl() {
  return getBaseUrl().replace(/\/$/, "");
}

/**
 * בדיקה האם זו אפליקציית Native
 */
export function isNativeApp() {
  return Capacitor.isNativePlatform();
}
