<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddSendReportEmailToReportSettings extends Migration
{
    public function up()
    {
        $this->forge->addColumn('report_settings', [
            'send_report_email' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 1,
                'after'      => 'hide_summary_boxes',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('report_settings', 'send_report_email');
    }
}
