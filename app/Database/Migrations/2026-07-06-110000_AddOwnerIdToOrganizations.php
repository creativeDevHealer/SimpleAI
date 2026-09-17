<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddOwnerIdToOrganizations extends Migration
{
    public function up()
    {
        $this->forge->addColumn('organizations', [
            'owner_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'default'    => null,
                'after'      => 'name',
            ],
        ]);

        $this->db->query('CREATE INDEX idx_organizations_owner_id ON organizations (owner_id)');
    }

    public function down()
    {
        $this->forge->dropColumn('organizations', 'owner_id');
    }
}
