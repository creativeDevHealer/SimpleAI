<?php

namespace App\Controllers\Api;

use App\Models\UsersModel;
use App\Models\PdfRecordModel;
use App\Models\OrganizationModel;
use App\Services\SubscriptionService;
use App\Services\UserDeletionService;

class UsersController extends BaseApiController
{
    protected UsersModel $usersModel;
    protected PdfRecordModel $pdfRecordModel;
    protected OrganizationModel $organizationModel;
    protected SubscriptionService $subscriptionService;
    protected UserDeletionService $userDeletionService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->usersModel = new UsersModel();
        $this->pdfRecordModel = new PdfRecordModel();
        $this->organizationModel = new OrganizationModel();
        $this->subscriptionService = new SubscriptionService();
        $this->userDeletionService = new UserDeletionService();
    }

    /**
     * בדיקת הרשאות אדמין
     */
    private function checkAdminAccess()
    {
        $user = $this->checkToken();
        if (!$user) {
            return [false, $this->respondError('Unauthorized', 401)];
        }
        if (!$this->authorizeAdmin($user)) {
            return [false, $this->respondError('Admin access required', 403)];
        }
        return [true, $user];
    }

    /**
     * קבלת כל המשתמשים (ללא אדמינים)
     */
    public function index()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        // Fetch non-admin users only
        $users = $this->usersModel
            ->select('id, first_name, last_name, email, phone_mobile, role, status, organization_id, is_free, admin_notes, created_at, updated_at')
            ->where('role !=', 'admin')
            ->orderBy('created_at', 'DESC')
            ->findAll();

        // Enrich user data
        foreach ($users as &$user) {
            $user['name'] = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

            // Count PDF generations by user (from pdf_records table)
            $user['reports_count'] = $this->pdfRecordModel
                ->where('user_id', $user['id'])
                ->countAllResults();

            // Get subscription info
            if ($user['organization_id']) {
                $organization = $this->organizationModel->withDeleted()->find($user['organization_id']);
                $user['organization_owner_id'] = $organization['owner_id'] ?? null;
                $subscription = $this->subscriptionService->getOrganizationSubscription((int)$user['organization_id']);
                if ($subscription) {
                    $user['subscription_name'] = $subscription['plan_name'];
                    $user['subscription_status'] = $subscription['status'];
                    $user['payment_failed'] = $subscription['status'] === 'payment_failed';
                } else {
                    $user['subscription_name'] = 'No subscription';
                    $user['subscription_status'] = null;
                    $user['payment_failed'] = false;
                }
            } else {
                $user['organization_owner_id'] = null;
                $user['subscription_name'] = 'No subscription';
                $user['subscription_status'] = null;
                $user['payment_failed'] = false;
            }
        }

        return $this->respondSuccess($users);
    }

    /**
     * קבלת משתמש לפי ID
     */
    public function show($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $user = $this->usersModel
            ->select('id, first_name, last_name, email, phone, role, status, created_at, updated_at')
            ->find($id);

        if (!$user) {
            return $this->respondError('User not found', 404);
        }

        $user['name'] = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

        return $this->respondSuccess($user);
    }

    /**
     * יצירת משתמש חדש על ידי אדמין (Admin only)
     * POST /api/users
     */
    public function create()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $data = $this->request->getJSON(true) ?? $this->request->getPost();

        if (empty($data['email'])) {
            return $this->respondError('Email address is required', 400);
        }

        if (empty($data['password'])) {
            return $this->respondError('Password is required', 400);
        }

        // בדיקת כפילות אימייל
        $existing = $this->usersModel->where('email', $data['email'])->first();
        if ($existing) {
            return $this->respondError('That email address already exists', 409);
        }

        try {
            $insertData = [
                'username'    => $data['email'],
                'email'       => $data['email'],
                'password'    => password_hash($data['password'], PASSWORD_DEFAULT),
                'first_name'  => $data['first_name'] ?? ($data['name'] ? explode(' ', $data['name'], 2)[0] : ''),
                'last_name'   => $data['last_name'] ?? ($data['name'] ? (explode(' ', $data['name'], 2)[1] ?? '') : ''),
                'role'        => 'supplier', // אין לאפשר יצירת אדמין דרך ה-API
                'status'      => $data['status'] ?? 'active',
                'phone_mobile' => $data['phone_mobile'] ?? null,
                'created_at'  => date('Y-m-d H:i:s'),
                'updated_at'  => date('Y-m-d H:i:s'),
            ];

            $this->usersModel->insert($insertData);
            $newId = $this->usersModel->getInsertID();
            $newUser = $this->usersModel
                ->select('id, first_name, last_name, email, phone_mobile, role, status, created_at')
                ->find($newId);

            $newUser['name'] = trim(($newUser['first_name'] ?? '') . ' ' . ($newUser['last_name'] ?? ''));

            return $this->respondSuccess($newUser, 'User created successfully', 201);
        } catch (\Exception $e) {
            log_message('error', 'Failed to create user: ' . $e->getMessage());
            return $this->respondError('Failed to create the user', 500);
        }
    }

    /**
     * עדכון משתמש על ידי אדמין
     */
    public function updateAdmin($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $user = $this->usersModel->find($id);
        if (!$user) {
            return $this->respondError('User not found', 404);
        }

        $data = $this->request->getJSON(true) ?? $this->request->getPost();

        $updateData = [];

        // Handle name - split into first_name and last_name
        if (isset($data['name'])) {
            $nameParts = explode(' ', $data['name'], 2);
            $updateData['first_name'] = $nameParts[0];
            $updateData['last_name'] = $nameParts[1] ?? '';
        }
        if (isset($data['first_name'])) {
            $updateData['first_name'] = $data['first_name'];
        }
        if (isset($data['last_name'])) {
            $updateData['last_name'] = $data['last_name'];
        }
        if (isset($data['email'])) {
            $updateData['email'] = $data['email'];
        }
        if (isset($data['phone_mobile'])) {
            $updateData['phone_mobile'] = $data['phone_mobile'];
        }
        // Role update removed - not allowed for security
        if (isset($data['status'])) {
            $updateData['status'] = $data['status'];
        }
        // Free subscription flag - allows unlimited PDF generation
        if (isset($data['is_free'])) {
            $updateData['is_free'] = (bool)$data['is_free'] ? 1 : 0;
        }
        // Admin-only notes about this client
        if (array_key_exists('admin_notes', $data)) {
            $updateData['admin_notes'] = $data['admin_notes'] !== null ? (string)$data['admin_notes'] : null;
        }

        if (empty($updateData)) {
            return $this->respondError('No data to update', 400);
        }

        try {
            $this->usersModel->update($id, $updateData);
            $updatedUser = $this->usersModel
                ->select('id, first_name, last_name, email, phone, role, status, created_at, updated_at')
                ->find($id);

            $updatedUser['name'] = trim(($updatedUser['first_name'] ?? '') . ' ' . ($updatedUser['last_name'] ?? ''));

            return $this->respondSuccess($updatedUser, 'User updated successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to update user: ' . $e->getMessage());
            return $this->respondError('Failed to update the user', 500);
        }
    }

    /**
     * מחיקת משתמש
     */
    public function delete($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $user = $this->usersModel->withDeleted()->find($id);
        if (!$user) {
            return $this->respondError('User not found', 404);
        }

        // Don't allow deleting admins
        if ($user['role'] === 'admin') {
            return $this->respondError('Admin users cannot be deleted', 403);
        }

        // Don't allow deleting yourself
        $currentUser = $result;
        if ($currentUser->user_id == $id) {
            return $this->respondError('You cannot delete yourself', 400);
        }

        $data = $this->request->getJSON(true) ?? $this->request->getPost();
        $mode = $data['mode'] ?? 'soft';
        $replacementOwnerId = !empty($data['replacement_owner_id']) ? (int) $data['replacement_owner_id'] : null;
        if (!in_array($mode, ['soft', 'hard'], true)) {
            return $this->respondError('Invalid deletion type', 400);
        }

        if ($mode === 'hard') {
            $adminPassword = $data['admin_password'] ?? '';
            $adminUser = $this->usersModel->find($currentUser->user_id);
            if (!$adminUser || !$adminPassword || !password_verify($adminPassword, $adminUser['password'])) {
                return $this->respondError('The admin password is incorrect', 403);
            }
        }

        try {
            $deletionResult = $this->userDeletionService->delete((int) $id, $mode, $replacementOwnerId);
            log_message('warning', sprintf(
                'ADMIN USER DELETION: Admin ID %d performed %s delete for User ID %d (%s) from IP %s',
                $currentUser->user_id,
                $mode,
                $id,
                $user['email'] ?? 'unknown',
                $this->request->getIPAddress()
            ));

            $message = $mode === 'hard'
                ? 'The user and all associated data were permanently deleted'
                : 'The user was soft deleted';
            return $this->respondSuccess(null, $message);
        } catch (\InvalidArgumentException $e) {
            return $this->respondError('Please select a valid replacement owner for the organization', 400);
        } catch (\Throwable $e) {
            log_message('error', 'Failed to delete user and related data: ' . $e->getMessage());
            return $this->respondError('Failed to delete the user', 500);
        }
    }

    /**
     * ספירת משתמשים שאינם אדמינים
     */
    public function countNonAdmins()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $count = $this->usersModel
            ->where('role !=', 'admin')
            ->countAllResults();

        return $this->respondSuccess(['count' => $count]);
    }

    /**
     * התחברות כמשתמש ספציפי (Admin Impersonation)
     * דורש אימות סיסמת אדמין לפני ביצוע
     */
    public function impersonate($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $adminData = $result; // decoded JWT token

        // Require admin password for security
        $data = $this->request->getJSON(true) ?? $this->request->getPost();
        if (empty($data['admin_password'])) {
            return $this->respondError('An admin password is required', 400);
        }

        // Verify admin password against database
        $adminUser = $this->usersModel->find($adminData->user_id);
        if (!$adminUser || !password_verify($data['admin_password'], $adminUser['password'])) {
            log_message('warning', 'Impersonation failed: wrong admin password. Admin ID: ' . $adminData->user_id . ', Target user ID: ' . $id);
            return $this->respondError('Incorrect admin password', 403);
        }

        // Find target user
        $targetUser = $this->usersModel->find($id);
        if (!$targetUser) {
            return $this->respondError('User not found', 404);
        }

        // Cannot impersonate other admins
        if ($targetUser['role'] === 'admin') {
            return $this->respondError('You cannot sign in as another admin user', 403);
        }

        // Cannot impersonate yourself
        if ((int)$adminData->user_id === (int)$id) {
            return $this->respondError('You cannot sign in as yourself', 400);
        }

        // Generate impersonation token with audit info
        $tokenService = new \App\Services\TokenService();
        $impersonationToken = $tokenService->generateToken([
            'user_id'         => $targetUser['id'],
            'organization_id' => $targetUser['organization_id'],
            'email'           => $targetUser['email'],
            'role'            => $targetUser['role'],
            'impersonated_by' => $adminData->user_id,
        ]);

        // Log impersonation for audit trail
        log_message('info', sprintf(
            'ADMIN IMPERSONATION: Admin ID %d (%s) impersonated User ID %d (%s) from IP %s',
            $adminData->user_id,
            $adminUser['email'],
            $targetUser['id'],
            $targetUser['email'],
            $this->request->getIPAddress()
        ));

        // Build user response for the impersonated user
        $subscription = [];
        $responseData = $this->buildUserResponseForImpersonation($targetUser, $subscription);
        $responseData['token'] = $impersonationToken;
        $responseData['impersonated_by'] = [
            'admin_id' => $adminUser['id'],
            'admin_name' => trim(($adminUser['first_name'] ?? '') . ' ' . ($adminUser['last_name'] ?? '')),
            'admin_email' => $adminUser['email'],
        ];

        return $this->respondSuccess($responseData, 'Impersonation started');
    }

    /**
     * Build user response for impersonation (simplified version of AuthController::buildUserResponse)
     */
    private function buildUserResponseForImpersonation(array $user, array $subscription): array
    {
        $fullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
        $permissionContext = $this->getPermissionContext((object) [
            'user_id' => $user['id'],
            'organization_id' => $user['organization_id'],
        ]);
        $organizationRole = $permissionContext['role'] ? [
            'id' => (int) $permissionContext['role']['id'],
            'slug' => $permissionContext['role']['slug'],
            'name' => $permissionContext['role']['name'],
            'is_system_default' => (int) $permissionContext['role']['is_system_default'],
        ] : null;

        $response = [
            'id'               => $user['id'],
            'organization_id'  => $user['organization_id'],
            'name'             => $fullName !== '' ? $fullName : null,
            'email'            => $user['email'] ?? $user['username'] ?? null,
            'role'             => $user['role'],
            'status'           => $user['status'],
            'is_free'          => (int)($user['is_free'] ?? 0),
            'permissions'      => $permissionContext['permissions'],
            'is_owner'         => $permissionContext['is_owner'],
            'organization_role' => $organizationRole,
        ];

        // Get organization data
        if (!empty($user['organization_id'])) {
            $organizationModel = model('OrganizationModel');
            if ($organizationModel) {
                $org = $organizationModel->find($user['organization_id']);
                if ($org) {
                    $response['organization'] = $org;
                }
            }
        }

        return $response;
    }

    /**
     * ספירת משתמשים ממתינים לאישור
     */
    public function countPending()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $count = $this->usersModel
            ->where('status', 'pending')
            ->countAllResults();

        return $this->respondSuccess(['count' => $count]);
    }

    /**
     * עדכון פרטי המשתמש המחובר
     */
    public function updateSelf()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        $data = $this->request->getJSON(true) ?? $this->request->getPost();

        $updateData = [];

        if (isset($data['name'])) {
            $nameParts = explode(' ', $data['name'], 2);
            $updateData['first_name'] = $nameParts[0];
            $updateData['last_name'] = $nameParts[1] ?? '';
        }
        if (isset($data['first_name'])) {
            $updateData['first_name'] = $data['first_name'];
        }
        if (isset($data['last_name'])) {
            $updateData['last_name'] = $data['last_name'];
        }
        if (isset($data['phone'])) {
            $updateData['phone'] = $data['phone'];
        }

        if (empty($updateData)) {
            return $this->respondError('No data to update', 400);
        }

        try {
            $this->usersModel->update($user->user_id, $updateData);
            $updatedUser = $this->usersModel
                ->select('id, first_name, last_name, email, phone, role, status')
                ->find($user->user_id);

            $updatedUser['name'] = trim(($updatedUser['first_name'] ?? '') . ' ' . ($updatedUser['last_name'] ?? ''));

            return $this->respondSuccess($updatedUser, 'Details updated successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to update self: ' . $e->getMessage());
            return $this->respondError('Failed to update the details', 500);
        }
    }

    /**
     * העלאת תמונת פרופיל
     */
    public function uploadAvatar()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        $image = $this->request->getFile('avatar');
        if (!$image || !$image->isValid()) {
            return $this->respondError('Please upload an image', 400);
        }

        // Validate image type
        $validTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($image->getMimeType(), $validTypes)) {
            return $this->respondError('Unsupported file type', 400);
        }

        // Generate unique filename
        $newName = $image->getRandomName();
        $uploadPath = WRITEPATH . 'uploads/avatars/';

        // Create directory if not exists
        if (!is_dir($uploadPath)) {
            mkdir($uploadPath, 0755, true);
        }

        // Move uploaded file
        if (!$image->move($uploadPath, $newName)) {
            return $this->respondError('Failed to upload the image', 500);
        }

        $avatarPath = 'uploads/avatars/' . $newName;

        try {
            $this->usersModel->update($user->user_id, ['avatar' => $avatarPath]);
            return $this->respondSuccess(['avatar' => $avatarPath], 'Image uploaded successfully');
        } catch (\Exception $e) {
            log_message('error', 'Failed to upload avatar: ' . $e->getMessage());
            return $this->respondError('Failed to save the image', 500);
        }
    }
}
