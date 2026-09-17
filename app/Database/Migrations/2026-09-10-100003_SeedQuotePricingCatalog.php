<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Seeds the drawing elements listed in simpleai.pdf (screen 3.1.1) and a
 * starter system price list so quotes work before the admin configures pricing.
 *
 * The prices are SAMPLE values for a US contractor list; the admin is expected
 * to replace them from Admin → Quote pricing.
 */
class SeedQuotePricingCatalog extends Migration
{
    public function up()
    {
        $db  = $this->db;
        $now = date('Y-m-d H:i:s');

        // ── Section A: drawing elements (metres) ────────────────────────────
        $types = [
            ['wall',       'Wall',            'קיר',          'line',    1, 2.438, null,  'mdi-wall',                 '#6b7280'],
            ['window',     'Window',          'חלון',         'opening', 1, 1.219, 0.914, 'mdi-window-closed-variant', '#0ea5e9'],
            ['door',       'Door',            'דלת',          'opening', 1, 2.032, 0.914, 'mdi-door',                 '#a16207'],
            ['opening',    'Opening',         'פתח',          'opening', 1, 2.032, 0.914, 'mdi-door-open',            '#78716c'],
            ['floor',      'Floor',           'רצפה',         'polygon', 1, null,  null,  'mdi-floor-plan',           '#84cc16'],
            ['ceiling',    'Ceiling',         'תקרה',         'polygon', 1, null,  null,  'mdi-arrow-collapse-up',    '#a3a3a3'],
            ['roof',       'Roof',            'גג',           'polygon', 1, null,  null,  'mdi-home-roof',            '#dc2626'],
            ['room',       'Room',            'חדר',          'polygon', 0, 2.438, null,  'mdi-vector-square',        '#16a34a'],
            ['electrical', 'Electrical point', "נק' חשמל",    'point',   1, null,  null,  'mdi-power-socket-us',      '#f59e0b'],
            ['drying',     'Drying area',     'ייבוש',        'polygon', 1, null,  null,  'mdi-water-off-outline',    '#2563eb'],
        ];

        foreach ($types as $i => [$code, $en, $he, $geometry, $priced, $height, $width, $icon, $color]) {
            if ($db->table('quote_element_types')->where('code', $code)->countAllResults() > 0) {
                continue;
            }
            $db->table('quote_element_types')->insert([
                'code'           => $code,
                'name_en'        => $en,
                'name_he'        => $he,
                'geometry'       => $geometry,
                'is_priced'      => $priced,
                'default_height' => $height,
                'default_width'  => $width,
                'icon'           => $icon,
                'color'          => $color,
                'sort_order'     => $i,
                'is_active'      => 1,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        }

        // ── Starter system price list ───────────────────────────────────────
        $existing = $db->table('price_lists')->where('scope', 'system')->where('deleted_at', null)->countAllResults();
        if ($existing > 0) {
            return;
        }

        $db->table('price_lists')->insert([
            'uuid'          => $this->uuid(),
            'scope'         => 'system',
            'name'          => 'Contractors Price List 2026',
            'list_type'     => 'contractor',
            'currency'      => 'USD',
            'tax_label'     => 'Sales tax',
            'tax_rate'      => 0,
            'unit_system'   => 'imperial',
            'rules'         => json_encode([
                'deduct_openings'  => true,
                'apply_waste'      => true,
                'qty_decimals'     => 2,
                'round_qty_up'     => false,
                'money_decimals'   => 2,
                'stale_after_days' => 180,
            ]),
            'hidden_element_types' => json_encode([]),
            'default_terms' => "This quote is valid for 30 days from the date above.\n"
                . "50% deposit is due on acceptance; the balance is due on completion.\n"
                . "Any work not listed above will be quoted separately.",
            'is_default'    => 1,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);
        $listId = (int) $db->insertID();

        // [element, EN name, HE name, unit, material, labor, equipment, waste %, margin %, min, basis]
        $items = [
            ['wall', 'Drywall 1/2" regular',            'גבס רגיל 12.5 מ"מ',          'SF',  0.65, 1.10,  0,    10, 20, 0,   'auto'],
            ['wall', 'Drywall 1/2" moisture resistant', 'גבס ירוק עמיד מים',          'SF',  0.85, 1.20,  0,    10, 20, 0,   'auto'],
            ['wall', 'Concrete block wall',             'קיר בלוקים',                 'SF',  3.50, 5.00,  0,    5,  20, 0,   'auto'],
            ['wall', 'Plaster finish',                  'טיח',                        'SF',  1.00, 2.20,  0,    5,  20, 0,   'auto'],
            ['wall', 'Interior paint, 2 coats',         'צבע פנים, 2 שכבות',          'SF',  0.35, 0.95,  0,    0,  20, 0,   'auto'],
            ['wall', 'Baseboard',                       'פנל',                        'LF',  1.20, 1.80,  0,    10, 20, 0,   'length'],
            ['floor', 'Luxury vinyl plank (LVP)',       'פרקט ויניל',                 'SF',  2.50, 2.00,  0,    10, 20, 0,   'auto'],
            ['floor', 'Ceramic tile 12x12',             'ריצוף קרמיקה 30x30',         'SF',  3.00, 5.00,  0,    12, 20, 0,   'auto'],
            ['floor', 'Carpet',                         'שטיח מקיר לקיר',             'SY',  25.0, 8.00,  0,    8,  20, 0,   'auto'],
            ['floor', 'Plywood subfloor 3/4"',          'תת-רצפה דיקט',               'SF',  1.60, 1.40,  0,    8,  20, 0,   'auto'],
            ['ceiling', 'Drywall ceiling 1/2"',         'תקרת גבס',                   'SF',  0.70, 1.40,  0,    10, 20, 0,   'auto'],
            ['ceiling', 'Ceiling paint',                'צבע תקרה',                   'SF',  0.30, 0.90,  0,    0,  20, 0,   'auto'],
            ['roof', 'Asphalt shingles',                'רעפי אספלט',                 'SF',  1.50, 2.50,  0,    10, 20, 0,   'auto'],
            ['door', 'Interior door, prehung',          'דלת פנים כולל משקוף',        'EA',  180,  150,   0,    0,  20, 0,   'auto'],
            ['door', 'Exterior door, prehung',          'דלת חוץ כולל משקוף',         'EA',  450,  300,   0,    0,  20, 0,   'auto'],
            ['window', 'Vinyl window, standard',        'חלון ויניל סטנדרטי',         'EA',  350,  200,   0,    0,  20, 0,   'auto'],
            ['opening', 'Opening framing',              'מסגרת לפתח',                 'EA',  60,   120,   0,    0,  20, 0,   'auto'],
            ['electrical', 'Outlet / switch',           'שקע / מתג',                  'EA',  8,    65,    0,    0,  20, 0,   'auto'],
            ['drying', 'Water extraction',              'שאיבת מים',                  'SF',  0,    0.55,  0.10, 0,  20, 150, 'auto'],
            ['drying', 'Air mover, per day',            'מפוח ייבוש ליום',            'DAY', 0,    0,     35,   0,  20, 0,   'count'],
        ];

        foreach ($items as $i => [$type, $en, $he, $unit, $material, $labor, $equipment, $waste, $margin, $min, $basis]) {
            $db->table('price_list_items')->insert([
                'uuid'             => $this->uuid(),
                'price_list_id'    => $listId,
                'element_type'     => $type,
                'name_en'          => $en,
                'name_he'          => $he,
                'description'      => null,
                'unit'             => $unit,
                'material_price'   => $material,
                'labor_price'      => $labor,
                'equipment_price'  => $equipment,
                'waste_pct'        => $waste,
                'margin_pct'       => $margin,
                'min_price'        => $min,
                'calc_basis'       => $basis,
                'is_active'        => 1,
                'sort_order'       => $i,
                'price_updated_at' => $now,
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
        }
    }

    public function down()
    {
        $this->db->table('price_list_items')->truncate();
        $this->db->table('price_lists')->where('scope', 'system')->delete();
        $this->db->table('quote_element_types')->truncate();
    }

    private function uuid(): string
    {
        return \Ramsey\Uuid\Uuid::uuid4()->toString();
    }
}
