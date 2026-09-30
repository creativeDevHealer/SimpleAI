<?php

namespace App\Controllers\Api;

use App\Models\TagModel;

class TagsController extends BaseApiController
{
    protected $tagModel;

    public function __construct()
    {
        $this->tagModel = new TagModel();
    }

    /**
     * קבלת כל התגיות (עבור סנכרון)
     * GET /api/tags
     */
    public function index()
    {
        try {
            // בדיקת הרשאות
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondUnauthorized('User is not authenticated');
            }

            // כל המשתמשים יכולים לקבל תגיות פעילות
            $tags = $this->tagModel->getActiveTags();

            return $this->respondSuccess($tags, 'Tags loaded successfully');
        } catch (\Exception $e) {
            log_message('error', 'Error fetching tags: ' . $e->getMessage());
            return $this->respondError('Failed to load tags', 500);
        }
    }

    /**
     * קבלת כל התגיות כולל מחוקות (עבור אדמין)
     * GET /api/tags/all
     */
    public function all()
    {
        try {
            // בדיקת הרשאות אדמין
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondUnauthorized('User is not authenticated');
            }

            if (!$this->authorizeAdmin($userData)) {
                return $this->respondError('You do not have permission to view all tags', 403);
            }

            // קבלת כל התגיות כולל מחוקות
            $tags = $this->tagModel->withDeleted()->findAll();

            return $this->respondSuccess($tags, 'All tags loaded successfully');
        } catch (\Exception $e) {
            log_message('error', 'Error fetching all tags: ' . $e->getMessage());
            return $this->respondError('Failed to load tags', 500);
        }
    }

    /**
     * דחיפת תגיות לכל המשתמשים באמצעות WebSocket
     * POST /api/admin/tags/push
     */
    public function push()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondUnauthorized('User is not authenticated');
            }

            if (!$this->authorizeAdmin($userData)) {
                return $this->respondError('You do not have permission to push tags', 403);
            }

            $tags = $this->tagModel->getActiveTags();

            $wsService = new \App\Services\WebSocketService();
            $response = $wsService->broadcast('tags_updated', [
                'tags'      => $tags,
                'pushed_at' => date('Y-m-d H:i:s'),
            ]);

            if ($response === false) {
                return $this->respondError('Failed to send the WebSocket update', 500);
            }

            return $this->respondSuccess([
                'tags_count' => count($tags),
            ], 'Tags pushed successfully to all users');
        } catch (\Exception $e) {
            log_message('error', 'Failed to push tags: ' . $e->getMessage());
            return $this->respondError('Failed to push the tags', 500);
        }
    }

    /**
     * יצירת תגית חדשה
     * POST /api/tags/create
     */
    public function create()
    {
        try {
            // בדיקת הרשאות אדמין
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondUnauthorized('User is not authenticated');
            }

            if (!$this->authorizeAdmin($userData)) {
                return $this->respondError('You do not have permission to create tags', 403);
            }

            $data = $this->request->getJSON(true);

            // ולידציה
            if (empty($data['name'])) {
                return $this->respondError('Tag name is required', 400);
            }

            // יצירת התגית
            $tag = $this->tagModel->createTag([
                'uuid' => $data['uuid'] ?? null,
                'name' => $data['name'],
                'issue_name' => $data['issue_name'] ?? null,
                'category_name' => $data['category_name'] ?? null,
                'area_name' => $data['area_name'] ?? null,
                'defect_text' => $data['defect_text'] ?? null,
                'recommendation_text' => $data['recommendation_text'] ?? null,
                'custom_standard_text' => $data['custom_standard_text'] ?? null,
                'is_active' => $data['is_active'] ?? 1
            ]);

            if ($tag) {
                return $this->respondSuccess($tag, 'Tag created successfully', 201);
            }

            return $this->respondError('Failed to create the tag', 500);
        } catch (\Exception $e) {
            log_message('error', 'Error creating tag: ' . $e->getMessage());
            return $this->respondError('Failed to create the tag', 500);
        }
    }

    /**
     * עדכון תגית
     * PUT /api/tags/update/{id}
     */
    public function update($id = null)
    {
        try {
            // בדיקת הרשאות אדמין
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondUnauthorized('User is not authenticated');
            }

            if (!$this->authorizeAdmin($userData)) {
                return $this->respondError('You do not have permission to update tags', 403);
            }

            if (!$id) {
                return $this->respondError('Tag ID is missing', 400);
            }

            $data = $this->request->getJSON(true);

            // בדיקה שהתגית קיימת
            $existingTag = $this->tagModel->find($id);
            if (!$existingTag) {
                return $this->respondError('Tag not found', 404);
            }

            // עדכון התגית
            $updateData = [];
            if (isset($data['name'])) $updateData['name'] = $data['name'];
            if (isset($data['issue_name'])) $updateData['issue_name'] = $data['issue_name'];
            if (array_key_exists('category_name', $data)) $updateData['category_name'] = $data['category_name'];
            if (array_key_exists('area_name', $data)) $updateData['area_name'] = $data['area_name'];
            if (isset($data['defect_text'])) $updateData['defect_text'] = $data['defect_text'];
            if (isset($data['recommendation_text'])) $updateData['recommendation_text'] = $data['recommendation_text'];
            if (isset($data['custom_standard_text'])) $updateData['custom_standard_text'] = $data['custom_standard_text'];
            if (isset($data['is_active'])) $updateData['is_active'] = $data['is_active'];

            if ($this->tagModel->updateTag($id, $updateData)) {
                $updatedTag = $this->tagModel->find($id);
                return $this->respondSuccess($updatedTag, 'Tag updated successfully');
            }

            return $this->respondError('Failed to update the tag', 500);
        } catch (\Exception $e) {
            log_message('error', 'Error updating tag: ' . $e->getMessage());
            return $this->respondError('Failed to update the tag', 500);
        }
    }

    /**
     * מחיקת תגית (מחיקה רכה)
     * DELETE /api/tags/delete/{id}
     */
    public function delete($id = null)
    {
        try {
            // בדיקת הרשאות אדמין
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondUnauthorized('User is not authenticated');
            }

            if (!$this->authorizeAdmin($userData)) {
                return $this->respondError('You do not have permission to delete tags', 403);
            }

            if (!$id) {
                return $this->respondError('Tag ID is missing', 400);
            }

            // בדיקה שהתגית קיימת
            $existingTag = $this->tagModel->find($id);
            if (!$existingTag) {
                return $this->respondError('Tag not found', 404);
            }

            // מחיקה רכה
            if ($this->tagModel->softDeleteTag($id)) {
                return $this->respondSuccess(null, 'Tag deleted successfully');
            }

            return $this->respondError('Failed to delete the tag', 500);
        } catch (\Exception $e) {
            log_message('error', 'Error deleting tag: ' . $e->getMessage());
            return $this->respondError('Failed to delete the tag', 500);
        }
    }

    /**
     * שחזור תגית שנמחקה
     * POST /api/tags/restore/{id}
     */
    public function restore($id = null)
    {
        try {
            // בדיקת הרשאות אדמין
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondUnauthorized('User is not authenticated');
            }

            if (!$this->authorizeAdmin($userData)) {
                return $this->respondError('You do not have permission to restore tags', 403);
            }

            if (!$id) {
                return $this->respondError('Tag ID is missing', 400);
            }

            // קבלת התגית המחוקה
            $tag = $this->tagModel->withDeleted()->find($id);
            if (!$tag) {
                return $this->respondError('Tag not found', 404);
            }

            // שחזור התגית
            $this->tagModel->update($id, ['deleted_at' => null]);
            $restoredTag = $this->tagModel->find($id);

            return $this->respondSuccess($restoredTag, 'Tag restored successfully');
        } catch (\Exception $e) {
            log_message('error', 'Error restoring tag: ' . $e->getMessage());
            return $this->respondError('Failed to restore the tag', 500);
        }
    }
}
