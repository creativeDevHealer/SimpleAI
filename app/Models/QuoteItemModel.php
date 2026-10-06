<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Bill-of-quantities rows of a quote (screen 3.2).
 */
class QuoteItemModel extends Model
{
    protected $table      = 'quote_items';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'quote_id',
        'source',
        'element_uid',
        'element_type',
        'element_label',
        'room_label',
        'price_list_item_id',
        'name',
        'description',
        'client_note',
        'unit',
        'geo_qty',
        'calc_breakdown',
        'qty_override',
        'override_meta',
        'override_conflict',
        'material_price',
        'labor_price',
        'equipment_price',
        'waste_pct',
        'margin_pct',
        'unit_price',
        'price_source',
        'price_list_updated_at',
        'discount_pct',
        'min_price',
        'include_in_quote',
        'qty_final',
        'line_total',
        'min_applied',
        'edited_fields',
        // How many identical drawing elements this one line stands for, and which.
        'merged_count',
        'merged_element_uids',
        'sort_order',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField   = 'deleted_at';

    public function forQuote(int $quoteId): array
    {
        return $this->where('quote_id', $quoteId)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }
}
