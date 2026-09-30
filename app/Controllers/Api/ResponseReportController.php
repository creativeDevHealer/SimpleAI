<?php

namespace App\Controllers\Api;

use App\Models\ResponseReportModel;
use App\Models\ResponseClaimModel;
use App\Models\ResponseClaimImageModel;
use App\Models\ResponseClaimStandardModel;
use App\Models\SettingsModel;
use App\Models\ReportSettingsModel;
use App\Models\UsersModel;
use App\Models\OrganizationModel;
use App\Services\GptService;
use App\Services\PdfQuotaService;
use App\Traits\BrowsershotTrait;
use App\Libraries\Permissions;
use Ramsey\Uuid\Uuid;

class ResponseReportController extends BaseApiController
{
    use BrowsershotTrait;

    protected ResponseReportModel $reportModel;
    protected ResponseClaimModel $claimModel;
    protected ResponseClaimImageModel $claimImageModel;
    protected ResponseClaimStandardModel $claimStandardModel;
    protected SettingsModel $settingsModel;
    protected GptService $gptService;
    protected PdfQuotaService $pdfQuotaService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->reportModel = new ResponseReportModel();
        $this->claimModel = new ResponseClaimModel();
        $this->claimImageModel = new ResponseClaimImageModel();
        $this->claimStandardModel = new ResponseClaimStandardModel();
        $this->settingsModel = new SettingsModel();
        $this->gptService = new GptService();
        $this->pdfQuotaService = new PdfQuotaService();
    }

    /**
     * רשימת דוחות תגובה של המשתמש
     * GET /api/response-reports/list
     */
    public function list()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $viewAll = $this->userHasPermission($user, \App\Libraries\Permissions::VIEW_ALL_REPORTS);

        if ($viewAll) {
            $reports = $this->reportModel
                ->where('organization_id', $user->organization_id)
                ->where('deleted_at', null)
                ->orderBy('created_at', 'DESC')
                ->findAll();
            $this->attachCreatorNames($reports);
        } else {
            $reports = $this->reportModel->getByUser($user->user_id);
        }

        return $this->respondSuccess($reports);
    }

    /**
     * יצירת דוח תגובה חדש (עם או בלי PDF)
     * POST /api/response-reports
     */
    public function create()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::CREATE_REPORTS)) {
            return $this->respondForbidden('You do not have permission to create reports');
        }

        $title = trim($this->request->getPost('title') ?? '');
        $mode = $this->request->getPost('mode') ?? 'ai';

        log_message('debug', '[ResponseReport::create] title={0}, mode={1}, user_id={2}', [$title, $mode, $user->user_id ?? 'null']);

        if ($title === '') {
            return $this->respondError('Report title is required', 400);
        }

        if (!in_array($mode, ['ai', 'manual'])) {
            return $this->respondError('Invalid mode', 400);
        }

        // Accept client-provided UUID (offline-first) or generate server-side
        $clientUuid = trim($this->request->getPost('uuid') ?? '');
        if ($clientUuid !== '' && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $clientUuid)) {
            // Idempotent: if UUID already exists, return existing report
            $existing = $this->reportModel->getByUuid($clientUuid);
            if ($existing && (int)$existing['user_id'] === (int)$user->user_id) {
                return $this->respondSuccess([
                    'report_id' => $existing['id'],
                    'uuid'      => $existing['uuid'],
                    'pdf_path'  => $existing['original_pdf_path'],
                ], 'A response report already exists');
            }
            $uuid = $clientUuid;
        } else {
            $uuid = Uuid::uuid4()->toString();
        }

        // Upload PDF (optional at create time)
        $pdfPath = null;
        $file = $this->request->getFile('pdf_file');
        if (!$file || !$file->isValid()) {
            $file = $this->request->getFile('pdf');
        }

        if ($file && $file->isValid()) {
            if ($file->getMimeType() !== 'application/pdf') {
                return $this->respondError('Please upload a PDF file only (received: ' . $file->getMimeType() . ')', 400);
            }
            if ($file->getSize() > 64 * 1024 * 1024) {
                return $this->respondError('File size is limited to 50MB', 400);
            }

            $uploadDir = FCPATH . 'uploads/response-reports/' . $uuid;
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $file->move($uploadDir, 'original.pdf');
            $pdfPath = 'uploads/response-reports/' . $uuid . '/original.pdf';
            log_message('debug', '[ResponseReport::create] PDF saved to {0}', [$pdfPath]);
        }

        // Build report data with BaseInfo fields
        $reportData = [
            'uuid'             => $uuid,
            'user_id'          => $user->user_id,
            'organization_id'  => $user->organization_id ?? null,
            'title'            => $title,
            'mode'             => $mode,
            'status'           => 'draft',
        ];

        if ($pdfPath) {
            $reportData['original_pdf_path'] = $pdfPath;
        }

        // Collect BaseInfo fields from POST
        $baseInfoFields = [
            'file_name',
            'client_name',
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
            'client_signature',
        ];
        foreach ($baseInfoFields as $field) {
            $value = $this->request->getPost($field);
            if ($value !== null) {
                $reportData[$field] = $value;
            }
        }

        log_message('debug', '[ResponseReport::create] inserting report: {0}', [json_encode(array_diff_key($reportData, ['client_signature' => 1]))]);
        $reportId = $this->reportModel->insert($reportData);

        if (!$reportId) {
            $errors = $this->reportModel->errors();
            log_message('error', '[ResponseReport::create] DB errors: {0}', [json_encode($errors)]);
            return $this->respondError('Failed to create the response report - ' . json_encode($errors), 500);
        }

        log_message('debug', '[ResponseReport::create] success, report_id={0}, uuid={1}', [$reportId, $uuid]);
        return $this->respondSuccess([
            'report_id' => $reportId,
            'uuid'      => $uuid,
            'pdf_path'  => $pdfPath,
        ], 'Response report created successfully');
    }

    /**
     * קבלת דוח תגובה מלא עם כל הטענות
     * GET /api/response-reports/{uuid}
     */
    public function show($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $report = $this->reportModel->getByUuid($uuid);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('Response report not found', 404);
        }

        // Fetch claims with related data
        $claims = $this->claimModel->getByReport((int)$report['id']);

        foreach ($claims as &$claim) {
            $claim['images'] = $this->claimImageModel->getByClaim((int)$claim['id']);
            $claim['standards'] = $this->claimStandardModel->getByClaim((int)$claim['id']);
        }

        // Get page images if they exist
        $pagesDir = FCPATH . 'uploads/response-reports/' . $uuid . '/pages';
        $pageImages = [];
        if (is_dir($pagesDir)) {
            $files = glob($pagesDir . '/page-*.jpg');
            sort($files, SORT_NATURAL);
            foreach ($files as $file) {
                $pageImages[] = 'uploads/response-reports/' . $uuid . '/pages/' . basename($file);
            }
        }

        return $this->respondSuccess([
            'report'     => $report,
            'claims'     => $claims,
            'pageImages' => $pageImages,
        ]);
    }

    /**
     * עדכון מטא-דאטא של דוח תגובה
     * PUT /api/response-reports/{uuid}
     */
    public function update($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden('You do not have permission to edit reports');
        }

        $report = $this->reportModel->getByUuid($uuid);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('Response report not found', 404);
        }

        $data = $this->request->getJSON(true);
        $updateData = [];

        $allowedFields = [
            'title',
            'mode',
            'status',
            'numbering_enabled',
            'folder_uuid',
            'file_name',
            'client_name',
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
            'client_signature',
        ];
        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }

        if (!empty($updateData)) {
            $this->reportModel->update($report['id'], $updateData);
        }

        return $this->respondSuccess(null, 'Response report updated successfully');
    }

    /**
     * העלאת PDF לדוח תגובה קיים
     * POST /api/response-reports/{uuid}/upload-pdf
     */
    public function uploadPdf($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $report = $this->reportModel->getByUuid($uuid);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('Response report not found', 404);
        }

        $file = $this->request->getFile('pdf_file');
        if (!$file || !$file->isValid()) {
            $file = $this->request->getFile('pdf');
        }

        if (!$file || !$file->isValid()) {
            return $this->respondError('Please upload a PDF file', 400);
        }

        if ($file->getMimeType() !== 'application/pdf') {
            return $this->respondError('Please upload a PDF file only', 400);
        }

        if ($file->getSize() > 64 * 1024 * 1024) {
            return $this->respondError('File size is limited to 50MB', 400);
        }

        $uploadDir = FCPATH . 'uploads/response-reports/' . $uuid;
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $file->move($uploadDir, 'original.pdf');
        $pdfPath = 'uploads/response-reports/' . $uuid . '/original.pdf';

        $this->reportModel->update($report['id'], ['original_pdf_path' => $pdfPath]);

        return $this->respondSuccess([
            'pdf_path' => $pdfPath,
        ], 'PDF file uploaded successfully');
    }

    /**
     * מחיקת דוח תגובה (soft delete)
     * DELETE /api/response-reports/{uuid}
     */
    public function delete($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::DELETE_REPORTS)) {
            return $this->respondForbidden('You do not have permission to delete reports');
        }

        $report = $this->reportModel->getByUuid($uuid);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('Response report not found', 404);
        }

        $this->reportModel->delete($report['id']);

        return $this->respondSuccess(null, 'Response report deleted successfully');
    }

    /**
     * המרת PDF לתמונות עמודים
     * POST /api/response-reports/{uuid}/pdf-to-images
     */
    public function pdfToImages($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $report = $this->reportModel->getByUuid($uuid);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('Response report not found', 404);
        }

        $pdfFullPath = FCPATH . $report['original_pdf_path'];
        if (!file_exists($pdfFullPath)) {
            return $this->respondError('PDF file not found', 404);
        }

        // Check if pages already exist
        $pagesDir = FCPATH . 'uploads/response-reports/' . $uuid . '/pages';
        if (is_dir($pagesDir) && count(glob($pagesDir . '/page-*.jpg')) > 0) {
            $files = glob($pagesDir . '/page-*.jpg');
            sort($files, SORT_NATURAL);
            $pageImages = [];
            foreach ($files as $file) {
                $pageImages[] = 'uploads/response-reports/' . $uuid . '/pages/' . basename($file);
            }
            return $this->respondSuccess([
                'pageImages' => $pageImages,
                'totalPages' => count($pageImages),
            ], 'The pages already exist');
        }

        try {
            $pageImages = $this->convertPdfToImages($pdfFullPath, $uuid);

            return $this->respondSuccess([
                'pageImages' => $pageImages,
                'totalPages' => count($pageImages),
            ], 'The PDF was converted to images successfully');
        } catch (\Exception $e) {
            log_message('error', 'PDF to images error: ' . $e->getMessage());
            return $this->respondError('Failed to convert the PDF to images', 500);
        }
    }

    /**
     * חילוץ טענות באמצעות AI
     * POST /api/response-reports/{uuid}/extract-claims
     */
    public function extractClaims($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $report = $this->reportModel->getByUuid($uuid);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('Response report not found', 404);
        }

        $apiKey = $this->getSetting('api_key', '');
        if ($apiKey === '') {
            return $this->respondError('The AI settings are missing', 500);
        }

        try {
            // Convert PDF to images first (if not already done)
            $pdfFullPath = FCPATH . $report['original_pdf_path'];
            if (!file_exists($pdfFullPath)) {
                return $this->respondError('PDF file not found', 404);
            }

            $pagesDir = FCPATH . 'uploads/response-reports/' . $uuid . '/pages';
            $pageFiles = [];

            if (is_dir($pagesDir) && count(glob($pagesDir . '/page-*.jpg')) > 0) {
                $pageFiles = glob($pagesDir . '/page-*.jpg');
                sort($pageFiles, SORT_NATURAL);
            } else {
                $relativePaths = $this->convertPdfToImages($pdfFullPath, $uuid);
                foreach ($relativePaths as $relPath) {
                    $pageFiles[] = FCPATH . $relPath;
                }
            }

            if (empty($pageFiles)) {
                return $this->respondError('No pages were found in the PDF', 400);
            }

            // Extract claims via GPT Vision
            $claimsData = $this->gptService->extractClaimsFromPdf($pageFiles, $apiKey);

            // Delete existing claims (if re-extracting)
            $existingClaims = $this->claimModel
                ->where('response_report_id', $report['id'])
                ->findAll();
            foreach ($existingClaims as $existing) {
                $this->claimModel->delete($existing['id'], true); // Force delete
            }

            // Save new claims
            $savedClaims = [];
            foreach ($claimsData as $index => $claimData) {
                $claimUuid = Uuid::uuid4()->toString();
                $this->claimModel->insert([
                    'uuid'                 => $claimUuid,
                    'response_report_id'   => $report['id'],
                    'response_report_uuid' => $uuid,
                    'type'                 => 'text',
                    'content_text'         => $claimData['text'] ?? '',
                    'display_order'        => $index + 1,
                    'status'               => 'pending',
                ]);

                $savedClaims[] = [
                    'uuid'          => $claimUuid,
                    'type'          => 'text',
                    'content_text'  => $claimData['text'] ?? '',
                    'display_order' => $index + 1,
                    'status'        => 'pending',
                ];
            }

            // Update claim count and extraction timestamp (status remains unchanged)
            $extractedAt = date('Y-m-d H:i:s');
            $this->reportModel->update($report['id'], [
                'claims_count'    => count($savedClaims),
                'ai_extracted_at' => $extractedAt,
            ]);

            return $this->respondSuccess([
                'claims'         => $savedClaims,
                'totalClaims'    => count($savedClaims),
                'ai_extracted_at' => $extractedAt,
            ], 'The claims were extracted successfully');
        } catch (\Exception $e) {
            log_message('error', 'AI claim extraction error: ' . $e->getCode() . ' - ' . $e->getMessage());
            log_message('error', 'Stack trace: ' . $e->getTraceAsString());

            $errorMsg = 'Failed to extract the claims from the PDF';
            if (strpos($e->getMessage(), 'HTTP 400') !== false || strpos($e->getMessage(), 'HTTP 401') !== false) {
                $errorMsg = 'Authentication with OpenAI failed - please check the API key';
            } elseif (strpos($e->getMessage(), 'timeout') !== false) {
                $errorMsg = 'The request took too long - please try a smaller file';
            }

            return $this->respondError($errorMsg, 500);
        }
    }

    /**
     * הוספת טענה בודדת (מצב ידני)
     * POST /api/response-reports/{uuid}/claims
     */
    public function addClaim($reportUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $report = $this->reportModel->getByUuid($reportUuid);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('Response report not found', 404);
        }

        $type = $this->request->getPost('type') ?? 'text';
        $contentText = trim($this->request->getPost('content_text') ?? '');

        if (!in_array($type, ['text', 'image'])) {
            return $this->respondError('Invalid claim type', 400);
        }

        $claimUuid = Uuid::uuid4()->toString();
        $contentImagePath = null;

        // Handle cropped image upload
        if ($type === 'image') {
            $file = $this->request->getFile('content_image');
            if ($file && $file->isValid()) {
                $uploadDir = FCPATH . 'uploads/response-reports/' . $reportUuid . '/claims';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $fileName = $claimUuid . '_crop_' . time() . '.jpg';
                $file->move($uploadDir, $fileName);
                $contentImagePath = 'uploads/response-reports/' . $reportUuid . '/claims/' . $fileName;
            } else {
                // Check for base64 image
                $base64 = $this->request->getPost('content_image_base64');
                if ($base64) {
                    $contentImagePath = $this->saveBase64Image($base64, $reportUuid, $claimUuid, 'crop');
                }
            }

            if (!$contentImagePath) {
                return $this->respondError('An image must be uploaded for an image-type claim', 400);
            }
        } else {
            if ($contentText === '') {
                return $this->respondError('The claim text is missing', 400);
            }
        }

        // Get next display order
        $maxOrder = $this->claimModel
            ->where('response_report_id', $report['id'])
            ->selectMax('display_order')
            ->first();
        $nextOrder = ($maxOrder['display_order'] ?? 0) + 1;

        $this->claimModel->insert([
            'uuid'                 => $claimUuid,
            'response_report_id'   => $report['id'],
            'response_report_uuid' => $reportUuid,
            'type'                 => $type,
            'content_text'         => $type === 'text' ? $contentText : null,
            'content_image_path'   => $contentImagePath,
            'display_order'        => $nextOrder,
            'status'               => 'pending',
        ]);

        // Update claims count
        $count = $this->claimModel
            ->where('response_report_id', $report['id'])
            ->countAllResults();
        $this->reportModel->update($report['id'], ['claims_count' => $count]);

        return $this->respondSuccess([
            'uuid'               => $claimUuid,
            'type'               => $type,
            'content_text'       => $type === 'text' ? $contentText : null,
            'content_image_path' => $contentImagePath,
            'display_order'      => $nextOrder,
            'status'             => 'pending',
        ], 'Claim added successfully');
    }

    /**
     * עדכון טענה (תגובה, תקנים, עלויות)
     * PUT /api/response-reports/claims/{claimUuid}
     */
    public function updateClaim($claimUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $claim = $this->claimModel->getByUuid($claimUuid);
        if (!$claim) {
            return $this->respondError('Claim not found', 404);
        }

        // Verify ownership
        $report = $this->reportModel->find($claim['response_report_id']);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('You do not have permission to perform this action', 403);
        }

        $data = $this->request->getJSON(true);
        $updateData = [];

        $allowedFields = [
            'content_text',
            'response_text',
            'location',
            'custom_standard',
            'status',
            'has_cost',
            'price_per_unit',
            'quantity',
            'unit'
        ];
        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }

        if (!empty($updateData)) {
            $this->claimModel->update($claim['id'], $updateData);
        }

        // Handle image captions
        if (isset($data['image_captions']) && is_array($data['image_captions'])) {
            foreach ($data['image_captions'] as $imgData) {
                if (!empty($imgData['uuid'])) {
                    $img = $this->claimImageModel->getByUuid($imgData['uuid']);
                    if ($img && (int)$img['claim_id'] === (int)$claim['id']) {
                        $this->claimImageModel->update($img['id'], [
                            'caption' => $imgData['caption'] ?? '',
                        ]);
                    }
                }
            }
        }

        // Handle standards
        if (isset($data['standards']) && is_array($data['standards'])) {
            // Soft-delete removed standards
            $existingStandards = $this->claimStandardModel->getByClaim((int)$claim['id']);
            $newUuids = array_column($data['standards'], 'uuid');

            foreach ($existingStandards as $existing) {
                if (!in_array($existing['uuid'], $newUuids)) {
                    $this->claimStandardModel->delete($existing['id']);
                }
            }

            // Add new standards
            $existingUuids = array_column($existingStandards, 'uuid');
            foreach ($data['standards'] as $standard) {
                if (!in_array($standard['uuid'], $existingUuids)) {
                    $standardImage = $standard['standard_image'] ?? null;

                    // If standard_image is a base64 data URI, save it as a file
                    if ($standardImage && str_starts_with($standardImage, 'data:')) {
                        $standardImage = $this->saveClaimStandardImage(
                            $standardImage,
                            $report['uuid'],
                            $claimUuid,
                            $standard['uuid']
                        );
                    }

                    $this->claimStandardModel->insert([
                        'uuid'           => $standard['uuid'],
                        'claim_id'       => $claim['id'],
                        'claim_uuid'     => $claimUuid,
                        'standard_uuid'  => $standard['standard_uuid'] ?? '',
                        'standard_image' => $standardImage,
                    ]);
                }
            }
        }

        // Return updated claim
        $updatedClaim = $this->claimModel->getFullClaim((int)$claim['id']);

        return $this->respondSuccess($updatedClaim, 'Claim updated successfully');
    }

    /**
     * מחיקת טענה (soft delete)
     * DELETE /api/response-reports/claims/{claimUuid}
     */
    public function deleteClaim($claimUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $claim = $this->claimModel->getByUuid($claimUuid);
        if (!$claim) {
            return $this->respondError('Claim not found', 404);
        }

        $report = $this->reportModel->find($claim['response_report_id']);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('You do not have permission to perform this action', 403);
        }

        $this->claimModel->delete($claim['id']);

        // Update claims count
        $count = $this->claimModel
            ->where('response_report_id', $report['id'])
            ->countAllResults();
        $this->reportModel->update($report['id'], ['claims_count' => $count]);

        return $this->respondSuccess(null, 'Claim deleted successfully');
    }

    /**
     * סידור מחדש של טענות (drag & drop)
     * POST /api/response-reports/{uuid}/reorder
     */
    public function reorderClaims($reportUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $report = $this->reportModel->getByUuid($reportUuid);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('Response report not found', 404);
        }

        $data = $this->request->getJSON(true);
        $orderedUuids = $data['claim_uuids'] ?? [];

        if (empty($orderedUuids) || !is_array($orderedUuids)) {
            return $this->respondError('The claim order list is missing', 400);
        }

        foreach ($orderedUuids as $index => $claimUuid) {
            $claim = $this->claimModel->getByUuid($claimUuid);
            if ($claim && (int)$claim['response_report_id'] === (int)$report['id']) {
                $this->claimModel->update($claim['id'], [
                    'display_order' => $index + 1,
                ]);
            }
        }

        return $this->respondSuccess(null, 'Claim order updated successfully');
    }

    /**
     * מחיקת תמונת טענה
     * DELETE /api/response-reports/claims/images/{imageUuid}
     */
    public function deleteClaimImage($imageUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $image = $this->claimImageModel->where('uuid', $imageUuid)->first();
        if (!$image) {
            return $this->respondError('Image not found', 404);
        }

        $claim = $this->claimModel->find($image['claim_id']);
        $report = $claim ? $this->reportModel->find($claim['response_report_id']) : null;
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('You do not have permission to perform this action', 403);
        }

        // Soft delete via model (sets deleted_at)
        $this->claimImageModel->delete($image['id']);

        return $this->respondSuccess(null, 'Image deleted successfully');
    }

    /**
     * עדכון תמונה ערוכה של טענה
     * PUT /api/response-reports/claims/images/{imageUuid}
     */
    public function updateClaimImage($imageUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $image = $this->claimImageModel->where('uuid', $imageUuid)->first();
        if (!$image) {
            return $this->respondError('Image not found', 404);
        }

        $claim = $this->claimModel->find($image['claim_id']);
        $report = $claim ? $this->reportModel->find($claim['response_report_id']) : null;
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('You do not have permission to perform this action', 403);
        }

        $file = $this->request->getFile('image');
        if (!$file || !$file->isValid()) {
            return $this->respondError('Invalid image', 400);
        }

        $validTypes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($file->getMimeType(), $validTypes)) {
            return $this->respondError('Unsupported file type. Supported types: JPG, PNG, WEBP', 400);
        }

        $uploadDir = FCPATH . 'uploads/response-reports/' . $report['uuid'] . '/claims/' . $image['claim_uuid'];
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // שמירת נתיב המקורי (אם לא נשמר עדיין)
        $originalPath = $image['original_path'] ?: $image['image_path'];

        // שמירת הגרסה הערוכה בקובץ חדש (שמירת אותו UUID)
        $fileName = $imageUuid . '_edited_' . time() . '.jpg';
        $file->move($uploadDir, $fileName);
        $editedPath = 'uploads/response-reports/' . $report['uuid'] . '/claims/' . $image['claim_uuid'] . '/' . $fileName;

        // מחיקת קובץ העריכה הישן (אם קיים)
        if ($image['is_edited'] && $image['image_path'] && $image['image_path'] !== $originalPath) {
            $oldFile = FCPATH . $image['image_path'];
            if (file_exists($oldFile)) @unlink($oldFile);
        }

        $updateImageData = [
            'image_path'    => $editedPath,
            'original_path' => $originalPath,
            'is_edited'     => 1,
        ];
        $captionPost = $this->request->getPost('caption');
        if ($captionPost !== null) {
            $updateImageData['caption'] = $captionPost;
        }
        $this->claimImageModel->update($image['id'], $updateImageData);

        return $this->respondSuccess([
            'uuid'          => $imageUuid,
            'image_path'    => $editedPath,
            'original_path' => $originalPath,
            'is_edited'     => 1,
        ], 'Image updated successfully');
    }

    /**
     * העלאת תמונת תגובה לטענה
     * POST /api/response-reports/claims/{claimUuid}/upload-image
     */
    public function uploadClaimImage($claimUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $claim = $this->claimModel->getByUuid($claimUuid);
        if (!$claim) {
            return $this->respondError('Claim not found', 404);
        }

        $report = $this->reportModel->find($claim['response_report_id']);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('You do not have permission to perform this action', 403);
        }

        $file = $this->request->getFile('image');
        if (!$file || !$file->isValid()) {
            return $this->respondError('Invalid image', 400);
        }

        $validTypes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($file->getMimeType(), $validTypes)) {
            return $this->respondError('Unsupported file type. Supported types: JPG, PNG, WEBP', 400);
        }

        $imageUuid = Uuid::uuid4()->toString();
        $uploadDir = FCPATH . 'uploads/response-reports/' . $report['uuid'] . '/claims/' . $claimUuid;
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $fileName = $imageUuid . '_' . time() . '.jpg';
        $file->move($uploadDir, $fileName);
        $imagePath = 'uploads/response-reports/' . $report['uuid'] . '/claims/' . $claimUuid . '/' . $fileName;

        $this->claimImageModel->insert([
            'uuid'       => $imageUuid,
            'claim_id'   => $claim['id'],
            'claim_uuid' => $claimUuid,
            'image_path' => $imagePath,
            'caption'    => $this->request->getPost('caption') ?? '',
        ]);

        return $this->respondSuccess([
            'uuid'       => $imageUuid,
            'image_path' => $imagePath,
        ], 'Image uploaded successfully');
    }

    // ====================================
    // Private Helpers
    // ====================================

    /**
     * שמירת תמונת תקן (base64) כקובץ פיזי
     * מחזיר נתיב יחסי לשמירה ב-DB
     */
    private function saveClaimStandardImage(string $base64Data, string $reportUuid, string $claimUuid, string $standardUuid): string
    {
        $uploadDir = FCPATH . 'uploads/response-reports/' . $reportUuid . '/claims/' . $claimUuid . '/standards';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $rawBase64 = preg_replace('#^data:[a-z]+/[a-z0-9.+-]+;base64,#i', '', $base64Data);
        $imageData = base64_decode($rawBase64, true);
        if ($imageData === false) {
            throw new \RuntimeException('Failed to decode base64 standard image');
        }

        $fileName = $standardUuid . '_' . time() . '.jpg';
        file_put_contents($uploadDir . '/' . $fileName, $imageData);

        return 'uploads/response-reports/' . $reportUuid . '/claims/' . $claimUuid . '/standards/' . $fileName;
    }

    /**
     * המרת PDF לתמונות JPEG באמצעות Imagick
     * כל עמוד נקרא בנפרד כדי למנוע מיזוג בין עמודים
     */
    private function convertPdfToImages(string $pdfPath, string $reportUuid): array
    {
        if (!extension_loaded('imagick')) {
            throw new \RuntimeException('Imagick extension is not installed');
        }

        $pagesDir = FCPATH . 'uploads/response-reports/' . $reportUuid . '/pages';
        if (!is_dir($pagesDir)) {
            mkdir($pagesDir, 0755, true);
        }

        // Read full PDF once only to get page count
        $counter = new \Imagick();
        $counter->readImage($pdfPath);
        $pageCount = $counter->getNumberImages();
        $counter->clear();
        $counter->destroy();

        $pageImages = [];

        // Read each page individually to avoid merging all pages together
        for ($i = 0; $i < $pageCount; $i++) {
            $page = new \Imagick();
            $page->setResolution(150, 150);
            $page->readImage($pdfPath . '[' . $i . ']');
            $page->setImageFormat('jpeg');
            $page->setImageCompressionQuality(85);
            $page->setImageBackgroundColor('white');
            $page->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);

            $flattened = $page->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
            $page->clear();
            $page->destroy();

            $pageNum = $i + 1;
            $fileName = "page-{$pageNum}.jpg";
            $filePath = $pagesDir . '/' . $fileName;

            $flattened->writeImage($filePath);
            $flattened->clear();
            $flattened->destroy();

            $pageImages[] = 'uploads/response-reports/' . $reportUuid . '/pages/' . $fileName;
        }

        return $pageImages;
    }

    /**
     * שמירת תמונת base64 לדיסק
     */
    private function saveBase64Image(string $base64, string $reportUuid, string $claimUuid, string $prefix = 'img'): ?string
    {
        // Remove data URL prefix if present
        if (str_contains($base64, ',')) {
            $base64 = explode(',', $base64, 2)[1];
        }

        $decoded = base64_decode($base64, true);
        if ($decoded === false) {
            return null;
        }

        $uploadDir = FCPATH . 'uploads/response-reports/' . $reportUuid . '/claims';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $fileName = $prefix . '_' . $claimUuid . '_' . time() . '.jpg';
        $filePath = $uploadDir . '/' . $fileName;

        file_put_contents($filePath, $decoded);

        return 'uploads/response-reports/' . $reportUuid . '/claims/' . $fileName;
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
     * שליחת מייל בבקגראונד לדוח תגובה (אסינכרונית) באמצעות CodeIgniter Command
     *
     * @param string $email    - כתובת מייל של המשתמש
     * @param string $userName - שם המשתמש
     * @param string $filePath - נתיב מלא לקובץ PDF
     * @param string $fileName - שם הקובץ
     * @param array  $report   - פרטי דוח התגובה
     * @return void
     */
    protected function sendResponseReportEmailAsync(string $email, string $userName, string $filePath, string $fileName, array $report): void
    {
        try {
            $reportTitle = $report['title'] ?? 'New Response Report';
            $reportDate  = !empty($report['visit_date'])
                ? date('d/m/Y', strtotime($report['visit_date']))
                : date('d/m/Y');

            $sparkPath = FCPATH . '../spark';

            // JSON עם כל הנתונים — כולל template ו-subject ייעודיים לדוח תגובה
            $data = [
                'email'       => $email,
                'userName'    => $userName,
                'filePath'    => $filePath,
                'reportTitle' => $reportTitle,
                'reportDate'  => $reportDate,
                'baseUrl'     => base_url(),
                'template'    => 'emails/response_report_ready',
                'subject'     => 'SimpleAI response report - ' . $reportTitle,
            ];
            $encodedData = base64_encode(json_encode($data));

            $command = sprintf(
                'php %s email:send-report %s',
                escapeshellarg($sparkPath),
                escapeshellarg($encodedData)
            );

            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                $fullCommand = 'start /B ' . $command . ' > NUL 2>&1';
                pclose(popen($fullCommand, 'r'));
            } else {
                $fullCommand = $command . ' > /dev/null 2>&1 &';
                exec($fullCommand);
            }

            log_message('info', 'Response report email command queued for: ' . $email . ' (Title: ' . $reportTitle . ')');
        } catch (\Exception $e) {
            log_message('error', 'Failed to queue response report email command: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // הפקת PDF לדוח תגובה
    // =========================================================================

    /**
     * יצירת PDF לדוח תגובה ושמירה בשרת
     * POST /api/response-reports/{uuid}/generate-pdf
     */
    public function generatePdf($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        // שליפת הדוח
        $report = $this->reportModel->getByUuid($uuid);
        if (!$report || (int)$report['user_id'] !== (int)$user->user_id) {
            return $this->respondError('Response report not found', 404);
        }

        // טענות עם תמונות
        $claims = $this->claimModel->getByReport((int)$report['id']);
        foreach ($claims as &$claim) {
            $claim['images']    = $this->claimImageModel->getByClaim((int)$claim['id']);
            $claim['standards'] = $this->claimStandardModel->getByClaim((int)$claim['id']);
            $claim['content_image_base64'] = $this->imageToBase64($claim['content_image_path'] ?? null);
            foreach ($claim['images'] as &$img) {
                $img['image_base64'] = $this->imageToBase64($img['image_path'] ?? null);
            }
        }

        // משתמש וארגון
        $usersModel       = new UsersModel();
        $userData         = $usersModel->find($user->user_id);
        $organization     = null;
        $organizationId   = $userData['organization_id'] ?? null;
        if ($organizationId) {
            $orgModel     = new OrganizationModel();
            $organization = $orgModel->find($organizationId);
        }

        // בדיקת מכסת PDF
        if ($organizationId) {
            $quotaCheck = $this->pdfQuotaService->canOrganizationGeneratePdf($organizationId, $user->user_id);
            if (!$quotaCheck['allowed']) {
                $errorCode    = 'quota_exceeded';
                $errorMessage = 'Monthly PDF generation quota exceeded';

                if (
                    strpos($quotaCheck['reason'], 'no active subscription') !== false ||
                    strpos($quotaCheck['reason'], 'No active subscription') !== false
                ) {
                    $errorCode    = 'no_active_subscription';
                    $errorMessage = 'No active subscription. A subscription is required to generate PDF reports';
                } elseif (strpos($quotaCheck['reason'], 'exceeded') !== false) {
                    $used  = $quotaCheck['used'] ?? 0;
                    $limit = $quotaCheck['limit'] ?? 0;
                    $errorMessage = "You have used up your monthly document quota. You have used {$used} of {$limit} reports";
                }

                return $this->response->setJSON([
                    'status'     => false,
                    'message'    => $errorMessage,
                    'error_code' => $errorCode,
                    'data'       => [
                        'used'         => $quotaCheck['used'] ?? 0,
                        'limit'        => $quotaCheck['limit'] ?? 0,
                        'remaining'    => $quotaCheck['remaining'] ?? 0,
                        'is_unlimited' => $quotaCheck['is_unlimited'] ?? false,
                    ],
                ]);
            }
        }

        // לוגו ארגון לפני רינדור (base64 לטמפלייט)
        $organizationLogoBase64 = null;
        if (!empty($organization['logo'])) {
            $logoPath = $organization['logo'];
            if (!str_starts_with($logoPath, 'uploads/') && !str_starts_with($logoPath, 'http')) {
                $logoPath = 'uploads/' . $logoPath;
            }
            $organizationLogoBase64 = $this->imageToBase64($logoPath);
        }

        // טעינת הגדרות דוח (לאחוזי מע"מ, פיקוח, בצ"מ)
        $reportSettingsModel = new ReportSettingsModel();
        $reportSettings = $reportSettingsModel->getByOrganization((int)$organizationId) ?? [
            'vat_percent' => 18,
            'supervision_percent' => 10,
            'batzam_percent' => 0,
            'show_handled_issues' => true,
        ];
        $html = view('pdf/response_report_template', [
            'report'                 => $report,
            'claims'                 => $claims,
            'user'                   => $userData,
            'organization'           => $organization,
            'organizationLogoBase64' => $organizationLogoBase64,
            'reportSettings'         => $reportSettings,
            'generatedAt'            => date('d/m/Y H:i'),
            'baseUrl'                => base_url(),
        ]);

        // יצירת ה-PDF
        $reportData  = ['report' => $report, 'user' => $userData, 'organization' => $organization];
        $pdfContent  = $this->generatePdfFromHtml($html, $reportData);

        if (!$pdfContent) {
            return $this->respondError('Failed to generate the PDF', 500);
        }

        // שמירה לדיסק
        $orgDir      = $organizationId ?? 'default';
        $userId      = $user->user_id;
        $relativePath = 'uploads/pdfs-response/' . $orgDir . '/' . $userId . '/' . $uuid;
        $fullDir      = FCPATH . $relativePath;

        if (!is_dir($fullDir)) {
            mkdir($fullDir, 0755, true);
        }

        $baseFileName = !empty($report['file_name'])
            ? preg_replace('/[^a-zA-Z0-9\x{0590}-\x{05FF}_\-]/u', '_', $report['file_name'])
            : 'response_report_' . date('Y-m-d_H-i');
        $fileName     = $baseFileName . '.pdf';
        $filePath     = $fullDir . '/' . $fileName;
        file_put_contents($filePath, $pdfContent);

        // שליחת מייל בבקגראונד (לא חוסם את התשובה)
        if ($reportSettingsModel->isReportEmailEnabled($reportSettings)) {
            $this->sendResponseReportEmailAsync($userData['email'], $userData['first_name'] ?? '', $filePath, $fileName, $report);
        }

        $fileUrl = base_url($relativePath . '/' . $fileName);

        // עדכון סטטוס דוח ל-completed
        $this->reportModel->update($report['id'], ['status' => 'completed']);

        // רישום מכסה
        if ($organizationId && is_numeric($organizationId)) {
            $this->pdfQuotaService->recordPdfGeneration(
                (int)$organizationId,
                (int)$userId,
                null,
                $uuid,
                '/' . $relativePath . '/' . $fileName,
                strlen($pdfContent)
            );
        }

        // נתוני מכסה עדכניים
        $pdfUsageData = [];
        if ($organizationId && is_numeric($organizationId)) {
            $usage = $this->pdfQuotaService->getOrganizationPdfUsage((int)$organizationId);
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
            'file_url'  => $fileUrl,
            'file_name' => $fileName,
            'file_size' => strlen($pdfContent),
            'pdf_usage' => $pdfUsageData,
        ], 'PDF generated successfully');
    }

    /**
     * תצוגה מקדימה של דוח תגובה בדפדפן (GET)
     * נתיב: /response-reports/preview/{uuid}
     * 
     * @param string $uuid - UUID של דוח התגובה
     * @return string HTML
     */
    public function preview($uuid)
    {
        // אימות JWT (תומך גם ב-?token= לניווט דפדפן)
        $authHeader = $this->request->getHeaderLine('Authorization')
            ?: $this->request->getServer('HTTP_AUTHORIZATION');
        $queryToken = $this->request->getVar('token');
        $tokenStr   = null;

        if ($authHeader && str_starts_with($authHeader, 'Bearer ')) {
            $tokenStr = trim(str_replace('Bearer ', '', $authHeader));
        } elseif ($queryToken) {
            $tokenStr = $queryToken;
        }

        $userData = null;
        if ($tokenStr) {
            try {
                $userData = $this->tokenService->decodeToken($tokenStr);
            } catch (\Exception $e) {
                $userData = null;
            }
        }

        if (!$userData) {
            return $this->response->setStatusCode(401)->setBody('Unauthorized');
        }

        // שליפת הדוח
        $report = $this->reportModel->getByUuid($uuid);
        if (!$report) {
            return $this->response->setStatusCode(404)->setBody('Response report not found');
        }

        // בדיקת בעלות
        $isAdmin = isset($userData->role) && $userData->role === 'admin';
        $userId  = $userData->user_id ?? null;
        if (!$isAdmin && (int)$report['user_id'] !== (int)$userId) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        // טענות עם תמונות
        $claims = $this->claimModel->getByReport((int)$report['id']);
        foreach ($claims as &$claim) {
            $claim['images']    = $this->claimImageModel->getByClaim((int)$claim['id']);
            $claim['standards'] = $this->claimStandardModel->getByClaim((int)$claim['id']);
            $claim['content_image_base64'] = $this->imageToBase64($claim['content_image_path'] ?? null);
            foreach ($claim['images'] as &$img) {
                $img['image_base64'] = $this->imageToBase64($img['image_path'] ?? null);
            }
        }

        // משתמש וארגון
        $usersModel       = new UsersModel();
        $userData         = $usersModel->find($report['user_id']);
        $organization     = null;
        $organizationId   = $userData['organization_id'] ?? null;
        if ($organizationId) {
            $orgModel     = new OrganizationModel();
            $organization = $orgModel->find($organizationId);
        }

        // לוגו ארגון
        $organizationLogoBase64 = null;
        if (!empty($organization['logo'])) {
            $logoPath = $organization['logo'];
            if (!str_starts_with($logoPath, 'uploads/') && !str_starts_with($logoPath, 'http')) {
                $logoPath = 'uploads/' . $logoPath;
            }
            $organizationLogoBase64 = $this->imageToBase64($logoPath);
        }

        // מניעת cache בדפדפן / WebView — תמיד להציג נתונים עדכניים
        $this->response->setHeader('Cache-Control', 'no-cache, no-store, must-revalidate');
        $this->response->setHeader('Pragma', 'no-cache');
        $this->response->setHeader('Expires', '0');

        // טעינת הגדרות דוח (לאחוזי מע"מ, פיקוח, בצ"מ)
        $reportSettingsModel = new ReportSettingsModel();
        $reportSettingsPreview = $reportSettingsModel->getByOrganization((int)($organizationId ?? 0)) ?? [
            'vat_percent' => 18,
            'supervision_percent' => 10,
            'batzam_percent' => 0,
            'show_handled_issues' => true,
        ];

        // הצגת ה-View
        return view('pdf/response_report_template', [
            'report'                 => $report,
            'claims'                 => $claims,
            'user'                   => $userData,
            'organization'           => $organization,
            'organizationLogoBase64' => $organizationLogoBase64,
            'reportSettings'         => $reportSettingsPreview,
            'generatedAt'            => date('d/m/Y H:i'),
            'baseUrl'                => base_url(),
        ]);
    }

    /**
     * תצוגת PDF שנשמר בשרת (GET)
     * נתיב: /response-reports/view/{uuid}
     * 
     * @param string $uuid - UUID של דוח התגובה
     * @return Response PDF file (inline)
     */
    public function view($uuid)
    {
        // שליפת הדוח
        $report = $this->reportModel->getByUuid($uuid);
        if (!$report) {
            return $this->response->setStatusCode(404)->setBody('Response report not found');
        }

        // משתמש וארגון
        $usersModel       = new UsersModel();
        $userData         = $usersModel->find($report['user_id']);
        $organizationId   = $userData['organization_id'] ?? 'default';
        $userId           = $report['user_id'];

        // נתיב לתיקייה
        $relativePath = 'uploads/pdfs-response/' . $organizationId . '/' . $userId . '/' . $uuid;
        $fullDir = FCPATH . $relativePath;

        // בדיקה אם התיקייה קיימת
        if (!is_dir($fullDir)) {
            return $this->response->setStatusCode(404)->setBody('PDF not found - the report has not been generated yet');
        }

        // מציאת הקובץ האחרון בתיקייה (כל קבצי PDF)
        $files = glob($fullDir . '/*.pdf');
        if (empty($files)) {
            return $this->response->setStatusCode(404)->setBody('PDF not found - the report has not been generated yet');
        }

        // מיון לפי תאריך שינוי (האחרון)
        usort($files, function ($a, $b) {
            return filemtime($b) - filemtime($a);
        });

        $latestFile = $files[0];
        $pdfContent = file_get_contents($latestFile);

        // שם הקובץ לתצוגה
        $fileName = 'response_report_' . date('Y-m-d') . '.pdf';

        // החזרת ה-PDF לתצוגה inline
        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $fileName . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('Expires', '0')
            ->setBody($pdfContent);
    }
}
