import { createVuetify } from "vuetify";
import "vuetify/styles";
import "@mdi/font/css/materialdesignicons.css";
import { en as vuetifyEn, he as vuetifyHe } from "vuetify/locale";

const myCustomLightTheme = {
  dark: false,
  colors: {
    background: "#f5f6fa",
    surface: "#ffffffff",
    "surface-bright": "#FFFFFF",
    "surface-light": "#EEEEEE",
    "surface-variant": "#424242",
    "on-surface-variant": "#EEEEEE",
    primary: "#25d366",
    "primary-darken-1": "#1F5592",
    secondary: "#76c839",
    orange: "#e59022",
    white: "#FFFFFF",
    "secondary-darken-1": "#018786",
    error: "#B00020",
    info: "#2196F3",
    success: "#4CAF50",
    warning: "#FB8C00",
  },
  variables: {
    "theme-on-primary": "#ffffff",
    // 'border-color': '#000000',
    // 'high-emphasis-opacity': 0.87,
    // 'medium-emphasis-opacity': 0.60,
    // 'disabled-opacity': 0.38,
    // ...שאר המשתנים
  },
};

export default function createMyVuetify(initialLang = "en") {
  return createVuetify({
    // Direction is derived from the active locale rather than a static flag,
    // so switching locale at runtime (app = en/LTR, admin = he/RTL) flips
    // Vuetify's own RTL handling with it.
    locale: {
      locale: initialLang,
      fallback: "en",
      messages: { en: vuetifyEn, he: vuetifyHe },
      rtl: { he: true, en: false },
    },
    theme: {
      defaultTheme: "myCustomLightTheme",
      themes: { myCustomLightTheme },
    },
  });
}
