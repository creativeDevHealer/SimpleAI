<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * SubscriptionPlanModel
 * 
 * Manages subscription plans (free, basic, premium, enterprise)
 */
class SubscriptionPlanModel extends Model
{
    protected $table            = 'subscription_plans';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;

    protected $allowedFields = [
        'uuid',
        'name',
        'name_en',
        'slug',
        'monthly_pdf_limit',
        'max_employees',
        'has_organization',
        'price_monthly',
        'price_yearly',
        'features',
        'is_active',
        'sort_order'
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    /**
     * Get plan by slug
     */
    public function getBySlug(string $slug): ?array
    {
        return $this->where('slug', $slug)
            ->where('is_active', 1)
            ->first();
    }

    /**
     * Get all active plans ordered by sort_order
     */
    public function getActivePlans(): array
    {
        return $this->where('is_active', 1)
            ->orderBy('sort_order', 'ASC')
            ->findAll();
    }

    /**
     * Get free plan (default)
     */
    public function getFreePlan(): ?array
    {
        return $this->getBySlug('free');
    }

    /**
     * Decode features JSON
     */
    public function decodeFeatures(array $plan): array
    {
        if (!empty($plan['features'])) {
            $plan['features'] = json_decode($plan['features'], true) ?? [];
        } else {
            $plan['features'] = [];
        }
        return $plan;
    }
}
