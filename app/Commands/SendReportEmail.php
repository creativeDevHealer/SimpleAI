<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Send Report Email Command
 * 
 * שליחת דוח PDF במייל באופן אסינכרוני
 * 
 * שימוש:
 * php spark email:send-report {base64EncodedJson}
 */
class SendReportEmail extends BaseCommand
{
    protected $group       = 'Email';
    protected $name        = 'email:send-report';
    protected $description = 'Send report PDF via email asynchronously';
    protected $usage       = 'email:send-report <base64EncodedJson>';
    protected $arguments   = [
        'base64EncodedJson' => 'Base64 encoded JSON with email, userName, filePath, reportTitle, reportDate',
    ];

    public function run(array $params)
    {
        // טעינת קובץ .env לפי סביבה (dev/production)
        $this->loadEnvironmentConfig();

        // קבלת הפרמטר המקודד
        $encodedData = $params[0] ?? null;

        if (!$encodedData) {
            log_message('error', '[EMAIL COMMAND] Missing required parameter: base64EncodedJson');
            return EXIT_ERROR;
        }

        // פענוח ה-JSON
        try {
            $jsonData = base64_decode($encodedData);
            $data = json_decode($jsonData, true);

            if (!$data) {
                log_message('error', '[EMAIL COMMAND] Invalid JSON data');
                return EXIT_ERROR;
            }

            // חילוץ הנתונים
            $email = $data['email'] ?? null;
            $userName = $data['userName'] ?? '';
            $filePath = $data['filePath'] ?? null;
            $reportTitle = $data['reportTitle'] ?? 'New Report';
            $reportDate = $data['reportDate'] ?? date('d/m/Y');
            $baseUrl = $data['baseUrl'] ?? null;
            $template = $data['template'] ?? 'emails/report_ready';
            $subject = $data['subject'] ?? null;
            // Extra template variables (e.g. quote / invoice emails sent to a client).
            $viewData = is_array($data['viewData'] ?? null) ? $data['viewData'] : [];
        } catch (\Exception $e) {
            log_message('error', '[EMAIL COMMAND] Error decoding parameters: ' . $e->getMessage());
            return EXIT_ERROR;
        }

        // בדיקת פרמטרים חובה
        if (!$email || !$filePath) {
            log_message('error', '[EMAIL COMMAND] Missing required fields: email and filePath');
            return EXIT_ERROR;
        }

        // בדיקה שהקובץ קיים
        if (!file_exists($filePath)) {
            log_message('error', '[EMAIL COMMAND] PDF file not found: ' . $filePath);
            return EXIT_ERROR;
        }

        try {
            // הכנת תוכן המייל מ-View Template
            if (!$subject) {
                $subject = 'SimpleAI report - ' . $reportTitle;
            }

            // טעינת HTML מטמפלט
            $bodyHtml = view($template, array_merge($viewData, [
                'userName' => $userName,
                'reportTitle' => $reportTitle,
                'reportDate' => $reportDate,
                'baseUrl' => $baseUrl,
            ]));

            $fromName = getenv('email.fromName') ?: 'SimpleAI';
            $from = 'simple@block-eng.net';
            $fromHeader = $fromName . ' <' . $from . '>';

            // שליחה דרך Gmail API (Service Account) — מצרף את קובץ ה-PDF
            $gmailService = new \App\Services\GmailApiService();
            $sent = $gmailService->send($fromHeader, $email, $subject, $bodyHtml, [], $filePath);

            if ($sent) {
                log_message('info', '[EMAIL COMMAND] Report email sent successfully to: ' . $email . ' (Title: ' . $reportTitle . ')');
                return EXIT_SUCCESS;
            } else {
                log_message('error', '[EMAIL COMMAND] Failed to send report email to: ' . $email);
                return EXIT_ERROR;
            }
        } catch (\Exception $e) {
            log_message('error', '[EMAIL COMMAND] Error in SendReportEmail: ' . $e->getMessage());
            return EXIT_ERROR;
        }
    }

    /**
     * טעינת הגדרות סביבה מקובץ .env המתאים
     * זיהוי הסביבה לפי נתיב השרת (dev/production)
     */
    protected function loadEnvironmentConfig(): void
    {
        $envPath = ROOTPATH;

        // זיהוי סביבה לפי נתיב או hostname
        // ב-CLI אין HTTP_HOST, אז נבדוק את נתיב הפרויקט
        $currentPath = ROOTPATH;
        $hostname = gethostname() ?: '';

        // בדיקה אם זו סביבת development
        $isDev = str_contains($currentPath, 'dev.') ||
            str_contains($hostname, 'dev') ||
            str_contains($currentPath, '/dev/');

        // בחירת קובץ env לפי הסביבה
        $envFile = $isDev ? '.env.development' : '.env.production';

        // בדיקה אם הקובץ קיים, ואם לא – fallback ל-.env רגיל
        if (!file_exists($envPath . $envFile)) {
            $envFile = '.env';
        }

        // טעינת הקובץ
        $fullPath = $envPath . $envFile;
        if (file_exists($fullPath)) {
            // שימוש ב-vlucas/phpdotenv (כמו ב-index.php)
            $dotenv = \Dotenv\Dotenv::createImmutable($envPath, $envFile);
            $dotenv->load();

            // הכנסת הערכים גם ל-putenv ו-$_SERVER עבור תאימות מלאה
            foreach ($_ENV as $key => $value) {
                putenv("$key=$value");
                $_SERVER[$key] = $value;
            }

            log_message('info', "[EMAIL COMMAND] Loaded environment: {$envFile}");
        }
    }
}
