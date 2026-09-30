<?php

namespace App\Controllers\Api;

use App\Models\ReportSettingsModel;

/**
 * Report Settings Controller
 * 
 * API לניהול הגדרות דוח קבועות לארגון
 */
class ReportSettingsController extends BaseApiController
{
    protected ReportSettingsModel $settingsModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->settingsModel = new ReportSettingsModel();
    }

    /**
     * Get report settings for current user's organization
     * 
     * GET /api/report-settings
     */
    public function index()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        if (!$this->userHasPermission($user, \App\Libraries\Permissions::CONTROL_HEADER)) {
            return $this->respondForbidden();
        }

        if (empty($user->organization_id)) {
            return $this->respondError('The user is not assigned to an organization', 400);
        }

        $settings = $this->settingsModel->getByOrganization($user->organization_id);

        // Return default values if no settings exist
        if (!$settings) {
            $settings = [
                'inspector_uuid' => null,
                'show_inspector_details' => false,
                'education' => '',
                'experience' => '',
                'professional_tools' => '',
                'inspection_principles' => '',
                'additional_notes' => '',
                'signature' => '',
                'vat_percent' => 18,
                'supervision_percent' => 10,
                'batzam_percent' => 0,
                'hide_toc' => false,
                'show_handled_issues' => true,
                'hide_summary_boxes' => false,
                'send_report_email' => true,
                'attach_quote_drawing' => true,
            ];
        }

        return $this->respondSuccess($settings);
    }

    /**
     * Save report settings for current user's organization
     * 
     * POST /api/report-settings
     */
    public function save()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        if (!$this->userHasPermission($user, \App\Libraries\Permissions::CONTROL_HEADER)) {
            return $this->respondForbidden();
        }

        if (empty($user->organization_id)) {
            return $this->respondError('The user is not assigned to an organization', 400);
        }

        $json = $this->request->getJSON(true);

        // Validate and sanitize input
        $data = [
            'inspector_uuid' => $json['inspector_uuid'] ?? null,
            'show_inspector_details' => isset($json['show_inspector_details']) ? (bool)$json['show_inspector_details'] : false,
            'education' => $json['education'] ?? '',
            'experience' => $json['experience'] ?? '',
            'professional_tools' => $json['professional_tools'] ?? '',
            'inspection_principles' => $json['inspection_principles'] ?? '',
            'additional_notes' => $json['additional_notes'] ?? '',
            'signature' => $json['signature'] ?? '',
            'vat_percent' => isset($json['vat_percent']) ? floatval($json['vat_percent']) : 18,
            'supervision_percent' => isset($json['supervision_percent']) ? floatval($json['supervision_percent']) : 10,
            'batzam_percent' => isset($json['batzam_percent']) ? floatval($json['batzam_percent']) : 0,
            'hide_toc' => isset($json['hide_toc']) ? (bool)$json['hide_toc'] : false,
            'show_handled_issues' => isset($json['show_handled_issues']) ? (bool)$json['show_handled_issues'] : false,
        ];

        if (array_key_exists('hide_summary_boxes', $json)) {
            $data['hide_summary_boxes'] = (bool)$json['hide_summary_boxes'];
        }

        if (array_key_exists('send_report_email', $json)) {
            $data['send_report_email'] = (bool)$json['send_report_email'];
        }

        // Whether the quote drawing is attached to the quote PDF as an appendix.
        if (array_key_exists('attach_quote_drawing', $json)) {
            $data['attach_quote_drawing'] = (bool)$json['attach_quote_drawing'];
        }

        // Validate percentages
        if ($data['vat_percent'] < 0 || $data['vat_percent'] > 100) {
            return $this->respondError('The VAT percentage must be between 0 and 100', 400);
        }

        if ($data['supervision_percent'] < 0 || $data['supervision_percent'] > 100) {
            return $this->respondError('The supervision percentage must be between 0 and 100', 400);
        }

        if ($data['batzam_percent'] < 0 || $data['batzam_percent'] > 100) {
            return $this->respondError('The Batzam percentage must be between 0 and 100', 400);
        }

        $result = $this->settingsModel->saveForOrganization($user->organization_id, $data);

        if ($result) {
            return $this->respondSuccess($data, 'Settings saved successfully');
        } else {
            return $this->respondError('Failed to save the settings', 500);
        }
    }

    /**
     * Upload signature image
     * 
     * POST /api/report-settings/upload-signature
     */
    public function uploadSignature()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        if (empty($user->organization_id)) {
            return $this->respondError('The user is not assigned to an organization', 400);
        }

        $file = $this->request->getFile('signature');

        if (!$file || !$file->isValid()) {
            return $this->respondError('No file was selected or the file is invalid', 400);
        }

        // Validate file type
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file->getMimeType(), $allowedTypes)) {
            return $this->respondError('Unsupported file type. Please upload an image (JPEG, PNG, GIF, WEBP)', 400);
        }

        // Validate file size (max 5MB)
        if ($file->getSize() > 5 * 1024 * 1024) {
            return $this->respondError('The file size must not exceed 5MB', 400);
        }

        // Create upload directory if it doesn't exist
        $uploadPath = FCPATH . 'uploads/signatures/';
        if (!is_dir($uploadPath)) {
            mkdir($uploadPath, 0755, true);
        }

        // Generate unique filename
        $fileName = 'sig_' . $user->organization_id . '_' . time() . '.' . $file->getExtension();

        // Move file
        if ($file->move($uploadPath, $fileName)) {
            $signatureUrl = '/uploads/signatures/' . $fileName;

            return $this->respondSuccess([
                'signature_url' => $signatureUrl
            ], 'Signature uploaded successfully');
        } else {
            return $this->respondError('Failed to upload the file', 500);
        }
    }
}
