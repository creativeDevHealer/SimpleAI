<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateOrganizationFolderSyncTables extends Migration
{
    public function up()
    {
        $this->createFolderStates();
        $this->createFolders();
        $this->createAssignments();
        $this->createOperations();
        $this->createChangeLog();
    }

    public function down()
    {
        $this->forge->dropTable('folder_change_log', true);
        $this->forge->dropTable('folder_sync_operations', true);
        $this->forge->dropTable('document_folder_assignments', true);
        $this->forge->dropTable('organization_folders', true);
        $this->forge->dropTable('organization_folder_states', true);
    }

    private function createFolderStates(): void
    {
        $this->forge->addField([
            'organization_id' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
            ],
            'status' => [
                'type' => 'VARCHAR',
                'constraint' => 16,
                'default' => 'pending',
            ],
            'latest_revision' => [
                'type' => 'BIGINT',
                'constraint' => 20,
                'unsigned' => true,
                'default' => 0,
            ],
            'min_revision' => [
                'type' => 'BIGINT',
                'constraint' => 20,
                'unsigned' => true,
                'default' => 0,
            ],
            'initialized_by' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
                'null' => true,
            ],
            'initialized_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('organization_id', true);
        $this->forge->createTable('organization_folder_states');
    }

    private function createFolders(): void
    {
        $this->forge->addField([
            'id' => [
                'type' => 'BIGINT',
                'constraint' => 20,
                'unsigned' => true,
                'auto_increment' => true,
            ],
            'uuid' => [
                'type' => 'VARCHAR',
                'constraint' => 36,
            ],
            'organization_id' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
            ],
            'name' => [
                'type' => 'VARCHAR',
                'constraint' => 255,
            ],
            'parent_uuid' => [
                'type' => 'VARCHAR',
                'constraint' => 36,
                'null' => true,
            ],
            'sort_order' => [
                'type' => 'INT',
                'constraint' => 11,
                'default' => 0,
            ],
            'is_default' => [
                'type' => 'TINYINT',
                'constraint' => 1,
                'default' => 0,
            ],
            'created_by' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
                'null' => true,
            ],
            'updated_by' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'deleted_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('uuid');
        $this->forge->addKey(['organization_id', 'parent_uuid', 'sort_order'], false, false, 'idx_org_folders_parent_order');
        $this->forge->addKey(['organization_id', 'deleted_at'], false, false, 'idx_org_folders_active');
        $this->forge->createTable('organization_folders');
    }

    private function createAssignments(): void
    {
        $this->forge->addField([
            'id' => [
                'type' => 'BIGINT',
                'constraint' => 20,
                'unsigned' => true,
                'auto_increment' => true,
            ],
            'organization_id' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
            ],
            'document_type' => [
                'type' => 'VARCHAR',
                'constraint' => 32,
            ],
            'document_uuid' => [
                'type' => 'VARCHAR',
                'constraint' => 36,
            ],
            'folder_uuid' => [
                'type' => 'VARCHAR',
                'constraint' => 36,
                'null' => true,
            ],
            'updated_by' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(
            ['organization_id', 'document_type', 'document_uuid'],
            'uniq_org_document_folder'
        );
        $this->forge->addKey(['organization_id', 'folder_uuid'], false, false, 'idx_document_folders_folder');
        $this->forge->createTable('document_folder_assignments');
    }

    private function createOperations(): void
    {
        $this->forge->addField([
            'id' => [
                'type' => 'BIGINT',
                'constraint' => 20,
                'unsigned' => true,
                'auto_increment' => true,
            ],
            'operation_uuid' => [
                'type' => 'VARCHAR',
                'constraint' => 36,
            ],
            'organization_id' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
            ],
            'user_id' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
            ],
            'action' => [
                'type' => 'VARCHAR',
                'constraint' => 40,
            ],
            'payload' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'status' => [
                'type' => 'VARCHAR',
                'constraint' => 16,
                'default' => 'processing',
            ],
            'result' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'revision' => [
                'type' => 'BIGINT',
                'constraint' => 20,
                'unsigned' => true,
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'processed_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(
            ['organization_id', 'operation_uuid'],
            'uniq_org_folder_operation'
        );
        $this->forge->addKey(['organization_id', 'created_at'], false, false, 'idx_folder_operations_org');
        $this->forge->createTable('folder_sync_operations');
    }

    private function createChangeLog(): void
    {
        $this->forge->addField([
            'revision' => [
                'type' => 'BIGINT',
                'constraint' => 20,
                'unsigned' => true,
                'auto_increment' => true,
            ],
            'organization_id' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
            ],
            'entity_type' => [
                'type' => 'VARCHAR',
                'constraint' => 32,
            ],
            'entity_key' => [
                'type' => 'VARCHAR',
                'constraint' => 128,
            ],
            'change_type' => [
                'type' => 'VARCHAR',
                'constraint' => 16,
            ],
            'operation_uuid' => [
                'type' => 'VARCHAR',
                'constraint' => 36,
                'null' => true,
            ],
            'snapshot' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('revision', true);
        $this->forge->addKey(['organization_id', 'revision'], false, false, 'idx_folder_changes_org_revision');
        $this->forge->addKey('operation_uuid');
        $this->forge->createTable('folder_change_log');
    }
}
