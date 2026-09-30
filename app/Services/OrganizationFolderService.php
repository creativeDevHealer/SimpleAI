<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DomainException;
use InvalidArgumentException;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

class OrganizationFolderService
{
    private const MAX_FOLDER_DEPTH = 2;
    private const MAX_BATCH_SIZE = 50;
    private const MAX_BOOTSTRAP_FOLDERS = 200;
    private const MAX_BOOTSTRAP_ASSIGNMENTS = 2000;
    private const FOLDER_ICONS = ['folder', 'building', 'home'];

    private BaseConnection $db;
    private DocumentFolderAccessService $documentAccess;

    public function __construct(
        ?BaseConnection $db = null,
        ?DocumentFolderAccessService $documentAccess = null
    ) {
        $this->db = $db ?? Database::connect();
        $this->documentAccess = $documentAccess ?? new DocumentFolderAccessService($this->db);
    }

    public function getStatus(int $organizationId): array
    {
        $state = $this->state($organizationId);

        return [
            'initialized' => ($state['status'] ?? 'pending') === 'active',
            'status' => $state['status'] ?? 'pending',
            'latest_revision' => (int) ($state['latest_revision'] ?? 0),
            'min_revision' => (int) ($state['min_revision'] ?? 0),
            'initialized_at' => $state['initialized_at'] ?? null,
        ];
    }

    public function getSnapshot(
        int $organizationId,
        int $userId,
        bool $canViewAllReports,
        int $assignmentLimit = 500,
        int $assignmentCursor = 0
    ): array {
        $status = $this->getStatus($organizationId);
        $assignments = $this->documentAccess->getVisibleAssignments(
            $organizationId,
            $userId,
            $canViewAllReports,
            $assignmentLimit,
            $assignmentCursor
        );

        return [
            'status' => $status,
            'folders' => $this->activeFolders($organizationId),
            'assignments' => $assignments['assignments'],
            'next_cursor' => $assignments['next_cursor'],
            'has_more' => $assignments['has_more'],
        ];
    }

    public function bootstrap(
        int $organizationId,
        int $userId,
        array $folders,
        array $assignments,
        string $defaultFolderName,
        bool $canViewAllReports
    ): array {
        if (count($folders) > self::MAX_BOOTSTRAP_FOLDERS) {
            throw new InvalidArgumentException('Too many folders in bootstrap');
        }
        if (count($assignments) > self::MAX_BOOTSTRAP_ASSIGNMENTS) {
            throw new InvalidArgumentException('Too many assignments in bootstrap');
        }

        $normalizedFolders = $this->normalizeBootstrapFolders(
            $folders,
            $defaultFolderName
        );
        $now = $this->now();
        $skippedAssignments = 0;

        $this->db->transBegin();
        try {
            $this->ensureStateRow($organizationId, $now);
            $state = $this->lockedState($organizationId);
            if (($state['status'] ?? 'pending') === 'active') {
                throw new RuntimeException('Organization folders are already initialized');
            }

            foreach ($normalizedFolders as $folder) {
                $this->db->table('organization_folders')->insert([
                    'uuid' => $folder['uuid'],
                    'organization_id' => $organizationId,
                    'name' => $folder['name'],
                    'parent_uuid' => $folder['parent_uuid'],
                    'sort_order' => $folder['sort_order'],
                    'is_default' => $folder['is_default'],
                    'created_by' => $userId,
                    'updated_by' => $userId,
                    'created_at' => $folder['created_at'] ?? $now,
                    'updated_at' => $folder['updated_at'] ?? $now,
                    'deleted_at' => null,
                ]);
            }

            $validFolderUuids = array_fill_keys(
                array_column(array_filter(
                    $normalizedFolders,
                    static fn(array $folder): bool => $folder['is_default'] === 0
                ), 'uuid'),
                true
            );
            $importedAssignments = 0;

            foreach ($assignments as $assignment) {
                $documentType = (string) ($assignment['document_type'] ?? '');
                $documentUuid = (string) ($assignment['document_uuid'] ?? '');
                $folderUuid = (string) ($assignment['folder_uuid'] ?? '');

                if (
                    !Uuid::isValid($documentUuid)
                    || !isset($validFolderUuids[$folderUuid])
                ) {
                    $skippedAssignments++;
                    continue;
                }

                try {
                    $this->documentAccess->assertEditable(
                        $documentType,
                        $documentUuid,
                        $organizationId,
                        $userId,
                        $canViewAllReports
                    );
                } catch (Throwable) {
                    $skippedAssignments++;
                    continue;
                }

                $this->upsertAssignment(
                    $organizationId,
                    $userId,
                    $documentType,
                    $documentUuid,
                    $folderUuid,
                    $now
                );
                $importedAssignments++;
            }

            $revision = $this->recordChange(
                $organizationId,
                'snapshot',
                'bootstrap',
                'bootstrap',
                null,
                [
                    'snapshot_required' => true,
                    'folders_count' => count($normalizedFolders),
                    'assignments_count' => $importedAssignments,
                ],
                $now
            );

            $this->db->table('organization_folder_states')
                ->where('organization_id', $organizationId)
                ->update([
                    'status' => 'active',
                    'latest_revision' => $revision,
                    'initialized_by' => $userId,
                    'initialized_at' => $now,
                    'updated_at' => $now,
                ]);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Folder bootstrap transaction failed');
            }
            $this->db->transCommit();

            return [
                'revision' => $revision,
                'folders_count' => count($normalizedFolders),
                'assignments_count' => $importedAssignments,
                'skipped_assignments' => $skippedAssignments,
            ];
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    public function processOperations(
        int $organizationId,
        int $userId,
        array $operations,
        array $capabilities
    ): array {
        if (count($operations) > self::MAX_BATCH_SIZE) {
            throw new InvalidArgumentException('A maximum of 50 operations is allowed');
        }
        if ($this->getStatus($organizationId)['status'] !== 'active') {
            throw new RuntimeException('Organization folders are not initialized');
        }

        $results = [];
        foreach ($operations as $operation) {
            $results[] = $this->processOperation(
                $organizationId,
                $userId,
                $operation,
                $capabilities
            );
        }

        return $results;
    }

    public function getChanges(
        int $organizationId,
        int $userId,
        bool $canViewAllReports,
        int $sinceRevision,
        int $limit = 200
    ): array {
        $limit = max(1, min($limit, 200));
        $state = $this->getStatus($organizationId);
        if ($sinceRevision < $state['min_revision']) {
            return [
                'snapshot_required' => true,
                'changes' => [],
                'latest_revision' => $state['latest_revision'],
                'next_revision' => $sinceRevision,
                'has_more' => false,
            ];
        }

        $rows = $this->db->table('folder_change_log')
            ->where('organization_id', $organizationId)
            ->where('revision >', max(0, $sinceRevision))
            ->orderBy('revision', 'ASC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        $decodedRows = [];
        foreach ($rows as $row) {
            $snapshot = json_decode($row['snapshot'] ?? 'null', true);
            $decodedRows[] = array_merge($row, [
                'snapshot_data' => is_array($snapshot) ? $snapshot : [],
            ]);
        }
        $visibleAssignments = $this->documentAccess->filterVisibleAssignments(
            array_map(
                static fn(array $row): array => $row['snapshot_data'],
                array_filter(
                    $decodedRows,
                    static fn(array $row): bool => ($row['entity_type'] ?? '') === 'assignment'
                )
            ),
            $organizationId,
            $userId,
            $canViewAllReports
        );
        $visibleAssignmentKeys = array_fill_keys(array_map(
            static fn(array $assignment): string =>
            $assignment['document_type'] . ':' . $assignment['document_uuid'],
            $visibleAssignments
        ), true);

        $changes = [];
        foreach ($decodedRows as $row) {
            $snapshot = $row['snapshot_data'];
            if (
                ($row['entity_type'] ?? '') === 'assignment'
                && !isset($visibleAssignmentKeys[($snapshot['document_type'] ?? '') . ':' . ($snapshot['document_uuid'] ?? '')])
            ) continue;
            $changes[] = [
                'revision' => (int) $row['revision'],
                'entity_type' => $row['entity_type'],
                'entity_key' => $row['entity_key'],
                'change_type' => $row['change_type'],
                'snapshot' => $row['snapshot_data'],
            ];
        }

        $lastReadRevision = $rows
            ? (int) $rows[count($rows) - 1]['revision']
            : $sinceRevision;

        return [
            'snapshot_required' => false,
            'changes' => $changes,
            'latest_revision' => $state['latest_revision'],
            'next_revision' => $lastReadRevision,
            'has_more' => count($rows) === $limit
                && $lastReadRevision < $state['latest_revision'],
        ];
    }

    private function processOperation(
        int $organizationId,
        int $userId,
        array $operation,
        array $capabilities
    ): array {
        $operationUuid = (string) ($operation['operation_uuid'] ?? '');
        $action = (string) ($operation['action'] ?? '');
        $payload = is_array($operation['payload'] ?? null)
            ? $operation['payload']
            : [];

        if (!Uuid::isValid($operationUuid)) {
            return $this->rejectedResult($operationUuid, 'invalid_operation_uuid', 'Invalid operation UUID');
        }

        $existing = $this->operationResult($operationUuid, $organizationId);
        if ($existing) return $existing;

        $now = $this->now();
        $this->db->transBegin();
        try {
            $this->db->table('folder_sync_operations')->insert([
                'operation_uuid' => $operationUuid,
                'organization_id' => $organizationId,
                'user_id' => $userId,
                'action' => $action,
                'payload' => json_encode($payload),
                'status' => 'processing',
                'created_at' => $now,
            ]);

            $data = $this->executeOperation(
                $organizationId,
                $userId,
                $action,
                $payload,
                $capabilities,
                $now
            );
            $revision = $this->recordChange(
                $organizationId,
                $data['entity_type'],
                $data['entity_key'],
                $data['change_type'],
                $operationUuid,
                $data['snapshot'],
                $now
            );
            $result = [
                'operation_uuid' => $operationUuid,
                'status' => 'completed',
                'revision' => $revision,
                'data' => $data['snapshot'],
            ];

            $this->db->table('folder_sync_operations')
                ->where('operation_uuid', $operationUuid)
                ->where('organization_id', $organizationId)
                ->update([
                    'status' => 'completed',
                    'result' => json_encode($result),
                    'revision' => $revision,
                    'processed_at' => $now,
                ]);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Folder operation transaction failed');
            }
            $this->db->transCommit();
            return $result;
        } catch (InvalidArgumentException | DomainException | RuntimeException $exception) {
            $this->db->transRollback();
            return $this->persistRejectedOperation(
                $operationUuid,
                $organizationId,
                $userId,
                $action,
                $payload,
                $exception,
                $now
            );
        } catch (Throwable $exception) {
            $this->db->transRollback();

            $existing = $this->operationResult($operationUuid, $organizationId);
            if ($existing) return $existing;

            log_message('error', '[OrganizationFolderService] Operation failed: ' . $exception->getMessage());
            return $this->rejectedResult(
                $operationUuid,
                'temporary_error',
                'Folder operation failed',
                true
            );
        }
    }

    private function executeOperation(
        int $organizationId,
        int $userId,
        string $action,
        array $payload,
        array $capabilities,
        string $now
    ): array {
        if (str_starts_with($action, 'folder.')) {
            if (empty($capabilities['manage_folders'])) {
                throw new DomainException('Folder management permission is required');
            }
        } elseif ($action === 'assignment.set') {
            if (empty($capabilities['assign_folders']) || empty($capabilities['edit_reports'])) {
                throw new DomainException('Folder assignment permission is required');
            }
        } else {
            throw new InvalidArgumentException('Unsupported folder operation');
        }

        return match ($action) {
            'folder.create' => $this->createFolder($organizationId, $userId, $payload, $now),
            'folder.rename' => $this->renameFolder($organizationId, $userId, $payload, $now),
            'folder.icon' => $this->updateFolderIcon($organizationId, $userId, $payload, $now),
            'folder.move' => $this->moveFolder($organizationId, $userId, $payload, $now),
            'folder.reorder' => $this->reorderFolders($organizationId, $userId, $payload, $now),
            'folder.delete' => $this->deleteFolder($organizationId, $userId, $payload, $now),
            'assignment.set' => $this->setAssignment(
                $organizationId,
                $userId,
                $payload,
                !empty($capabilities['view_all_reports']),
                $now
            ),
        };
    }

    private function createFolder(int $organizationId, int $userId, array $payload, string $now): array
    {
        $uuid = $this->requiredUuid($payload, 'uuid');
        $name = $this->requiredName($payload);
        $parentUuid = $this->nullableUuid($payload['parent_uuid'] ?? null);

        if ($this->folder($organizationId, $uuid, true)) {
            throw new RuntimeException('Folder UUID already exists');
        }
        if ($parentUuid) {
            $parent = $this->requiredFolder($organizationId, $parentUuid);
            if ((int) $parent['is_default'] === 1) {
                throw new InvalidArgumentException('Default folder cannot contain subfolders');
            }
            if ($this->folderDepth($parentUuid, $this->activeFolders($organizationId)) >= self::MAX_FOLDER_DEPTH) {
                throw new InvalidArgumentException('Maximum folder depth reached');
            }
        }

        $sortOrder = $this->nextSortOrder($organizationId, $parentUuid);
        $this->db->table('organization_folders')->insert([
            'uuid' => $uuid,
            'organization_id' => $organizationId,
            'name' => $name,
            'parent_uuid' => $parentUuid,
            'sort_order' => $sortOrder,
            'is_default' => 0,
            'created_by' => $userId,
            'updated_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $folder = $this->requiredFolder($organizationId, $uuid);
        return $this->folderChange($folder, 'upsert');
    }

    private function renameFolder(int $organizationId, int $userId, array $payload, string $now): array
    {
        $uuid = $this->requiredUuid($payload, 'uuid');
        $folder = $this->requiredMutableFolder($organizationId, $uuid);
        $this->db->table('organization_folders')
            ->where('id', $folder['id'])
            ->update([
                'name' => $this->requiredName($payload),
                'updated_by' => $userId,
                'updated_at' => $now,
            ]);

        return $this->folderChange($this->requiredFolder($organizationId, $uuid), 'upsert');
    }

    private function updateFolderIcon(int $organizationId, int $userId, array $payload, string $now): array
    {
        $uuid = $this->requiredUuid($payload, 'uuid');
        $folder = $this->requiredMutableFolder($organizationId, $uuid);
        $this->db->table('organization_folders')
            ->where('id', $folder['id'])
            ->update([
                'icon' => $this->requiredIcon($payload),
                'updated_by' => $userId,
                'updated_at' => $now,
            ]);

        return $this->folderChange($this->requiredFolder($organizationId, $uuid), 'upsert');
    }

    private function moveFolder(int $organizationId, int $userId, array $payload, string $now): array
    {
        $uuid = $this->requiredUuid($payload, 'uuid');
        $folder = $this->requiredMutableFolder($organizationId, $uuid);
        $parentUuid = $this->nullableUuid($payload['parent_uuid'] ?? null);
        if ($parentUuid === $uuid) {
            throw new InvalidArgumentException('Folder cannot be its own parent');
        }
        if ($parentUuid) {
            $parent = $this->requiredMutableFolder($organizationId, $parentUuid);
            if ((int) $parent['is_default'] === 1) {
                throw new InvalidArgumentException('Default folder cannot contain subfolders');
            }
        }

        $folders = $this->activeFolders($organizationId);
        foreach ($folders as &$candidate) {
            if ($candidate['uuid'] === $uuid) {
                $candidate['parent_uuid'] = $parentUuid;
                break;
            }
        }
        unset($candidate);
        $this->assertValidHierarchy($folders);

        $this->db->table('organization_folders')
            ->where('id', $folder['id'])
            ->update([
                'parent_uuid' => $parentUuid,
                'sort_order' => $this->nextSortOrder($organizationId, $parentUuid, $uuid),
                'updated_by' => $userId,
                'updated_at' => $now,
            ]);

        return $this->folderChange($this->requiredFolder($organizationId, $uuid), 'upsert');
    }

    private function reorderFolders(int $organizationId, int $userId, array $payload, string $now): array
    {
        $parentUuid = $this->nullableUuid($payload['parent_uuid'] ?? null);
        $orderedUuids = array_values(array_unique(array_map(
            'strval',
            is_array($payload['ordered_folder_uuids'] ?? null)
                ? $payload['ordered_folder_uuids']
                : []
        )));
        if (!$orderedUuids) {
            throw new InvalidArgumentException('Folder order is required');
        }
        foreach ($orderedUuids as $uuid) {
            if (!Uuid::isValid($uuid)) {
                throw new InvalidArgumentException('Invalid folder UUID in order');
            }
        }

        $siblings = array_values(array_filter(
            $this->activeFolders($organizationId),
            static fn(array $folder): bool => (int) $folder['is_default'] !== 1
                && ($folder['parent_uuid'] ?: null) === $parentUuid
        ));
        $siblingUuids = array_column($siblings, 'uuid');
        sort($siblingUuids);
        $provided = $orderedUuids;
        sort($provided);
        if ($siblingUuids !== $provided) {
            throw new InvalidArgumentException('Folder order must include every sibling exactly once');
        }

        foreach ($orderedUuids as $index => $uuid) {
            $this->db->table('organization_folders')
                ->where('organization_id', $organizationId)
                ->where('uuid', $uuid)
                ->update([
                    'sort_order' => $index,
                    'updated_by' => $userId,
                    'updated_at' => $now,
                ]);
        }

        return [
            'entity_type' => 'folders',
            'entity_key' => $parentUuid ?: 'root',
            'change_type' => 'reorder',
            'snapshot' => [
                'parent_uuid' => $parentUuid,
                'ordered_folder_uuids' => $orderedUuids,
            ],
        ];
    }

    private function deleteFolder(int $organizationId, int $userId, array $payload, string $now): array
    {
        $uuid = $this->requiredUuid($payload, 'uuid');
        $this->requiredMutableFolder($organizationId, $uuid);
        $folders = $this->activeFolders($organizationId);
        $deletedUuids = $this->descendantUuids($uuid, $folders);

        if ($this->db->tableExists('organization_folder_files')) {
            $fileCount = $this->db->table('organization_folder_files')
                ->where('organization_id', $organizationId)
                ->whereIn('folder_uuid', $deletedUuids)
                ->where('deleted_at', null)
                ->countAllResults();
            if ($fileCount > 0) {
                throw new DomainException('Move or delete the PDF files before deleting this folder');
            }
        }

        $this->db->table('organization_folders')
            ->where('organization_id', $organizationId)
            ->whereIn('uuid', $deletedUuids)
            ->update([
                'deleted_at' => $now,
                'updated_by' => $userId,
                'updated_at' => $now,
            ]);
        $this->db->table('document_folder_assignments')
            ->where('organization_id', $organizationId)
            ->whereIn('folder_uuid', $deletedUuids)
            ->update([
                'folder_uuid' => null,
                'updated_by' => $userId,
                'updated_at' => $now,
            ]);

        return [
            'entity_type' => 'folders',
            'entity_key' => $uuid,
            'change_type' => 'delete',
            'snapshot' => [
                'deleted_folder_uuids' => $deletedUuids,
                'snapshot_required' => true,
            ],
        ];
    }

    private function setAssignment(
        int $organizationId,
        int $userId,
        array $payload,
        bool $canViewAllReports,
        string $now
    ): array {
        $documentType = (string) ($payload['document_type'] ?? '');
        $documentUuid = $this->requiredUuid($payload, 'document_uuid');
        $folderUuid = $this->nullableUuid($payload['folder_uuid'] ?? null);

        if ($folderUuid) {
            $this->documentAccess->assertEditable(
                $documentType,
                $documentUuid,
                $organizationId,
                $userId,
                $canViewAllReports
            );
        } else {
            $this->documentAccess->findEditable(
                $documentType,
                $documentUuid,
                $organizationId,
                $userId,
                $canViewAllReports
            );
        }
        if ($folderUuid) {
            $folder = $this->requiredMutableFolder($organizationId, $folderUuid);
            if ((int) $folder['is_default'] === 1) {
                throw new InvalidArgumentException('Documents cannot be assigned to the default folder');
            }
        }

        $this->upsertAssignment(
            $organizationId,
            $userId,
            $documentType,
            $documentUuid,
            $folderUuid,
            $now
        );

        // A quote keeps its generated PDF in the folder area as well, so the
        // stored file has to follow the quote when it is filed or moved.
        if ($documentType === QuoteFolderService::DOCUMENT_TYPE) {
            try {
                (new QuoteFolderService($this->db))->onFolderAssigned(
                    $organizationId,
                    $documentUuid,
                    $folderUuid,
                    $userId
                );
            } catch (Throwable $exception) {
                log_message(
                    'error',
                    '[OrganizationFolderService] Could not move the PDF of quote '
                        . $documentUuid . ': ' . $exception->getMessage()
                );
            }
        }

        $snapshot = [
            'document_type' => $documentType,
            'document_uuid' => $documentUuid,
            'folder_uuid' => $folderUuid,
            'updated_at' => $now,
        ];

        return [
            'entity_type' => 'assignment',
            'entity_key' => $documentType . ':' . $documentUuid,
            'change_type' => 'upsert',
            'snapshot' => $snapshot,
        ];
    }

    private function normalizeBootstrapFolders(array $folders, string $defaultFolderName): array
    {
        $normalized = [];
        $seen = [];
        $hasDefault = false;

        foreach ($folders as $index => $folder) {
            $uuid = $this->requiredUuid($folder, 'uuid');
            if (isset($seen[$uuid])) {
                throw new InvalidArgumentException('Duplicate folder UUID');
            }
            $seen[$uuid] = true;
            $isDefault = (int) ($folder['is_default'] ?? 0) === 1;
            if ($isDefault && $hasDefault) {
                throw new InvalidArgumentException('Only one default folder is allowed');
            }
            $hasDefault = $hasDefault || $isDefault;

            $normalized[] = [
                'uuid' => $uuid,
                'name' => $this->requiredName($folder),
                'parent_uuid' => $isDefault
                    ? null
                    : $this->nullableUuid($folder['parent_uuid'] ?? null),
                'sort_order' => max(0, (int) ($folder['sort_order'] ?? $index)),
                'is_default' => $isDefault ? 1 : 0,
                'created_at' => $folder['created_at'] ?? null,
                'updated_at' => $folder['updated_at'] ?? null,
            ];
        }

        if (!$hasDefault) {
            $normalized[] = [
                'uuid' => Uuid::uuid4()->toString(),
                'name' => trim($defaultFolderName) ?: 'All reports',
                'parent_uuid' => null,
                'sort_order' => 0,
                'is_default' => 1,
                'created_at' => null,
                'updated_at' => null,
            ];
        }

        $this->assertValidHierarchy($normalized);
        return $normalized;
    }

    private function assertValidHierarchy(array $folders): void
    {
        $byUuid = [];
        foreach ($folders as $folder) {
            $byUuid[$folder['uuid']] = $folder;
        }

        foreach ($folders as $folder) {
            if ((int) ($folder['is_default'] ?? 0) === 1 && !empty($folder['parent_uuid'])) {
                throw new InvalidArgumentException('Default folder cannot have a parent');
            }
            if (!empty($folder['parent_uuid'])) {
                if (!isset($byUuid[$folder['parent_uuid']])) {
                    throw new InvalidArgumentException('Folder parent not found');
                }
                if ((int) ($byUuid[$folder['parent_uuid']]['is_default'] ?? 0) === 1) {
                    throw new InvalidArgumentException('Default folder cannot contain subfolders');
                }
            }
            $this->folderDepth($folder['uuid'], $folders);
        }
    }

    private function folderDepth(string $folderUuid, array $folders): int
    {
        $byUuid = [];
        foreach ($folders as $folder) {
            $byUuid[$folder['uuid']] = $folder;
        }

        $visited = [];
        $depth = 0;
        $current = $byUuid[$folderUuid] ?? null;
        while ($current && !empty($current['parent_uuid'])) {
            if (isset($visited[$current['uuid']])) {
                throw new InvalidArgumentException('Folder hierarchy contains a cycle');
            }
            $visited[$current['uuid']] = true;
            $current = $byUuid[$current['parent_uuid']] ?? null;
            if (!$current) {
                throw new InvalidArgumentException('Folder parent not found');
            }
            $depth++;
            if ($depth > self::MAX_FOLDER_DEPTH) {
                throw new InvalidArgumentException('Maximum folder depth reached');
            }
        }

        return $depth;
    }

    private function descendantUuids(string $folderUuid, array $folders): array
    {
        $children = [];
        foreach ($folders as $folder) {
            if (empty($folder['parent_uuid'])) continue;
            $children[$folder['parent_uuid']][] = $folder['uuid'];
        }

        $result = [];
        $pending = [$folderUuid];
        while ($pending) {
            $current = array_shift($pending);
            if (in_array($current, $result, true)) continue;
            $result[] = $current;
            array_push($pending, ...($children[$current] ?? []));
        }
        return $result;
    }

    private function activeFolders(int $organizationId): array
    {
        return $this->db->table('organization_folders')
            ->where('organization_id', $organizationId)
            ->where('deleted_at', null)
            ->orderBy('is_default', 'DESC')
            ->orderBy('parent_uuid', 'ASC')
            ->orderBy('sort_order', 'ASC')
            ->orderBy('created_at', 'ASC')
            ->get()
            ->getResultArray();
    }

    private function folder(int $organizationId, string $uuid, bool $withDeleted = false): ?array
    {
        $query = $this->db->table('organization_folders')
            ->where('organization_id', $organizationId)
            ->where('uuid', $uuid);
        if (!$withDeleted) $query->where('deleted_at', null);
        return $query->get()->getRowArray();
    }

    private function requiredFolder(int $organizationId, string $uuid): array
    {
        $folder = $this->folder($organizationId, $uuid);
        if (!$folder) throw new RuntimeException('Folder not found');
        return $folder;
    }

    private function requiredMutableFolder(int $organizationId, string $uuid): array
    {
        $folder = $this->requiredFolder($organizationId, $uuid);
        if ((int) $folder['is_default'] === 1) {
            throw new InvalidArgumentException('Default folder cannot be changed');
        }
        return $folder;
    }

    private function nextSortOrder(int $organizationId, ?string $parentUuid, ?string $excludeUuid = null): int
    {
        $query = $this->db->table('organization_folders')
            ->selectMax('sort_order', 'max_sort_order')
            ->where('organization_id', $organizationId)
            ->where('deleted_at', null);
        $parentUuid
            ? $query->where('parent_uuid', $parentUuid)
            : $query->where('parent_uuid', null);
        if ($excludeUuid) $query->where('uuid !=', $excludeUuid);
        $row = $query->get()->getRowArray();
        return isset($row['max_sort_order']) ? ((int) $row['max_sort_order'] + 1) : 0;
    }

    private function upsertAssignment(
        int $organizationId,
        int $userId,
        string $documentType,
        string $documentUuid,
        ?string $folderUuid,
        string $now
    ): void {
        $existing = $this->db->table('document_folder_assignments')
            ->where('organization_id', $organizationId)
            ->where('document_type', $documentType)
            ->where('document_uuid', $documentUuid)
            ->get()
            ->getRowArray();
        $data = [
            'folder_uuid' => $folderUuid,
            'updated_by' => $userId,
            'updated_at' => $now,
        ];

        if ($existing) {
            $this->db->table('document_folder_assignments')
                ->where('id', $existing['id'])
                ->update($data);
            return;
        }

        $this->db->table('document_folder_assignments')->insert(array_merge($data, [
            'organization_id' => $organizationId,
            'document_type' => $documentType,
            'document_uuid' => $documentUuid,
            'created_at' => $now,
        ]));
    }

    private function folderChange(array $folder, string $changeType): array
    {
        return [
            'entity_type' => 'folder',
            'entity_key' => $folder['uuid'],
            'change_type' => $changeType,
            'snapshot' => $folder,
        ];
    }

    private function recordChange(
        int $organizationId,
        string $entityType,
        string $entityKey,
        string $changeType,
        ?string $operationUuid,
        array $snapshot,
        string $now
    ): int {
        $this->db->table('folder_change_log')->insert([
            'organization_id' => $organizationId,
            'entity_type' => $entityType,
            'entity_key' => $entityKey,
            'change_type' => $changeType,
            'operation_uuid' => $operationUuid,
            'snapshot' => json_encode($snapshot),
            'created_at' => $now,
        ]);
        $revision = (int) $this->db->insertID();
        $this->db->table('organization_folder_states')
            ->where('organization_id', $organizationId)
            ->update([
                'latest_revision' => $revision,
                'updated_at' => $now,
            ]);
        return $revision;
    }

    private function state(int $organizationId): ?array
    {
        return $this->db->table('organization_folder_states')
            ->where('organization_id', $organizationId)
            ->get()
            ->getRowArray();
    }

    private function ensureStateRow(int $organizationId, string $now): void
    {
        $this->db->table('organization_folder_states')
            ->ignore(true)
            ->insert([
                'organization_id' => $organizationId,
                'status' => 'pending',
                'latest_revision' => 0,
                'min_revision' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
    }

    private function lockedState(int $organizationId): array
    {
        $lockClause = $this->db->DBDriver === 'SQLite3' ? '' : ' FOR UPDATE';
        $row = $this->db->query(
            'SELECT * FROM organization_folder_states WHERE organization_id = ?' . $lockClause,
            [$organizationId]
        )->getRowArray();
        if (!$row) throw new RuntimeException('Folder state lock failed');
        return $row;
    }

    private function operationResult(string $operationUuid, int $organizationId): ?array
    {
        $row = $this->db->table('folder_sync_operations')
            ->where('operation_uuid', $operationUuid)
            ->where('organization_id', $organizationId)
            ->get()
            ->getRowArray();
        if (!$row || empty($row['result'])) return null;
        $result = json_decode($row['result'], true);
        return is_array($result) ? $result : null;
    }

    private function persistRejectedOperation(
        string $operationUuid,
        int $organizationId,
        int $userId,
        string $action,
        array $payload,
        Throwable $exception,
        string $now
    ): array {
        $code = $exception instanceof DomainException
            ? 'forbidden'
            : ($exception instanceof RuntimeException ? 'conflict' : 'validation_error');
        $result = $this->rejectedResult($operationUuid, $code, $exception->getMessage());

        try {
            $this->db->table('folder_sync_operations')->insert([
                'operation_uuid' => $operationUuid,
                'organization_id' => $organizationId,
                'user_id' => $userId,
                'action' => $action,
                'payload' => json_encode($payload),
                'status' => 'rejected',
                'result' => json_encode($result),
                'created_at' => $now,
                'processed_at' => $now,
            ]);
        } catch (Throwable) {
            return $this->operationResult($operationUuid, $organizationId) ?? $result;
        }

        return $result;
    }

    private function rejectedResult(
        string $operationUuid,
        string $code,
        string $message,
        bool $retryable = false
    ): array {
        return [
            'operation_uuid' => $operationUuid,
            'status' => 'rejected',
            'error_code' => $code,
            'message' => $message,
            'retryable' => $retryable,
        ];
    }

    private function requiredUuid(array $payload, string $field): string
    {
        $uuid = (string) ($payload[$field] ?? '');
        if (!Uuid::isValid($uuid)) {
            throw new InvalidArgumentException("Invalid {$field}");
        }
        return $uuid;
    }

    private function nullableUuid($value): ?string
    {
        if ($value === null || $value === '') return null;
        $uuid = (string) $value;
        if (!Uuid::isValid($uuid)) {
            throw new InvalidArgumentException('Invalid folder UUID');
        }
        return $uuid;
    }

    private function requiredName(array $payload): string
    {
        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 255) {
            throw new InvalidArgumentException('Folder name is required and must not exceed 255 characters');
        }
        return $name;
    }

    private function requiredIcon(array $payload): string
    {
        $icon = (string) ($payload['icon'] ?? '');
        if (!in_array($icon, self::FOLDER_ICONS, true)) {
            throw new InvalidArgumentException('Invalid folder icon');
        }
        return $icon;
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
