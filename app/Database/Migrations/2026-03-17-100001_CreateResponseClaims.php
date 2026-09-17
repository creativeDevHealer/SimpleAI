<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateResponseClaims extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'uuid' => [
                'type'       => 'VARCHAR',
                'constraint' => 36,
                'null'       => false,
            ],
            'response_report_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'response_report_uuid' => [
                'type'       => 'VARCHAR',
                'constraint' => 36,
                'null'       => false,
            ],
            'type' => [
                'type'       => 'ENUM',
                'constraint' => ['text', 'image'],
                'default'    => 'text',
            ],
            'content_text' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'content_image_path' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
            ],
            'response_text' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'custom_standard' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'display_order' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'pending',
            ],
            'has_cost' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
            'price_per_unit' => [
                'type'    => 'DECIMAL',
                'constraint' => '10,2',
                'default' => 0,
            ],
            'quantity' => [
                'type'    => 'DECIMAL',
                'constraint' => '10,2',
                'default' => 1,
            ],
            'unit' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'default'    => 'יחידה',
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'deleted_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('uuid');
        $this->forge->addKey('response_report_id');
        $this->forge->addKey('response_report_uuid');
        $this->forge->addKey('display_order');
        $this->forge->createTable('response_claims');
    }

    public function down()
    {
        $this->forge->dropTable('response_claims');
    }
}
