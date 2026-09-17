<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSupervisionReports extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'uuid'                 => ['type' => 'VARCHAR', 'constraint' => 36, 'null' => false],
            'user_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'organization_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'project_name'         => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'file_name'            => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'log_date_from'        => ['type' => 'DATE', 'null' => true],
            'log_date_to'          => ['type' => 'DATE', 'null' => true],
            'serial_number'        => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'address'              => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'attendees'            => ['type' => 'TEXT', 'null' => true],
            'additional_roles'     => ['type' => 'TEXT', 'null' => true],
            'author_name'          => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'receiver_signature'   => ['type' => 'TEXT', 'null' => true],
            'supervisor_signature' => ['type' => 'TEXT', 'null' => true],
            'equipment_materials'  => ['type' => 'TEXT', 'null' => true],
            'status'               => ['type' => 'ENUM', 'constraint' => ['draft', 'completed'], 'default' => 'draft'],
            'folder_uuid'          => ['type' => 'VARCHAR', 'constraint' => 36, 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);

        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('uuid');
        $this->forge->addKey('user_id');
        $this->forge->addKey('organization_id');
        $this->forge->createTable('supervision_reports');
    }

    public function down()
    {
        $this->forge->dropTable('supervision_reports');
    }
}
