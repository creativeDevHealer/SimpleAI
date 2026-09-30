<?php

namespace App\Controllers\Api;

use App\Services\CardcomService;
use App\Services\SubscriptionService;
use App\Models\PaymentModel;
use App\Models\PaymentInvoiceModel;
use App\Models\CouponModel;
use App\Models\SubscriptionPlanModel;

class CardComController extends BaseApiController
{
    protected $cardcomService;
    protected $subscriptionService;

    public function __construct()
    {
        $this->cardcomService = new CardcomService();
        $this->subscriptionService = new SubscriptionService();
    }

    /**
     * Initialize CardCom LowProfile deal
     * POST /api/payment/cardcom/init
     */
    public function init()
    {
        try {
            // Check authentication
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }

            $data = $this->request->getJSON(true);

            // Security: never trust client-supplied amount — fetch price from DB by plan_id
            $planId = $data['plan_id'] ?? null;
            $productName = $data['product_name'] ?? 'Subscription';
            $description = $data['description'] ?? 'Payment';
            $invoiceName = $data['invoice_name'] ?? null;
            $couponCode = trim($data['coupon_code'] ?? '');

            if (!$planId) {
                return $this->respondError('Plan ID is required', 400);
            }

            // Fetch authoritative price from DB
            $planModel = new SubscriptionPlanModel();
            $plan = $planModel->find($planId);
            if (!$plan || !$plan['is_active']) {
                return $this->respondError('Plan not found', 404);
            }
            $amount = (float)$plan['price_monthly'];
            if ($amount <= 0) {
                return $this->respondError('Invalid plan amount', 400);
            }

            // Validate and apply coupon if provided
            $couponId = null;
            $originalAmount = $amount;
            if (!empty($couponCode)) {
                $couponModel = new CouponModel();
                $coupon = $couponModel->getByCode($couponCode);
                if (!$coupon) {
                    return $this->respondError('Invalid or expired coupon', 400);
                }
                $couponId = (int)$coupon['id'];
                $discountPercent = (float)$coupon['discount_percent'];
                $amount = round($originalAmount * (1 - $discountPercent / 100), 2);
                if ($amount <= 0) {
                    return $this->respondError('Invalid discounted amount', 400);
                }
                log_message('info', "Coupon {$coupon['code']} applied: original={$originalAmount}, discount={$discountPercent}%, final={$amount}");
            }

            // Use CardcomService to initialize LowProfile
            $result = $this->cardcomService->initLowProfile(
                $userData->user_id,
                $amount,
                $productName,
                $description,
                $planId,
                $invoiceName
            );

            if (!$result['status']) {
                return $this->respondError($result['message'], 500);
            }

            // Store coupon info in dedicated columns so the webhook can read
            // them even after webhook_data is overwritten by CardCom's response.
            if ($couponId) {
                $paymentModel = model('PaymentModel');
                $paymentRecord = $paymentModel->where('low_profile_code', $result['data']['LowProfileId'] ?? '')->first();
                if ($paymentRecord) {
                    $paymentModel->update($paymentRecord['id'], [
                        'coupon_id'       => $couponId,
                        'original_amount' => $originalAmount,
                    ]);
                }
            }

            return $this->respondSuccess($result['data'], $result['message']);
        } catch (\Exception $e) {
            log_message('error', 'CardCom init error: ' . $e->getMessage());
            return $this->respondError('Internal server error', 500);
        }
    }

    /**
     * Update invoice name on a payment record (called after CardCom confirms payment in browser)
     * POST /api/payment/cardcom/invoice-name
     */
    public function updateInvoiceName()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }

            $data = $this->request->getJSON(true);
            $lowProfileCode = $data['low_profile_code'] ?? null;
            $invoiceName = $data['invoice_name'] ?? null;

            if (!$lowProfileCode || !$invoiceName) {
                return $this->respondError('low_profile_code and invoice_name are required', 400);
            }

            $paymentModel = model('PaymentModel');
            $payment = $paymentModel
                ->where('low_profile_code', $lowProfileCode)
                ->where('user_id', $userData->user_id)
                ->first();

            if (!$payment) {
                return $this->respondError('Payment not found', 404);
            }

            $paymentModel->update($payment['id'], [
                'invoice_name' => $invoiceName,
                'updated_at'   => date('Y-m-d H:i:s')
            ]);

            log_message('info', "invoice_name updated for payment {$payment['id']}: {$invoiceName}");

            // Update organization's invoice_name for future recurring payments
            $userModel = model('UsersModel');
            $user = $userModel->find($userData->user_id);
            if ($user && $user['organization_id']) {
                $orgModel = model('OrganizationModel');
                $orgModel->update($user['organization_id'], [
                    'invoice_name' => $invoiceName
                ]);
                log_message('info', "invoice_name updated for organization {$user['organization_id']}: {$invoiceName}");
            }

            return $this->respondSuccess(null, 'Invoice name updated');
        } catch (\Exception $e) {
            log_message('error', 'CardCom updateInvoiceName error: ' . $e->getMessage());
            return $this->respondError('Internal server error', 500);
        }
    }

    /**
     * CardCom webhook callback
     * POST /api/payment/cardcom/webhook
     */
    public function webhook()
    {
        try {
            $data = $this->request->getJSON(true);

            log_message('info', 'CardCom webhook received: ' . json_encode($data));

            $lowProfileCode = $data['LowProfileId'] ?? $data['LowProfileCode'] ?? null;
            $operationResult = $data['OperationResult'] ?? null;
            $responseCode = $data['ResponseCode'] ?? null;

            if (!$lowProfileCode) {
                log_message('error', 'CardCom webhook: missing LowProfileId/LowProfileCode. Data: ' . json_encode($data));
                return $this->respond(['status' => false, 'message' => 'Invalid webhook data']);
            }

            // Update payment record
            $paymentModel = model('PaymentModel');
            $payment = $paymentModel->where('low_profile_code', $lowProfileCode)->first();

            if (!$payment) {
                log_message('error', 'CardCom webhook: payment not found for LP: ' . $lowProfileCode);
                return $this->respond(['status' => false, 'message' => 'Payment not found']);
            }

            // Check if payment was successful
            $isSuccess = ($responseCode === 0 || $responseCode === '0') &&
                ($operationResult === null || $operationResult === 0 || $operationResult === '0');

            $updateData = [
                'status' => $isSuccess ? 'completed' : 'failed',
                'transaction_id' => $data['TranzactionId'] ?? $data['InternalDealNumber'] ?? null,
                'response_code' => $responseCode,
                'response_message' => $data['Description'] ?? '',
                'webhook_data' => json_encode($data),
                'updated_at' => date('Y-m-d H:i:s')
            ];

            $paymentModel->update($payment['id'], $updateData);

            // If successful, activate subscription and save token
            if ($isSuccess) {
                // Save CardCom token for recurring payments using service
                $this->cardcomService->saveCardComToken($payment['user_id'], $data);

                // Save invoice from DocumentInfo (created inline during LowProfile).
                // CardCom includes DocumentInfo in the webhook when the Document was
                // part of the original LowProfile request — no separate API call needed.
                if ($payment['plan_id']) {
                    $documentInfo = $data['DocumentInfo'] ?? null;

                    if ($documentInfo && !empty($documentInfo['DocumentNumber'])) {
                        log_message('info', 'CardCom webhook: saving invoice from inline DocumentInfo: ' . json_encode($documentInfo));
                        $this->cardcomService->saveInvoice(
                            $payment['user_id'],
                            $payment['plan_id'],
                            $payment['amount'],
                            $data
                        );
                    } else {
                        log_message('warning', 'CardCom webhook: no DocumentInfo in webhook data for payment ' . $payment['id'] . '. Invoice not saved.');
                    }
                }

                // Extract coupon info from dedicated columns
                // (webhook_data was overwritten with CardCom's response above)
                $couponId = $payment['coupon_id'] ?? null;
                $paymentOriginalAmount = isset($payment['original_amount']) ? (float)$payment['original_amount'] : null;

                // Activate subscription with coupon info
                $this->activateSubscription(
                    $payment['user_id'],
                    $payment['plan_id'],
                    $payment['low_profile_code'],
                    $couponId,
                    (float)$payment['amount'],
                    $paymentOriginalAmount ? (float)$paymentOriginalAmount : null
                );
            }

            return $this->respond(['status' => true, 'message' => 'Webhook processed']);
        } catch (\Exception $e) {
            log_message('error', 'CardCom webhook error: ' . $e->getMessage());
            return $this->respond(['status' => false, 'message' => 'Webhook processing error']);
        }
    }

    /**
     * Activate subscription after successful payment
     */
    private function activateSubscription($userId, $planId, $paymentReference, $couponId = null, $amount = null, $originalAmount = null)
    {
        try {
            // Get user with organization
            $userModel = model('UsersModel');
            $user = $userModel->find($userId);

            if (!$user || !$user['organization_id']) {
                log_message('error', "Cannot activate subscription: user $userId has no organization");
                return false;
            }

            // Get plan details
            $planModel = model('SubscriptionPlanModel');
            $plan = $planModel->find($planId);

            if (!$plan) {
                log_message('error', "Cannot activate subscription: plan $planId not found");
                return false;
            }

            // Use SubscriptionService to upgrade plan
            $success = $this->subscriptionService->upgradePlan(
                $user['organization_id'],
                $plan['slug'],
                'monthly',
                'cardcom',
                $paymentReference,
                $couponId,
                $amount,
                $originalAmount
            );

            if ($success) {
                log_message('info', "Subscription activated successfully for user $userId, organization {$user['organization_id']}, plan: {$plan['slug']}");
            } else {
                log_message('error', "Failed to activate subscription for user $userId");
            }

            return $success;
        } catch (\Exception $e) {
            log_message('error', "Error activating subscription: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Activate subscription for free (100% coupon — no payment needed)
     * POST /api/payment/cardcom/free-checkout
     */
    public function freeCheckout()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }

            $data = $this->request->getJSON(true);
            $planId    = $data['plan_id']    ?? null;
            $couponCode = trim($data['coupon_code'] ?? '');

            if (!$planId) {
                return $this->respondError('Plan ID is required', 400);
            }

            if (empty($couponCode)) {
                return $this->respondError('Coupon code is required', 400);
            }

            // Validate coupon and confirm it gives 100% discount
            $couponModel = new CouponModel();
            $coupon = $couponModel->getByCode($couponCode);

            if (!$coupon) {
                return $this->respondError('Invalid or expired coupon', 400);
            }

            if ((float)$coupon['discount_percent'] < 100) {
                return $this->respondError('Coupon does not cover 100% of the price', 400);
            }

            // Get plan
            $planModel = new SubscriptionPlanModel();
            $plan = $planModel->find($planId);
            if (!$plan) {
                return $this->respondError('Plan not found', 404);
            }

            // Activate subscription directly (amount = 0, payment_provider = 'coupon')
            $userModel = model('UsersModel');
            $user = $userModel->find($userData->user_id);

            if (!$user || !$user['organization_id']) {
                return $this->respondError('User organization not found', 404);
            }

            $success = $this->subscriptionService->upgradePlan(
                $user['organization_id'],
                $plan['slug'],
                'monthly',
                'coupon',
                'coupon_' . $coupon['code'],
                (int)$coupon['id'],
                0,
                (float)$plan['price_monthly']
            );

            if (!$success) {
                return $this->respondError('Failed to activate subscription', 500);
            }

            log_message('info', "Free checkout: user {$userData->user_id} activated plan {$plan['slug']} with 100% coupon {$coupon['code']}");

            return $this->respondSuccess(null, 'Subscription activated successfully');
        } catch (\Exception $e) {
            log_message('error', 'Free checkout error: ' . $e->getMessage());
            return $this->respondError('Internal server error', 500);
        }
    }

    /**
     * Charge existing token for recurring payments
     * POST /api/payment/cardcom/charge-token
     * Admin/Cron only — never expose to regular users
     */
    public function chargeToken()
    {
        try {
            // Require authenticated admin — prevents IDOR and unauthorized charges
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }
            if (!$this->authorizeAdmin($userData)) {
                return $this->respondError('Forbidden', 403);
            }

            $data = $this->request->getJSON(true);
            // Security: user_id is supplied by admin/cron (verified above), never trust client
            $userId = $data['user_id'] ?? null;
            $planId = $data['plan_id'] ?? null;
            $description = $data['description'] ?? 'Monthly subscription payment';

            if (!$userId || !$planId) {
                return $this->respondError('User ID and Plan ID are required', 400);
            }

            // Security: fetch authoritative price from DB — never trust client-supplied amount
            $planModel = new SubscriptionPlanModel();
            $plan = $planModel->find($planId);
            if (!$plan || !$plan['is_active']) {
                return $this->respondError('Plan not found', 404);
            }
            $amount = (float)$plan['price_monthly'];

            // Get user and organization
            $userModel = model('UsersModel');
            $user = $userModel->find($userId);

            if (!$user || !$user['organization_id']) {
                return $this->respondError('User or organization not found', 404);
            }

            // Use CardcomService to charge token
            $result = $this->cardcomService->chargeToken(
                $user['organization_id'],
                $amount,
                $planId,
                $description
            );

            if (!$result['status']) {
                return $this->respondError($result['message'], 400, $result['data'] ?? null);
            }

            return $this->respondSuccess($result['data'], $result['message']);
        } catch (\Exception $e) {
            log_message('error', 'CardCom charge token error: ' . $e->getMessage());
            return $this->respondError('Internal server error', 500);
        }
    }
}
