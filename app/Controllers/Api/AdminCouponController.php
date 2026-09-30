<?php

namespace App\Controllers\Api;

use App\Models\CouponModel;

class AdminCouponController extends BaseApiController
{
    protected CouponModel $couponModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->couponModel = new CouponModel();
    }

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
     * List all coupons with usage count
     * GET /api/admin/coupons
     */
    public function index()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $coupons = $this->couponModel->getAllWithUsageCount();

        return $this->respondSuccess($coupons);
    }

    /**
     * Create a new coupon
     * POST /api/admin/coupons
     */
    public function create()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $data = $this->request->getJSON(true);

        $name = trim($data['name'] ?? '');
        $code = strtoupper(trim($data['code'] ?? ''));
        $discountPercent = (float)($data['discount_percent'] ?? 0);
        $expiresAt = $data['expires_at'] ?? null;
        $isActive = isset($data['is_active']) ? (int)$data['is_active'] : 1;

        if (empty($name)) {
            return $this->respondError('Coupon name is required', 400);
        }
        if (empty($code)) {
            return $this->respondError('Coupon code is required', 400);
        }
        if (!preg_match('/^[A-Z0-9_-]+$/', $code)) {
            return $this->respondError('The coupon code may contain only English letters, numbers, hyphens and underscores', 400);
        }
        if ($discountPercent <= 0 || $discountPercent > 100) {
            return $this->respondError('The discount percentage must be between 1 and 100', 400);
        }

        // Check code uniqueness (including soft-deleted)
        $existing = $this->couponModel->withDeleted()
            ->where('UPPER(code)', $code)
            ->first();
        if ($existing) {
            return $this->respondError('This coupon code already exists', 400);
        }

        $insertData = [
            'uuid'             => $this->generateUuid(),
            'code'             => $code,
            'name'             => $name,
            'discount_percent' => $discountPercent,
            'expires_at'       => $expiresAt ?: null,
            'is_active'        => $isActive,
        ];

        $id = $this->couponModel->insert($insertData);
        if (!$id) {
            return $this->respondError('Failed to create the coupon', 500);
        }

        $coupon = $this->couponModel->find($id);
        return $this->respondSuccess($coupon, 'Coupon created successfully');
    }

    /**
     * Update an existing coupon
     * PUT /api/admin/coupons/:id
     */
    public function update($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $coupon = $this->couponModel->withDeleted()->find($id);
        if (!$coupon) {
            return $this->respondError('Coupon not found', 404);
        }

        $data = $this->request->getJSON(true);
        $updateData = [];

        if (isset($data['name'])) {
            $name = trim($data['name']);
            if (empty($name)) {
                return $this->respondError('Coupon name is required', 400);
            }
            $updateData['name'] = $name;
        }

        if (isset($data['code'])) {
            $code = strtoupper(trim($data['code']));
            if (empty($code)) {
                return $this->respondError('Coupon code is required', 400);
            }
            if (!preg_match('/^[A-Z0-9_-]+$/', $code)) {
                return $this->respondError('The coupon code may contain only English letters, numbers, hyphens and underscores', 400);
            }
            // Check uniqueness excluding current
            $existing = $this->couponModel->withDeleted()
                ->where('UPPER(code)', $code)
                ->where('id !=', $id)
                ->first();
            if ($existing) {
                return $this->respondError('This coupon code already exists', 400);
            }
            $updateData['code'] = $code;
        }

        if (isset($data['discount_percent'])) {
            $discountPercent = (float)$data['discount_percent'];
            if ($discountPercent <= 0 || $discountPercent > 100) {
                return $this->respondError('The discount percentage must be between 1 and 100', 400);
            }
            $updateData['discount_percent'] = $discountPercent;
        }

        if (array_key_exists('expires_at', $data)) {
            $updateData['expires_at'] = $data['expires_at'] ?: null;
        }

        if (isset($data['is_active'])) {
            $updateData['is_active'] = (int)$data['is_active'];
        }

        if (empty($updateData)) {
            return $this->respondError('No data to update', 400);
        }

        $this->couponModel->update($id, $updateData);
        $coupon = $this->couponModel->withDeleted()->find($id);

        return $this->respondSuccess($coupon, 'Coupon updated successfully');
    }

    /**
     * Soft delete a coupon
     * DELETE /api/admin/coupons/:id
     */
    public function delete($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $coupon = $this->couponModel->find($id);
        if (!$coupon) {
            return $this->respondError('Coupon not found', 404);
        }

        $this->couponModel->delete($id);

        return $this->respondSuccess(null, 'Coupon deleted successfully');
    }

    /**
     * Generate UUID v4
     */
    private function generateUuid(): string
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
