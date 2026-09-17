import { ref, computed } from "vue";
import { fetchApi } from "@/plugins/axios";
import {
  getToken,
  saveUser,
  getUser,
  savePdfUsage,
  getPdfUsage,
} from "@/utils/tokenStorage";

/**
 * Composable for managing PDF usage across the application
 * Ensures consistent data source for all components
 */
export function usePdfUsage() {
  const pdfUsage = ref({
    monthly_count: 0,
    total_count: 0,
    monthly_limit: 0,
    is_unlimited: false,
    remaining: 0,
    usage_percent: 0,
    plan_name: "Trial",
    plan_slug: "trial",
  });

  const isLoading = ref(false);
  const error = ref(null);

  /**
   * Fetch PDF usage from the server or local storage (offline)
   * Uses the unified API endpoint: api/profile/pdf-usage
   */
  const fetchPdfUsage = async () => {
    isLoading.value = true;
    error.value = null;

    try {
      // Check if we have internet connection
      // Note: navigator.onLine can be true on local network without internet,
      // so we also guard at call sites, but keep this check as a first line of defense
      const isOnline = navigator.onLine;

      if (isOnline) {
        // Try to fetch from server
        const response = await fetchApi("api/profile/pdf-usage", {
          method: "GET",
        });

        if (response.status) {
          const data = {
            monthly_count: response.data.monthly_count || 0,
            total_count: response.data.total_count || 0,
            monthly_limit: response.data.monthly_limit || 0,
            is_unlimited: response.data.is_unlimited || false,
            remaining: response.data.remaining || 0,
            usage_percent: response.data.usage_percent || 0,
            plan_name: response.data.plan_name || "Trial",
            plan_slug: response.data.plan_slug || "trial",
          };

          pdfUsage.value = data;

          // Save to dedicated pdf_usage key (never overwritten by saveUser)
          await savePdfUsage(data);

          // Also save in user blob for backward compatibility
          const user = await getUser();
          if (user) {
            user.pdf_usage = data;
            await saveUser(user);
          }
          console.log(
            "[usePdfUsage] ✅ PDF usage fetched from server and saved:",
            data.plan_name,
            data.plan_slug,
          );
        } else {
          // If server request failed, try loading from local storage
          await loadFromLocalStorage();
        }
      } else {
        // Offline - load from local storage
        await loadFromLocalStorage();
      }

      return pdfUsage.value;
    } catch (err) {
      console.error("Error fetching PDF usage:", err);
      error.value = err;

      // Try loading from local storage on error
      await loadFromLocalStorage();

      return pdfUsage.value;
    } finally {
      isLoading.value = false;
    }
  };

  /**
   * Load PDF usage from local storage (offline mode)
   * Reads from dedicated pdf_usage key first, falls back to user blob
   */
  const loadFromLocalStorage = async () => {
    try {
      // Try dedicated pdf_usage key first (most reliable)
      const saved = await getPdfUsage();
      if (saved) {
        pdfUsage.value = saved;
        console.log(
          "[usePdfUsage] ✅ Loaded from dedicated pdf_usage key:",
          saved.plan_name,
          saved.plan_slug,
        );
        return;
      }

      // Fallback: try from user blob (backward compat)
      const user = await getUser();
      if (user && user.pdf_usage) {
        pdfUsage.value = user.pdf_usage;
        // Migrate to dedicated key
        await savePdfUsage(user.pdf_usage);
        console.log(
          "[usePdfUsage] ✅ Loaded from user blob (migrated to dedicated key)",
        );
        return;
      }

      // No data anywhere — set trial defaults
      console.log(
        "[usePdfUsage] ⚠️ No pdf_usage found locally, using trial defaults",
      );
      pdfUsage.value = {
        monthly_count: 0,
        total_count: 0,
        monthly_limit: 0,
        is_unlimited: false,
        remaining: 0,
        usage_percent: 0,
        plan_name: "Trial",
        plan_slug: "trial",
      };
    } catch (err) {
      console.error(
        "[usePdfUsage] Error loading PDF usage from local storage:",
        err,
      );
    }
  };

  /**
   * Computed: Check if user has active subscription
   */
  const hasActiveSubscription = computed(() => {
    const { plan_slug } = pdfUsage.value;
    return plan_slug && plan_slug !== "free" && plan_slug !== "trial";
  });

  /**
   * Computed: Check if user is on trial
   */
  const isTrialSubscription = computed(() => {
    const planName = pdfUsage.value.plan_name;
    return !planName || planName === "Trial";
  });

  /**
   * Computed: Remaining reports display text
   */
  const remainingReports = computed(() => {
    const { monthly_count, monthly_limit, is_unlimited } = pdfUsage.value;
    if (is_unlimited) return `${monthly_count} / ∞`;
    return `${monthly_count} / ${monthly_limit}`;
  });

  /**
   * Computed: Progress bar color based on usage
   */
  const progressBarColor = computed(() => {
    const percent = pdfUsage.value.usage_percent;
    if (percent >= 100) return "#ef5350"; // red
    if (percent >= 80) return "#ffa726"; // orange
    return "rgba(255,255,255,0.95)"; // white
  });

  return {
    // State
    pdfUsage,
    isLoading,
    error,

    // Methods
    fetchPdfUsage,

    // Computed
    hasActiveSubscription,
    isTrialSubscription,
    remainingReports,
    progressBarColor,
  };
}
