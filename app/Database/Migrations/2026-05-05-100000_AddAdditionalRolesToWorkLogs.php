<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAdditionalRolesToWorkLogs extends Migration
{
    public function up()
    {
        $this->forge->addColumn('work_logs', [
            'additional_roles' => [
                'type' => 'TEXT',
                'null' => true,
                'after' => 'site_manager',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('work_logs', 'additional_roles');
    }
}
