<?php

namespace App\Services;

use App\Models\PdfRecordModel;
use App\Models\UsersModel;

/**
 * PdfQuotaService
 * 
 * Manages PDF generation quota based on organization subscription
 */
class PdfQuotaService
{
    protected PdfRecordModel $pdfRecordModel;
    protected SubscriptionService $subscriptionService;
    protected UsersModel $usersModel;

    public function __construct()
    {
        $this->pdfRecordModel = new PdfRecordModel();
        $this->subscriptionService = new SubscriptionService();
        $this->usersModel = new UsersModel();
    }

    /**
     * Check if organization can generate a PDF
     * Returns array with 'allowed' boolean and 'reason' string
     * 
     * @param int $organizationId
     * @param int|null $userId - Optional user ID to check for free subscription
     */
    public function canOrganizationGeneratePdf(int $organizationId, ?int $userId = null): array
    {
        // Check if user has free subscription (bypass all quota checks)
        if ($userId) {
            $user = $this->usersModel->find($userId);

            if ($user && isset($user['is_free']) && (int)$user['is_free'] === 1) {
                return [
                    'allowed'   => true,
                    'reason'    => 'Free subscription',
                    'remaining' => -1 // -1 indicates unlimited
                ];
            }
        }

        $plan = $this->subscriptionService->getOrganizationPlan($organizationId);

        if (!$plan) {
            // Allow the very first PDF generation per month even without a subscription
            $monthlyCount = $this->pdfRecordModel->getMonthlyCount($organizationId);
            if ($monthlyCount === 0) {
                return [
                    'allowed'   => true,
                    'reason'    => 'First report this month - free trial',
                    'remaining' => 0
                ];
            }

            return [
                'allowed' => false,
                'reason'  => 'No active subscription found'
            ];
        }

        // Check if subscription expired
        if ($this->subscriptionService->isSubscriptionExpired($organizationId)) {
            return [
                'allowed' => false,
                'reason'  => 'Subscription has expired'
            ];
        }

        // 0 = unlimited
        if ($plan['monthly_pdf_limit'] === 0) {
            return [
                'allowed'   => true,
                'reason'    => 'Unlimited plan',
                'remaining' => -1 // -1 indicates unlimited
            ];
        }

        // Check monthly usage
        $monthlyCount = $this->pdfRecordModel->getMonthlyCount($organizationId);
        $remaining = $plan['monthly_pdf_limit'] - $monthlyCount;

        if ($remaining <= 0) {
            return [
                'allowed'   => false,
                'reason'    => 'Monthly PDF limit reached',
                'used'      => $monthlyCount,
                'limit'     => $plan['monthly_pdf_limit'],
                'remaining' => 0
            ];
        }

        return [
            'allowed'   => true,
            'reason'    => 'Within quota',
            'used'      => $monthlyCount,
            'limit'     => $plan['monthly_pdf_limit'],
            'remaining' => $remaining
        ];
    }

    /**
     * Record a PDF generation event
     */
    public function recordPdfGeneration(int $organizationId, ?int $userId = null, ?int $reportId = null, ?string $reportUuid = null, ?string $filePath = null, ?int $fileSize = null): bool
    {
        return $this->pdfRecordModel->recordGeneration(
            $organizationId,
            $userId,
            $reportId,
            $reportUuid,
            $filePath,
            $fileSize
        ) !== false;
    }

    /**
     * Get organization's current PDF usage statistics
     */
    public function getOrganizationPdfUsage(int $organizationId): array
    {
        $plan = $this->subscriptionService->getOrganizationPlan($organizationId);
        $monthlyCount = $this->pdfRecordModel->getMonthlyCount($organizationId);
        $totalCount = $this->pdfRecordModel->getTotalCount($organizationId);

        // If no plan found, return trial (no subscription)
        if (!$plan) {
            return [
                'monthly_count'  => $monthlyCount,
                'total_count'    => $totalCount,
                'monthly_limit'  => 0,
                'is_unlimited'   => false,
                'remaining'      => 0,
                'usage_percent'  => 0,
                'plan_name'      => 'Trial',
                'plan_slug'      => 'trial'
            ];
        }

        $limit = $plan['monthly_pdf_limit'];
        // Unlimited is -1, not 0
        $isUnlimited = $limit === -1;

        return [
            'monthly_count'  => $monthlyCount,
            'total_count'    => $totalCount,
            'monthly_limit'  => $limit,
            'is_unlimited'   => $isUnlimited,
            'remaining'      => $isUnlimited ? -1 : max(0, $limit - $monthlyCount),
            'usage_percent'  => $isUnlimited ? 0 : ($limit > 0 ? round(($monthlyCount / $limit) * 100) : 100),
            'plan_name'      => $plan['name'],
            'plan_slug'      => $plan['slug']
        ];
    }

    /**
     * Get organization's PDF generation history
     */
    public function getOrganizationHistory(int $organizationId, int $limit = 50): array
    {
        return $this->pdfRecordModel->getOrganizationHistory($organizationId, $limit);
    }

    /**
     * Get remaining PDFs for the month
     */
    public function getRemainingPdfs(int $organizationId): int
    {
        $usage = $this->getOrganizationPdfUsage($organizationId);
        return $usage['remaining'];
    }
}
