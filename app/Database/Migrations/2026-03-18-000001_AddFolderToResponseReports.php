<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddFolderToResponseReports extends Migration
{
    public function up()
    {
        $this->forge->addColumn('response_reports', [
            'folder_uuid' => [
                'type'       => 'VARCHAR',
                'constraint' => 36,
                'null'       => true,
                'default'    => null,
                'after'      => 'uuid',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('response_reports', 'folder_uuid');
    }
}
