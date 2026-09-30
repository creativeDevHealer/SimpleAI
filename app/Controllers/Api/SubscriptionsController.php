<?php

namespace App\Controllers\Api;

use CodeIgniter\API\ResponseTrait;
use App\Models\UsersModel;
use App\Models\SubscriptionModel;
use App\Models\PaymentTokenModel;
use App\Models\PaymentInvoiceModel;
use App\Models\SubscriptionPlanModel;
use App\Models\OrganizationModel;
use App\Libraries\Permissions;
use App\Services\PdfQuotaService;

/**
 * @property \CodeIgniter\HTTP\IncomingRequest $request
 */
class SubscriptionsController extends BaseApiController
{
    use ResponseTrait;

    protected $usersModel;
    protected $subscriptionModel;
    protected $paymentTokenModel;
    protected $paymentInvoiceModel;
    protected $pdfQuotaService;
    protected $organizationModel;

    public function __construct()
    {
        $this->usersModel = new UsersModel();
        $this->subscriptionModel = new SubscriptionModel();
        $this->paymentTokenModel = new PaymentTokenModel();
        $this->paymentInvoiceModel = new PaymentInvoiceModel();
        $this->pdfQuotaService = new PdfQuotaService();
        $this->organizationModel = new OrganizationModel();
    }

    /**
     * Get detailed subscription information with invoices and all related data
     * GET /api/subscriptions/details
     */
    public function details()
    {
        try {
            // Get authenticated user ID from JWT
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->fail('Unauthorized', 401);
            }
            if (!$this->userHasPermission($userData, Permissions::VIEW_SUBSCRIPTION)) {
                return $this->failForbidden('You do not have permission to view the subscription details');
            }
            $userId = $userData->user_id;

            // Get user data
            $user = $this->usersModel->find($userId);
            if (!$user) {
                return $this->fail('User not found', 404);
            }

            // Check if user has organization
            $organizationId = $user['organization_id'] ?? null;
            if (!$organizationId) {
                return $this->respond([
                    'status' => true,
                    'message' => 'No organization found',
                    'data' => [
                        'subscription' => null,
                        'invoices' => [],
                        'pdf_usage' => $this->getPdfUsage($userId)
                    ]
                ]);
            }

            // Try to get subscription record for this organization
            $subscription = null;
            try {
                $subscription = $this->subscriptionModel
                    ->select('subscriptions.*, payment_tokens.card_last4, payment_tokens.card_brand')
                    ->join('payment_tokens', 'payment_tokens.organization_id = subscriptions.organization_id AND payment_tokens.is_default = 1 AND payment_tokens.is_active = 1', 'left')
                    ->where('subscriptions.organization_id', $organizationId)
                    ->whereNotIn('subscriptions.status', ['cancelled', 'expired', 'completed'])
                    ->orderBy('subscriptions.started_at', 'DESC')
                    ->first();
            } catch (\Exception $e) {
                log_message('info', 'No subscription record found for organization ' . $organizationId . ': ' . $e->getMessage());
            }

            // If no subscription found, return null with PDF usage
            if (!$subscription) {
                return $this->respond([
                    'status' => true,
                    'message' => 'No subscription found',
                    'data' => [
                        'subscription' => null,
                        'invoices' => [],
                        'pdf_usage' => $this->getPdfUsage($userId)
                    ]
                ]);
            }

            // Get plan details
            $planModel = new SubscriptionPlanModel();
            $plan = $planModel->find($subscription['plan_id']);

            if (!$plan) {
                return $this->respond([
                    'status' => true,
                    'message' => 'Plan not found',
                    'data' => [
                        'subscription' => null,
                        'invoices' => [],
                        'pdf_usage' => $this->getPdfUsage($userId)
                    ]
                ]);
            }

            // Calculate billing dates
            $expiresAt = $subscription['expires_at'] ?? null;
            $nextBillingDate = $expiresAt ? date('Y-m-d', strtotime($expiresAt)) : null;

            // Build subscription details
            $subscriptionDetails = [
                'id' => $subscription['id'],
                'plan_id' => $plan['id'],
                'plan_name' => $plan['name'],
                'plan_slug' => $plan['slug'],
                'amount' => !empty($subscription['amount'])
                    ? (float)$subscription['amount']
                    : ($subscription['billing_cycle'] === 'yearly' ? ($plan['price_yearly'] ?? 0) : ($plan['price_monthly'] ?? 0)),
                'original_amount' => !empty($subscription['original_amount'])
                    ? (float)$subscription['original_amount']
                    : null,
                'currency' => 'ILS',
                'status' => $subscription['status'],
                'billing_cycle' => $subscription['billing_cycle'],
                'monthly_pdf_limit' => $plan['monthly_pdf_limit'] ?? 0,
                'is_unlimited' => ($plan['monthly_pdf_limit'] ?? 0) === 0,
                'created_at' => $subscription['created_at'],
                'started_at' => $subscription['started_at'],
                'expires_at' => $expiresAt,
                'next_billing_date' => $nextBillingDate,
                'cancelled_at' => $subscription['cancelled_at'] ?? null,
                'card_last4' => $subscription['card_last4'] ?? null,
                'card_brand' => $subscription['card_brand'] ?? null,
                'payment_provider' => $subscription['payment_provider'] ?? 'cardcom',
                'coupon_id' => $subscription['coupon_id'] ?? null,
                'coupon_name' => null,
                'coupon_code' => null,
                'discount_percent' => null,
            ];

            // If subscription has a coupon, fetch coupon details
            if (!empty($subscription['coupon_id'])) {
                $couponModel = new \App\Models\CouponModel();
                $coupon = $couponModel->withDeleted()->find($subscription['coupon_id']);
                if ($coupon) {
                    $subscriptionDetails['coupon_name'] = $coupon['name'];
                    $subscriptionDetails['coupon_code'] = $coupon['code'];
                    $subscriptionDetails['discount_percent'] = (float)$coupon['discount_percent'];
                }
            }

            // Get invoices
            $invoices = $this->isOrganizationOwner($userData)
                ? $this->paymentInvoiceModel->getUserInvoices($userId, 50)
                : [];
            $formattedInvoices = array_map(function ($invoice) {
                return [
                    'id' => $invoice['id'],
                    'amount' => $invoice['amount'],
                    'currency' => $invoice['currency'] ?? 'ILS',
                    'status' => $invoice['status'],
                    'transaction_id' => $invoice['transaction_id'] ?? null,
                    'invoice_number' => $invoice['invoice_number'] ?? null,
                    'invoice_url' => $invoice['invoice_url'] ?? null,
                    'description' => $invoice['description'] ?? null,
                    'created_at' => $invoice['created_at']
                ];
            }, $invoices);

            // Get PDF usage
            $pdfUsage = $this->getPdfUsage($userId);

            return $this->respond([
                'status' => true,
                'message' => 'Subscription details retrieved successfully',
                'data' => [
                    'subscription' => $subscriptionDetails,
                    'invoices' => $formattedInvoices,
                    'pdf_usage' => $pdfUsage
                ]
            ]);
        } catch (\Exception $e) {
            log_message('error', 'Error fetching subscription details: ' . $e->getMessage());
            return $this->fail('Failed to fetch subscription details: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Helper: Get PDF usage data
     */
    private function getPdfUsage($userId)
    {
        try {
            $user = $this->usersModel->find($userId);
            if (!$user || !$user['organization_id']) {
                return [
                    'monthly_count' => 0,
                    'total_count' => 0,
                    'monthly_limit' => 0,
                    'is_unlimited' => false,
                    'remaining' => 0,
                    'usage_percent' => 0,
                    'plan_name' => 'Trial',
                    'plan_slug' => 'trial'
                ];
            }

            // Use PdfQuotaService for consistent data source across all endpoints
            $usage = $this->pdfQuotaService->getOrganizationPdfUsage($user['organization_id']);

            return [
                'monthly_count' => $usage['monthly_count'],
                'total_count' => $usage['total_count'],
                'monthly_limit' => $usage['monthly_limit'],
                'is_unlimited' => $usage['is_unlimited'],
                'remaining' => $usage['remaining'],
                'usage_percent' => $usage['usage_percent'],
                'plan_name' => $usage['plan_name'],
                'plan_slug' => $usage['plan_slug']
            ];
        } catch (\Exception $e) {
            log_message('error', 'Error getting PDF usage: ' . $e->getMessage());
            return [
                'monthly_count' => 0,
                'total_count' => 0,
                'monthly_limit' => 0,
                'is_unlimited' => false,
                'remaining' => 0,
                'usage_percent' => 0,
                'plan_name' => 'Trial',
                'plan_slug' => 'trial'
            ];
        }
    }

    /**
     * Get invoices/payment history
     * GET /api/subscriptions/invoices
     */
    public function invoices()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->fail('Unauthorized', 401);
            }

            // Billing/invoices are an organization-owner concern only.
            if (!$this->isOrganizationOwner($userData)) {
                return $this->failForbidden('You do not have permission to view invoices');
            }
            $userId = $userData->user_id;

            // Get invoices from payment_invoice table
            $invoices = $this->paymentInvoiceModel->getUserInvoices($userId, 50);

            // Format invoices for response
            $formattedInvoices = array_map(function ($invoice) {
                return [
                    'id' => $invoice['id'],
                    'amount' => $invoice['amount'],
                    'currency' => $invoice['currency'] ?? 'ILS',
                    'status' => $invoice['status'], // completed, failed, pending, refunded
                    'transaction_id' => $invoice['transaction_id'] ?? null,
                    'invoice_number' => $invoice['invoice_number'] ?? null,
                    'invoice_url' => $invoice['invoice_url'] ?? null,
                    'description' => $invoice['description'] ?? null,
                    'created_at' => $invoice['created_at']
                ];
            }, $invoices);

            return $this->respond([
                'status' => true,
                'message' => 'Invoices retrieved successfully',
                'data' => $formattedInvoices
            ]);
        } catch (\Exception $e) {
            log_message('error', 'Error fetching invoices: ' . $e->getMessage());
            return $this->fail('Failed to fetch invoices: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Cancel subscription
     * POST /api/subscriptions/cancel
     */
    public function cancel()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->fail('Unauthorized', 401);
            }
            if (!$this->isOrganizationOwner($userData)) {
                return $this->failForbidden('Only the organization owner can cancel the subscription');
            }
            $userId = $userData->user_id;

            if (!$userId) {
                return $this->fail('Unauthorized', 401);
            }

            $json = $this->request->getBody();
            $data = json_decode($json, true) ?? [];
            $reason = $data['reason'] ?? '';

            // Get user data
            $user = $this->usersModel->find($userId);
            if (!$user) {
                return $this->fail('User not found', 404);
            }

            $organizationId = $user['organization_id'] ?? null;
            if (!$organizationId) {
                return $this->fail('No organization found', 404);
            }

            // Get active or non-renewing subscription
            $subscription = $this->subscriptionModel
                ->where('organization_id', $organizationId)
                ->whereIn('status', ['active', 'payment_failed'])
                ->first();

            if (!$subscription) {
                return $this->fail('No active subscription found', 404);
            }

            // Update subscription status to non_renewing
            // Subscription remains active until expires_at, then cron job will set to 'cancelled'
            $this->subscriptionModel->update($subscription['id'], [
                'status' => 'non_renewing',
                'cancelled_at' => date('Y-m-d H:i:s')
            ]);

            // Log cancellation
            log_message('info', "Organization {$organizationId} cancelled subscription {$subscription['id']}");

            return $this->respond([
                'status' => true,
                'message' => 'Subscription renewal cancelled successfully. Your subscription will remain active until the end of the billing period.',
                'data' => [
                    'expires_at' => $subscription['expires_at']
                ]
            ]);
        } catch (\Exception $e) {
            log_message('error', 'Error cancelling subscription: ' . $e->getMessage());
            return $this->fail('Failed to cancel subscription: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Renew subscription (reactivate)
     * POST /api/subscriptions/renew
     */
    public function renew()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->fail('Unauthorized', 401);
            }
            if (!$this->isOrganizationOwner($userData)) {
                return $this->failForbidden('Only the organization owner can renew the subscription');
            }
            $userId = $userData->user_id;

            // Get user's organization
            $user = $this->usersModel->find($userId);
            $organizationId = $user['organization_id'] ?? null;

            if (!$organizationId) {
                return $this->fail('No organization found', 404);
            }

            // Get non-renewing subscription
            $subscription = $this->subscriptionModel
                ->where('organization_id', $organizationId)
                ->where('status', 'non_renewing')
                ->first();

            if (!$subscription) {
                return $this->fail('No non-renewing subscription found', 404);
            }

            // Reactivate subscription (change status back to active)
            $this->subscriptionModel->update($subscription['id'], [
                'status' => 'active',
                'cancelled_at' => null
            ]);

            // Log renewal
            log_message('info', "Organization {$organizationId} renewed subscription {$subscription['id']}");

            return $this->respond([
                'status' => true,
                'message' => 'Subscription renewed successfully',
                'data' => []
            ]);
        } catch (\Exception $e) {
            log_message('error', 'Error renewing subscription: ' . $e->getMessage());
            return $this->fail('Failed to renew subscription: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Update payment method
     * POST /api/subscriptions/update-payment
     */
    public function updatePayment()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->fail('Unauthorized', 401);
            }
            if (!$this->isOrganizationOwner($userData)) {
                return $this->failForbidden('Only the organization owner can update the payment method');
            }
            $userId = $userData->user_id;

            $json = $this->request->getBody();
            $data = json_decode($json, true) ?? [];
            $expiryMonth = $data['expiryMonth'] ?? null;
            $expiryYear = $data['expiryYear'] ?? null;
            $idNumber = $data['idNumber'] ?? null;

            // Get user's organization
            $user = $this->usersModel->find($userId);
            if (!$user || !$user['organization_id']) {
                return $this->fail('User or organization not found', 404);
            }

            // Here you would integrate with CardCom to update the payment token
            // For now, we'll just update the expiry date in the payment_tokens table

            // Get the default payment token for this organization
            $token = $this->paymentTokenModel
                ->where('organization_id', $user['organization_id'])
                ->where('is_default', 1)
                ->where('is_active', 1)
                ->first();

            if (!$token) {
                return $this->fail('No payment method found', 404);
            }

            // Update token details (in real implementation, you'd call CardCom API)
            $updateData = [];
            if (!empty($expiryMonth) && !empty($expiryYear)) {
                $updateData['card_exp'] = $expiryMonth . '/' . $expiryYear;
            }

            if (!empty($updateData)) {
                $this->paymentTokenModel->update($token['id'], $updateData);
            }

            // If subscription has payment_failed status, update it to active
            $subscription = $this->subscriptionModel
                ->where('user_id', $userId)
                ->where('status', 'payment_failed')
                ->first();

            if ($subscription) {
                $this->subscriptionModel->update($subscription['id'], [
                    'status' => 'active'
                ]);
            }

            return $this->respond([
                'status' => true,
                'message' => 'Payment method updated successfully'
            ]);
        } catch (\Exception $e) {
            log_message('error', 'Error updating payment method: ' . $e->getMessage());
            return $this->fail('Failed to update payment method: ' . $e->getMessage(), 500);
        }
    }

    // =========================================================================
    // ADMIN-ONLY METHODS
    // =========================================================================

    /**
     * בדיקת הרשאות אדמין
     */
    private function checkAdminAccess()
    {
        $user = $this->checkToken();
        if (!$user) {
            return [false, $this->respondError('Unauthorized', 401)];
        }
        if (!$this->authorizeAdmin($user)) {
            return [false, $this->respondError('Admin access required', 403)];
        }
        return [true, $user];
    }

    /**
     * קבלת כל המנויים (Admin only)
     * GET /api/subscriptions
     * ?latest_per_org=1  — return only the latest subscription per organization
     */
    public function index()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        try {
            $planModel = new \App\Models\SubscriptionPlanModel();
            $subscriptions = $this->subscriptionModel
                ->select('subscriptions.*, organizations.name as organization_name, organizations.invoice_name')
                ->join('organizations', 'organizations.id = subscriptions.organization_id', 'left')
                ->orderBy('subscriptions.started_at', 'DESC')
                ->findAll();

            // Enrich with plan name
            $plans = [];
            foreach ($planModel->findAll() as $p) {
                $plans[$p['id']] = $p['name'];
            }
            foreach ($subscriptions as &$sub) {
                $sub['plan_name'] = $plans[$sub['plan_id']] ?? 'Unknown';
            }

            // Filter to one (latest) subscription per organization
            if ($this->request->getGet('latest_per_org')) {
                $seen = [];
                $filtered = [];
                foreach ($subscriptions as $sub) {
                    $orgId = $sub['organization_id'];
                    if (!isset($seen[$orgId])) {
                        $seen[$orgId] = true;
                        $filtered[] = $sub;
                    }
                }
                $subscriptions = $filtered;
            }

            return $this->respondSuccess($subscriptions);
        } catch (\Exception $e) {
            log_message('error', 'Failed to list subscriptions: ' . $e->getMessage());
            return $this->respondError('Failed to load subscriptions', 500);
        }
    }

    /**
     * קבלת כל המנויים של ארגון לפי מנוי מסוים (Admin only)
     * GET /api/subscriptions/:id/org-history
     */
    public function getOrgHistory($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $subscription = $this->subscriptionModel->withDeleted()->find($id);
        if (!$subscription) {
            return $this->respondError('Subscription not found', 404);
        }

        try {
            $history = $this->subscriptionModel
                ->withDeleted()
                ->select('subscriptions.*, subscription_plans.name as plan_name, subscription_plans.slug as plan_slug')
                ->join('subscription_plans', 'subscription_plans.id = subscriptions.plan_id', 'left')
                ->where('subscriptions.organization_id', (int)$subscription['organization_id'])
                ->orderBy('subscriptions.started_at', 'DESC')
                ->findAll();

            return $this->respondSuccess($history);
        } catch (\Exception $e) {
            log_message('error', 'Failed to get org history: ' . $e->getMessage());
            return $this->respondError('Failed to load the history', 500);
        }
    }

    /**
     * יצירת מנוי חדש (Admin only)
     * POST /api/subscriptions
     */
    public function create()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        try {
            $data = $this->request->getJSON(true) ?? $this->request->getPost();

            $required = ['organization_id', 'plan_id', 'status', 'billing_cycle'];
            foreach ($required as $field) {
                if (empty($data[$field])) {
                    return $this->respondError("Missing required field: {$field}", 400);
                }
            }

            $insertData = [
                'organization_id' => (int)$data['organization_id'],
                'plan_id'         => (int)$data['plan_id'],
                'status'          => $data['status'],
                'billing_cycle'   => $data['billing_cycle'],
                'started_at'      => $data['started_at'] ?? date('Y-m-d H:i:s'),
                'expires_at'      => $data['expires_at'] ?? null,
                'payment_provider' => $data['payment_provider'] ?? 'manual',
                'created_at'      => date('Y-m-d H:i:s'),
                'updated_at'      => date('Y-m-d H:i:s'),
            ];

            $this->subscriptionModel->insert($insertData);
            $newId = $this->subscriptionModel->getInsertID();
            $subscription = $this->subscriptionModel->find($newId);

            return $this->respondSuccess($subscription, 'Subscription created successfully', 201);
        } catch (\Exception $e) {
            log_message('error', 'Failed to create subscription: ' . $e->getMessage());
            return $this->respondError('Failed to create the subscription', 500);
        }
    }

    /**
     * עדכון מנוי (Admin only)
     * PUT /api/subscriptions/:id
     */
    public function update($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $subscription = $this->subscriptionModel->find($id);
        if (!$subscription) {
            return $this->respondError('Subscription not found', 404);
        }

        try {
            $data = $this->request->getJSON(true) ?? $this->request->getPost();

            $allowed = ['plan_id', 'status', 'billing_cycle', 'amount', 'started_at', 'expires_at', 'cancelled_at', 'payment_provider'];
            $updateData = [];
            foreach ($allowed as $field) {
                if (isset($data[$field])) {
                    $updateData[$field] = $data[$field];
                }
            }

            if (empty($updateData)) {
                return $this->respondError('No data to update', 400);
            }

            $updateData['updated_at'] = date('Y-m-d H:i:s');
            $this->subscriptionModel->update($id, $updateData);

            return $this->respondSuccess($this->subscriptionModel->find($id), 'Subscription updated successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to update subscription: ' . $e->getMessage());
            return $this->respondError('Failed to update the subscription', 500);
        }
    }

    /**
     * מחיקת מנוי (Admin only)
     * DELETE /api/subscriptions/:id
     */
    public function delete($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $subscription = $this->subscriptionModel->find($id);
        if (!$subscription) {
            return $this->respondError('Subscription not found', 404);
        }

        try {
            $this->subscriptionModel->delete($id);
            return $this->respondSuccess(null, 'Subscription deleted successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to delete subscription: ' . $e->getMessage());
            return $this->respondError('Failed to delete the subscription', 500);
        }
    }

    /**
     * קבלת פרטי PayPal למנוי (Admin only)
     * GET /api/subscriptions/:id/paypal-details
     */
    public function getPayPalDetails($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $subscription = $this->subscriptionModel->find($id);
        if (!$subscription) {
            return $this->respondError('Subscription not found', 404);
        }

        return $this->respondSuccess([
            'subscription_id' => $subscription['id'],
            'paypal_subscription_id' => $subscription['paypal_subscription_id'] ?? null,
            'payment_provider' => $subscription['payment_provider'] ?? 'cardcom',
            'status' => $subscription['status'],
        ]);
    }

    /**
     * קבלת המנוי של המשתמש המחובר
     * GET /api/subscriptions/self
     */
    public function getSelf()
    {
        $userData = $this->checkToken();
        if (!$userData) {
            return $this->respondError('Unauthorized', 401);
        }
        if (!$this->userHasPermission($userData, Permissions::VIEW_SUBSCRIPTION)) {
            return $this->respondForbidden();
        }

        try {
            $user = $this->usersModel->find($userData->user_id);
            if (!$user || !$user['organization_id']) {
                return $this->respondSuccess(null, 'No subscription found');
            }

            $subscription = $this->subscriptionModel
                ->where('organization_id', $user['organization_id'])
                ->whereNotIn('status', ['cancelled', 'expired', 'completed'])
                ->orderBy('started_at', 'DESC')
                ->first();

            return $this->respondSuccess($subscription);
        } catch (\Exception $e) {
            log_message('error', 'Failed to get self subscription: ' . $e->getMessage());
            return $this->respondError('Failed to load the subscription', 500);
        }
    }

    /**
     * Get subscription history for the authenticated user's organization
     * Each row = one billing period (industry standard: one row per cycle)
     * GET /api/subscriptions/history
     */
    public function history()
    {
        $userData = $this->checkToken();
        if (!$userData) {
            return $this->respondError('Unauthorized', 401);
        }
        if (!$this->userHasPermission($userData, Permissions::VIEW_SUBSCRIPTION)) {
            return $this->respondForbidden();
        }

        try {
            $user = $this->usersModel->find($userData->user_id);
            if (!$user || !$user['organization_id']) {
                return $this->respondSuccess([], 'No organization found');
            }

            $history = $this->subscriptionModel->getHistoryByOrganizationId(
                (int)$user['organization_id'],
                100
            );

            $planModel = new \App\Models\SubscriptionPlanModel();

            $formatted = array_map(function ($row) {
                return [
                    'id'               => $row['id'],
                    'plan_name'        => $row['plan_name'] ?? 'Unknown',
                    'plan_slug'        => $row['plan_slug'] ?? null,
                    'billing_cycle'    => $row['billing_cycle'],
                    'amount'           => $row['billing_cycle'] === 'yearly'
                        ? ($row['price_yearly'] ?? 0)
                        : ($row['price_monthly'] ?? 0),
                    'currency'         => 'ILS',
                    'status'           => $row['status'],
                    'started_at'       => $row['started_at'],
                    'expires_at'       => $row['expires_at'],
                    'cancelled_at'     => $row['cancelled_at'] ?? null,
                    'payment_provider' => $row['payment_provider'] ?? null,
                    'payment_reference' => $row['payment_reference'] ?? null,
                    'created_at'       => $row['created_at'],
                ];
            }, $history);

            return $this->respondSuccess($formatted, 'Subscription history retrieved');
        } catch (\Exception $e) {
            log_message('error', 'Failed to get subscription history: ' . $e->getMessage());
            return $this->respondError('Failed to load the history', 500);
        }
    }

    /**
     * Update organization invoice name BEFORE payment submission
     * POST /api/subscriptions/update-invoice-name
     */
    public function updateInvoiceName()
    {
        try {
            // Get authenticated user ID from JWT
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->fail('Unauthorized', 401);
            }
            if (!$this->isOrganizationOwner($userData)) {
                return $this->failForbidden('Only the organization owner can update the invoice name');
            }

            $json = $this->request->getBody();
            $data = json_decode($json, true) ?? [];

            $invoiceName = $data['invoice_name'] ?? null;

            if (!$invoiceName) {
                return $this->fail('invoice_name is required', 400);
            }

            // Get user's organization
            $user = $this->usersModel->find($userData->user_id);
            if (!$user || !$user['organization_id']) {
                return $this->fail('Organization not found', 404);
            }

            // Update organization invoice_name
            $updated = $this->organizationModel->update($user['organization_id'], [
                'invoice_name' => $invoiceName
            ]);

            if ($updated) {
                log_message('info', "✅ Updated organization {$user['organization_id']} invoice_name: {$invoiceName}");
                return $this->respond([
                    'status' => true,
                    'message' => 'Invoice name updated successfully'
                ]);
            } else {
                log_message('error', "❌ Failed to update organization {$user['organization_id']} invoice_name");
                return $this->fail('Failed to update invoice name', 500);
            }
        } catch (\Exception $e) {
            log_message('error', 'Error updating invoice name: ' . $e->getMessage());
            return $this->fail('Failed to update invoice name: ' . $e->getMessage(), 500);
        }
    }

    // =========================================================================
    // ADMIN SUBSCRIPTION MANAGEMENT — Freeze / Unfreeze / Change-Plan / Invoices
    // =========================================================================

    /**
     * הקפאת מנוי (Admin only)
     * POST /api/subscriptions/:id/freeze
     */
    public function freeze($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $subscription = $this->subscriptionModel->find($id);
        if (!$subscription) {
            return $this->respondError('Subscription not found', 404);
        }

        if ($subscription['status'] === 'frozen') {
            return $this->respondError('The subscription is already frozen', 400);
        }

        try {
            $this->subscriptionModel->update($id, [
                'status'     => 'frozen',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            log_message('info', "Admin froze subscription {$id}");
            return $this->respondSuccess(null, 'Subscription frozen successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to freeze subscription: ' . $e->getMessage());
            return $this->respondError('Failed to freeze the subscription', 500);
        }
    }

    /**
     * ביטול הקפאת מנוי (Admin only)
     * POST /api/subscriptions/:id/unfreeze
     */
    public function unfreeze($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $subscription = $this->subscriptionModel->find($id);
        if (!$subscription) {
            return $this->respondError('Subscription not found', 404);
        }

        if ($subscription['status'] !== 'frozen') {
            return $this->respondError('The subscription is not frozen', 400);
        }

        try {
            $this->subscriptionModel->update($id, [
                'status'     => 'active',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            log_message('info', "Admin unfroze subscription {$id}");
            return $this->respondSuccess(null, 'Subscription unfrozen successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to unfreeze subscription: ' . $e->getMessage());
            return $this->respondError('Failed to unfreeze the subscription', 500);
        }
    }

    /**
     * שינוי תוכנית מנוי — שדרוג / שנמוך (Admin only)
     * POST /api/subscriptions/:id/change-plan
     */
    public function changePlan($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $subscription = $this->subscriptionModel->find($id);
        if (!$subscription) {
            return $this->respondError('Subscription not found', 404);
        }

        try {
            $data         = $this->request->getJSON(true) ?? $this->request->getPost();
            $planId       = (int)($data['plan_id'] ?? 0);
            $billingCycle = $data['billing_cycle'] ?? $subscription['billing_cycle'];

            if (!$planId) {
                return $this->respondError('A plan ID (plan_id) is required', 400);
            }

            $planModel = new \App\Models\SubscriptionPlanModel();
            $plan = $planModel->find($planId);
            if (!$plan) {
                return $this->respondError('Plan not found', 404);
            }

            // Calculate default amount based on billing cycle
            $amount = $billingCycle === 'yearly'
                ? ($plan['price_yearly'] ?? 0)
                : ($plan['price_monthly'] ?? 0);

            // Allow manual amount override
            if (isset($data['amount']) && $data['amount'] !== null && $data['amount'] !== '') {
                $amount = (float)$data['amount'];
            }

            $this->subscriptionModel->update($id, [
                'plan_id'      => $planId,
                'billing_cycle' => $billingCycle,
                'amount'       => $amount,
                'updated_at'   => date('Y-m-d H:i:s'),
            ]);

            log_message('info', "Admin changed subscription {$id} to plan {$planId} ({$plan['name']})");

            return $this->respondSuccess([
                'plan_name' => $plan['name'],
                'amount'    => $amount,
            ], "The plan was changed to {$plan['name']} successfully");
        } catch (\Exception $e) {
            log_message('error', 'Failed to change plan: ' . $e->getMessage());
            return $this->respondError('Failed to change the plan', 500);
        }
    }

    /**
     * קבלת חשבוניות לפי מנוי (Admin only)
     * GET /api/subscriptions/:id/invoices
     */
    public function getInvoices($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $subscription = $this->subscriptionModel->find($id);
        if (!$subscription) {
            return $this->respondError('Subscription not found', 404);
        }

        try {
            $invoices = $this->paymentInvoiceModel->getOrganizationInvoices(
                (int)$subscription['organization_id'],
                100
            );

            $formatted = array_map(function ($invoice) {
                return [
                    'id'             => $invoice['id'],
                    'amount'         => $invoice['amount'],
                    'currency'       => $invoice['currency'] ?? 'ILS',
                    'status'         => $invoice['status'],
                    'transaction_id' => $invoice['transaction_id'] ?? null,
                    'invoice_number' => $invoice['invoice_number'] ?? null,
                    'invoice_url'    => $invoice['invoice_url'] ?? null,
                    'description'    => $invoice['description'] ?? null,
                    'created_at'     => $invoice['created_at'],
                ];
            }, $invoices);

            return $this->respondSuccess($formatted, 'Invoices loaded successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to get invoices for subscription: ' . $e->getMessage());
            return $this->respondError('Failed to load invoices', 500);
        }
    }
}
