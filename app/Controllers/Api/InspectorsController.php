<?php

namespace App\Controllers\Api;

use App\Controllers\Api\BaseApiController;
use App\Models\InspectorModel;
use CodeIgniter\HTTP\ResponseInterface;

class InspectorsController extends BaseApiController
{
    protected $inspectorModel;

    public function __construct()
    {
        $this->inspectorModel = new InspectorModel();
    }

    /**
     * קבלת כל הבודקים של המשתמש המחובר
     * GET /api/inspectors
     */
    public function index()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData || !isset($userData->user_id)) {
                return $this->respondUnauthorized('Unauthorized');
            }

            $inspectors = $this->inspectorModel->getInspectorsByUser($userData->user_id);

            return $this->respondSuccess($inspectors);
        } catch (\Exception $e) {
            log_message('error', 'InspectorsController::index - ' . $e->getMessage());
            return $this->respondError('Failed to load inspectors', ResponseInterface::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * קבלת בודק בודד לפי UUID
     * GET /api/inspectors/:uuid
     */
    public function show($uuid)
    {
        try {
            $userData = $this->checkToken();
            if (!$userData || !isset($userData->user_id)) {
                return $this->respondUnauthorized('Unauthorized');
            }

            $inspector = $this->inspectorModel->getByUuid($uuid);

            if (!$inspector || $inspector['user_id'] != $userData->user_id) {
                return $this->respondError('Inspector not found', ResponseInterface::HTTP_NOT_FOUND);
            }

            return $this->respondSuccess($inspector);
        } catch (\Exception $e) {
            log_message('error', 'InspectorsController::show - ' . $e->getMessage());
            return $this->respondError('Failed to load the inspector', ResponseInterface::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * יצירת בודק חדש
     * POST /api/inspectors
     */
    public function create()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData || !isset($userData->user_id)) {
                return $this->respondUnauthorized('Unauthorized');
            }

            // בדיקת מגבלת 5 בודקים
            if (!$this->inspectorModel->canAddInspector($userData->user_id)) {
                return $this->respondError('You can add up to 5 inspectors only', ResponseInterface::HTTP_BAD_REQUEST);
            }

            $data = $this->request->getJSON(true);

            // יצירת UUID אם לא סופק
            if (empty($data['uuid'])) {
                $data['uuid'] = $this->generateUuid();
            }

            $data['user_id'] = $userData->user_id;

            // אם זה הבודק הראשון, הגדר כברירת מחדל
            $existingCount = $this->inspectorModel->where('user_id', $userData->user_id)->countAllResults();
            if ($existingCount == 0) {
                $data['is_default'] = 1;
            }

            if ($this->inspectorModel->insert($data)) {
                $inspector = $this->inspectorModel->getByUuid($data['uuid']);
                return $this->respondSuccess($inspector, 'Inspector added successfully');
            } else {
                $errors = $this->inspectorModel->errors();
                return $this->respondError('Failed to create the inspector', ResponseInterface::HTTP_BAD_REQUEST, $errors);
            }
        } catch (\Exception $e) {
            log_message('error', 'InspectorsController::create - ' . $e->getMessage());
            return $this->respondError('Failed to create the inspector', ResponseInterface::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * עדכון בודק
     * PUT /api/inspectors/:uuid
     */
    public function update($uuid)
    {
        try {
            $userData = $this->checkToken();
            if (!$userData || !isset($userData->user_id)) {
                return $this->respondUnauthorized('Unauthorized');
            }

            $inspector = $this->inspectorModel->getByUuid($uuid);

            if (!$inspector || $inspector['user_id'] != $userData->user_id) {
                return $this->respondError('Inspector not found', ResponseInterface::HTTP_NOT_FOUND);
            }

            $data = $this->request->getJSON(true);

            // מניעת שינוי של שדות מסוימים
            unset($data['id'], $data['uuid'], $data['user_id'], $data['created_at']);

            // אם מגדירים כברירת מחדל, בטל את כל האחרים
            if (isset($data['is_default']) && $data['is_default']) {
                $this->inspectorModel->setAsDefault($inspector['id'], $userData->user_id);
                unset($data['is_default']); // כבר טופל
            }

            if ($this->inspectorModel->update($inspector['id'], $data)) {
                $updatedInspector = $this->inspectorModel->find($inspector['id']);
                return $this->respondSuccess($updatedInspector, 'Inspector updated successfully');
            } else {
                $errors = $this->inspectorModel->errors();
                return $this->respondError('Failed to update the inspector', ResponseInterface::HTTP_BAD_REQUEST, $errors);
            }
        } catch (\Exception $e) {
            log_message('error', 'InspectorsController::update - ' . $e->getMessage());
            return $this->respondError('Failed to update the inspector', ResponseInterface::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * מחיקת בודק (Soft Delete)
     * DELETE /api/inspectors/:uuid
     */
    public function delete($uuid)
    {
        try {
            $userData = $this->checkToken();
            if (!$userData || !isset($userData->user_id)) {
                return $this->respondUnauthorized('Unauthorized');
            }

            $inspector = $this->inspectorModel->getByUuid($uuid);

            if (!$inspector || $inspector['user_id'] != $userData->user_id) {
                return $this->respondError('Inspector not found', ResponseInterface::HTTP_NOT_FOUND);
            }

            if ($this->inspectorModel->delete($inspector['id'])) {
                return $this->respondSuccess(null, 'Inspector deleted successfully');
            } else {
                return $this->respondError('Failed to delete the inspector', ResponseInterface::HTTP_INTERNAL_SERVER_ERROR);
            }
        } catch (\Exception $e) {
            log_message('error', 'InspectorsController::delete - ' . $e->getMessage());
            return $this->respondError('Failed to delete the inspector', ResponseInterface::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * הגדרת בודק כברירת מחדל
     * POST /api/inspectors/:uuid/set-default
     */
    public function setDefault($uuid)
    {
        try {
            $userData = $this->checkToken();
            if (!$userData || !isset($userData->user_id)) {
                return $this->respondUnauthorized('Unauthorized');
            }

            $inspector = $this->inspectorModel->getByUuid($uuid);

            if (!$inspector || $inspector['user_id'] != $userData->user_id) {
                return $this->respondError('Inspector not found', ResponseInterface::HTTP_NOT_FOUND);
            }

            if ($this->inspectorModel->setAsDefault($inspector['id'], $userData->user_id)) {
                return $this->respondSuccess(null, 'Inspector set as default');
            } else {
                return $this->respondError('Failed to set the default inspector', ResponseInterface::HTTP_INTERNAL_SERVER_ERROR);
            }
        } catch (\Exception $e) {
            log_message('error', 'InspectorsController::setDefault - ' . $e->getMessage());
            return $this->respondError('Failed to set the default inspector', ResponseInterface::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * יצירת UUID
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
