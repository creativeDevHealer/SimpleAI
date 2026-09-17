<?php

namespace App\Controllers\Api;

use CodeIgniter\HTTP\ResponseInterface;
use App\Libraries\Permissions;
use App\Models\UsersModel;
use App\Models\ReportModel;
use App\Models\OrganizationModel;
use App\Services\PdfQuotaService;
use App\Services\SubscriptionService;
use Config\Database;

class ProfileController extends BaseApiController
{
    protected $userModel;
    protected $reportModel;
    protected $organizationModel;
    protected $pdfQuotaService;
    protected $subscriptionService;

    public function __construct()
    {
        $this->userModel = new UsersModel();
        $this->reportModel = new ReportModel();
        $this->organizationModel = new OrganizationModel();
        $this->pdfQuotaService = new PdfQuotaService();
        $this->subscriptionService = new SubscriptionService();
    }

    /**
     * Get profile data for the personal profile page.
     * GET /api/profile/view
     */
    public function viewProfile()
    {
        $userData = $this->checkToken();
        if (!$userData) {
            return $this->respondError('Unauthorized', 401);
        }
        if (!$this->userHasPermission($userData, Permissions::VIEW_PROFILE)) {
            return $this->respondForbidden();
        }

        return $this->getProfile();
    }

    /**
     * Get full profile data (user + organization with logo in base64)
     * Legacy sync contract. Profile page access uses viewProfile().
     */
    public function getProfile()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }

            // Get user data
            $user = $this->userModel->find($userData->user_id);
            if (!$user) {
                return $this->respondError('User not found', 404);
            }

            // Remove sensitive data
            unset($user['password']);
            unset($user['otp_code']);
            unset($user['otp_expires_at']);

            // Get organization data with logo
            $organization = null;
            if (!empty($user['organization_id'])) {
                $org = $this->organizationModel->find($user['organization_id']);
                if ($org) {
                    $organization = [
                        'id' => $org['id'],
                        'name' => $org['name'],
                        'description' => $org['description'],
                        'address' => $org['address'] ?? null,
                        'is_active' => $org['is_active'],
                        'logo' => $org['logo'] ?? null,
                        'created_at' => $org['created_at'],
                        'updated_at' => $org['updated_at']
                    ];
                }
            }

            return $this->respondSuccess([
                'user' => $user,
                'organization' => $organization
            ], 'Success');
        } catch (\Exception $e) {
            log_message('error', 'Error fetching profile: ' . $e->getMessage());
            return $this->respondError('Error fetching profile', 500);
        }
    }

    /**
     * Get PDF usage statistics for current user's organization
     */
    public function getPdfUsage()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }

            // Get organization_id from user
            $user = $this->userModel->find($userData->user_id);
            if (!$user || empty($user['organization_id'])) {
                return $this->respondError('User or organization not found', 404);
            }
            $organizationId = $user['organization_id'];

            // Get PDF usage from quota service (by organization)
            $usage = $this->pdfQuotaService->getOrganizationPdfUsage($organizationId);

            return $this->respondSuccess([
                'monthly_count'  => $usage['monthly_count'],
                'total_count'    => $usage['total_count'],
                'monthly_limit'  => $usage['monthly_limit'],
                'is_unlimited'   => $usage['is_unlimited'],
                'remaining'      => $usage['remaining'],
                'usage_percent'  => $usage['usage_percent'],
                'plan_name'      => $usage['plan_name'],
                'plan_slug'      => $usage['plan_slug'],
                'month'          => date('F Y')
            ], 'Success');
        } catch (\Exception $e) {
            log_message('error', 'Error fetching PDF usage: ' . $e->getMessage());
            return $this->respondError('Error fetching PDF usage', 500);
        }
    }

    /**
     * Get monthly reports count for current user (legacy - kept for backward compatibility)
     */
    public function getMonthlyReports()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }
            $userId = $userData->user_id;

            // Get current month start and end dates
            $startOfMonth = date('Y-m-01 00:00:00');
            $endOfMonth = date('Y-m-t 23:59:59');

            // Count reports created in current month
            $monthlyCount = $this->reportModel
                ->where('user_id', $userId)
                ->where('created_at >=', $startOfMonth)
                ->where('created_at <=', $endOfMonth)
                ->where('deleted_at', null)
                ->countAllResults();

            // Count all reports for the user
            $totalCount = $this->reportModel
                ->where('user_id', $userId)
                ->where('deleted_at', null)
                ->countAllResults();

            return $this->respondSuccess([
                'monthly_count' => $monthlyCount,
                'total_count' => $totalCount,
                'month' => date('F Y')
            ], 'Success');
        } catch (\Exception $e) {
            log_message('error', 'Error fetching monthly reports: ' . $e->getMessage());
            return $this->respondError('Error fetching monthly reports', 500);
        }
    }

    /**
     * Update user profile
     */
    public function update()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }
            if (!$this->userHasPermission($userData, Permissions::VIEW_PROFILE)) {
                return $this->respondForbidden();
            }
            $userId = $userData->user_id;


            $user = $this->userModel->find($userId);
            if (!$user) {
                return $this->respondError('User not found', 404);
            }

            $data = [];

            // Get users table fields to avoid "unknown field" errors when DB schema lags
            $db = Database::connect();
            $userFields = $db->getFieldNames($this->userModel->getTable());

            // Update basic info - use same field names as in DB
            if ($this->request->getVar('phone_mobile') !== null) {
                $data['phone_mobile'] = $this->request->getVar('phone_mobile');
            }
            if ($this->request->getVar('phone') !== null) {
                $data['phone'] = $this->request->getVar('phone');
            }
            if ($this->request->getVar('website_url') !== null) {
                $data['website_url'] = $this->request->getVar('website_url');
            }
            if ($this->request->getVar('email') !== null) {
                $email = $this->request->getVar('email');

                // Check if email changed and if it already exists for another user
                if ($email !== $user['email']) {
                    $existingUser = $this->userModel
                        ->where('email', $email)
                        ->where('id !=', $userId)
                        ->first();

                    if ($existingUser) {
                        return $this->respondError('Email already exists', 400);
                    }

                    $data['email'] = $email;
                }
            }

            // Handle organization logo upload
            $organizationId = $user['organization_id'];
            $organization = null;
            if ($organizationId) {
                $organization = $this->organizationModel->find($organizationId);
            }

            // Organization-level fields (logo, address) are Owner-controlled.
            $canControlHeader = $this->userHasPermission($userData, \App\Libraries\Permissions::CONTROL_HEADER);

            // Handle organization address update
            if ($canControlHeader && $this->request->getVar('address') !== null && $organizationId) {
                $this->organizationModel->update($organizationId, [
                    'address' => $this->request->getVar('address'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
                // Refresh organization data
                $organization = $this->organizationModel->find($organizationId);
            }

            $logo = $this->request->getFile('logo');
            if ($canControlHeader && $logo && $logo->isValid() && !$logo->hasMoved()) {
                if (!$organizationId) {
                    return $this->respondError('Organization not found', 404);
                }

                // Validate file type
                $allowedMimeTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/x-png', 'image/webp'];
                if (!in_array($logo->getMimeType(), $allowedMimeTypes)) {
                    log_message('error', 'Invalid file type uploaded: ' . $logo->getMimeType());
                    return $this->respondError('Invalid file type. Only JPG, PNG and WebP allowed. Received: ' . $logo->getMimeType(), 400);
                }

                // Validate file size (2MB max)
                if ($logo->getSize() > 2 * 1024 * 1024) {
                    return $this->respondError('File too large. Maximum 2MB allowed', 400);
                }

                // Delete old logo if exists
                if ($organization && !empty($organization['logo'])) {
                    $oldLogoPath = FCPATH . 'uploads/' . $organization['logo'];
                    if (file_exists($oldLogoPath)) {
                        unlink($oldLogoPath);
                    }
                }

                // Create organization directory if not exists
                $orgDir = FCPATH . 'uploads/logo/organizations/' . $organizationId;
                if (!is_dir($orgDir)) {
                    mkdir($orgDir, 0755, true);
                }

                // Generate unique name and move file
                $newName = 'logo_' . time() . '.' . $logo->getExtension();
                $logo->move($orgDir, $newName);

                // Update organization logo
                $this->organizationModel->update($organizationId, [
                    'logo' => 'logo/organizations/' . $organizationId . '/' . $newName,
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            } elseif ($canControlHeader && $this->request->getVar('remove_logo') === '1') {
                if (!$organizationId) {
                    return $this->respondError('Organization not found', 404);
                }

                // Remove logo
                if ($organization && !empty($organization['logo'])) {
                    $oldLogoPath = FCPATH . 'uploads/' . $organization['logo'];
                    if (file_exists($oldLogoPath)) {
                        unlink($oldLogoPath);
                    }
                }

                // Update organization to remove logo
                $this->organizationModel->update($organizationId, [
                    'logo' => null,
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            }

            // Handle password change
            $currentPassword = $this->request->getVar('current_password');
            $newPassword = $this->request->getVar('new_password');

            if ($currentPassword && $newPassword) {
                // Verify current password
                if (!password_verify($currentPassword, $user['password'])) {
                    return $this->respondError('Current password is incorrect', 400);
                }

                // Validate new password length
                if (strlen($newPassword) < 6) {
                    return $this->respondError('New password must be at least 6 characters', 400);
                }

                $data['password'] = password_hash($newPassword, PASSWORD_DEFAULT);
            }

            // Update user
            if (!empty($data)) {
                // Drop any keys not present in the table to prevent unknown field errors
                $data = array_filter(
                    $data,
                    static fn($value, $key) => in_array($key, $userFields),
                    ARRAY_FILTER_USE_BOTH
                );

                $data['updated_at'] = date('Y-m-d H:i:s');
                $this->userModel->update($userId, $data);
            }

            // Get updated user data
            $updatedUser = $this->userModel->find($userId);

            // No aliases needed - return same field names as in DB
            if ($updatedUser) {
                // Get organization data with logo
                if (!empty($updatedUser['organization_id'])) {
                    $organization = $this->organizationModel->find($updatedUser['organization_id']);
                    if ($organization) {
                        $updatedUser['organization_logo'] = $organization['logo'] ?? null;
                        $updatedUser['organization_name'] = $organization['name'] ?? null;
                        $updatedUser['organization_address'] = $organization['address'] ?? null;
                    }
                }
            }

            // Remove sensitive data
            unset($updatedUser['password']);

            return $this->respondSuccess(['user' => $updatedUser], 'Profile updated successfully');
        } catch (\Exception $e) {
            log_message('error', 'Error updating profile: ' . $e->getMessage());
            return $this->respondError('Error updating profile: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Delete user account
     */
    public function delete()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }
            if (!$this->userHasPermission($userData, Permissions::VIEW_PROFILE)) {
                return $this->respondForbidden();
            }
            $userId = $userData->user_id;

            $user = $this->userModel->find($userId);
            if (!$user) {
                return $this->respondError('User not found', 404);
            }

            // Delete user's logo if exists
            if (!empty($user['logo'])) {
                $logoPath = FCPATH . 'uploads/' . $user['logo'];
                if (file_exists($logoPath)) {
                    unlink($logoPath);
                }
            }

            // Soft delete user (set deleted_at)
            $this->userModel->update($userId, [
                'deleted_at' => date('Y-m-d H:i:s')
            ]);

            // Also soft delete all user's reports
            $this->reportModel
                ->where('user_id', $userId)
                ->set(['deleted_at' => date('Y-m-d H:i:s')])
                ->update();

            return $this->respondSuccess(null, 'Account deleted successfully');
        } catch (\Exception $e) {
            log_message('error', 'Error deleting account: ' . $e->getMessage());
            return $this->respondError('Error deleting account', 500);
        }
    }
}
