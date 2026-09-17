<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddShowHandledIssuesToReportSettings extends Migration
{
    public function up()
    {
        $this->forge->addColumn('report_settings', [
            'show_handled_issues' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 1,
                'after'      => 'hide_toc',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('report_settings', 'show_handled_issues');
    }
}
