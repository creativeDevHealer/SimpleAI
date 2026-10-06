<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Two defects reported by the client in feedback round 2.
 *
 * quotes.errors_overridden_*  — "walls must meet by law, but I must be able to
 * approve manually that walls are not connected, because today I cannot produce
 * a quote when a wall is not closed". An error in the drawing used to block the
 * quantities with no way out; now the user can approve it deliberately and the
 * approval is kept on the quote — who, when, why, which errors were standing and
 * which elements could not be measured — in the same spirit as
 * `finalized_with_missing_prices`.
 *
 * quote_items.merged_*        — "the same component with exactly the same
 * dimensions and the same parameters should appear once". Identical lines are
 * now collapsed into one with a summed quantity, and the row records how many
 * drawing elements it stands for, so the drawing can still be navigated from it.
 */
class AddQuoteErrorOverrideAndMergedItems extends Migration
{
    public function up()
    {
        $this->forge->addColumn('quotes', [
            'errors_overridden_at' => [
                'type'    => 'DATETIME',
                'null'    => true,
                'default' => null,
                'after'   => 'finalized_with_missing_prices',
            ],
            'errors_overridden_by' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'default'    => null,
                'after'      => 'errors_overridden_at',
            ],
            'errors_override_reason' => [
                'type'  => 'TEXT',
                'null'  => true,
                'after' => 'errors_overridden_by',
            ],
            // JSON: user, time, drawing revision, the errors approved and the
            // elements that could not be measured.
            'errors_override_meta' => [
                'type'  => 'TEXT',
                'null'  => true,
                'after' => 'errors_override_reason',
            ],
        ]);

        $this->forge->addColumn('quote_items', [
            'merged_count' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'default'    => 1,
                'after'      => 'edited_fields',
            ],
            // JSON list of every drawing element this line stands for.
            'merged_element_uids' => [
                'type'  => 'TEXT',
                'null'  => true,
                'after' => 'merged_count',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('quotes', [
            'errors_overridden_at',
            'errors_overridden_by',
            'errors_override_reason',
            'errors_override_meta',
        ]);
        $this->forge->dropColumn('quote_items', ['merged_count', 'merged_element_uids']);
    }
}
