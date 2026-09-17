<?php

namespace App\Models;

use CodeIgniter\Model;

class StandardModel extends Model
{
    protected $table         = 'standards';
    protected $primaryKey    = 'id';

    protected $allowedFields = [
        'uuid',
        'name',
        'description',
        'standard_image',
        'category_uuid',
        'is_active',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = false;

    protected $useSoftDeletes = false;

    /**
     * קבלת תקן לפי UUID
     */
    public function getByUuid(string $uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }

    /**
     * קבלת תקנים פעילים בלבד
     */
    public function getActiveStandards()
    {
        return $this->where('is_active', '1')
            ->orderBy('created_at', 'DESC')
            ->findAll();
    }
}
