<?php

namespace App\Controllers;

use App\Services\CronService;

class CronController extends BaseController
{
    private CronService $cronService;

    public function __construct()
    {
        $this->cronService = new CronService();
    }

    /**
     * GET /cron/charge-subscriptions?token=...
     */
    public function chargeSubscriptions()
    {
        $this->authorize();
        log_message('info', '[CRON HTTP] Starting charge-subscriptions via HTTP');
        $result = $this->cronService->chargeSubscriptions();
        log_message('info', '[CRON HTTP] Completed charge-subscriptions via HTTP');
        return $this->response->setJSON($result);
    }

    /**
     * GET /cron/cleanup-deleted?token=...
     */
    public function cleanupDeleted()
    {
        $this->authorize();
        $daysOld = (int)($this->request->getGet('days') ?? 30);
        log_message('info', "[CRON HTTP] Starting cleanup-deleted via HTTP (days={$daysOld})");
        $result = $this->cronService->cleanupDeletedReports($daysOld);
        log_message('info', '[CRON HTTP] Completed cleanup-deleted via HTTP');
        return $this->response->setJSON($result);
    }

    /**
     * GET /cron/cleanup-users?token=...&days=30
     */
    public function cleanupUsers()
    {
        $this->authorize();
        $daysOld = (int)($this->request->getGet('days') ?? 30);
        log_message('info', "[CRON HTTP] Starting cleanup-users via HTTP (days={$daysOld})");
        $result = $this->cronService->cleanupDeletedUsers($daysOld);
        log_message('info', '[CRON HTTP] Completed cleanup-users via HTTP');
        return $this->response->setJSON($result);
    }

    /**
     * GET /cron/cleanup-report-categories?token=...&days=30
     */
    public function cleanupReportCategories()
    {
        $this->authorize();
        $daysOld = (int)($this->request->getGet('days') ?? 30);
        log_message('info', "[CRON HTTP] Starting cleanup-report-categories via HTTP (days={$daysOld})");
        $result = $this->cronService->cleanupDeletedReportCategories($daysOld);
        log_message('info', '[CRON HTTP] Completed cleanup-report-categories via HTTP');
        return $this->response->setJSON($result);
    }

    /**
     * GET /cron/cleanup-issues?token=...&days=30
     */
    public function cleanupIssues()
    {
        $this->authorize();
        $daysOld = (int)($this->request->getGet('days') ?? 30);
        log_message('info', "[CRON HTTP] Starting cleanup-issues via HTTP (days={$daysOld})");
        $result = $this->cronService->cleanupDeletedIssues($daysOld);
        log_message('info', '[CRON HTTP] Completed cleanup-issues via HTTP');
        return $this->response->setJSON($result);
    }

    /**
     * GET /cron/cleanup-issue-images?token=...&days=30
     */
    public function cleanupIssueImages()
    {
        $this->authorize();
        $daysOld = (int)($this->request->getGet('days') ?? 30);
        log_message('info', "[CRON HTTP] Starting cleanup-issue-images via HTTP (days={$daysOld})");
        $result = $this->cronService->cleanupDeletedIssueImages($daysOld);
        log_message('info', '[CRON HTTP] Completed cleanup-issue-images via HTTP');
        return $this->response->setJSON($result);
    }

    /**
     * GET /cron/cleanup-my-categories?token=...&days=30
     */
    public function cleanupMyCategories()
    {
        $this->authorize();
        $daysOld = (int)($this->request->getGet('days') ?? 30);
        log_message('info', "[CRON HTTP] Starting cleanup-my-categories via HTTP (days={$daysOld})");
        $result = $this->cronService->cleanupDeletedMyCategories($daysOld);
        log_message('info', '[CRON HTTP] Completed cleanup-my-categories via HTTP');
        return $this->response->setJSON($result);
    }

    /**
     * GET /cron/cleanup-all?token=...&days=30
     * מחיקה קשה של כל הישויות שנמחקו רכות
     */
    public function cleanupAll()
    {
        $this->authorize();
        $daysOld = (int)($this->request->getGet('days') ?? 30);
        log_message('info', "[CRON HTTP] Starting cleanup-all via HTTP (days={$daysOld})");
        $result = $this->cronService->cleanupAll($daysOld);
        log_message('info', '[CRON HTTP] Completed cleanup-all via HTTP');
        return $this->response->setJSON($result);
    }

    private function authorize(): void
    {
        $token = $this->request->getGet('token');
        $expected = env('CRON_SECRET');

        if (!$expected) {
            $this->response->setStatusCode(500)->setJSON([
                'status' => false,
                'message' => 'CRON_SECRET is not configured'
            ])->send();
            exit;
        }

        if (!$token || !hash_equals($expected, $token)) {
            $this->response->setStatusCode(403)->setJSON([
                'status' => false,
                'message' => 'Unauthorized'
            ])->send();
            exit;
        }
    }
}
