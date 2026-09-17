/**
 * Central environment configuration
 *
 * Native app  → לפי VITE_APP_ENVIRONMENT ב-vue/.env.local
 * Web browser → זיהוי אוטומטי לפי hostname
 *
 * לשינוי סביבה ב-native: ערוך את vue/.env.local :
 *   VITE_APP_ENVIRONMENT=development
 *   VITE_APP_ENVIRONMENT=production
 */
import { Capacitor } from "@capacitor/core";

function detectEnvironment() {
  if (Capacitor.isNativePlatform()) {
    // Native — לפי קובץ .env.local בלבד
    return import.meta.env.VITE_APP_ENVIRONMENT ?? "production";
  }

  // Web — זיהוי אוטומטי לפי hostname
  const hostname = window.location.hostname;
  if (
    hostname.includes("dev.") ||
    hostname === "188.191.147.62" ||
    hostname === "localhost"
  ) {
    return "development";
  }
  return "production";
}

const ENV_CONFIGS = {
  development: {
    name: "development",
    baseURL: "https://dev.snap-report.net/",
    apple: {
      clientIdApp: "co.il.simpleai.auth",
      clientIdWeb: "co.il.simpleai.authweb", // Services ID לדפדפן Web
      callbackURL: "https://dev.snap-report.net/auth/apple/callback",
    },
  },
  production: {
    name: "production",
    baseURL: "https://snap-report.net/",
    apple: {
      clientIdApp: "co.il.simpleai.auth",
      clientIdWeb: "co.il.simpleai.authweb", // Services ID לדפדפן Web
      callbackURL: "https://snap-report.net/auth/apple/callback",
    },
  },
};

export const CURRENT_ENV = detectEnvironment();

// The web app served from a host that isn't one of ours (a staging or new
// server) talks to the backend on that same host instead of the live API.
function sameOriginBackend() {
  if (Capacitor.isNativePlatform()) return null;
  const { hostname, origin } = window.location;
  const knownHost =
    hostname === "localhost" ||
    hostname === "188.191.147.62" ||
    hostname === "simpleai.co.il" ||
    hostname.endsWith(".simpleai.co.il");
  return knownHost ? null : `${origin}/`;
}

// Local development: VITE_API_BASE_URL points the app at another backend
// (e.g. one running on this machine). Unset in every real build.
const apiOverride = import.meta.env.VITE_API_BASE_URL;
const baseConfig = ENV_CONFIGS[CURRENT_ENV] ?? ENV_CONFIGS.production;
const sameOrigin = apiOverride ? null : sameOriginBackend();
export const appConfig = apiOverride
  ? { ...baseConfig, name: "local", baseURL: apiOverride.endsWith("/") ? apiOverride : `${apiOverride}/` }
  : sameOrigin
    ? { ...baseConfig, name: "staging", baseURL: sameOrigin }
    : baseConfig;
export default appConfig;
