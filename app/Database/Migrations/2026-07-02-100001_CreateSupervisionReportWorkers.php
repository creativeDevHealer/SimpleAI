<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSupervisionReportWorkers extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'                     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'supervision_report_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'contractor_name'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'workers_count'          => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'work_location'          => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'work_description'       => ['type' => 'TEXT', 'null' => true],
            'sort_order'             => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_at'             => ['type' => 'DATETIME', 'null' => true],
            'updated_at'             => ['type' => 'DATETIME', 'null' => true],
        ]);

        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('supervision_report_id');
        $this->forge->createTable('supervision_report_workers');
    }

    public function down()
    {
        $this->forge->dropTable('supervision_report_workers');
    }
}
