<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddOriginalPathToIssueImages extends Migration
{
    public function up()
    {
        $this->forge->addColumn('issue_images', [
            'original_path' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
                'default'    => null,
                'comment'    => 'נתיב התמונה המקורית הנקייה לפני עריכה',
                'after'      => 'image_path',
            ],
            'is_edited' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 0,
                'comment'    => 'האם התמונה נערכה',
                'after'      => 'original_path',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('issue_images', ['original_path', 'is_edited']);
    }
}
