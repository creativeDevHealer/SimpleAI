/**
 * שירות לניהול תמונות במצב אופליין/אונליין
 * כולל המרה ל-Base64, שמירה ב-SQLite, וסנכרון לשרת
 */

import { Capacitor } from "@capacitor/core";

export class ImageService {
  /**
   * המרת קובץ תמונה ל-Base64
   * @param {File|Blob} file - קובץ התמונה
   * @returns {Promise<string>} Base64 string
   */
  static async fileToBase64(file) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(reader.result);
      reader.onerror = reject;
      reader.readAsDataURL(file);
    });
  }

  /**
   * המרת Base64 ל-Blob
   * @param {string} base64 - Base64 string (with data:image/... prefix)
   * @returns {Blob} Blob object
   */
  static base64ToBlob(base64) {
    const arr = base64.split(",");
    const mime = arr[0].match(/:(.*?);/)[1];
    const bstr = atob(arr[1]);
    let n = bstr.length;
    const u8arr = new Uint8Array(n);
    while (n--) {
      u8arr[n] = bstr.charCodeAt(n);
    }
    return new Blob([u8arr], { type: mime });
  }

  /**
   * דחיסת תמונה לפני שמירה
   * @param {File|Blob} file - קובץ התמונה
   * @param {number} maxWidth - רוחב מקסימלי
   * @param {number} maxHeight - גובה מקסימלי
   * @param {number} quality - איכות (0-1)
   * @returns {Promise<Blob>} תמונה דחוסה
   */
  static async compressImage(
    file,
    maxWidth = 1920,
    maxHeight = 1920,
    quality = 0.8
  ) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = (e) => {
        const img = new Image();
        img.onload = () => {
          // חישוב גודל חדש תוך שמירה על יחס מידות
          let width = img.width;
          let height = img.height;

          if (width > height) {
            if (width > maxWidth) {
              height *= maxWidth / width;
              width = maxWidth;
            }
          } else {
            if (height > maxHeight) {
              width *= maxHeight / height;
              height = maxHeight;
            }
          }

          // יצירת canvas ודחיסה
          const canvas = document.createElement("canvas");
          canvas.width = width;
          canvas.height = height;

          const ctx = canvas.getContext("2d");
          ctx.drawImage(img, 0, 0, width, height);

          canvas.toBlob(
            (blob) => {
              if (blob) {
                resolve(blob);
              } else {
                reject(new Error("Failed to compress image"));
              }
            },
            "image/jpeg",
            quality
          );
        };
        img.onerror = reject;
        img.src = e.target.result;
      };
      reader.onerror = reject;
      reader.readAsDataURL(file);
    });
  }

  /**
   * עיבוד תמונה לשמירה (דחיסה והמרה ל-Base64)
   * @param {File|Blob} file - קובץ התמונה
   * @param {boolean} compress - האם לדחוס את התמונה
   * @returns {Promise<{base64: string, size: number, type: string}>}
   */
  static async processImageForStorage(file, compress = true) {
    try {
      let processedFile = file;

      // דחיסה אם נדרש
      if (compress && file.size > 500000) {
        // אם גדול מ-500KB
        processedFile = await this.compressImage(file);
      }

      // המרה ל-Base64
      const base64 = await this.fileToBase64(processedFile);

      return {
        base64,
        size: processedFile.size,
        type: processedFile.type,
      };
    } catch (error) {
      console.error("Error processing image:", error);
      throw error;
    }
  }

  /**
   * יצירת FormData לשליחת תמונה לשרת
   * @param {string} base64 - Base64 string
   * @param {string} fieldName - שם השדה ב-FormData
   * @param {string} fileName - שם הקובץ
   * @param {Object} additionalData - נתונים נוספים להוסיף ל-FormData
   * @returns {FormData}
   */
  static createImageFormData(
    base64,
    fieldName = "image",
    fileName = "image.jpg",
    additionalData = {}
  ) {
    const formData = new FormData();
    const blob = this.base64ToBlob(base64);
    formData.append(fieldName, blob, fileName);

    // הוספת נתונים נוספים
    Object.keys(additionalData).forEach((key) => {
      formData.append(key, additionalData[key]);
    });

    return formData;
  }

  /**
   * בדיקה אם זו URL מלאה או path יחסי
   * @param {string} path - הנתיב לבדיקה
   * @returns {boolean}
   */
  static isFullUrl(path) {
    return (
      path &&
      (path.startsWith("http://") ||
        path.startsWith("https://") ||
        path.startsWith("data:"))
    );
  }

  /**
   * קבלת גודל משוער של Base64 string ב-KB
   * @param {string} base64 - Base64 string
   * @returns {number} גודל ב-KB
   */
  static getBase64Size(base64) {
    const sizeInBytes = (base64.length * 3) / 4;
    return Math.round(sizeInBytes / 1024);
  }
}
