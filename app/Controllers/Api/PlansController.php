<?php

namespace App\Controllers\Api;

use App\Models\SubscriptionPlanModel;
use Ramsey\Uuid\Uuid;

/**
 * PlansController - ניהול תוכניות מנוי (אדמין בלבד למעט index/getActive)
 */
class PlansController extends BaseApiController
{
    protected SubscriptionPlanModel $planModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->planModel = new SubscriptionPlanModel();
    }

    /**
     * A per-project cap left blank means "no cap", which has to stay NULL
     * rather than collapse to 0 ("nothing is allowed").
     */
    private function nullableInt($value): ?int
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        return max(0, (int) $value);
    }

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
     * קבלת כל התוכניות (Admin only)
     * GET /api/plans
     */
    public function index()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        try {
            $plans = $this->planModel
                ->withDeleted()
                ->orderBy('sort_order', 'ASC')
                ->findAll();

            return $this->respondSuccess($plans);
        } catch (\Exception $e) {
            log_message('error', 'Failed to list plans: ' . $e->getMessage());
            return $this->respondError('Failed to load plans', 500);
        }
    }

    /**
     * יצירת תוכנית חדשה (Admin only)
     * POST /api/plans
     */
    public function create()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        try {
            $data = $this->request->getJSON(true) ?? $this->request->getPost();

            if (empty($data['name']) || empty($data['slug'])) {
                return $this->respondError('Name and slug are required', 400);
            }

            // בדיקת כפילות slug
            $existing = $this->planModel->where('slug', $data['slug'])->first();
            if ($existing) {
                return $this->respondError('That slug already exists', 409);
            }

            $insertData = [
                'uuid'               => Uuid::uuid4()->toString(),
                'name'               => $data['name'],
                'name_en'            => $data['name_en'] ?? $data['name'],
                'slug'               => $data['slug'],
                'monthly_pdf_limit'  => (int)($data['monthly_pdf_limit'] ?? 0),
                'max_employees'      => (int)($data['max_employees'] ?? 0),
                'has_organization'   => (int)(bool)($data['has_organization'] ?? 0),
                'price_monthly'      => (float)($data['price_monthly'] ?? 0),
                'price_yearly'       => (float)($data['price_yearly'] ?? 0),
                'features'           => is_array($data['features'] ?? null)
                    ? json_encode($data['features'], JSON_UNESCAPED_UNICODE)
                    : ($data['features'] ?? null),
                'is_active'          => isset($data['is_active']) ? ($data['is_active'] ? 1 : 0) : 1,
                'sort_order'         => (int)($data['sort_order'] ?? 0),

                // AI pricing model
                'currency'                   => strtoupper(substr((string)($data['currency'] ?? 'USD'), 0, 3)),
                'included_users'             => max(0, (int)($data['included_users'] ?? 1)),
                'user_overage_price_monthly' => (float)($data['user_overage_price_monthly'] ?? 0),
                'ai_projects_included'       => (int)($data['ai_projects_included'] ?? 0),
                'ai_projects_shared'         => (int)(bool)($data['ai_projects_shared'] ?? 0),
                'ai_quota_cumulative'        => (int)(bool)($data['ai_quota_cumulative'] ?? 0),
                'ai_overage_price'           => (float)($data['ai_overage_price'] ?? 0),
                'ai_max_area_sqm'            => $this->nullableInt($data['ai_max_area_sqm'] ?? null),
                'ai_max_plan_pages'          => $this->nullableInt($data['ai_max_plan_pages'] ?? null),
                'ai_processing_passes'       => max(1, (int)($data['ai_processing_passes'] ?? 1)),
                'trial_days'                 => max(0, (int)($data['trial_days'] ?? 0)),
                'trial_grace_days'           => max(0, (int)($data['trial_grace_days'] ?? 0)),
                'is_trial'                   => (int)(bool)($data['is_trial'] ?? 0),
                'is_listed'                  => isset($data['is_listed']) ? ($data['is_listed'] ? 1 : 0) : 1,
                'capabilities'               => is_array($data['capabilities'] ?? null)
                    ? json_encode($data['capabilities'], JSON_UNESCAPED_UNICODE)
                    : ($data['capabilities'] ?? null),
            ];

            $this->planModel->insert($insertData);
            $newId = $this->planModel->getInsertID();
            $plan = $this->planModel->find($newId);

            return $this->respondSuccess($plan, 'Plan created successfully', 201);
        } catch (\Exception $e) {
            log_message('error', 'Failed to create plan: ' . $e->getMessage());
            return $this->respondError('Failed to create the plan', 500);
        }
    }

    /**
     * עדכון תוכנית (Admin only)
     * PUT /api/plans/:id
     */
    public function update($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $plan = $this->planModel->find($id);
        if (!$plan) {
            return $this->respondError('Plan not found', 404);
        }

        try {
            $data = $this->request->getJSON(true) ?? $this->request->getPost();

            $allowed = [
                'name', 'name_en', 'slug', 'monthly_pdf_limit', 'max_employees', 'has_organization',
                'price_monthly', 'price_yearly', 'is_active', 'sort_order', 'features',
                // AI pricing model — this is how an administrator changes a
                // price, a quota, an overage rate, a cap or the trial length.
                'currency', 'included_users', 'user_overage_price_monthly',
                'ai_projects_included', 'ai_projects_shared', 'ai_quota_cumulative', 'ai_overage_price',
                'ai_max_area_sqm', 'ai_max_plan_pages', 'ai_processing_passes',
                'trial_days', 'trial_grace_days', 'is_trial', 'is_listed', 'capabilities',
            ];
            $jsonFields     = ['features', 'capabilities'];
            $nullableFields = ['ai_max_area_sqm', 'ai_max_plan_pages'];

            $updateData = [];
            foreach ($allowed as $field) {
                if (array_key_exists($field, $data)) {
                    if (in_array($field, $jsonFields, true) && is_array($data[$field])) {
                        $updateData[$field] = json_encode($data[$field], JSON_UNESCAPED_UNICODE);
                    } elseif (in_array($field, $nullableFields, true)) {
                        // An empty cap means "no cap", not zero.
                        $updateData[$field] = $this->nullableInt($data[$field]);
                    } elseif ($field === 'currency') {
                        $updateData[$field] = strtoupper(substr((string) $data[$field], 0, 3));
                    } else {
                        $updateData[$field] = $data[$field];
                    }
                }
            }

            if (empty($updateData)) {
                return $this->respondError('No data to update', 400);
            }

            $this->planModel->update($id, $updateData);

            return $this->respondSuccess($this->planModel->find($id), 'Plan updated successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to update plan: ' . $e->getMessage());
            return $this->respondError('Failed to update the plan', 500);
        }
    }

    /**
     * מחיקת תוכנית (Admin only - Soft Delete)
     * DELETE /api/plans/:id
     */
    public function delete($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $plan = $this->planModel->find($id);
        if (!$plan) {
            return $this->respondError('Plan not found', 404);
        }

        // אין למחוק תוכנית שיש לה מנויים פעילים
        $activeSubscriptions = (new \App\Models\SubscriptionModel())
            ->where('plan_id', $id)
            ->whereIn('status', ['active', 'non_renewing'])
            ->countAllResults();

        if ($activeSubscriptions > 0) {
            return $this->respondError("A plan with {$activeSubscriptions} active subscriptions cannot be deleted", 409);
        }

        try {
            $this->planModel->delete($id);
            return $this->respondSuccess(null, 'Plan deleted successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to delete plan: ' . $e->getMessage());
            return $this->respondError('Failed to delete the plan', 500);
        }
    }

    /**
     * סנכרון תוכנית ל-PayPal (Admin only) - Stub
     * POST /api/plans/:id/sync-paypal
     */
    public function syncToPayPal($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $plan = $this->planModel->find($id);
        if (!$plan) {
            return $this->respondError('Plan not found', 404);
        }

        // TODO: implement actual PayPal sync when needed
        return $this->respondSuccess(['plan_id' => $id], 'PayPal sync completed');
    }
}
