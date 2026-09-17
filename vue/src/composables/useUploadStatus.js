/**
 * useUploadStatus — סטטוס העלאות תמונות ברקע
 *
 * Singleton: ה-Set מוגדר ברמת המודול, לא בתוך הפונקציה,
 * כדי לשתף אותו בין SyncService (לא-Vue) לבין רכיבי Vue.
 */

import { reactive, computed } from "vue";

// ===== Singleton State (module-level) =====
// reactive(Set) — Vue 3 עוקב אחרי .add() / .delete() / .has() / .size
const _uploadingUuids = reactive(new Set());

// ===== Public API =====
export function useUploadStatus() {
  /**
   * @param {string} uuid — UUID של התקלה שמתחילה להעלות תמונות
   */
  const increment = (uuid) => {
    _uploadingUuids.add(uuid);
  };

  /**
   * @param {string} uuid — UUID של התקלה שסיימה העלאת תמונות
   */
  const decrement = (uuid) => {
    _uploadingUuids.delete(uuid);
  };

  /**
   * בדיקה אם תקלה ספציפית מעלה תמונות כרגע
   * @param {string} uuid
   * @returns {boolean}
   */
  const isUploading = (uuid) => _uploadingUuids.has(uuid);

  /** מספר ההעלאות הפעילות (לבדיקת כפתור PDF) */
  const pendingUploads = computed(() => _uploadingUuids.size);

  return {
    uploadingUuids: _uploadingUuids,
    pendingUploads,
    isUploading,
    increment,
    decrement,
  };
}
