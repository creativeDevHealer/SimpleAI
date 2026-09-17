/**
 * FileStorageService - שירות אחסון תמונות במערכת הקבצים של המכשיר
 *
 * מטרה: החלפת אחסון Base64 ב-SQLite בקבצים פיזיים במכשיר
 *
 * יתרונות:
 * - חוסך GB של זיכרון ב-SQLite (base64 = 1.37x מגודל הקובץ)
 * - Push מהיר — JSON payload לא כולל תמונות
 * - Display ישיר — WebView טוען מנתיב מקומי (ללא decode)
 * - OOM מנוטרל — אין base64 ענקיים בזיכרון
 *
 * מבנה תיקיות:
 * Directory.Data/simpleai/
 * ├── issues/           # issue_images
 * │   ├── {uuid}.jpg
 * │   └── original_{uuid}.jpg
 * ├── standards/        # issue_standards
 * │   └── {uuid}.jpg
 * └── global-standards/ # global_standards
 *     └── {uuid}.jpg
 *
 * Web fallback: כל הפונקציות מחזירות null (web משתמש ב-server URLs)
 */

import { Capacitor } from "@capacitor/core";

let Filesystem, Directory, Encoding;

const BASE_DIR = "simpleai";

class FileStorageService {
  constructor() {
    this.isNative = Capacitor.isNativePlatform();
    this.initialized = false;
    this._baseUri = null; // cached base URI for sync display URL
  }

  /**
   * טעינה עצלה של Filesystem plugin (רק על מובייל)
   */
  async _ensureFilesystem() {
    if (!this.isNative) return false;
    if (Filesystem) return true;

    try {
      const mod = await import("@capacitor/filesystem");
      Filesystem = mod.Filesystem;
      Directory = mod.Directory;
      Encoding = mod.Encoding;
      return true;
    } catch (e) {
      console.error("[FileStorage] Failed to load Filesystem plugin:", e);
      this.isNative = false;
      return false;
    }
  }

  /**
   * אתחול — יצירת תיקיות בסיס
   */
  async initialize() {
    if (this.initialized) return;
    if (!(await this._ensureFilesystem())) return;

    const folders = [
      `${BASE_DIR}/issues`,
      `${BASE_DIR}/standards`,
      `${BASE_DIR}/global-standards`,
      `${BASE_DIR}/response-reports`,
    ];

    for (const folder of folders) {
      try {
        await Filesystem.mkdir({
          path: folder,
          directory: Directory.Data,
          recursive: true,
        });
      } catch (e) {
        // תיקייה כבר קיימת — OK
        if (!e.message?.includes("exists")) {
          console.warn(`[FileStorage] mkdir ${folder}:`, e.message);
        }
      }
    }

    // Cache base URI for sync getDisplayUrl
    try {
      const uriResult = await Filesystem.getUri({
        path: BASE_DIR,
        directory: Directory.Data,
      });
      this._baseUri = uriResult.uri;
    } catch (e) {
      console.warn("[FileStorage] Failed to cache base URI:", e);
    }

    this.initialized = true;
    console.log("[FileStorage] Initialized successfully");
  }

  /**
   * שמירת תמונה מ-base64 לקובץ פיזי
   *
   * @param {string} base64DataUri - מחרוזת data:image/jpeg;base64,...
   * @param {string} folder - תיקייה (issues / standards / global-standards)
   * @param {string} filename - שם קובץ (uuid.jpg)
   * @returns {Promise<string|null>} נתיב יחסי (simpleai/issues/uuid.jpg) או null
   */
  async saveImage(base64DataUri, folder, filename) {
    if (!this.isNative) return null;
    await this.initialize();

    try {
      // הסרת prefix — Filesystem.writeFile מקבל raw base64 בלבד
      const rawBase64 = base64DataUri.replace(/^data:image\/\w+;base64,/i, "");

      const relativePath = `${BASE_DIR}/${folder}/${filename}`;

      await Filesystem.writeFile({
        path: relativePath,
        data: rawBase64,
        directory: Directory.Data,
        recursive: true,
      });

      console.log(`[FileStorage] Saved: ${relativePath}`);
      return relativePath;
    } catch (e) {
      console.error(`[FileStorage] Save failed (${folder}/${filename}):`, e);
      return null;
    }
  }

  /**
   * קריאת תמונה כ-base64 data URI
   * משמש רק לעורך תמונות (canvas) ולשליחה לשרת
   *
   * @param {string} relativePath - נתיב יחסי (simpleai/issues/uuid.jpg)
   * @returns {Promise<string|null>} data:image/jpeg;base64,... או null
   */
  async readAsBase64(relativePath) {
    if (!this.isNative || !relativePath) return null;
    await this.initialize();

    try {
      const result = await Filesystem.readFile({
        path: relativePath,
        directory: Directory.Data,
      });

      // result.data הוא raw base64 (ללא prefix)
      const data = result.data;

      // אם כבר יש prefix (גרסאות ישנות) — החזר כמו שזה
      if (typeof data === "string" && data.startsWith("data:")) {
        return data;
      }

      // הוסף prefix
      return `data:image/jpeg;base64,${data}`;
    } catch (e) {
      console.error(`[FileStorage] Read failed (${relativePath}):`, e);
      return null;
    }
  }

  /**
   * קריאת תמונה כ-Blob — לשליחה בינארית (multipart/form-data)
   *
   * @param {string} relativePath - נתיב יחסי
   * @returns {Promise<Blob|null>}
   */
  async readAsBlob(relativePath) {
    if (!this.isNative || !relativePath) return null;

    try {
      const base64Uri = await this.readAsBase64(relativePath);
      if (!base64Uri) return null;

      return this._base64ToBlob(base64Uri);
    } catch (e) {
      console.error(`[FileStorage] ReadAsBlob failed (${relativePath}):`, e);
      return null;
    }
  }

  /**
   * המרת base64 data URI ל-Blob
   * @param {string} dataUri
   * @returns {Blob}
   */
  _base64ToBlob(dataUri) {
    const parts = dataUri.split(",");
    const mime = parts[0].match(/:(.*?);/)?.[1] || "image/jpeg";
    const raw = atob(parts[1]);
    const arr = new Uint8Array(raw.length);
    for (let i = 0; i < raw.length; i++) {
      arr[i] = raw.charCodeAt(i);
    }
    return new Blob([arr], { type: mime });
  }

  /**
   * קבלת URL להצגה ב-WebView (תג <img src>)
   * משתמש ב-Capacitor.convertFileSrc לקבלת נתיב בטוח
   *
   * @param {string} relativePath - נתיב יחסי (simpleai/issues/uuid.jpg)
   * @returns {Promise<string|null>} URL להצגה או null
   */
  async getDisplayUrl(relativePath) {
    if (!this.isNative || !relativePath) return null;
    await this.initialize();

    try {
      const result = await Filesystem.getUri({
        path: relativePath,
        directory: Directory.Data,
      });

      // convertFileSrc ממיר file:// ל-capacitor://localhost/_capacitor_file_/...
      return Capacitor.convertFileSrc(result.uri);
    } catch (e) {
      console.error(`[FileStorage] getDisplayUrl failed (${relativePath}):`, e);
      return null;
    }
  }

  /**
   * קבלת URL להצגה — גרסה סינכרונית (משתמש ב-cached base URI)
   * מהיר יותר — לא צריך await — מתאים ל-computed/template
   *
   * @param {string} relativePath
   * @returns {string|null}
   */
  getDisplayUrlSync(relativePath) {
    if (!this.isNative || !relativePath || !this._baseUri) return null;

    try {
      // _baseUri = file:///data/data/com.simpleai.app/files/simpleai
      // relativePath = simpleai/issues/uuid.jpg
      // Need: file:///data/data/com.simpleai.app/files/simpleai/issues/uuid.jpg
      const subPath = relativePath.replace(`${BASE_DIR}/`, "");
      const fullUri = `${this._baseUri}/${subPath}`;
      return Capacitor.convertFileSrc(fullUri);
    } catch (e) {
      return null;
    }
  }

  /**
   * מחיקת תמונה
   *
   * @param {string} relativePath
   * @returns {Promise<boolean>}
   */
  async deleteImage(relativePath) {
    if (!this.isNative || !relativePath) return false;
    await this.initialize();

    try {
      await Filesystem.deleteFile({
        path: relativePath,
        directory: Directory.Data,
      });
      console.log(`[FileStorage] Deleted: ${relativePath}`);
      return true;
    } catch (e) {
      // קובץ לא קיים — OK
      console.warn(`[FileStorage] Delete failed (${relativePath}):`, e.message);
      return false;
    }
  }

  /**
   * בדיקה אם קובץ קיים
   *
   * @param {string} relativePath
   * @returns {Promise<boolean>}
   */
  async exists(relativePath) {
    if (!this.isNative || !relativePath) return false;

    try {
      await Filesystem.stat({
        path: relativePath,
        directory: Directory.Data,
      });
      return true;
    } catch {
      return false;
    }
  }

  /**
   * העתקת תמונה (לשכפול דוח)
   *
   * @param {string} srcPath - נתיב מקור
   * @param {string} destPath - נתיב יעד
   * @returns {Promise<boolean>}
   */
  async copyImage(srcPath, destPath) {
    if (!this.isNative || !srcPath || !destPath) return false;
    await this.initialize();

    try {
      await Filesystem.copy({
        from: srcPath,
        to: destPath,
        directory: Directory.Data,
        toDirectory: Directory.Data,
      });
      console.log(`[FileStorage] Copied: ${srcPath} → ${destPath}`);
      return true;
    } catch (e) {
      console.error(`[FileStorage] Copy failed:`, e);
      return false;
    }
  }

  /**
   * הורדת תמונה מ-URL ושמירה כקובץ
   *
   * @param {string} url - URL להורדה (server URL)
   * @param {string} folder - תיקייה (issues / standards / global-standards)
   * @param {string} filename - שם קובץ
   * @returns {Promise<string|null>} נתיב יחסי או null
   */
  async downloadAndSave(url, folder, filename) {
    if (!this.isNative || !url) return null;

    try {
      // אם URL הוא יחסי — הוסף base
      let fullUrl = url;
      if (url.startsWith("/")) {
        const { getImgUrl } = await import("@/utils/urlHelper");
        fullUrl = getImgUrl(url);
      }

      const response = await fetch(fullUrl);
      if (!response.ok) throw new Error(`HTTP ${response.status}`);

      const blob = await response.blob();

      // Blob → base64
      const base64 = await new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onloadend = () => resolve(reader.result);
        reader.onerror = reject;
        reader.readAsDataURL(blob);
      });

      return await this.saveImage(base64, folder, filename);
    } catch (e) {
      console.error(
        `[FileStorage] Download failed (${url} → ${folder}/${filename}):`,
        e,
      );
      return null;
    }
  }

  /**
   * בדיקה אם נתיב הוא קובץ מקומי (שנשמר ע"י FileStorageService)
   * @param {string} path
   * @returns {boolean}
   */
  isLocalFile(path) {
    return path?.startsWith(`${BASE_DIR}/`) || false;
  }

  /**
   * בדיקה אם נתיב הוא base64
   * @param {string} path
   * @returns {boolean}
   */
  isBase64(path) {
    return path?.startsWith("data:") || false;
  }

  /**
   * בדיקה אם נתיב הוא URL של שרת
   * @param {string} path
   * @returns {boolean}
   */
  isServerUrl(path) {
    if (!path) return false;
    return path.startsWith("/uploads/") || path.startsWith("http");
  }

  /**
   * יצירת נתיב יחסי לתמונת issue
   * @param {string} uuid
   * @param {boolean} isOriginal
   * @returns {string}
   */
  getIssuePath(uuid, isOriginal = false) {
    const prefix = isOriginal ? "original_" : "";
    return `${BASE_DIR}/issues/${prefix}${uuid}.jpg`;
  }

  /**
   * יצירת נתיב יחסי לתמונת standard
   * @param {string} uuid
   * @returns {string}
   */
  getStandardPath(uuid) {
    return `${BASE_DIR}/standards/${uuid}.jpg`;
  }

  /**
   * יצירת נתיב יחסי לתמונת global standard
   * @param {string} uuid
   * @returns {string}
   */
  getGlobalStandardPath(uuid) {
    return `${BASE_DIR}/global-standards/${uuid}.jpg`;
  }

  // ─── Response Reports — PDF & Page Images ──────────────────

  /**
   * נתיב בסיס לדוח תגובה
   * @param {string} uuid
   * @returns {string}
   */
  getResponseReportPath(uuid) {
    return `${BASE_DIR}/response-reports/${uuid}`;
  }

  /**
   * שמירת קובץ PDF למכשיר
   * @param {string} base64Data - raw base64 (ללא prefix) או data URI
   * @param {string} uuid - UUID של הדוח
   * @returns {Promise<string|null>} נתיב יחסי או null
   */
  async savePdf(base64Data, uuid) {
    if (!this.isNative) return null;
    await this.initialize();

    try {
      const rawBase64 = base64Data.replace(/^data:[^;]+;base64,/i, "");
      const relativePath = `${BASE_DIR}/response-reports/${uuid}/original.pdf`;

      await Filesystem.writeFile({
        path: relativePath,
        data: rawBase64,
        directory: Directory.Data,
        recursive: true,
      });

      console.log(`[FileStorage] Saved PDF: ${relativePath}`);
      return relativePath;
    } catch (e) {
      console.error(`[FileStorage] savePdf failed (${uuid}):`, e);
      return null;
    }
  }

  /**
   * קריאת PDF כ-base64 data URI
   * @param {string} uuid - UUID של הדוח
   * @returns {Promise<string|null>} data:application/pdf;base64,... או null
   */
  async readPdfAsBase64(uuid) {
    if (!this.isNative) return null;
    await this.initialize();

    try {
      const relativePath = `${BASE_DIR}/response-reports/${uuid}/original.pdf`;
      const result = await Filesystem.readFile({
        path: relativePath,
        directory: Directory.Data,
      });

      const data = result.data;
      if (typeof data === "string" && data.startsWith("data:")) {
        return data;
      }
      return `data:application/pdf;base64,${data}`;
    } catch (e) {
      console.error(`[FileStorage] readPdfAsBase64 failed (${uuid}):`, e);
      return null;
    }
  }

  /**
   * קריאת PDF כ-Blob (לשליחה בינארית)
   * @param {string} uuid
   * @returns {Promise<Blob|null>}
   */
  async readPdfAsBlob(uuid) {
    if (!this.isNative) return null;

    try {
      const base64Uri = await this.readPdfAsBase64(uuid);
      if (!base64Uri) return null;
      return this._base64ToBlob(base64Uri);
    } catch (e) {
      console.error(`[FileStorage] readPdfAsBlob failed (${uuid}):`, e);
      return null;
    }
  }

  /**
   * שמירת תמונת עמוד של PDF
   * @param {string} base64Data - raw base64 או data URI
   * @param {string} reportUuid
   * @param {number} pageNum - מספר עמוד (1-based)
   * @returns {Promise<string|null>} נתיב יחסי או null
   */
  async savePageImage(base64Data, reportUuid, pageNum) {
    if (!this.isNative) return null;
    await this.initialize();

    try {
      const rawBase64 = base64Data.replace(/^data:image\/\w+;base64,/i, "");
      const relativePath = `${BASE_DIR}/response-reports/${reportUuid}/pages/page-${pageNum}.jpg`;

      await Filesystem.writeFile({
        path: relativePath,
        data: rawBase64,
        directory: Directory.Data,
        recursive: true,
      });

      return relativePath;
    } catch (e) {
      console.error(
        `[FileStorage] savePageImage failed (${reportUuid}/page-${pageNum}):`,
        e,
      );
      return null;
    }
  }

  /**
   * קריאת תמונת עמוד כ-display URL
   * @param {string} reportUuid
   * @param {number} pageNum
   * @returns {Promise<string|null>}
   */
  async getPageImageUrl(reportUuid, pageNum) {
    const relativePath = `${BASE_DIR}/response-reports/${reportUuid}/pages/page-${pageNum}.jpg`;
    return this.getDisplayUrl(relativePath);
  }

  /**
   * טעינת כל תמונות עמודי ה-PDF שנשמרו למכשיר עבור דוח נתון.
   * משתמש ב-readdir כדי לגלות אילו עמודים קיימים בלי לנחש.
   *
   * @param {string} reportUuid
   * @returns {Promise<string[]>} מערך של display URLs (capacitor://) ממוין לפי עמוד
   */
  async loadPageImagesFromDisk(reportUuid) {
    if (!this.isNative) return [];
    await this.initialize();

    const urls = [];
    try {
      const dirPath = `${BASE_DIR}/response-reports/${reportUuid}/pages`;
      const result = await Filesystem.readdir({
        path: dirPath,
        directory: Directory.Data,
      });

      const files = (result.files || [])
        .map((f) => (typeof f === "object" ? f.name : f))
        .filter((name) => /^page-\d+\.jpg$/i.test(name))
        .sort((a, b) => {
          const numA = parseInt(a.match(/\d+/)[0]);
          const numB = parseInt(b.match(/\d+/)[0]);
          return numA - numB;
        });

      for (const filename of files) {
        const relativePath = `${dirPath}/${filename}`;
        const url = await this.getDisplayUrl(relativePath);
        if (url) urls.push(url);
      }
    } catch {
      // ספרייה לא קיימת — אין עמודים שמורים עדיין
    }

    return urls;
  }
}

// Singleton
const fileStorageService = new FileStorageService();
export default fileStorageService;
