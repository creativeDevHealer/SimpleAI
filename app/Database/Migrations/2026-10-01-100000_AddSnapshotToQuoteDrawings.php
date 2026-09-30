<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Remembers the picture of the drawing that belongs in the quote PDF.
 *
 * The drawing itself is vector data (`quote_drawings.data`) rendered by the
 * editor in the browser; nothing on the server can draw it. The editor
 * therefore uploads a PNG of the finished drawing whenever it is saved, and
 * this column names the file it was stored under in the private snapshot store
 * (App\Services\QuoteDrawingSnapshotService). Only the name is kept, exactly
 * like `organization_folder_files.storage_name`, so the file never gains a
 * publicly readable path.
 */
class AddSnapshotToQuoteDrawings extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quote_drawings', [
            'snapshot_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 190,
                'null'       => true,
                'default'    => null,
                'after'      => 'revision',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('quote_drawings', 'snapshot_name');
    }
}
