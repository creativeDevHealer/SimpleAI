<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddStructureImageToReports extends Migration
{
    public function up()
    {
        if ($this->db->fieldExists('structure_image', 'reports')) {
            return;
        }

        $this->forge->addColumn('reports', [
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
        if ($this->db->fieldExists('structure_image', 'reports')) {
            $this->forge->dropColumn('reports', 'structure_image');
        }
    }
}
