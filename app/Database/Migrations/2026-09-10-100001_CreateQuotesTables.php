<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Price quotes (simpleai.pdf, chapters 2–4).
 *
 *   quotes                  – the quote header, recipient, totals, signature and sharing
 *   quote_drawings          – the live drawing of screen 3.1 (one row per quote)
 *   quote_drawing_versions  – snapshots taken every time quantities are calculated
 *   quote_items             – bill-of-quantities rows of screen 3.2
 *   quote_attachments       – photos, video frames and plan pages used for AI take-off
 */
class CreateQuotesTables extends Migration
{
    public function up()
    {
        // ── quotes ──────────────────────────────────────────────────────────
        $this->forge->addField([
            'id'                     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'uuid'                   => ['type' => 'VARCHAR', 'constraint' => 36],
            'user_id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'organization_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'quote_number'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'quote_type'             => ['type' => 'ENUM', 'constraint' => ['standard', 'drawing', 'pdf_plan', 'photo'], 'default' => 'drawing'],
            'status'                 => ['type' => 'ENUM', 'constraint' => ['draft', 'sent', 'signed', 'cancelled'], 'default' => 'draft'],
            'revision'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
            'locale'                 => ['type' => 'VARCHAR', 'constraint' => 5, 'default' => 'en'],

            // Property / project details (screen 0)
            'title'                  => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'file_name'              => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'client_name'            => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'phone'                  => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'address'                => ['type' => 'TEXT', 'null' => true],
            'visit_date'             => ['type' => 'DATE', 'null' => true],
            'purpose'                => ['type' => 'TEXT', 'null' => true],
            'structure_description'  => ['type' => 'TEXT', 'null' => true],
            'structure_image'        => ['type' => 'LONGTEXT', 'null' => true],
            'notes'                  => ['type' => 'TEXT', 'null' => true],

            // Quote recipient (screen 3.2 "edit recipient")
            'recipient_first_name'   => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'recipient_last_name'    => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'recipient_address'      => ['type' => 'TEXT', 'null' => true],
            'recipient_zip'          => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'recipient_phone'        => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'recipient_email'        => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'claim_number'           => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'received_date'          => ['type' => 'DATE', 'null' => true],

            // Pricing context
            'price_list_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'currency'               => ['type' => 'VARCHAR', 'constraint' => 3, 'default' => 'USD'],
            'tax_label'              => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'tax_rate'               => ['type' => 'DECIMAL', 'constraint' => '6,3', 'default' => 0],
            'unit_system'            => ['type' => 'ENUM', 'constraint' => ['imperial', 'metric'], 'default' => 'imperial'],
            'subtotal'               => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'tax_amount'             => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'total'                  => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'quote_date'             => ['type' => 'DATE', 'null' => true],
            'valid_until'            => ['type' => 'DATE', 'null' => true],
            'terms'                  => ['type' => 'TEXT', 'null' => true],

            // Drawing ⇄ quantities synchronisation
            'drawing_revision'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'items_drawing_revision' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'items_generated_at'     => ['type' => 'DATETIME', 'null' => true],

            // Sharing, remote signature and approval
            'share_token'            => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'sent_at'                => ['type' => 'DATETIME', 'null' => true],
            'client_signature'       => ['type' => 'LONGTEXT', 'null' => true],
            'client_signed_name'     => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'signed_at'              => ['type' => 'DATETIME', 'null' => true],
            'signed_ip'              => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'finalized_at'           => ['type' => 'DATETIME', 'null' => true],
            'finalized_by'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'finalized_with_missing_prices' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'last_pdf_path'          => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'source_quote_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],

            'created_at'             => ['type' => 'DATETIME', 'null' => true],
            'updated_at'             => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'             => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('uuid');
        $this->forge->addUniqueKey('share_token');
        $this->forge->addKey('user_id');
        $this->forge->addKey(['organization_id', 'quote_number']);
        $this->forge->addKey('status');
        $this->forge->createTable('quotes', true);

        // ── quote_drawings (live drawing) ───────────────────────────────────
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'quote_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'data'       => ['type' => 'LONGTEXT', 'null' => true],
            'revision'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'updated_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('quote_id');
        $this->forge->createTable('quote_drawings', true);

        // ── quote_drawing_versions (snapshots) ──────────────────────────────
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'quote_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'version'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'revision'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'source'     => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'boq'], // boq | ai | manual
            'data'       => ['type' => 'LONGTEXT', 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['quote_id', 'version']);
        $this->forge->createTable('quote_drawing_versions', true);

        // ── quote_items (bill of quantities) ────────────────────────────────
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'uuid'               => ['type' => 'VARCHAR', 'constraint' => 36],
            'quote_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'source'             => ['type' => 'ENUM', 'constraint' => ['drawing', 'manual'], 'default' => 'drawing'],
            'element_uid'        => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'element_type'       => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'element_label'      => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'room_label'         => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'price_list_item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'name'               => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'description'        => ['type' => 'TEXT', 'null' => true],
            'client_note'        => ['type' => 'TEXT', 'null' => true],
            'unit'               => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'EA'],
            'geo_qty'            => ['type' => 'DECIMAL', 'constraint' => '14,4', 'default' => 0],
            'calc_breakdown'     => ['type' => 'TEXT', 'null' => true],
            'qty_override'       => ['type' => 'DECIMAL', 'constraint' => '14,4', 'null' => true],
            'override_meta'      => ['type' => 'TEXT', 'null' => true],
            'override_conflict'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'material_price'     => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'labor_price'        => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'equipment_price'    => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'waste_pct'          => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 0],
            'margin_pct'         => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 0],
            'unit_price'         => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            // price_list | client | manual | missing | stale
            'price_source'       => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'price_list'],
            'price_list_updated_at' => ['type' => 'DATETIME', 'null' => true],
            'discount_pct'       => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 0],
            'min_price'          => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'include_in_quote'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'qty_final'          => ['type' => 'DECIMAL', 'constraint' => '14,4', 'default' => 0],
            'line_total'         => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'min_applied'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'edited_fields'      => ['type' => 'TEXT', 'null' => true], // JSON list of fields the user changed by hand
            'sort_order'         => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('uuid');
        $this->forge->addKey(['quote_id', 'element_uid']);
        $this->forge->createTable('quote_items', true);

        // ── quote_attachments (AI take-off inputs) ──────────────────────────
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'uuid'       => ['type' => 'VARCHAR', 'constraint' => 36],
            'quote_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'kind'       => ['type' => 'ENUM', 'constraint' => ['photo', 'video_frame', 'plan_pdf', 'plan_page'], 'default' => 'photo'],
            'path'       => ['type' => 'VARCHAR', 'constraint' => 255],
            'meta'       => ['type' => 'TEXT', 'null' => true],
            'sort_order' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('uuid');
        $this->forge->addKey(['quote_id', 'kind']);
        $this->forge->createTable('quote_attachments', true);
    }

    public function down()
    {
        $this->forge->dropTable('quote_attachments', true);
        $this->forge->dropTable('quote_items', true);
        $this->forge->dropTable('quote_drawing_versions', true);
        $this->forge->dropTable('quote_drawings', true);
        $this->forge->dropTable('quotes', true);
    }
}
