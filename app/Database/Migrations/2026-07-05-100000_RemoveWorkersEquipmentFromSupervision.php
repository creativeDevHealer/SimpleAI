<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class RemoveWorkersEquipmentFromSupervision extends Migration
{
    public function up()
    {
        // הסרת טבלת עובדים של דוח פיקוח
        $this->forge->dropTable('supervision_report_workers', true);

        // הסרת עמודת ציוד וחומרים מדוח פיקוח
        $this->forge->dropColumn('supervision_reports', 'equipment_materials');
    }

    public function down()
    {
        // שחזור עמודת ציוד וחומרים
        $this->forge->addColumn('supervision_reports', [
            'equipment_materials' => ['type' => 'TEXT', 'null' => true, 'after' => 'supervisor_signature'],
        ]);

        // שחזור טבלת עובדים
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
}
