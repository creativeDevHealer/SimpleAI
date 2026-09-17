<?php

/**
 * Cron Job - ניקוי דוחות מחוקים
 * 
 * הרצה מומלצת: פעם ביום
 * 
 * crontab -e
 * 0 3 * * * cd /var/www/html/dev.simpleai.co.il && php cron/cleanup_deleted.php >> /var/www/html/dev.simpleai.co.il/writable/logs/cron_output.log 2>&1
 * 
 * או ב-Windows Task Scheduler:
 * php D:\SimpleAI\htdocs\dev.simpleai.co.il\cron\cleanup_deleted.php >> D:\SimpleAI\htdocs\dev.simpleai.co.il\writable\logs\cron_output.log 2>&1
 */

// טעינת CodeIgniter
require_once __DIR__ . '/../public/index.php';

use App\Services\CronService;

// הגדרות
$daysOld = 30; // מחיקה אחרי 30 יום

$startTime = date('Y-m-d H:i:s');
echo "============================================\n";
echo "Cleanup Cron Job Started: {$startTime}\n";
echo "============================================\n\n";

try {
    $cronService = new CronService();
    $result = $cronService->cleanupDeletedReports($daysOld);

    foreach ($result['messages'] as $line) {
        echo $line . "\n";
    }

    $endTime = date('Y-m-d H:i:s');
    echo "\n============================================\n";
    echo "Cleanup Completed: {$endTime}\n";
    echo "============================================\n";

    exit(0); // Success
} catch (\Exception $e) {
    $errorMsg = "CRITICAL ERROR: " . $e->getMessage();
    echo "\n" . $errorMsg . "\n";
    echo "Stack Trace:\n" . $e->getTraceAsString() . "\n";
    log_message('critical', "[CRON] cleanup_deleted failed: " . $e->getMessage());
    exit(1); // Error
}
