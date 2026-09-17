<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddImagePathsToSupervisionReportNotes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('supervision_report_notes', [
            'image_paths' => ['type' => 'TEXT', 'null' => true, 'after' => 'image_path'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('supervision_report_notes', 'image_paths');
    }
}
