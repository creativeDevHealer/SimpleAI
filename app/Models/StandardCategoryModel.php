<?php

namespace App\Models;

use CodeIgniter\Model;

class StandardCategoryModel extends Model
{
    protected $table            = 'standard_categories';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $allowedFields    = [
        'uuid',
        'name'
    ];

    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = false;

    /**
     * קבלת קטגוריה לפי UUID
     */
    public function getByUuid(string $uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }
}
