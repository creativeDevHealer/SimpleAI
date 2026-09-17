<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAiExtractedToResponseReports extends Migration
{
    public function up()
    {
        $this->forge->addColumn('response_reports', [
            'ai_extracted_at' => [
                'type'    => 'DATETIME',
                'null'    => true,
                'after'   => 'claims_count',
                'comment' => 'Timestamp when AI extraction was performed',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('response_reports', 'ai_extracted_at');
    }
}
