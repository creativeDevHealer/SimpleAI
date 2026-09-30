<?php

namespace App\Controllers\Api;

use App\Models\ReportModel;
use App\Models\PdfRecordModel;
use App\Libraries\Permissions;
use App\Services\ReportCloneService;

class ReportController extends BaseApiController
{
    protected ReportModel $reportModel;
    protected PdfRecordModel $pdfRecordModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->reportModel = new ReportModel();
        $this->pdfRecordModel = new PdfRecordModel();
    }

    /**
     * Whether the current user may see every report in the organization.
     */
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
            ->select('report_issues.report_id')
            ->join('reports', 'reports.id = report_issues.report_id')
            ->where('reports.organization_id', $user->organization_id)
            ->where('report_issues.assigned_user_id', $user->user_id)
            ->where('report_issues.deleted_at', null)
            ->where('reports.deleted_at', null)
            ->groupBy('report_issues.report_id')
            ->get()
            ->getResultArray();

        return array_map('intval', array_column($rows, 'report_id'));
    }

    private function applyReportVisibilityScope($query, $user)
    {
        if ($this->canViewAllReports($user)) {
            return $query;
        }

        $assignedReportIds = $this->assignedReportIds($user);
        $query->groupStart()->where('user_id', $user->user_id);
        if ($assignedReportIds) {
            $query->orWhereIn('id', $assignedReportIds);
        }
        return $query->groupEnd();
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

    /**
     * Load a single report scoped to the user: it must belong to the user's
     * organization AND either be the user's own report or the user must hold
     * the view_all_reports permission.
     */
    private function loadReportScoped($user, $idOrUuid)
    {
        $q = $this->reportModel->where('organization_id', $user->organization_id);
        $this->applyReportVisibilityScope($q, $user);

        if (is_numeric($idOrUuid)) {
            return $q->find($idOrUuid);
        }
        return $q->where('uuid', $idOrUuid)->first();
    }

    // רשימת דוחות (לא כולל דוחות שנמחקו)
    public function index()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        $viewAll = $this->canViewAllReports($user);

        $q = $this->reportModel
            ->where('organization_id', $user->organization_id)
            ->where('deleted_at', null);

        $this->applyReportVisibilityScope($q, $user);

        $reports = $q->orderBy('created_at', 'DESC')->findAll();

        if ($viewAll) {
            $this->attachCreatorNames($reports);
        }

        $this->attachCurrentUserPdfMetadata($reports, (int) $user->user_id);

        return $this->respondSuccess($reports);
    }

    // קבלת דוח בודד - תומך ב-ID מספרי או UUID
    public function show($idOrUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        $report = $this->loadReportScoped($user, $idOrUuid);

        if (!$report) {
            return $this->respondError('Report not found', 404);
        }

        return $this->respondSuccess($report);
    }

    /**
     * קבלת דוח מלא עם כל החלקים (תקלות, ליקויים, תקנים, תמונות)
     * GET /api/reports/{id}/full
     * תומך ב-ID מספרי או UUID
     */
    public function getFull($idOrUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        // טעינת הדוח - תמיכה ב-ID מספרי או UUID (מסונן לפי הרשאות)
        $report = $this->loadReportScoped($user, $idOrUuid);

        if (!$report) {
            return $this->respondError('Report not found', 404);
        }

        // משתמשים ב-ID המספרי לשאילתות הבאות
        $reportId = $report['id'];

        // טעינת התקלות עם כל החלקים
        $issueModel = new \App\Models\IssueModel();
        $defectModel = new \App\Models\IssueDefectModel();
        $issueStandardModel = new \App\Models\IssueStandardModel();
        $issueImageModel = new \App\Models\IssueImageModel();
        $reportCategoryModel = new \App\Models\ReportCategoryModel();

        // שליפת תקלות
        $issuesQuery = $issueModel->where('report_id', $reportId);
        if (!$this->canViewAllIssues($user)) {
            $issuesQuery->where('assigned_user_id', $user->user_id);
        }
        $issues = $issuesQuery
            ->orderBy('display_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $reportCategoriesQuery = $reportCategoryModel
            ->where('report_id', $reportId)
            ->where('deleted_at', null);

        if (!$this->canViewAllIssues($user)) {
            $categoryIds = array_values(array_unique(array_filter(array_column($issues, 'category_id'))));
            if (!$categoryIds) {
                $reportCategories = [];
            } else {
                $reportCategoriesQuery->whereIn('id', $categoryIds);
            }
        }

        if (!isset($reportCategories)) {
            $reportCategories = $reportCategoriesQuery
                ->orderBy('display_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->findAll();
        }

        // לכל תקלה - שליפת החלקים
        foreach ($issues as &$issue) {
            // קטגוריה
            if (!empty($issue['category_id'])) {
                $category = $reportCategoryModel->find($issue['category_id']);
                $issue['category_name'] = $category['name'] ?? null;
                $issue['category_icon'] = $category['icon'] ?? null;
            }

            // ליקויים
            $issue['defects'] = $defectModel
                ->where('issue_id', $issue['id'])
                ->orderBy('created_at', 'ASC')
                ->findAll();

            // תקנים
            $issue['standards'] = $issueStandardModel
                ->where('issue_id', $issue['id'])
                ->orderBy('created_at', 'ASC')
                ->findAll();

            // תמונות
            $issue['images'] = $issueImageModel
                ->where('issue_id', $issue['id'])
                ->orderBy('display_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->findAll();

            // ספירת תמונות (למחוון המצלמה) - מחושב מהמערך הטעון, ללא שאילתה נוספת
            $issue['images_count'] = count($issue['images']);
        }

        return $this->respondSuccess([
            'report' => $report,
            'issues' => $issues,
            'reportCategories' => $reportCategories
        ]);
    }

    // יצירת דוח חדש
    public function create()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);
        if (!$this->userHasPermission($user, Permissions::CREATE_REPORTS)) {
            return $this->respondForbidden('You do not have permission to create reports');
        }

        $data = $this->request->getJSON(true);

        // Validation
        if (empty($data['title'])) {
            return $this->respondError('Report title is required', 400);
        }

        if (empty($data['file_name'])) {
            return $this->respondError('File name is required', 400);
        }

        // הלקוח חייב לשלוח UUID
        if (empty($data['uuid'])) {
            return $this->respondError('Missing UUID - please update the application', 400);
        }

        // בהיקה שה-UUID לא קיים כבר (למניעת duplicates)
        $existingReport = $this->reportModel->where('uuid', $data['uuid'])->first();
        if ($existingReport) {
            // אם כבר קיים - זה סנכרון מחוזר, נחזיר את ה-ID הקיים
            return $this->respondSuccess([
                'report_id' => $existingReport['id'],
                'uuid' => $existingReport['uuid'],
                'already_exists' => true
            ], 'The report already exists');
        }

        // Prepare data for insertion
        $reportData = [
            'uuid' => $data['uuid'], // משתמשים ב-UUID שהלקוח שלח
            'organization_id' => $user->organization_id ?? null,
            'user_id' => $user->user_id,
            'title' => $data['title'],
            'file_name' => $data['file_name'],
            'client_name' => $data['client_name'] ?? null,
            'claim_number' => $data['claim_number'] ?? null,
            'phone' => $data['phone'] ?? null,
            'purpose' => $data['purpose'] ?? null,
            'address' => $data['address'] ?? null,
            'visit_date' => !empty($data['visit_date']) ? $data['visit_date'] : null,
            'revisit_date' => !empty($data['revisit_date']) ? $data['revisit_date'] : null,
            'editor_name' => $data['editor_name'] ?? null,
            'inspector_name' => $data['inspector_name'] ?? null,
            'show_inspector_details' => isset($data['show_inspector_details']) ? (bool)$data['show_inspector_details'] : false,
            'include_testimony' => isset($data['include_testimony']) ? (bool)$data['include_testimony'] : false,
            'testimony_text' => $data['testimony_text'] ?? null,
            'structure_description' => $data['structure_description'] ?? null,
            'structure_image' => $data['structure_image'] ?? null,
            'documents_reviewed' => $data['documents_reviewed'] ?? null,
            'notes' => $data['notes'] ?? null,
            'conclusions' => $data['conclusions'] ?? null,
            'client_signature' => $data['client_signature'] ?? null,
            'status' => $data['status'] ?? 'draft',
            'synced' => 1 // סומנים כמסונכרן
        ];

        $reportId = $this->reportModel->insert($reportData);

        if (!$reportId) {
            return $this->respondError('Failed to create the report', 500);
        }

        return $this->respondSuccess([
            'report_id' => $reportId,
            'uuid' => $data['uuid']
        ], 'Report created successfully');
    }

    // עדכון דוח - תומך ב-ID מספרי או UUID
    public function update($idOrUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);
        if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden('You do not have permission to edit reports');
        }

        // טעינת הדוח מסוננת לפי הרשאות (בעלים/מנהל או הדוח של המשתמש עצמו)
        $report = $this->loadReportScoped($user, $idOrUuid);

        if (!$report) return $this->respondError('Report not found', 404);

        // משתמשים ב-ID המספרי לעדכון
        $reportId = $report['id'];

        $data = $this->request->getJSON(true);

        // Validation
        if (isset($data['title']) && empty($data['title'])) {
            return $this->respondError('Report title is required', 400);
        }

        if (isset($data['file_name']) && empty($data['file_name'])) {
            return $this->respondError('File name is required', 400);
        }

        // Prepare data for update
        $updateData = [];

        $allowedFields = [
            'title',
            'file_name',
            'client_name',
            'claim_number',
            'phone',
            'purpose',
            'address',
            'visit_date',
            'revisit_date',
            'editor_name',
            'inspector_name',
            'show_inspector_details',
            'include_testimony',
            'testimony_text',
            'structure_description',
            'structure_image',
            'documents_reviewed',
            'notes',
            'conclusions',
            'client_signature',
            'status'
        ];

        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }

        // Update synced to 0 when modified
        $updateData['synced'] = 0;

        $this->reportModel->update($reportId, $updateData);

        return $this->respondSuccess(['report_id' => $reportId], 'Report updated successfully');
    }

    /**
     * שכפול דוח מלא - כולל קטגוריות, תקלות וכל הנתונים הקשורים
     * POST /api/reports/{uuid}/duplicate
     */
    public function duplicate($idOrUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);
        if (!$this->userHasPermission($user, Permissions::DUPLICATE_REPORTS)) {
            return $this->respondForbidden('You do not have permission to duplicate reports');
        }

        // טעינת הדוח המקורי (מסונן לפי הרשאות)
        $originalReport = $this->loadReportScoped($user, $idOrUuid);

        if (!$originalReport) {
            return $this->respondError('Report not found', 404);
        }

        $data = $this->request->getJSON(true) ?? [];
        $newTitle = $data['new_title'] ?? ($originalReport['title'] . ' - Copy');

        try {
            $result = (new ReportCloneService())->cloneReport(
                $originalReport,
                (int) $originalReport['organization_id'],
                (int) $user->user_id,
                [
                    'title'     => $newTitle,
                    'file_name' => ($originalReport['file_name'] ?? 'report') . '_copy',
                    'status'    => 'draft',
                ]
            );

            return $this->respondSuccess($result, 'Report duplicated successfully');
        } catch (\Throwable $e) {
            log_message('error', 'Error duplicating report: ' . $e->getMessage());
            return $this->respondError('Failed to duplicate the report: ' . $e->getMessage(), 500);
        }
    }

    // מחיקת דוח - תומך ב-ID מספרי או UUID
    public function delete($idOrUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        if (!$this->userHasPermission($user, Permissions::DELETE_REPORTS)) {
            return $this->respondForbidden();
        }

        // טעינת הדוח מסוננת לפי הרשאות
        $report = $this->loadReportScoped($user, $idOrUuid);

        if (!$report) return $this->respondError('Report not found', 404);

        $this->reportModel->delete($report['id']);

        return $this->respondSuccess(null, 'Report deleted successfully');
    }
}
