<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddReportBorderColorToOrganizations extends Migration
{
    public function up()
    {
        $this->forge->addColumn('organizations', [
            'report_border_color' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'default'    => 'blue',
                'null'       => false,
                'after'      => 'header_phone_mobile',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('organizations', 'report_border_color');
    }
}