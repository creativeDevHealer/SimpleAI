<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddHideTocToReportSettings extends Migration
{
    public function up()
    {
        $this->forge->addColumn('report_settings', [
            'hide_toc' => [
                'type'    => 'TINYINT',
                'constraint' => 1,
                'null'    => false,
                'default' => 0,
                'after'   => 'batzam_percent',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('report_settings', 'hide_toc');
    }
}
