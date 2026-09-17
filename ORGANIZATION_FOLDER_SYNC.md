# Organization Folder Sync

## Scope

Each organization has one shared folder tree. Folder structure and document assignments work offline on native devices and synchronize when connectivity returns. Documents that were not downloaded remain unavailable offline.

The immutable default folder represents all documents visible to the current user. Assignments use `document_type + document_uuid` so UUIDs from different document tables cannot collide.

Supported document types: `regular`, `response`, `worklog`, `supervision`, and `meeting`.

## Permissions

- `manage_folders`: create, rename, move, reorder, delete, and initialize the shared tree.
- `assign_folders`: assign documents to folders. The user must also have `edit_reports` and access to the document.

Organization managers and project managers receive both permissions. Employees receive assignment only.

## Activation

Organizations start in `pending` state. A manager reviews the current local tree and explicitly confirms a one-time bootstrap. Bootstrap never runs automatically and legacy local tables are retained for rollback.

Only assignments whose document type can be identified unambiguously are included in the preview. The server validates every assignment again and reports skipped rows.

Concurrent bootstrap attempts are serialized by the organization state row. The first accepted request activates the tree; later attempts receive a conflict and clients refresh the authoritative snapshot.

## Synchronization Order

Native operations are written optimistically to SQLite and queued with an idempotent operation UUID.

1. Push folder structure operations.
2. Synchronize documents and their dependent records.
3. Push typed document assignments.
4. Pull folder changes through the revision log.

Operations are drained in batches of 50. Final server rejections trigger a full snapshot to roll back optimistic local state. Retryable failures remain queued.

WebSocket `folders_changed` events contain only a revision and act as invalidation signals. REST remains authoritative.

## Conflict Policy

The last operation accepted by the server wins. Operation UUIDs are idempotent within an organization. Folder hierarchy validation, document access, and permissions are always enforced by the server.

## Rollout Checklist

1. Run both migrations on DEV and inspect all five tables and indexes.
2. Verify `GET /api/folders/status` returns `pending` for an uninitialized organization.
3. Bootstrap a test organization and verify a second request returns conflict without changing the tree.
4. Test two users moving the same document; the later accepted operation must win.
5. Test offline create, nested move, reorder, delete, and assignment, then reconnect.
6. Test a permission downgrade while operations are queued; rejected optimistic changes must disappear after snapshot refresh.
7. Verify an employee can assign documents but cannot mutate the folder tree.
8. Verify old clients continue using legacy storage before activation.

Do not remove legacy `folders` or `report_folders` storage until the rollout and rollback window is complete.

## Server PDF Files

Organization folders can contain uploaded PDF files in addition to reports. These files are server-only: Web and native clients list and manage them while online, and they are never copied into SQLite or the offline operation queue.

- Maximum upload size is 30MB per file.
- The server verifies the extension, detected MIME type, and `%PDF-` signature.
- File bytes are stored under `writable/uploads/folder-files/{organization_id}` and streamed only after JWT and organization checks.
- Upload requires `create_reports` and `assign_folders`.
- Move requires `edit_reports` and `assign_folders`.
- The uploader or a user with `delete_reports` can delete a file.
- A folder tree containing uploaded files cannot be deleted until those files are moved or deleted.
- `folder_files_changed` is an invalidation event; clients reload file metadata through REST and do not persist it offline.
