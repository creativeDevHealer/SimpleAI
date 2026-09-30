<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Services\IssueAssignmentNotificationService;
use App\Models\ReportModel;
use App\Models\IssueModel;
use App\Models\PdfRecordModel;
use App\Models\ResponseReportModel;
use App\Models\ResponseClaimModel;
use App\Models\ResponseClaimImageModel;

/**
 * SyncController - API endpoints לסנכרון דו-כיווני
 * 
 * Endpoints:
 * - POST /api/sync/reports/delta    → קבלת רשימת שינויים
 * - POST /api/sync/reports/push     → קבלת דוחות מהמכשיר
 * - POST /api/sync/reports/pull     → שליחת דוחות מלאים למכשיר
 * - POST /api/sync/images/upload    → העלאת תמונה
 */
class SyncController extends BaseApiController
{
    protected ReportModel $reportModel;
    protected IssueModel $issueModel;
    protected PdfRecordModel $pdfRecordModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->reportModel = new ReportModel();
        $this->issueModel = new IssueModel();
        $this->pdfRecordModel = new PdfRecordModel();
    }

    private function attachCurrentUserPdfMetadata(array &$reports, int $userId): void
    {
        $records = $this->pdfRecordModel->getLatestByReportIdsForUser(
            array_column($reports, 'id'),
            $userId
        );

        foreach ($reports as &$report) {
            $record = $records[(int) $report['id']] ?? null;
            $report['has_current_user_pdf'] = $record !== null;
            $report['current_user_pdf_record_uuid'] = $record['uuid'] ?? null;
            $report['current_user_pdf_share_url'] = !empty($record['uuid'])
                ? base_url('pdf/shared/' . $record['uuid'])
                : null;
        }
        unset($report);
    }

    private function canViewAllReports($user): bool
    {
        return $this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS);
    }

    private function canViewAllIssues($user): bool
    {
        return $this->userHasPermission($user, Permissions::VIEW_ALL_ISSUES);
    }

    private function assignedReportIds($user): array
    {
        $rows = \Config\Database::connect()->table('report_issues')
            ->select('report_id')
            ->where('assigned_user_id', $user->user_id)
            ->where('deleted_at', null)
            ->groupBy('report_id')
            ->get()
            ->getResultArray();

        return array_map('intval', array_column($rows, 'report_id'));
    }

    private function isValidAssignee($user, $assignedUserId): bool
    {
        if ($assignedUserId === null || $assignedUserId === '') {
            return true;
        }

        $candidate = \Config\Database::connect()->table('users')
            ->select('users.id, organizations.owner_id, organization_roles.slug AS role_slug')
            ->join('organizations', 'organizations.id = users.organization_id')
            ->join('organization_roles', 'organization_roles.id = users.organization_role_id', 'left')
            ->where('users.id', (int) $assignedUserId)
            ->where('users.organization_id', $user->organization_id)
            ->where('users.status', 'active')
            ->where('users.deleted_at', null)
            ->get()
            ->getRowArray();

        return $candidate
            && (int) $candidate['id'] !== (int) ($candidate['owner_id'] ?? 0)
            && ($candidate['role_slug'] ?? null) !== 'org_manager';
    }

    private function applyReportScope($query, $user, string $table = 'reports', bool $allowAssigned = false)
    {
        $query->where("{$table}.organization_id", $user->organization_id);
        if (!$this->canViewAllReports($user)) {
            $query->groupStart()->where("{$table}.user_id", $user->user_id);
            if ($allowAssigned && ($assignedReportIds = $this->assignedReportIds($user))) {
                $query->orWhereIn("{$table}.id", $assignedReportIds);
            }
            $query->groupEnd();
        }

        return $query;
    }

    private function applyDeltaReportScope($query, $user, array $downloadedUuids, string $table = 'reports')
    {
        $query->where("{$table}.organization_id", $user->organization_id);
        $query->groupStart()->where("{$table}.user_id", $user->user_id);
        if ($this->canViewAllReports($user) && !empty($downloadedUuids)) {
            $query->orWhereIn("{$table}.uuid", $downloadedUuids);
        } elseif (!empty($downloadedUuids) && ($assignedReportIds = $this->assignedReportIds($user))) {
            $query->orGroupStart()
                ->whereIn("{$table}.id", $assignedReportIds)
                ->whereIn("{$table}.uuid", $downloadedUuids)
                ->groupEnd();
        }
        $query->groupEnd();

        return $query;
    }

    /**
     * ========================================
     * Delta - קבלת רשימת כל הדוחות לבדיקה מקומית
     * ========================================
     * 
     * Input: { local_uuids: ['uuid1', 'uuid2', ...] } (אופציונלי)
     * Output: { 
     *   all: [{ uuid, id, updated_at, deleted_at }, ...],  // כל הדוחות בשרת
     *   to_download: ['uuid1', 'uuid2'],  // חסרים במכשיר
     *   to_update: ['uuid3', 'uuid4']     // עדכון חדש יותר בשרת
     * }
     * 
     * הגישה הפשוטה:
     * 1. שרת מחזיר רשימת כל הדוחות (uuid, id, updated_at)
     * 2. מכשיר משווה מקומית ומבקש pull למה שחסר/ישן
     */
    public function reportsDelta()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $data = $this->request->getJSON(true);
            $localUuids = $data['local_uuids'] ?? [];  // רשימת UUIDs שיש במכשיר
            $localTimestamps = $data['local_timestamps'] ?? [];  // מפה של uuid => updated_at
            $localPdfRecordUuids = $data['local_pdf_record_uuids'] ?? [];

            // B5: Cursor Pagination (אופציונלי, תאימות לאחור — מופעל רק כש-limit נשלח)
            $limit = isset($data['limit']) ? (int) $data['limit'] : 0;
            $cursor = isset($data['cursor']) ? (int) $data['cursor'] : 0;

            $query = $this->applyDeltaReportScope(
                $this->reportModel->select('uuid, id, updated_at, deleted_at, created_at'),
                $user,
                $localUuids
            );

            if ($limit > 0) {
                $query->where('id >', $cursor)
                    ->orderBy('id', 'ASC')
                    ->limit($limit);
            }

            $reports = $query->findAll();
            $this->attachCurrentUserPdfMetadata($reports, (int) $user->user_id);

            // חישוב סמן לעמוד הבא
            $hasMore = false;
            $nextCursor = $cursor;
            if ($limit > 0 && count($reports) > 0) {
                $nextCursor = (int) $reports[count($reports) - 1]['id'];
                $hasMore = count($reports) === $limit;
            }

            // אם המכשיר שלח את ה-UUIDs שלו, נחשב מה חסר/צריך עדכון
            $toDownload = [];
            $toUpdate = [];

            if (!empty($localUuids)) {
                $serverUuids = array_column($reports, 'uuid');

                // דוחות שחסרים במכשיר
                $toDownload = array_values(array_diff($serverUuids, $localUuids));

                // דוחות שצריכים עדכון (השרת חדש יותר)
                if (!empty($localTimestamps)) {
                    foreach ($reports as $report) {
                        if (isset($localTimestamps[$report['uuid']])) {
                            $serverTime = strtotime($report['updated_at']);
                            $localTime = strtotime($localTimestamps[$report['uuid']]);
                            if ($serverTime > $localTime) {
                                $toUpdate[] = $report['uuid'];
                            }
                        }
                        if (
                            array_key_exists($report['uuid'], $localPdfRecordUuids)
                            && ($localPdfRecordUuids[$report['uuid']] ?: null)
                            !== ($report['current_user_pdf_record_uuid'] ?? null)
                            && !in_array($report['uuid'], $toUpdate, true)
                        ) {
                            $toUpdate[] = $report['uuid'];
                        }
                    }
                }
            }

            return $this->respondSuccess([
                'all' => $reports,
                'to_download' => $toDownload,
                'to_update' => $toUpdate,
                'total' => count($reports),
                'next_cursor' => $nextCursor,
                'has_more' => $hasMore
            ], count($reports) . ' reports in organization');
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * Push - קבלת דוחות מהמכשיר
     * ========================================
     * 
     * Input: { reports: [{ uuid, title, ... }, ...] }
     * Output: { success: true, processed: 10 }
     * 
     * המכשיר שולח דוחות שיש לו שינויים מקומיים
     */
    public function reportsPush()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $data = $this->request->getJSON(true);
            $reports = $data['reports'] ?? [];

            $processed = 0;

            foreach ($reports as $report) {
                // בדיקה אם הדוח קיים (כולל נמחקים)
                $existing = $this->reportModel->withDeleted()->where('uuid', $report['uuid'])->first();

                if ($existing) {
                    $maySyncExisting = (int) $existing['organization_id'] === (int) $user->organization_id
                        && (
                            (int) $existing['user_id'] === (int) $user->user_id
                            || $this->canViewAllReports($user)
                        );
                    if (!$maySyncExisting) {
                        continue;
                    }

                    if (!empty($existing['deleted_at']) && empty($report['deleted_at'])) {
                        continue;
                    }

                    $isDeletion = !empty($report['deleted_at']);
                    $requiredPermission = $isDeletion ? Permissions::DELETE_REPORTS : Permissions::EDIT_REPORTS;
                    if (!$this->userHasPermission($user, $requiredPermission)) {
                        continue;
                    }

                    // בדיקה אם זה מחיקה
                    if ($isDeletion) {
                        // מחיקה רכה - שימוש ב-DB ישירות
                        $db = \Config\Database::connect();
                        $db->table('reports')
                            ->where('id', $existing['id'])
                            ->update([
                                'deleted_at' => $report['deleted_at'],
                                'updated_at' => $report['updated_at'] ?? date('Y-m-d H:i:s')
                            ]);
                        $processed++;
                    } else {
                        // עדכון - רק אם המכשיר עדכן יותר מאוחר
                        $existingTime = strtotime($existing['updated_at']);
                        $deviceTime = strtotime($report['updated_at']);

                        if ($deviceTime > $existingTime) {
                            // המכשיר ניצח → עדכן בשרת
                            $reportUpdateData = [
                                'title' => $report['title'],
                                'file_name' => $report['file_name'],
                                'client_name' => $report['client_name'] ?? null,
                                'claim_number' => $report['claim_number'] ?? null,
                                'phone' => $report['phone'] ?? null,
                                'purpose' => $report['purpose'] ?? null,
                                'address' => $report['address'] ?? null,
                                'visit_date' => $report['visit_date'] ?? null,
                                'revisit_date' => $report['revisit_date'] ?? null,
                                'editor_name' => $report['editor_name'] ?? null,
                                'inspector_name' => $report['inspector_name'] ?? null,
                                'include_testimony' => $report['include_testimony'] ?? false,
                                'testimony_text' => $report['testimony_text'] ?? null,
                                'structure_description' => $report['structure_description'] ?? null,
                                'structure_image' => $report['structure_image'] ?? null,
                                'documents_reviewed' => $report['documents_reviewed'] ?? null,
                                'notes' => $report['notes'] ?? null,
                                'conclusions' => $report['conclusions'] ?? null,
                                'client_signature' => $report['client_signature'] ?? null,
                                'status' => $report['status'] ?? 'draft',
                                'deleted_at' => null, // אפס מחיקה אם חזר
                                'updated_at' => $report['updated_at']
                            ];
                            if (array_key_exists('show_inspector_details', $report)) {
                                $reportUpdateData['show_inspector_details'] = $report['show_inspector_details'];
                            }
                            $this->reportModel->update($existing['id'], $reportUpdateData);
                            $processed++;
                        }
                    }
                } else {
                    if (!$this->userHasPermission($user, Permissions::CREATE_REPORTS)) {
                        continue;
                    }

                    // הכנסה חדשה
                    $newReportData = [
                        'uuid' => $report['uuid'],
                        'organization_id' => $user->organization_id,
                        'user_id' => $user->user_id,
                        'title' => $report['title'],
                        'file_name' => $report['file_name'],
                        'client_name' => $report['client_name'] ?? null,
                        'claim_number' => $report['claim_number'] ?? null,
                        'phone' => $report['phone'] ?? null,
                        'purpose' => $report['purpose'] ?? null,
                        'address' => $report['address'] ?? null,
                        'visit_date' => $report['visit_date'] ?? null,
                        'revisit_date' => $report['revisit_date'] ?? null,
                        'editor_name' => $report['editor_name'] ?? null,
                        'inspector_name' => $report['inspector_name'] ?? null,
                        'include_testimony' => $report['include_testimony'] ?? false,
                        'testimony_text' => $report['testimony_text'] ?? null,
                        'structure_description' => $report['structure_description'] ?? null,
                        'structure_image' => $report['structure_image'] ?? null,
                        'documents_reviewed' => $report['documents_reviewed'] ?? null,
                        'notes' => $report['notes'] ?? null,
                        'conclusions' => $report['conclusions'] ?? null,
                        'client_signature' => $report['client_signature'] ?? null,
                        'status' => $report['status'] ?? 'draft',
                        'created_at' => $report['created_at'] ?? date('Y-m-d H:i:s'),
                        'updated_at' => $report['updated_at']
                    ];
                    if (array_key_exists('show_inspector_details', $report)) {
                        $newReportData['show_inspector_details'] = $report['show_inspector_details'];
                    }
                    $this->reportModel->insert($newReportData);
                    $processed++;
                }
            }

            return $this->respondSuccess(
                ['processed' => $processed],
                "$processed reports processed"
            );
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * Pull - שליחת דוחות מלאים למכשיר
     * ========================================
     * 
     * Input: { uuids: ['uuid1', 'uuid2', ...] }
     * Output: [{ uuid, title, ... }, ...]
     * 
     * המכשיר מבקש דוחות ספציפיים שהשרת עדכן
     */
    public function reportsPull()
    {
        try {
            $user = $this->checkToken();
            if (!$user) {
                return $this->respondError('Unauthorized', 401);
            }

            $json = $this->request->getJSON(true);
            $uuids = $json['uuids'] ?? [];

            if (empty($uuids)) {
                return $this->respondSuccess([], 'No UUIDs provided');
            }

            $query = $this->applyReportScope($this->reportModel, $user, 'reports', true);
            $reports = $query->whereIn('uuid', $uuids)->findAll();
            $this->attachCurrentUserPdfMetadata($reports, (int) $user->user_id);

            return $this->respondSuccess(
                $reports,
                count($reports) . ' reports retrieved'
            );
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * Issues Delta - קבלת רשימת כל התקלות לבדיקה מקומית
     * ========================================
     */
    public function issuesDelta()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $data = $this->request->getJSON(true);
            $localUuids = $data['local_uuids'] ?? [];
            $reportUuids = $data['report_uuids'] ?? []; // UUIDs של דוחות במכשיר

            // B5: Cursor Pagination (אופציונלי, תאימות לאחור — מופעל רק כש-limit נשלח)
            $limit = isset($data['limit']) ? (int) $data['limit'] : 0;
            $cursor = isset($data['cursor']) ? (int) $data['cursor'] : 0;

            // B3: JOIN על report_uuid בלבד (לאחר migration שמילא report_uuid)
            $db = \Config\Database::connect();
            $builder = $db->table('report_issues')
                ->select('report_issues.uuid, report_issues.id, report_issues.report_uuid, report_issues.updated_at, report_issues.deleted_at, report_issues.created_at, report_issues.category_id')
                ->join('reports', 'reports.uuid = report_issues.report_uuid')
                ->where('report_issues.deleted_at IS NULL');
            $this->applyDeltaReportScope($builder, $user, $reportUuids);

            // אם יש רשימת דוחות - סנן רק אותם
            if (!empty($reportUuids)) {
                $builder->whereIn('report_issues.report_uuid', $reportUuids);
            }

            if ($limit > 0) {
                $builder->where('report_issues.id >', $cursor)
                    ->limit($limit);
            }

            // תמיד ממוין לפי id ASC — מבטיח סדר עקבי בין delta ובין pull
            $builder->orderBy('report_issues.id', 'ASC');

            $issues = $builder->get()->getResultArray();

            // חישוב סמן לעמוד הבא
            $hasMore = false;
            $nextCursor = $cursor;
            if ($limit > 0 && count($issues) > 0) {
                $nextCursor = (int) $issues[count($issues) - 1]['id'];
                $hasMore = count($issues) === $limit;
            }

            // חישוב מה חסר/צריך עדכון
            $toDownload = [];
            $toUpdate = [];

            if (!empty($localUuids)) {
                $serverUuids = array_column($issues, 'uuid');
                $toDownload = array_values(array_diff($serverUuids, $localUuids));

                if (!empty($data['local_timestamps'])) {
                    foreach ($issues as $issue) {
                        if (isset($data['local_timestamps'][$issue['uuid']])) {
                            $serverTime = strtotime($issue['updated_at']);
                            $localTime = strtotime($data['local_timestamps'][$issue['uuid']]);
                            if ($serverTime > $localTime) {
                                $toUpdate[] = $issue['uuid'];
                            }
                        }
                    }
                }
            }

            return $this->respondSuccess([
                'all' => $issues,
                'to_download' => $toDownload,
                'to_update' => $toUpdate,
                'total' => count($issues),
                'next_cursor' => $nextCursor,
                'has_more' => $hasMore
            ], count($issues) . ' issues in organization');
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * Issues Push - קבלת תקלות מהמכשיר
     * ========================================
     */
    public function issuesPush()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);
        if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden('You do not have permission to edit reports');
        }

        try {
            $data = $this->request->getJSON(true);
            $issues = $data['issues'] ?? [];

            $defectModel = model('IssueDefectModel');
            $standardModel = model('IssueStandardModel');
            $imageModel = model('IssueImageModel');

            $processed = 0;
            $errors = [];

            // B2: Batch-load (reads בלבד) — מניעת N+1 בלולאת ה-Push.
            // טוענים מראש את התקלות הקיימות ואת הדוחות לפי UUID, במקום שאילתה לכל תקלה.
            $db = \Config\Database::connect();

            $issueUuids = array_values(array_filter(array_column($issues, 'uuid')));
            $reportUuidsFromPush = array_values(array_unique(array_filter(
                array_map(fn($i) => $i['report_uuid'] ?? null, $issues)
            )));

            $existingIssuesByUuid = [];
            if (!empty($issueUuids)) {
                $rows = $db->table('report_issues')
                    ->whereIn('uuid', $issueUuids)
                    ->get()
                    ->getResultArray();
                foreach ($rows as $row) {
                    $existingIssuesByUuid[$row['uuid']] = $row;
                    if (!empty($row['report_uuid'])) {
                        $reportUuidsFromPush[] = $row['report_uuid'];
                    }
                }
            }
            $reportUuidsFromPush = array_values(array_unique($reportUuidsFromPush));

            $reportsByUuid = [];
            if (!empty($reportUuidsFromPush)) {
                $reportQuery = $db->table('reports')->whereIn('uuid', $reportUuidsFromPush);
                $this->applyReportScope($reportQuery, $user, 'reports', true);
                $rows = $reportQuery->get()->getResultArray();
                foreach ($rows as $row) {
                    $reportsByUuid[$row['uuid']] = $row;
                }
            }

            foreach ($issues as $issue) {
                try {
                    if (
                        isset($issue['control_status'])
                        && !in_array($issue['control_status'], ['valid', 'invalid', 'needs-improvement', 'not-relevant', 'not-display'], true)
                    ) {
                        $errors[] = ['uuid' => $issue['uuid'] ?? null, 'error' => 'Invalid control status'];
                        continue;
                    }

                    if (
                        $this->canViewAllIssues($user)
                        && array_key_exists('assigned_user_id', $issue)
                        && !$this->isValidAssignee($user, $issue['assigned_user_id'])
                    ) {
                        $errors[] = ['uuid' => $issue['uuid'] ?? null, 'error' => 'Invalid organization assignee'];
                        continue;
                    }

                    // B2: שימוש במפה שנטענה מראש במקום שאילתה לכל תקלה (כולל נמחקים)
                    $existing = $existingIssuesByUuid[$issue['uuid']] ?? null;
                    $issueId = null;
                    $reportUuid = $existing['report_uuid'] ?? ($issue['report_uuid'] ?? null);
                    $report = $reportUuid ? ($reportsByUuid[$reportUuid] ?? null) : null;

                    if (!$report || ($existing && !empty($issue['report_uuid']) && $issue['report_uuid'] !== $reportUuid)) {
                        $errors[] = [
                            'uuid' => $issue['uuid'] ?? null,
                            'error' => 'Report not found or unauthorized',
                        ];
                        continue;
                    }

                    if (
                        $existing && !$this->canViewAllIssues($user)
                        && (int) ($existing['assigned_user_id'] ?? 0) !== (int) $user->user_id
                    ) {
                        $errors[] = [
                            'uuid' => $issue['uuid'] ?? null,
                            'error' => 'Issue not assigned to current user',
                        ];
                        continue;
                    }

                    if ($existing) {
                        $issueId = $existing['id'];

                        // עדכון
                        if (!empty($issue['deleted_at'])) {
                            // מחיקה רכה - שימוש ב-DB ישירות כדי לעדכן גם נמחקים
                            $db->table('report_issues')
                                ->where('id', $existing['id'])
                                ->update([
                                    'deleted_at' => $issue['deleted_at'],
                                    'updated_at' => $issue['updated_at'] ?? date('Y-m-d H:i:s')
                                ]);
                        } else {
                            // מציאת category_id לפי category_uuid או category_name
                            $categoryId = null;
                            $reportId = $report ? $report['id'] : $existing['report_id'];

                            if (!empty($issue['category_uuid'])) {
                                // חיפוש לפי UUID (המדויק ביותר)
                                $reportCategoryModel = model('ReportCategoryModel');
                                $category = $reportCategoryModel
                                    ->where('uuid', $issue['category_uuid'])
                                    ->where('deleted_at', null)
                                    ->first();

                                if ($category) {
                                    $categoryId = $category['id'];
                                } elseif (!empty($issue['category_name'])) {
                                    // UUID לא נמצא - חפש קטגוריה פעילה לפי שם
                                    $byName = $reportCategoryModel
                                        ->where('report_id', $reportId)
                                        ->where('name', $issue['category_name'])
                                        ->where('deleted_at', null)
                                        ->first();

                                    if ($byName) {
                                        // משתמשים בקטגוריה פעילה קיימת; לא משנים UUID
                                        $categoryId = $byName['id'];
                                    } else {
                                        // לא קיימת קטגוריה פעילה בשם זה - צור חדשה
                                        $categoryId = $reportCategoryModel->insert([
                                            'uuid'       => $issue['category_uuid'],
                                            'report_id'  => $reportId,
                                            'report_uuid' => $issue['report_uuid'] ?? null,
                                            'name'       => $issue['category_name'],
                                            'icon'       => $issue['category_icon'] ?? null,
                                            'color'      => $issue['category_color'] ?? null,
                                        ]);
                                        log_message('info', "[Sync] Created report category from device UUID: {$issue['category_uuid']} name: {$issue['category_name']}");
                                    }
                                }
                            } elseif (!empty($issue['category_name'])) {
                                // אין UUID - חפש לפי שם
                                $reportCategoryModel = model('ReportCategoryModel');
                                $byName = $reportCategoryModel
                                    ->where('report_id', $reportId)
                                    ->where('name', $issue['category_name'])
                                    ->where('deleted_at', null)
                                    ->first();

                                if ($byName) {
                                    $categoryId = $byName['id'];
                                } else {
                                    $categoryId = $reportCategoryModel->insert([
                                        'uuid'       => \Ramsey\Uuid\Uuid::uuid4()->toString(),
                                        'report_id'  => $reportId,
                                        'report_uuid' => $issue['report_uuid'] ?? null,
                                        'name'       => $issue['category_name'],
                                        'icon'       => $issue['category_icon'] ?? null,
                                    ]);
                                    log_message('info', "[Sync] Created report category by name: {$issue['category_name']}");
                                }
                            }

                            // אם לא נמצאה / נוצרה קטגוריה - שמור category_id קיים
                            if (!$categoryId) {
                                $categoryId = $existing['category_id'];
                            }

                            // שימוש ב-DB builder ישירות (לא Model) כדי לשמור את updated_at של הלקוח
                            // IssueModel::$useTimestamps=true דורס את updated_at עם זמן השרת
                            $db = \Config\Database::connect();
                            $db->table('report_issues')
                                ->where('id', $existing['id'])
                                ->update([
                                    'category_id' => $categoryId,
                                    'name' => $issue['name'] ?? null,
                                    'recommendation' => $issue['recommendation'] ?? null,
                                    'location' => $issue['location'] ?? null,
                                    'custom_standard' => $issue['custom_standard'] ?? null,
                                    'has_cost' => $issue['has_cost'] ?? false,
                                    'price_per_unit' => $issue['price_per_unit'] ?? 0,
                                    'quantity' => $issue['quantity'] ?? 1,
                                    'unit' => $issue['unit'] ?? 'יחידה',
                                    'status' => $issue['status'] ?? 'not-handled',
                                    'control_status' => $issue['control_status'] ?? ($existing['control_status'] ?? 'not-display'),
                                    'assigned_user_id' => $this->canViewAllIssues($user)
                                        ? (!empty($issue['assigned_user_id']) ? (int) $issue['assigned_user_id'] : null)
                                        : ($existing['assigned_user_id'] ?? null),
                                    // Drag & Drop: preserve existing order when client omits the field (older apps)
                                    'display_order' => array_key_exists('display_order', $issue)
                                        ? (int) $issue['display_order']
                                        : ($existing['display_order'] ?? 0),
                                    'updated_at' => $issue['updated_at'] ?? date('Y-m-d H:i:s')
                                ]);

                            $newAssigneeId = $this->canViewAllIssues($user)
                                ? (int) ($issue['assigned_user_id'] ?? 0)
                                : (int) ($existing['assigned_user_id'] ?? 0);
                            if ($newAssigneeId !== (int) ($existing['assigned_user_id'] ?? 0)) {
                                $db->table('report_issues')->where('id', $existing['id'])->update([
                                    'assignment_email_queued_at' => null,
                                    'assignment_email_sent_at' => null,
                                ]);
                            }
                        }
                        $processed++;
                    } else {
                        // יצירה חדשה - צריך למצוא report_id
                        $reportId = $report ? $report['id'] : null;

                        if ($reportId) {
                            // מציאת category_id לפי category_uuid (מטבלת report_categories)
                            $categoryId = null;
                            $reportCategoryModel = model('ReportCategoryModel');

                            if (!empty($issue['category_uuid'])) {
                                // חיפוש לפי UUID (המדויק ביותר)
                                $category = $reportCategoryModel
                                    ->where('uuid', $issue['category_uuid'])
                                    ->where('deleted_at', null)
                                    ->first();

                                if ($category) {
                                    $categoryId = $category['id'];
                                } elseif (!empty($issue['category_name'])) {
                                    // UUID לא נמצא - חפש קטגוריה פעילה לפי שם
                                    $byName = $reportCategoryModel
                                        ->where('report_id', $reportId)
                                        ->where('name', $issue['category_name'])
                                        ->where('deleted_at', null)
                                        ->first();

                                    if ($byName) {
                                        // משתמשים בקטגוריה פעילה קיימת; לא משנים UUID
                                        $categoryId = $byName['id'];
                                    } else {
                                        // לא קיימת קטגוריה פעילה בשם זה - צור חדשה
                                        $categoryId = $reportCategoryModel->insert([
                                            'uuid'       => $issue['category_uuid'],
                                            'report_id'  => $reportId,
                                            'report_uuid' => $issue['report_uuid'],
                                            'name'       => $issue['category_name'],
                                            'icon'       => $issue['category_icon'] ?? null,
                                            'color'      => $issue['category_color'] ?? null,
                                        ]);
                                        log_message('info', "[Sync] Created report category from device UUID: {$issue['category_uuid']} name: {$issue['category_name']} for report_id: {$reportId}");
                                    }
                                }
                            } elseif (!empty($issue['category_name'])) {
                                // אין UUID - חפש לפי שם
                                $byName = $reportCategoryModel
                                    ->where('report_id', $reportId)
                                    ->where('name', $issue['category_name'])
                                    ->where('deleted_at', null)
                                    ->first();

                                if ($byName) {
                                    $categoryId = $byName['id'];
                                } else {
                                    $categoryId = $reportCategoryModel->insert([
                                        'uuid'       => \Ramsey\Uuid\Uuid::uuid4()->toString(),
                                        'report_id'  => $reportId,
                                        'report_uuid' => $issue['report_uuid'],
                                        'name'       => $issue['category_name'],
                                        'icon'       => $issue['category_icon'] ?? null,
                                        'color'      => $issue['category_color'] ?? null,
                                    ]);
                                    log_message('info', "[Sync] Created report category by name: {$issue['category_name']} for report_id: {$reportId}");
                                }
                            }

                            $insertData = [
                                'uuid' => $issue['uuid'],
                                'report_id' => $reportId,
                                'report_uuid' => $issue['report_uuid'],
                                'category_id' => $categoryId,
                                'name' => $issue['name'] ?? null,
                                'recommendation' => $issue['recommendation'] ?? null,
                                'location' => $issue['location'] ?? null,
                                'custom_standard' => $issue['custom_standard'] ?? null,
                                'has_cost' => $issue['has_cost'] ?? false,
                                'price_per_unit' => $issue['price_per_unit'] ?? 0,
                                'quantity' => $issue['quantity'] ?? 1,
                                'unit' => $issue['unit'] ?? 'יחידה',
                                'status' => $issue['status'] ?? 'not-handled',
                                'control_status' => $issue['control_status'] ?? 'not-display',
                                'assigned_user_id' => $this->canViewAllIssues($user)
                                    ? (!empty($issue['assigned_user_id']) ? (int) $issue['assigned_user_id'] : null)
                                    : null,
                                'display_order' => $issue['display_order'] ?? 0,
                                'created_at' => $issue['created_at'] ?? date('Y-m-d H:i:s'),
                                'updated_at' => $issue['updated_at'] ?? date('Y-m-d H:i:s'),
                                'deleted_at' => $issue['deleted_at'] ?? null, // חשוב! תמיכה בתקלות מחוקות
                            ];

                            $issueId = $this->issueModel->insert($insertData);
                            $processed++;
                        } else {
                            $errors[] = "Report not found for issue {$issue['uuid']}";
                            continue;
                        }
                    }

                    // סנכרון defects, standards, images (רק אם יש issueId ואין מחיקה)
                    if ($issueId && empty($issue['deleted_at'])) {
                        // === Defects ===
                        if (!empty($issue['defects']) && is_array($issue['defects'])) {
                            $db = \Config\Database::connect();

                            foreach ($issue['defects'] as $defect) {
                                // בדיקה אם הליקוי קיים
                                if (!empty($defect['uuid'])) {
                                    $existingDefect = $db->table('issue_defects')
                                        ->where('uuid', $defect['uuid'])
                                        ->get()
                                        ->getRowArray();

                                    if ($existingDefect) {
                                        // ליקוי קיים - עדכן (כולל מחיקה רכה)
                                        if (!empty($defect['deleted_at'])) {
                                            $db->table('issue_defects')
                                                ->where('uuid', $defect['uuid'])
                                                ->update([
                                                    'deleted_at' => $defect['deleted_at'],
                                                    'updated_at' => date('Y-m-d H:i:s')
                                                ]);
                                        } else {
                                            // עדכון רגיל
                                            $db->table('issue_defects')
                                                ->where('uuid', $defect['uuid'])
                                                ->update([
                                                    'description' => $defect['description'],
                                                    'deleted_at' => null,
                                                    'updated_at' => date('Y-m-d H:i:s')
                                                ]);
                                        }
                                        continue;
                                    }
                                }

                                // ליקוי חדש - דלג אם נמחק
                                if (!empty($defect['deleted_at'])) {
                                    continue;
                                }

                                // ליקוי חדש - צור
                                if (!empty($defect['description'])) {
                                    $defectModel->insert([
                                        'uuid' => $defect['uuid'] ?? \Ramsey\Uuid\Uuid::uuid4()->toString(),
                                        'issue_id' => $issueId,
                                        'description' => $defect['description'],
                                    ]);
                                }
                            }
                        }

                        // === Standards ===
                        if (!empty($issue['standards']) && is_array($issue['standards'])) {
                            log_message('info', '[Standards Sync] Processing ' . count($issue['standards']) . ' standards for issue ' . $issue['uuid']);

                            foreach ($issue['standards'] as $standard) {
                                log_message('info', '[Standards Sync] Standard UUID: ' . ($standard['uuid'] ?? 'NO_UUID') . ', standard_uuid: ' . ($standard['standard_uuid'] ?? 'NO_STANDARD_UUID') . ', deleted_at: ' . ($standard['deleted_at'] ?? 'NULL'));

                                // אם יש UUID - בדוק אם התקן כבר קיים
                                if (!empty($standard['uuid'])) {
                                    $existingStandard = $db->table('issue_standards')
                                        ->where('uuid', $standard['uuid'])
                                        ->get()
                                        ->getRowArray();

                                    log_message('info', '[Standards Sync] Existing standard found: ' . ($existingStandard ? 'YES' : 'NO'));

                                    if ($existingStandard) {
                                        // תקן קיים - בדוק אם יש מחיקה לעדכן
                                        if (!empty($standard['deleted_at'])) {
                                            log_message('info', '[Standards Sync] ⚠️ UPDATING SOFT DELETE for standard ' . $standard['uuid'] . ' with deleted_at: ' . $standard['deleted_at']);

                                            // עדכון מחיקה רכה
                                            $result = $db->table('issue_standards')
                                                ->where('uuid', $standard['uuid'])
                                                ->update([
                                                    'deleted_at' => $standard['deleted_at'],
                                                    'updated_at' => date('Y-m-d H:i:s')
                                                ]);

                                            log_message('info', '[Standards Sync] ✅ Update result: ' . ($result ? 'SUCCESS' : 'FAILED') . ', affected rows: ' . $db->affectedRows());
                                        } else {
                                            log_message('info', '[Standards Sync] Standard exists, no deleted_at - skipping');
                                        }
                                        // אם אין deleted_at - התקן כבר קיים, לא צריך לעשות כלום
                                        continue;
                                    }
                                }

                                // תקן חדש - דלג אם נמחק או אין Base64
                                if (!empty($standard['deleted_at'])) {
                                    continue; // לא יוצרים תקן חדש שכבר מחוק
                                }

                                // אם אין Base64 - לא ניתן ליצור תקן חדש
                                if (empty($standard['standard_image']) || strpos($standard['standard_image'], 'data:image') !== 0) {
                                    continue;
                                }

                                // יש Base64 - תקן חדש, צריך ליצור
                                $base64 = preg_replace('#^data:image/\w+;base64,#i', '', $standard['standard_image']);
                                $imageData = base64_decode($base64);

                                if ($imageData) {
                                    // כיווץ התמונה לפני שמירה
                                    $imageData = $this->compressImageData($imageData, 1200, 75);

                                    $standardUuid = !empty($standard['uuid']) ? $standard['uuid'] : \Ramsey\Uuid\Uuid::uuid4()->toString();
                                    $filename = $standardUuid . '.jpg';
                                    $uploadPath = FCPATH . 'uploads/standards/';

                                    if (!is_dir($uploadPath)) {
                                        mkdir($uploadPath, 0755, true);
                                    }

                                    file_put_contents($uploadPath . $filename, $imageData);
                                    $standardImage = '/uploads/standards/' . $filename;

                                    $standardModel->insert([
                                        'uuid' => $standardUuid,
                                        'issue_id' => $issueId,
                                        'standard_uuid' => $standard['standard_uuid'] ?? null, // UUID של התקן הגלובלי
                                        'standard_image' => $standardImage,
                                    ]);

                                    log_message('info', '[Standards Sync] ✅ Created new standard with UUID: ' . $standardUuid . ', standard_uuid: ' . ($standard['standard_uuid'] ?? 'NULL'));
                                }
                            }
                        }

                        // === Images (מטא-דאטא בלבד — קבצים מועלים ב-uploadIssueImage) ===
                        // issuesPush מקבל רק: uuid, deleted_at, caption, is_edited, display_order
                        // ללא image_base64 / original_path — חוסך bandwidth ומונע 20s push
                        if (!empty($issue['images']) && is_array($issue['images'])) {
                            foreach ($issue['images'] as $image) {
                                if (empty($image['uuid'])) continue;

                                $existingImage = $db->table('issue_images')
                                    ->where('uuid', $image['uuid'])
                                    ->get()
                                    ->getRowArray();

                                if ($existingImage) {
                                    // רשומה קיימת — עדכון מחיקה רכה או caption
                                    if (!empty($image['deleted_at'])) {
                                        $db->table('issue_images')
                                            ->where('uuid', $image['uuid'])
                                            ->update([
                                                'deleted_at' => $image['deleted_at'],
                                                'updated_at' => date('Y-m-d H:i:s'),
                                            ]);
                                    } else {
                                        $updateData = [
                                            'caption'    => $image['caption'] ?? '',
                                            'updated_at' => date('Y-m-d H:i:s'),
                                        ];
                                        $db->table('issue_images')
                                            ->where('uuid', $image['uuid'])
                                            ->update($updateData);
                                    }
                                } else {
                                    // רשומה חדשה — יצירת placeholder (הקובץ יגיע ב-uploadIssueImage)
                                    if (empty($image['deleted_at'])) {
                                        $db->table('issue_images')->insert([
                                            'uuid'          => $image['uuid'],
                                            'issue_id'      => $issueId,
                                            'image_path'    => null, // יתעדכן ע"י uploadIssueImage
                                            'is_edited'     => !empty($image['is_edited']) ? 1 : 0,
                                            'caption'       => $image['caption'] ?? '',
                                            'image_type'    => $image['image_type'] ?? 'photo',
                                            'created_at'    => date('Y-m-d H:i:s'),
                                            'updated_at'    => date('Y-m-d H:i:s'),
                                        ]);
                                    }
                                }
                            }
                        }

                        $savedIssue = $db->table('report_issues')
                            ->select('assigned_user_id')
                            ->where('id', $issueId)
                            ->get()
                            ->getRowArray();
                        if (!empty($savedIssue['assigned_user_id'])) {
                            (new IssueAssignmentNotificationService())->dispatch(
                                (int) $issueId,
                                (int) $savedIssue['assigned_user_id']
                            );
                        }
                    }
                } catch (\Exception $e) {
                    $errors[] = "Issue {$issue['uuid']}: " . $e->getMessage();
                }
            }

            return $this->respondSuccess(
                ['processed' => $processed, 'errors' => $errors],
                "$processed issues processed" . (count($errors) > 0 ? ", " . count($errors) . " errors" : "")
            );
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * Issues Pull - שליחת תקלות מלאות למכשיר
     * ========================================
     */
    public function issuesPull()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $json = $this->request->getJSON(true);
            $uuids = $json['uuids'] ?? [];
            $reportUuid = $json['report_uuid'] ?? null; // A9: סינון אופציונלי לדוח בודד (on-demand download)

            if (empty($uuids)) {
                return $this->respondSuccess([], 'No UUIDs provided');
            }

            // שליפת תקלות מלאות עם סינון לפי ארגון, משתמש + קטגוריה
            // B3: JOIN על report_uuid בלבד (לאחר migration שמילא report_uuid)
            $db = \Config\Database::connect();
            $builder = $db->table('report_issues')
                ->select('report_issues.*, report_categories.uuid as category_uuid, report_categories.name as category_name, report_categories.icon as category_icon')
                ->join('reports', 'reports.uuid = report_issues.report_uuid')
                ->join('report_categories', 'report_categories.id = report_issues.category_id', 'left')
                ->whereIn('report_issues.uuid', $uuids);
            $this->applyReportScope($builder, $user, 'reports', true);
            if (!$this->canViewAllIssues($user)) {
                $builder->where('report_issues.assigned_user_id', $user->user_id);
            }

            // A9: אם הועבר report_uuid — צמצם לתקלות של אותו דוח בלבד
            if (!empty($reportUuid)) {
                $builder->where('report_issues.report_uuid', $reportUuid);
            }

            // תמיד ממוין לפי id ASC כדי שהמכשיר יקבל תקלות בסדר יצירה
            $issues = $builder->orderBy('report_issues.id', 'ASC')->get()->getResultArray();

            // B1: Batch loading של defects/standards/images — מניעת N+1
            // במקום 3 שאילתות לכל תקלה, מבצעים 3 שאילתות בלבד עם WHERE issue_id IN (...)
            $issueIds = array_column($issues, 'id');

            $defectsByIssue = [];
            $standardsByIssue = [];
            $imagesByIssue = [];

            if (!empty($issueIds)) {
                $defects = $db->table('issue_defects')
                    ->whereIn('issue_id', $issueIds)
                    ->get()
                    ->getResultArray();
                foreach ($defects as $row) {
                    $defectsByIssue[$row['issue_id']][] = $row;
                }

                $standards = $db->table('issue_standards')
                    ->whereIn('issue_id', $issueIds)
                    ->get()
                    ->getResultArray();
                foreach ($standards as $row) {
                    $standardsByIssue[$row['issue_id']][] = $row;
                }

                $images = $db->table('issue_images')
                    ->whereIn('issue_id', $issueIds)
                    ->where('issue_images.deleted_at IS NULL')
                    ->get()
                    ->getResultArray();
                foreach ($images as $row) {
                    $imagesByIssue[$row['issue_id']][] = $row;
                }
            }

            foreach ($issues as &$issue) {
                $issue['defects'] = $defectsByIssue[$issue['id']] ?? [];
                $issue['standards'] = $standardsByIssue[$issue['id']] ?? [];
                $issue['images'] = $imagesByIssue[$issue['id']] ?? [];
            }
            unset($issue);

            return $this->respondSuccess(
                $issues,
                count($issues) . ' issues retrieved'
            );
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * העלאת תמונה
     * ========================================
     * 
     * Input: { uuid, base64, issue_uuid, description }
     * Output: { url: 'https://...' }
     */
    public function uploadImage()
    {
        try {
            $user = $this->checkToken();
            if (!$user) {
                return $this->respondError('Unauthorized', 401);
            }
            if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
                return $this->respondForbidden('You do not have permission to edit reports');
            }

            $json = $this->request->getJSON(true);

            $uuid = $json['uuid'] ?? null;
            $base64 = $json['base64'] ?? null;
            $issueUuid = $json['issue_uuid'] ?? null;
            $description = $json['description'] ?? '';

            if (!$uuid || !$base64 || !$issueUuid) {
                return $this->respondError('Missing required fields', 400);
            }

            // המרה מ-Base64 לקובץ
            $imageData = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $base64));

            // שמירת קובץ
            $filename = $uuid . '.jpg';
            $uploadPath = FCPATH . 'uploads/issues/';

            // יצירת תיקייה אם לא קיימת
            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            $path = $uploadPath . $filename;
            file_put_contents($path, $imageData);

            // URL מלא
            $url = base_url('uploads/issues/' . $filename);

            // אימות בעלות על התקלה (JOIN עם reports)
            $db = \Config\Database::connect();
            $issueExists = $db->table('report_issues')
                ->select('report_issues.id')
                ->join('reports', 'reports.id = report_issues.report_id OR reports.uuid = report_issues.report_uuid', 'left')
                ->where('report_issues.uuid', $issueUuid);
            $this->applyReportScope($issueExists, $user, 'reports', true);
            if (!$this->canViewAllIssues($user)) {
                $issueExists->where('report_issues.assigned_user_id', $user->user_id);
            }
            $issueExists = $issueExists->get()->getRowArray();

            if (!$issueExists) {
                return $this->respondError('Issue not found or unauthorized', 404);
            }

            return $this->respondSuccess(
                ['url' => $url],
                'Image uploaded successfully'
            );
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * פרופיל משתמש
     * ========================================
     */
    public function userProfile()
    {
        try {
            $user = $this->checkToken();
            if (!$user) {
                return $this->respondError('Unauthorized', 401);
            }

            $userModel = model('UserModel');
            $userData = $userModel->find($user->user_id);

            if (!$userData) {
                return $this->respondError('User not found', 404);
            }

            // קבלת מנוי
            $subscriptionModel = model('SubscriptionModel');
            $subscription = $subscriptionModel
                ->where('user_id', $user->user_id)
                ->first();

            return $this->respondSuccess([
                'user' => $userData,
                'subscription' => $subscription
            ]);
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * Hard Delete - מחיקה קשה של דוחות ישנים
     * ========================================
     * 
     * מוחק פיזית דוחות שסומנו כמחוקים (deleted_at) לפני X ימים
     * נקרא על ידי Cron Job או Admin
     * 
     * Input: { days_old: 30 } (ברירת מחדל: 30 יום)
     * Output: { deleted: 5 }
     */
    public function cleanupDeleted()
    {
        try {
            $user = $this->checkToken();
            if (!$user) {
                return $this->respondError('Unauthorized', 401);
            }

            // רק Admin יכול למחוק
            if ($user->role !== 'admin') {
                return $this->respondError('Admin access required', 403);
            }

            $json = $this->request->getJSON(true);
            $daysOld = $json['days_old'] ?? 30;

            $cutoffDate = date('Y-m-d H:i:s', strtotime("-{$daysOld} days"));

            // מחיקה פיזית של דוחות שנמחקו לפני X ימים
            $deleted = $this->reportModel
                ->where('organization_id', $user->organization_id)
                ->where('deleted_at IS NOT NULL')
                ->where('deleted_at <', $cutoffDate)
                ->delete();

            // ספירת כמה נמחקו
            $count = $this->reportModel->db->affectedRows();

            return $this->respondSuccess(
                ['deleted' => $count, 'cutoff_date' => $cutoffDate],
                "$count reports permanently deleted (older than $daysOld days)"
            );
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * Soft Delete - מחיקה רכה של דוח
     * ========================================
     * 
     * Input: { uuid: 'report-uuid' }
     * מסמן דוח כמחוק (deleted_at = now)
     * הדוח יסונכרן לכל המכשירים ויימחק מקומית
     */
    public function deleteReport()
    {
        try {
            $user = $this->checkToken();
            if (!$user) {
                return $this->respondError('Unauthorized', 401);
            }
            if (!$this->userHasPermission($user, Permissions::DELETE_REPORTS)) {
                return $this->respondForbidden('You do not have permission to delete reports');
            }

            $json = $this->request->getJSON(true);
            $uuid = $json['uuid'] ?? null;

            if (!$uuid) {
                return $this->respondError('UUID is required', 400);
            }

            $report = $this->applyReportScope($this->reportModel, $user)
                ->where('uuid', $uuid)
                ->first();

            if (!$report) {
                return $this->respondError('Report not found', 404);
            }

            // Soft delete - סימון כמחוק
            $now = date('Y-m-d H:i:s');
            $this->reportModel->update($report['id'], [
                'deleted_at' => $now,
                'updated_at' => $now  // חשוב! כדי שהסנכרון יתפוס את השינוי
            ]);

            return $this->respondSuccess(
                ['uuid' => $uuid, 'deleted_at' => $now],
                'Report marked as deleted'
            );
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * Restore - שחזור דוח שנמחק
     * ========================================
     * 
     * Input: { uuid: 'report-uuid' }
     * מבטל מחיקה רכה (deleted_at = null)
     */
    public function restoreReport()
    {
        try {
            $user = $this->checkToken();
            if (!$user) {
                return $this->respondError('Unauthorized', 401);
            }
            if (!$this->userHasPermission($user, Permissions::DELETE_REPORTS)) {
                return $this->respondForbidden('You do not have permission to restore reports');
            }

            $json = $this->request->getJSON(true);
            $uuid = $json['uuid'] ?? null;

            if (!$uuid) {
                return $this->respondError('UUID is required', 400);
            }

            $report = $this->applyReportScope($this->reportModel->withDeleted(), $user)
                ->where('uuid', $uuid)
                ->first();

            if (!$report) {
                return $this->respondError('Report not found', 404);
            }

            // שחזור - ביטול המחיקה
            $now = date('Y-m-d H:i:s');
            $this->reportModel->update($report['id'], [
                'deleted_at' => null,
                'updated_at' => $now
            ]);

            return $this->respondSuccess(
                ['uuid' => $uuid, 'restored_at' => $now],
                'Report restored successfully'
            );
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * Report Categories Delta - קבלת רשימת קטגוריות דוחות
     * ========================================
     */
    public function reportCategoriesDelta()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $data = $this->request->getJSON(true);
            $localUuids = $data['local_uuids'] ?? [];
            $localTimestamps = $data['local_timestamps'] ?? [];
            $reportUuids = $data['report_uuids'] ?? []; // דוחות שיש במכשיר

            $db = \Config\Database::connect();

            // שליפת קטגוריות דוחות לפי ארגון
            $query = $db->table('report_categories')
                ->select('report_categories.uuid, report_categories.report_id, report_categories.name, report_categories.icon, report_categories.updated_at, report_categories.deleted_at, report_categories.created_at, reports.uuid as report_uuid')
                ->join('reports', 'reports.id = report_categories.report_id');
            $this->applyReportScope($query, $user);

            // סינון רק לדוחות שיש במכשיר
            if (!empty($reportUuids)) {
                $query->whereIn('reports.uuid', $reportUuids);
            }

            $categories = $query->get()->getResultArray();

            // חישוב מה חסר ומה צריך עדכון
            $toDownload = [];
            $toUpdate = [];

            if (!empty($localUuids)) {
                $serverUuids = array_column($categories, 'uuid');
                $toDownload = array_values(array_diff($serverUuids, $localUuids));

                if (!empty($localTimestamps)) {
                    foreach ($categories as $category) {
                        if (isset($localTimestamps[$category['uuid']])) {
                            $serverTime = strtotime($category['updated_at']);
                            $localTime = strtotime($localTimestamps[$category['uuid']]);
                            if ($serverTime > $localTime) {
                                $toUpdate[] = $category['uuid'];
                            }
                        }
                    }
                }
            }

            return $this->respondSuccess([
                'all' => $categories,
                'to_download' => $toDownload,
                'to_update' => $toUpdate,
                'total' => count($categories)
            ], count($categories) . ' report categories in organization');
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * Report Categories Push - קבלת קטגוריות מהמכשיר
     * ========================================
     */
    public function reportCategoriesPush()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);
        if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden('You do not have permission to edit reports');
        }

        try {
            $json = $this->request->getJSON(true);
            $categories = $json['categories'] ?? [];

            if (empty($categories)) {
                return $this->respondSuccess([], 'No categories to push');
            }

            $categoryModel = model('ReportCategoryModel');
            $inserted = 0;
            $updated = 0;
            $deleted = 0;

            foreach ($categories as $category) {
                $report = $this->applyReportScope($this->reportModel, $user)
                    ->where('uuid', $category['report_uuid'])
                    ->first();

                if (!$report) {
                    continue; // דלג אם הדוח לא שייך לארגון
                }

                // בדיקה ראשונה: האם קיימת קטגוריה עם אותו UUID (כולל מחוקות)
                $existing = $categoryModel->withDeleted()->where('uuid', $category['uuid'])->first();

                // בדיקה שנייה: האם קיימת כפילות (אותו report_id + name) - רק פעילות
                $duplicate = null;
                if (!$existing) {
                    $duplicate = $categoryModel
                        ->where('report_id', $report['id'])
                        ->where('name', $category['name'])
                        ->first();

                    if ($duplicate) {
                        log_message('warning', "[Sync] Duplicate active category detected: {$category['name']} in report {$report['uuid']}. Using existing ID: {$duplicate['id']}");
                        // נשתמש בקטגוריה הפעילה הקיימת במקום ליצור חדשה
                        $existing = $duplicate;
                    }
                }

                if (!empty($category['deleted_at'])) {
                    // מחיקה רכה - שימוש ב-DB ישירות
                    if ($existing) {
                        $db = \Config\Database::connect();
                        $db->table('report_categories')
                            ->where('id', $existing['id'])
                            ->update([
                                'deleted_at' => $category['deleted_at'],
                                'updated_at' => date('Y-m-d H:i:s')
                            ]);
                        $deleted++;
                    }
                } else {
                    $data = [
                        'uuid' => $category['uuid'],
                        'report_id' => $report['id'],
                        'name' => $category['name'],
                        'icon' => $category['icon'] ?? null,
                        // Drag & Drop: preserve existing order when client omits the field (older apps)
                        'display_order' => array_key_exists('display_order', $category)
                            ? (int) $category['display_order']
                            : ($existing['display_order'] ?? 0),
                        'created_at' => $category['created_at'] ?? date('Y-m-d H:i:s'),
                        'updated_at' => $category['updated_at'] ?? date('Y-m-d H:i:s'),
                    ];

                    if ($existing) {
                        // עדכון קטגוריה קיימת
                        $categoryModel->update($existing['id'], $data);
                        $updated++;
                    } else {
                        // הוספה חדשה רק אם אין כפילות
                        $categoryModel->insert($data);
                        $inserted++;
                    }
                }
            }

            return $this->respondSuccess(
                compact('inserted', 'updated', 'deleted'),
                "$inserted inserted, $updated updated, $deleted deleted"
            );
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * Report Categories Pull - שליחת קטגוריות מלאות למכשיר
     * ========================================
     */
    public function reportCategoriesPull()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $json = $this->request->getJSON(true);
            $uuids = $json['uuids'] ?? [];

            if (empty($uuids)) {
                return $this->respondSuccess([], 'No UUIDs provided');
            }

            $db = \Config\Database::connect();

            $categories = $db->table('report_categories')
                ->select('report_categories.*, reports.uuid as report_uuid')
                ->join('reports', 'reports.id = report_categories.report_id')
                ->whereIn('report_categories.uuid', $uuids);
            $this->applyReportScope($categories, $user);
            $categories = $categories->get()->getResultArray();

            return $this->respondSuccess(
                $categories,
                count($categories) . ' report categories retrieved'
            );
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * My Categories - GET (Pull from server)
     * ========================================
     */
    public function myCategories()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $myCategoriesModel = model('MyCategoriesModel');

            // שליפת כל הקטגוריות של המשתמש (כולל מחוקות לסנכרון)
            $categories = $myCategoriesModel
                ->where('user_id', $user->user_id)
                ->withDeleted()
                ->findAll();

            return $this->respondSuccess(
                $categories,
                count($categories) . ' my_categories retrieved'
            );
        } catch (\Exception $e) {
            log_message('error', '[My Categories] Error pulling: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * My Categories - POST (Push from device / UPSERT)
     * ========================================
     */
    public function myCategoriesPush()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $data = $this->request->getJSON(true);

            // ולידציה - name נדרש רק אם זה לא מחיקה
            if (empty($data['uuid'])) {
                return $this->respondError('UUID is required', 400);
            }

            // אם זו לא מחיקה - name הוא חובה
            if (empty($data['deleted_at']) && empty($data['name'])) {
                return $this->respondError('Name is required for non-deleted categories', 400);
            }

            // וידוא שה-user_id תואם למשתמש המחובר
            $data['user_id'] = $user->user_id;

            $myCategoriesModel = model('MyCategoriesModel');

            // UPSERT - בדיקה אם קיים (כולל מחוקות)
            $existing = $myCategoriesModel->getByUuidAndUserWithDeleted($data['uuid'], $user->user_id);

            if ($existing) {
                // עדכון
                $myCategoriesModel->update($existing['id'], [
                    'name' => $data['name'] ?? $existing['name'],
                    'description' => $data['description'] ?? null,
                    'icon' => $data['icon'] ?? null,
                    'color' => $data['color'] ?? null,
                    'is_active' => $data['is_active'] ?? 1,
                    'updated_at' => $data['updated_at'] ?? date('Y-m-d H:i:s'),
                    'deleted_at' => $data['deleted_at'] ?? null,
                ]);
                log_message('info', "[My Categories] Updated category: " . ($data['name'] ?? 'deleted') . " ({$data['uuid']})");

                return $this->respondSuccess(
                    ['id' => $existing['id'], 'uuid' => $data['uuid']],
                    'Category updated successfully'
                );
            } else {
                // יצירה חדשה
                $insertData = [
                    'uuid' => $data['uuid'],
                    'user_id' => $user->user_id,
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'icon' => $data['icon'] ?? null,
                    'color' => $data['color'] ?? null,
                    'is_active' => $data['is_active'] ?? 1,
                    'created_at' => $data['created_at'] ?? date('Y-m-d H:i:s'),
                    'updated_at' => $data['updated_at'] ?? date('Y-m-d H:i:s'),
                ];

                // אם יש deleted_at - הוסף אותו (למקרה של סנכרון)
                if (!empty($data['deleted_at'])) {
                    $insertData['deleted_at'] = $data['deleted_at'];
                }

                $categoryId = $myCategoriesModel->insert($insertData);

                if (!$categoryId) {
                    $error = $myCategoriesModel->errors();
                    log_message('error', "[My Categories] Insert failed: " . json_encode($error));
                    return $this->respondError('Failed to create category: ' . json_encode($error), 500);
                }

                log_message('info', "[My Categories] Created category: {$data['name']} ({$data['uuid']}) with ID: {$categoryId}");

                return $this->respondSuccess(
                    ['id' => $categoryId, 'uuid' => $data['uuid']],
                    'Category created successfully'
                );
            }
        } catch (\Exception $e) {
            log_message('error', '[My Categories] Error pushing: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    // =========================================================================
    // Upload Endpoints — Binary Multipart (תמונות תקלות ותקנים)
    // =========================================================================

    /**
     * ========================================
     * העלאת תמונת תקלה — multipart/form-data (binary)
     * ========================================
     *
     * Input (FormData):
     *   - uuid: string          — UUID של התמונה
     *   - issue_uuid: string    — UUID של התקלה
     *   - image: File           — קובץ התמונה (binary)
     *   - original: File|null   — תמונה מקורית (אם ערוכה)
     *   - image_type: string    — photo/annotation
     *   - caption: string       — תיאור
     *   - is_edited: 0|1        — האם ערוכה
     *   - display_order: int    — סדר תצוגה
     *
     * Output: { status: true, data: { image_path, original_path } }
     */
    public function uploadIssueImage()
    {
        try {
            $user = $this->checkToken();
            if (!$user) {
                return $this->respondUnauthorized('Unauthorized');
            }
            if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
                return $this->respondForbidden('You do not have permission to edit reports');
            }

            $uuid = $this->request->getPost('uuid');
            $issueUuid = $this->request->getPost('issue_uuid');

            if (!$uuid || !$issueUuid) {
                return $this->respondError('Missing uuid or issue_uuid', 400);
            }

            // וידוא שהתקלה שייכת למשתמש (JOIN עם reports — report_issues לא מכיל organization_id)
            $db = \Config\Database::connect();
            $issue = $db->table('report_issues')
                ->select('report_issues.id, report_issues.uuid')
                ->join('reports', 'reports.id = report_issues.report_id OR reports.uuid = report_issues.report_uuid', 'left')
                ->where('report_issues.uuid', $issueUuid);
            $this->applyReportScope($issue, $user, 'reports', true);
            if (!$this->canViewAllIssues($user)) {
                $issue->where('report_issues.assigned_user_id', $user->user_id);
            }
            $issue = $issue->get()->getRowArray();

            if (!$issue) {
                return $this->respondError('Issue not found or unauthorized', 404);
            }

            $uploadPath = FCPATH . 'uploads/issues/';
            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            $imagePath = null;
            $originalPath = null;

            // קבלת קובץ התמונה הראשי
            $imageFile = $this->request->getFile('image');
            if ($imageFile && $imageFile->isValid()) {
                $imageData = file_get_contents($imageFile->getTempName());
                $imageData = $this->compressImageData($imageData, 1200, 75);

                $filename = $uuid . '.jpg';
                file_put_contents($uploadPath . $filename, $imageData);
                $imagePath = '/uploads/issues/' . $filename;

                log_message('info', "[Upload Image] Saved: {$imagePath}");
            }

            // קבלת קובץ תמונה מקורית (אם ערוכה)
            $originalFile = $this->request->getFile('original');
            if ($originalFile && $originalFile->isValid()) {
                $origData = file_get_contents($originalFile->getTempName());
                $origData = $this->compressImageData($origData, 1200, 75);

                $origFilename = 'original_' . $uuid . '.jpg';
                file_put_contents($uploadPath . $origFilename, $origData);
                $originalPath = '/uploads/issues/' . $origFilename;

                log_message('info', "[Upload Image] Saved original: {$originalPath}");
            }

            // UPSERT — עדכון או יצירה של הרשומה ב-DB
            $existing = $db->table('issue_images')
                ->where('uuid', $uuid)
                ->get()
                ->getRowArray();

            $isEdited = $this->request->getPost('is_edited') === '1' ? 1 : 0;
            $caption = $this->request->getPost('caption') ?? '';
            $imageType = $this->request->getPost('image_type') ?? 'photo';
            $displayOrder = (int)($this->request->getPost('display_order') ?? 0);

            if ($existing) {
                // עדכון רשומה קיימת
                $updateData = [
                    'updated_at' => date('Y-m-d H:i:s'),
                    'caption' => $caption,
                    'display_order' => $displayOrder,
                ];
                if ($imagePath) {
                    $updateData['image_path'] = $imagePath;
                }
                if ($originalPath) {
                    $updateData['original_path'] = $originalPath;
                    $updateData['is_edited'] = 1;
                }
                $db->table('issue_images')
                    ->where('uuid', $uuid)
                    ->update($updateData);
            } else {
                // יצירת רשומה חדשה
                $db->table('issue_images')->insert([
                    'uuid' => $uuid,
                    'issue_id' => $issue['id'],
                    'image_path' => $imagePath,
                    'original_path' => $originalPath,
                    'is_edited' => $isEdited,
                    'caption' => $caption,
                    'image_type' => $imageType,
                    'display_order' => $displayOrder,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }

            return $this->respondSuccess([
                'image_path' => $imagePath,
                'original_path' => $originalPath,
            ], 'Image uploaded successfully');
        } catch (\Exception $e) {
            log_message('error', '[Upload Image] Error: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * ========================================
     * העלאת תמונת תקן — multipart/form-data (binary)
     * ========================================
     *
     * Input (FormData):
     *   - uuid: string          — UUID של התקן
     *   - issue_uuid: string    — UUID של התקלה
     *   - standard_uuid: string — UUID של תקן גלובלי (אופציונלי)
     *   - image: File           — קובץ התמונה
     *   - description: string   — תיאור
     *   - display_order: int    — סדר תצוגה
     *
     * Output: { status: true, data: { image_path } }
     */
    public function uploadIssueStandard()
    {
        try {
            $user = $this->checkToken();
            if (!$user) {
                return $this->respondUnauthorized('Unauthorized');
            }
            if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
                return $this->respondForbidden('You do not have permission to edit reports');
            }

            $uuid = $this->request->getPost('uuid');
            $issueUuid = $this->request->getPost('issue_uuid');

            if (!$uuid || !$issueUuid) {
                return $this->respondError('Missing uuid or issue_uuid', 400);
            }

            // וידוא שהתקלה שייכת למשתמש (JOIN עם reports — report_issues לא מכיל organization_id)
            $db = \Config\Database::connect();
            $issue = $db->table('report_issues')
                ->select('report_issues.id, report_issues.uuid')
                ->join('reports', 'reports.id = report_issues.report_id OR reports.uuid = report_issues.report_uuid', 'left')
                ->where('report_issues.uuid', $issueUuid);
            $this->applyReportScope($issue, $user, 'reports', true);
            if (!$this->canViewAllIssues($user)) {
                $issue->where('report_issues.assigned_user_id', $user->user_id);
            }
            $issue = $issue->get()->getRowArray();

            if (!$issue) {
                return $this->respondError('Issue not found or unauthorized', 404);
            }

            $uploadPath = FCPATH . 'uploads/standards/';
            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            $imagePath = null;

            // קבלת קובץ התמונה
            $imageFile = $this->request->getFile('image');
            if ($imageFile && $imageFile->isValid()) {
                $imageData = file_get_contents($imageFile->getTempName());
                $imageData = $this->compressImageData($imageData, 1200, 75);

                $filename = $uuid . '.jpg';
                file_put_contents($uploadPath . $filename, $imageData);
                $imagePath = '/uploads/standards/' . $filename;

                log_message('info', "[Upload Standard] Saved: {$imagePath}");
            }

            $standardUuid = $this->request->getPost('standard_uuid') ?? null;
            $description = $this->request->getPost('description') ?? '';

            // UPSERT
            $existing = $db->table('issue_standards')
                ->where('uuid', $uuid)
                ->get()
                ->getRowArray();

            if ($existing) {
                $updateData = [
                    'updated_at' => date('Y-m-d H:i:s'),
                ];
                if ($imagePath) {
                    $updateData['standard_image'] = $imagePath;
                }
                $db->table('issue_standards')
                    ->where('uuid', $uuid)
                    ->update($updateData);
            } else {
                $db->table('issue_standards')->insert([
                    'uuid' => $uuid,
                    'issue_id' => $issue['id'],
                    'standard_uuid' => $standardUuid,
                    'standard_image' => $imagePath,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }

            return $this->respondSuccess([
                'image_path' => $imagePath,
            ], 'Standard image uploaded successfully');
        } catch (\Exception $e) {
            log_message('error', '[Upload Standard] Error: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    // =========================================================================
    // פונקציות עזר - Image Compression
    // =========================================================================

    /**
     * כיווץ תמונה לפני שמירה בשרת
     * מקבל נתוני תמונה כ-binary string ומחזיר נתונים מכווצים
     * 
     * @param string $imageData - נתוני התמונה (binary)
     * @param int $maxSize - גודל מקסימלי (ברירת מחדל: 1600px)
     * @param int $quality - איכות (ברירת מחדל: 82)
     * @return string - נתוני התמונה המכווצת
     */
    protected function compressImageData(string $imageData, int $maxSize = 1600, int $quality = 82): string
    {
        try {
            // בדיקת GD library
            if (!extension_loaded('gd')) {
                log_message('warning', 'GD library not loaded, skipping compression');
                return $imageData;
            }

            // FAST PATH — דילוג מלא על GD לתמונות שכבר אופטימליות
            // הלקוח שולח JPEG דחוס בגודל 1600x1600 @ 0.82 ומשקל סביר.
            // אין סיבה לעשות decode+encode בשרת — זה CPU יקר ומוסיף שניות תחת עומס PHP-FPM.
            // קריטריונים: JPEG, גודל קובץ < 2MB, מימדים <= maxSize
            $imageSize = strlen($imageData);
            if ($imageSize < 2 * 1024 * 1024) {
                $info = @getimagesizefromstring($imageData);
                if ($info && $info[2] === IMAGETYPE_JPEG && $info[0] <= $maxSize && $info[1] <= $maxSize) {
                    // תמונה כבר אופטימלית — שמירה כפי שהיא, ללא GD
                    return $imageData;
                }
            }

            // יצירת תמונה מהנתונים (רק אם באמת צריך לעבד)
            $image = imagecreatefromstring($imageData);
            if (!$image) {
                log_message('warning', 'Failed to create image from string, skipping compression');
                return $imageData;
            }

            // גודל מקורי
            $originalWidth = imagesx($image);
            $originalHeight = imagesy($image);

            // בדיקה אם צריך כיווץ (תמונה גדולה במשקל אבל מימדים תקינים — רק re-encode)
            if ($originalWidth <= $maxSize && $originalHeight <= $maxSize) {
                // תמונה כבר קטנה - רק דחיסת איכות
                ob_start();
                imagejpeg($image, null, $quality);
                $compressedData = ob_get_clean();
                imagedestroy($image);

                $compressionRatio = round((1 - strlen($compressedData) / strlen($imageData)) * 100, 1);
                log_message('info', "Image quality compressed: {$compressionRatio}% smaller");

                return $compressedData;
            }

            // חישוב גודל חדש תוך שמירה על יחס
            $ratio = $originalWidth / $originalHeight;

            if ($originalWidth > $originalHeight) {
                $newWidth = $maxSize;
                $newHeight = (int)($maxSize / $ratio);
            } else {
                $newHeight = $maxSize;
                $newWidth = (int)($maxSize * $ratio);
            }

            // יצירת תמונה חדשה
            $newImage = imagecreatetruecolor($newWidth, $newHeight);

            // העתקה עם שינוי גודל
            imagecopyresampled(
                $newImage,
                $image,
                0,
                0,
                0,
                0,
                $newWidth,
                $newHeight,
                $originalWidth,
                $originalHeight
            );

            // המרה ל-JPEG עם איכות מבוקשת
            ob_start();
            imagejpeg($newImage, null, $quality);
            $compressedData = ob_get_clean();

            // שחרור זיכרון
            imagedestroy($image);
            imagedestroy($newImage);

            $compressionRatio = round((1 - strlen($compressedData) / strlen($imageData)) * 100, 1);
            log_message('info', "Image compressed: {$originalWidth}x{$originalHeight} → {$newWidth}x{$newHeight}, {$compressionRatio}% smaller");

            return $compressedData;
        } catch (\Exception $e) {
            log_message('error', 'Image compression failed: ' . $e->getMessage());
            return $imageData; // החזר מקורי אם נכשל
        }
    }

    // ========================================
    // Response Reports Sync
    // ========================================

    /**
     * Push response reports, claims, and claim images from device
     * POST /api/sync/response-reports/push
     *
     * Input: {
     *   reports: [{ uuid, title, mode, status, ... }],
     *   claims: [{ uuid, response_report_uuid, type, ... }],
     *   claim_images: [{ uuid, claim_uuid, base64, ... }]
     * }
     */
    public function responseReportsPush()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $data = $this->request->getJSON(true);
            $reports = $data['reports'] ?? [];
            $claims = $data['claims'] ?? [];
            $claimImages = $data['claim_images'] ?? [];

            $reportModel = new ResponseReportModel();
            $claimModel = new ResponseClaimModel();
            $imageModel = new ResponseClaimImageModel();

            $processed = ['reports' => 0, 'claims' => 0, 'claim_images' => 0];
            $db = \Config\Database::connect();

            // --- Push reports ---
            foreach ($reports as $report) {
                if (empty($report['uuid'])) continue;

                $existing = $reportModel->withDeleted()->where('uuid', $report['uuid'])->first();

                if ($existing) {
                    if ((int)$existing['user_id'] !== (int)$user->user_id) continue;

                    if (!empty($report['deleted_at'])) {
                        $db->table('response_reports')
                            ->where('id', $existing['id'])
                            ->update([
                                'deleted_at' => $report['deleted_at'],
                                'updated_at' => $report['updated_at'] ?? date('Y-m-d H:i:s'),
                            ]);
                        $processed['reports']++;
                    } else {
                        $existingTime = strtotime($existing['updated_at']);
                        $deviceTime = strtotime($report['updated_at'] ?? '');

                        if ($deviceTime > $existingTime) {
                            $reportModel->update($existing['id'], [
                                'title'             => $report['title'] ?? $existing['title'],
                                'mode'              => $report['mode'] ?? $existing['mode'],
                                'status'            => $report['status'] ?? $existing['status'],
                                'numbering_enabled' => $report['numbering_enabled'] ?? $existing['numbering_enabled'],
                                'claims_count'      => $report['claims_count'] ?? $existing['claims_count'],
                                'folder_uuid'       => $report['folder_uuid'] ?? $existing['folder_uuid'],
                                'structure_image'   => $report['structure_image'] ?? $existing['structure_image'],
                                'revisit_date'      => array_key_exists('revisit_date', $report)
                                    ? $report['revisit_date']
                                    : $existing['revisit_date'],
                                'deleted_at'        => null,
                                'updated_at'        => $report['updated_at'],
                            ]);
                            $processed['reports']++;
                        }
                    }
                } else {
                    $reportModel->insert([
                        'uuid'              => $report['uuid'],
                        'user_id'           => $user->user_id,
                        'title'             => $report['title'] ?? '',
                        'original_pdf_path' => $report['original_pdf_path'] ?? null,
                        'mode'              => $report['mode'] ?? 'ai',
                        'status'            => $report['status'] ?? 'draft',
                        'numbering_enabled' => $report['numbering_enabled'] ?? 1,
                        'claims_count'      => $report['claims_count'] ?? 0,
                        'folder_uuid'       => $report['folder_uuid'] ?? null,
                        'structure_image'   => $report['structure_image'] ?? null,
                        'revisit_date'      => $report['revisit_date'] ?? null,
                        'created_at'        => $report['created_at'] ?? date('Y-m-d H:i:s'),
                        'updated_at'        => $report['updated_at'] ?? date('Y-m-d H:i:s'),
                    ]);
                    $processed['reports']++;
                }
            }

            // --- Push claims ---
            foreach ($claims as $claim) {
                if (empty($claim['uuid']) || empty($claim['response_report_uuid'])) continue;

                // Verify report ownership
                $parentReport = $reportModel->where('uuid', $claim['response_report_uuid'])
                    ->where('user_id', $user->user_id)->first();
                if (!$parentReport) continue;

                $existing = $claimModel->withDeleted()->where('uuid', $claim['uuid'])->first();

                if ($existing) {
                    if (!empty($claim['deleted_at'])) {
                        $db->table('response_claims')
                            ->where('id', $existing['id'])
                            ->update([
                                'deleted_at' => $claim['deleted_at'],
                                'updated_at' => $claim['updated_at'] ?? date('Y-m-d H:i:s'),
                            ]);
                        $processed['claims']++;
                    } else {
                        $existingTime = strtotime($existing['updated_at']);
                        $deviceTime = strtotime($claim['updated_at'] ?? '');

                        if ($deviceTime > $existingTime) {
                            // Resolve content_image_path: if base64 is supplied, save to disk
                            $contentImagePath = $claim['content_image_path'] ?? $existing['content_image_path'];
                            if (!empty($claim['content_image_base64']) && ($claim['type'] ?? '') === 'image') {
                                $savedPath = $this->_saveClaimContentImage(
                                    $claim['content_image_base64'],
                                    $parentReport['uuid'],
                                    $claim['uuid']
                                );
                                if ($savedPath) $contentImagePath = $savedPath;
                            }

                            $claimModel->update($existing['id'], [
                                'response_report_id'   => $parentReport['id'],
                                'response_report_uuid' => $claim['response_report_uuid'],
                                'type'                 => $claim['type'] ?? $existing['type'],
                                'content_text'         => $claim['content_text'] ?? $existing['content_text'],
                                'content_image_path'   => $contentImagePath,
                                'response_text'        => $claim['response_text'] ?? $existing['response_text'],
                                'custom_standard'      => $claim['custom_standard'] ?? $existing['custom_standard'],
                                'display_order'        => $claim['display_order'] ?? $existing['display_order'],
                                'status'               => $claim['status'] ?? $existing['status'],
                                'has_cost'             => $claim['has_cost'] ?? $existing['has_cost'],
                                'price_per_unit'       => $claim['price_per_unit'] ?? $existing['price_per_unit'],
                                'quantity'             => $claim['quantity'] ?? $existing['quantity'],
                                'unit'                 => $claim['unit'] ?? $existing['unit'],
                                'deleted_at'           => null,
                                'updated_at'           => $claim['updated_at'],
                            ]);
                            $processed['claims']++;
                        }
                    }
                } else {
                    // Resolve content_image_path for new claims
                    $contentImagePath = $claim['content_image_path'] ?? null;
                    if (!empty($claim['content_image_base64']) && ($claim['type'] ?? '') === 'image') {
                        $savedPath = $this->_saveClaimContentImage(
                            $claim['content_image_base64'],
                            $parentReport['uuid'],
                            $claim['uuid']
                        );
                        if ($savedPath) $contentImagePath = $savedPath;
                    }

                    $claimModel->insert([
                        'uuid'                 => $claim['uuid'],
                        'response_report_id'   => $parentReport['id'],
                        'response_report_uuid' => $claim['response_report_uuid'],
                        'type'                 => $claim['type'] ?? 'text',
                        'content_text'         => $claim['content_text'] ?? null,
                        'content_image_path'   => $contentImagePath,
                        'response_text'        => $claim['response_text'] ?? null,
                        'custom_standard'      => $claim['custom_standard'] ?? null,
                        'display_order'        => $claim['display_order'] ?? 0,
                        'status'               => $claim['status'] ?? 'pending',
                        'has_cost'             => $claim['has_cost'] ?? 0,
                        'price_per_unit'       => $claim['price_per_unit'] ?? 0,
                        'quantity'             => $claim['quantity'] ?? 1,
                        'unit'                 => $claim['unit'] ?? 'יחידה',
                        'created_at'           => $claim['created_at'] ?? date('Y-m-d H:i:s'),
                        'updated_at'           => $claim['updated_at'] ?? date('Y-m-d H:i:s'),
                    ]);
                    $processed['claims']++;
                }
            }

            // --- Push claim images (base64) ---
            foreach ($claimImages as $img) {
                if (empty($img['uuid']) || empty($img['claim_uuid'])) continue;

                // Verify claim → report → user ownership
                $parentClaim = $claimModel->where('uuid', $img['claim_uuid'])->first();
                if (!$parentClaim) continue;
                $parentReport = $reportModel->where('uuid', $parentClaim['response_report_uuid'])
                    ->where('user_id', $user->user_id)->first();
                if (!$parentReport) continue;

                $existing = $imageModel->withDeleted()->where('uuid', $img['uuid'])->first();
                if ($existing) {
                    $processed['claim_images']++;
                    continue; // Images are immutable — skip if exists
                }

                // Save base64 image to disk
                $base64 = $img['base64'] ?? null;
                if (!$base64) continue;

                $imageData = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $base64));
                if (!$imageData) continue;

                $uploadDir = FCPATH . 'uploads/response-reports/' . $parentReport['uuid'] . '/claims/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

                $filename = $img['uuid'] . '.jpg';
                file_put_contents($uploadDir . $filename, $imageData);
                $imagePath = 'uploads/response-reports/' . $parentReport['uuid'] . '/claims/' . $filename;

                $imageModel->insert([
                    'uuid'                 => $img['uuid'],
                    'claim_id'             => $parentClaim['id'],
                    'claim_uuid'           => $img['claim_uuid'],
                    'image_path'           => $imagePath,
                    'original_path'        => $imagePath,
                    'caption'              => $img['caption'] ?? null,
                    'display_order'        => $img['display_order'] ?? 0,
                    'created_at'           => $img['created_at'] ?? date('Y-m-d H:i:s'),
                    'updated_at'           => $img['updated_at'] ?? date('Y-m-d H:i:s'),
                ]);
                $processed['claim_images']++;
            }

            return $this->respondSuccess($processed, 'Response reports synced');
        } catch (\Exception $e) {
            log_message('error', 'Response reports push error: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * Pull response reports for device
     * POST /api/sync/response-reports/pull
     *
     * Input: { last_sync: "2024-01-01 00:00:00" } (optional)
     * Output: { reports: [...], claims: [...], claim_images: [...] }
     */
    public function responseReportsPull()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $data = $this->request->getJSON(true);
            $lastSync = $data['last_sync'] ?? null;

            $reportModel = new ResponseReportModel();
            $claimModel = new ResponseClaimModel();
            $imageModel = new ResponseClaimImageModel();

            // Get reports (including soft-deleted for sync awareness)
            $query = $reportModel->withDeleted()->where('user_id', $user->user_id);
            if ($lastSync) {
                $query->where('updated_at >=', $lastSync);
            }
            $reports = $query->findAll();

            $reportUuids = array_column($reports, 'uuid');
            $claims = [];
            $claimImages = [];

            if (!empty($reportUuids)) {
                $claimQuery = $claimModel->withDeleted()->whereIn('response_report_uuid', $reportUuids);
                if ($lastSync) {
                    $claimQuery->where('updated_at >=', $lastSync);
                }
                $claims = $claimQuery->findAll();

                $claimUuids = array_column($claims, 'uuid');
                if (!empty($claimUuids)) {
                    $imgQuery = $imageModel->withDeleted()->whereIn('claim_uuid', $claimUuids);
                    if ($lastSync) {
                        $imgQuery->where('updated_at >=', $lastSync);
                    }
                    $claimImages = $imgQuery->findAll();
                }
            }

            return $this->respondSuccess([
                'reports'      => $reports,
                'claims'       => $claims,
                'claim_images' => $claimImages,
            ], 'Response reports pulled');
        } catch (\Exception $e) {
            log_message('error', 'Response reports pull error: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * Upload PDF for an offline-created response report
     * POST /api/sync/response-reports/upload-pdf
     *
     * Accepts multipart: uuid (text) + pdf_file (file)
     */
    public function uploadResponseReportPdf()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $uuid = trim($this->request->getPost('uuid') ?? '');
            if (!$uuid) return $this->respondError('Missing uuid', 400);

            $reportModel = new ResponseReportModel();
            $report = $reportModel->where('uuid', $uuid)->where('user_id', $user->user_id)->first();
            if (!$report) return $this->respondError('Report not found', 404);

            // If PDF already exists, skip
            if (!empty($report['original_pdf_path']) && file_exists(FCPATH . $report['original_pdf_path'])) {
                return $this->respondSuccess([
                    'pdf_path' => $report['original_pdf_path'],
                ], 'PDF already exists');
            }

            $file = $this->request->getFile('pdf_file');
            if (!$file || !$file->isValid()) {
                return $this->respondError('Missing PDF file', 400);
            }
            if ($file->getMimeType() !== 'application/pdf') {
                return $this->respondError('Only PDF allowed', 400);
            }
            if ($file->getSize() > 20 * 1024 * 1024) {
                return $this->respondError('Max 20MB', 400);
            }

            $uploadDir = FCPATH . 'uploads/response-reports/' . $uuid;
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $file->move($uploadDir, 'original.pdf');
            $pdfPath = 'uploads/response-reports/' . $uuid . '/original.pdf';

            $reportModel->update($report['id'], [
                'original_pdf_path' => $pdfPath,
                'updated_at'        => date('Y-m-d H:i:s'),
            ]);

            return $this->respondSuccess([
                'pdf_path' => $pdfPath,
            ], 'PDF uploaded');
        } catch (\Exception $e) {
            log_message('error', 'Response report PDF upload error: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * Upload a claim image for a response report during sync
     * POST /api/sync/response-reports/upload-claim-image
     *
     * Input JSON: { uuid, claim_uuid, base64 }
     */
    public function uploadResponseClaimImage()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $json = $this->request->getJSON(true);
            $uuid = $json['uuid'] ?? null;
            $claimUuid = $json['claim_uuid'] ?? null;
            $base64 = $json['base64'] ?? null;

            if (!$uuid || !$claimUuid || !$base64) {
                return $this->respondError('Missing required fields', 400);
            }

            $claimModel = new ResponseClaimModel();
            $imageModel = new ResponseClaimImageModel();
            $reportModel = new ResponseReportModel();

            // Verify ownership chain: claim → report → user
            $claim = $claimModel->where('uuid', $claimUuid)->first();
            if (!$claim) return $this->respondError('Claim not found', 404);

            $report = $reportModel->where('uuid', $claim['response_report_uuid'])
                ->where('user_id', $user->user_id)->first();
            if (!$report) return $this->respondError('Unauthorized', 403);

            // Idempotent — skip if exists
            $existing = $imageModel->where('uuid', $uuid)->first();
            if ($existing) {
                return $this->respondSuccess([
                    'image_path' => $existing['image_path'],
                ], 'Image already exists');
            }

            $imageData = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $base64));
            if (!$imageData) return $this->respondError('Invalid base64', 400);

            $uploadDir = FCPATH . 'uploads/response-reports/' . $report['uuid'] . '/claims/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $filename = $uuid . '.jpg';
            file_put_contents($uploadDir . $filename, $imageData);
            $imagePath = 'uploads/response-reports/' . $report['uuid'] . '/claims/' . $filename;

            $imageModel->insert([
                'uuid'          => $uuid,
                'claim_id'      => $claim['id'],
                'claim_uuid'    => $claimUuid,
                'image_path'    => $imagePath,
                'original_path' => $imagePath,
                'caption'       => $json['caption'] ?? null,
                'display_order' => $json['display_order'] ?? 0,
                'created_at'    => $json['created_at'] ?? date('Y-m-d H:i:s'),
                'updated_at'    => $json['updated_at'] ?? date('Y-m-d H:i:s'),
            ]);

            return $this->respondSuccess([
                'image_path' => $imagePath,
            ], 'Claim image uploaded');
        } catch (\Exception $e) {
            log_message('error', 'Response claim image upload error: ' . $e->getMessage());
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * Decode a base64 content image and save it to the server.
     * Used during sync to persist image-type claim content images.
     *
     * @param string $base64      raw or data-URI base64
     * @param string $reportUuid
     * @param string $claimUuid
     * @return string|null        server-relative path, or null on failure
     */
    private function _saveClaimContentImage(string $base64, string $reportUuid, string $claimUuid): ?string
    {
        try {
            $imageData = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $base64));
            if (!$imageData) return null;

            $uploadDir = FCPATH . 'uploads/response-reports/' . $reportUuid . '/claims/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $filename  = 'content_' . $claimUuid . '.jpg';
            file_put_contents($uploadDir . $filename, $imageData);

            return 'uploads/response-reports/' . $reportUuid . '/claims/' . $filename;
        } catch (\Exception $e) {
            log_message('error', 'Save claim content image failed: ' . $e->getMessage());
            return null;
        }
    }

    // ========================================
    // סנכרון יומני עבודה
    // ========================================

    /**
     * Delta - קבלת רשימת יומני עבודה לבדיקה מקומית
     * POST /api/sync/work-logs/delta
     */
    public function workLogsDelta()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $data = $this->request->getJSON(true);
            $localUuids       = $data['local_uuids'] ?? [];
            $localTimestamps  = $data['local_timestamps'] ?? [];
            $userId           = $data['user_id'] ?? $user->user_id;

            $db = \Config\Database::connect();
            $logs = $db->table('work_logs')
                ->select('uuid, updated_at, deleted_at, created_at')
                ->where('user_id', $userId)
                ->get()->getResultArray();

            $toDelete = [];
            if (!empty($localUuids)) {
                $serverUuids = array_column($logs, 'uuid');
                // יומנים שנמחקו בשרת (soft-delete) אך קיימים במכשיר
                foreach ($logs as $log) {
                    if (!empty($log['deleted_at']) && in_array($log['uuid'], $localUuids)) {
                        $toDelete[] = $log['uuid'];
                    }
                }
            }

            // מסנן יומנים שנמחקו מהרשימה הכללית
            $activeLogs = array_values(array_filter($logs, fn($l) => empty($l['deleted_at'])));

            return $this->respondSuccess([
                'all'       => $activeLogs,
                'to_delete' => $toDelete,
                'total'     => count($activeLogs),
            ], count($activeLogs) . ' work logs');
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * Push - קבלת יומני עבודה מהמכשיר
     * POST /api/sync/work-logs/push
     */
    public function workLogsPush()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $data      = $this->request->getJSON(true);
            $workLogs  = $data['work_logs'] ?? [];
            $processed = 0;
            $errors    = [];

            $db = \Config\Database::connect();

            foreach ($workLogs as $log) {
                try {
                    if (empty($log['uuid'])) continue;

                    $existing = $db->table('work_logs')
                        ->where('uuid', $log['uuid'])
                        ->get()->getRowArray();

                    $logData = [
                        'uuid'                => $log['uuid'],
                        'user_id'             => $user->user_id,
                        'organization_id'     => $user->organization_id ?? null,
                        'project_name'        => $log['project_name'] ?? null,
                        'file_name'           => $log['file_name'] ?? null,
                        'log_date'            => $log['log_date'] ?? null,
                        'serial_number'       => $log['serial_number'] ?? null,
                        'address'             => $log['address'] ?? null,
                        'weather'             => $log['weather'] ?? null,
                        'work_hours'          => $log['work_hours'] ?? null,
                        'project_manager'     => $log['project_manager'] ?? null,
                        'site_manager'        => $log['site_manager'] ?? null,
                        'author_name'         => $log['author_name'] ?? null,
                        'receiver_signature'  => $log['receiver_signature'] ?? null,
                        'equipment_materials' => $log['equipment_materials'] ?? null,
                        'status'              => $log['status'] ?? 'draft',
                        'folder_uuid'         => $log['folder_uuid'] ?? null,
                        'updated_at'          => $log['updated_at'] ?? date('Y-m-d H:i:s'),
                        'created_at'          => $log['created_at'] ?? date('Y-m-d H:i:s'),
                    ];

                    if ($existing) {
                        $db->table('work_logs')->where('uuid', $log['uuid'])->update($logData);
                        $logId = $existing['id'];
                    } else {
                        $db->table('work_logs')->insert($logData);
                        $logId = $db->insertID();
                    }

                    // workers: מחק והכנס מחדש
                    if (isset($log['workers']) && is_array($log['workers'])) {
                        $db->table('work_log_workers')->where('work_log_id', $logId)->delete();
                        foreach ($log['workers'] as $i => $worker) {
                            $db->table('work_log_workers')->insert([
                                'work_log_id'      => $logId,
                                'contractor_name'  => $worker['contractor_name'] ?? null,
                                'workers_count'    => $worker['workers_count'] ?? null,
                                'work_location'    => $worker['work_location'] ?? null,
                                'work_description' => $worker['work_description'] ?? null,
                                'sort_order'       => $worker['sort_order'] ?? $i,
                                'created_at'       => $worker['created_at'] ?? date('Y-m-d H:i:s'),
                                'updated_at'       => $worker['updated_at'] ?? date('Y-m-d H:i:s'),
                            ]);
                        }
                    }

                    // notes: מחק והכנס מחדש
                    if (isset($log['notes']) && is_array($log['notes'])) {
                        $db->table('work_log_notes')->where('work_log_id', $logId)->delete();
                        foreach ($log['notes'] as $i => $note) {
                            $db->table('work_log_notes')->insert([
                                'work_log_id' => $logId,
                                'note_type'   => $note['note_type'] ?? null,
                                'description' => $note['description'] ?? null,
                                'image_path'  => $note['image_path'] ?? null,
                                'sort_order'  => $note['sort_order'] ?? $i,
                                'created_at'  => $note['created_at'] ?? date('Y-m-d H:i:s'),
                                'updated_at'  => $note['updated_at'] ?? date('Y-m-d H:i:s'),
                            ]);
                        }
                    }

                    $processed++;
                } catch (\Exception $e) {
                    $errors[] = 'WorkLog ' . ($log['uuid'] ?? '?') . ': ' . $e->getMessage();
                }
            }

            return $this->respondSuccess([
                'processed' => $processed,
                'errors'    => $errors,
            ], "Processed {$processed} work logs");
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * Pull - שליחת יומני עבודה מלאים למכשיר
     * POST /api/sync/work-logs/pull
     */
    public function workLogsPull()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $data  = $this->request->getJSON(true);
            $uuids = $data['uuids'] ?? [];

            if (empty($uuids)) {
                return $this->respondSuccess([], 'No UUIDs requested');
            }

            $db   = \Config\Database::connect();
            $logs = $db->table('work_logs')
                ->whereIn('uuid', $uuids)
                ->where('user_id', $user->user_id)
                ->get()->getResultArray();

            foreach ($logs as &$log) {
                $log['workers'] = $db->table('work_log_workers')
                    ->where('work_log_id', $log['id'])
                    ->orderBy('sort_order', 'ASC')
                    ->get()->getResultArray();

                $log['notes'] = $db->table('work_log_notes')
                    ->where('work_log_id', $log['id'])
                    ->orderBy('sort_order', 'ASC')
                    ->get()->getResultArray();
            }

            return $this->respondSuccess($logs, count($logs) . ' work logs');
        } catch (\Exception $e) {
            return $this->respondError($e->getMessage(), 500);
        }
    }
}
