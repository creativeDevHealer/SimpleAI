<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Models\OrganizationModel;
use App\Models\UsersModel;

/**
 * Organization Profile Controller
 *
 * Manages the Owner-controlled organization profile that drives the report
 * header/branding: name, invoice name, address, logo and the header contact
 * fields (email/website/phones). Reading is open to any member; editing is
 * available to members who can access the organization profile.
 */
class OrganizationProfileController extends BaseApiController
{
    protected OrganizationModel $orgModel;
    protected UsersModel $usersModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->orgModel   = new OrganizationModel();
        $this->usersModel = new UsersModel();
    }

    /**
     * GET /api/organization/profile
     */
    public function show()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $org = $this->orgModel->find($user->organization_id);
        if (!$org) {
            return $this->respondError('Organization not found', 404);
        }

        return $this->respondSuccess([
            'id'                  => (int) $org['id'],
            'name'                => $org['name'],
            'invoice_name'        => $org['invoice_name'] ?? null,
            'address'             => $org['address'] ?? null,
            'logo'                => $org['logo'] ?? null,
            'header_email'        => $org['header_email'] ?? null,
            'header_website'      => $org['header_website'] ?? null,
            'header_phone'        => $org['header_phone'] ?? null,
            'header_phone_mobile' => $org['header_phone_mobile'] ?? null,
            'can_edit'            => $this->canEditProfile($user),
        ]);
    }

    /**
     * POST /api/organization/profile
     * Multipart (for optional logo) or JSON.
     */
    public function update()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        if (!$this->canEditProfile($user)) {
            return $this->respondForbidden();
        }

        $organizationId = (int) $user->organization_id;
        $organization = $this->orgModel->find($organizationId);
        if (!$organization) {
            return $this->respondError('Organization not found', 404);
        }

        $update = [];
        foreach (['address', 'header_email', 'header_website', 'header_phone', 'header_phone_mobile'] as $field) {
            $value = $this->request->getVar($field);
            if ($value !== null) {
                $update[$field] = trim((string) $value);
            }
        }

        // Optional logo upload.
        $logo = $this->request->getFile('logo');
        if ($logo && $logo->isValid() && !$logo->hasMoved()) {
            $allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/x-png', 'image/webp'];
            if (!in_array($logo->getMimeType(), $allowed)) {
                return $this->respondError('Unsupported file type. Only JPG, PNG or WebP are allowed', 400);
            }
            if ($logo->getSize() > 2 * 1024 * 1024) {
                return $this->respondError('The file is too large. Maximum 2MB', 400);
            }

            if (!empty($organization['logo'])) {
                $oldPath = FCPATH . 'uploads/' . $organization['logo'];
                if (is_file($oldPath)) @unlink($oldPath);
            }

            $orgDir = FCPATH . 'uploads/logo/organizations/' . $organizationId;
            if (!is_dir($orgDir)) {
                mkdir($orgDir, 0755, true);
            }
            $newName = 'logo_' . time() . '.' . $logo->getExtension();
            $logo->move($orgDir, $newName);
            $update['logo'] = 'logo/organizations/' . $organizationId . '/' . $newName;
        } elseif ($this->request->getVar('remove_logo') === '1') {
            if (!empty($organization['logo'])) {
                $oldPath = FCPATH . 'uploads/' . $organization['logo'];
                if (is_file($oldPath)) @unlink($oldPath);
            }
            $update['logo'] = null;
        }

        if (empty($update)) {
            return $this->respondError('No data to update', 400);
        }

        $update['updated_at'] = date('Y-m-d H:i:s');
        $this->orgModel->update($organizationId, $update);

        return $this->respondSuccess($this->orgModel->find($organizationId), 'Organization profile updated successfully');
    }

    private function canEditProfile(object $user): bool
    {
        return $this->userHasPermission($user, Permissions::VIEW_PROFILE)
            || $this->userHasPermission($user, Permissions::CONTROL_HEADER);
    }
}
