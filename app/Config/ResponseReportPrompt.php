<?php

namespace App\Config;

class ResponseReportPrompt
{
    /**
     * System Prompt for AI claim extraction from engineering reports
     * 
     * REQUIRED: Prompt must be configured in admin settings (DB).
     * No fallback - if not configured, throws exception.
     * 
     * @return string
     * @throws \RuntimeException if prompt not configured
     */
    public static function getSystemPrompt(): string
    {
        // Load from database settings only
        $settingsModel = new \App\Models\SettingsModel();
        $setting = $settingsModel->where('setting_key', 'response_report_prompt')->first();

        if (!$setting || empty($setting['setting_value'])) {
            throw new \RuntimeException('response_report_prompt_not_configured');
        }

        return $setting['setting_value'];
    }

    /**
     * User Prompt for AI claim extraction
     * 
     * @return string
     */
    public static function getUserPrompt(): string
    {
        return 'חלץ את כל הטענות והממצאים מעמודי הדוח הבאים. החזר JSON בלבד עם מפתח "claims".';
    }
}
