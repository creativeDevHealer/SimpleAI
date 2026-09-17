<?php

namespace App\Models;

use CodeIgniter\Model;

class ResponseClaimModel extends Model
{
    protected $table      = 'response_claims';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'response_report_id',
        'response_report_uuid',
        'type',
        'content_text',
        'content_image_path',
        'response_text',
        'location',
        'custom_standard',
        'display_order',
        'status',
        'has_cost',
        'price_per_unit',
        'quantity',
        'unit',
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
     * קבלת כל הטענות של דוח תגובה
     */
    public function getByReport(int $reportId)
    {
        return $this->where('response_report_id', $reportId)
            ->orderBy('display_order', 'ASC')
            ->findAll();
    }

    /**
     * קבלת טענה לפי UUID
     */
    public function getByUuid(string $uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }

    /**
     * קבלת טענה מלאה עם תמונות ותקנים
     */
    public function getFullClaim(int $claimId)
    {
        $claim = $this->find($claimId);
        if (!$claim) return null;

        $imageModel = new ResponseClaimImageModel();
        $claim['images'] = $imageModel->getByClaim($claimId);

        $standardModel = new ResponseClaimStandardModel();
        $claim['standards'] = $standardModel->getByClaim($claimId);

        return $claim;
    }
}
