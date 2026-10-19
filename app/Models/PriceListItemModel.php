<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Materials and their prices inside a price list (screen 3.6, sections B/C/E).
 */
class PriceListItemModel extends Model
{
    protected $table      = 'price_list_items';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    /** Patterns the 3D room view can draw a finish with (vue/src/utils/finishes.js). */
    public const FINISH_TEXTURES = ['paint', 'plaster', 'wood', 'tile', 'marble', 'stone', 'concrete', 'brick', 'carpet', 'metal', 'glass'];

    protected $allowedFields = [
        'uuid',
        'price_list_id',
        'element_type',
        'name_en',
        'name_he',
        'description',
        'sku',
        'unit',
        'material_price',
        'labor_price',
        'equipment_price',
        'waste_pct',
        'margin_pct',
        'min_price',
        'calc_basis',
        'finish_color',
        'finish_texture',
        'is_active',
        'sort_order',
        'source_item_id',
        'price_updated_at',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField   = 'deleted_at';

    public function forList(int $priceListId, bool $activeOnly = false): array
    {
        $q = $this->where('price_list_id', $priceListId);
        if ($activeOnly) {
            $q->where('is_active', 1);
        }
        return $q->orderBy('element_type', 'ASC')->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll();
    }

    /**
     * Items keyed by id (string keys, the shape QuoteCalculator::validate expects).
     */
    public function mapForList(int $priceListId): array
    {
        $map = [];
        foreach ($this->forList($priceListId) as $row) {
            $map[(string) $row['id']] = $row;
        }
        return $map;
    }
}
