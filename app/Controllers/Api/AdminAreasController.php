<?php

namespace App\Controllers\Api;

use App\Models\AreaModel;
use Ramsey\Uuid\Uuid;

class AdminAreasController extends BaseApiController
{
    protected AreaModel $areaModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->areaModel = new AreaModel();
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
     * קבלת כל האזורים (כולל לא פעילים)
     */
    public function index()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $areas = $this->areaModel
            ->orderBy('created_at', 'DESC')
            ->findAll();

        return $this->respondSuccess($areas);
    }

    /**
     * קבלת אזור לפי ID
     */
    public function show($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $area = $this->areaModel->find($id);
        if (!$area) {
            return $this->respondError('Area not found', 404);
        }

        return $this->respondSuccess($area);
    }

    /**
     * יצירת אזור חדש
     */
    public function create()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $data = $this->request->getJSON(true) ?? $this->request->getPost();

        if (empty($data['name'])) {
            return $this->respondError('Area name is required', 400);
        }

        $areaData = [
            'uuid'      => Uuid::uuid4()->toString(),
            'name'      => $data['name'],
            'icon'      => $data['icon'] ?? null,
            'color'     => $data['color'] ?? null,
            'is_active' => isset($data['is_active']) ? ($data['is_active'] ? 1 : 0) : 1,
        ];

        try {
            $this->areaModel->insert($areaData);
            $newId = $this->areaModel->getInsertID();
            $area = $this->areaModel->find($newId);

            return $this->respondSuccess($area, 'Area created successfully', 201);
        } catch (\Exception $e) {
            log_message('error', 'Failed to create area: ' . $e->getMessage());
            return $this->respondError('Failed to create the area', 500);
        }
    }

    /**
     * עדכון אזור
     */
    public function update($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $area = $this->areaModel->find($id);
        if (!$area) {
            return $this->respondError('Area not found', 404);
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
            return $this->respondError('No data to update', 400);
        }

        try {
            $this->areaModel->update($id, $updateData);
            $updatedArea = $this->areaModel->find($id);

            return $this->respondSuccess($updatedArea, 'Area updated successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to update area: ' . $e->getMessage());
            return $this->respondError('Failed to update the area', 500);
        }
    }

    /**
     * דחיפת אזורים לכל המשתמשים באמצעות WebSocket
     */
    public function pushAreas()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        try {
            $areas = $this->areaModel
                ->where('is_active', 1)
                ->orderBy('created_at', 'ASC')
                ->findAll();

            $wsService = new \App\Services\WebSocketService();
            $response = $wsService->broadcast('areas_updated', [
                'areas'     => $areas,
                'pushed_at' => date('Y-m-d H:i:s'),
            ]);

            if ($response === false) {
                return $this->respondError('Failed to send the WebSocket update', 500);
            }

            return $this->respondSuccess([
                'areas_count' => count($areas),
            ], 'Areas pushed successfully to all users');
        } catch (\Exception $e) {
            log_message('error', 'Failed to push areas: ' . $e->getMessage());
            return $this->respondError('Failed to push the areas', 500);
        }
    }

    /**
     * שיוך/ביטול תגיות לאזור — עדכון בכמות גדולה של area_name בטבלת tags
     * POST /api/admin/areas/:id/tags
     * Body: { attach: [tagId,...], detach: [tagId,...] }
     */
    public function attachTags($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $area = $this->areaModel->find($id);
        if (!$area) {
            return $this->respondError('Area not found', 404);
        }

        $data = $this->request->getJSON(true) ?? [];
        $attach = is_array($data['attach'] ?? null) ? array_filter($data['attach'], 'is_numeric') : [];
        $detach = is_array($data['detach'] ?? null) ? array_filter($data['detach'], 'is_numeric') : [];

        $tagModel = new \App\Models\TagModel();

        try {
            if (!empty($attach)) {
                $tagModel->whereIn('id', $attach)
                    ->set(['area_name' => $area['name'], 'updated_at' => date('Y-m-d H:i:s')])
                    ->update();
            }
            if (!empty($detach)) {
                $tagModel->whereIn('id', $detach)
                    ->set(['area_name' => null, 'updated_at' => date('Y-m-d H:i:s')])
                    ->update();
            }

            return $this->respondSuccess([
                'attached' => count($attach),
                'detached' => count($detach),
            ], 'Tags updated successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to attach tags to area: ' . $e->getMessage());
            return $this->respondError('Failed to update the tags', 500);
        }
    }

    /**
     * מחיקת אזור (Soft Delete)
     */
    public function delete($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $area = $this->areaModel->find($id);
        if (!$area) {
            return $this->respondError('Area not found', 404);
        }

        try {
            $this->areaModel->delete($id);
            return $this->respondSuccess(null, 'Area deleted successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to delete area: ' . $e->getMessage());
            return $this->respondError('Failed to delete the area', 500);
        }
    }
}
