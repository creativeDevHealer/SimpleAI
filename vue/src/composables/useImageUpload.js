import { t } from '@/plugins/i18n'
/**
 * Composable לניהול תמונות במצב אופליין/אונליין
 */

import { ref } from "vue";
import { ImageService } from "@/services/ImageService";
import syncService from "@/services/SyncService";
import { useSnackbar } from "@/composables/useSnackbar";
import { Capacitor } from "@capacitor/core";

export function useImageUpload() {
  const { showSnackbar } = useSnackbar();
  const isUploading = ref(false);
  const uploadProgress = ref(0);

  /**
   * העלאת תמונה (מטפל אוטומטית במצב אופליין/אונליין)
   * @param {File|Blob} file - קובץ התמונה
   * @param {string} issueUuid - UUID של התקלה
   * @param {Object} options - אפשרויות נוספות
   * @returns {Promise<Object>}
   */
  const uploadImage = async (file, issueUuid, options = {}) => {
    if (!file || !issueUuid) {
      throw new Error(t('image.missingParams'));
    }

    isUploading.value = true;
    uploadProgress.value = 0;

    try {
      // עיבוד התמונה (דחיסה והמרה ל-Base64)
      uploadProgress.value = 20;
      const { base64, size } = await ImageService.processImageForStorage(
        file,
        options.compress !== false,
      );

      uploadProgress.value = 40;

      // בדיקת גודל (מקסימום 5MB אחרי דחיסה)
      if (size > 5 * 1024 * 1024) {
        throw new Error(t('image.tooLarge5'));
      }

      uploadProgress.value = 60;

      // שמירה דרך SyncService - הוא יטפל באופליין/אונליין
      const result = await syncService.saveImageOffline({
        base64,
        issue_uuid: issueUuid,
        type: options.type || "issue_image",
        description: options.description || null,
        standard_uuid: options.standard_uuid || null,
      });

      uploadProgress.value = 100;

      if (result.status) {
        const message = result.data.synced
          ? t('image.uploaded')
          : t('image.savedLocally');
        showSnackbar(message, "success");
      }

      return result;
    } catch (error) {
      console.error("Error uploading image:", error);
      showSnackbar(error.message || t('image.uploadError'), "error");
      throw error;
    } finally {
      isUploading.value = false;
      uploadProgress.value = 0;
    }
  };

  /**
   * העלאת מספר תמונות
   * @param {File[]|Blob[]} files - קבצי תמונות
   * @param {string} issueUuid - UUID של התקלה
   * @param {Object} options - אפשרויות נוספות
   * @returns {Promise<Object[]>}
   */
  const uploadMultipleImages = async (files, issueUuid, options = {}) => {
    if (!files || files.length === 0) {
      throw new Error(t('image.noneSelected'));
    }

    const results = [];
    const total = files.length;
    let completed = 0;

    for (const file of files) {
      try {
        const result = await uploadImage(file, issueUuid, options);
        results.push(result);
        completed++;
        uploadProgress.value = Math.round((completed / total) * 100);
      } catch (error) {
        console.error("Error uploading one of the images:", error);
        results.push({ status: false, error: error.message });
      }
    }

    const successCount = results.filter((r) => r.status).length;
    const failCount = results.filter((r) => !r.status).length;

    if (successCount > 0) {
      showSnackbar(t('image.savedCount', { count: successCount }), "success");
    }
    if (failCount > 0) {
      showSnackbar(t('image.failedCount', { count: failCount }), "error");
    }

    return results;
  };

  /**
   * בדיקת גודל תמונה לפני העלאה
   * @param {File|Blob} file - קובץ התמונה
   * @returns {Object} { isValid: boolean, size: number, message: string }
   */
  const validateImageSize = (file) => {
    const maxSize = 10 * 1024 * 1024; // 10MB לפני דחיסה

    if (file.size > maxSize) {
      return {
        isValid: false,
        size: file.size,
        message: t('image.tooLarge10'),
      };
    }

    return {
      isValid: true,
      size: file.size,
      message: t('image.sizeOk'),
    };
  };

  /**
   * קבלת URL לתצוגה של תמונה (Base64 או path מהשרת)
   * @param {Object} image - אובייקט התמונה
   * @returns {string} URL לתצוגה
   */
  const getImageUrl = (image) => {
    if (!image) return "";

    // אם יש path - השתמש בו (אונליין או סונכרן)
    if (image.image_path) {
      return ImageService.isFullUrl(image.image_path)
        ? image.image_path
        : `${import.meta.env.VITE_API_BASE_URL}/${image.image_path}`;
    }

    // fallback לתמונות ישנות
    if (image.standard_image) {
      return ImageService.isFullUrl(image.standard_image)
        ? image.standard_image
        : `${import.meta.env.VITE_API_BASE_URL}/${image.standard_image}`;
    }

    return "";
  };

  return {
    uploadImage,
    uploadMultipleImages,
    validateImageSize,
    getImageUrl,
    isUploading,
    uploadProgress,
  };
}
