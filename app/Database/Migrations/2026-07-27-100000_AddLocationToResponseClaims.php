<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddLocationToResponseClaims extends Migration
{
    public function up()
    {
        if ($this->db->fieldExists('location', 'response_claims')) {
            return;
        }

        $this->forge->addColumn('response_claims', [
            'location' => [
                'type'    => 'TEXT',
                'null'    => true,
                'default' => null,
                'after'   => 'response_text',
            ],
        ]);
    }

    public function down()
    {
        if ($this->db->fieldExists('location', 'response_claims')) {
            $this->forge->dropColumn('response_claims', 'location');
        }
    }
}
