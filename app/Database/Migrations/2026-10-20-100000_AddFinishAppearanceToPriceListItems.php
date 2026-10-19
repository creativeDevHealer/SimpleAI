<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * How a material looks, for the quote's 3D room view.
 *
 * The 3D view dresses each wall, floor and ceiling in the material the quote
 * prices for it, so changing the finish there changes the price too. A price
 * list knows a material's name and cost but not its colour, so these two
 * columns hold that:
 *
 * - `finish_color`   – `#rrggbb`, the colour of the finished surface.
 * - `finish_texture` – the pattern drawn over it (wood, tile, marble, …); one
 *   of the codes the app knows, see vue/src/utils/finishes.js.
 *
 * Both are optional. NULL means "work it out from the name", which is what
 * every existing row does — nothing is back-filled, so no catalogue changes
 * until an administrator sets a colour.
 */
class AddFinishAppearanceToPriceListItems extends Migration
{
    private function columns(): array
    {
        return [
            'finish_color' => [
                'type'       => 'VARCHAR',
                'constraint' => 7,
                'null'       => true,
                'default'    => null,
                'after'      => 'calc_basis',
            ],
            'finish_texture' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
                'default'    => null,
                'after'      => 'finish_color',
            ],
        ];
    }

    public function up()
    {
        $toAdd = [];
        foreach ($this->columns() as $name => $definition) {
            if (! $this->db->fieldExists($name, 'price_list_items')) {
                $toAdd[$name] = $definition;
            }
        }
        if ($toAdd !== []) {
            $this->forge->addColumn('price_list_items', $toAdd);
        }
    }

    public function down()
    {
        foreach (array_keys($this->columns()) as $name) {
            if ($this->db->fieldExists($name, 'price_list_items')) {
                $this->forge->dropColumn('price_list_items', $name);
            }
        }
    }
}
