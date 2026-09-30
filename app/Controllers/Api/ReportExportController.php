<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Models\ReportModel;
use App\Services\ReportExcelExportService;
use Ramsey\Uuid\Uuid;

class ReportExportController extends BaseApiController
{
    private const MAX_REPORTS_PER_EXPORT = 500;

    public function excel()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondUnauthorized();
        }

        $payload = $this->request->getJSON(true) ?? [];
        $reportUuids = $payload['report_uuids'] ?? null;
        if (!is_array($reportUuids)) {
            return $this->respondError('A list of reports must be provided', 400);
        }

        $reportUuids = array_values(array_unique(array_filter(array_map(
            static fn($uuid): string => trim((string) $uuid),
            $reportUuids
        ))));
        if ($reportUuids === []) {
            return $this->respondError('No reports were selected for export', 400);
        }
        if (count($reportUuids) > self::MAX_REPORTS_PER_EXPORT) {
            return $this->respondError('You can export up to 500 reports at a time', 422);
        }
        foreach ($reportUuids as $uuid) {
            if (!Uuid::isValid($uuid)) {
                return $this->respondError('The list of reports is invalid', 400);
            }
        }

        $reports = $this->loadAccessibleReports($reportUuids, $user);
        if (count($reports) !== count($reportUuids)) {
            return $this->respondError('One or more of the reports were not found or you are not allowed to view them', 404);
        }

        $order = array_flip($reportUuids);
        usort($reports, static fn(array $left, array $right): int => $order[$left['uuid']] <=> $order[$right['uuid']]);

        try {
            $assignedUserId = $this->userHasPermission($user, Permissions::VIEW_ALL_ISSUES)
                ? null
                : (int) $user->user_id;
            $export = (new ReportExcelExportService())->export($reports, $assignedUserId);
            register_shutdown_function(static function () use ($export): void {
                if (is_file($export['path'])) {
                    unlink($export['path']);
                }
            });

            return $this->response
                ->download($export['path'], null, true)
                ->setFileName($export['file_name']);
        } catch (\Throwable $error) {
            log_message('error', 'Excel export failed: {message}', ['message' => $error->getMessage()]);
            return $this->respondError('Failed to create the Excel file', 500);
        }
    }

    /**
     * @param string[] $reportUuids
     * @return array<int, array<string, mixed>>
     */
    private function loadAccessibleReports(array $reportUuids, object $user): array
    {
        $query = (new ReportModel())
            ->where('organization_id', (int) $user->organization_id)
            ->where('deleted_at', null)
            ->whereIn('uuid', $reportUuids);

        if (!$this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS)) {
            $assignedReportIds = \Config\Database::connect()->table('report_issues')
                ->select('report_issues.report_id')
                ->join('reports', 'reports.id = report_issues.report_id', 'inner')
                ->where('reports.organization_id', (int) $user->organization_id)
                ->whereIn('reports.uuid', $reportUuids)
                ->where('reports.deleted_at', null)
                ->where('report_issues.assigned_user_id', (int) $user->user_id)
                ->where('report_issues.deleted_at', null)
                ->groupBy('report_issues.report_id')
                ->get()->getResultArray();

            $query->groupStart()->where('user_id', (int) $user->user_id);
            if ($assignedReportIds !== []) {
                $query->orWhereIn('id', array_map('intval', array_column($assignedReportIds, 'report_id')));
            }
            $query->groupEnd();
        }

        return $query->findAll();
    }
}
