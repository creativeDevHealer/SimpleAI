/**
 * המרת נתיב תמונה לכתובת מלאה (לוגו, תמונה, וכו')
 * @param {string} imgPath - הנתיב של התמונה
 * @returns {string} - כתובת מלאה
 */
export function getImgUrl(imgPath) {
  return getFullUrl(imgPath);
}
// src/utils/urlHelper.js
import { baseURL } from "@/plugins/axios";

/**
 * המרת URL יחסי לכתובת מלאה
 * @param {string} path - הנתיב היחסי (למשל: /uploads/avatars/...)
 * @returns {string} - כתובת מלאה
 */
export function getFullUrl(path) {
  if (!path) return "";

  // אם זה כבר URL מלא, להחזיר אותו כמו שהוא
  if (path.startsWith("http://") || path.startsWith("https://")) {
    return path;
  }

  // אם זה base64 data URI, להחזיר כמו שהוא
  if (path.startsWith("data:")) {
    return path;
  }

  // אם זה נתיב יחסי שמתחיל ב-/, לחבר עם baseURL
  if (path.startsWith("/")) {
    const cleanPath = path.slice(1);
    return `${baseURL}${cleanPath}`;
  }

  // אם זה נתיב שמתחיל ב-assets או logos, להוסיף /
  if (path.startsWith("assets/") || path.startsWith("logos/")) {
    return `${baseURL}${path}`;
  }

  // אם זה נתיב לוגו ארגון (logo/organizations/...) צריך להוסיף uploads/
  if (path.startsWith("logo/")) {
    return `${baseURL}uploads/${path}`;
  }

  // אם זה נתיב יחסי אחר (לדוגמה: reports/5/issues/6/photo.jpg)
  // מוסיפים את ה-baseURL
  if (!path.includes("://")) {
    return `${baseURL}${path}`;
  }

  // ברירת מחדל - מחזיר כמו שהוא
  return path;
}
