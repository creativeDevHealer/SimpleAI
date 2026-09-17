<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAreaNameToTags extends Migration
{
    public function up()
    {
        $this->forge->addColumn('tags', [
            'area_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'after'      => 'category_name',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('tags', 'area_name');
    }
}
