<?php

namespace App\Controllers\Api;

use App\Models\AreaModel;

class AreasController extends BaseApiController
{
    protected AreaModel $areaModel;

    public function __construct()
    {
        $this->areaModel = new AreaModel();
    }

    /**
     * קבלת כל האזורים הפעילים (עבור משתמשי קצה)
     * GET /api/areas
     */
    public function index()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized('Unauthorized');

        $areas = $this->areaModel->getActiveAreas();
        return $this->respondSuccess($areas);
    }
}
