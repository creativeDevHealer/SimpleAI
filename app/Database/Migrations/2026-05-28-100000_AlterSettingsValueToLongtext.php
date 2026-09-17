<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AlterSettingsValueToLongtext extends Migration
{
    public function up()
    {
        $this->forge->modifyColumn('settings', [
            'setting_value' => [
                'name' => 'setting_value',
                'type' => 'LONGTEXT',
                'null' => true,
            ],
        ]);
    }

    public function down()
    {
        $this->forge->modifyColumn('settings', [
            'setting_value' => [
                'name' => 'setting_value',
                'type' => 'VARCHAR',
                'constraint' => 255,
                'null' => true,
            ],
        ]);
    }
}
