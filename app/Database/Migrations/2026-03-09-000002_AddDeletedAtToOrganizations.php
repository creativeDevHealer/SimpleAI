<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDeletedAtToOrganizations extends Migration
{
    public function up()
    {
        $this->forge->addColumn('organizations', [
            'deleted_at' => [
                'type'    => 'DATETIME',
                'null'    => true,
                'default' => null,
                'after'   => 'updated_at',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('organizations', 'deleted_at');
    }
}
