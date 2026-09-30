<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * The opt-out the client asked for in feedback round 1: the quote drawing is
 * attached to the quote PDF as an appendix unless the organization turns it
 * off.
 *
 * It sits next to the other "what the generated document shows" switches
 * (hide_toc, hide_summary_boxes, send_report_email) because report_settings is
 * already where the quote document reads its organization-wide settings from —
 * the contractor signature on the quote comes from this table too.
 *
 * Default 1: the drawing is attached, which is what the client expects when
 * they send a quote.
 */
class AddAttachQuoteDrawingToReportSettings extends Migration
{
    public function up()
    {
        $this->forge->addColumn('report_settings', [
            'attach_quote_drawing' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 1,
                'after'      => 'send_report_email',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('report_settings', 'attach_quote_drawing');
    }
}
