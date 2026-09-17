<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddStructureImageToResponseReports extends Migration
{
    public function up()
    {
        if ($this->db->fieldExists('structure_image', 'response_reports')) {
            return;
        }

        $this->forge->addColumn('response_reports', [
            'structure_image' => [
                'type'    => 'MEDIUMTEXT',
                'null'    => true,
                'default' => null,
                'after'   => 'structure_description',
            ],
        ]);
    }

    public function down()
    {
        if ($this->db->fieldExists('structure_image', 'response_reports')) {
            $this->forge->dropColumn('response_reports', 'structure_image');
        }
    }
}
