<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Organization-level header/contact fields shown on report PDFs.
 * These are Owner-controlled (control_header permission) and, when set, override
 * the per-user values in the report header so every employee's report shows a
 * uniform, manager-defined header. Null/empty = fall back to the user's values.
 */
class AddHeaderFieldsToOrganizations extends Migration
{
    public function up()
    {
        $this->forge->addColumn('organizations', [
            'header_email' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'default'    => null,
                'after'      => 'address',
            ],
            'header_website' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'default'    => null,
                'after'      => 'header_email',
            ],
            'header_phone' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
                'default'    => null,
                'after'      => 'header_website',
            ],
            'header_phone_mobile' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
                'default'    => null,
                'after'      => 'header_phone',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('organizations', [
            'header_email',
            'header_website',
            'header_phone',
            'header_phone_mobile',
        ]);
    }
}
