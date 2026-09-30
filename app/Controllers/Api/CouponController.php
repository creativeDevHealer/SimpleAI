<?php

namespace App\Controllers\Api;

use App\Models\CouponModel;
use App\Models\SubscriptionPlanModel;

class CouponController extends BaseApiController
{
    /**
     * Validate a coupon code and return discount details
     * POST /api/coupons/validate
     */
    public function validateCoupon()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }

            $data = $this->request->getJSON(true);
            $code = trim($data['code'] ?? '');
            $planId = $data['plan_id'] ?? null;

            if (empty($code)) {
                return $this->respondError('Coupon code is required', 400);
            }

            if (!$planId) {
                return $this->respondError('Plan ID is required', 400);
            }

            // Find coupon
            $couponModel = new CouponModel();
            $coupon = $couponModel->getByCode($code);

            if (!$coupon) {
                return $this->respondError('Invalid or expired coupon', 400);
            }

            // Get plan to calculate discounted price
            $planModel = new SubscriptionPlanModel();
            $plan = $planModel->find($planId);

            if (!$plan) {
                return $this->respondError('Plan not found', 404);
            }

            $originalPrice = (float)$plan['price_monthly'];
            $discountPercent = (float)$coupon['discount_percent'];
            $discountedPrice = round($originalPrice * (1 - $discountPercent / 100), 2);

            return $this->respondSuccess([
                'valid'           => true,
                'coupon'          => [
                    'id'              => $coupon['id'],
                    'code'            => $coupon['code'],
                    'name'            => $coupon['name'],
                    'discount_percent' => $discountPercent,
                ],
                'original_amount'  => $originalPrice,
                'discount_amount'  => round($originalPrice - $discountedPrice, 2),
                'final_amount'     => $discountedPrice,
            ], 'Coupon is valid!');
        } catch (\Exception $e) {
            log_message('error', 'Coupon validate error: ' . $e->getMessage());
            return $this->respondError('Internal server error', 500);
        }
    }
}
