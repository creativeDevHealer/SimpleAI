<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class MakeIssueImagesImagePathNullable extends Migration
{
    public function up()
    {
        $this->forge->modifyColumn('issue_images', [
            'image_path' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
                'default'    => null,
            ],
        ]);
    }

    public function down()
    {
        $this->forge->modifyColumn('issue_images', [
            'image_path' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => false,
            ],
        ]);
    }
}
