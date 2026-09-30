<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Lets a quote live in an organization folder, like every other document type.
 *
 * Until now a generated quote PDF was written to public/uploads and linked from
 * `quotes.last_pdf_path` only: it never appeared under My Reports and could not
 * be filed, which the client reported in feedback round 1. The column matches
 * AddFolderToResponseReports so the folder services can treat quotes the same
 * way they treat reports, work logs and supervision documents.
 */
class AddFolderUuidToQuotes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quotes', [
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
        $this->forge->dropColumn('quotes', 'folder_uuid');
    }
}
