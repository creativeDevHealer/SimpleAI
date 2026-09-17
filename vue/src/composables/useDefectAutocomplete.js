/**
 * useDefectAutocomplete
 *
 * Composable לחיפוש חכם של ליקויים דומים לאוטוקומפליט.
 *
 * אלגוריתם הניקוד (מחושב בשרת – IssueModel::searchDefectSuggestions):
 *  +100  phrase match מלא — הביטוי המלא מופיע בתיאור
 *  +10   לכל מילה בשאילתה שמופיעה בתיאור
 *
 * כך תיאור עם phrase מלא תמיד ינצח, ואחריו תיאורים עם יותר מילים משותפות.
 *
 * שימוש:
 *   const { suggestions, isLoading, search, clear } = useDefectAutocomplete('defect')
 *   search(userText)   // קורא לחיפוש עם debounce (400ms)
 *   clear()            // מנקה הצעות ומבטל טיימר
 */

import { ref } from "vue";
import { fetchApi } from "@/plugins/axios";

// ========== קבועי תצורה ==========
const DEBOUNCE_MS = 400; // השהייה לפני שליחת בקשה
const MIN_QUERY_LEN = 2; // מינימום תווים להפעלת החיפוש
const MAX_SUGGESTIONS = 3; // מספר הצעות מקסימלי
// ==================================

export function useDefectAutocomplete(field = "defect") {
  const suggestions = ref([]); // מערך מחרוזות – תיאורי ליקויים
  const isLoading = ref(false);

  let debounceTimer = null;
  let requestSequence = 0;

  /**
   * fetchSuggestions — שולח בקשת GET לשרת ומעדכן suggestions
   */
  const fetchSuggestions = async (query) => {
    const requestId = ++requestSequence;
    isLoading.value = true;
    try {
      const result = await fetchApi("api/issues/defect-autocomplete", {
        method: "GET",
        params: {
          q: query.trim(),
          field,
          limit: MAX_SUGGESTIONS,
        },
      });

      if (requestId !== requestSequence) return;

      if (result?.status && Array.isArray(result.data)) {
        suggestions.value = result.data;
      } else {
        suggestions.value = [];
      }
    } catch {
      if (requestId === requestSequence) {
        suggestions.value = [];
      }
    } finally {
      if (requestId === requestSequence) {
        isLoading.value = false;
      }
    }
  };

  /**
   * search — מפעיל חיפוש עם debounce.
   * קורא לזה בכל שינוי של הטקסט שהמשתמש מקליד.
   */
  const search = (query) => {
    clearTimeout(debounceTimer);

    if (!query || query.trim().length < MIN_QUERY_LEN) {
      clear();
      return;
    }

    debounceTimer = setTimeout(() => fetchSuggestions(query), DEBOUNCE_MS);
  };

  /**
   * clear — מנקה הצעות ומבטל חיפוש ממתין
   */
  const clear = () => {
    clearTimeout(debounceTimer);
    requestSequence += 1;
    suggestions.value = [];
    isLoading.value = false;
  };

  return { suggestions, isLoading, search, clear };
}
