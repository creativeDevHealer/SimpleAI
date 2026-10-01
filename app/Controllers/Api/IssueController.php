<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Models\IssueModel;
use App\Models\CategoryModel;
use App\Models\ReportCategoryModel;
use App\Models\IssueDefectModel;
use App\Models\IssueStandardModel;
use App\Models\IssueImageModel;
use App\Models\ReportModel;
use App\Models\SettingsModel;
use App\Services\GptService;
use App\Services\IssueAssignmentNotificationService;
use Ramsey\Uuid\Uuid;

class IssueController extends BaseApiController
{
    protected IssueModel $issueModel;
    protected ReportCategoryModel $reportCategoryModel;
    protected CategoryModel $categoryModel;
    protected IssueDefectModel $defectModel;
    protected IssueStandardModel $standardModel;
    protected IssueImageModel $imageModel;
    protected ReportModel $reportModel;
    protected SettingsModel $settingsModel;
    protected GptService $gptService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->issueModel = new IssueModel();
        $this->categoryModel = new CategoryModel();
        $this->reportCategoryModel = new ReportCategoryModel();
        $this->defectModel = new IssueDefectModel();
        $this->standardModel = new IssueStandardModel();
        $this->imageModel = new IssueImageModel();
        $this->reportModel = new ReportModel();
        $this->settingsModel = new SettingsModel();
        $this->gptService = new GptService();
    }

    private function canViewAllReports($user): bool
    {
        return $this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS);
    }

    private function canViewAllIssues($user): bool
    {
        return $this->userHasPermission($user, Permissions::VIEW_ALL_ISSUES);
    }

    private function loadReportScoped($user, $idOrUuid, bool $allowAssigned = true): ?array
    {
        $query = $this->reportModel->where('organization_id', $user->organization_id);
        if (!$this->canViewAllReports($user)) {
            $query->groupStart()->where('user_id', $user->user_id);
            if ($allowAssigned) {
                $assignedReportIds = $this->issueModel
                    ->select('report_id')
                    ->where('assigned_user_id', $user->user_id)
                    ->where('deleted_at', null)
                    ->groupBy('report_id')
                    ->findColumn('report_id') ?: [];
                if ($assignedReportIds) {
                    $query->orWhereIn('id', $assignedReportIds);
                }
            }
            $query->groupEnd();
        }

        if (is_numeric($idOrUuid)) {
            return $query->find($idOrUuid);
        }

        return $query->where('uuid', $idOrUuid)->first();
    }

    private function canAccessIssue($user, array $issue): bool
    {
        return $this->canViewAllIssues($user)
            || (int) ($issue['assigned_user_id'] ?? 0) === (int) $user->user_id;
    }

    private function validateAssignee($user, $assignedUserId): bool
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

    // ====================================
    // קטגוריות
    // ====================================

    /**
     * קבלת כל הקטגוריות הפעילות
     */
    public function getCategories()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        $categories = $this->categoryModel->getActiveCategories();
        return $this->respondSuccess($categories);
    }

    // ====================================
    // אוטוקומפליט שדות תקלה
    // ====================================

    /**
     * חיפוש חכם לאוטוקומפליט על שדות תקלה
     *
     * GET api/issues/defect-autocomplete?q=<query>&field=<field>&limit=3
     *
     * ניקוד ההתאמה (ראה IssueModel::searchIssueSuggestions):
     *  - 100 נקודות  : phrase match מלא — הביטוי המלא קיים בתיאור
     *  - 10 נקודות   : לכל מילה בשאילתה שמופיעה בתיאור
     *
     * מחזיר עד limit תיאורים מדורגים, מהגבוה לנמוך.
     */
    public function defectAutocomplete()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized('Unauthorized');

        $query = trim((string) $this->request->getGet('q'));
        $field = (string) ($this->request->getGet('field') ?? 'defect');
        $limit = max(1, min(10, (int) ($this->request->getGet('limit') ?? 3)));

        if (!in_array($field, ['defect', 'recommendation', 'location'], true)) {
            return $this->respondError('Invalid autocomplete field', 400);
        }

        if (mb_strlen($query) < 2) {
            return $this->respondSuccess([], 'query too short');
        }

        $suggestions = $this->issueModel->searchIssueSuggestions($query, $field, $limit);

        // מחזירים רק את הטקסטים (ללא metadata) ללקוח
        $values = array_column($suggestions, 'value');

        return $this->respondSuccess($values);
    }

    // ====================================
    // תקלות (Issues)
    // ====================================

    /**
     * קבלת כל התקלות של דוח
     * תומך ב-ID מספרי או UUID
     */
    public function getIssues($reportIdOrUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        $report = $this->loadReportScoped($user, $reportIdOrUuid);

        if (!$report) return $this->respondError('Report not found', 404);

        // משתמשים ב-ID המספרי לשאילתות
        $reportId = $report['id'];

        $assignedUserId = $this->canViewAllIssues($user) ? null : (int) $user->user_id;
        $issues = $this->issueModel->getByReport($reportId, $assignedUserId);

        // טעינת נתונים נוספים לכל תקלה
        foreach ($issues as &$issue) {
            // טעינת קטגוריה מ-report_categories
            if (!empty($issue['category_id'])) {
                $category = $this->reportCategoryModel->find($issue['category_id']);
                $issue['category'] = $category;
            }

            $issue['defects'] = $this->defectModel->where('issue_id', $issue['id'])
                ->orderBy('created_at', 'ASC')
                ->findAll();
            $issue['standards'] = $this->standardModel->getByIssue($issue['id']);
            $issue['images'] = $this->imageModel->getByIssue($issue['id']);
            $issue['total_cost'] = $this->issueModel->calculateCost($issue['id']);
        }

        return $this->respondSuccess($issues);
    }

    /**
     * קבלת תקלה בודדת
     */
    public function getIssue($issueIdOrUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        // תמיכה גם ב-ID מספרי וגם ב-UUID
        if (is_numeric($issueIdOrUuid)) {
            $issueId = $issueIdOrUuid;
        } else {
            $issue = $this->issueModel->where('uuid', $issueIdOrUuid)->first();
            if (!$issue) return $this->respondError('Issue not found', 404);
            $issueId = $issue['id'];
        }

        $issue = $this->issueModel->getFullIssue($issueId);
        if (!$issue) return $this->respondError('Issue not found', 404);

        $report = $this->loadReportScoped($user, $issue['report_id']);
        if (!$report || !$this->canAccessIssue($user, $issue)) {
            return $this->respondError('You do not have permission to view this issue', 403);
        }

        $issue['total_cost'] = $this->issueModel->calculateCost($issueId);

        return $this->respondSuccess($issue);
    }

    public function resendAssignmentNotification($issueIdOrUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->canViewAllIssues($user)) {
            return $this->respondForbidden('You do not have permission to send assignment notifications');
        }

        $issue = is_numeric($issueIdOrUuid)
            ? $this->issueModel->find($issueIdOrUuid)
            : $this->issueModel->where('uuid', $issueIdOrUuid)->first();

        if (!$issue) return $this->respondError('Issue not found', 404);

        $report = $this->loadReportScoped($user, $issue['report_id'], false);
        if (!$report) {
            return $this->respondForbidden('You do not have permission to send a notification for this issue');
        }

        $assignedUserId = (int) ($issue['assigned_user_id'] ?? 0);
        if ($assignedUserId <= 0) {
            return $this->respondError('No employee is assigned to this issue', 400);
        }
        if (!empty($issue['assignment_email_queued_at']) && empty($issue['assignment_email_sent_at'])) {
            return $this->respondError('The assignment notification is already queued for sending', 409);
        }

        $notificationService = new IssueAssignmentNotificationService();
        $queued = $notificationService->resend(
            (int) $issue['id'],
            $assignedUserId
        );

        if (!$queued) {
            return $this->respondError('The notification could not be added to the send queue', 500);
        }

        return $this->respondSuccess([
            'assigned_user_id' => $assignedUserId,
        ], 'The assignment notification was resent');
    }

    /**
     * יצירת תקלה חדשה
     */
    public function createIssue()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);
        if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden('You do not have permission to edit reports');
        }

        $data = $this->request->getJSON(true);

        // Validation
        // הלקוח שולח report_uuid ולא report_id
        if (empty($data['report_uuid']) && empty($data['report_id'])) {
            return $this->respondError('Report ID is required', 400);
        }

        if (empty($data['category_name'])) {
            return $this->respondError('Category name is required', 400);
        }

        // if (empty($data['name'])) {
        //     return $this->respondError('שם התקלה הוא שדה חובה', 400);
        // }

        // הלקוח חייב לשלוח UUID
        if (empty($data['uuid'])) {
            return $this->respondError('Missing UUID - please update the application', 400);
        }

        // בדיקת duplicate לפי UUID
        $existingIssue = $this->issueModel->where('uuid', $data['uuid'])->first();
        if ($existingIssue) {
            return $this->respondSuccess([
                'issue_id' => $existingIssue['id'],
                'uuid' => $existingIssue['uuid'],
                'already_exists' => true
            ], 'The issue already exists');
        }

        // מציאת הדוח לפי UUID (אם נשלח) או ID
        $report = null;
        if (!empty($data['report_uuid'])) {
            $report = $this->loadReportScoped($user, $data['report_uuid'], false);
            if (!$report) {
                return $this->respondError('Report not found', 404);
            }
        } else {
            // Backwards compatibility - תמיכה ב-report_id ישיר
            $report = $this->loadReportScoped($user, $data['report_id'], false);
            if (!$report) {
                return $this->respondError('Report not found', 404);
            }
        }

        if (!$this->validateAssignee($user, $data['assigned_user_id'] ?? null)) {
            return $this->respondError('The selected organization member is invalid', 400);
        }
        if (!empty($data['assigned_user_id']) && !$this->canViewAllIssues($user)) {
            return $this->respondForbidden('You do not have permission to assign issues');
        }

        $allowedControlStatuses = ['valid', 'invalid', 'needs-improvement', 'not-relevant', 'not-display'];
        $controlStatus = $data['control_status'] ?? 'not-display';
        if (!in_array($controlStatus, $allowedControlStatuses, true)) {
            return $this->respondError('The control status is invalid', 400);
        }

        // התחלת Transaction
        // transStart() יוצרת savepoint - אם תהיה שגיאה, transComplete() תבצע ROLLBACK אוטומטי
        $db = \Config\Database::connect();
        $db->transStart();

        try {
            // בדיקה שהטבלה קיימת ויש את כל השדות הנדרשים
            if (!$db->tableExists('report_issues')) {
                throw new \RuntimeException('Table report_issues does not exist');
            }

            // בדיקה אם הקטגוריה כבר קיימת לדוח זה (רק פעילות)
            // אם קיימת רק קטגוריה מחוקה בשם זה - ניצור קטגוריה חדשה
            $existingCategory = $this->reportCategoryModel
                ->where('report_id', $report['id'])
                ->where('name', $data['category_name'])
                ->first();

            if ($existingCategory) {
                // שימוש בקטגוריה פעילה קיימת בלבד
                $reportCategoryId = $existingCategory['id'];
                log_message('info', 'Using existing report_category with ID: ' . $reportCategoryId . ' for report: ' . $report['id']);
            } else {
                // יצירת קטגוריה חדשה אם אין קטגוריה פעילה בשם זה
                $categoryUuid = Uuid::uuid4()->toString();
                $reportCategoryId = $this->reportCategoryModel->insert([
                    'uuid' => $categoryUuid,
                    'report_id' => $report['id'],
                    'name' => $data['category_name'],
                    'icon' => $data['category_icon'] ?? null
                ]);

                if (!$reportCategoryId) {
                    throw new \RuntimeException('Failed to create report_category');
                }

                log_message('info', 'Created new report_category with ID: ' . $reportCategoryId . ', UUID: ' . $categoryUuid);
            }

            // הכנת נתוני התקלה
            $issueData = [
                'uuid' => $data['uuid'], // UUID מהלקוח (נוצר בצד הלקוח)
                'report_id' => $report['id'], // ID מהיר לביצועים ו-JOINs
                'report_uuid' => $report['uuid'], // UUID לסנכרון אופליין
                'category_id' => $reportCategoryId, // הקטגוריה שיצרנו זה עתה
                'name' => $data['name'],
                'recommendation' => $data['recommendation'] ?? null,
                'location' => $data['location'] ?? null,
                'custom_standard' => $data['custom_standard'] ?? null,
                'has_cost' => isset($data['has_cost']) ? (bool)$data['has_cost'] : false,
                'price_per_unit' => $data['price_per_unit'] ?? 0,
                'quantity' => $data['quantity'] ?? 1,
                'unit' => $data['unit'] ?? 'יחידה',
                'status' => $data['status'] ?? 'not-handled',
                'control_status' => $controlStatus,
                'assigned_user_id' => !empty($data['assigned_user_id']) ? (int) $data['assigned_user_id'] : null,
                'is_synced' => 1 // סומנים כמסונכרן (נשמר בשרת)
            ];

            // שמירת התקלה
            // לוג הנתונים לפני השמירה (לדיבאג)
            log_message('debug', 'Attempting to insert issue with data: ' . json_encode($issueData));

            $issueId = $this->issueModel->insert($issueData);

            if (!$issueId) {
                // קבלת השגיאה האמיתית מה-Model
                $dbError = $this->issueModel->errors();
                $validationErrors = $this->issueModel->getValidationErrors();

                log_message('error', 'Failed to insert issue. DB Errors: ' . json_encode($dbError));
                log_message('error', 'Validation Errors: ' . json_encode($validationErrors));

                // זריקת exception עם פרטי השגיאה
                throw new \RuntimeException(
                    'Failed to insert issue into database. ' .
                        'DB Error: ' . json_encode($dbError) . '. ' .
                        'Validation: ' . json_encode($validationErrors)
                );
            }

            log_message('info', 'Issue created successfully with ID: ' . $issueId);

            // שמירת ליקויים
            if (!empty($data['defects']) && is_array($data['defects'])) {
                foreach ($data['defects'] as $defect) {
                    if (!empty($defect['description'])) {
                        $defectId = $this->defectModel->insert([
                            'uuid' => !empty($defect['uuid']) ? $defect['uuid'] : Uuid::uuid4()->toString(),
                            'issue_id' => $issueId,
                            'description' => $defect['description']
                        ]);

                        if (!$defectId) {
                            throw new \RuntimeException('Failed to insert defect');
                        }
                    }
                }
            }

            // שמירת תקנים
            if (!empty($data['standards']) && is_array($data['standards'])) {
                foreach ($data['standards'] as $index => $standard) {
                    // רק אם יש תמונת תקן
                    if (empty($standard['standard_image'])) {
                        continue;
                    }

                    $standardImagePath = $this->saveIssueImage(
                        $standard['standard_image'],
                        $report['id'],
                        $issueId,
                        'standard_' . $index
                    );

                    $standardId = $this->standardModel->insert([
                        'uuid' => !empty($standard['uuid']) ? $standard['uuid'] : Uuid::uuid4()->toString(),
                        'issue_id' => $issueId,
                        'global_standard_id' => !empty($standard['global_standard_id']) ? (int)$standard['global_standard_id'] : null,
                        'standard_image' => $standardImagePath
                    ]);

                    if (!$standardId) {
                        throw new \RuntimeException('Failed to insert standard');
                    }
                }
            }

            // שמירת תמונות נוספות (תמיכה ב-soft delete ו-caption)
            if (!empty($data['images']) && is_array($data['images'])) {
                foreach ($data['images'] as $index => $image) {
                    // בדיקה אם התמונה כבר קיימת (כולל soft-deleted - withDeleted() כדי למנוע Duplicate UUID)
                    $existingImage = $this->imageModel->withDeleted()->where('uuid', $image['uuid'])->first();

                    if ($existingImage) {
                        // עדכון תמונה קיימת (deleted_at, caption)
                        $updateImageData = [];

                        if (array_key_exists('deleted_at', $image)) {
                            $updateImageData['deleted_at'] = $image['deleted_at'];
                        }

                        if (array_key_exists('caption', $image)) {
                            $updateImageData['caption'] = $image['caption'];
                        }

                        if (!empty($updateImageData)) {
                            $this->imageModel->update($existingImage['id'], $updateImageData);
                        }
                    } else {
                        // תמונה חדשה - רק אם יש data
                        if (!empty($image['data'])) {
                            $imagePath = $this->saveIssueImage(
                                $image['data'],
                                $report['id'],
                                $issueId,
                                'photo_' . $index
                            );

                            // שמירת התמונה המקורית הנקייה אם הועברה (תמונה שנערכה)
                            $originalPath = null;
                            if (!empty($image['original_data'])) {
                                $originalPath = $this->saveIssueImage(
                                    $image['original_data'],
                                    $report['id'],
                                    $issueId,
                                    'original_' . $index
                                );
                            }

                            $imageId = $this->imageModel->insert([
                                'uuid' => !empty($image['uuid']) ? $image['uuid'] : Uuid::uuid4()->toString(),
                                'issue_id' => $issueId,
                                'image_path' => $imagePath,
                                'original_path' => $originalPath,
                                'is_edited' => !empty($originalPath) ? 1 : 0,
                                'caption' => $image['caption'] ?? '',
                                'captured_lat' => $image['captured_lat'] ?? null,
                                'captured_lng' => $image['captured_lng'] ?? null,
                                'captured_at' => $image['captured_at'] ?? null,
                                'deleted_at' => $image['deleted_at'] ?? null
                            ]);

                            if (!$imageId) {
                                throw new \RuntimeException('Failed to insert image');
                            }
                        }
                    }
                }
            }

            // עדכון synced של הדוח - כעת הדוח שונה ויש לסנכרן אותו מחדש
            $this->reportModel->update($report['id'], ['synced' => 0]);

            // סיום Transaction
            // אם לא היו שגיאות עד כאן, transComplete() תבצע COMMIT
            // אם היתה exception, היא תבצע ROLLBACK אוטומטי
            $db->transComplete();

            // בדיקה נוספת (אופציונלית) - במקרה של שגיאת DB שלא זרקה exception
            // זה יכול לקרות במקרים נדירים של בעיות connection או שגיאות DB ברמה נמוכה
            if ($db->transStatus() === false) {
                log_message('error', 'Transaction failed but no exception was thrown');
                return $this->respondError('Failed to save the issue to the database', 500);
            }

            // קבלת התקלה המלאה עם כל הנתונים (category_name, defects, images וכו')
            $newIssue = $this->issueModel->getFullIssue($issueId);
            $newIssue['total_cost'] = $this->issueModel->calculateCost($issueId);

            if (!empty($newIssue['assigned_user_id'])) {
                (new IssueAssignmentNotificationService())->dispatch(
                    (int) $issueId,
                    (int) $newIssue['assigned_user_id']
                );
            }

            return $this->respondSuccess($newIssue, 'Issue saved successfully');
        } catch (\Exception $e) {
            // במקרה של שגיאה - transComplete() תבצע ROLLBACK אוטומטי
            $db->transComplete();

            log_message('error', 'Error creating issue: ' . $e->getMessage());
            log_message('error', 'Stack trace: ' . $e->getTraceAsString());

            return $this->respondError(
                'Failed to save the issue: ' . $e->getMessage(),
                500
            );
        }
    }

    /**
     * עדכון תקלה
     */
    public function updateIssue($issueIdOrUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);
        if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden('You do not have permission to edit reports');
        }

        // תמיכה גם ב-ID מספרי וגם ב-UUID
        if (is_numeric($issueIdOrUuid)) {
            $issue = $this->issueModel->find($issueIdOrUuid);
        } else {
            $issue = $this->issueModel->where('uuid', $issueIdOrUuid)->first();
        }

        if (!$issue) return $this->respondError('Issue not found', 404);

        $issueId = $issue['id'];

        $report = $this->loadReportScoped($user, $issue['report_id']);
        if (!$report || !$this->canAccessIssue($user, $issue)) {
            return $this->respondError('You do not have permission to update this issue', 403);
        }

        $data = $this->request->getJSON(true);

        if (
            array_key_exists('assigned_user_id', $data)
            && !$this->validateAssignee($user, $data['assigned_user_id'])
        ) {
            return $this->respondError('The selected organization member is invalid', 400);
        }

        if (
            array_key_exists('control_status', $data)
            && !in_array($data['control_status'], ['valid', 'invalid', 'needs-improvement', 'not-relevant', 'not-display'], true)
        ) {
            return $this->respondError('The control status is invalid', 400);
        }

        $db = \Config\Database::connect();
        $db->transStart();

        try {
            // עדכון נתוני התקלה הבסיסיים
            $updateData = [];
            $allowedFields = [
                'name',
                'recommendation',
                'location',
                'custom_standard',
                'has_cost',
                'price_per_unit',
                'quantity',
                'unit',
                'status',
                'control_status'
            ];

            if ($this->canViewAllIssues($user)) {
                $allowedFields[] = 'assigned_user_id';
            }

            foreach ($allowedFields as $field) {
                if (array_key_exists($field, $data)) {
                    $updateData[$field] = $field === 'assigned_user_id' && empty($data[$field])
                        ? null
                        : $data[$field];
                }
            }

            $requestedAssigneeId = array_key_exists('assigned_user_id', $updateData)
                ? (int) ($updateData['assigned_user_id'] ?? 0)
                : (int) ($issue['assigned_user_id'] ?? 0);
            if ($requestedAssigneeId !== (int) ($issue['assigned_user_id'] ?? 0)) {
                $updateData['assignment_email_queued_at'] = null;
                $updateData['assignment_email_sent_at'] = null;
            }

            // עדכון קטגוריה לפי category_name (הלקוח שולח שם, לא ID)
            // משתמשים רק בקטגוריות פעילות; לא משחזרים קטגוריות מחוקות
            if (!empty($data['category_name'])) {
                // חיפוש קטגוריה קיימת לפי שם בדוח הנוכחי
                $existingCategory = $this->reportCategoryModel
                    ->where('report_id', $report['id'])
                    ->where('name', $data['category_name'])
                    ->first();

                if ($existingCategory) {
                    $updateData['category_id'] = $existingCategory['id'];
                } else {
                    // יצירת קטגוריה חדשה
                    $newCategoryId = $this->reportCategoryModel->insert([
                        'uuid'      => \Ramsey\Uuid\Uuid::uuid4()->toString(),
                        'report_id' => $report['id'],
                        'name'      => $data['category_name'],
                        'icon'      => $data['category_icon'] ?? null,
                    ]);

                    if (!$newCategoryId) {
                        throw new \RuntimeException('Failed to create report_category during issue update');
                    }
                    $updateData['category_id'] = $newCategoryId;
                    log_message('info', 'Created new report_category (during updateIssue) ID: ' . $newCategoryId);
                }
            }

            $updateData['is_synced'] = 0;

            $this->issueModel->update($issueId, $updateData);

            // עדכון ליקויים (UPSERT לפי UUID)
            if (array_key_exists('defects', $data)) {
                // מחיקה קשה (hard delete) של ליקויים קיימים
                $this->defectModel->where('issue_id', $issueId)->delete(null, true);

                if (is_array($data['defects'])) {
                    foreach ($data['defects'] as $defect) {
                        // דלג על ליקויים מסומנים למחיקה
                        if (!empty($defect['description']) && empty($defect['deleted_at'])) {
                            $this->defectModel->insert([
                                'uuid' => !empty($defect['uuid']) ? $defect['uuid'] : Uuid::uuid4()->toString(),
                                'issue_id' => $issueId,
                                'description' => $defect['description']
                            ]);
                        }
                    }
                }
            }

            // מחיקת תקנים שהמשתמש מחק לפי IDs
            if (array_key_exists('deleted_standard_ids', $data) && is_array($data['deleted_standard_ids']) && count($data['deleted_standard_ids']) > 0) {
                foreach ($data['deleted_standard_ids'] as $standardId) {
                    $standard = $this->standardModel
                        ->where('id', $standardId)
                        ->where('issue_id', $issueId)
                        ->first();
                    if ($standard) {
                        if (!empty($standard['standard_image'])) {
                            $this->deleteImage($standard['standard_image']);
                        }
                        $this->standardModel->delete($standardId);
                    }
                }
            }

            // עדכון תקנים - רק אם יש תקנים חדשים להוסיף
            if (array_key_exists('standards', $data) && is_array($data['standards']) && count($data['standards']) > 0) {
                log_message('debug', 'updateIssue: standards received from client: ' . json_encode($data['standards']));

                $db = \Config\Database::connect();
                foreach ($data['standards'] as $index => $standard) {
                    log_message('debug', 'updateIssue: standard loop #' . $index . ' - UUID from client: ' . ($standard['uuid'] ?? 'MISSING'));

                    // מחיקה לפי UUID — ה-ID המספרי שונה בין SQLite ל-MySQL
                    if (!empty($standard['deleted_at'])) {
                        if (!empty($standard['uuid'])) {
                            $existingStandard = $this->standardModel
                                ->where('uuid', $standard['uuid'])
                                ->where('issue_id', $issueId)
                                ->first();

                            if ($existingStandard) {
                                if (!empty($existingStandard['standard_image'])) {
                                    $this->deleteImage($existingStandard['standard_image']);
                                }
                                $this->standardModel->delete($existingStandard['id']);
                            }
                        }
                        continue;
                    }

                    // דילוג על תקנים שכבר קיימים (בדיקה לפי UUID)
                    if (!empty($standard['uuid'])) {
                        $existingStandard = $db->table('issue_standards')
                            ->where('uuid', $standard['uuid'])
                            ->get()
                            ->getRowArray();

                        if ($existingStandard) {
                            log_message('debug', 'updateIssue: skipping standard - UUID already exists in DB: ' . $standard['uuid']);
                            continue;
                        }
                    }

                    // דילוג על תקנים שכבר קיימים (יש להם id של התקלה)
                    if (isset($standard['id']) && !empty($standard['id'])) {
                        continue;
                    }

                    // רק אם יש תמונת תקן
                    if (empty($standard['standard_image'])) {
                        continue;
                    }

                    $standardImagePath = $this->saveIssueImage(
                        $standard['standard_image'],
                        $issue['report_id'],
                        $issueId,
                        'standard_' . $index
                    );

                    $insertData = [
                        'uuid' => !empty($standard['uuid']) ? $standard['uuid'] : Uuid::uuid4()->toString(),
                        'issue_id' => $issueId,
                        'global_standard_id' => !empty($standard['global_standard_id']) ? (int)$standard['global_standard_id'] : null,
                        'standard_image' => $standardImagePath
                    ];
                    log_message('debug', 'updateIssue: inserting standard with UUID from client: ' . json_encode($insertData));
                    $this->standardModel->insert($insertData);
                }
            }

            // מחיקת תמונות שהמשתמש מחק לפי IDs
            if (array_key_exists('deleted_image_ids', $data) && is_array($data['deleted_image_ids']) && count($data['deleted_image_ids']) > 0) {
                foreach ($data['deleted_image_ids'] as $imageId) {
                    $image = $this->imageModel->find($imageId);
                    if ($image) {
                        $this->deleteImage($image['image_path']);
                        $this->imageModel->delete($imageId);
                    }
                }
            }

            // עדכון תמונות - UPSERT לפי UUID עם תמיכה במחיקה רכה
            if (array_key_exists('images', $data) && is_array($data['images']) && count($data['images']) > 0) {
                foreach ($data['images'] as $index => $image) {
                    if (empty($image['uuid'])) {
                        continue; // דילוג על תמונות ללא UUID
                    }

                    // בדיקה אם התמונה כבר קיימת (כולל soft-deleted - withDeleted() כדי למנוע Duplicate UUID)
                    $existingImage = $this->imageModel->withDeleted()->where('uuid', $image['uuid'])->first();

                    if ($existingImage) {
                        // תמונה קיימת - עדכון
                        $updateImageData = [];

                        // אם יש data חדש - זו תמונה ערוכה, צריך לעדכן את image_path
                        if (!empty($image['data'])) {
                            $newImagePath = $this->saveIssueImage(
                                $image['data'],
                                $issue['report_id'],
                                $issueId,
                                'photo_' . $index
                            );
                            // שמירת התמונה המקורית הנקייה - רק בפעם הראשונה שנערכת
                            if (empty($existingImage['original_path'])) {
                                $updateImageData['original_path'] = $existingImage['image_path'];
                            }
                            $updateImageData['image_path'] = $newImagePath;
                            $updateImageData['is_edited'] = 1;
                        }

                        if (array_key_exists('deleted_at', $image)) {
                            $updateImageData['deleted_at'] = $image['deleted_at'];
                        }

                        if (array_key_exists('caption', $image)) {
                            $updateImageData['caption'] = $image['caption'];
                        }

                        if (!empty($updateImageData)) {
                            $this->imageModel->update($existingImage['id'], $updateImageData);
                        }
                    } else {
                        // תמונה חדשה - הוספה רק אם יש data
                        if (!empty($image['data'])) {
                            $imagePath = $this->saveIssueImage(
                                $image['data'],
                                $issue['report_id'],
                                $issueId,
                                'photo_' . $index
                            );

                            // שמירת התמונה המקורית הנקייה אם הועברה
                            $originalPath = null;
                            if (!empty($image['original_data'])) {
                                $originalPath = $this->saveIssueImage(
                                    $image['original_data'],
                                    $issue['report_id'],
                                    $issueId,
                                    'original_' . $index
                                );
                            }

                            $this->imageModel->insert([
                                'uuid' => $image['uuid'],
                                'issue_id' => $issueId,
                                'image_path' => $imagePath,
                                'original_path' => $originalPath,
                                'is_edited' => !empty($originalPath) ? 1 : 0,
                                'caption' => $image['caption'] ?? '',
                                'captured_lat' => $image['captured_lat'] ?? null,
                                'captured_lng' => $image['captured_lng'] ?? null,
                                'captured_at' => $image['captured_at'] ?? null,
                                'deleted_at' => $image['deleted_at'] ?? null
                            ]);
                        }
                    }
                }
            }

            // עדכון synced של הדוח - כעת הדוח שונה ויש לסנכרן אותו מחדש
            $this->reportModel->update($issue['report_id'], ['synced' => 0]);

            // סיום Transaction
            // אם לא היו שגיאות עד כאן, transComplete() תבצע COMMIT
            // אם היתה exception, היא תבצע ROLLBACK אוטומטי
            $db->transComplete();

            // בדיקה נוספת (אופציונלית) - במקרה של שגיאת DB שלא זרקה exception
            if ($db->transStatus() === false) {
                $dbError = $db->error();
                log_message('error', 'Transaction failed but no exception was thrown during issue update');
                log_message('error', 'DB Error: ' . json_encode($dbError));
                log_message('error', 'Issue ID: ' . $issueId);
                log_message('error', 'Update Data: ' . json_encode($updateData));
                return $this->respondError('Failed to update the issue in the database', 500);
            }

            // קבלת התקלה המלאה עם כל הנתונים (category_name, defects, images וכו')
            $updatedIssue = $this->issueModel->getFullIssue($issueId);
            $updatedIssue['total_cost'] = $this->issueModel->calculateCost($issueId);

            if (!empty($updatedIssue['assigned_user_id'])) {
                (new IssueAssignmentNotificationService())->dispatch(
                    (int) $issueId,
                    (int) $updatedIssue['assigned_user_id']
                );
            }

            return $this->respondSuccess($updatedIssue, 'Issue updated successfully');
        } catch (\Exception $e) {
            // במקרה של שגיאה - transComplete() תבצע ROLLBACK אוטומטי
            $db->transComplete();

            log_message('error', 'Error updating issue: ' . $e->getMessage());
            log_message('error', 'Stack trace: ' . $e->getTraceAsString());

            return $this->respondError(
                'Failed to update the issue: ' . $e->getMessage(),
                500
            );
        }
    }

    /**
     * מחיקת תקלה
     */
    public function deleteIssue($issueIdOrUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);
        if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden('You do not have permission to edit reports');
        }

        // תמיכה גם ב-ID מספרי וגם ב-UUID
        if (is_numeric($issueIdOrUuid)) {
            $issue = $this->issueModel->find($issueIdOrUuid);
        } else {
            $issue = $this->issueModel->where('uuid', $issueIdOrUuid)->first();
        }

        if (!$issue) return $this->respondError('Issue not found', 404);

        $issueId = $issue['id'];

        $report = $this->loadReportScoped($user, $issue['report_id']);
        if (!$report || !$this->canAccessIssue($user, $issue)) {
            return $this->respondError('You do not have permission to delete this issue', 403);
        }

        try {
            // מחיקת תמונות תקנים
            $standards = $this->standardModel->getByIssue($issueId);
            foreach ($standards as $standard) {
                $this->deleteImage($standard['standard_image']);
            }

            // מחיקת תמונות נוספות
            $images = $this->imageModel->getByIssue($issueId);
            foreach ($images as $image) {
                $this->deleteImage($image['image_path']);
            }

            // מחיקת התקלה (Soft Delete - יימחקו גם הליקויים, תקנים ותמונות בגלל CASCADE)
            $this->issueModel->delete($issueId);

            // אם זו היתה התקלה האחרונה בקטגוריה - מחיקה רכה של הקטגוריה
            if (!empty($issue['category_id'])) {
                $remainingIssues = $this->issueModel
                    ->where('category_id', $issue['category_id'])
                    ->where('deleted_at', null)
                    ->countAllResults();

                if ($remainingIssues === 0) {
                    $this->reportCategoryModel->delete($issue['category_id']);
                    log_message('info', 'Soft deleted empty report_category ID: ' . $issue['category_id']);
                }
            }

            // עדכון synced של הדוח
            $this->reportModel->update($issue['report_id'], ['synced' => 0]);

            return $this->respondSuccess(null, 'Issue deleted successfully');
        } catch (\Exception $e) {
            log_message('error', 'Error deleting issue: ' . $e->getMessage());
            return $this->respondError('Failed to delete the issue: ' . $e->getMessage(), 500);
        }
    }

    /**
     * יצירת טקסט לתקלה בעזרת AI
     * POST /api/issues/ai-generate
     */
    public function generateAiIssue()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        $data = $this->request->getJSON(true);
        $description = trim((string)($data['description'] ?? ''));

        if ($description === '') {
            return $this->respondError('The problem description is missing', 400);
        }

        $wordCount = $this->countWords($description);
        if ($wordCount > 100) {
            return $this->respondError('The problem description is limited to 100 words', 400);
        }

        $apiKey = $this->getSetting('api_key', '');
        $aiPrompt = $this->getSetting('ai_prompt', '');

        if ($apiKey === '' || $aiPrompt === '') {
            return $this->respondError('The AI settings are missing', 500);
        }

        // The generated text goes straight into a report, so it has to come back
        // in the language that report is written in.
        $locale = strtolower(substr((string) ($data['locale'] ?? $this->request->getHeaderLine('Accept-Language')), 0, 2));
        $locale = $locale === 'he' ? 'he' : 'en';

        try {
            $result = $this->gptService->generateIssueFields($description, $aiPrompt, $apiKey, $locale);

            if (empty($result['defect']) && empty($result['recommendation']) && empty($result['location'])) {
                return $this->respondError('Invalid AI response', 500);
            }

            return $this->respondSuccess($result, 'AI response generated');
        } catch (\Exception $e) {
            log_message('error', 'AI generate issue error: ' . $e->getMessage());

            if ($e->getCode() === 429) {
                return $this->respondError('The AI service is currently unavailable due to a usage limit. Please try again later or contact the system administrator', 429);
            }

            if (in_array($e->getCode(), [401, 403], true)) {
                return $this->respondError('The connection to the AI service is not configured correctly. Please contact the system administrator', 503);
            }

            return $this->respondError('Failed to generate the issue text', 500);
        }
    }

    // ====================================
    // Helper Functions
    // ====================================

    /**
     * שמירת תמונת תקן — מעתיק קובץ קיים בשרת לתיקיית התקלה
     *
     * @param string $serverPath - נתיב יחסי לקובץ קיים בשרת (uploads/standards/...)
     * @param int $reportId - מזהה הדוח
     * @param int $issueId - מזהה התקלה
     * @param string $prefix - קידומת לשם הקובץ
     * @return string - path יחסי לתמונה החדשה
     */
    private function saveIssueImage($serverPath, $reportId, $issueId, $prefix = 'image')
    {
        // יצירת תיקייה אם לא קיימת: public/uploads/reports/{report_id}/issues/{issue_id}/
        $uploadPath = FCPATH . 'uploads/reports/' . $reportId . '/issues/' . $issueId . '/';

        if (!is_dir($uploadPath)) {
            mkdir($uploadPath, 0755, true);
        }

        // יצירת שם קובץ ייחודי
        $filename = $prefix . '_' . time() . '_' . uniqid() . '.jpg';
        $fullPath = $uploadPath . $filename;

        // Handle base64 data URI (e.g. uploaded from device)
        if (str_starts_with($serverPath, 'data:')) {
            $base64Data = preg_replace('#^data:[a-z]+/[a-z]+;base64,#', '', $serverPath);
            $imageData = base64_decode($base64Data, true);
            if ($imageData === false) {
                throw new \Exception('Failed to decode base64 standard image');
            }
            file_put_contents($fullPath, $imageData);
            return 'uploads/reports/' . $reportId . '/issues/' . $issueId . '/' . $filename;
        }

        // נרמול הנתיב: הסרת / מוביל וקטיעת query string (כמו ?t=123456)
        $cleanPath = strtok(ltrim($serverPath, '/'), '?');
        $existingFile = FCPATH . $cleanPath;

        if (!str_starts_with($cleanPath, 'uploads/') || !file_exists($existingFile)) {
            throw new \Exception('Invalid or missing standard image path: ' . $serverPath);
        }

        if (!copy($existingFile, $fullPath)) {
            throw new \Exception('Failed to copy standard image');
        }

        return 'uploads/reports/' . $reportId . '/issues/' . $issueId . '/' . $filename;
    }

    /**
     * מחיקת תמונה
     */
    private function deleteImage($relativePath)
    {
        if (empty($relativePath)) return;

        $fullPath = FCPATH . $relativePath;

        if (file_exists($fullPath)) {
            unlink($fullPath);
        }
    }

    /**
     * קבלת URL מלא לתמונה
     */
    private function getImageUrl($relativePath)
    {
        if (empty($relativePath)) return null;

        return base_url('uploads/' . $relativePath);
    }

    /**
     * קבלת הגדרה מהטבלה settings
     */
    private function getSetting(string $key, $default = null)
    {
        $setting = $this->settingsModel->where('setting_key', $key)->first();
        return $setting ? $setting['setting_value'] : $default;
    }

    /**
     * ספירת מילים בעברית/אנגלית
     */
    private function countWords(string $text): int
    {
        $words = preg_split('/\s+/u', trim($text));
        $words = array_filter($words, static function ($w) {
            return $w !== '';
        });
        return count($words);
    }

    /**
     * העלאת תמונה רגילה לתקלה (מסנכרון אופליין)
     * POST /api/issues/upload-image
     */
    public function uploadImage()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $issueUuid = $this->request->getPost('issue_uuid');
            $imageUuid = $this->request->getPost('uuid');
            $description = $this->request->getPost('description');
            $type = $this->request->getPost('type') ?: 'issue_image';

            if (empty($issueUuid)) {
                return $this->respondError('The issue UUID is missing', 400);
            }

            // קבלת קובץ התמונה
            $image = $this->request->getFile('image');
            if (!$image || !$image->isValid()) {
                return $this->respondError('No valid image was uploaded', 400);
            }

            // בדיקת סוג קובץ
            if (!in_array($image->getMimeType(), ['image/jpeg', 'image/png', 'image/jpg'])) {
                return $this->respondError('Unsupported file type. Only JPG/PNG are allowed', 400);
            }

            // בדיקת גודל (מקסימום 10MB)
            if ($image->getSize() > 10 * 1024 * 1024) {
                return $this->respondError('The file is too large. Maximum 10MB', 400);
            }

            // קבלת פרטי התקלה
            $issue = $this->issueModel->where('uuid', $issueUuid)->first();
            if (!$issue) {
                return $this->respondError('Issue not found', 404);
            }

            // יצירת תיקייה אם לא קיימת
            $reportId = $issue['report_id'];
            $issueId = $issue['id'];
            $uploadPath = FCPATH . 'uploads/reports/' . $reportId . '/issues/' . $issueId . '/';

            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            // שמירת הקובץ
            $newName = $image->getRandomName();
            $image->move($uploadPath, $newName);

            $relativePath = 'uploads/reports/' . $reportId . '/issues/' . $issueId . '/' . $newName;

            // שמירה בטבלה
            $isEdited = $this->request->getPost('is_edited') === '1';
            $originalPath = null;

            // שמירת תמונה מקורית נקייה אם הועלתה
            $originalImage = $this->request->getFile('original_image');
            if ($originalImage && $originalImage->isValid()) {
                $originalName = $originalImage->getRandomName();
                $originalImage->move($uploadPath, $originalName);
                $originalPath = 'uploads/reports/' . $reportId . '/issues/' . $issueId . '/' . $originalName;
            }

            $imageData = [
                'uuid' => $imageUuid ?: Uuid::uuid4()->toString(),
                'issue_id' => $issue['id'],
                'image_path' => $relativePath,
                'original_path' => $originalPath,
                'is_edited' => $isEdited ? 1 : 0,
                'caption' => $description,
            ];

            $this->imageModel->insert($imageData);

            return $this->respondSuccess([
                'image_path' => $relativePath,
                'image_url' => base_url($relativePath),
                'original_path' => $originalPath,
                'uuid' => $imageData['uuid']
            ], 'Image uploaded successfully');
        } catch (\Exception $e) {
            log_message('error', 'Error uploading image: ' . $e->getMessage());
            return $this->respondError('Failed to upload the image: ' . $e->getMessage(), 500);
        }
    }

    /**
     * העלאת תמונת תקן (מסנכרון אופליין)
     * POST /api/issues/upload-standard-image
     */
    public function uploadStandardImage()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondError('Unauthorized', 401);

        try {
            $issueUuid = $this->request->getPost('issue_uuid');
            $standardUuid = $this->request->getPost('standard_uuid');
            $imageUuid = $this->request->getPost('uuid');
            $description = $this->request->getPost('description');

            if (empty($issueUuid)) {
                return $this->respondError('The issue UUID is missing', 400);
            }

            // קבלת קובץ התמונה
            $image = $this->request->getFile('image');
            if (!$image || !$image->isValid()) {
                return $this->respondError('No valid image was uploaded', 400);
            }

            // בדיקת סוג קובץ
            if (!in_array($image->getMimeType(), ['image/jpeg', 'image/png', 'image/jpg'])) {
                return $this->respondError('Unsupported file type. Only JPG/PNG are allowed', 400);
            }

            // בדיקת גודל (מקסימום 10MB)
            if ($image->getSize() > 10 * 1024 * 1024) {
                return $this->respondError('The file is too large. Maximum 10MB', 400);
            }

            // קבלת פרטי התקלה
            $issue = $this->issueModel->where('uuid', $issueUuid)->first();
            if (!$issue) {
                return $this->respondError('Issue not found', 404);
            }

            // יצירת תיקייה אם לא קיימת
            $reportId = $issue['report_id'];
            $issueId = $issue['id'];
            $uploadPath = FCPATH . 'uploads/reports/' . $reportId . '/issues/' . $issueId . '/standards/';

            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            // שמירת הקובץ
            $newName = $image->getRandomName();
            $image->move($uploadPath, $newName);

            $relativePath = 'uploads/reports/' . $reportId . '/issues/' . $issueId . '/standards/' . $newName;

            // שמירה בטבלת issue_standards
            $standardData = [
                'uuid' => $imageUuid ?: Uuid::uuid4()->toString(),
                'issue_id' => $issue['id'],
                'standard_id' => $standardUuid,
                'standard_image' => $relativePath,
                'description' => $description,
                'user_id' => $user['id']
            ];

            $this->standardModel->insert($standardData);

            return $this->respondSuccess([
                'image_path' => $relativePath,
                'image_url' => base_url($relativePath),
                'uuid' => $standardData['uuid']
            ], 'Standard image uploaded successfully');
        } catch (\Exception $e) {
            log_message('error', 'Error uploading standard image: ' . $e->getMessage());
            return $this->respondError('Failed to upload the standard image: ' . $e->getMessage(), 500);
        }
    }
}
