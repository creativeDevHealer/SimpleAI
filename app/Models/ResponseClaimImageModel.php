<?php

namespace App\Models;

use CodeIgniter\Model;

class ResponseClaimImageModel extends Model
{
    protected $table      = 'response_claim_images';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'claim_id',
        'claim_uuid',
        'image_path',
        'original_path',
        'is_edited',
        'caption',
        'display_order',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField  = 'deleted_at';

    protected $returnType = 'array';

    /**
     * קבלת כל התמונות של טענה
     */
    public function getByClaim(int $claimId)
    {
        return $this->where('claim_id', $claimId)
            ->orderBy('display_order', 'ASC')
            ->findAll();
    }

    /**
     * קבלת תמונה לפי UUID
     */
    public function getByUuid(string $uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }
}
