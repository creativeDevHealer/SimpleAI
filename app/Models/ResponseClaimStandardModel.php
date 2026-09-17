<?php

namespace App\Models;

use CodeIgniter\Model;

class ResponseClaimStandardModel extends Model
{
    protected $table      = 'response_claim_standards';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'claim_id',
        'claim_uuid',
        'standard_uuid',
        'standard_image',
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
     * קבלת כל התקנים של טענה
     */
    public function getByClaim(int $claimId)
    {
        return $this->where('claim_id', $claimId)->findAll();
    }

    /**
     * קבלת תקן לפי UUID
     */
    public function getByUuid(string $uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }
}
