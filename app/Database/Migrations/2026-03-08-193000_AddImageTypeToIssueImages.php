<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddImageTypeToIssueImages extends Migration
{
    public function up()
    {
        $this->forge->addColumn('issue_images', [
            'image_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => false,
                'default'    => 'photo',
                'comment'    => 'סוג התמונה: photo / annotation',
                'after'      => 'is_edited',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('issue_images', 'image_type');
    }
}
