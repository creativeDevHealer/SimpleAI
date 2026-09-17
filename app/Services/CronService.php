<?php

namespace App\Services;

use App\Models\SubscriptionModel;
use App\Models\SubscriptionPlanModel;
use App\Models\UsersModel;
use App\Models\ReportModel;
use App\Models\ReportCategoryModel;
use App\Models\IssueModel;
use App\Models\IssueImageModel;
use App\Models\MyCategoriesModel;

/**
 * CronService
 *
 * Shared logic for cron jobs (CLI + HTTP)
 */
class CronService
{
    protected $cardcomService;

    public function __construct()
    {
        $this->cardcomService = new CardcomService();
    }

    /**
     * Write log message to both file and return array
     */
    private function log(string $message, string $level = 'info'): void
    {
        log_message($level, "[CRON] {$message}");
    }
    public function chargeSubscriptions(): array
    {
        $startTime = microtime(true);
        $subscriptionModel = new SubscriptionModel();
        $planModel = new SubscriptionPlanModel();
        $userModel = new UsersModel();

        $now = date('Y-m-d H:i:s');
        $messages = [];
        $messages[] = "=== Charge Subscriptions Cron ===";
        $messages[] = "Now: {$now}";

        $this->log("Starting charge_subscriptions cron job");
        $this->log("Current time: {$now}");

        // 1) Convert non_renewing subscriptions to cancelled after expiry
        $this->log("Step 1: Checking for expired non-renewing subscriptions");
        $expiredNonRenewing = $subscriptionModel
            ->where('status', 'non_renewing')
            ->where('expires_at IS NOT NULL')
            ->where('expires_at <=', $now)
            ->findAll();

        if (!empty($expiredNonRenewing)) {
            $this->log("Found " . count($expiredNonRenewing) . " expired non-renewing subscriptions to cancel");
            foreach ($expiredNonRenewing as $sub) {
                $subscriptionModel->update($sub['id'], [
                    'status' => 'cancelled',
                    'cancelled_at' => $sub['cancelled_at'] ?? $now
                ]);
                $msg = "✅ Cancelled non-renewing subscription ID {$sub['id']} (expired at {$sub['expires_at']})";
                $messages[] = $msg;
                $this->log($msg);
            }
        } else {
            $messages[] = "No non-renewing subscriptions to cancel.";
            $this->log("No non-renewing subscriptions to cancel");
        }

        // 2) Mark expired subscriptions (active/payment_failed) as expired
        //    NOTE: Monthly subscriptions are renewed by billing, not expired here.
        $this->log("Step 2: Checking for expired active/payment_failed subscriptions");
        $expiredActive = $subscriptionModel
            ->whereIn('status', ['active', 'payment_failed'])
            ->groupStart()
            ->where('billing_cycle !=', 'monthly')
            ->orWhere('billing_cycle IS NULL')
            ->groupEnd()
            ->where('expires_at IS NOT NULL')
            ->where('expires_at <=', $now)
            ->findAll();

        if (!empty($expiredActive)) {
            $this->log("Found " . count($expiredActive) . " expired subscriptions to mark as expired");
            foreach ($expiredActive as $sub) {
                $subscriptionModel->update($sub['id'], [
                    'status' => 'expired'
                ]);
                $msg = "⚠️ Marked subscription ID {$sub['id']} as expired (expired at {$sub['expires_at']})";
                $messages[] = $msg;
                $this->log($msg, 'warning');
            }
        } else {
            $messages[] = "No active subscriptions to mark as expired.";
            $this->log("No active subscriptions to mark as expired");
        }

        // 3) Charge monthly subscriptions that are due (based on expires_at)
        $this->log("Step 3: Checking for subscriptions due for billing");
        $dueSubscriptions = $subscriptionModel
            ->whereIn('status', ['active', 'payment_failed'])
            ->where('billing_cycle', 'monthly')
            ->groupStart()
            ->where('expires_at IS NULL')
            ->orWhere('expires_at <=', $now)
            ->groupEnd()
            ->findAll();

        if (empty($dueSubscriptions)) {
            $messages[] = "No subscriptions due for billing.";
            $this->log("No subscriptions due for billing");
            $executionTime = round(microtime(true) - $startTime, 2);
            $this->log("Cron job completed successfully in {$executionTime} seconds");
            return ['status' => true, 'messages' => $messages];
        }

        $msg = "Found " . count($dueSubscriptions) . " subscriptions due for billing.";
        $messages[] = $msg;
        $this->log($msg);

        $successCount = 0;
        $failCount = 0;
        $skipCount = 0;

        foreach ($dueSubscriptions as $sub) {
            if (in_array($sub['status'], ['non_renewing', 'cancelled', 'expired'], true)) {
                $skipCount++;
                continue;
            }

            $this->log("Processing subscription ID {$sub['id']} for organization {$sub['organization_id']}");

            // Get plan to determine amount
            $plan = $planModel->find($sub['plan_id']);
            if (!$plan) {
                $msg = "⏭️ Skipping subscription ID {$sub['id']} (plan not found)";
                $messages[] = $msg;
                $this->log($msg, 'warning');
                $skipCount++;
                continue;
            }

            // Determine amount: use stored subscription amount (coupon-discounted) if available, else plan price
            if (!empty($sub['amount'])) {
                $amount = (float)$sub['amount'];
            } else {
                $amount = $sub['billing_cycle'] === 'yearly' ? (float)$plan['price_yearly'] : (float)$plan['price_monthly'];
            }
            if ($amount <= 0) {
                // Free subscription (amount=0) — renew automatically without charging
                $base = (!empty($sub['expires_at']) && strtotime($sub['expires_at']) > time())
                    ? $sub['expires_at']
                    : $now;
                $newExpiresAt = date('Y-m-d H:i:s', strtotime('+1 month', strtotime($base)));

                $subscriptionModel->completeSubscription($sub['id']);

                $subscriptionModel->insert([
                    'uuid'              => $subscriptionModel->generateUuid(),
                    'organization_id'   => $sub['organization_id'],
                    'plan_id'           => $sub['plan_id'],
                    'coupon_id'         => $sub['coupon_id'] ?? null,
                    'amount'            => 0,
                    'original_amount'   => $sub['original_amount'] ?? null,
                    'status'            => 'active',
                    'billing_cycle'     => $sub['billing_cycle'],
                    'started_at'        => $base,
                    'expires_at'        => $newExpiresAt,
                    'payment_provider'  => $sub['payment_provider'] ?? null,
                    'payment_reference' => null,
                ]);

                $newId = $subscriptionModel->getInsertID();
                $msg = "🎁 Free subscription ID {$sub['id']} → auto-renewed (no charge). New period ID {$newId}, expiry: {$newExpiresAt}";
                $messages[] = $msg;
                $this->log($msg);
                $skipCount++;
                continue;
            }

            // Resolve user for charging from organization
            $user = $userModel->where('organization_id', $sub['organization_id'])->orderBy('id', 'ASC')->first();
            $userId = $user['id'] ?? null;

            if (!$userId) {
                $msg = "❌ No user found for subscription ID {$sub['id']} (org {$sub['organization_id']})";
                $messages[] = $msg;
                $this->log($msg, 'error');
                $skipCount++;
                continue;
            }

            $description = "מנוי - {$plan['name']}";
            $this->log("Attempting to charge subscription ID {$sub['id']}: amount={$amount}, plan={$plan['name']}");

            $chargeResult = $this->cardcomService->chargeToken(
                $sub['organization_id'],
                $amount,
                $sub['plan_id'],
                $description
            );

            if (($chargeResult['status'] ?? false) === true) {
                // New billing start = current expires_at (if still in future) or now
                $base = (!empty($sub['expires_at']) && strtotime($sub['expires_at']) > time())
                    ? $sub['expires_at']
                    : $now;
                $newExpiresAt = date('Y-m-d H:i:s', strtotime('+1 month', strtotime($base)));

                // Mark current subscription period as completed (immutable history)
                $subscriptionModel->completeSubscription($sub['id']);

                // Create a new subscription row for the upcoming billing period
                $subscriptionModel->insert([
                    'uuid'              => $subscriptionModel->generateUuid(),
                    'organization_id'   => $sub['organization_id'],
                    'plan_id'           => $sub['plan_id'],
                    'coupon_id'         => $sub['coupon_id'] ?? null,
                    'amount'            => $sub['amount'] ?? null,
                    'original_amount'   => $sub['original_amount'] ?? null,
                    'status'            => 'active',
                    'billing_cycle'     => $sub['billing_cycle'],
                    'started_at'        => $base,
                    'expires_at'        => $newExpiresAt,
                    'payment_provider'  => $sub['payment_provider'] ?? 'cardcom',
                    'payment_reference' => $chargeResult['data']['TranzactionId'] ?? null,
                ]);

                $newId = $subscriptionModel->getInsertID();
                $msg = "✅ Charged subscription ID {$sub['id']} → completed. New period ID {$newId}, expiry: {$newExpiresAt}";
                $messages[] = $msg;
                $this->log($msg);
                $successCount++;
            } else {
                $subscriptionModel->update($sub['id'], [
                    'status' => 'payment_failed'
                ]);
                $errorMessage = $chargeResult['message'] ?? 'Charge failed';
                $msg = "❌ Charge failed for subscription ID {$sub['id']}: {$errorMessage}";
                $messages[] = $msg;
                $this->log($msg, 'error');
                $failCount++;
            }
        }

        $executionTime = round(microtime(true) - $startTime, 2);
        $summary = "Cron completed: {$successCount} charged, {$failCount} failed, {$skipCount} skipped in {$executionTime}s";
        $messages[] = "";
        $messages[] = "=== Summary ===";
        $messages[] = $summary;
        $this->log($summary);

        return ['status' => true, 'messages' => $messages];
    }

    public function cleanupDeletedReports(int $daysOld = 30): array
    {
        $startTime = microtime(true);
        $cutoffDate = date('Y-m-d H:i:s', strtotime("-{$daysOld} days"));
        $reportModel = new ReportModel();

        $messages = [];
        $messages[] = "=== Cleanup Deleted Reports ===";
        $messages[] = "Cutoff date: {$cutoffDate}";
        $messages[] = "Reports older than {$daysOld} days will be permanently deleted.";

        $this->log("Starting cleanup_deleted_reports cron job");
        $this->log("Cutoff date: {$cutoffDate} (older than {$daysOld} days)");

        $toDelete = $reportModel
            ->select('id, uuid, title, deleted_at')
            ->where('deleted_at IS NOT NULL')
            ->where('deleted_at <', $cutoffDate)
            ->findAll();

        if (empty($toDelete)) {
            $messages[] = "✅ No reports to delete.";
            $this->log("No reports found for deletion");
            $executionTime = round(microtime(true) - $startTime, 2);
            $this->log("Cleanup completed in {$executionTime} seconds");
            return ['status' => true, 'messages' => $messages];
        }

        $msg = "Found " . count($toDelete) . " reports to delete:";
        $messages[] = $msg;
        $this->log($msg);

        foreach ($toDelete as $report) {
            $detail = "  - [{$report['uuid']}] {$report['title']} (deleted: {$report['deleted_at']})";
            $messages[] = $detail;
            $this->log("Deleting report: {$report['uuid']} - {$report['title']}");
        }

        $reportModel
            ->where('deleted_at IS NOT NULL')
            ->where('deleted_at <', $cutoffDate)
            ->delete();

        $count = $reportModel->db->affectedRows();
        $msg = "✅ Permanently deleted {$count} reports.";
        $messages[] = $msg;
        $this->log($msg);

        $executionTime = round(microtime(true) - $startTime, 2);
        $this->log("Cleanup completed: {$count} reports deleted in {$executionTime} seconds");

        return ['status' => true, 'messages' => $messages];
    }

    /**
     * מחיקה קשה של משתמשים וארגונים שנמחקו רכות
     */
    public function cleanupDeletedUsers(int $daysOld = 30): array
    {
        $startTime = microtime(true);
        $cutoffDate = date('Y-m-d H:i:s', strtotime("-{$daysOld} days"));
        $userModel = new UsersModel();
        $deletionService = new UserDeletionService();

        $messages = [];
        $messages[] = "=== Cleanup Deleted Users ===";
        $messages[] = "Cutoff date: {$cutoffDate}";

        $this->log("Starting cleanup_deleted_users (cutoff: {$cutoffDate})");

        // מצא משתמשים שנמחקו רכות לפני cutoff
        $toDelete = $userModel->onlyDeleted()
            ->select('id, email, organization_id, deleted_at')
            ->where('deleted_at <', $cutoffDate)
            ->findAll();

        if (empty($toDelete)) {
            $messages[] = "✅ No users to hard-delete.";
            $this->log("No users found for hard-deletion");
            return ['status' => true, 'messages' => $messages];
        }

        $userCount = count($toDelete);
        $messages[] = "Found {$userCount} users to hard-delete.";

        $deletedCount = 0;
        $failedCount = 0;
        foreach ($toDelete as $user) {
            $messages[] = "  - [{$user['id']}] {$user['email']} (deleted: {$user['deleted_at']})";
            $this->log("Hard-deleting user {$user['id']} ({$user['email']})");
            try {
                $deletionService->delete((int) $user['id'], 'hard');
                $deletedCount++;
            } catch (\Throwable $exception) {
                $failedCount++;
                $message = "Failed hard-deleting user {$user['id']}: {$exception->getMessage()}";
                $messages[] = "❌ {$message}";
                $this->log($message, 'error');
            }
        }

        $messages[] = "✅ Hard-deleted {$deletedCount} users and their related data.";
        if ($failedCount > 0) {
            $messages[] = "❌ Failed to hard-delete {$failedCount} users.";
        }

        $executionTime = round(microtime(true) - $startTime, 2);
        $this->log("Cleanup users completed in {$executionTime}s");

        return ['status' => $failedCount === 0, 'messages' => $messages];
    }

    /**
     * מחיקה קשה של קטגוריות דוחות שנמחקו רכות
     */
    public function cleanupDeletedReportCategories(int $daysOld = 30): array
    {
        $startTime   = microtime(true);
        $cutoffDate  = date('Y-m-d H:i:s', strtotime("-{$daysOld} days"));
        $model       = new ReportCategoryModel();

        $messages = [];
        $messages[] = "=== Cleanup Deleted Report Categories ===";
        $messages[] = "Cutoff date: {$cutoffDate}";

        $this->log("Starting cleanup_deleted_report_categories (cutoff: {$cutoffDate})");

        $toDelete = $model->onlyDeleted()
            ->select('id, uuid, deleted_at')
            ->where('deleted_at <', $cutoffDate)
            ->findAll();

        if (empty($toDelete)) {
            $messages[] = "✅ No report categories to hard-delete.";
            $this->log("No report categories found for hard-deletion");
            return ['status' => true, 'messages' => $messages];
        }

        $count = count($toDelete);
        $messages[] = "Found {$count} report categories to hard-delete.";

        foreach ($toDelete as $row) {
            $messages[] = "  - [{$row['uuid']}] (deleted: {$row['deleted_at']})";
        }

        $model->builder()
            ->where('deleted_at IS NOT NULL')
            ->where('deleted_at <', $cutoffDate)
            ->delete();

        $messages[] = "✅ Hard-deleted {$count} report categories.";

        $executionTime = round(microtime(true) - $startTime, 2);
        $this->log("Cleanup report categories completed: {$count} deleted in {$executionTime}s");

        return ['status' => true, 'messages' => $messages];
    }

    /**
     * מחיקה קשה של תקלות/ליקויים שנמחקו רכות
     */
    public function cleanupDeletedIssues(int $daysOld = 30): array
    {
        $startTime  = microtime(true);
        $cutoffDate = date('Y-m-d H:i:s', strtotime("-{$daysOld} days"));
        $model      = new IssueModel();

        $messages = [];
        $messages[] = "=== Cleanup Deleted Issues ===";
        $messages[] = "Cutoff date: {$cutoffDate}";

        $this->log("Starting cleanup_deleted_issues (cutoff: {$cutoffDate})");

        $toDelete = $model->onlyDeleted()
            ->select('id, uuid, title, deleted_at')
            ->where('deleted_at <', $cutoffDate)
            ->findAll();

        if (empty($toDelete)) {
            $messages[] = "✅ No issues to hard-delete.";
            $this->log("No issues found for hard-deletion");
            return ['status' => true, 'messages' => $messages];
        }

        $count = count($toDelete);
        $messages[] = "Found {$count} issues to hard-delete.";

        foreach ($toDelete as $row) {
            $messages[] = "  - [{$row['uuid']}] {$row['title']} (deleted: {$row['deleted_at']})";
        }

        $model->builder()
            ->where('deleted_at IS NOT NULL')
            ->where('deleted_at <', $cutoffDate)
            ->delete();

        $messages[] = "✅ Hard-deleted {$count} issues.";

        $executionTime = round(microtime(true) - $startTime, 2);
        $this->log("Cleanup issues completed: {$count} deleted in {$executionTime}s");

        return ['status' => true, 'messages' => $messages];
    }

    /**
     * מחיקה קשה של תמונות תקלות שנמחקו רכות (כולל קבצים פיזיים)
     */
    public function cleanupDeletedIssueImages(int $daysOld = 30): array
    {
        $startTime  = microtime(true);
        $cutoffDate = date('Y-m-d H:i:s', strtotime("-{$daysOld} days"));
        $model      = new IssueImageModel();

        $messages = [];
        $messages[] = "=== Cleanup Deleted Issue Images ===";
        $messages[] = "Cutoff date: {$cutoffDate}";

        $this->log("Starting cleanup_deleted_issue_images (cutoff: {$cutoffDate})");

        $toDelete = $model->onlyDeleted()
            ->select('id, uuid, image_path, original_path, deleted_at')
            ->where('deleted_at <', $cutoffDate)
            ->findAll();

        if (empty($toDelete)) {
            $messages[] = "✅ No issue images to hard-delete.";
            $this->log("No issue images found for hard-deletion");
            return ['status' => true, 'messages' => $messages];
        }

        $count        = count($toDelete);
        $deletedFiles = 0;
        $messages[]   = "Found {$count} issue images to hard-delete.";

        foreach ($toDelete as $image) {
            // מחיקת קובץ פיזי - image_path
            foreach (['image_path', 'original_path'] as $field) {
                if (!empty($image[$field])) {
                    $fullPath = FCPATH . $image[$field];
                    if (file_exists($fullPath)) {
                        unlink($fullPath);
                        $deletedFiles++;
                        $this->log("Deleted file: {$fullPath}");
                    }
                }
            }
            $messages[] = "  - [{$image['uuid']}] {$image['image_path']} (deleted: {$image['deleted_at']})";
        }

        $model->builder()
            ->where('deleted_at IS NOT NULL')
            ->where('deleted_at <', $cutoffDate)
            ->delete();

        $messages[] = "✅ Hard-deleted {$count} issue image records, {$deletedFiles} physical files removed.";

        $executionTime = round(microtime(true) - $startTime, 2);
        $this->log("Cleanup issue images completed: {$count} records, {$deletedFiles} files in {$executionTime}s");

        return ['status' => true, 'messages' => $messages];
    }

    /**
     * מחיקה קשה של הקטגוריות שלי שנמחקו רכות
     */
    public function cleanupDeletedMyCategories(int $daysOld = 30): array
    {
        $startTime  = microtime(true);
        $cutoffDate = date('Y-m-d H:i:s', strtotime("-{$daysOld} days"));
        $model      = new MyCategoriesModel();

        $messages = [];
        $messages[] = "=== Cleanup Deleted My Categories ===";
        $messages[] = "Cutoff date: {$cutoffDate}";

        $this->log("Starting cleanup_deleted_my_categories (cutoff: {$cutoffDate})");

        $toDelete = $model->onlyDeleted()
            ->select('id, uuid, deleted_at')
            ->where('deleted_at <', $cutoffDate)
            ->findAll();

        if (empty($toDelete)) {
            $messages[] = "✅ No 'my categories' to hard-delete.";
            $this->log("No my-categories found for hard-deletion");
            return ['status' => true, 'messages' => $messages];
        }

        $count = count($toDelete);
        $messages[] = "Found {$count} my-categories to hard-delete.";

        foreach ($toDelete as $row) {
            $messages[] = "  - [{$row['uuid']}] (deleted: {$row['deleted_at']})";
        }

        $model->builder()
            ->where('deleted_at IS NOT NULL')
            ->where('deleted_at <', $cutoffDate)
            ->delete();

        $messages[] = "✅ Hard-deleted {$count} my-categories.";

        $executionTime = round(microtime(true) - $startTime, 2);
        $this->log("Cleanup my-categories completed: {$count} deleted in {$executionTime}s");

        return ['status' => true, 'messages' => $messages];
    }

    /**
     * מחיקה קשה של כל הישויות שנמחקו רכות
     */
    public function cleanupAll(int $daysOld = 30): array
    {
        $startTime = microtime(true);
        $messages  = [];

        $messages[] = "=== Cleanup All Soft-Deleted Entities (older than {$daysOld} days) ===";
        $this->log("Starting cleanupAll (daysOld={$daysOld})");

        $jobs = [
            'Reports'           => fn() => $this->cleanupDeletedReports($daysOld),
            'Users'             => fn() => $this->cleanupDeletedUsers($daysOld),
            'Report Categories' => fn() => $this->cleanupDeletedReportCategories($daysOld),
            'Issues'            => fn() => $this->cleanupDeletedIssues($daysOld),
            'Issue Images'      => fn() => $this->cleanupDeletedIssueImages($daysOld),
            'My Categories'     => fn() => $this->cleanupDeletedMyCategories($daysOld),
        ];

        foreach ($jobs as $label => $job) {
            $messages[] = "";
            $result = $job();
            $messages = array_merge($messages, $result['messages'] ?? []);
        }

        $executionTime = round(microtime(true) - $startTime, 2);
        $messages[] = "";
        $messages[] = "=== cleanupAll completed in {$executionTime}s ===";
        $this->log("cleanupAll finished in {$executionTime}s");

        return ['status' => true, 'messages' => $messages];
    }
}
