<?php

namespace App\Controllers\Api;

use App\Models\MeetingSummaryReportModel;
use App\Models\MeetingSummaryNoteModel;
use App\Models\UsersModel;
use App\Models\OrganizationModel;
use App\Models\ReportSettingsModel;
use App\Services\PdfQuotaService;
use App\Traits\BrowsershotTrait;
use App\Libraries\Permissions;

class MeetingSummaryController extends BaseApiController
{
    use BrowsershotTrait;

    protected MeetingSummaryReportModel $reportModel;
    protected MeetingSummaryNoteModel   $noteModel;
    protected PdfQuotaService           $pdfQuotaService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);

        $this->reportModel     = new MeetingSummaryReportModel();
        $this->noteModel       = new MeetingSummaryNoteModel();
        $this->pdfQuotaService = new PdfQuotaService();
    }

    /**
     * GET /api/meeting-summaries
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
     * POST /api/meeting-summaries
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
            'meeting_date'         => $data['meeting_date'] ?? date('Y-m-d'),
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
                $this->noteModel->insert([
                    'meeting_summary_report_id' => $reportId,
                    'note_type'                 => $note['note_type'] ?? null,
                    'description'               => $note['description'] ?? null,
                    'treatment_text'            => $note['treatment_text'] ?? null,
                    'sort_order'                => $index,
                ]);
            }
        }

        $report = $this->reportModel->find($reportId);

        return $this->respondSuccess([
            'id'     => $reportId,
            'uuid'   => $uuid,
            'report' => $report,
        ], 'Meeting summary created successfully');
    }

    /**
     * GET /api/meeting-summaries/{uuid}
     */
    public function show($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $report = $this->reportModel->where('uuid', $uuid)->first();
        if (!$report) {
            return $this->respondError('Meeting summary not found', 404);
        }

        return $this->respondSuccess($report);
    }

    /**
     * GET /api/meeting-summaries/{uuid}/full
     */
    public function getFull($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $report = $this->reportModel->where('uuid', $uuid)->first();
        if (!$report) {
            return $this->respondError('Meeting summary not found', 404);
        }

        $notes = $this->noteModel
            ->where('meeting_summary_report_id', $report['id'])
            ->orderBy('sort_order', 'ASC')
            ->findAll();

        return $this->respondSuccess([
            'report' => $report,
            'notes'  => $notes,
        ]);
    }

    /**
     * PUT /api/meeting-summaries/{uuid}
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
            return $this->respondError('Meeting summary not found', 404);
        }

        $data = $this->request->getJSON(true) ?? $this->request->getPost();

        $allowedFields = [
            'project_name',
            'file_name',
            'meeting_date',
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
            $this->noteModel->where('meeting_summary_report_id', $report['id'])->delete();
            foreach ($data['notes'] as $index => $note) {
                $this->noteModel->insert([
                    'meeting_summary_report_id' => $report['id'],
                    'note_type'                 => $note['note_type'] ?? null,
                    'description'               => $note['description'] ?? null,
                    'treatment_text'            => $note['treatment_text'] ?? null,
                    'sort_order'                => $index,
                ]);
            }
        }

        $updated = $this->reportModel->find($report['id']);
        return $this->respondSuccess($updated, 'Meeting summary updated successfully');
    }

    /**
     * DELETE /api/meeting-summaries/{uuid}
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
            return $this->respondError('Meeting summary not found', 404);
        }

        $this->reportModel->delete($report['id']);
        return $this->respondSuccess(null, 'Meeting summary deleted successfully');
    }

    /**
     * POST /api/meeting-summaries/{uuid}/generate-pdf
     */
    public function generatePdf($uuid)
    {
        $userData = $this->checkToken();
        if (!$userData) return $this->respondUnauthorized();

        $report = $this->reportModel->where('uuid', $uuid)->first();
        if (!$report) {
            return $this->respondError('Meeting summary not found', 404);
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

        $notes = $this->noteModel
            ->where('meeting_summary_report_id', $report['id'])
            ->orderBy('sort_order', 'ASC')
            ->findAll();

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

        $html = view('pdf/meeting_summary_template', $viewData);

        $reportData = [
            'report'       => $report,
            'user'         => $user,
            'organization' => $organization,
        ];
        $pdfContent = $this->generatePdfFromHtml($html, $reportData);

        if (!$pdfContent) {
            return $this->respondError('Failed to generate the PDF', 500);
        }

        $relativePath = 'uploads/pdfs-meeting-summary/' . $organizationId . '/' . $userId . '/' . $uuid;
        $fullDir      = FCPATH . $relativePath;

        if (!is_dir($fullDir)) {
            mkdir($fullDir, 0755, true);
        }

        $baseFileName = !empty($report['file_name'])
            ? preg_replace('/[^a-zA-Z0-9_\-\.\x{0590}-\x{05FF}]/u', '_', $report['file_name'])
            : 'meeting_summary';
        $fileName = $baseFileName . '_' . date('Y-m-d_H-i') . '.pdf';
        $filePath = $fullDir . '/' . $fileName;

        file_put_contents($filePath, $pdfContent);

        $fileUrl = base_url($relativePath . '/' . $fileName);

        $this->reportModel->update($report['id'], ['status' => 'completed']);

        if ($settingsModel->isReportEmailEnabled($settings)) {
            $this->sendMeetingSummaryEmailAsync(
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
        ], 'Meeting summary PDF generated successfully');
    }

    /**
     * GET /meeting-summaries/view/{uuid}
     */
    public function viewPdf($uuid)
    {
        $report = $this->reportModel->where('uuid', $uuid)->first();
        if (!$report) {
            return $this->respond(['status' => false, 'message' => 'Not found'], 404);
        }

        $organizationId = $report['organization_id'] ?? 'default';
        $userId         = $report['user_id'];
        $pdfDir         = FCPATH . 'uploads/pdfs-meeting-summary/' . $organizationId . '/' . $userId . '/' . $uuid;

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
     * POST /api/meeting-summaries/{uuid}/duplicate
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
            return $this->respondError('Meeting summary not found', 404);
        }

        $db = \Config\Database::connect();
        $db->transStart();

        try {
            $newUuid     = \Ramsey\Uuid\Uuid::uuid4()->toString();
            $newTitle    = ($original['project_name'] ?? 'Meeting Summary') . ' - Copy';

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
                'meeting_date'         => $original['meeting_date'],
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

            $notes = $this->noteModel
                ->where('meeting_summary_report_id', $original['id'])
                ->orderBy('sort_order', 'ASC')
                ->findAll();

            foreach ($notes as $note) {
                $this->noteModel->insert([
                    'meeting_summary_report_id' => $newId,
                    'note_type'                 => $note['note_type'],
                    'description'               => $note['description'],
                    'treatment_text'            => $note['treatment_text'],
                    'sort_order'                => $note['sort_order'],
                ]);
            }

            $db->transComplete();

            return $this->respondSuccess([
                'id'   => $newId,
                'uuid' => $newUuid,
            ], 'Meeting summary duplicated successfully');
        } catch (\Exception $e) {
            $db->transRollback();
            log_message('error', 'Error duplicating meeting summary: ' . $e->getMessage());
            return $this->respondError('Failed to duplicate the meeting summary: ' . $e->getMessage(), 500);
        }
    }

    /**
     * שליחת אימייל אסינכרוני עם PDF
     */
    private function sendMeetingSummaryEmailAsync(string $email, string $firstName, string $filePath, string $fileName, array $report): void
    {
        try {
            $reportTitle = $report['project_name'] ?? 'Meeting Summary';
            $reportDate  = !empty($report['meeting_date'])
                ? date('d/m/Y', strtotime($report['meeting_date']))
                : date('d/m/Y');

            $sparkPath = FCPATH . '../spark';

            $data = [
                'email'       => $email,
                'userName'    => $firstName,
                'filePath'    => $filePath,
                'reportTitle' => $reportTitle,
                'reportDate'  => $reportDate,
                'baseUrl'     => base_url(),
                'template'    => 'emails/meeting_summary_ready',
                'subject'     => 'SimpleAI meeting summary - ' . $reportTitle,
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
            log_message('error', 'Failed to send meeting summary email: ' . $e->getMessage());
        }
    }
}
