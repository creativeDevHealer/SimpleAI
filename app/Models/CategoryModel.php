<?php

namespace App\Models;

use CodeIgniter\Model;

class CategoryModel extends Model
{
    protected $table      = 'categories';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'name',
        'icon',
        'color',
        'is_active',
        'created_at',
        'updated_at',
        'deleted_at'
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField  = 'deleted_at';

    protected $returnType = 'array';

    /**
     * קבלת כל הקטגוריות הפעילות
     */
    public function getActiveCategories()
    {
        return $this->where('is_active', 1)
            ->findAll();
    }

    /**
     * קבלת קטגוריה לפי UUID
     */
    public function getByUuid($uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }
}
