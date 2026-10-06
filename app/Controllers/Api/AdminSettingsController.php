<?php

namespace App\Controllers\Api;

use App\Models\SettingsModel;
use App\Models\UsersModel;
use CodeIgniter\I18n\Time;

class AdminSettingsController extends BaseApiController
{
    protected SettingsModel $settingsModel;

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
        // המרה למערך כדי לאפשר גישה עם סוגריים מרובעים
        return [true, (array)$user];
    }

    /**
     * קבלת כל ההגדרות
     */
    public function index()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $settings = [
            'ai_prompt' => $this->getSetting('ai_prompt', ''),
            'api_key' => $this->getSetting('api_key', ''),
            'response_report_prompt' => $this->getSetting('response_report_prompt', ''),
            'quote_takeoff_prompt' => $this->getSetting('quote_takeoff_prompt', ''),
            'site_policy' => $this->getSetting('site_policy', ''),
            'admin_username' => $this->getSetting('admin_username', '')
        ];

        return $this->respondSuccess(['settings' => $settings]);
    }

    /**
     * שמירת הגדרות AI
     */
    public function saveAIConfig()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $data = $this->request->getJSON(true);

        if (!isset($data['ai_prompt']) || !isset($data['api_key'])) {
            return $this->respondError('Missing required fields', 400);
        }

        $this->saveSetting('ai_prompt', $data['ai_prompt']);
        $this->saveSetting('api_key', $data['api_key']);

        return $this->respondSuccess(null, 'AI configuration saved successfully');
    }

    /**
     * שמירת פרומפט חילוץ טענות
     */
    public function saveResponsePrompt()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $data = $this->request->getJSON(true);

        if (!isset($data['response_report_prompt'])) {
            return $this->respondError('Missing response_report_prompt field', 400);
        }

        $this->saveSetting('response_report_prompt', $data['response_report_prompt']);

        return $this->respondSuccess(null, 'Response report prompt saved successfully');
    }

    /**
     * שמירת פרומפט חילוץ כמויות מתוכנית
     *
     * Left empty, AiTakeoffService falls back to its built-in prompt, so an
     * admin can clear the field to restore the default.
     */
    public function saveQuoteTakeoffPrompt()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $data = $this->request->getJSON(true);

        if (!isset($data['quote_takeoff_prompt'])) {
            return $this->respondError('Missing quote_takeoff_prompt field', 400);
        }

        $this->saveSetting('quote_takeoff_prompt', $data['quote_takeoff_prompt']);

        return $this->respondSuccess(null, 'Quote takeoff prompt saved successfully');
    }

    /**
     * שמירת מדיניות אתר
     */
    public function saveSitePolicy()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $data = $this->request->getJSON(true);

        if (!isset($data['site_policy'])) {
            return $this->respondError('Missing site policy', 400);
        }

        $this->saveSetting('site_policy', $data['site_policy']);

        return $this->respondSuccess(null, 'Site policy saved successfully');
    }

    /**
     * שמירת פרטי כניסה של אדמין
     */
    public function saveCredentials()
    {
        [$authorized, $user] = $this->checkAdminAccess();
        if (!$authorized) return $user;

        $data = $this->request->getJSON(true);

        if (!isset($data['username']) || !isset($data['current_password'])) {
            return $this->respondError('Missing required fields', 400);
        }

        // טעינת המשתמש מחדש מהדאטהבייס כדי לקבל את הסיסמה
        $userModel = new UsersModel();
        $fullUser = $userModel->find($user['id']);

        if (!$fullUser) {
            return $this->respondError('User not found', 404);
        }

        // בדיקת סיסמה נוכחית
        if (!password_verify($data['current_password'], $fullUser['password'])) {
            return $this->respondError('Current password is incorrect', 401);
        }

        // עדכון שם משתמש
        $updateData = ['email' => $data['username']];

        // אם יש סיסמה חדשה, נעדכן גם אותה
        if (!empty($data['new_password'])) {
            if (strlen($data['new_password']) < 6) {
                return $this->respondError('Password must be at least 6 characters', 400);
            }
            $updateData['password'] = password_hash($data['new_password'], PASSWORD_DEFAULT);
        }

        $userModel->update($user['id'], $updateData);

        // שמירת שם משתמש גם ב-settings
        $this->saveSetting('admin_username', $data['username']);

        return $this->respondSuccess(null, 'Credentials updated successfully');
    }

    /**
     * קבלת הגדרה
     */
    private function getSetting($key, $default = null)
    {
        $setting = $this->settingsModel->where('setting_key', $key)->first();
        return $setting ? $setting['setting_value'] : $default;
    }

    /**
     * שמירת הגדרה
     */
    private function saveSetting($key, $value)
    {
        $existing = $this->settingsModel->where('setting_key', $key)->first();

        if ($existing) {
            $this->settingsModel->update($existing['id'], [
                'setting_value' => $value,
                'updated_at' => Time::now()
            ]);
        } else {
            $this->settingsModel->insert([
                'setting_key' => $key,
                'setting_value' => $value,
                'created_at' => Time::now(),
                'updated_at' => Time::now()
            ]);
        }
    }
}
