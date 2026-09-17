<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddRevisitDateToReports extends Migration
{
    public function up()
    {
        $column = [
            'revisit_date' => [
                'type'    => 'DATE',
                'null'    => true,
                'default' => null,
                'after'   => 'visit_date',
            ],
        ];

        $this->forge->addColumn('reports', $column);
        $this->forge->addColumn('response_reports', $column);
    }

    public function down()
    {
        $this->forge->dropColumn('reports', 'revisit_date');
        $this->forge->dropColumn('response_reports', 'revisit_date');
    }
}