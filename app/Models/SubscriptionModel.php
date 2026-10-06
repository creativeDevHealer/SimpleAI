<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * SubscriptionModel
 * 
 * Manages organization subscriptions
 */
class SubscriptionModel extends Model
{
    protected $table            = 'subscriptions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;

    protected $allowedFields = [
        'uuid',
        'organization_id',
        'plan_id',
        'coupon_id',
        'amount',
        'original_amount',
        'status',
        'billing_cycle',
        'started_at',
        'expires_at',
        'cancelled_at',
        'payment_provider',
        'payment_reference'
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    /**
     * Get organization's current subscription (by date range, not status)
     * Returns subscription that is currently relevant, regardless of payment status
     */
    public function getActiveByOrganizationId(int $organizationId): ?array
    {
        $now = date('Y-m-d H:i:s');

        return $this->where('organization_id', $organizationId)
            ->where('started_at <=', $now)
            ->groupStart()
            ->where('expires_at IS NULL')
            ->orWhere('expires_at >', $now)
            ->groupEnd()
            ->whereNotIn('status', ['cancelled', 'expired', 'completed'])
            ->orderBy('started_at', 'DESC')
            ->first();
    }

    /**
     * Get organization's current subscription with plan details (by date range)
     * Returns subscription that is currently relevant, regardless of payment status
     */
    public function getActiveWithPlan(int $organizationId): ?array
    {
        $now = date('Y-m-d H:i:s');

        // The AI pricing columns are aliased plan_* so they can never be
        // shadowed by a same-named column on subscriptions; SubscriptionService
        // ::normalizePlan() reads the alias first.
        return $this->select('subscriptions.*, subscription_plans.name as plan_name,
                             subscription_plans.slug as plan_slug,
                             subscription_plans.monthly_pdf_limit,
                             subscription_plans.max_employees,
                             subscription_plans.has_organization,
                             subscription_plans.features,
                             subscription_plans.currency as plan_currency,
                             subscription_plans.included_users as plan_included_users,
                             subscription_plans.user_overage_price_monthly as plan_user_overage_price_monthly,
                             subscription_plans.ai_projects_included as plan_ai_projects_included,
                             subscription_plans.ai_projects_shared as plan_ai_projects_shared,
                             subscription_plans.ai_quota_cumulative as plan_ai_quota_cumulative,
                             subscription_plans.ai_overage_price as plan_ai_overage_price,
                             subscription_plans.ai_max_area_sqm as plan_ai_max_area_sqm,
                             subscription_plans.ai_max_plan_pages as plan_ai_max_plan_pages,
                             subscription_plans.ai_processing_passes as plan_ai_processing_passes,
                             subscription_plans.trial_days as plan_trial_days,
                             subscription_plans.trial_grace_days as plan_trial_grace_days,
                             subscription_plans.is_trial as plan_is_trial,
                             subscription_plans.capabilities as plan_capabilities')
            ->join('subscription_plans', 'subscription_plans.id = subscriptions.plan_id')
            ->where('subscriptions.organization_id', $organizationId)
            ->where('subscriptions.started_at <=', $now)
            ->groupStart()
            ->where('subscriptions.expires_at IS NULL')
            ->orWhere('subscriptions.expires_at >', $now)
            ->groupEnd()
            ->whereNotIn('subscriptions.status', ['cancelled', 'expired', 'completed'])
            ->orderBy('subscriptions.started_at', 'DESC')
            ->first();
    }

    /**
     * Check if organization has active subscription
     */
    public function hasActiveSubscription(int $organizationId): bool
    {
        return $this->getActiveByOrganizationId($organizationId) !== null;
    }

    /**
     * Create default free subscription for new organization
     */
    public function createFreeSubscription(int $organizationId): int|bool
    {
        $planModel = new SubscriptionPlanModel();
        $freePlan = $planModel->getFreePlan();

        if (!$freePlan) {
            log_message('error', 'Free plan not found in database');
            return false;
        }

        $data = [
            'uuid'            => $this->generateUuid(),
            'organization_id' => $organizationId,
            'plan_id'         => $freePlan['id'],
            'status'          => 'active',
            'billing_cycle'   => 'monthly',
            'started_at'      => date('Y-m-d H:i:s'),
            'expires_at'      => null // Free plan never expires
        ];

        return $this->insert($data);
    }

    /**
     * Cancel subscription
     */
    public function cancelSubscription(int $subscriptionId): bool
    {
        return $this->update($subscriptionId, [
            'status'       => 'cancelled',
            'cancelled_at' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Mark subscription as completed (billing period ended, new row created for next period)
     */
    public function completeSubscription(int $subscriptionId): bool
    {
        return $this->update($subscriptionId, [
            'status' => 'completed'
        ]);
    }

    /**
     * Get full subscription history for an organization (all rows, newest first)
     */
    public function getHistoryByOrganizationId(int $organizationId, int $limit = 50): array
    {
        return $this->select(
            'subscriptions.*, subscription_plans.name as plan_name, subscription_plans.slug as plan_slug,
                 subscription_plans.price_monthly, subscription_plans.price_yearly'
        )
            ->join('subscription_plans', 'subscription_plans.id = subscriptions.plan_id', 'left')
            ->where('subscriptions.organization_id', $organizationId)
            ->orderBy('subscriptions.started_at', 'DESC')
            ->limit($limit)
            ->findAll();
    }

    /**
     * Generate UUID v4
     */
    public function generateUuid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff)
        );
    }
}
