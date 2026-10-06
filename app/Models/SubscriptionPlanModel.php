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
        'sort_order',
        // AI pricing model (2026-10-08). Every one of these is editable from
        // the admin Plans screen, which is why none of them is hardcoded.
        'currency',
        'included_users',
        'user_overage_price_monthly',
        'ai_projects_included',
        'ai_projects_shared',
        'ai_quota_cumulative',
        'ai_overage_price',
        'ai_max_area_sqm',
        'ai_max_plan_pages',
        'ai_processing_passes',
        'trial_days',
        'trial_grace_days',
        'is_trial',
        'is_listed',
        'capabilities'
    ];

    /**
     * Columns of the AI pricing model, with the value to fall back on when a
     * row predates the migration that added them.
     */
    public const PRICING_DEFAULTS = [
        'currency'                   => 'ILS',
        'included_users'             => 1,
        'user_overage_price_monthly' => 0,
        'ai_projects_included'       => 0,
        'ai_projects_shared'         => 0,
        'ai_quota_cumulative'        => 0,
        'ai_overage_price'           => 0,
        'ai_max_area_sqm'            => null,
        'ai_max_plan_pages'          => null,
        'ai_processing_passes'       => 1,
        'trial_days'                 => 0,
        'trial_grace_days'           => 0,
        'is_trial'                   => 0,
        'is_listed'                  => 1,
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
     * Get the plans that are offered on the subscriptions screen.
     *
     * `is_listed` is what separates "a plan the app still looks up by slug"
     * from "a plan we are selling": the legacy free/expert rows stay active for
     * SubscriptionService but are not shown beside the current tiers.
     */
    public function getListedPlans(): array
    {
        return $this->where('is_active', 1)
            ->where('is_listed', 1)
            ->orderBy('sort_order', 'ASC')
            ->findAll();
    }

    /**
     * Get the trial tier, without hardcoding its slug.
     */
    public function getTrialPlan(): ?array
    {
        return $this->where('is_trial', 1)
            ->where('is_active', 1)
            ->orderBy('sort_order', 'ASC')
            ->first();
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

    /**
     * Decode the capabilities JSON into an array, always.
     */
    public function decodeCapabilities(array $plan): array
    {
        $raw = $plan['capabilities'] ?? null;

        if (is_array($raw)) {
            return $plan;
        }

        $plan['capabilities'] = empty($raw) ? [] : (json_decode($raw, true) ?? []);

        return $plan;
    }

    /**
     * Turn a raw row into the shape the API hands to the client: both JSON
     * columns decoded, and every pricing figure present and correctly typed
     * even on a row written before those columns existed.
     */
    public function decodePlan(array $plan): array
    {
        $plan = $this->decodeCapabilities($this->decodeFeatures($plan));

        $money = ['ai_overage_price', 'user_overage_price_monthly'];

        foreach (self::PRICING_DEFAULTS as $field => $fallback) {
            $value = $plan[$field] ?? null;

            if ($value === null || $value === '') {
                $plan[$field] = $fallback;
                continue;
            }

            if ($field === 'currency') {
                $plan[$field] = (string) $value;
            } elseif (in_array($field, $money, true)) {
                $plan[$field] = (float) $value;
            } else {
                $plan[$field] = (int) $value;
            }
        }

        $plan['price_monthly'] = (float) ($plan['price_monthly'] ?? 0);
        $plan['price_yearly']  = (float) ($plan['price_yearly'] ?? 0);

        return $plan;
    }
}
