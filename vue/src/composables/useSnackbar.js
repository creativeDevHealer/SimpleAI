// composables/useSnackbar.js
import { ref } from "vue";
import { useI18n } from "vue-i18n";

const snackbar = ref({
  show: false,
  message: "",
  color: "success",
  timeout: 4000,
  position: "top",
  icon: null,
  closeText: "", // set from i18n each time a snackbar is shown
  width: "100%",
});

export function useSnackbar() {
  const { t } = useI18n();

  const showSnackbar = (message, color = "success", options = {}) => {
    const closeText = t("common.close");
    snackbar.value = {
      show: true,
      message,
      color,
      timeout: options.timeout || 2000,
      position: options.position || "top",
      icon: options.icon || getDefaultIcon(color),
      closeText,
      width: options.width || "100%",
    };
  };

  const hideSnackbar = () => {
    snackbar.value.show = false;
  };

  const getDefaultIcon = (color) => {
    const icons = {
      success: "mdi-check-circle",
      error: "mdi-alert-circle",
      warning: "mdi-alert",
      info: "mdi-information",
    };
    return icons[color] || null;
  };

  return {
    snackbar,
    showSnackbar,
    hideSnackbar,
  };
}
