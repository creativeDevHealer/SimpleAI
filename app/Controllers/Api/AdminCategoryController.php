<?php

namespace App\Controllers\Api;

use App\Models\CategoryModel;
use Ramsey\Uuid\Uuid;

class AdminCategoryController extends BaseApiController
{
    protected CategoryModel $categoryModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->categoryModel = new CategoryModel();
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
     * קבלת כל הקטגוריות (כולל לא פעילות)
     */
    public function index()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $categories = $this->categoryModel
            ->orderBy('created_at', 'DESC')
            ->findAll();

        return $this->respondSuccess($categories);
    }

    /**
     * קבלת קטגוריה לפי ID
     */
    public function show($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $category = $this->categoryModel->find($id);
        if (!$category) {
            return $this->respondError('קטגוריה לא נמצאה', 404);
        }

        return $this->respondSuccess($category);
    }

    /**
     * יצירת קטגוריה חדשה
     */
    public function create()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $data = $this->request->getJSON(true) ?? $this->request->getPost();

        // Validation
        if (empty($data['name'])) {
            return $this->respondError('שם הקטגוריה הוא שדה חובה', 400);
        }

        $categoryData = [
            'uuid'      => Uuid::uuid4()->toString(),
            'name'      => $data['name'],
            'icon'      => $data['icon'] ?? null,
            'color'     => $data['color'] ?? null,
            'is_active' => isset($data['is_active']) ? ($data['is_active'] ? 1 : 0) : 1,
        ];

        try {
            $this->categoryModel->insert($categoryData);
            $newId = $this->categoryModel->getInsertID();
            $category = $this->categoryModel->find($newId);

            return $this->respondSuccess($category, 'קטגוריה נוצרה בהצלחה', 201);
        } catch (\Exception $e) {
            log_message('error', 'Failed to create category: ' . $e->getMessage());
            return $this->respondError('שגיאה ביצירת הקטגוריה', 500);
        }
    }

    /**
     * עדכון קטגוריה
     */
    public function update($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $category = $this->categoryModel->find($id);
        if (!$category) {
            return $this->respondError('קטגוריה לא נמצאה', 404);
        }

        $data = $this->request->getJSON(true) ?? $this->request->getPost();

        $updateData = [];

        if (isset($data['name'])) {
            $updateData['name'] = $data['name'];
        }
        if (array_key_exists('icon', $data)) {
            $updateData['icon'] = $data['icon'];
        }
        if (array_key_exists('color', $data)) {
            $updateData['color'] = $data['color'];
        }
        if (isset($data['is_active'])) {
            $updateData['is_active'] = $data['is_active'] ? 1 : 0;
        }

        if (empty($updateData)) {
            return $this->respondError('אין נתונים לעדכון', 400);
        }

        try {
            $this->categoryModel->update($id, $updateData);
            $updatedCategory = $this->categoryModel->find($id);

            return $this->respondSuccess($updatedCategory, 'קטגוריה עודכנה בהצלחה');
        } catch (\Exception $e) {
            log_message('error', 'Failed to update category: ' . $e->getMessage());
            return $this->respondError('שגיאה בעדכון הקטגוריה', 500);
        }
    }

    /**
     * דחיפת קטגוריות לכל המשתמשים באמצעות WebSocket
     */
    public function pushCategories()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        try {
            // Pull all active categories
            $categories = $this->categoryModel
                ->where('is_active', 1)
                ->orderBy('created_at', 'ASC')
                ->findAll();

            // Broadcast via WebSocket to all connected clients
            $wsService = new \App\Services\WebSocketService();
            $response = $wsService->broadcast('categories_updated', [
                'categories' => $categories,
                'pushed_at'  => date('Y-m-d H:i:s'),
            ]);

            if ($response === false) {
                return $this->respondError('שגיאה בשליחת עדכון WebSocket', 500);
            }

            return $this->respondSuccess([
                'categories_count' => count($categories),
            ], 'קטגוריות נדחפו בהצלחה לכל המשתמשים');
        } catch (\Exception $e) {
            log_message('error', 'Failed to push categories: ' . $e->getMessage());
            return $this->respondError('שגיאה בדחיפת הקטגוריות', 500);
        }
    }

    /**
     * מחיקת קטגוריה (Soft Delete)
     */
    public function delete($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $category = $this->categoryModel->find($id);
        if (!$category) {
            return $this->respondError('קטגוריה לא נמצאה', 404);
        }

        try {
            $this->categoryModel->delete($id);
            return $this->respondSuccess(null, 'קטגוריה נמחקה בהצלחה');
        } catch (\Exception $e) {
            log_message('error', 'Failed to delete category: ' . $e->getMessage());
            return $this->respondError('שגיאה במחיקת הקטגוריה', 500);
        }
    }
}
