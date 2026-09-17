<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddOrganizationRoleIdToUsers extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'organization_role_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'default'    => null,
                'after'      => 'organization_id',
            ],
        ]);

        $this->db->query('CREATE INDEX idx_users_organization_role_id ON users (organization_role_id)');
    }

    public function down()
    {
        $this->forge->dropColumn('users', 'organization_role_id');
    }
}
