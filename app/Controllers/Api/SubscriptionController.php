<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Services\SubscriptionService;
use App\Services\PdfQuotaService;
use App\Models\UsersModel;

/**
 * SubscriptionController
 * 
 * Handles subscription-related API endpoints (organization-based)
 */
class SubscriptionController extends BaseApiController
{
    protected SubscriptionService $subscriptionService;
    protected PdfQuotaService $pdfQuotaService;
    protected UsersModel $userModel;

    public function __construct()
    {
        $this->subscriptionService = new SubscriptionService();
        $this->pdfQuotaService = new PdfQuotaService();
        $this->userModel = new UsersModel();
    }

    /**
     * Get all available subscription plans
     * GET /api/subscription/plans
     */
    public function getPlans()
    {
        try {
            $plans = $this->subscriptionService->getAvailablePlans();

            return $this->respondSuccess([
                'plans' => $plans
            ], 'Success');
        } catch (\Exception $e) {
            log_message('error', 'Error fetching subscription plans: ' . $e->getMessage());
            return $this->respondError('Error fetching subscription plans', 500);
        }
    }

    /**
     * Get current organization's subscription details
     * GET /api/subscription/current
     */
    public function getCurrentSubscription()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }
            if (!$this->userHasPermission($userData, Permissions::VIEW_SUBSCRIPTION)) {
                return $this->respondForbidden();
            }

            // Get organization_id from user
            $user = $this->userModel->find($userData->user_id);
            if (!$user || empty($user['organization_id'])) {
                return $this->respondError('User or organization not found', 404);
            }
            $organizationId = $user['organization_id'];

            $subscription = $this->subscriptionService->getOrganizationSubscription($organizationId);
            $plan = $this->subscriptionService->getOrganizationPlan($organizationId);
            $pdfUsage = $this->pdfQuotaService->getOrganizationPdfUsage($organizationId);

            return $this->respondSuccess([
                'subscription' => $subscription,
                'plan' => $plan,
                'pdf_usage' => $pdfUsage
            ], 'Success');
        } catch (\Exception $e) {
            log_message('error', 'Error fetching subscription: ' . $e->getMessage());
            return $this->respondError('Error fetching subscription', 500);
        }
    }

    /**
     * Check if organization can generate PDF (quota check)
     * GET /api/subscription/can-generate-pdf
     */
    public function canGeneratePdf()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }

            // Get organization_id from user
            $user = $this->userModel->find($userData->user_id);
            if (!$user || empty($user['organization_id'])) {
                return $this->respondError('User or organization not found', 404);
            }
            $organizationId = $user['organization_id'];

            $result = $this->pdfQuotaService->canOrganizationGeneratePdf($organizationId);

            return $this->respondSuccess($result, 'Success');
        } catch (\Exception $e) {
            log_message('error', 'Error checking PDF quota: ' . $e->getMessage());
            return $this->respondError('Error checking PDF quota', 500);
        }
    }
}
