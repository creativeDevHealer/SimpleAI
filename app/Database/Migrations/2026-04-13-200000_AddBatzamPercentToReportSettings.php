<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddBatzamPercentToReportSettings extends Migration
{
    public function up()
    {
        $this->forge->addColumn('report_settings', [
            'batzam_percent' => [
                'type'    => 'DECIMAL',
                'constraint' => '5,2',
                'null'    => true,
                'default' => 0,
                'after'   => 'supervision_percent',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('report_settings', 'batzam_percent');
    }
}
