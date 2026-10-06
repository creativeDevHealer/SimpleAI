<?php

namespace App\Services;

use App\Models\SubscriptionModel;
use App\Models\SubscriptionPlanModel;
use App\Models\OrganizationModel;
use App\Models\UsersModel;

/**
 * SubscriptionService
 * 
 * Manages organization subscriptions and plan assignments
 */
class SubscriptionService
{
    protected SubscriptionModel $subscriptionModel;
    protected SubscriptionPlanModel $planModel;
    protected OrganizationModel $organizationModel;
    protected UsersModel $usersModel;

    public function __construct()
    {
        $this->subscriptionModel = new SubscriptionModel();
        $this->planModel = new SubscriptionPlanModel();
        $this->organizationModel = new OrganizationModel();
        $this->usersModel = new UsersModel();
    }

    /**
     * Get organization's current subscription with plan details
     * Returns subscription based on date range (started_at/expires_at), not just status
     * Returns null if no active subscription (trial mode)
     */
    public function getOrganizationSubscription(int $organizationId): ?array
    {
        $subscription = $this->subscriptionModel->getActiveWithPlan($organizationId);

        // No auto-creation - if no subscription, it's trial mode
        return $subscription;
    }

    /**
     * Get organization's current plan
     */
    public function getOrganizationPlan(int $organizationId): ?array
    {
        if ($this->organizationHasFreeAccess($organizationId)) {
            $expertPlan = $this->planModel->getBySlug('expert');
            if (!$expertPlan) {
                log_message('error', 'Expert plan not found for free organization access');
                return null;
            }

            return $this->normalizePlan($expertPlan);
        }

        $subscription = $this->getOrganizationSubscription($organizationId);

        if (!$subscription) {
            return null;
        }

        return $this->normalizePlan($subscription);
    }

    public function organizationHasFreeAccess(int $organizationId): bool
    {
        $organization = $this->organizationModel->find($organizationId);
        $ownerId = (int) ($organization['owner_id'] ?? 0);
        if ($ownerId <= 0) {
            return false;
        }

        $owner = $this->usersModel->find($ownerId);
        return $owner && (int) ($owner['is_free'] ?? 0) === 1;
    }

    private function normalizePlan(array $plan): array
    {
        // getActiveWithPlan() aliases the plan columns as plan_*, so each field
        // is read from the alias first and from a plain plan row second.
        $pick = static function (string $field, $fallback) use ($plan) {
            $value = $plan['plan_' . $field] ?? $plan[$field] ?? null;

            return ($value === null || $value === '') ? $fallback : $value;
        };

        return [
            'id'                => $plan['plan_id'] ?? $plan['id'],
            'name'              => $plan['plan_name'] ?? $plan['name'],
            'slug'              => $plan['plan_slug'] ?? $plan['slug'],
            'monthly_pdf_limit' => (int) $plan['monthly_pdf_limit'],
            'max_employees'     => (int) ($plan['max_employees'] ?? 0),
            'has_organization'  => (int) ($plan['has_organization'] ?? 0),
            'features'          => json_decode($plan['features'] ?? '[]', true),

            // AI pricing model. Read-only here: nothing in this service meters
            // AI usage or enforces these figures yet.
            'currency'                   => (string) $pick('currency', 'ILS'),
            'included_users'             => (int) $pick('included_users', 1),
            'user_overage_price_monthly' => (float) $pick('user_overage_price_monthly', 0),
            'ai_projects_included'       => (int) $pick('ai_projects_included', 0),
            'ai_projects_shared'         => (int) $pick('ai_projects_shared', 0),
            'ai_quota_cumulative'        => (int) $pick('ai_quota_cumulative', 0),
            'ai_overage_price'           => (float) $pick('ai_overage_price', 0),
            'ai_max_area_sqm'            => $pick('ai_max_area_sqm', null) === null ? null : (int) $pick('ai_max_area_sqm', 0),
            'ai_max_plan_pages'          => $pick('ai_max_plan_pages', null) === null ? null : (int) $pick('ai_max_plan_pages', 0),
            'ai_processing_passes'       => (int) $pick('ai_processing_passes', 1),
            'trial_days'                 => (int) $pick('trial_days', 0),
            'trial_grace_days'           => (int) $pick('trial_grace_days', 0),
            'is_trial'                   => (int) $pick('is_trial', 0),
            'capabilities'               => $this->decodeJsonColumn($pick('capabilities', null)),
        ];
    }

    /**
     * Decode a JSON column that may arrive as a string, as an already-decoded
     * array, or not at all.
     */
    private function decodeJsonColumn($value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (!is_string($value) || $value === '') {
            return [];
        }

        return json_decode($value, true) ?? [];
    }

    /**
     * Create free subscription for organization
     * NOTE: This method is deprecated - we no longer use free plans.
     * Organizations without subscriptions are in trial mode.
     */
    public function createFreeSubscription(int $organizationId): bool
    {
        // Deprecated - do nothing, return true
        log_message('info', 'createFreeSubscription called but is deprecated (trial mode used instead)');
        return true;
    }

    /**
     * Upgrade organization to a new plan
     */
    public function upgradePlan(int $organizationId, string $planSlug, string $billingCycle = 'monthly', ?string $paymentProvider = null, ?string $paymentReference = null, ?int $couponId = null, ?float $amount = null, ?float $originalAmount = null): bool
    {
        $newPlan = $this->planModel->getBySlug($planSlug);

        if (!$newPlan) {
            log_message('error', "Plan not found: {$planSlug}");
            return false;
        }

        // Complete (not cancel) the current subscription period before creating the new one
        $currentSub = $this->subscriptionModel->getActiveByOrganizationId($organizationId);
        if ($currentSub) {
            $this->subscriptionModel->completeSubscription($currentSub['id']);
        }

        // Calculate expiry based on billing cycle
        $expiresAt = null;
        if ($billingCycle === 'monthly') {
            $expiresAt = date('Y-m-d H:i:s', strtotime('+1 month'));
        } elseif ($billingCycle === 'yearly') {
            $expiresAt = date('Y-m-d H:i:s', strtotime('+1 year'));
        }
        // lifetime = null (never expires)

        // Create new subscription
        $data = [
            'uuid'              => $this->generateUuid(),
            'organization_id'   => $organizationId,
            'plan_id'           => $newPlan['id'],
            'coupon_id'         => $couponId,
            'amount'            => $amount,
            'original_amount'   => $originalAmount,
            'status'            => 'active',
            'billing_cycle'     => $billingCycle,
            'started_at'        => date('Y-m-d H:i:s'),
            'expires_at'        => $expiresAt,
            'payment_provider'  => $paymentProvider,
            'payment_reference' => $paymentReference
        ];

        return $this->subscriptionModel->insert($data) !== false;
    }

    /**
     * Cancel organization's subscription (downgrade to trial mode)
     */
    public function cancelSubscription(int $organizationId): bool
    {
        $currentSub = $this->subscriptionModel->getActiveByOrganizationId($organizationId);

        if (!$currentSub) {
            return false;
        }

        // Cancel current - organization will be in trial mode (no active subscription)
        return $this->subscriptionModel->cancelSubscription($currentSub['id']);
    }

    /**
     * Get the plans that are offered on the subscriptions screen.
     *
     * Only `is_listed` plans: the legacy free/expert rows are still active (and
     * still resolved by getBySlug) but are not part of the current price list.
     * Every figure the page shows comes from the row, never from the client.
     */
    public function getAvailablePlans(): array
    {
        $plans = $this->planModel->getListedPlans();

        return array_map(function ($plan) {
            return $this->planModel->decodePlan($plan);
        }, $plans);
    }

    /**
     * Check if subscription is expired
     * Uses date-based lookup (getActiveByOrganizationId now checks date range)
     */
    public function isSubscriptionExpired(int $organizationId): bool
    {
        if ($this->organizationHasFreeAccess($organizationId)) {
            return false;
        }

        $subscription = $this->subscriptionModel->getActiveByOrganizationId($organizationId);

        if (!$subscription) {
            return true;
        }

        // No expiry date = never expires
        if (empty($subscription['expires_at'])) {
            return false;
        }

        return strtotime($subscription['expires_at']) < time();
    }

    /**
     * Generate UUID v4
     */
    protected function generateUuid(): string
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
