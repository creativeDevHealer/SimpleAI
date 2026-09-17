<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Price-quote pricing catalog (simpleai.pdf, screen 3.6).
 *
 *   quote_element_types – section A: elements that appear in the drawing palette
 *   price_lists         – the admin's system price lists and each organization's own list
 *   price_list_items    – sections B/C/E: materials, their prices and calculation basis
 */
class CreateQuotePricingTables extends Migration
{
    public function up()
    {
        // ── Section A: drawing elements ─────────────────────────────────────
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code'           => ['type' => 'VARCHAR', 'constraint' => 40],
            'name_en'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'name_he'        => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            // line = wall, polygon = floor/ceiling/roof/area, opening = door/window, point = electrical point
            'geometry'       => ['type' => 'ENUM', 'constraint' => ['line', 'polygon', 'opening', 'point'], 'default' => 'polygon'],
            'is_priced'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'default_height' => ['type' => 'DECIMAL', 'constraint' => '8,3', 'null' => true],
            'default_width'  => ['type' => 'DECIMAL', 'constraint' => '8,3', 'null' => true],
            'icon'           => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'color'          => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'sort_order'     => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'is_active'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code');
        $this->forge->createTable('quote_element_types', true);

        // ── Price lists ─────────────────────────────────────────────────────
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'uuid'                 => ['type' => 'VARCHAR', 'constraint' => 36],
            // system = managed by the admin for every user; organization = an organization's own list
            'scope'                => ['type' => 'ENUM', 'constraint' => ['system', 'organization'], 'default' => 'organization'],
            'organization_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'name'                 => ['type' => 'VARCHAR', 'constraint' => 150],
            // standard | contractor | business | region | project | client (future list types)
            'list_type'            => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'standard'],
            'currency'             => ['type' => 'VARCHAR', 'constraint' => 3, 'default' => 'USD'],
            'tax_label'            => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'Sales tax'],
            'tax_rate'             => ['type' => 'DECIMAL', 'constraint' => '6,3', 'default' => 0],
            'unit_system'          => ['type' => 'ENUM', 'constraint' => ['imperial', 'metric'], 'default' => 'imperial'],
            'rules'                => ['type' => 'TEXT', 'null' => true],        // JSON calculation rules (section E)
            'hidden_element_types' => ['type' => 'TEXT', 'null' => true],        // JSON array of element codes
            'default_terms'        => ['type' => 'TEXT', 'null' => true],
            // system: the default list for everyone · organization: the list the organization works with
            'is_default'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'source_price_list_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('uuid');
        $this->forge->addKey(['scope', 'organization_id']);
        $this->forge->createTable('price_lists', true);

        // ── Materials and prices ────────────────────────────────────────────
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'uuid'             => ['type' => 'VARCHAR', 'constraint' => 36],
            'price_list_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'element_type'     => ['type' => 'VARCHAR', 'constraint' => 40],
            'name_en'          => ['type' => 'VARCHAR', 'constraint' => 190],
            'name_he'          => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'description'      => ['type' => 'TEXT', 'null' => true],
            'sku'              => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            // SF, SY, M2, LF, M, CF, CY, M3, EA, HR, DAY
            'unit'             => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'EA'],
            'material_price'   => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'labor_price'      => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'equipment_price'  => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'waste_pct'        => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 0],
            'margin_pct'       => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 0],
            'min_price'        => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            // auto | gross_area | net_area | length | perimeter | volume | count
            'calc_basis'       => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'auto'],
            'is_active'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'sort_order'       => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'source_item_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'price_updated_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('uuid');
        $this->forge->addKey(['price_list_id', 'element_type']);
        $this->forge->addKey('source_item_id');
        $this->forge->createTable('price_list_items', true);
    }

    public function down()
    {
        $this->forge->dropTable('price_list_items', true);
        $this->forge->dropTable('price_lists', true);
        $this->forge->dropTable('quote_element_types', true);
    }
}
