<?php

use App\Services\OrganizationFolderFileService;
use App\Services\OrganizationFolderService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class OrganizationFolderServiceTest extends CIUnitTestCase
{
    private const DEFAULT_FOLDER_UUID = '11111111-1111-4111-8111-111111111111';
    private const FIRST_FOLDER_UUID = '22222222-2222-4222-8222-222222222222';
    private const SECOND_FOLDER_UUID = '33333333-3333-4333-8333-333333333333';
    private const DOCUMENT_UUID = '44444444-4444-4444-8444-444444444444';

    private BaseConnection $testDb;
    private OrganizationFolderService $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(SQLite3::class)) {
            $this->markTestSkipped('The SQLite3 PHP extension is required for folder service tests.');
        }

        $config = new Database();
        $settings = $config->tests;
        $settings['DBPrefix'] = '';
        $this->testDb = Database::connect($settings, false);
        $this->createSchema();
        $this->service = new OrganizationFolderService($this->testDb);
        $this->testDb->table('reports')->insert([
            'uuid' => self::DOCUMENT_UUID,
            'user_id' => 7,
            'organization_id' => 10,
        ]);
    }

    protected function tearDown(): void
    {
        $this->testDb->close();
        parent::tearDown();
    }

    public function testBootstrapCreatesTypedAssignmentAndActiveRevision(): void
    {
        $result = $this->service->bootstrap(
            10,
            7,
            $this->folders(),
            [[
                'document_type' => 'regular',
                'document_uuid' => self::DOCUMENT_UUID,
                'folder_uuid' => self::FIRST_FOLDER_UUID,
            ]],
            'All reports',
            false
        );

        $snapshot = $this->service->getSnapshot(10, 7, false);
        $this->assertSame(3, $result['folders_count']);
        $this->assertSame(1, $result['assignments_count']);
        $this->assertSame('active', $snapshot['status']['status']);
        $this->assertSame($result['revision'], $snapshot['status']['latest_revision']);
        $this->assertSame('regular', $snapshot['assignments'][0]['document_type']);
        $this->assertSame(self::FIRST_FOLDER_UUID, $snapshot['assignments'][0]['folder_uuid']);
    }

    public function testRejectedOperationIsIdempotent(): void
    {
        $this->service->bootstrap(10, 7, $this->folders(), [], 'All reports', false);
        $operation = [
            'operation_uuid' => '55555555-5555-4555-8555-555555555555',
            'action' => 'folder.rename',
            'payload' => ['uuid' => self::FIRST_FOLDER_UUID, 'name' => 'Renamed'],
        ];
        $capabilities = [
            'manage_folders' => false,
            'assign_folders' => true,
            'edit_reports' => true,
            'view_all_reports' => false,
        ];

        $first = $this->service->processOperations(10, 7, [$operation], $capabilities)[0];
        $second = $this->service->processOperations(10, 7, [$operation], $capabilities)[0];

        $this->assertSame('rejected', $first['status']);
        $this->assertSame('forbidden', $first['error_code']);
        $this->assertSame($first, $second);
        $this->assertSame(1, $this->testDb->table('folder_sync_operations')->countAllResults());
    }

    public function testLastAcceptedAssignmentWins(): void
    {
        $this->service->bootstrap(10, 7, $this->folders(), [], 'All reports', false);
        $capabilities = [
            'manage_folders' => false,
            'assign_folders' => true,
            'edit_reports' => true,
            'view_all_reports' => false,
        ];
        $operations = [
            $this->assignmentOperation('66666666-6666-4666-8666-666666666666', self::FIRST_FOLDER_UUID),
            $this->assignmentOperation('77777777-7777-4777-8777-777777777777', self::SECOND_FOLDER_UUID),
        ];

        $results = $this->service->processOperations(10, 7, $operations, $capabilities);
        $assignment = $this->testDb->table('document_folder_assignments')
            ->where('organization_id', 10)
            ->where('document_type', 'regular')
            ->where('document_uuid', self::DOCUMENT_UUID)
            ->get()
            ->getRowArray();

        $this->assertSame('completed', $results[0]['status']);
        $this->assertSame('completed', $results[1]['status']);
        $this->assertGreaterThan($results[0]['revision'], $results[1]['revision']);
        $this->assertSame(self::SECOND_FOLDER_UUID, $assignment['folder_uuid']);
    }

    public function testDeletedDocumentCanBeRemovedFromFolderIdempotently(): void
    {
        $this->service->bootstrap(
            10,
            7,
            $this->folders(),
            [[
                'document_type' => 'regular',
                'document_uuid' => self::DOCUMENT_UUID,
                'folder_uuid' => self::FIRST_FOLDER_UUID,
            ]],
            'All reports',
            false
        );
        $this->testDb->table('reports')
            ->where('uuid', self::DOCUMENT_UUID)
            ->update(['deleted_at' => '2026-09-02 10:00:00']);

        $result = $this->service->processOperations(10, 7, [[
            'operation_uuid' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee',
            'action' => 'assignment.set',
            'payload' => [
                'document_type' => 'regular',
                'document_uuid' => self::DOCUMENT_UUID,
                'folder_uuid' => null,
            ],
        ]], [
            'manage_folders' => false,
            'assign_folders' => true,
            'edit_reports' => true,
            'view_all_reports' => false,
        ])[0];

        $assignment = $this->testDb->table('document_folder_assignments')
            ->where('organization_id', 10)
            ->where('document_type', 'regular')
            ->where('document_uuid', self::DOCUMENT_UUID)
            ->get()
            ->getRowArray();

        $this->assertSame('completed', $result['status']);
        $this->assertNull($assignment['folder_uuid']);
    }

    public function testActiveDocumentOwnedByAnotherUserCannotBeUnassigned(): void
    {
        $otherDocumentUuid = 'ffffffff-ffff-4fff-8fff-ffffffffffff';
        $this->service->bootstrap(10, 7, $this->folders(), [], 'All reports', false);
        $this->testDb->table('reports')->insert([
            'uuid' => $otherDocumentUuid,
            'user_id' => 8,
            'organization_id' => 10,
        ]);

        $result = $this->service->processOperations(10, 7, [[
            'operation_uuid' => 'abababab-abab-4bab-8bab-abababababab',
            'action' => 'assignment.set',
            'payload' => [
                'document_type' => 'regular',
                'document_uuid' => $otherDocumentUuid,
                'folder_uuid' => null,
            ],
        ]], [
            'manage_folders' => false,
            'assign_folders' => true,
            'edit_reports' => true,
            'view_all_reports' => false,
        ])[0];

        $this->assertSame('rejected', $result['status']);
        $this->assertSame('conflict', $result['error_code']);
    }

    public function testFolderIconAcceptsOnlySupportedValues(): void
    {
        $this->service->bootstrap(10, 7, $this->folders(), [], 'All reports', false);
        $capabilities = [
            'manage_folders' => true,
            'assign_folders' => true,
            'edit_reports' => true,
            'view_all_reports' => false,
        ];

        $accepted = $this->service->processOperations(10, 7, [[
            'operation_uuid' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
            'action' => 'folder.icon',
            'payload' => ['uuid' => self::FIRST_FOLDER_UUID, 'icon' => 'building'],
        ]], $capabilities)[0];
        $rejected = $this->service->processOperations(10, 7, [[
            'operation_uuid' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd',
            'action' => 'folder.icon',
            'payload' => ['uuid' => self::FIRST_FOLDER_UUID, 'icon' => 'invalid'],
        ]], $capabilities)[0];

        $folder = $this->testDb->table('organization_folders')
            ->where('uuid', self::FIRST_FOLDER_UUID)
            ->get()
            ->getRowArray();
        $this->assertSame('completed', $accepted['status']);
        $this->assertSame('building', $accepted['data']['icon']);
        $this->assertSame('building', $folder['icon']);
        $this->assertSame('rejected', $rejected['status']);
        $this->assertSame('validation_error', $rejected['error_code']);
    }

    public function testFolderWithUploadedPdfCannotBeDeleted(): void
    {
        $this->service->bootstrap(10, 7, $this->folders(), [], 'All reports', false);
        $this->testDb->table('organization_folder_files')->insert([
            'uuid' => '88888888-8888-4888-8888-888888888888',
            'organization_id' => 10,
            'folder_uuid' => self::FIRST_FOLDER_UUID,
            'original_name' => 'test.pdf',
            'storage_name' => 'test.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'created_by' => 7,
        ]);

        $result = $this->service->processOperations(10, 7, [[
            'operation_uuid' => '99999999-9999-4999-8999-999999999999',
            'action' => 'folder.delete',
            'payload' => ['uuid' => self::FIRST_FOLDER_UUID],
        ]], [
            'manage_folders' => true,
            'assign_folders' => true,
            'edit_reports' => true,
            'view_all_reports' => false,
        ])[0];

        $this->assertSame('rejected', $result['status']);
        $this->assertSame(
            0,
            $this->testDb->table('organization_folders')
                ->where('uuid', self::FIRST_FOLDER_UUID)
                ->where('deleted_at IS NOT NULL')
                ->countAllResults()
        );
    }

    public function testFolderPdfCountsAndRenameUseActiveFilesOnly(): void
    {
        $this->service->bootstrap(10, 7, $this->folders(), [], 'All reports', false);
        $fileUuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $this->testDb->table('organization_folder_files')->insertBatch([
            [
                'uuid' => $fileUuid,
                'organization_id' => 10,
                'folder_uuid' => self::FIRST_FOLDER_UUID,
                'original_name' => 'first.pdf',
                'storage_name' => 'first.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => 100,
                'created_by' => 7,
                'deleted_at' => null,
            ],
            [
                'uuid' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
                'organization_id' => 10,
                'folder_uuid' => self::FIRST_FOLDER_UUID,
                'original_name' => 'deleted.pdf',
                'storage_name' => 'deleted.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => 100,
                'created_by' => 7,
                'deleted_at' => '2026-08-12 10:00:00',
            ],
        ]);

        $fileService = new OrganizationFolderFileService($this->testDb);
        $this->assertSame([self::FIRST_FOLDER_UUID => 1], $fileService->counts(10));

        $renamed = $fileService->rename(10, $fileUuid, 'Renamed file');
        $this->assertSame('Renamed file.pdf', $renamed['original_name']);
    }

    private function folders(): array
    {
        return [
            [
                'uuid' => self::DEFAULT_FOLDER_UUID,
                'name' => 'All reports',
                'is_default' => 1,
            ],
            [
                'uuid' => self::FIRST_FOLDER_UUID,
                'name' => 'First',
                'is_default' => 0,
                'sort_order' => 0,
            ],
            [
                'uuid' => self::SECOND_FOLDER_UUID,
                'name' => 'Second',
                'is_default' => 0,
                'sort_order' => 1,
            ],
        ];
    }

    private function assignmentOperation(string $operationUuid, string $folderUuid): array
    {
        return [
            'operation_uuid' => $operationUuid,
            'action' => 'assignment.set',
            'payload' => [
                'document_type' => 'regular',
                'document_uuid' => self::DOCUMENT_UUID,
                'folder_uuid' => $folderUuid,
            ],
        ];
    }

    private function createSchema(): void
    {
        $queries = [
            "CREATE TABLE organization_folder_states (organization_id INTEGER PRIMARY KEY, status TEXT NOT NULL, latest_revision INTEGER NOT NULL DEFAULT 0, min_revision INTEGER NOT NULL DEFAULT 0, initialized_by INTEGER, initialized_at TEXT, created_at TEXT, updated_at TEXT)",
            "CREATE TABLE organization_folders (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT NOT NULL UNIQUE, organization_id INTEGER NOT NULL, name TEXT NOT NULL, icon TEXT NOT NULL DEFAULT 'folder', parent_uuid TEXT, sort_order INTEGER NOT NULL DEFAULT 0, is_default INTEGER NOT NULL DEFAULT 0, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT, deleted_at TEXT)",
            "CREATE TABLE document_folder_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, organization_id INTEGER NOT NULL, document_type TEXT NOT NULL, document_uuid TEXT NOT NULL, folder_uuid TEXT, updated_by INTEGER, created_at TEXT, updated_at TEXT, UNIQUE (organization_id, document_type, document_uuid))",
            "CREATE TABLE folder_sync_operations (id INTEGER PRIMARY KEY AUTOINCREMENT, operation_uuid TEXT NOT NULL, organization_id INTEGER NOT NULL, user_id INTEGER NOT NULL, action TEXT NOT NULL, payload TEXT, status TEXT NOT NULL, result TEXT, revision INTEGER, created_at TEXT, processed_at TEXT, UNIQUE (organization_id, operation_uuid))",
            "CREATE TABLE folder_change_log (revision INTEGER PRIMARY KEY AUTOINCREMENT, organization_id INTEGER NOT NULL, entity_type TEXT NOT NULL, entity_key TEXT NOT NULL, change_type TEXT NOT NULL, operation_uuid TEXT, snapshot TEXT, created_at TEXT)",
            "CREATE TABLE organization_folder_files (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT NOT NULL UNIQUE, organization_id INTEGER NOT NULL, folder_uuid TEXT NOT NULL, original_name TEXT NOT NULL, storage_name TEXT NOT NULL, mime_type TEXT NOT NULL, file_size INTEGER NOT NULL, created_by INTEGER NOT NULL, created_at TEXT, updated_at TEXT, deleted_at TEXT)",
        ];
        foreach (['reports', 'response_reports', 'work_logs', 'supervision_reports', 'meeting_summary_reports'] as $table) {
            $queries[] = "CREATE TABLE {$table} (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT NOT NULL, user_id INTEGER NOT NULL, organization_id INTEGER NOT NULL, deleted_at TEXT)";
        }
        foreach ($queries as $query) {
            $this->testDb->query($query);
        }
    }
}
