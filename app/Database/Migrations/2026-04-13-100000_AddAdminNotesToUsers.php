<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAdminNotesToUsers extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'admin_notes' => [
                'type'    => 'TEXT',
                'null'    => true,
                'default' => null,
                'after'   => 'is_free',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('users', 'admin_notes');
    }
}
