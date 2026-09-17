// src/utils/tokenStorage.js
import { Capacitor } from "@capacitor/core";
import { Preferences } from "@capacitor/preferences";

const isMobile = Capacitor.isNativePlatform();

// ΓöÇΓöÇΓöÇ SQLite helpers (native only) ΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇ
// We store user & subscription as JSON blobs in the `settings` table so that
// ALL user data lives in the local SQLite DB instead of Capacitor Preferences.

async function _sqliteSave(key, value) {
  try {
    const DatabaseService = (await import("@/services/DatabaseService"))
      .default;
    await DatabaseService.ensureInitialized();
    const now = new Date().toISOString();
    await DatabaseService.safeRun(
      `INSERT OR REPLACE INTO settings (key, value, synced, updated_at) VALUES (?, ?, 0, ?)`,
      [key, value, now],
    );
  } catch (e) {
    console.warn(
      `[tokenStorage] SQLite save failed for key "${key}", falling back to Preferences`,
      e,
    );
    await Preferences.set({ key, value });
  }
}

async function _sqliteGet(key) {
  try {
    const DatabaseService = (await import("@/services/DatabaseService"))
      .default;
    await DatabaseService.ensureInitialized();
    const result = await DatabaseService.safeQuery(
      `SELECT value FROM settings WHERE key = ? LIMIT 1`,
      [key],
    );
    if (result.values && result.values.length > 0) {
      return result.values[0].value;
    }
    // ΓöÇΓöÇ One-time migration: value not in SQLite yet ΓåÆ try Preferences ΓöÇΓöÇ
    const { value: prefValue } = await Preferences.get({ key });
    if (prefValue) {
      // Migrate to SQLite and remove from Preferences
      await _sqliteSave(key, prefValue);
      await Preferences.remove({ key });
      console.log(
        `[tokenStorage] Migrated "${key}" from Preferences ΓåÆ SQLite`,
      );
    }
    return prefValue ?? null;
  } catch (e) {
    console.warn(
      `[tokenStorage] SQLite get failed for key "${key}", falling back to Preferences`,
      e,
    );
    const { value } = await Preferences.get({ key });
    return value;
  }
}

async function _sqliteRemove(key) {
  try {
    const DatabaseService = (await import("@/services/DatabaseService"))
      .default;
    await DatabaseService.ensureInitialized();
    await DatabaseService.safeRun(`DELETE FROM settings WHERE key = ?`, [key]);
  } catch (e) {
    console.warn(
      `[tokenStorage] SQLite remove failed for key "${key}", falling back to Preferences`,
      e,
    );
    await Preferences.remove({ key });
  }
}

/**
 * Save authentication token
 * @param {string} token - The JWT token to save
 */
export async function saveToken(token) {
  if (isMobile) {
    await Preferences.set({ key: "token", value: token });
  } else {
    localStorage.setItem("token", token);
  }
}

/**
 * Get authentication token
 * @returns {Promise<string|null>} The stored token or null
 */
export async function getToken() {
  if (isMobile) {
    const { value } = await Preferences.get({ key: "token" });
    return value;
  } else {
    return localStorage.getItem("token");
  }
}

/**
 * Clear authentication token
 */
export async function clearToken() {
  if (isMobile) {
    await Preferences.remove({ key: "token" });
  } else {
    localStorage.removeItem("token");
  }
}

/**
 * Save refresh token
 */
export async function saveRefreshToken(token) {
  if (isMobile) {
    await Preferences.set({ key: "refresh_token", value: token });
  } else {
    localStorage.setItem("refresh_token", token);
  }
}

/**
 * Get refresh token
 * @returns {Promise<string|null>}
 */
export async function getRefreshToken() {
  if (isMobile) {
    const { value } = await Preferences.get({ key: "refresh_token" });
    return value;
  } else {
    return localStorage.getItem("refresh_token");
  }
}

/**
 * Clear refresh token
 */
export async function clearRefreshToken() {
  if (isMobile) {
    await Preferences.remove({ key: "refresh_token" });
  } else {
    localStorage.removeItem("refresh_token");
  }
}

/**
 * Save user data
 * Native ΓåÆ SQLite settings table; Web ΓåÆ localStorage
 * @param {object} user - User object to save
 */
export async function saveUser(user) {
  const userString = JSON.stringify(user);
  if (isMobile) {
    await _sqliteSave("user", userString);
  } else {
    localStorage.setItem("user", userString);
  }
}

/**
 * Get user data
 * Native ΓåÆ SQLite settings table; Web ΓåÆ localStorage
 * @returns {Promise<object|null>} The stored user object or null
 */
export async function getUser() {
  let userString;
  if (isMobile) {
    userString = await _sqliteGet("user");
  } else {
    userString = localStorage.getItem("user");
  }

  if (!userString || userString === "null" || userString === "undefined") {
    return null;
  }

  try {
    return JSON.parse(userString);
  } catch (e) {
    console.error("Error parsing user:", e);
    return null;
  }
}

/**
 * Clear user data
 * Native ΓåÆ SQLite settings table; Web ΓåÆ localStorage
 */
export async function clearUser() {
  if (isMobile) {
    await _sqliteRemove("user");
  } else {
    localStorage.removeItem("user");
  }
}

/**
 * Save subscription data
 * Native ΓåÆ SQLite settings table; Web ΓåÆ localStorage
 * @param {object} subscription - Subscription object to save
 */
export async function saveSubscription(subscription) {
  if (!subscription) {
    // ╫É╫¥ subscription ╫ö╫ò╫É null, ╫á╫₧╫ù╫º ╫É╫¬ ╫ö╫₧╫ñ╫¬╫ù ╫æ╫₧╫º╫ò╫¥ ╫£╫⌐╫₧╫ò╫¿ "null"
    await clearSubscription();
    return;
  }
  const subscriptionString = JSON.stringify(subscription);
  if (isMobile) {
    await _sqliteSave("subscription", subscriptionString);
  } else {
    localStorage.setItem("subscription", subscriptionString);
  }
}

/**
 * Get subscription data
 * Native ΓåÆ SQLite settings table; Web ΓåÆ localStorage
 * @returns {Promise<object|null>} The stored subscription object or null
 */
export async function getSubscription() {
  let subscriptionString;
  if (isMobile) {
    subscriptionString = await _sqliteGet("subscription");
  } else {
    subscriptionString = localStorage.getItem("subscription");
  }

  // ╫ÿ╫Ö╫ñ╫ò╫£ ╫á╫¢╫ò╫ƒ ╫æ-null ╫ò╫₧╫ù╫¿╫ò╫û╫ò╫¬ ╫¿╫Ö╫º╫ò╫¬
  if (
    !subscriptionString ||
    subscriptionString === "null" ||
    subscriptionString === "undefined"
  ) {
    return null;
  }

  try {
    return JSON.parse(subscriptionString);
  } catch (e) {
    console.error("Error parsing subscription:", e);
    return null;
  }
}

/**
 * Clear subscription data
 * Native ΓåÆ SQLite settings table; Web ΓåÆ localStorage
 */
export async function clearSubscription() {
  if (isMobile) {
    await _sqliteRemove("subscription");
  } else {
    localStorage.removeItem("subscription");
  }
}

// ΓöÇΓöÇΓöÇ Permissions (organisation role permissions array) ΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇ

/**
 * Save organisation permissions array
 */
export async function savePermissions(permissions) {
  const str = JSON.stringify(permissions || []);
  if (isMobile) {
    await _sqliteSave("permissions", str);
  } else {
    localStorage.setItem("permissions", str);
  }
}

/**
 * Get organisation permissions array
 */
export async function getPermissions() {
  let str;
  if (isMobile) {
    str = await _sqliteGet("permissions");
  } else {
    str = localStorage.getItem("permissions");
  }
  if (!str || str === "null") return [];
  try {
    return JSON.parse(str);
  } catch (e) {
    return [];
  }
}

/**
 * Clear organisation permissions
 */
export async function clearPermissions() {
  if (isMobile) {
    await _sqliteRemove("permissions");
  } else {
    localStorage.removeItem("permissions");
  }
}

const SAVED_ACCOUNTS_KEY = "saved_accounts";

export async function getSavedAccounts() {
  let value;
  if (isMobile) {
    ({ value } = await Preferences.get({ key: SAVED_ACCOUNTS_KEY }));
  } else {
    value = localStorage.getItem(SAVED_ACCOUNTS_KEY);
  }

  if (!value) return [];

  try {
    const accounts = JSON.parse(value);
    return Array.isArray(accounts) ? accounts : [];
  } catch (_) {
    return [];
  }
}

export async function saveSavedAccounts(accounts) {
  const value = JSON.stringify(accounts || []);
  if (isMobile) {
    await Preferences.set({ key: SAVED_ACCOUNTS_KEY, value });
  } else {
    localStorage.setItem(SAVED_ACCOUNTS_KEY, value);
  }
}

export async function upsertSavedAccount(account) {
  if (!account?.user?.id || !account?.token) return [];

  const accounts = await getSavedAccounts();
  const accountId = String(account.user.id);
  const nextAccounts = [
    { ...account, user: { ...account.user, id: accountId } },
    ...accounts.filter((item) => String(item.user?.id) !== accountId),
  ];
  await saveSavedAccounts(nextAccounts);
  return nextAccounts;
}

export async function removeSavedAccount(userId) {
  const accounts = await getSavedAccounts();
  const nextAccounts = accounts.filter(
    (item) => String(item.user?.id) !== String(userId),
  );
  await saveSavedAccounts(nextAccounts);
  return nextAccounts;
}

/**
 * Clear all stored data
 */
export async function clearAllData() {
  await clearToken();
  await clearRefreshToken();
  await clearUser();
  await clearSubscription();
  await clearPdfUsage();
  await clearPermissions();
}

// ΓöÇΓöÇΓöÇ PDF Usage (dedicated key ΓÇö never overwritten by saveUser) ΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇ

/**
 * Save PDF usage data as a separate key
 * This is stored independently from the user blob so that calls to saveUser()
 * can never accidentally erase it.
 * Native ΓåÆ SQLite settings table (key: "pdf_usage"); Web ΓåÆ localStorage
 * @param {object} pdfUsage - PDF usage statistics object
 */
export async function savePdfUsage(pdfUsage) {
  if (!pdfUsage) return;
  const str = JSON.stringify(pdfUsage);
  if (isMobile) {
    await _sqliteSave("pdf_usage", str);
  } else {
    localStorage.setItem("pdf_usage", str);
  }
  console.log("[tokenStorage] Γ£à pdf_usage saved independently");
}

/**
 * Get PDF usage data
 * Falls back to user.pdf_usage for backward compatibility
 * @returns {Promise<object|null>}
 */
export async function getPdfUsage() {
  let str;
  if (isMobile) {
    str = await _sqliteGet("pdf_usage");
  } else {
    str = localStorage.getItem("pdf_usage");
  }

  if (str && str !== "null" && str !== "undefined") {
    try {
      return JSON.parse(str);
    } catch (e) {
      console.error("[tokenStorage] Error parsing pdf_usage:", e);
    }
  }

  // Backward compatibility: try from user blob
  const user = await getUser();
  if (user && user.pdf_usage) {
    console.log(
      "[tokenStorage] pdf_usage found in user blob (legacy), migrating...",
    );
    await savePdfUsage(user.pdf_usage);
    return user.pdf_usage;
  }

  return null;
}

/**
 * Clear PDF usage data
 */
export async function clearPdfUsage() {
  if (isMobile) {
    await _sqliteRemove("pdf_usage");
  } else {
    localStorage.removeItem("pdf_usage");
  }
}

// ΓöÇΓöÇΓöÇ Policy Acceptance ΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇ
// Native: in-memory only (per session ΓÇô no persistence needed on a locked device)
// Web:    localStorage (persistent ΓÇô user never sees the dialog again)

let _policyAcceptedInMemory = false;

/**
 * Mark policy as accepted
 * Native ΓåÆ in-memory flag (resets on app restart)
 * Web    ΓåÆ localStorage (persists forever)
 */
export function savePolicyAccepted() {
  if (isMobile) {
    _policyAcceptedInMemory = true;
  } else {
    localStorage.setItem("policy_accepted", "1");
  }
}

/**
 * Check if policy was already accepted
 * Native ΓåÆ in-memory flag
 * Web    ΓåÆ localStorage
 * @returns {boolean}
 */
export function getPolicyAccepted() {
  if (isMobile) {
    return _policyAcceptedInMemory;
  } else {
    return localStorage.getItem("policy_accepted") === "1";
  }
}

// ΓöÇΓöÇΓöÇ First Install Flag (Slim Sync) ΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇΓöÇ
// Marks that the very first dependency sync on this device has completed.
// Native ΓåÆ persisted in SQLite settings table. Web ΓåÆ localStorage.

/**
 * Check whether the first install dependency sync already completed on this device.
 * @returns {Promise<boolean>}
 */
export async function getFirstInstallDone() {
  if (isMobile) {
    const value = await _sqliteGet("first_install");
    return value === "done";
  }
  return localStorage.getItem("first_install") === "done";
}

/**
 * Mark the first install dependency sync as completed on this device.
 */
export async function setFirstInstallDone() {
  if (isMobile) {
    await _sqliteSave("first_install", "done");
  } else {
    localStorage.setItem("first_install", "done");
  }
}
