/**
 * Image Compression Utility
 *
 * כיווץ תמונות לפני העלאה לשרת או שמירה באופליין
 * משתמש ב-Canvas API לכיווץ יעיל ושמירת איכות
 */

/**
 * כווץ תמונה לגודל ואיכות מבוקשים
 *
 * @param {File|Blob} file - קובץ התמונה המקורי
 * @param {Object} options - אפשרויות כיווץ
 * @param {number} options.maxWidth - רוחב מקסימלי (ברירת מחדל: 1920px)
 * @param {number} options.maxHeight - גובה מקסימלי (ברירת מחדל: 1920px)
 * @param {number} options.quality - איכות דחיסה 0-1 (ברירת מחדל: 0.85)
 * @param {string} options.mimeType - סוג קובץ (ברירת מחדל: image/jpeg)
 * @returns {Promise<string>} Base64 של התמונה המכווצת
 */
export const compressImage = async (file, options = {}) => {
  const {
    maxWidth = 1920,
    maxHeight = 1920,
    quality = 0.85,
    mimeType = "image/jpeg",
  } = options;

  return new Promise((resolve, reject) => {
    const reader = new FileReader();

    reader.onload = (e) => {
      const img = new Image();

      img.onload = () => {
        try {
          // חישוב יחס גובה-רוחב
          let width = img.width;
          let height = img.height;

          // שמירה על יחס גובה-רוחב תוך הקטנה
          if (width > maxWidth || height > maxHeight) {
            const aspectRatio = width / height;

            if (width > height) {
              width = maxWidth;
              height = maxWidth / aspectRatio;
            } else {
              height = maxHeight;
              width = maxHeight * aspectRatio;
            }
          }

          // יצירת Canvas
          const canvas = document.createElement("canvas");
          canvas.width = width;
          canvas.height = height;

          const ctx = canvas.getContext("2d");

          // הגדרות לאיכות טובה יותר
          ctx.imageSmoothingEnabled = true;
          ctx.imageSmoothingQuality = "high";

          // ציור התמונה בגודל החדש
          ctx.drawImage(img, 0, 0, width, height);

          // המרה ל-Base64
          const compressedBase64 = canvas.toDataURL(mimeType, quality);

          // חישוב יחס דחיסה
          const originalSize = e.target.result.length;
          const compressedSize = compressedBase64.length;
          const compressionRatio = (
            (1 - compressedSize / originalSize) *
            100
          ).toFixed(1);

          console.log(
            `📸 Image compressed: ${width}x${height}, ${compressionRatio}% smaller`
          );

          resolve(compressedBase64);
        } catch (error) {
          reject(error);
        }
      };

      img.onerror = () => reject(new Error("Failed to load image"));
      img.src = e.target.result;
    };

    reader.onerror = () => reject(new Error("Failed to read file"));
    reader.readAsDataURL(file);
  });
};

/**
 * כווץ תמונה Base64 קיימת
 *
 * @param {string} base64Image - תמונה בפורמט Base64
 * @param {Object} options - אפשרויות כיווץ (ראה compressImage)
 * @returns {Promise<string>} Base64 של התמונה המכווצת
 */
export const compressBase64Image = async (base64Image, options = {}) => {
  return new Promise((resolve, reject) => {
    const img = new Image();

    img.onload = () => {
      try {
        const {
          maxWidth = 1920,
          maxHeight = 1920,
          quality = 0.85,
          mimeType = "image/jpeg",
        } = options;

        let width = img.width;
        let height = img.height;

        if (width > maxWidth || height > maxHeight) {
          const aspectRatio = width / height;

          if (width > height) {
            width = maxWidth;
            height = maxWidth / aspectRatio;
          } else {
            height = maxHeight;
            width = maxHeight * aspectRatio;
          }
        }

        const canvas = document.createElement("canvas");
        canvas.width = width;
        canvas.height = height;

        const ctx = canvas.getContext("2d");
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = "high";
        ctx.drawImage(img, 0, 0, width, height);

        const compressedBase64 = canvas.toDataURL(mimeType, quality);

        const originalSize = base64Image.length;
        const compressedSize = compressedBase64.length;
        const compressionRatio = (
          (1 - compressedSize / originalSize) *
          100
        ).toFixed(1);

        console.log(
          `📸 Base64 image compressed: ${width}x${height}, ${compressionRatio}% smaller`
        );

        resolve(compressedBase64);
      } catch (error) {
        reject(error);
      }
    };

    img.onerror = () => reject(new Error("Failed to load Base64 image"));
    img.src = base64Image;
  });
};

/**
 * כווץ מספר תמונות במקביל
 *
 * @param {File[]|Blob[]} files - מערך קבצי תמונות
 * @param {Object} options - אפשרויות כיווץ
 * @returns {Promise<string[]>} מערך של Base64 images
 */
export const compressMultipleImages = async (files, options = {}) => {
  const promises = Array.from(files).map((file) =>
    compressImage(file, options)
  );
  return Promise.all(promises);
};
