/**
 * imageEditorStore - מאגר זמני בזיכרון לעריכת תמונות
 *
 * מטרה: לשמור נתוני תמונות (base64) בזיכרון RAM בזמן ניווט
 * בין AddIssue ↔ ImageEditor, ללא שימוש ב-sessionStorage.
 *
 * יתרונות:
 * - ללא מגבלת גודל (בניגוד ל-sessionStorage ~5MB)
 * - מהיר (RAM, ללא serialization)
 * - פשוט - רק Map רגיל
 * - עובד ב-Web ו-WebView (Capacitor) כי Vue Router = SPA
 *
 * מחזור חיים:
 * - openImageEditor() → שומר את כל images.value ב-store
 * - חזרה מ-ImageEditor → קורא מה-store ומשחזר
 * - אחרי שחזור → מנקה את ה-store
 */

// מאגר גלובלי - חי כל עוד ה-SPA רץ
const store = {
  /** @type {Array} כל התמונות לפני כניסה לעורך */
  images: null,

  /** @type {Object} נתוני הטופס (ללא תמונות) */
  formData: null,

  /** @type {string|null} UUID של התמונה שנערכת */
  editingUuid: null,

  /** @type {string|null} Base64 של התמונה שנשלחה לעורך */
  imageToEdit: null,

  /** @type {string|null} תוצאת העריכה מ-ImageEditor (base64) */
  editedImageResult: null,
};

/**
 * שמירת מצב לפני כניסה לעורך
 * @param {Object} params
 * @param {Array} params.images - כל images.value (עם base64)
 * @param {Object} params.formData - נתוני טופס (שם, ליקויים, תקנים, קטגוריה)
 * @param {string} params.editingUuid - UUID של התמונה הנערכת
 * @param {string} params.imageToEdit - Base64 של התמונה לעריכה
 */
export function saveBeforeEdit({ images, formData, editingUuid, imageToEdit }) {
  store.images = images;
  store.formData = formData;
  store.editingUuid = editingUuid;
  store.imageToEdit = imageToEdit;
  store.editedImageResult = null; // איפוס תוצאה קודמת
}

/**
 * שמירת תוצאת עריכה מ-ImageEditor
 * @param {string} editedBase64 - התמונה הערוכה (base64)
 * @param {string} uuid - UUID של התמונה
 */
export function saveEditResult(editedBase64, uuid) {
  store.editedImageResult = editedBase64;
  if (uuid) store.editingUuid = uuid;
}

/**
 * קריאת מצב שמור
 * @returns {Object} { images, formData, editingUuid, imageToEdit, editedImageResult }
 */
export function getStoredState() {
  return { ...store };
}

/**
 * האם יש תוצאת עריכה?
 * @returns {boolean}
 */
export function hasEditResult() {
  return !!store.editedImageResult;
}

/**
 * האם יש מצב שמור?
 * @returns {boolean}
 */
export function hasStoredState() {
  return store.images !== null;
}

/**
 * ניקוי כל הנתונים
 */
export function clearStore() {
  store.images = null;
  store.formData = null;
  store.editingUuid = null;
  store.imageToEdit = null;
  store.editedImageResult = null;
}

/**
 * קריאת התמונה לעריכה (נקרא מ-ImageEditor)
 * @returns {string|null} base64
 */
export function getImageToEdit() {
  return store.imageToEdit;
}

/**
 * קריאת UUID של התמונה הנערכת
 * @returns {string|null}
 */
export function getEditingUuid() {
  return store.editingUuid;
}
