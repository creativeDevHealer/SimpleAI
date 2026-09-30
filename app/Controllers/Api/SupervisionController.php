<?php

namespace App\Controllers\Api;

use App\Models\SupervisionReportModel;
use App\Models\SupervisionReportNoteModel;
use App\Models\UsersModel;
use App\Models\OrganizationModel;
use App\Models\ReportSettingsModel;
use App\Services\PdfQuotaService;
use App\Traits\BrowsershotTrait;
use App\Libraries\Permissions;

class SupervisionController extends BaseApiController
{
    use BrowsershotTrait;

    protected SupervisionReportModel     $reportModel;
    protected SupervisionReportNoteModel $noteModel;
    protected PdfQuotaService            $pdfQuotaService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);

        $this->reportModel     = new SupervisionReportModel();
        $this->noteModel       = new SupervisionReportNoteModel();
        $this->pdfQuotaService = new PdfQuotaService();
    }

    /**
     * GET /api/supervision-reports
     */
    public function list()
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $viewAll = $this->userHasPermission($userData, \App\Libraries\Permissions::VIEW_ALL_REPORTS);

        $q = $this->reportModel->where('deleted_at', null);
        if ($viewAll) {
            $q->where('organization_id', $userData->organization_id);
        } else {
            $q->where('user_id', $userData->user_id);
        }

        $reports = $q->orderBy('created_at', 'DESC')->findAll();

        if ($viewAll) {
            $this->attachCreatorNames($reports);
        }

        return $this->respondSuccess($reports);
    }

    /**
     * POST /api/supervision-reports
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

        $usersModel     = new UsersModel();
        $currentUser    = $usersModel->find($userData->user_id);
        $organizationId = $currentUser['organization_id'] ?? null;

        $reportData = [
            'uuid'                 => $uuid,
            'user_id'              => $userData->user_id,
            'organization_id'      => $organizationId,
            'project_name'         => $data['project_name'] ?? null,
            'file_name'            => $data['file_name'] ?? null,
            'log_date_from'        => $data['log_date_from'] ?? date('Y-m-d'),
            'log_date_to'          => $data['log_date_to'] ?? date('Y-m-d'),
            'serial_number'        => $data['serial_number'] ?? null,
            'address'              => $data['address'] ?? null,
            'attendees'            => $data['attendees'] ?? null,
            'additional_roles'     => $data['additional_roles'] ?? null,
            'author_name'          => $data['author_name'] ?? null,
            'receiver_signature'   => $data['receiver_signature'] ?? null,
            'supervisor_signature' => $data['supervisor_signature'] ?? null,
            'status'               => 'draft',
            'folder_uuid'          => $data['folder_uuid'] ?? null,
        ];

        $this->reportModel->insert($reportData);
        $reportId = $this->reportModel->getInsertID();

        if (!empty($data['notes']) && is_array($data['notes'])) {
            foreach ($data['notes'] as $index => $note) {
                $imagePaths = $this->normalizeNoteImagePaths($note);
                $this->noteModel->insert([
                    'supervision_report_id' => $reportId,
                    'note_type'             => $note['note_type'] ?? null,
                    'description'           => $note['description'] ?? null,
                    'image_path'            => $imagePaths[0] ?? null,
                    'image_paths'           => $imagePaths ? json_encode($imagePaths, JSON_UNESCAPED_SLASHES) : null,
                    'treatment_text'        => $note['treatment_text'] ?? null,
                    'sort_order'            => $index,
                ]);
            }
        }

        $report = $this->reportModel->find($reportId);

        return $this->respondSuccess([
            'id'     => $reportId,
            'uuid'   => $uuid,
            'report' => $report,
        ], 'Supervision report created successfully');
    }

    /**
     * GET /api/supervision-reports/{uuid}
     */
    public function show($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $report = $this->reportModel->where('uuid', $uuid)->first();
        if (!$report) {
            return $this->respondError('Supervision report not found', 404);
        }

        return $this->respondSuccess($report);
    }

    /**
     * GET /api/supervision-reports/{uuid}/full
     */
    public function getFull($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $report = $this->reportModel->where('uuid', $uuid)->first();
        if (!$report) {
            return $this->respondError('Supervision report not found', 404);
        }

        $notes = $this->noteModel
            ->where('supervision_report_id', $report['id'])
            ->orderBy('sort_order', 'ASC')
            ->findAll();
        $notes = $this->hydrateNoteImagePaths($notes);

        return $this->respondSuccess([
            'report' => $report,
            'notes'  => $notes,
        ]);
    }

    /**
     * PUT /api/supervision-reports/{uuid}
     */
    public function update($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();
        if (!$this->userHasPermission($userData, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden('You do not have permission to edit reports');
        }

        $report = $this->reportModel->where('uuid', $uuid)->first();
        if (!$report) {
            return $this->respondError('Supervision report not found', 404);
        }

        $data = $this->request->getJSON(true) ?? $this->request->getPost();

        $allowedFields = [
            'project_name',
            'file_name',
            'log_date_from',
            'log_date_to',
            'serial_number',
            'address',
            'attendees',
            'additional_roles',
            'author_name',
            'receiver_signature',
            'supervisor_signature',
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
            $this->reportModel->update($report['id'], $updateData);
        }

        if (isset($data['notes']) && is_array($data['notes'])) {
            $this->noteModel->where('supervision_report_id', $report['id'])->delete();
            foreach ($data['notes'] as $index => $note) {
                $imagePaths = $this->normalizeNoteImagePaths($note);
                $this->noteModel->insert([
                    'supervision_report_id' => $report['id'],
                    'note_type'             => $note['note_type'] ?? null,
                    'description'           => $note['description'] ?? null,
                    'image_path'            => $imagePaths[0] ?? null,
                    'image_paths'           => $imagePaths ? json_encode($imagePaths, JSON_UNESCAPED_SLASHES) : null,
                    'treatment_text'        => $note['treatment_text'] ?? null,
                    'sort_order'            => $index,
                ]);
            }
        }

        $updated = $this->reportModel->find($report['id']);
        return $this->respondSuccess($updated, 'Supervision report updated successfully');
    }

    /**
     * DELETE /api/supervision-reports/{uuid}
     */
    public function delete($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();
        if (!$this->userHasPermission($userData, Permissions::DELETE_REPORTS)) {
            return $this->respondForbidden('You do not have permission to delete reports');
        }

        $report = $this->reportModel->where('uuid', $uuid)->first();
        if (!$report) {
            return $this->respondError('Supervision report not found', 404);
        }

        $this->reportModel->delete($report['id']);
        return $this->respondSuccess(null, 'Supervision report deleted successfully');
    }

    /**
     * POST /api/supervision-reports/{uuid}/upload-note-image
     */
    public function uploadNoteImage($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $report = $this->reportModel->where('uuid', $uuid)->first();
        if (!$report) {
            return $this->respondError('Supervision report not found', 404);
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

        $usersModel     = new UsersModel();
        $currentUser    = $usersModel->find($userData->user_id);
        $organizationId = $currentUser['organization_id'] ?? 'default';
        $relativePath   = 'uploads/supervision-reports/' . $organizationId . '/' . $uuid;
        $fullDir        = FCPATH . $relativePath;

        if (!is_dir($fullDir)) {
            mkdir($fullDir, 0755, true);
        }

        $newName    = $file->getRandomName();
        $file->move($fullDir, $newName);
        $imagePath  = '/' . $relativePath . '/' . $newName;

        return $this->respondSuccess(['image_path' => $imagePath], 'Image uploaded successfully');
    }

    /**
     * POST /api/supervision-reports/{uuid}/generate-pdf
     */
    public function generatePdf($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $report = $this->reportModel->where('uuid', $uuid)->first();
        if (!$report) {
            return $this->respondError('Supervision report not found', 404);
        }

        $userId         = $userData->user_id;
        $usersModel     = new UsersModel();
        $user           = $usersModel->find($userId);
        $organizationId = $user['organization_id'] ?? null;

        // בדיקת מכסת PDF
        if ($organizationId) {
            $quotaCheck = $this->pdfQuotaService->canOrganizationGeneratePdf($organizationId, $userId);

            if (!$quotaCheck['allowed']) {
                $errorMessage = 'Monthly PDF generation quota exceeded';
                $errorCode    = 'quota_exceeded';

                if (
                    strpos($quotaCheck['reason'], 'no active subscription') !== false ||
                    strpos($quotaCheck['reason'], 'No active subscription') !== false
                ) {
                    $errorMessage = 'No active subscription. A subscription is required to generate PDF reports';
                    $errorCode    = 'no_active_subscription';
                } elseif (strpos($quotaCheck['reason'], 'exceeded') !== false) {
                    $used         = $quotaCheck['used'] ?? 0;
                    $limit        = $quotaCheck['limit'] ?? 0;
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

        // המרת תמונות ל-base64
        $notes = $this->noteModel
            ->where('supervision_report_id', $report['id'])
            ->orderBy('sort_order', 'ASC')
            ->findAll();

        foreach ($notes as &$note) {
            $note['image_base64s'] = [];
            foreach ($this->normalizeNoteImagePaths($note) as $imagePath) {
                $imageBase64 = $this->imageToBase64($imagePath);
                if ($imageBase64) {
                    $note['image_base64s'][] = $imageBase64;
                }
            }
            $note['image_base64'] = $note['image_base64s'][0] ?? null;
        }
        unset($note);

        $organization = null;
        $orgLogo      = null;
        if ($organizationId) {
            $orgModel     = new OrganizationModel();
            $organization = $orgModel->find($organizationId);
            if (!empty($organization['logo'])) {
                $orgLogo = $this->imageToBase64($organization['logo']);
            }
        }

        $settingsModel = new ReportSettingsModel();
        $settings      = $settingsModel->where('organization_id', $organizationId)->first();

        $signature = null;
        if (!empty($report['receiver_signature'])) {
            if (str_starts_with($report['receiver_signature'], 'data:image/')) {
                $signature = $report['receiver_signature'];
            } else {
                $signature = $this->imageToBase64($report['receiver_signature']);
            }
        }

        $supervisorSignature = null;
        if (!empty($report['supervisor_signature'])) {
            if (str_starts_with($report['supervisor_signature'], 'data:image/')) {
                $supervisorSignature = $report['supervisor_signature'];
            } else {
                $supervisorSignature = $this->imageToBase64($report['supervisor_signature']);
            }
        }

        $viewData = [
            'report'              => $report,
            'notes'               => $notes,
            'user'                => $user,
            'organization'        => $organization,
            'orgLogo'             => $orgLogo,
            'settings'            => $settings,
            'signature'           => $signature,
            'supervisorSignature' => $supervisorSignature,
        ];

        $html = view('pdf/supervision_template', $viewData);

        $reportData = [
            'report'       => $report,
            'user'         => $user,
            'organization' => $organization,
        ];
        $pdfContent = $this->generatePdfFromHtml($html, $reportData);

        if (!$pdfContent) {
            return $this->respondError('Failed to generate the PDF', 500);
        }

        $relativePath = 'uploads/pdfs-supervision/' . $organizationId . '/' . $userId . '/' . $uuid;
        $fullDir      = FCPATH . $relativePath;

        if (!is_dir($fullDir)) {
            mkdir($fullDir, 0755, true);
        }

        $baseFileName = !empty($report['file_name'])
            ? preg_replace('/[^a-zA-Z0-9_\-\.\x{0590}-\x{05FF}]/u', '_', $report['file_name'])
            : 'supervision_report';
        $fileName = $baseFileName . '_' . date('Y-m-d_H-i') . '.pdf';
        $filePath = $fullDir . '/' . $fileName;

        file_put_contents($filePath, $pdfContent);

        $fileUrl = base_url($relativePath . '/' . $fileName);

        $this->reportModel->update($report['id'], ['status' => 'completed']);

        if ($settingsModel->isReportEmailEnabled($settings)) {
            $this->sendSupervisionEmailAsync(
                $user['email'],
                $user['first_name'] ?? '',
                $filePath,
                $fileName,
                $report
            );
        }

        if ($organizationId && is_numeric($organizationId)) {
            $this->pdfQuotaService->recordPdfGeneration(
                (int)$organizationId,
                $userId ? (int)$userId : null,
                $report['id'],
                $report['uuid'],
                '/' . $relativePath . '/' . $fileName,
                strlen($pdfContent)
            );
        }

        $quotaInfo   = [];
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
        ], 'Supervision report PDF generated successfully');
    }

    /**
     * GET /supervision-reports/view/{uuid}
     */
    public function viewPdf($uuid)
    {
        $report = $this->reportModel->where('uuid', $uuid)->first();
        if (!$report) {
            return $this->respond(['status' => false, 'message' => 'Not found'], 404);
        }

        $organizationId = $report['organization_id'] ?? 'default';
        $userId         = $report['user_id'];
        $pdfDir         = FCPATH . 'uploads/pdfs-supervision/' . $organizationId . '/' . $userId . '/' . $uuid;

        if (!is_dir($pdfDir)) {
            return $this->respond(['status' => false, 'message' => 'PDF not found'], 404);
        }

        $files = glob($pdfDir . '/*.pdf');
        if (empty($files)) {
            return $this->respond(['status' => false, 'message' => 'PDF not found'], 404);
        }

        usort($files, fn($a, $b) => filemtime($b) - filemtime($a));
        $latestPdf = $files[0];

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . basename($latestPdf) . '"')
            ->setBody(file_get_contents($latestPdf));
    }

    /**
     * POST /api/supervision-reports/{uuid}/duplicate
     */
    public function duplicate($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();
        if (!$this->userHasPermission($userData, Permissions::DUPLICATE_REPORTS)) {
            return $this->respondForbidden('You do not have permission to duplicate reports');
        }

        $original = $this->reportModel->where('uuid', $uuid)->first();
        if (!$original) {
            return $this->respondError('Supervision report not found', 404);
        }

        $db = \Config\Database::connect();
        $db->transStart();

        try {
            $newUuid     = \Ramsey\Uuid\Uuid::uuid4()->toString();
            $newTitle    = ($original['project_name'] ?? 'Supervision Report') . ' - Copy';

            $origFileName = $original['file_name'] ?? '';
            $dotPos       = strrpos($origFileName, '.');
            $newFileName  = $dotPos !== false
                ? substr($origFileName, 0, $dotPos) . ' - Copy' . substr($origFileName, $dotPos)
                : $origFileName . ' - Copy';

            $newReportData = [
                'uuid'                 => $newUuid,
                'user_id'              => $original['user_id'],
                'organization_id'      => $original['organization_id'],
                'project_name'         => $newTitle,
                'file_name'            => $newFileName,
                'log_date_from'        => $original['log_date_from'],
                'log_date_to'          => $original['log_date_to'],
                'serial_number'        => $original['serial_number'],
                'address'              => $original['address'],
                'attendees'            => $original['attendees'],
                'additional_roles'     => $original['additional_roles'],
                'author_name'          => $original['author_name'],
                'receiver_signature'   => null,
                'supervisor_signature' => null,
                'status'               => 'draft',
                'folder_uuid'          => $original['folder_uuid'],
            ];

            $this->reportModel->insert($newReportData);
            $newId = $this->reportModel->getInsertID();

            $notes          = $this->noteModel
                ->where('supervision_report_id', $original['id'])
                ->orderBy('sort_order', 'ASC')
                ->findAll();

            $organizationId = $original['organization_id'] ?? 'default';
            $newImgDir      = FCPATH . 'uploads/supervision-reports/' . $organizationId . '/' . $newUuid;

            foreach ($notes as $note) {
                $newImagePaths = [];

                foreach ($this->normalizeNoteImagePaths($note) as $imagePath) {
                    $srcFile = FCPATH . ltrim($imagePath, '/');
                    if (file_exists($srcFile)) {
                        if (!is_dir($newImgDir)) {
                            mkdir($newImgDir, 0755, true);
                        }
                        $ext      = pathinfo($srcFile, PATHINFO_EXTENSION);
                        $newName  = bin2hex(random_bytes(8)) . '.' . $ext;
                        $destFile = $newImgDir . '/' . $newName;
                        if (copy($srcFile, $destFile)) {
                            $newImagePaths[] = '/uploads/supervision-reports/' . $organizationId . '/' . $newUuid . '/' . $newName;
                        }
                    }
                }

                $this->noteModel->insert([
                    'supervision_report_id' => $newId,
                    'note_type'             => $note['note_type'],
                    'description'           => $note['description'],
                    'image_path'            => $newImagePaths[0] ?? null,
                    'image_paths'           => $newImagePaths ? json_encode($newImagePaths, JSON_UNESCAPED_SLASHES) : null,
                    'treatment_text'        => $note['treatment_text'],
                    'sort_order'            => $note['sort_order'],
                ]);
            }

            $db->transComplete();

            if ($db->transStatus() === false) {
                return $this->respondError('Failed to duplicate the supervision report', 500);
            }

            return $this->respondSuccess([
                'id'           => $newId,
                'uuid'         => $newUuid,
                'project_name' => $newTitle,
            ], 'Supervision report duplicated successfully');
        } catch (\Exception $e) {
            $db->transRollback();
            return $this->respondError($e->getMessage(), 500);
        }
    }

    private function normalizeNoteImagePaths(array $note): array
    {
        $imagePaths = $note['image_paths'] ?? [];
        if (is_string($imagePaths)) {
            $imagePaths = json_decode($imagePaths, true) ?? [];
        }
        if (!is_array($imagePaths)) {
            $imagePaths = [];
        }
        if (empty($imagePaths) && !empty($note['image_path'])) {
            $imagePaths = [$note['image_path']];
        }

        return array_values(array_unique(array_filter($imagePaths, 'is_string')));
    }

    private function hydrateNoteImagePaths(array $notes): array
    {
        foreach ($notes as &$note) {
            $note['image_paths'] = $this->normalizeNoteImagePaths($note);
            $note['image_path'] = $note['image_paths'][0] ?? null;
        }
        unset($note);

        return $notes;
    }

    protected function sendSupervisionEmailAsync(string $email, string $userName, string $filePath, string $fileName, array $report): void
    {
        try {
            $reportTitle = $report['project_name'] ?? 'Supervision Report';
            $reportDate  = !empty($report['log_date_from'])
                ? date('d/m/Y', strtotime($report['log_date_from']))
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
                'subject'     => 'SimpleAI supervision report - ' . $reportTitle,
            ];
            $encodedData = base64_encode(json_encode($data));
            $command     = sprintf('php %s email:send-report %s', $sparkPath, $encodedData);

            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                $fullCommand = 'start /B ' . $command . ' > NUL 2>&1';
                pclose(popen($fullCommand, 'r'));
            } else {
                $fullCommand = $command . ' > /dev/null 2>&1 &';
                exec($fullCommand);
            }
        } catch (\Exception $e) {
            log_message('error', 'Failed to queue supervision email: ' . $e->getMessage());
        }
    }
}
