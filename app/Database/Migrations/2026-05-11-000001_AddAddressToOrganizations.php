<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAddressToOrganizations extends Migration
{
    public function up()
    {
        $this->forge->addColumn('organizations', [
            'address' => [
                'type'    => 'VARCHAR',
                'constraint' => 500,
                'null'    => true,
                'default' => null,
                'after'   => 'invoice_name',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('organizations', 'address');
    }
}
