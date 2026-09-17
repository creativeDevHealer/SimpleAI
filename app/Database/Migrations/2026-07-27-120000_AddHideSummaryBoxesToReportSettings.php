<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddHideSummaryBoxesToReportSettings extends Migration
{
    public function up()
    {
        $this->forge->addColumn('report_settings', [
            'hide_summary_boxes' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 0,
                'after'      => 'show_handled_issues',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('report_settings', 'hide_summary_boxes');
    }
}
