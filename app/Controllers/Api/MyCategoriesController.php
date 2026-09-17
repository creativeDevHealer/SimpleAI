<?php

namespace App\Controllers\Api;

use App\Models\MyCategoriesModel;

/**
 * MyCategoriesController - CRUD רגיל לקטגוריות מותאמות אישית
 * 
 * זהו הקונטרולר לבקשות שוטפות (לא סנכרון!)
 * מחזיר רק קטגוריות פעילות (ללא deleted_at)
 * 
 * Endpoints:
 * - GET  /api/my-categories         → קבלת כל הקטגוריות הפעילות
 * - GET  /api/my-categories/:uuid   → קבלת קטגוריה ספציפית
 * - POST /api/my-categories         → יצירת קטגוריה חדשה
 * - PUT  /api/my-categories/:uuid   → עדכון קטגוריה
 * - DELETE /api/my-categories/:uuid → מחיקה רכה
 */
class MyCategoriesController extends BaseApiController
{
    protected MyCategoriesModel $model;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->model = model('MyCategoriesModel');
    }

    /**
     * GET /api/my-categories
     * קבלת כל הקטגוריות הפעילות של המשתמש
     */
    public function index()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        try {
            // קבלת רק קטגוריות פעילות (ללא deleted_at)
            $categories = $this->model
                ->where('user_id', $user->user_id)
                ->orderBy('name', 'ASC')
                ->findAll();

            return $this->respondSuccess(
                $categories,
                count($categories) . ' active categories retrieved'
            );
        } catch (\Exception $e) {
            log_message('error', '[My Categories] Error fetching: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * GET /api/my-categories/:uuid
     * קבלת קטגוריה ספציפית
     */
    public function show($uuid)
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        try {
            $category = $this->model->getByUuidAndUser($uuid, $user->user_id);

            if (!$category) {
                return $this->respondError('Category not found', 404);
            }

            return $this->respondSuccess($category);
        } catch (\Exception $e) {
            log_message('error', '[My Categories] Error fetching single: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * POST /api/my-categories
     * יצירת קטגוריה חדשה
     */
    public function create()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        try {
            $data = $this->request->getJSON(true);

            // ולידציה
            if (empty($data['uuid'])) {
                return $this->respondError('UUID is required', 400);
            }

            if (empty($data['name'])) {
                return $this->respondError('Name is required', 400);
            }

            // בדיקת ייחודיות של UUID
            $existing = $this->model->where('uuid', $data['uuid'])->first();
            if ($existing) {
                return $this->respondError('Category with this UUID already exists', 409);
            }

            // יצירת הקטגוריה
            $categoryData = [
                'uuid' => $data['uuid'],
                'user_id' => $user->user_id,
                'name' => $data['name'],
                'icon' => $data['icon'] ?? null,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ];

            $id = $this->model->insert($categoryData);

            if (!$id) {
                return $this->respondError('Failed to create category', 500);
            }

            $category = $this->model->find($id);

            return $this->respondSuccess(
                $category,
                'Category created successfully',
                201
            );
        } catch (\Exception $e) {
            log_message('error', '[My Categories] Error creating: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * PUT /api/my-categories/:uuid
     * עדכון קטגוריה
     */
    public function update($uuid)
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        try {
            $data = $this->request->getJSON(true);

            // בדיקה שהקטגוריה קיימת ושייכת למשתמש
            $category = $this->model->getByUuidAndUser($uuid, $user->user_id);

            if (!$category) {
                return $this->respondError('Category not found', 404);
            }

            // עדכון רק שדות מותרים
            $updateData = [
                'updated_at' => date('Y-m-d H:i:s'),
            ];

            if (isset($data['name'])) {
                $updateData['name'] = $data['name'];
            }

            if (isset($data['icon'])) {
                $updateData['icon'] = $data['icon'];
            }

            if (isset($data['color'])) {
                $updateData['color'] = $data['color'];
            }

            $this->model->update($category['id'], $updateData);

            // קבלת הקטגוריה המעודכנת
            $updatedCategory = $this->model->find($category['id']);

            return $this->respondSuccess(
                $updatedCategory,
                'Category updated successfully'
            );
        } catch (\Exception $e) {
            log_message('error', '[My Categories] Error updating: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * DELETE /api/my-categories/:uuid
     * מחיקה רכה של קטגוריה
     */
    public function delete($uuid)
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        try {
            // בדיקה שהקטגוריה קיימת ושייכת למשתמש
            $category = $this->model->getByUuidAndUser($uuid, $user->user_id);

            if (!$category) {
                return $this->respondError('Category not found', 404);
            }

            // מחיקה רכה - סימון ב-deleted_at
            $now = date('Y-m-d H:i:s');
            $this->model->update($category['id'], [
                'deleted_at' => $now,
                'updated_at' => $now,
            ]);

            return $this->respondSuccess(
                ['uuid' => $uuid, 'deleted_at' => $now],
                'Category deleted successfully'
            );
        } catch (\Exception $e) {
            log_message('error', '[My Categories] Error deleting: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }
}
