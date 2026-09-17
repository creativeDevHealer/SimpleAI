<?php

namespace App\Controllers\Api;

use App\Controllers\Api\BaseApiController;
use App\Models\SettingsModel;

class SettingsController extends BaseApiController
{
    /**
     * Get setting by key - PUBLIC ACCESS ONLY FOR site_policy
     * 
     * GET /api/settings/{key}
     */
    public function get($key = null)
    {

        // Only allow public access to site_policy (privacy policy)
        // All other settings require admin authentication
        $allowedPublicKeys = ['site_policy'];

        if (!$key) {
            return $this->respondError('Setting key is required', 400);
        }

        if (!in_array($key, $allowedPublicKeys)) {
            return $this->respondError('Access denied - this setting is not publicly accessible', 403);
        }

        $settingsModel = new SettingsModel();
        $setting = $settingsModel->where('setting_key', $key)->first();

        if (!$setting) {
            return $this->respondError('Setting not found', 404);
        }

        return $this->respondSuccess($setting, 'Setting retrieved successfully');
    }

    /**
     * Get all settings - ADMIN ONLY
     * 
     * GET /api/settings
     */
    public function index()
    {
        $userData = $this->checkToken();
        if (!$userData) {
            return $this->respondUnauthorized();
        }

        if (!$this->authorizeAdmin($userData)) {
            return $this->respondError('Admin access required', 403);
        }

        $settingsModel = new SettingsModel();
        $settings = $settingsModel->findAll();

        // Convert to key-value pairs
        $settingsData = [];
        foreach ($settings as $setting) {
            $settingsData[$setting['setting_key']] = $setting['setting_value'];
        }

        return $this->respondSuccess($settingsData, 'Settings retrieved successfully');
    }

    /**
     * Update setting
     * 
     * PUT /api/settings/{key}
     * Admin only
     */
    public function update($key = null)
    {
        $userData = $this->checkToken();
        if (!$userData) {
            return $this->respondUnauthorized();
        }

        if (!$this->authorizeAdmin($userData)) {
            return $this->respondError('Admin access required', 403);
        }

        if (!$key) {
            return $this->respondError('Setting key is required', 400);
        }

        $json = $this->request->getJSON(true);
        $value = $json['setting_value'] ?? null;

        if ($value === null) {
            return $this->respondError('Setting value is required', 400);
        }

        $settingsModel = new SettingsModel();
        $existing = $settingsModel->where('setting_key', $key)->first();

        if ($existing) {
            // Update existing
            $settingsModel->update($existing['id'], [
                'setting_value' => $value,
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        } else {
            // Create new
            $settingsModel->insert([
                'setting_key' => $key,
                'setting_value' => $value,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        }

        return $this->respondSuccess(null, 'Setting updated successfully');
    }
}
