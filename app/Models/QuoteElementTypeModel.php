<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Drawing elements available in the quote drawing palette (screen 3.1.1).
 */
class QuoteElementTypeModel extends Model
{
    protected $table      = 'quote_element_types';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'code',
        'name_en',
        'name_he',
        'geometry',
        'is_priced',
        'default_height',
        'default_width',
        'icon',
        'color',
        'sort_order',
        'is_active',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField   = 'deleted_at';

    /**
     * Active element types in palette order.
     */
    public function getActive(): array
    {
        return $this->where('is_active', 1)->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll();
    }

    /**
     * code => geometry for every element type (active or not), so existing
     * drawings keep measuring correctly after an element is deactivated.
     */
    public function geometryMap(): array
    {
        $map = [];
        foreach ($this->withDeleted()->findAll() as $row) {
            $map[$row['code']] = $row['geometry'];
        }
        return $map;
    }

    /**
     * Codes of elements that are never priced (e.g. room).
     */
    public function unpricedCodes(): array
    {
        $codes = [];
        foreach ($this->where('is_priced', 0)->findAll() as $row) {
            $codes[] = $row['code'];
        }
        return $codes;
    }
}
