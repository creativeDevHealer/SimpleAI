import { t } from '@/plugins/i18n'
/**
 * useSocketEvents - ניהול חיבור WebSocket ואירועים
 *
 * אחראי על:
 * - אתחול החיבור לסוקט כשהמשתמש מחובר
 * - ניהול join_room לחדר אישי (user_{id})
 * - האזנה לאירועים מהשרת ועיבודם
 * - ניקוי ב-logout
 *
 * אירועים מטופלים:
 * - categories_updated: עדכון קטגוריות גלובליות ב-SQLite (אופליין)
 * - standards_updated: עדכון תקנים גלובליים + קטגוריות תקנים ב-SQLite (אופליין)
 * - tags_updated: עדכון תגיות גלובליות ב-SQLite (אופליין)
 *
 * שימוש:
 *   import { useSocketEvents } from '@/composables/useSocketEvents'
 *   useSocketEvents()  // קורא פעם אחת ב-App.vue
 */
import { watch, onBeforeUnmount } from "vue";
import { Capacitor } from "@capacitor/core";
import { App } from "@capacitor/app";
import {
  socket,
  isSocketReady,
  initializeSocket,
  setCurrentUserId,
} from "@/plugins/socket";
import { useSnackbar } from "@/composables/useSnackbar";
import { useAuthStore } from "@/stores/auth";

// Track the socket instance that owns the handlers. Socket.IO keeps handlers
// across reconnects, so rebinding on every connect would process events twice.
let registeredSocket = null;
let folderRefreshTimer = null;

/**
 * Bind all WebSocket event handlers to the socket instance.
 * Safe to call multiple times — guarded by listenersRegistered flag.
 */
function registerListeners(socketInstance, showSnackbar) {
  if (!socketInstance || registeredSocket === socketInstance) return;

  if (registeredSocket) removeListeners(registeredSocket);

  console.log("🔌 [useSocketEvents] Registering event listeners");

  // ===== categories_updated: Admin pushed global categories =====
  socketInstance.on("categories_updated", async (payload) => {
    console.log("📡 [useSocketEvents] Received categories_updated:", payload);

    const categories = payload?.categories;
    if (!Array.isArray(categories)) {
      console.warn(
        "[useSocketEvents] categories_updated: invalid payload, expected categories array",
      );
      return;
    }

    // On native: persist to SQLite for offline use
    if (Capacitor.isNativePlatform()) {
      try {
        const { default: databaseService } = await import(
          "@/services/DatabaseService"
        );
        await databaseService.ensureInitialized();

        // Full refresh — same strategy as SyncService.syncCategories()
        await databaseService.db.run("DELETE FROM categories");

        const now = new Date().toISOString();
        for (const cat of categories) {
          await databaseService.db.run(
            `INSERT INTO categories (id, uuid, name, icon, color, is_active, synced, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)`,
            [
              cat.id ?? null,
              cat.uuid,
              cat.name,
              cat.icon || "",
              cat.color || null,
              cat.is_active ?? 1,
              cat.created_at || now,
              cat.updated_at || now,
            ],
          );
        }
        console.log(
          `✅ [useSocketEvents] Saved ${categories.length} categories to SQLite`,
        );
      } catch (err) {
        console.error(
          "[useSocketEvents] Failed to save categories to SQLite:",
          err,
        );
      }
    }

    showSnackbar(t('socket.globalCategoriesUpdated'), "info");
  });

  // ===== standards_updated: Admin pushed global standards =====
  socketInstance.on("standards_updated", async (payload) => {
    console.log("📡 [useSocketEvents] Received standards_updated:", payload);

    const { standard_categories, standards } = payload || {};

    if (Capacitor.isNativePlatform()) {
      try {
        const { default: databaseService } = await import(
          "@/services/DatabaseService"
        );
        await databaseService.ensureInitialized();
        const now = new Date().toISOString();

        // Full refresh — standard_categories
        await databaseService.db.run("DELETE FROM standard_categories");
        for (const cat of standard_categories || []) {
          await databaseService.db.run(
            `INSERT INTO standard_categories (uuid, name, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?)`,
            [
              cat.uuid,
              cat.name,
              cat.is_active ?? 1,
              cat.created_at || now,
              cat.updated_at || now,
            ],
          );
        }

        // Full refresh — global_standards
        await databaseService.db.run("DELETE FROM global_standards");
        for (const std of standards || []) {
          // Attempt to download image as local file for offline use
          let imageLocalPath = std.standard_image || "";
          if (std.standard_image_url) {
            try {
              const { default: fileStorageService } = await import(
                "@/services/FileStorageService"
              );
              const downloaded = await fileStorageService.downloadAndSave(
                std.standard_image_url,
                "global-standards",
                `${std.uuid}.jpg`,
              );
              if (downloaded) {
                imageLocalPath = downloaded;
              }
            } catch {}
          }
          await databaseService.db.run(
            `INSERT INTO global_standards (uuid, name, description, category_uuid, standard_image, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
            [
              std.uuid,
              std.name,
              std.description || "",
              std.category_uuid || "",
              imageLocalPath,
              std.is_active ?? 1,
              std.created_at || now,
              std.updated_at || now,
            ],
          );
        }
        console.log(
          `✅ [useSocketEvents] Saved ${(standards || []).length} standards + ${
            (standard_categories || []).length
          } categories to SQLite`,
        );
      } catch (err) {
        console.error(
          "[useSocketEvents] Failed to save standards to SQLite:",
          err,
        );
      }
    }

    showSnackbar(t('socket.globalStandardsUpdated'), "info");
  });

  // ===== tags_updated: Admin pushed global tags =====
  socketInstance.on("tags_updated", async (payload) => {
    console.log("📡 [useSocketEvents] Received tags_updated:", payload);

    const tags = payload?.tags;
    if (!Array.isArray(tags)) {
      console.warn(
        "[useSocketEvents] tags_updated: invalid payload, expected tags array",
      );
      return;
    }

    if (Capacitor.isNativePlatform()) {
      try {
        const { default: databaseService } = await import(
          "@/services/DatabaseService"
        );
        await databaseService.ensureInitialized();
        const now = new Date().toISOString();

        // Full refresh
        await databaseService.db.run("DELETE FROM tags");
        for (const tag of tags) {
          await databaseService.db.run(
            `INSERT INTO tags (uuid, name, issue_name, category_name, area_name, defect_text, recommendation_text, custom_standard_text, is_active, synced, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)`,
            [
              tag.uuid,
              tag.name,
              tag.issue_name || null,
              tag.category_name || null,
              tag.area_name || null,
              tag.defect_text || "",
              tag.recommendation_text || "",
              tag.custom_standard_text || "",
              tag.is_active ?? 1,
              tag.created_at || now,
              tag.updated_at || now,
            ],
          );
        }
        console.log(`✅ [useSocketEvents] Saved ${tags.length} tags to SQLite`);
      } catch (err) {
        console.error("[useSocketEvents] Failed to save tags to SQLite:", err);
      }
    }

    showSnackbar(t('socket.tagsUpdated'), "info");
  });

  // ===== areas_updated: Admin pushed global areas =====
  socketInstance.on("areas_updated", async (payload) => {
    console.log("📡 [useSocketEvents] Received areas_updated:", payload);

    const areas = payload?.areas;
    if (!Array.isArray(areas)) {
      console.warn(
        "[useSocketEvents] areas_updated: invalid payload, expected areas array",
      );
      return;
    }

    if (Capacitor.isNativePlatform()) {
      try {
        const { default: databaseService } = await import(
          "@/services/DatabaseService"
        );
        await databaseService.ensureInitialized();
        const now = new Date().toISOString();

        await databaseService.db.run("DELETE FROM areas");
        for (const area of areas) {
          await databaseService.db.run(
            `INSERT INTO areas (id, uuid, name, icon, color, is_active, synced, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)`,
            [
              area.id ?? null,
              area.uuid,
              area.name,
              area.icon || "",
              area.color || null,
              area.is_active ?? 1,
              area.created_at || now,
              area.updated_at || now,
            ],
          );
        }
        console.log(
          `✅ [useSocketEvents] Saved ${areas.length} areas to SQLite`,
        );
      } catch (err) {
        console.error("[useSocketEvents] Failed to save areas to SQLite:", err);
      }
    }

    showSnackbar(t('socket.areasUpdated'), "info");
  });

  // ===== permissions_updated: Admin changed role permissions =====
  // Triggered when an org admin updates the permissions of a role.
  // Calls me(true) immediately so the user sees the new capabilities
  // without needing to log out or wait for the throttle.
  socketInstance.on("permissions_updated", async () => {
    console.log(
      "📡 [useSocketEvents] Received permissions_updated — refreshing permissions...",
    );
    try {
      const authStore = useAuthStore();
      await authStore.me(true);
      console.log("✅ [useSocketEvents] Permissions refreshed via WebSocket");
    } catch (err) {
      console.error("[useSocketEvents] Failed to refresh permissions:", err);
    }
  });

  socketInstance.on("folders_changed", (payload) => {
    const revision = Number(payload?.revision) || 0;
    console.log(
      `[useSocketEvents] Received folders_changed revision=${revision}`,
    );
    clearTimeout(folderRefreshTimer);
    folderRefreshTimer = setTimeout(async () => {
      try {
        const authStore = useAuthStore();
        const organizationId = authStore.user?.organization_id;
        if (!organizationId) return;

        const { default: organizationFolderSyncService } = await import(
          "@/services/OrganizationFolderSyncService"
        );
        const localState = await organizationFolderSyncService.getLocalState(
          organizationId,
        );
        if (revision && revision <= Number(localState.latest_revision)) return;

        if (localState.initialized) {
          await organizationFolderSyncService.sync(organizationId, "pull");
        } else {
          await organizationFolderSyncService.refreshSnapshot(organizationId);
        }
        window.dispatchEvent(new CustomEvent("organization-folders-updated"));
      } catch (err) {
        console.error("[useSocketEvents] Failed to refresh folders:", err);
      }
    }, 250);
  });

  socketInstance.on("folder_files_changed", (payload) => {
    window.dispatchEvent(
      new CustomEvent("organization-folder-files-updated", {
        detail: { folderUuids: payload?.folder_uuids || [] },
      }),
    );
  });

  registeredSocket = socketInstance;
  console.log("✅ [useSocketEvents] All listeners registered");
}

/** Remove all event handlers and reset flag */
function removeListeners(socketInstance) {
  if (!socketInstance) return;
  socketInstance.off("categories_updated");
  socketInstance.off("standards_updated");
  socketInstance.off("tags_updated");
  socketInstance.off("areas_updated");
  socketInstance.off("permissions_updated");
  socketInstance.off("folders_changed");
  socketInstance.off("folder_files_changed");
  clearTimeout(folderRefreshTimer);
  folderRefreshTimer = null;
  if (registeredSocket === socketInstance) registeredSocket = null;
  console.log("🔌 [useSocketEvents] Listeners removed");
}

/**
 * Composable entry point — call once in App.vue.
 * Handles full connection lifecycle: connect on login, disconnect on logout,
 * re-register handlers after reconnect.
 */
export function useSocketEvents() {
  const authStore = useAuthStore();
  const { showSnackbar } = useSnackbar();
  let appStateListener = null;

  if (Capacitor.isNativePlatform()) {
    App.addListener("appStateChange", async ({ isActive }) => {
      if (!isActive || !authStore.token || !authStore.user?.organization_id) {
        return;
      }

      try {
        await connect();
        const { default: syncService } = await import("@/services/SyncService");
        await syncService.syncOrganizationFolders("pull");
        window.dispatchEvent(new CustomEvent("organization-folders-updated"));
        window.dispatchEvent(
          new CustomEvent("organization-folder-files-updated"),
        );
      } catch (err) {
        console.error(
          "[useSocketEvents] Failed to refresh folders after app resume:",
          err,
        );
      }
    }).then((listener) => {
      appStateListener = listener;
    });
  }

  /**
   * Connect socket and register listeners for the authenticated user.
   * Idempotent — socket.js guards against double-initialization.
   */
  async function connect() {
    const userId = authStore.user?.id;
    if (!userId) return;

    setCurrentUserId(String(userId));
    const sock = await initializeSocket();

    if (sock) {
      registerListeners(sock, showSnackbar);
    }
  }

  // Watch isSocketReady: re-register handlers on every (re)connect
  // This covers both initial connect and automatic reconnection after drop
  const stopReadyWatch = watch(
    () => isSocketReady.value,
    (ready) => {
      if (ready && socket.value) {
        registerListeners(socket.value, showSnackbar);
      }
    },
  );

  // Token can be restored before the user record. Watching both prevents a
  // missed Native connection when user hydration completes a moment later.
  const stopAuthWatch = watch(
    () => [authStore.token, authStore.user?.id],
    async ([token, userId]) => {
      if (token && userId) {
        await connect();
      } else if (!token) {
        // Logout — socket.js disconnectSocket() is called by auth store
        removeListeners(socket.value);
      }
    },
    { immediate: true },
  );

  onBeforeUnmount(() => {
    stopReadyWatch();
    stopAuthWatch();
    removeListeners(socket.value);
    appStateListener?.remove();
  });
}
