<?php

namespace App\Controllers\Admin;

use App\Controllers\Api\BaseApiController;
use App\Models\SettingsModel;

/**
 * Admin\Settings - הגדרות מערכת לאדמין
 * (PayPal mode toggle וכו')
 */
class Settings extends BaseApiController
{
    private SettingsModel $settingsModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->settingsModel = new SettingsModel();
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
     * קבלת מצב PayPal (sandbox / live)
     * GET /api/admin/settings/paypal-mode
     */
    public function paypalModeGet()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $setting = $this->settingsModel->where('setting_key', 'paypal_mode')->first();
        $mode = $setting ? $setting['setting_value'] : 'sandbox';

        return $this->respondSuccess(['mode' => $mode]);
    }

    /**
     * עדכון מצב PayPal
     * POST /api/admin/settings/paypal-mode
     */
    public function paypalModePost()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $data = $this->request->getJSON(true) ?? $this->request->getPost();
        $mode = $data['mode'] ?? null;

        if (!in_array($mode, ['sandbox', 'live'])) {
            return $this->respondError('Invalid mode. Allowed values: sandbox, live', 400);
        }

        $existing = $this->settingsModel->where('setting_key', 'paypal_mode')->first();

        if ($existing) {
            $this->settingsModel->update($existing['id'], [
                'setting_value' => $mode,
                'updated_at'    => date('Y-m-d H:i:s'),
            ]);
        } else {
            $this->settingsModel->insert([
                'setting_key'   => 'paypal_mode',
                'setting_value' => $mode,
                'created_at'    => date('Y-m-d H:i:s'),
                'updated_at'    => date('Y-m-d H:i:s'),
            ]);
        }

        return $this->respondSuccess(['mode' => $mode], 'PayPal mode updated successfully');
    }
}
