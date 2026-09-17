<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddIconToOrganizationFolders extends Migration
{
    public function up()
    {
        $this->forge->addColumn('organization_folders', [
            'icon' => [
                'type' => 'VARCHAR',
                'constraint' => 16,
                'default' => 'folder',
                'after' => 'name',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('organization_folders', 'icon');
    }
}
