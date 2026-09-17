import { Capacitor } from "@capacitor/core";
import { fetchApi } from "@/plugins/axios";
import { useAuthStore } from "@/stores/auth";
import databaseService from "./DatabaseService";

const MAX_OPERATION_BATCH = 50;
const SNAPSHOT_PAGE_SIZE = 500;

class OrganizationFolderSyncService {
  constructor() {
    this.db = databaseService;
    this.webSnapshots = new Map();
  }

  get isNative() {
    return Capacitor.isNativePlatform();
  }

  resetSession() {
    this.webSnapshots.clear();
  }

  getUserId() {
    const userId = useAuthStore().user?.id;
    if (!userId) throw new Error("User ID is required for folder sync");
    return String(userId);
  }

  async getServerStatus() {
    return fetchApi("api/folders/status", { method: "GET" });
  }

  async getLocalState(organizationId) {
    if (!this.isNative) {
      return (
        this.webSnapshots.get(String(organizationId))?.status || {
          initialized: false,
          status: "pending",
          latest_revision: 0,
          min_revision: 0,
        }
      );
    }

    await this.db.ensureInitialized();
    const userId = this.getUserId();
    const result = await this.db.safeQuery(
      `SELECT * FROM folder_sync_state
       WHERE organization_id = ? AND user_id = ? LIMIT 1`,
      [String(organizationId), userId],
    );
    const row = result.values?.[0];
    return row
      ? {
          ...row,
          initialized: row.status === "active",
          latest_revision: Number(row.latest_revision) || 0,
          min_revision: Number(row.min_revision) || 0,
        }
      : {
          initialized: false,
          status: "pending",
          latest_revision: 0,
          min_revision: 0,
        };
  }

  async loadLocalSnapshot(organizationId) {
    if (!this.isNative) {
      return (
        this.webSnapshots.get(String(organizationId)) || {
          status: await this.getLocalState(organizationId),
          folders: [],
          assignments: [],
        }
      );
    }

    await this.db.ensureInitialized();
    const organizationKey = String(organizationId);
    const userId = this.getUserId();
    const [state, foldersResult, assignmentsResult] = await Promise.all([
      this.getLocalState(organizationKey),
      this.db.safeQuery(
        `SELECT * FROM organization_folders
         WHERE organization_id = ? AND deleted_at IS NULL
         ORDER BY is_default DESC, parent_uuid, sort_order, created_at`,
        [organizationKey],
      ),
      this.db.safeQuery(
        `SELECT organization_id, document_type, document_uuid, folder_uuid, updated_at
         FROM folder_assignments WHERE organization_id = ? AND user_id = ?`,
        [organizationKey, userId],
      ),
    ]);

    return {
      status: state,
      folders: foldersResult.values || [],
      assignments: assignmentsResult.values || [],
    };
  }

  async refreshSnapshot(organizationId) {
    const organizationKey = String(organizationId);
    const folders = [];
    const assignments = [];
    let cursor = 0;
    let status = null;
    let hasMore = true;

    while (hasMore) {
      const response = await fetchApi(
        `api/folders/snapshot?limit=${SNAPSHOT_PAGE_SIZE}&cursor=${cursor}`,
        { method: "GET" },
      );
      if (!response.status) {
        throw new Error(response.message || "Folder snapshot failed");
      }

      const page = response.data || {};
      if (!status) {
        status = page.status || {};
        folders.push(...(page.folders || []));
      }
      assignments.push(...(page.assignments || []));
      hasMore = page.has_more === true;
      const nextCursor = Number(page.next_cursor) || cursor;
      if (hasMore && nextCursor <= cursor) {
        throw new Error("Folder snapshot cursor did not advance");
      }
      cursor = nextCursor;
    }

    const snapshot = {
      status: status || {
        initialized: false,
        status: "pending",
        latest_revision: 0,
        min_revision: 0,
      },
      folders,
      assignments,
    };
    await this.replaceLocalSnapshot(organizationKey, snapshot);
    return snapshot;
  }

  async bootstrap(
    organizationId,
    { folders = [], assignments = [], defaultFolderName },
  ) {
    const response = await fetchApi("api/folders/bootstrap", {
      method: "POST",
      data: {
        folders,
        assignments,
        default_folder_name: defaultFolderName,
      },
    });
    if (!response.status) {
      throw new Error(response.message || "Folder bootstrap failed");
    }

    const snapshot = await this.refreshSnapshot(organizationId);
    return { ...response, snapshot };
  }

  async queueOperation(organizationId, action, payload) {
    const organizationKey = String(organizationId);
    const operation = {
      operation_uuid: this.db.generateUUID(),
      action,
      payload,
    };

    if (!this.isNative) {
      const response = await this.sendOperations(organizationKey, [operation]);
      const result = response.operations?.[0];
      if (result?.status !== "completed") {
        throw new Error(result?.message || "Folder operation was rejected");
      }
      return { operation, result };
    }

    await this.db.ensureInitialized();
    const timestamp = this.db.getCurrentTimestamp();
    const tasks = this.optimisticTasks(
      organizationKey,
      action,
      payload,
      timestamp,
    );
    tasks.push({
      statement: `INSERT INTO folder_pending_operations
        (operation_uuid, organization_id, action, payload, status, attempts, created_at, updated_at)
        VALUES (?, ?, ?, ?, 'pending', 0, ?, ?)`,
      values: [
        operation.operation_uuid,
        organizationKey,
        action,
        JSON.stringify(payload),
        timestamp,
        timestamp,
      ],
    });
    await this.db.safeTransaction(tasks);
    return { operation, queued: true };
  }

  async sync(organizationId, phase = "all") {
    const organizationKey = String(organizationId);
    if (!this.isNative || phase === "pull") {
      const state = await this.getLocalState(organizationKey);
      return this.sendOperations(organizationKey, [], state.latest_revision);
    }

    const operationResults = [];
    let changes = {};
    let previousBatchSignature = null;
    while (true) {
      const pending = await this.pendingOperations(organizationKey, phase);
      if (!pending.length) {
        if (!operationResults.length) {
          const pullResult = await this.sendOperations(organizationKey, []);
          changes = pullResult.changes;
        }
        break;
      }

      const batchSignature = pending
        .map((operation) => operation.operation_uuid)
        .join(":");
      if (batchSignature === previousBatchSignature) break;
      previousBatchSignature = batchSignature;

      const batchResult = await this.sendOperations(organizationKey, pending);
      operationResults.push(...batchResult.operations);
      changes = batchResult.changes;
    }

    return { operations: operationResults, changes };
  }

  async pendingCount(organizationId, phase = "all") {
    if (!this.isNative) return 0;
    await this.db.ensureInitialized();
    const { clause, values } = this.operationPhaseFilter(phase);
    const result = await this.db.safeQuery(
      `SELECT COUNT(*) AS count FROM folder_pending_operations
       WHERE organization_id = ? AND status = 'pending'${clause}`,
      [String(organizationId), ...values],
    );
    return Number(result.values?.[0]?.count) || 0;
  }

  async sendOperations(organizationId, operations, sinceRevision = null) {
    const state =
      sinceRevision === null
        ? await this.getLocalState(organizationId)
        : { latest_revision: sinceRevision };
    const response = await fetchApi("api/folders/sync", {
      method: "POST",
      data: {
        operations: operations.map((operation) => ({
          operation_uuid: operation.operation_uuid,
          action: operation.action,
          payload:
            typeof operation.payload === "string"
              ? JSON.parse(operation.payload)
              : operation.payload,
        })),
        since_revision: Number(state.latest_revision) || 0,
        limit: 200,
      },
    });
    if (!response.status) {
      throw new Error(response.message || "Folder sync failed");
    }

    const data = response.data || {};
    const operationResults = data.operations || [];
    const changes = data.changes || {};
    const hasTerminalRejection = operationResults.some(
      (result) => result.status !== "completed" && result.retryable === false,
    );
    if (this.isNative) {
      await this.applyAcknowledgements(organizationId, operationResults);
    }

    if (!this.isNative) {
      await this.refreshSnapshot(organizationId);
    } else if (hasTerminalRejection) {
      await this.refreshSnapshot(organizationId);
    } else if (
      changes.snapshot_required ||
      (changes.changes || []).some(
        (change) => change.snapshot?.snapshot_required === true,
      )
    ) {
      await this.refreshSnapshot(organizationId);
    } else {
      await this.applyChanges(organizationId, changes);
    }

    if (changes.has_more) {
      const nextResult = await this.sendOperations(
        organizationId,
        [],
        Number(changes.next_revision) || 0,
      );
      return {
        operations: [...operationResults, ...nextResult.operations],
        changes: nextResult.changes,
      };
    }

    return { operations: operationResults, changes };
  }

  async replaceLocalSnapshot(organizationId, snapshot) {
    if (!this.isNative) {
      this.webSnapshots.set(String(organizationId), snapshot);
      return;
    }

    const timestamp = this.db.getCurrentTimestamp();
    const userId = this.getUserId();
    const tasks = [
      {
        statement: "DELETE FROM organization_folders WHERE organization_id = ?",
        values: [organizationId],
      },
      {
        statement:
          "DELETE FROM folder_assignments WHERE organization_id = ? AND user_id = ?",
        values: [organizationId, userId],
      },
      ...snapshot.folders.map((folder) => ({
        statement: `INSERT INTO organization_folders
          (uuid, organization_id, name, icon, parent_uuid, sort_order, is_default,
           created_by, updated_by, created_at, updated_at, deleted_at)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
        values: [
          folder.uuid,
          organizationId,
          folder.name,
          folder.icon || "folder",
          folder.parent_uuid || null,
          Number(folder.sort_order) || 0,
          Number(folder.is_default) === 1 ? 1 : 0,
          folder.created_by || null,
          folder.updated_by || null,
          folder.created_at || timestamp,
          folder.updated_at || timestamp,
          folder.deleted_at || null,
        ],
      })),
      ...snapshot.assignments.map((assignment) => ({
        statement: `INSERT INTO folder_assignments
          (organization_id, user_id, document_type, document_uuid, folder_uuid, updated_at)
          VALUES (?, ?, ?, ?, ?, ?)`,
        values: [
          organizationId,
          userId,
          assignment.document_type,
          assignment.document_uuid,
          assignment.folder_uuid || null,
          assignment.updated_at || timestamp,
        ],
      })),
      {
        statement: `INSERT INTO folder_sync_state
          (organization_id, user_id, status, latest_revision, min_revision, initialized_at, updated_at)
          VALUES (?, ?, ?, ?, ?, ?, ?)
          ON CONFLICT(organization_id, user_id) DO UPDATE SET
            status = excluded.status,
            latest_revision = excluded.latest_revision,
            min_revision = excluded.min_revision,
            initialized_at = excluded.initialized_at,
            updated_at = excluded.updated_at`,
        values: [
          organizationId,
          userId,
          snapshot.status.status || "pending",
          Number(snapshot.status.latest_revision) || 0,
          Number(snapshot.status.min_revision) || 0,
          snapshot.status.initialized_at || null,
          timestamp,
        ],
      },
    ];
    await this.db.safeTransaction(tasks);
  }

  async applyAcknowledgements(organizationId, results) {
    if (!results.length) return;
    const timestamp = this.db.getCurrentTimestamp();
    const tasks = [];
    for (const result of results) {
      if (result.status === "completed" || result.retryable === false) {
        tasks.push({
          statement:
            "DELETE FROM folder_pending_operations WHERE organization_id = ? AND operation_uuid = ?",
          values: [organizationId, result.operation_uuid],
        });
      } else {
        tasks.push({
          statement: `UPDATE folder_pending_operations SET
            attempts = attempts + 1, last_error = ?, updated_at = ?
            WHERE organization_id = ? AND operation_uuid = ?`,
          values: [
            result.message || result.error_code || "Folder sync failed",
            timestamp,
            organizationId,
            result.operation_uuid,
          ],
        });
      }
    }
    await this.db.safeTransaction(tasks);
  }

  async applyChanges(organizationId, changes) {
    const rows = changes.changes || [];
    const timestamp = this.db.getCurrentTimestamp();
    const userId = this.getUserId();
    const tasks = [];

    for (const change of rows) {
      const snapshot = change.snapshot || {};
      if (change.entity_type === "folder" && change.change_type === "upsert") {
        tasks.push({
          statement: `INSERT INTO organization_folders
            (uuid, organization_id, name, icon, parent_uuid, sort_order, is_default,
             created_by, updated_by, created_at, updated_at, deleted_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(uuid) DO UPDATE SET
              name = excluded.name,
              icon = excluded.icon,
              parent_uuid = excluded.parent_uuid,
              sort_order = excluded.sort_order,
              is_default = excluded.is_default,
              updated_by = excluded.updated_by,
              updated_at = excluded.updated_at,
              deleted_at = excluded.deleted_at`,
          values: [
            snapshot.uuid,
            organizationId,
            snapshot.name,
            snapshot.icon || "folder",
            snapshot.parent_uuid || null,
            Number(snapshot.sort_order) || 0,
            Number(snapshot.is_default) === 1 ? 1 : 0,
            snapshot.created_by || null,
            snapshot.updated_by || null,
            snapshot.created_at || timestamp,
            snapshot.updated_at || timestamp,
            snapshot.deleted_at || null,
          ],
        });
      } else if (change.entity_type === "assignment") {
        tasks.push({
          statement: `INSERT INTO folder_assignments
            (organization_id, user_id, document_type, document_uuid, folder_uuid, updated_at)
            VALUES (?, ?, ?, ?, ?, ?)
            ON CONFLICT(organization_id, user_id, document_type, document_uuid) DO UPDATE SET
              folder_uuid = excluded.folder_uuid,
              updated_at = excluded.updated_at`,
          values: [
            organizationId,
            userId,
            snapshot.document_type,
            snapshot.document_uuid,
            snapshot.folder_uuid || null,
            snapshot.updated_at || timestamp,
          ],
        });
      } else if (
        change.entity_type === "folders" &&
        change.change_type === "reorder"
      ) {
        for (const [index, uuid] of (
          snapshot.ordered_folder_uuids || []
        ).entries()) {
          tasks.push({
            statement: `UPDATE organization_folders SET sort_order = ?, updated_at = ?
              WHERE organization_id = ? AND uuid = ?`,
            values: [index, timestamp, organizationId, uuid],
          });
        }
      }
    }

    tasks.push({
      statement: `INSERT INTO folder_sync_state
        (organization_id, user_id, status, latest_revision, min_revision, updated_at)
        VALUES (?, ?, 'active', ?, 0, ?)
        ON CONFLICT(organization_id, user_id) DO UPDATE SET
          status = 'active',
          latest_revision = excluded.latest_revision,
          updated_at = excluded.updated_at`,
      values: [
        organizationId,
        userId,
        Number(changes.next_revision) || Number(changes.latest_revision) || 0,
        timestamp,
      ],
    });
    await this.db.safeTransaction(tasks);
  }

  async pendingOperations(organizationId, phase = "all") {
    await this.db.ensureInitialized();
    const { clause, values } = this.operationPhaseFilter(phase);
    const result = await this.db.safeQuery(
      `SELECT operation_uuid, action, payload
       FROM folder_pending_operations
       WHERE organization_id = ? AND status = 'pending'${clause}
       ORDER BY id ASC LIMIT ?`,
      [organizationId, ...values, MAX_OPERATION_BATCH],
    );
    return result.values || [];
  }

  operationPhaseFilter(phase) {
    if (phase === "structure") {
      return { clause: " AND action <> ?", values: ["assignment.set"] };
    }
    if (phase === "assignments") {
      return { clause: " AND action = ?", values: ["assignment.set"] };
    }
    if (phase === "pull") {
      return { clause: " AND 1 = 0", values: [] };
    }
    return { clause: "", values: [] };
  }

  optimisticTasks(organizationId, action, payload, timestamp) {
    const userId = this.getUserId();
    switch (action) {
      case "folder.create":
        return [
          {
            statement: `INSERT INTO organization_folders
              (uuid, organization_id, name, icon, parent_uuid, sort_order, is_default,
               created_at, updated_at, deleted_at)
              VALUES (?, ?, ?, 'folder', ?, ?, 0, ?, ?, NULL)`,
            values: [
              payload.uuid,
              organizationId,
              payload.name,
              payload.parent_uuid || null,
              Number(payload.sort_order) || 0,
              timestamp,
              timestamp,
            ],
          },
        ];
      case "folder.rename":
        return [
          {
            statement: `UPDATE organization_folders SET name = ?, updated_at = ?
              WHERE organization_id = ? AND uuid = ?`,
            values: [payload.name, timestamp, organizationId, payload.uuid],
          },
        ];
      case "folder.icon":
        return [
          {
            statement: `UPDATE organization_folders SET icon = ?, updated_at = ?
              WHERE organization_id = ? AND uuid = ?`,
            values: [payload.icon, timestamp, organizationId, payload.uuid],
          },
        ];
      case "folder.move":
        return [
          {
            statement: `UPDATE organization_folders SET parent_uuid = ?, updated_at = ?
              WHERE organization_id = ? AND uuid = ?`,
            values: [
              payload.parent_uuid || null,
              timestamp,
              organizationId,
              payload.uuid,
            ],
          },
        ];
      case "folder.reorder":
        return (payload.ordered_folder_uuids || []).map((uuid, index) => ({
          statement: `UPDATE organization_folders SET sort_order = ?, updated_at = ?
            WHERE organization_id = ? AND uuid = ?`,
          values: [index, timestamp, organizationId, uuid],
        }));
      case "folder.delete":
        return [
          ...(payload.deleted_folder_uuids || [payload.uuid]).map((uuid) => ({
            statement: `UPDATE organization_folders SET deleted_at = ?, updated_at = ?
              WHERE organization_id = ? AND uuid = ?`,
            values: [timestamp, timestamp, organizationId, uuid],
          })),
          {
            statement: `UPDATE folder_assignments SET folder_uuid = NULL, updated_at = ?
              WHERE organization_id = ? AND user_id = ? AND folder_uuid IN (${(
                payload.deleted_folder_uuids || [payload.uuid]
              )
                .map(() => "?")
                .join(", ")})`,
            values: [
              timestamp,
              organizationId,
              userId,
              ...(payload.deleted_folder_uuids || [payload.uuid]),
            ],
          },
        ];
      case "assignment.set":
        return [
          {
            statement: `INSERT INTO folder_assignments
              (organization_id, user_id, document_type, document_uuid, folder_uuid, updated_at)
              VALUES (?, ?, ?, ?, ?, ?)
              ON CONFLICT(organization_id, user_id, document_type, document_uuid) DO UPDATE SET
                folder_uuid = excluded.folder_uuid,
                updated_at = excluded.updated_at`,
            values: [
              organizationId,
              userId,
              payload.document_type,
              payload.document_uuid,
              payload.folder_uuid || null,
              timestamp,
            ],
          },
        ];
      default:
        throw new Error(`Unsupported folder operation: ${action}`);
    }
  }
}

const organizationFolderSyncService = new OrganizationFolderSyncService();

export default organizationFolderSyncService;
