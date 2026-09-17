<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use App\Services\AdminReportTestService;

/**
 * Admin Test Generate Report Command
 *
 * הפקת דוח "טסט" עבור מסך בקרת המשתמש באדמין — אסינכרונית, ברקע.
 * מפיקה PDF זמני דרך צינור ההפקה המרכזי, שולחת אותו במייל ומוחקת אותו.
 * אינה נוגעת בנתוני הלקוח (ללא שמירת PDF קבוע / עדכון סטטוס / רישום מכסה).
 *
 * שימוש:
 *   php spark admin:test-generate-report {base64EncodedJson}
 */
class AdminTestGenerateReport extends BaseCommand
{
    protected $group       = 'Admin';
    protected $name        = 'admin:test-generate-report';
    protected $description = 'Generate a temporary test PDF of a report and email it (admin only, no client-data changes)';
    protected $usage       = 'admin:test-generate-report <base64EncodedJson>';
    protected $arguments   = [
        'base64EncodedJson' => 'Base64 encoded JSON with reportUuid, email, userName, reportTitle, subject',
    ];

    public function run(array $params)
    {
        // טעינת קובץ .env לפי סביבה (dev/production) — נדרש ל-base_url ולהגדרות Gmail ב-CLI
        $environmentBaseUrl = $this->loadEnvironmentConfig();

        $encodedData = $params[0] ?? null;
        if (!$encodedData) {
            log_message('error', '[ADMIN TEST GEN] Missing required parameter: base64EncodedJson');
            return EXIT_ERROR;
        }

        $data = json_decode(base64_decode($encodedData), true);
        if (!$data) {
            log_message('error', '[ADMIN TEST GEN] Invalid JSON data');
            return EXIT_ERROR;
        }

        $reportUuid  = $data['reportUuid'] ?? null;
        $email       = $data['email'] ?? null;
        $userName    = $data['userName'] ?? '';
        $reportTitle = $data['reportTitle'] ?? 'דוח';
        $subject     = $data['subject'] ?? ('בדיקת דוח (טסט) - ' . $reportTitle);
        $baseUrl     = filter_var($environmentBaseUrl ?: ($data['baseUrl'] ?? null), FILTER_VALIDATE_URL);

        if (!$reportUuid || !$email) {
            log_message('error', '[ADMIN TEST GEN] Missing required fields: reportUuid and email');
            return EXIT_ERROR;
        }

        if ($baseUrl && in_array(parse_url($baseUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
            config('App')->baseURL = rtrim($baseUrl, '/') . '/';
        }

        $service = new AdminReportTestService();
        $ok = $service->process($reportUuid, $email, $userName, $reportTitle, $subject);

        return $ok ? EXIT_SUCCESS : EXIT_ERROR;
    }

    /**
     * טעינת הגדרות סביבה מקובץ .env המתאים (זהה ל-SendReportEmail).
     */
    protected function loadEnvironmentConfig(): ?string
    {
        $envPath = ROOTPATH;
        $currentPath = ROOTPATH;
        $hostname = gethostname() ?: '';

        $isDev = str_contains($currentPath, 'dev.') ||
            str_contains($hostname, 'dev') ||
            str_contains($currentPath, '/dev/');

        $envFile = $isDev ? '.env.development' : '.env.production';

        if (!file_exists($envPath . $envFile)) {
            $envFile = '.env';
        }

        $fullPath = $envPath . $envFile;
        if (file_exists($fullPath)) {
            $environment = \Dotenv\Dotenv::parse(file_get_contents($fullPath));
            $dotenv = \Dotenv\Dotenv::createImmutable($envPath, $envFile);
            $dotenv->load();

            foreach ($_ENV as $key => $value) {
                putenv("$key=$value");
                $_SERVER[$key] = $value;
            }

            log_message('info', "[ADMIN TEST GEN] Loaded environment: {$envFile}");

            return $environment['app.baseURL'] ?? null;
        }

        return null;
    }
}
