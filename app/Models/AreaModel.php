<?php

namespace App\Models;

use CodeIgniter\Model;

class AreaModel extends Model
{
    protected $table      = 'areas';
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
     * קבלת כל האזורים הפעילים
     */
    public function getActiveAreas()
    {
        return $this->where('is_active', 1)
            ->findAll();
    }

    /**
     * קבלת אזור לפי UUID
     */
    public function getByUuid($uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }
}
