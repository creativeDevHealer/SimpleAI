<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddBaseInfoToResponseReports extends Migration
{
    public function up()
    {
        $this->forge->addColumn('response_reports', [
            'file_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'default'    => null,
                'after'      => 'title',
            ],
            'client_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'default'    => null,
                'after'      => 'file_name',
            ],
            'phone' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
                'default'    => null,
                'after'      => 'client_name',
            ],
            'purpose' => [
                'type' => 'TEXT',
                'null' => true,
                'after' => 'phone',
            ],
            'address' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
                'default'    => null,
                'after'      => 'purpose',
            ],
            'visit_date' => [
                'type' => 'DATE',
                'null' => true,
                'default' => null,
                'after' => 'address',
            ],
            'editor_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'default'    => null,
                'after'      => 'visit_date',
            ],
            'inspector_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'default'    => null,
                'after'      => 'editor_name',
            ],
            'show_inspector_details' => [
                'type'    => 'TINYINT',
                'constraint' => 1,
                'default' => 0,
                'null'    => false,
                'after'   => 'inspector_name',
            ],
            'include_testimony' => [
                'type'    => 'TINYINT',
                'constraint' => 1,
                'default' => 0,
                'null'    => false,
                'after'   => 'show_inspector_details',
            ],
            'testimony_text' => [
                'type' => 'TEXT',
                'null' => true,
                'after' => 'include_testimony',
            ],
            'structure_description' => [
                'type' => 'TEXT',
                'null' => true,
                'after' => 'testimony_text',
            ],
            'documents_reviewed' => [
                'type' => 'TEXT',
                'null' => true,
                'after' => 'structure_description',
            ],
            'notes' => [
                'type' => 'TEXT',
                'null' => true,
                'after' => 'documents_reviewed',
            ],
            'client_signature' => [
                'type' => 'LONGTEXT',
                'null' => true,
                'after' => 'notes',
            ],
        ]);
    }

    public function down()
    {
        $fields = [
            'file_name',
            'client_name',
            'phone',
            'purpose',
            'address',
            'visit_date',
            'editor_name',
            'inspector_name',
            'show_inspector_details',
            'include_testimony',
            'testimony_text',
            'structure_description',
            'documents_reviewed',
            'notes',
            'client_signature',
        ];

        foreach ($fields as $field) {
            $this->forge->dropColumn('response_reports', $field);
        }
    }
}
