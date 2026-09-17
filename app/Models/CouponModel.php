<?php

namespace App\Models;

use CodeIgniter\Model;

class CouponModel extends Model
{
    protected $table            = 'coupons';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;

    protected $allowedFields = [
        'uuid',
        'code',
        'name',
        'discount_percent',
        'expires_at',
        'is_active',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    /**
     * Find an active, non-expired coupon by code (case-insensitive)
     */
    public function getByCode(string $code): ?array
    {
        $now = date('Y-m-d H:i:s');

        return $this->where('UPPER(code)', strtoupper(trim($code)))
            ->where('is_active', 1)
            ->groupStart()
            ->where('expires_at IS NULL')
            ->orWhere('expires_at >', $now)
            ->groupEnd()
            ->first();
    }

    /**
     * Check if a coupon code is valid (active, not expired, not deleted)
     */
    public function isValid(string $code): bool
    {
        return $this->getByCode($code) !== null;
    }

    /**
     * Get all active coupons (admin listing)
     */
    public function getActiveCoupons(): array
    {
        return $this->where('is_active', 1)
            ->orderBy('created_at', 'DESC')
            ->findAll();
    }

    /**
     * Get all coupons including soft-deleted (admin listing)
     */
    public function getAllWithDeleted(): array
    {
        return $this->withDeleted()
            ->orderBy('created_at', 'DESC')
            ->findAll();
    }

    /**
     * Get all coupons with usage count (admin listing)
     */
    public function getAllWithUsageCount(): array
    {
        return $this->withDeleted()
            ->select('coupons.*, COUNT(subscriptions.id) as usage_count')
            ->join('subscriptions', 'subscriptions.coupon_id = coupons.id', 'left')
            ->groupBy('coupons.id')
            ->orderBy('coupons.created_at', 'DESC')
            ->findAll();
    }
}
