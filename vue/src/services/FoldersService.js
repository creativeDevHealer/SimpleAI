import databaseService from "./DatabaseService";
import organizationFolderSyncService from "./OrganizationFolderSyncService";
import networkService from "./NetworkService";
import { useAuthStore } from "@/stores/auth";
import {
  MAX_FOLDER_DEPTH,
  collectDescendantFolderUuids,
  flattenFolderTree,
  getDocumentKey,
  getFolderDepth,
  getFolderMoveTargets,
  normalizeDocumentType,
  normalizeFolder,
  repairFolderHierarchy,
} from "../utils/folderHierarchy.js";

const WEB_FOLDER_PREFIX = "folder_";
const WEB_ASSIGNMENT_PREFIX = "report_folder_";
const WEB_MIGRATION_VERSION = 3;

class FoldersService {
  constructor() {
    this.db = databaseService;
    this.defaultFolderName = "All reports";
    this.maxFolderDepth = MAX_FOLDER_DEPTH;
  }

  getOrganizationId() {
    const authStore = useAuthStore();
    return authStore.user?.organization_id || null;
  }

  async getCanonicalSnapshot() {
    const organizationId = this.getOrganizationId();
    if (!organizationId) return null;

    try {
      if (this.db.platform === "web") {
        const localSnapshot =
          await organizationFolderSyncService.loadLocalSnapshot(organizationId);
        if (localSnapshot.status?.initialized) return localSnapshot;

        const statusResponse =
          await organizationFolderSyncService.getServerStatus();
        if (!statusResponse.status || !statusResponse.data?.initialized) {
          return null;
        }
        return organizationFolderSyncService.refreshSnapshot(organizationId);
      }

      const snapshot = await organizationFolderSyncService.loadLocalSnapshot(
        organizationId,
      );
      return snapshot.status?.initialized ? snapshot : null;
    } catch (error) {
      console.warn("[Folders] Canonical folders are unavailable:", error);
      return null;
    }
  }

  async getLegacyBootstrapPreview(userId, documents = []) {
    const statusResponse =
      await organizationFolderSyncService.getServerStatus();
    if (!statusResponse.status) {
      throw new Error(statusResponse.message || "Folder status failed");
    }
    if (statusResponse.data?.initialized) {
      return { status: statusResponse.data, initialized: true };
    }

    const [foldersResult, assignmentsResult] = await Promise.all([
      this.getUserFolders(userId),
      this.getAllReportAssignments(userId),
    ]);
    const folders = foldersResult.data.map((folder) => ({
      uuid: folder.uuid,
      name: folder.name,
      parent_uuid: folder.is_default === 1 ? null : folder.parent_uuid || null,
      sort_order: Number(folder.sort_order) || 0,
      is_default: folder.is_default === 1 ? 1 : 0,
      created_at: folder.created_at || null,
      updated_at: folder.updated_at || null,
    }));
    const validFolderUuids = new Set(
      folders
        .filter((folder) => folder.is_default !== 1)
        .map((folder) => folder.uuid),
    );
    const documentsByUuid = new Map();
    for (const document of documents) {
      if (!document?.uuid) continue;
      const documentType = normalizeDocumentType(
        document.document_type || document.reportType || document.type,
      );
      if (!documentType) continue;
      const matches = documentsByUuid.get(document.uuid) || [];
      if (!matches.includes(documentType)) matches.push(documentType);
      documentsByUuid.set(document.uuid, matches);
    }

    const assignments = [];
    let skippedAssignments = 0;
    for (const assignment of assignmentsResult.data) {
      if (!validFolderUuids.has(assignment.folder_uuid)) {
        skippedAssignments++;
        continue;
      }
      const explicitType = assignment.document_type
        ? normalizeDocumentType(assignment.document_type)
        : null;
      const matchingTypes = explicitType
        ? [explicitType]
        : documentsByUuid.get(assignment.report_uuid) || [];
      if (matchingTypes.length !== 1) {
        skippedAssignments++;
        continue;
      }
      assignments.push({
        document_type: matchingTypes[0],
        document_uuid: assignment.report_uuid,
        folder_uuid: assignment.folder_uuid,
      });
    }

    return {
      status: statusResponse.data,
      initialized: false,
      folders,
      assignments,
      skipped_assignments: skippedAssignments,
    };
  }

  async queueCanonicalOperation(action, payload) {
    const organizationId = this.getOrganizationId();
    if (!organizationId) throw new Error("Organization ID is required");

    const result = await organizationFolderSyncService.queueOperation(
      organizationId,
      action,
      payload,
    );
    if (this.db.platform !== "web" && networkService.isConnected()) {
      try {
        await organizationFolderSyncService.sync(organizationId);
      } catch (error) {
        console.info("[Folders] Operation queued for the next sync:", error);
      }
    }
    return result;
  }

  normalizeFolder(folder) {
    return normalizeFolder(folder);
  }

  parseStoredJson(key, fallback = null) {
    try {
      const value = localStorage.getItem(key);
      return value ? JSON.parse(value) : fallback;
    } catch (error) {
      console.warn(`[Folders] Could not parse ${key}:`, error);
      return fallback;
    }
  }

  getWebFolderKeys() {
    return Object.keys(localStorage).filter((key) =>
      key.startsWith(WEB_FOLDER_PREFIX),
    );
  }

  getWebAssignmentKeys() {
    return Object.keys(localStorage).filter((key) =>
      key.startsWith(WEB_ASSIGNMENT_PREFIX),
    );
  }

  getWebFolders(userId) {
    return this.getWebFolderKeys()
      .map((key) => this.normalizeFolder(this.parseStoredJson(key)))
      .filter((folder) => folder?.user_id === userId);
  }

  getWebAssignments(userId = null) {
    const validFolderUuids = userId
      ? new Set(this.getWebFolders(userId).map((folder) => folder.uuid))
      : null;
    const assignments = this.getWebAssignmentKeys()
      .map((key) => this.parseStoredJson(key))
      .filter(
        (assignment) => assignment?.report_uuid && assignment?.folder_uuid,
      );
    return validFolderUuids
      ? assignments.filter((assignment) =>
          validFolderUuids.has(assignment.folder_uuid),
        )
      : assignments;
  }

  async migrateWebStorage(userId) {
    const markerKey = `simpleai_folders_schema_${userId}`;
    if (Number(localStorage.getItem(markerKey) || 0) >= WEB_MIGRATION_VERSION) {
      return;
    }

    const canonicalFolders = this.getWebFolders(userId);
    const folderUuidByLegacyId = new Map();
    const legacyOwnerKey = "simpleai_legacy_folders_owner";
    const legacyOwner = localStorage.getItem(legacyOwnerKey);
    const canImportUnscopedLegacy =
      !legacyOwner || legacyOwner === String(userId);
    let importedUnscopedLegacy = false;

    for (const folder of canonicalFolders) {
      const normalized = {
        ...folder,
        parent_uuid: folder.is_default === 1 ? null : folder.parent_uuid,
      };
      localStorage.setItem(
        `${WEB_FOLDER_PREFIX}${folder.uuid}`,
        JSON.stringify(normalized),
      );
      folderUuidByLegacyId.set(String(folder.id ?? folder.uuid), folder.uuid);
    }

    const legacyFolders = this.parseStoredJson("simpleai_folders", []);
    if (Array.isArray(legacyFolders)) {
      for (const legacyFolder of legacyFolders) {
        if (
          legacyFolder.user_id &&
          String(legacyFolder.user_id) !== String(userId)
        ) {
          continue;
        }
        if (!legacyFolder.user_id && !canImportUnscopedLegacy) continue;
        if (!legacyFolder.user_id) importedUnscopedLegacy = true;

        const legacyId = String(legacyFolder.id ?? legacyFolder.uuid ?? "");
        const uuid =
          folderUuidByLegacyId.get(legacyId) ||
          legacyFolder.uuid ||
          this.db.generateUUID();
        folderUuidByLegacyId.set(legacyId, uuid);

        if (localStorage.getItem(`${WEB_FOLDER_PREFIX}${uuid}`)) continue;

        const timestamp = this.db.getCurrentTimestamp();
        localStorage.setItem(
          `${WEB_FOLDER_PREFIX}${uuid}`,
          JSON.stringify({
            uuid,
            user_id: userId,
            name: String(legacyFolder.name || "").trim(),
            is_default: Number(legacyFolder.is_default) === 1 ? 1 : 0,
            parent_uuid: null,
            created_at:
              legacyFolder.created_at || legacyFolder.createdAt || timestamp,
            updated_at:
              legacyFolder.updated_at || legacyFolder.updatedAt || timestamp,
          }),
        );
      }
    }

    if (importedUnscopedLegacy && !legacyOwner) {
      localStorage.setItem(legacyOwnerKey, String(userId));
    }

    const legacyMapping = this.parseStoredJson(
      "simpleai_report_folder_mapping",
      {},
    );
    if (legacyMapping && typeof legacyMapping === "object") {
      for (const [reportUuid, legacyFolderId] of Object.entries(
        legacyMapping,
      )) {
        const folderUuid =
          folderUuidByLegacyId.get(String(legacyFolderId)) || legacyFolderId;
        if (
          !folderUuid ||
          !localStorage.getItem(`${WEB_FOLDER_PREFIX}${folderUuid}`)
        ) {
          continue;
        }

        localStorage.setItem(
          `${WEB_ASSIGNMENT_PREFIX}${reportUuid}_${folderUuid}`,
          JSON.stringify({
            report_uuid: reportUuid,
            folder_uuid: folderUuid,
            created_at: this.db.getCurrentTimestamp(),
          }),
        );
      }
    }

    localStorage.setItem(markerKey, String(WEB_MIGRATION_VERSION));
  }

  async ensureDefaultFolder(userId) {
    await this.db.ensureInitialized();

    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) return true;

    if (this.db.platform === "web") {
      await this.migrateWebStorage(userId);
      const defaultFolder = this.getWebFolders(userId).find(
        (folder) => folder.is_default === 1,
      );
      if (!defaultFolder) {
        await this.createFolder(userId, this.defaultFolderName, true);
      }
      return true;
    }

    const result = await this.db.safeQuery(
      "SELECT uuid FROM folders WHERE user_id = ? AND is_default = 1 LIMIT 1",
      [userId],
    );
    if (!result.values?.length) {
      await this.createFolder(userId, this.defaultFolderName, true);
    }
    return true;
  }

  async createFolder(userId, folderName, isDefault = false, parentUuid = null) {
    await this.db.ensureInitialized();

    const name = String(folderName || "").trim();
    if (!name) throw new Error("Folder name is required");
    if (isDefault && parentUuid) {
      throw new Error("Default folder cannot have a parent");
    }

    if (parentUuid) {
      const parentResult = await this.getFolder(parentUuid);
      const parent = parentResult.data;
      if (
        !parent ||
        (!parentResult.canonical && String(parent.user_id) !== String(userId))
      ) {
        throw new Error("Parent folder not found");
      }
      if (parent.is_default === 1) {
        throw new Error("Default folder cannot contain subfolders");
      }

      const foldersResult = await this.getUserFolders(userId);
      if (
        this.getFolderDepth(parentUuid, foldersResult.data) >=
        this.maxFolderDepth
      ) {
        throw new Error("Maximum folder depth reached");
      }
    }

    const foldersResult = await this.getUserFolders(userId);
    const siblingOrders = foldersResult.data
      .filter((folder) => folder.parent_uuid === (parentUuid || null))
      .map((folder) => Number(folder.sort_order) || 0);
    const folderData = {
      uuid: this.db.generateUUID(),
      user_id: userId,
      name,
      is_default: isDefault ? 1 : 0,
      parent_uuid: parentUuid || null,
      sort_order: siblingOrders.length > 0 ? Math.max(...siblingOrders) + 1 : 0,
      created_at: this.db.getCurrentTimestamp(),
      updated_at: this.db.getCurrentTimestamp(),
    };

    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      await this.queueCanonicalOperation("folder.create", {
        uuid: folderData.uuid,
        name: folderData.name,
        parent_uuid: folderData.parent_uuid,
        sort_order: folderData.sort_order,
      });
      return { success: true, uuid: folderData.uuid, data: folderData };
    }

    if (this.db.platform === "web") {
      localStorage.setItem(
        `${WEB_FOLDER_PREFIX}${folderData.uuid}`,
        JSON.stringify(folderData),
      );
    } else {
      await this.db.safeRun(
        `INSERT INTO folders
          (uuid, user_id, name, is_default, parent_uuid, sort_order, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
        [
          folderData.uuid,
          folderData.user_id,
          folderData.name,
          folderData.is_default,
          folderData.parent_uuid,
          folderData.sort_order,
          folderData.created_at,
          folderData.updated_at,
        ],
      );
    }

    return { success: true, uuid: folderData.uuid, data: folderData };
  }

  async getUserFolders(userId) {
    await this.db.ensureInitialized();

    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      return {
        success: true,
        data: repairFolderHierarchy(
          canonicalSnapshot.folders.map((folder) =>
            this.normalizeFolder({ ...folder, user_id: userId }),
          ),
        ),
        canonical: true,
      };
    }

    if (this.db.platform === "web") {
      await this.migrateWebStorage(userId);
      const storedFolders = this.getWebFolders(userId);
      const folders = repairFolderHierarchy(storedFolders).sort(
        (first, second) => {
          if (first.is_default !== second.is_default) {
            return second.is_default - first.is_default;
          }
          return (
            first.sort_order - second.sort_order ||
            new Date(first.created_at) - new Date(second.created_at)
          );
        },
      );
      for (const folder of folders) {
        const storedFolder = storedFolders.find(
          (stored) => stored.uuid === folder.uuid,
        );
        if (storedFolder?.parent_uuid !== folder.parent_uuid) {
          localStorage.setItem(
            `${WEB_FOLDER_PREFIX}${folder.uuid}`,
            JSON.stringify(folder),
          );
        }
      }
      return { success: true, data: folders };
    }

    const result = await this.db.safeQuery(
      `SELECT * FROM folders
       WHERE user_id = ? AND deleted_at IS NULL
       ORDER BY is_default DESC, parent_uuid, sort_order ASC, created_at ASC`,
      [userId],
    );
    const storedFolders = (result.values || []).map((folder) =>
      this.normalizeFolder(folder),
    );
    const folders = repairFolderHierarchy(storedFolders);
    const repairs = folders
      .filter((folder) => {
        const storedFolder = storedFolders.find(
          (stored) => stored.uuid === folder.uuid,
        );
        return storedFolder?.parent_uuid !== folder.parent_uuid;
      })
      .map((folder) => ({
        statement:
          "UPDATE folders SET parent_uuid = ?, updated_at = ? WHERE uuid = ?",
        values: [
          folder.parent_uuid,
          this.db.getCurrentTimestamp(),
          folder.uuid,
        ],
      }));
    if (repairs.length > 0) await this.db.safeTransaction(repairs);
    return { success: true, data: folders };
  }

  async getFolder(folderUuid) {
    await this.db.ensureInitialized();

    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      return {
        success: true,
        canonical: true,
        data: this.normalizeFolder(
          canonicalSnapshot.folders.find(
            (folder) => folder.uuid === folderUuid && !folder.deleted_at,
          ) || null,
        ),
      };
    }

    if (this.db.platform === "web") {
      const folder = this.parseStoredJson(`${WEB_FOLDER_PREFIX}${folderUuid}`);
      return { success: true, data: this.normalizeFolder(folder) };
    }

    const result = await this.db.safeQuery(
      "SELECT * FROM folders WHERE uuid = ? AND deleted_at IS NULL LIMIT 1",
      [folderUuid],
    );
    return {
      success: true,
      data: this.normalizeFolder(result.values?.[0] || null),
    };
  }

  getFolderDepth(folderUuid, folders) {
    return getFolderDepth(folderUuid, folders);
  }

  async getFolderTree(userId) {
    const result = await this.getUserFolders(userId);
    return { success: true, data: flattenFolderTree(result.data) };
  }

  async updateFolder(folderUuid, newName) {
    await this.db.ensureInitialized();
    const name = String(newName || "").trim();
    if (!name) throw new Error("Folder name is required");

    const folderResult = await this.getFolder(folderUuid);
    if (!folderResult.data) throw new Error("Folder not found");
    const updatedAt = this.db.getCurrentTimestamp();

    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      await this.queueCanonicalOperation("folder.rename", {
        uuid: folderUuid,
        name,
      });
      return { success: true };
    }

    if (this.db.platform === "web") {
      localStorage.setItem(
        `${WEB_FOLDER_PREFIX}${folderUuid}`,
        JSON.stringify({
          ...folderResult.data,
          name,
          updated_at: updatedAt,
        }),
      );
    } else {
      await this.db.safeRun(
        "UPDATE folders SET name = ?, updated_at = ? WHERE uuid = ?",
        [name, updatedAt, folderUuid],
      );
    }
    return { success: true };
  }

  async updateFolderIcon(folderUuid, icon) {
    await this.db.ensureInitialized();
    if (!["folder", "building", "home"].includes(icon)) {
      throw new Error("Invalid folder icon");
    }

    const folderResult = await this.getFolder(folderUuid);
    if (!folderResult.data) throw new Error("Folder not found");
    const updatedAt = this.db.getCurrentTimestamp();

    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      await this.queueCanonicalOperation("folder.icon", {
        uuid: folderUuid,
        icon,
      });
      return { success: true };
    }

    if (this.db.platform === "web") {
      localStorage.setItem(
        `${WEB_FOLDER_PREFIX}${folderUuid}`,
        JSON.stringify({
          ...folderResult.data,
          icon,
          updated_at: updatedAt,
        }),
      );
    } else {
      await this.db.safeRun(
        "UPDATE folders SET icon = ?, updated_at = ? WHERE uuid = ?",
        [icon, updatedAt, folderUuid],
      );
    }
    return { success: true };
  }

  async reorderFolders(parentUuid, orderedFolderUuids) {
    await this.db.ensureInitialized();
    if (!Array.isArray(orderedFolderUuids) || orderedFolderUuids.length === 0) {
      return { success: true };
    }

    const timestamp = this.db.getCurrentTimestamp();
    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      await this.queueCanonicalOperation("folder.reorder", {
        parent_uuid: parentUuid || null,
        ordered_folder_uuids: orderedFolderUuids,
      });
      return { success: true };
    }

    if (this.db.platform === "web") {
      orderedFolderUuids.forEach((folderUuid, index) => {
        const folder = this.parseStoredJson(
          `${WEB_FOLDER_PREFIX}${folderUuid}`,
        );
        if (!folder || (folder.parent_uuid || null) !== (parentUuid || null))
          return;
        localStorage.setItem(
          `${WEB_FOLDER_PREFIX}${folderUuid}`,
          JSON.stringify({
            ...folder,
            sort_order: index,
            updated_at: timestamp,
          }),
        );
      });
      return { success: true };
    }

    await this.db.safeTransaction(
      orderedFolderUuids.map((folderUuid, index) => ({
        statement:
          "UPDATE folders SET sort_order = ?, updated_at = ? WHERE uuid = ? AND parent_uuid IS ?",
        values: [index, timestamp, folderUuid, parentUuid || null],
      })),
    );
    return { success: true };
  }

  async moveFolder(folderUuid, targetParentUuid = null) {
    await this.db.ensureInitialized();
    const folderResult = await this.getFolder(folderUuid);
    const folder = folderResult.data;
    if (!folder || folder.is_default === 1) {
      throw new Error("Folder cannot be moved");
    }

    const foldersResult = await this.getUserFolders(folder.user_id);
    const folders = foldersResult.data;
    if (targetParentUuid) {
      const allowedTargets = getFolderMoveTargets(folderUuid, folders);
      if (!allowedTargets.some((target) => target.uuid === targetParentUuid)) {
        throw new Error("Invalid folder destination");
      }
    }

    const siblingOrders = folders
      .filter(
        (item) =>
          item.uuid !== folderUuid &&
          item.parent_uuid === (targetParentUuid || null),
      )
      .map((item) => Number(item.sort_order) || 0);
    const sortOrder =
      siblingOrders.length > 0 ? Math.max(...siblingOrders) + 1 : 0;
    const timestamp = this.db.getCurrentTimestamp();

    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      await this.queueCanonicalOperation("folder.move", {
        uuid: folderUuid,
        parent_uuid: targetParentUuid || null,
      });
      return { success: true };
    }

    if (this.db.platform === "web") {
      localStorage.setItem(
        `${WEB_FOLDER_PREFIX}${folderUuid}`,
        JSON.stringify({
          ...folder,
          parent_uuid: targetParentUuid || null,
          sort_order: sortOrder,
          updated_at: timestamp,
        }),
      );
    } else {
      await this.db.safeRun(
        "UPDATE folders SET parent_uuid = ?, sort_order = ?, updated_at = ? WHERE uuid = ?",
        [targetParentUuid || null, sortOrder, timestamp, folderUuid],
      );
    }
    return { success: true };
  }

  collectDescendantFolderUuids(folderUuid, folders) {
    return collectDescendantFolderUuids(folderUuid, folders);
  }

  async deleteFolder(folderUuid) {
    await this.db.ensureInitialized();
    const folderResult = await this.getFolder(folderUuid);
    const folder = folderResult.data;
    if (!folder) throw new Error("Folder not found");
    if (folder.is_default === 1)
      throw new Error("Cannot delete default folder");

    const foldersResult = await this.getUserFolders(folder.user_id);
    const folderUuids = this.collectDescendantFolderUuids(
      folderUuid,
      foldersResult.data,
    );
    const folderUuidSet = new Set(folderUuids);

    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      await this.queueCanonicalOperation("folder.delete", {
        uuid: folderUuid,
        deleted_folder_uuids: folderUuids,
      });
      return { success: true, deletedFolderUuids: folderUuids };
    }

    if (this.db.platform === "web") {
      folderUuids.forEach((uuid) =>
        localStorage.removeItem(`${WEB_FOLDER_PREFIX}${uuid}`),
      );
      for (const key of this.getWebAssignmentKeys()) {
        const assignment = this.parseStoredJson(key);
        if (folderUuidSet.has(assignment?.folder_uuid)) {
          localStorage.removeItem(key);
        }
      }
    } else {
      const placeholders = folderUuids.map(() => "?").join(", ");
      await this.db.safeTransaction([
        {
          statement: `DELETE FROM report_folders WHERE folder_uuid IN (${placeholders})`,
          values: folderUuids,
        },
        {
          statement: `DELETE FROM folders WHERE uuid IN (${placeholders})`,
          values: folderUuids,
        },
      ]);
    }

    return { success: true, deletedFolderUuids: folderUuids };
  }

  async getAllReportAssignments(userId = null) {
    await this.db.ensureInitialized();
    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      return {
        success: true,
        data: canonicalSnapshot.assignments.map((assignment) => ({
          ...assignment,
          report_uuid: assignment.document_uuid,
        })),
        canonical: true,
      };
    }

    if (this.db.platform === "web") {
      return { success: true, data: this.getWebAssignments(userId) };
    }

    const result = userId
      ? await this.db.safeQuery(
          `SELECT assignment.report_uuid, assignment.folder_uuid, assignment.created_at
           FROM report_folders assignment
           INNER JOIN folders folder ON folder.uuid = assignment.folder_uuid
           WHERE folder.user_id = ? AND folder.deleted_at IS NULL`,
          [userId],
        )
      : await this.db.safeQuery(
          "SELECT report_uuid, folder_uuid, created_at FROM report_folders",
          [],
        );
    return { success: true, data: result.values || [] };
  }

  async addReportToFolder(reportUuid, folderUuid, documentType = "regular") {
    await this.db.ensureInitialized();
    const folderResult = await this.getFolder(folderUuid);
    if (!folderResult.data || folderResult.data.is_default === 1) {
      throw new Error("Target folder not found");
    }

    const createdAt = this.db.getCurrentTimestamp();
    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      await this.queueCanonicalOperation("assignment.set", {
        document_type: documentType,
        document_uuid: reportUuid,
        folder_uuid: folderUuid,
      });
      return { success: true };
    }

    if (this.db.platform === "web") {
      await this.removeReportFromAllFolders(
        reportUuid,
        folderResult.data.user_id,
      );
      localStorage.setItem(
        `${WEB_ASSIGNMENT_PREFIX}${reportUuid}_${folderUuid}`,
        JSON.stringify({
          report_uuid: reportUuid,
          folder_uuid: folderUuid,
          created_at: createdAt,
        }),
      );
    } else {
      await this.db.safeTransaction([
        {
          statement: "DELETE FROM report_folders WHERE report_uuid = ?",
          values: [reportUuid],
        },
        {
          statement:
            "INSERT INTO report_folders (report_uuid, folder_uuid, created_at) VALUES (?, ?, ?)",
          values: [reportUuid, folderUuid, createdAt],
        },
      ]);
    }
    return { success: true };
  }

  async removeReportFromAllFolders(
    reportUuid,
    userId = null,
    documentType = "regular",
  ) {
    await this.db.ensureInitialized();
    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      await this.queueCanonicalOperation("assignment.set", {
        document_type: documentType,
        document_uuid: reportUuid,
        folder_uuid: null,
      });
      return { success: true };
    }

    if (this.db.platform === "web") {
      const validFolderUuids = userId
        ? new Set(this.getWebFolders(userId).map((folder) => folder.uuid))
        : null;
      for (const key of this.getWebAssignmentKeys()) {
        const assignment = this.parseStoredJson(key);
        if (
          assignment?.report_uuid === reportUuid &&
          (!validFolderUuids || validFolderUuids.has(assignment.folder_uuid))
        ) {
          localStorage.removeItem(key);
        }
      }
    } else if (userId) {
      await this.db.safeRun(
        `DELETE FROM report_folders
         WHERE report_uuid = ?
           AND folder_uuid IN (SELECT uuid FROM folders WHERE user_id = ?)`,
        [reportUuid, userId],
      );
    } else {
      await this.db.safeRun(
        "DELETE FROM report_folders WHERE report_uuid = ?",
        [reportUuid],
      );
    }
    return { success: true };
  }

  async getFolderReports(folderUuid) {
    const folderResult = await this.getFolder(folderUuid);
    if (!folderResult.data) throw new Error("Folder not found");
    if (folderResult.data.is_default === 1) {
      return { success: true, data: [], isDefault: true };
    }

    const canonicalSnapshot = await this.getCanonicalSnapshot();
    if (canonicalSnapshot) {
      return {
        success: true,
        data: canonicalSnapshot.assignments
          .filter((assignment) => assignment.folder_uuid === folderUuid)
          .map((assignment) =>
            getDocumentKey(
              assignment.document_uuid || assignment.report_uuid,
              assignment.document_type,
            ),
          ),
        isDefault: false,
        canonical: true,
      };
    }

    if (this.db.platform !== "web") {
      const result = await this.db.safeQuery(
        "SELECT report_uuid FROM report_folders WHERE folder_uuid = ?",
        [folderUuid],
      );
      return {
        success: true,
        data: (result.values || []).map((assignment) => assignment.report_uuid),
        isDefault: false,
      };
    }

    const assignments = await this.getAllReportAssignments(
      folderResult.data.user_id,
    );
    return {
      success: true,
      data: assignments.data
        .filter((assignment) => assignment.folder_uuid === folderUuid)
        .map((assignment) => assignment.report_uuid),
      isDefault: false,
    };
  }

  async getReportFolder(reportUuid) {
    const assignments = await this.getAllReportAssignments();
    const assignment = assignments.data.find(
      (item) => item.report_uuid === reportUuid,
    );
    if (!assignment) return { success: true, data: null };
    return this.getFolder(assignment.folder_uuid);
  }

  async getFolderCounts(userId) {
    const [foldersResult, assignmentsResult] = await Promise.all([
      this.getUserFolders(userId),
      this.getAllReportAssignments(userId),
    ]);
    const directCounts = new Map();
    for (const assignment of assignmentsResult.data) {
      directCounts.set(
        assignment.folder_uuid,
        (directCounts.get(assignment.folder_uuid) || 0) + 1,
      );
    }
    return {
      success: true,
      data: foldersResult.data.map((folder) => ({
        uuid: folder.uuid,
        count: directCounts.get(folder.uuid) || 0,
      })),
    };
  }

  async migrateLegacyReportAssignments(userId, reports) {
    const migrationKey = `folder_assignments_v22_${userId}`;
    if (this.db.platform === "web") {
      if (localStorage.getItem(migrationKey) === "1") {
        return { success: true, migrated: 0 };
      }
    } else {
      const migrationResult = await this.db.safeQuery(
        "SELECT value FROM settings WHERE key = ? LIMIT 1",
        [migrationKey],
      );
      if (migrationResult.values?.[0]?.value === "1") {
        return { success: true, migrated: 0 };
      }
    }

    // Canonical organization folders already own their assignments. Running
    // the legacy migration here would turn local cleanup into server mutations.
    if (await this.getCanonicalSnapshot()) {
      if (this.db.platform === "web") {
        localStorage.setItem(migrationKey, "1");
      } else {
        await this.db.safeRun(
          `INSERT INTO settings (key, value, synced, updated_at)
            VALUES (?, '1', 1, ?)
            ON CONFLICT(key) DO UPDATE SET value = '1', synced = 1, updated_at = excluded.updated_at`,
          [migrationKey, this.db.getCurrentTimestamp()],
        );
      }
      return { success: true, migrated: 0 };
    }

    const foldersResult = await this.getUserFolders(userId);
    const validFolderUuids = new Set(
      foldersResult.data
        .filter((folder) => folder.is_default !== 1)
        .map((folder) => folder.uuid),
    );
    const assignmentsResult = await this.getAllReportAssignments(userId);
    const assignedReportUuids = new Set(
      assignmentsResult.data.map((assignment) => assignment.report_uuid),
    );
    const pendingAssignments = [];

    for (const report of reports) {
      if (
        !report?.uuid ||
        !report.folder_uuid ||
        assignedReportUuids.has(report.uuid) ||
        !validFolderUuids.has(report.folder_uuid)
      ) {
        continue;
      }
      assignedReportUuids.add(report.uuid);
      pendingAssignments.push({
        report_uuid: report.uuid,
        folder_uuid: report.folder_uuid,
        created_at: this.db.getCurrentTimestamp(),
      });
    }

    if (this.db.platform === "web") {
      for (const assignment of assignmentsResult.data) {
        await this.removeReportFromAllFolders(assignment.report_uuid, userId);
        localStorage.setItem(
          `${WEB_ASSIGNMENT_PREFIX}${assignment.report_uuid}_${assignment.folder_uuid}`,
          JSON.stringify(assignment),
        );
      }
      for (const assignment of pendingAssignments) {
        localStorage.setItem(
          `${WEB_ASSIGNMENT_PREFIX}${assignment.report_uuid}_${assignment.folder_uuid}`,
          JSON.stringify(assignment),
        );
      }
      localStorage.setItem(migrationKey, "1");
    } else {
      await this.db.safeTransaction([
        ...pendingAssignments.map((assignment) => ({
          statement:
            "INSERT OR IGNORE INTO report_folders (report_uuid, folder_uuid, created_at) VALUES (?, ?, ?)",
          values: [
            assignment.report_uuid,
            assignment.folder_uuid,
            assignment.created_at,
          ],
        })),
        {
          statement: `INSERT INTO settings (key, value, synced, updated_at)
            VALUES (?, '1', 0, ?)
            ON CONFLICT(key) DO UPDATE SET value = '1', updated_at = excluded.updated_at`,
          values: [migrationKey, this.db.getCurrentTimestamp()],
        },
      ]);
    }

    return { success: true, migrated: pendingAssignments.length };
  }
}

const foldersService = new FoldersService();

export default foldersService;
