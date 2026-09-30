<?php

namespace App\Controllers\Api;

use App\Models\WorkLogModel;
use App\Models\WorkLogWorkerModel;
use App\Models\WorkLogNoteModel;
use App\Models\UsersModel;
use App\Models\OrganizationModel;
use App\Models\ReportSettingsModel;
use App\Services\PdfQuotaService;
use App\Traits\BrowsershotTrait;
use App\Libraries\Permissions;

class WorkLogController extends BaseApiController
{
    use BrowsershotTrait;

    protected WorkLogModel $workLogModel;
    protected WorkLogWorkerModel $workerModel;
    protected WorkLogNoteModel $noteModel;
    protected PdfQuotaService $pdfQuotaService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);

        $this->workLogModel = new WorkLogModel();
        $this->workerModel  = new WorkLogWorkerModel();
        $this->noteModel    = new WorkLogNoteModel();
        $this->pdfQuotaService = new PdfQuotaService();
    }

    /**
     * רשימת יומני עבודה של המשתמש (או כל הארגון אם יש הרשאה)
     * GET /api/work-logs
     */
    public function list()
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $viewAll = $this->userHasPermission($userData, Permissions::VIEW_ALL_REPORTS);

        $q = $this->workLogModel->where('deleted_at', null);
        if ($viewAll) {
            $q->where('organization_id', $userData->organization_id);
        } else {
            $q->where('user_id', $userData->user_id);
        }

        $workLogs = $q->orderBy('created_at', 'DESC')->findAll();

        if ($viewAll) {
            $this->attachCreatorNames($workLogs);
        }

        return $this->respondSuccess($workLogs);
    }

    /**
     * יצירת יומן עבודה חדש
     * POST /api/work-logs
     */
    public function create()
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();
        if (!$this->userHasPermission($userData, Permissions::CREATE_REPORTS)) {
            return $this->respondForbidden('You do not have permission to create reports');
        }

        $data = $this->request->getJSON(true) ?? $this->request->getPost();

        $uuid = $data['uuid'] ?? \Ramsey\Uuid\Uuid::uuid4()->toString();

        $usersModel = new UsersModel();
        $currentUser = $usersModel->find($userData->user_id);
        $organizationId = $currentUser['organization_id'] ?? null;

        $workLogData = [
            'uuid'               => $uuid,
            'user_id'            => $userData->user_id,
            'organization_id'    => $organizationId,
            'project_name'       => $data['project_name'] ?? null,
            'file_name'          => $data['file_name'] ?? null,
            'log_date'           => $data['log_date'] ?? null,
            'log_date_from'      => $data['log_date_from'] ?? date('Y-m-d'),
            'log_date_to'        => $data['log_date_to'] ?? date('Y-m-d'),
            'serial_number'      => $data['serial_number'] ?? null,
            'address'            => $data['address'] ?? null,
            'weather'            => $data['weather'] ?? null,
            'work_hours'         => $data['work_hours'] ?? null,
            'project_manager'    => $data['project_manager'] ?? null,
            'site_manager'       => $data['site_manager'] ?? null,
            'additional_roles'   => $data['additional_roles'] ?? null,
            'author_name'        => $data['author_name'] ?? null,
            'receiver_signature' => $data['receiver_signature'] ?? null,
            'supervisor_signature' => $data['supervisor_signature'] ?? null,
            'equipment_materials' => $data['equipment_materials'] ?? null,
            'status'             => 'draft',
            'folder_uuid'        => $data['folder_uuid'] ?? null,
        ];

        $this->workLogModel->insert($workLogData);
        $workLogId = $this->workLogModel->getInsertID();

        // שמירת בעלי תפקידים
        if (!empty($data['workers']) && is_array($data['workers'])) {
            foreach ($data['workers'] as $index => $worker) {
                $this->workerModel->insert([
                    'work_log_id'      => $workLogId,
                    'contractor_name'  => $worker['contractor_name'] ?? null,
                    'workers_count'    => $worker['workers_count'] ?? null,
                    'work_location'    => $worker['work_location'] ?? null,
                    'work_description' => $worker['work_description'] ?? null,
                    'sort_order'       => $index,
                ]);
            }
        }

        // שמירת הערות
        if (!empty($data['notes']) && is_array($data['notes'])) {
            foreach ($data['notes'] as $index => $note) {
                $this->noteModel->insert([
                    'work_log_id' => $workLogId,
                    'note_type'   => $note['note_type'] ?? null,
                    'description' => $note['description'] ?? null,
                    'image_path'  => $note['image_path'] ?? null,
                    'sort_order'  => $index,
                ]);
            }
        }

        $workLog = $this->workLogModel->find($workLogId);

        return $this->respondSuccess([
            'id'   => $workLogId,
            'uuid' => $uuid,
            'work_log' => $workLog,
        ], 'Work log created successfully');
    }

    /**
     * צפייה ביומן עבודה
     * GET /api/work-logs/{uuid}
     */
    public function show($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $workLog = $this->workLogModel->where('uuid', $uuid)->first();
        if (!$workLog) {
            return $this->respondError('Work log not found', 404);
        }

        return $this->respondSuccess($workLog);
    }

    /**
     * צפייה מלאה ביומן עבודה כולל workers + notes
     * GET /api/work-logs/{uuid}/full
     */
    public function getFull($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $workLog = $this->workLogModel->where('uuid', $uuid)->first();
        if (!$workLog) {
            return $this->respondError('Work log not found', 404);
        }

        $workers = $this->workerModel
            ->where('work_log_id', $workLog['id'])
            ->orderBy('sort_order', 'ASC')
            ->findAll();

        $notes = $this->noteModel
            ->where('work_log_id', $workLog['id'])
            ->orderBy('sort_order', 'ASC')
            ->findAll();

        return $this->respondSuccess([
            'work_log' => $workLog,
            'workers'  => $workers,
            'notes'    => $notes,
        ]);
    }

    /**
     * עדכון יומן עבודה
     * PUT /api/work-logs/{uuid}
     */
    public function update($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();
        if (!$this->userHasPermission($userData, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden('You do not have permission to edit reports');
        }

        $workLog = $this->workLogModel->where('uuid', $uuid)->first();
        if (!$workLog) {
            return $this->respondError('Work log not found', 404);
        }

        $data = $this->request->getJSON(true) ?? $this->request->getPost();

        $allowedFields = [
            'project_name',
            'file_name',
            'log_date',
            'log_date_from',
            'log_date_to',
            'serial_number',
            'address',
            'weather',
            'work_hours',
            'project_manager',
            'site_manager',
            'additional_roles',
            'author_name',
            'receiver_signature',
            'supervisor_signature',
            'equipment_materials',
            'status',
            'folder_uuid',
        ];

        $updateData = [];
        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }

        if (!empty($updateData)) {
            $this->workLogModel->update($workLog['id'], $updateData);
        }

        // עדכון workers - מחק והכנס מחדש
        if (isset($data['workers']) && is_array($data['workers'])) {
            $this->workerModel->where('work_log_id', $workLog['id'])->delete();
            foreach ($data['workers'] as $index => $worker) {
                $this->workerModel->insert([
                    'work_log_id'      => $workLog['id'],
                    'contractor_name'  => $worker['contractor_name'] ?? null,
                    'workers_count'    => $worker['workers_count'] ?? null,
                    'work_location'    => $worker['work_location'] ?? null,
                    'work_description' => $worker['work_description'] ?? null,
                    'sort_order'       => $index,
                ]);
            }
        }

        // עדכון notes - מחק והכנס מחדש
        if (isset($data['notes']) && is_array($data['notes'])) {
            $this->noteModel->where('work_log_id', $workLog['id'])->delete();
            foreach ($data['notes'] as $index => $note) {
                $this->noteModel->insert([
                    'work_log_id' => $workLog['id'],
                    'note_type'   => $note['note_type'] ?? null,
                    'description' => $note['description'] ?? null,
                    'image_path'  => $note['image_path'] ?? null,
                    'sort_order'  => $index,
                ]);
            }
        }

        $updated = $this->workLogModel->find($workLog['id']);
        return $this->respondSuccess($updated, 'Work log updated successfully');
    }

    /**
     * מחיקת יומן עבודה (soft delete)
     * DELETE /api/work-logs/{uuid}
     */
    public function delete($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();
        if (!$this->userHasPermission($userData, Permissions::DELETE_REPORTS)) {
            return $this->respondForbidden('You do not have permission to delete reports');
        }

        $workLog = $this->workLogModel->where('uuid', $uuid)->first();
        if (!$workLog) {
            return $this->respondError('Work log not found', 404);
        }

        $this->workLogModel->delete($workLog['id']);
        return $this->respondSuccess(null, 'Work log deleted successfully');
    }

    /**
     * העלאת תמונה להערה
     * POST /api/work-logs/{uuid}/upload-note-image
     */
    public function uploadNoteImage($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $workLog = $this->workLogModel->where('uuid', $uuid)->first();
        if (!$workLog) {
            return $this->respondError('Work log not found', 404);
        }

        $file = $this->request->getFile('image');
        if (!$file || !$file->isValid()) {
            return $this->respondError('No image file was selected');
        }

        if ($file->getSize() > 5 * 1024 * 1024) {
            return $this->respondError('File size is limited to 5MB');
        }

        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file->getMimeType(), $allowedTypes)) {
            return $this->respondError('Invalid file type');
        }

        $usersModel = new UsersModel();
        $currentUser = $usersModel->find($userData->user_id);
        $organizationId = $currentUser['organization_id'] ?? 'default';
        $relativePath = 'uploads/work-logs/' . $organizationId . '/' . $uuid;
        $fullDir = FCPATH . $relativePath;

        if (!is_dir($fullDir)) {
            mkdir($fullDir, 0755, true);
        }

        $newName = $file->getRandomName();
        $file->move($fullDir, $newName);

        $imagePath = '/' . $relativePath . '/' . $newName;

        return $this->respondSuccess([
            'image_path' => $imagePath,
        ], 'Image uploaded successfully');
    }

    /**
     * הפקת PDF של יומן עבודה
     * POST /api/work-logs/{uuid}/generate-pdf
     */
    public function generatePdf($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $workLog = $this->workLogModel->where('uuid', $uuid)->first();
        if (!$workLog) {
            return $this->respondError('Work log not found', 404);
        }

        $userId = $userData->user_id;
        $usersModel = new UsersModel();
        $user = $usersModel->find($userId);
        $organizationId = $user['organization_id'] ?? null;

        // בדיקת מכסת PDF
        if ($organizationId) {
            $quotaCheck = $this->pdfQuotaService->canOrganizationGeneratePdf($organizationId, $userId);

            if (!$quotaCheck['allowed']) {
                $errorMessage = 'Monthly PDF generation quota exceeded';
                $errorCode = 'quota_exceeded';

                if (
                    strpos($quotaCheck['reason'], 'no active subscription') !== false ||
                    strpos($quotaCheck['reason'], 'No active subscription') !== false
                ) {
                    $errorMessage = 'No active subscription. A subscription is required to generate PDF reports';
                    $errorCode = 'no_active_subscription';
                } elseif (strpos($quotaCheck['reason'], 'exceeded') !== false) {
                    $used = $quotaCheck['used'] ?? 0;
                    $limit = $quotaCheck['limit'] ?? 0;
                    $errorMessage = "You have used up your monthly document quota. You have used {$used} of {$limit} reports";
                }

                return $this->respond([
                    'status'     => false,
                    'message'    => $errorMessage,
                    'error_code' => $errorCode,
                    'data'       => [
                        'reason'       => $quotaCheck['reason'],
                        'used'         => $quotaCheck['used'] ?? 0,
                        'limit'        => $quotaCheck['limit'] ?? 0,
                        'remaining'    => $quotaCheck['remaining'] ?? 0,
                        'is_unlimited' => $quotaCheck['is_unlimited'] ?? false,
                    ],
                ]);
            }
        }

        // משיכת נתונים מלאים
        $workers = $this->workerModel
            ->where('work_log_id', $workLog['id'])
            ->orderBy('sort_order', 'ASC')
            ->findAll();

        $notes = $this->noteModel
            ->where('work_log_id', $workLog['id'])
            ->orderBy('sort_order', 'ASC')
            ->findAll();

        // המרת תמונות הערות ל-base64
        foreach ($notes as &$note) {
            if (!empty($note['image_path'])) {
                $note['image_base64'] = $this->imageToBase64($note['image_path']);
            }
        }

        // משיכת פרטי משתמש וארגון
        // $user already fetched above

        $organization = null;
        $orgLogo = null;
        if ($organizationId) {
            $orgModel = new OrganizationModel();
            $organization = $orgModel->find($organizationId);
            if (!empty($organization['logo'])) {
                $orgLogo = $this->imageToBase64($organization['logo']);
            }
        }

        // הגדרות דוח
        $settingsModel = new ReportSettingsModel();
        $settings = $settingsModel->where('organization_id', $organizationId)->first();

        // חתימה
        $signature = null;
        if (!empty($workLog['receiver_signature'])) {
            if (str_starts_with($workLog['receiver_signature'], 'data:image/')) {
                $signature = $workLog['receiver_signature'];
            } else {
                $signature = $this->imageToBase64($workLog['receiver_signature']);
            }
        }

        $supervisorSignature = null;
        if (!empty($workLog['supervisor_signature'])) {
            if (str_starts_with($workLog['supervisor_signature'], 'data:image/')) {
                $supervisorSignature = $workLog['supervisor_signature'];
            } else {
                $supervisorSignature = $this->imageToBase64($workLog['supervisor_signature']);
            }
        }

        $viewData = [
            'workLog'             => $workLog,
            'workers'             => $workers,
            'notes'               => $notes,
            'user'                => $user,
            'organization'        => $organization,
            'orgLogo'             => $orgLogo,
            'settings'            => $settings,
            'signature'           => $signature,
            'supervisorSignature' => $supervisorSignature,
        ];

        // רינדור HTML
        $html = view('pdf/work_log_template', $viewData);

        // יצירת PDF - שימוש ב-BrowsershotTrait
        $reportData = [
            'report'       => $workLog,
            'user'         => $user,
            'organization' => $organization,
        ];
        $pdfContent = $this->generatePdfFromHtml($html, $reportData);

        if (!$pdfContent) {
            return $this->respondError('Failed to generate the PDF', 500);
        }

        // שמירת PDF
        $relativePath = 'uploads/pdfs-worklog/' . $organizationId . '/' . $userId . '/' . $uuid;
        $fullDir = FCPATH . $relativePath;

        if (!is_dir($fullDir)) {
            mkdir($fullDir, 0755, true);
        }

        $baseFileName = !empty($workLog['file_name'])
            ? preg_replace('/[^a-zA-Z0-9_\-\.\x{0590}-\x{05FF}]/u', '_', $workLog['file_name'])
            : 'work_log';
        $fileName = $baseFileName . '_' . date('Y-m-d_H-i') . '.pdf';
        $filePath = $fullDir . '/' . $fileName;

        file_put_contents($filePath, $pdfContent);

        $fileUrl = base_url($relativePath . '/' . $fileName);

        // עדכון סטטוס ל-completed
        $this->workLogModel->update($workLog['id'], ['status' => 'completed']);

        // שליחת מייל בבקגראונד
        if ($settingsModel->isReportEmailEnabled($settings)) {
            $this->sendWorkLogEmailAsync(
                $user['email'],
                $user['first_name'] ?? '',
                $filePath,
                $fileName,
                $workLog
            );
        }

        // רישום מכסת PDF
        if ($organizationId && is_numeric($organizationId)) {
            $this->pdfQuotaService->recordPdfGeneration(
                (int)$organizationId,
                $userId ? (int)$userId : null,
                $workLog['id'],
                $workLog['uuid'],
                '/' . $relativePath . '/' . $fileName,
                strlen($pdfContent)
            );
        }

        // נתוני מכסה מעודכנים
        $quotaInfo = [];
        $pdfUsageData = [];
        if ($organizationId && is_numeric($organizationId)) {
            $usage = $this->pdfQuotaService->getOrganizationPdfUsage((int)$organizationId);
            $quotaInfo = [
                'monthly_used'  => $usage['monthly_count'],
                'monthly_limit' => $usage['monthly_limit'],
                'remaining'     => $usage['remaining'],
                'is_unlimited'  => $usage['is_unlimited'],
            ];
            $pdfUsageData = [
                'monthly_count' => $usage['monthly_count'] ?? 0,
                'total_count'   => $usage['total_count'] ?? 0,
                'monthly_limit' => $usage['monthly_limit'] ?? 0,
                'is_unlimited'  => $usage['is_unlimited'] ?? false,
                'remaining'     => $usage['remaining'] ?? 0,
                'usage_percent' => $usage['usage_percent'] ?? 0,
                'plan_name'     => $usage['plan_name'] ?? 'Trial',
                'plan_slug'     => $usage['plan_slug'] ?? 'trial',
            ];
        }

        return $this->respondSuccess([
            'file_name' => $fileName,
            'file_url'  => $fileUrl,
            'file_path' => '/' . $relativePath . '/' . $fileName,
            'file_size' => strlen($pdfContent),
            'quota'     => $quotaInfo,
            'pdf_usage' => $pdfUsageData,
        ], 'Work log PDF generated successfully');
    }

    /**
     * צפייה ב-PDF שנשמר
     * GET /work-logs/view/{uuid}
     */
    public function viewPdf($uuid)
    {
        $workLog = $this->workLogModel->where('uuid', $uuid)->first();
        if (!$workLog) {
            return $this->respond(['status' => false, 'message' => 'Not found'], 404);
        }

        $organizationId = $workLog['organization_id'] ?? 'default';
        $userId = $workLog['user_id'];
        $pdfDir = FCPATH . 'uploads/pdfs-worklog/' . $organizationId . '/' . $userId . '/' . $uuid;

        if (!is_dir($pdfDir)) {
            return $this->respond(['status' => false, 'message' => 'PDF not found'], 404);
        }

        $files = glob($pdfDir . '/*.pdf');
        if (empty($files)) {
            return $this->respond(['status' => false, 'message' => 'PDF not found'], 404);
        }

        // הקובץ האחרון (החדש ביותר)
        usort($files, fn($a, $b) => filemtime($b) - filemtime($a));
        $latestPdf = $files[0];

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . basename($latestPdf) . '"')
            ->setBody(file_get_contents($latestPdf));
    }

    /**
     * שכפול יומן עבודה (כולל workers + notes)
     * POST /api/work-logs/{uuid}/duplicate
     */
    public function duplicate($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();
        if (!$this->userHasPermission($userData, Permissions::DUPLICATE_REPORTS)) {
            return $this->respondForbidden('You do not have permission to duplicate reports');
        }

        $original = $this->workLogModel->where('uuid', $uuid)->first();
        if (!$original) {
            return $this->respondError('Work log not found', 404);
        }

        $db = \Config\Database::connect();
        $db->transStart();

        try {
            $newUuid  = \Ramsey\Uuid\Uuid::uuid4()->toString();
            $newTitle = ($original['project_name'] ?? 'Work Log') . ' - Copy';

            $origFileName = $original['file_name'] ?? '';
            $dotPos = strrpos($origFileName, '.');
            $newFileName = $dotPos !== false
                ? substr($origFileName, 0, $dotPos) . ' - Copy' . substr($origFileName, $dotPos)
                : $origFileName . ' - Copy';

            $newLogData = [
                'uuid'                => $newUuid,
                'user_id'             => $original['user_id'],
                'organization_id'     => $original['organization_id'],
                'project_name'        => $newTitle,
                'file_name'           => $newFileName,
                'log_date'            => $original['log_date'],
                'log_date_from'       => $original['log_date_from'],
                'log_date_to'         => $original['log_date_to'],
                'serial_number'       => $original['serial_number'],
                'address'             => $original['address'],
                'weather'             => $original['weather'],
                'work_hours'          => $original['work_hours'],
                'project_manager'     => $original['project_manager'],
                'site_manager'        => $original['site_manager'],
                'author_name'         => $original['author_name'],
                'receiver_signature'  => null, // לא מעתיקים חתימה
                'supervisor_signature' => null,
                'equipment_materials' => $original['equipment_materials'],
                'status'              => 'draft',
                'folder_uuid'         => $original['folder_uuid'],
            ];

            $this->workLogModel->insert($newLogData);
            $newId = $this->workLogModel->getInsertID();

            // שכפול workers
            $workers = $this->workerModel
                ->where('work_log_id', $original['id'])
                ->orderBy('sort_order', 'ASC')
                ->findAll();

            foreach ($workers as $worker) {
                $this->workerModel->insert([
                    'work_log_id'      => $newId,
                    'contractor_name'  => $worker['contractor_name'],
                    'workers_count'    => $worker['workers_count'],
                    'work_location'    => $worker['work_location'],
                    'work_description' => $worker['work_description'],
                    'sort_order'       => $worker['sort_order'],
                ]);
            }

            // שכפול notes (כולל תמונות)
            $notes = $this->noteModel
                ->where('work_log_id', $original['id'])
                ->orderBy('sort_order', 'ASC')
                ->findAll();

            $organizationId = $original['organization_id'] ?? 'default';
            $newImgDir = FCPATH . 'uploads/work-logs/' . $organizationId . '/' . $newUuid;

            foreach ($notes as $note) {
                $newImagePath = null;

                if (!empty($note['image_path'])) {
                    $srcFile = FCPATH . ltrim($note['image_path'], '/');
                    if (file_exists($srcFile)) {
                        if (!is_dir($newImgDir)) {
                            mkdir($newImgDir, 0755, true);
                        }
                        $ext        = pathinfo($srcFile, PATHINFO_EXTENSION);
                        $newName    = bin2hex(random_bytes(8)) . '.' . $ext;
                        $destFile   = $newImgDir . '/' . $newName;
                        if (copy($srcFile, $destFile)) {
                            $newImagePath = '/uploads/work-logs/' . $organizationId . '/' . $newUuid . '/' . $newName;
                        }
                    }
                }

                $this->noteModel->insert([
                    'work_log_id' => $newId,
                    'note_type'   => $note['note_type'],
                    'description' => $note['description'],
                    'image_path'  => $newImagePath,
                    'sort_order'  => $note['sort_order'],
                ]);
            }

            $db->transComplete();

            if ($db->transStatus() === false) {
                return $this->respondError('Failed to duplicate the work log', 500);
            }

            return $this->respondSuccess([
                'id'           => $newId,
                'uuid'         => $newUuid,
                'project_name' => $newTitle,
            ], 'Work log duplicated successfully');
        } catch (\Exception $e) {
            $db->transRollback();
            return $this->respondError($e->getMessage(), 500);
        }
    }

    /**
     * שליחת מייל יומן עבודה בבקגראונד
     */
    protected function sendWorkLogEmailAsync(string $email, string $userName, string $filePath, string $fileName, array $workLog): void
    {
        try {
            $reportTitle = $workLog['project_name'] ?? 'Work Log';
            $reportDate = !empty($workLog['log_date'])
                ? date('d/m/Y', strtotime($workLog['log_date']))
                : date('d/m/Y');

            $sparkPath = FCPATH . '../spark';

            $data = [
                'email'       => $email,
                'userName'    => $userName,
                'filePath'    => $filePath,
                'reportTitle' => $reportTitle,
                'reportDate'  => $reportDate,
                'baseUrl'     => base_url(),
                'template'    => 'emails/work_log_ready',
                'subject'     => 'SimpleAI work log - ' . $reportTitle,
            ];
            $encodedData = base64_encode(json_encode($data));

            $command = sprintf('php %s email:send-report %s', $sparkPath, $encodedData);

            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                $fullCommand = 'start /B ' . $command . ' > NUL 2>&1';
                pclose(popen($fullCommand, 'r'));
            } else {
                $fullCommand = $command . ' > /dev/null 2>&1 &';
                exec($fullCommand);
            }

            log_message('info', 'Work log email queued for: ' . $email);
        } catch (\Exception $e) {
            log_message('error', 'Failed to queue work log email: ' . $e->getMessage());
        }
    }
}
