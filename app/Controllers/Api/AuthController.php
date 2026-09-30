<?php

namespace App\Controllers\Api;

use App\Services\SampleReportProvisioningService;
use App\Services\SubscriptionService;

class AuthController extends BaseApiController
{
    protected $usersModel;
    protected $subscriptionModel;

    public function __construct()
    {
        $this->usersModel = model('UsersModel');
        $this->subscriptionModel = model('SubscriptionModel');
    }

    /**
     * Step 1: Send OTP code to email for registration
     */
    public function sendRegisterOtp()
    {
        $data = $this->request->getJSON(true);

        $phoneMobile = $data['phone_mobile'] ?? $data['phone'] ?? null;

        if (empty($data['email']) || empty($data['password']) || empty($phoneMobile)) {
            return $this->respondError('Missing required fields', 400);
        }

        // Check if email already exists
        $exists = $this->usersModel->where('username', $data['email'])->first();
        if ($exists && $exists['status'] === 'active') {
            return $this->respondError('Already registered', 200);
        }

        // Generate 6-digit OTP
        $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = date('Y-m-d H:i:s', time() + 15 * 60); // 15 minutes
        $passwordHash = password_hash($data['password'], PASSWORD_DEFAULT);

        // If user exists but not active (pending OTP), update it
        if ($exists) {
            $this->usersModel->update($exists['id'], [
                'password' => $passwordHash,
                'phone_mobile' => $phoneMobile,
                'otp_code' => $otp,
                'otp_expires_at' => $expiresAt,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        } else {
            // Create new pending user
            $this->usersModel->insert([
                'username' => $data['email'],
                'email' => $data['email'],
                'password' => $passwordHash,
                'phone_mobile' => $phoneMobile,
                'otp_code' => $otp,
                'otp_expires_at' => $expiresAt,
                'role' => 'supplier',
                'status' => 'pending',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        // Send OTP email
        try {
            $subject = 'Your SimpleAI sign-up code';
            $bodyHtml = view('emails/register_otp', [
                'otp' => $otp,
                'expiresMinutes' => 15,
                'baseUrl' => base_url(),
            ]);
            $fromHeader = 'SimpleAI <simple@block-eng.net>';

            $gmailService = new \App\Services\GmailApiService();
            if (!$gmailService->send($fromHeader, $data['email'], $subject, $bodyHtml)) {
                log_message('error', 'Failed to send OTP email to: ' . $data['email']);
                return $this->respondError('Failed to send OTP email', 500);
            }

            log_message('info', 'OTP email sent successfully to ' . $data['email']);
            return $this->respondSuccess(['email' => $data['email']], 'OTP sent successfully');
        } catch (\Exception $ex) {
            log_message('error', 'Send OTP exception: ' . $ex->getMessage());
            return $this->respondError('Failed to send OTP', 500);
        }
    }

    /**
     * Step 2: Verify OTP and complete registration
     */
    public function verifyRegisterOtp()
    {
        $data = $this->request->getJSON(true);

        if (empty($data['email']) || empty($data['otp'])) {
            return $this->respondError('Missing required fields', 400);
        }

        // Find user by email and OTP
        $user = $this->usersModel->where('username', $data['email'])->first();

        if (!$user) {
            return $this->respondError('Invalid verification code', 400);
        }

        // Check OTP match
        if ($user['otp_code'] !== $data['otp']) {
            return $this->respondError('Invalid verification code', 400);
        }

        // Check expiration
        if (!$user['otp_expires_at'] || strtotime($user['otp_expires_at']) < time()) {
            return $this->respondError('The verification code has expired', 400);
        }

        // Create organization for new user if doesn't exist
        if (empty($user['organization_id'])) {
            $organizationModel = model('OrganizationModel');
            $orgData = [
                'name' => $user['email'],
                'description' => 'Organization for ' . $user['email'],
                'is_active' => 1,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            $organizationId = $organizationModel->insert($orgData);
            $newOrganization = true;
        } else {
            $organizationId = $user['organization_id'];
            $newOrganization = false;
        }

        // New organization: creator becomes Owner with the "org_manager" role.
        $ownerRoleId = null;
        if ($newOrganization) {
            $ownerRole   = model('OrganizationRoleModel')->getSystemRole('org_manager');
            $ownerRoleId = $ownerRole['id'] ?? null;
            model('OrganizationModel')->update($organizationId, ['owner_id' => $user['id']]);
        }

        // Activate user and clear OTP
        $updateData = [
            'organization_id' => $organizationId,
            'status' => 'active',
            'otp_code' => null,
            'otp_expires_at' => null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($newOrganization && $ownerRoleId) {
            $updateData['organization_role_id'] = $ownerRoleId;
        }
        $this->usersModel->update($user['id'], $updateData);


        // Refresh user data
        $user = $this->usersModel->find($user['id']);

        if ($newOrganization) {
            $this->provisionSampleReportsForOwner($user);
        }

        // Send welcome notification with link to terms (saved in DB + PUSH)
        // $notificationService = new \App\Services\NotificationService();
        // $userName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

        // $notificationService->createNotification(
        //     $user['id'],
        //     'welcome',
        //     'Welcome to SimpleAI!',
        //     'Thank you for registering. Please review our terms and conditions.',
        //     [
        //         'user_id' => $user['id'],
        //         'user_name' => $userName,
        //         'link' => '/terms-and-conditions',
        //         'registered_at' => date('Y-m-d H:i:s')
        //     ],
        //     true // Send PUSH notification
        // );

        // generate token
        $token = $this->tokenService->generateToken([
            'user_id' => $user['id'],
            'organization_id' => $user['organization_id'],
            'email'   => $user['email'],
            'role'    => $user['role'],
        ]);

        $deviceInfo   = $this->request->getHeaderLine('User-Agent');
        $refreshToken = $this->tokenService->generateRefreshToken((int) $user['id'], $deviceInfo);

        $responseData = $this->buildUserResponse($user, []);
        $responseData['token']         = $token;
        $responseData['refresh_token'] = $refreshToken;

        return $this->respondSuccess($responseData);
    }

    public function login()
    {
        $data = $this->request->getJSON(true);

        if (empty($data['email']) || empty($data['password'])) {
            return $this->respondError('Missing required fields', 200);
        }

        $user = $this->usersModel->where('email', $data['email'])->first();
        if (!$user || !password_verify($data['password'], $user['password'])) {
            return $this->respondError('Email or password is incorrect', 200);
        }

        $this->provisionSampleReportsForOwner($user);


        $subscription = [];
        // if ($user['role'] !== 'admin') {
        //     $subscription = $this->subscriptionModel
        //         ->where('user_id', $user['id'])
        //         ->orderBy('created_at', 'DESC')
        //         ->first();
        //     if (!$subscription) {
        //         return $this->respondError('No active subscription found', 200);
        //     }
        // } else {
        //     $subscription = [];
        // }

        // Check subscription status - allow login if:
        // 1. Status is 'active' or 'cancelled'
        // 2. OR plan is 'Trial' (regardless of status)
        // if ($subscription && !in_array($subscription['status'], ['active', 'cancelled', 'non_renewing', 'payment_failed'])) {
        //     // Get plan to check if it's Trial
        //     $planModel = model('PlanModel');
        //     $plan = $planModel->find($subscription['plan_id']);

        //     if (!$plan || $plan['name'] !== 'Trial') {
        //         return $this->respondError('No active subscription found', 200);
        //     }
        // }

        $responseData = $this->buildUserResponse($user, $subscription);


        // generate token
        $token = $this->tokenService->generateToken([
            'user_id' => $user['id'],
            'organization_id' => $user['organization_id'],
            'email'   => $user['email'],
            'role'    => $user['role'],
        ]);

        $deviceInfo   = $this->request->getHeaderLine('User-Agent');
        $refreshToken = $this->tokenService->generateRefreshToken((int) $user['id'], $deviceInfo);

        // update last login
        $this->usersModel->update($user['id'], [
            'last_login' => date('Y-m-d H:i:s')
        ]);

        $responseData['token']         = $token;
        $responseData['refresh_token'] = $refreshToken;

        return $this->respondSuccess($responseData);
    }


    public function permissions()
    {
        $userData = $this->checkToken();
        if (!$userData) {
            return $this->respondError('Unauthorized', 401);
        }

        $user = $this->usersModel->withDeleted()->find($userData->user_id);
        if (!$user || !empty($user['deleted_at'])) {
            return $this->respondError('User not found', 404);
        }

        if ($user['role'] !== 'admin') {
            $subscription = $this->subscriptionModel
                ->where('organization_id', $user['organization_id'])
                ->orderBy('created_at', 'DESC')
                ->first();
        } else {
            $subscription = [];
        }

        // Ensure subscription is always an array
        if (!$subscription) {
            $subscription = [];
        }

        return $this->respondSuccess($this->buildUserResponse($user, $subscription));
    }




    /**
     * Restore a soft-deleted organization by ID.
     */
    private function restoreOrganization(?int $organizationId): void
    {
        if (!$organizationId) {
            return;
        }
        $db = \Config\Database::connect();
        $org = $db->table('organizations')->where('id', $organizationId)->get()->getRowArray();
        if ($org && !empty($org['deleted_at'])) {
            $db->table('organizations')->where('id', $organizationId)->update([
                'deleted_at' => null,
                'is_active'  => 1,
            ]);
            log_message('info', 'Restored soft-deleted organization ID: ' . $organizationId);
        }
    }

    /**
     * Restore a soft-deleted user by ID using raw DB query (bypasses ORM restrictions).
     */
    private function restoreUser(int $userId): void
    {
        $db = \Config\Database::connect();
        $db->table('users')->where('id', $userId)->update([
            'deleted_at' => null,
            'status'     => 'active',
        ]);
    }

    /**
     * Wire a freshly created organization to its Owner: set owner_id and grant
     * the creating user the "org_manager" system role.
     */
    private function assignOrganizationOwner(int $organizationId, int $userId): void
    {
        model('OrganizationModel')->update($organizationId, ['owner_id' => $userId]);

        $ownerRole = model('OrganizationRoleModel')->getSystemRole('org_manager');
        if (!empty($ownerRole['id'])) {
            $this->usersModel->update($userId, ['organization_role_id' => $ownerRole['id']]);
        }
    }

    private function provisionSampleReportsForOwner(array $user): void
    {
        $organizationId = (int) ($user['organization_id'] ?? 0);
        $userId = (int) ($user['id'] ?? 0);
        if ($organizationId <= 0 || $userId <= 0 || ($user['role'] ?? null) === 'admin') {
            return;
        }

        $organization = model('OrganizationModel')->find($organizationId);
        if (!$organization || (int) ($organization['owner_id'] ?? 0) !== $userId) {
            return;
        }

        try {
            $result = (new SampleReportProvisioningService())->ensureForOrganization($organizationId, $userId);
            if ($result['failed'] > 0) {
                log_message(
                    'error',
                    "[SampleReports] Owner provisioning incomplete organization={$organizationId} failed={$result['failed']}"
                );
            }
        } catch (\Throwable $e) {
            log_message(
                'error',
                "[SampleReports] Owner provisioning error organization={$organizationId}: {$e->getMessage()}"
            );
        }
    }

    /**
     * Build unified user response with role, permissions, subscription, and organization
     */
    private function buildUserResponse(array $user, array $subscription): array
    {
        $rolePermissions = [
            'admin'    => ['manage_users', 'manage_events', 'manage_tickets', 'view_reports'],
            'supplier' => ['create_tickets', 'update_tickets', 'view_sales'],
        ];

        // Build name from first_name and last_name, trim extra spaces
        $fullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

        // Resolve organization-level role, permissions and owner flag.
        $orgPermissions = [];
        $orgRole        = null;
        $isOwner        = false;
        $organizationHasFreeAccess = false;

        if (!empty($user['organization_id'])) {
            $org = model('OrganizationModel')->find($user['organization_id']);
            $isOwner = $org && (int) ($org['owner_id'] ?? 0) === (int) $user['id'];

            if (!empty($user['organization_role_id'])) {
                $roleModel = model('OrganizationRoleModel');
                $role = $roleModel->find($user['organization_role_id']);

                // Defense-in-depth: a soft-deleted (stale) role reference falls
                // back to a valid role of the same slug so the member keeps a
                // sane permission set instead of an empty one.
                if (!$role) {
                    $stale = $roleModel->withDeleted()->find($user['organization_role_id']);
                    $slug  = $stale['slug'] ?? null;
                    if ($slug) {
                        $role = $roleModel
                            ->where('organization_id', (int) $user['organization_id'])
                            ->where('slug', $slug)
                            ->first()
                            ?: $roleModel->getSystemRole($slug);
                    }
                }

                if ($role) {
                    $orgRole = [
                        'id'                => (int) $role['id'],
                        'slug'              => $role['slug'],
                        'name'              => $role['name'],
                        'is_system_default' => (int) $role['is_system_default'],
                    ];
                    $orgPermissions = \App\Libraries\Permissions::sanitize($role['permissions'] ?? '[]');
                }
            }

            // Owner implicitly holds every permission.
            if ($isOwner) {
                $orgPermissions = \App\Libraries\Permissions::all();
            }
        }

        $response = [
            'id'          => $user['id'],
            'organization_id' => $user['organization_id'],
            'name'        => $fullName !== '' ? $fullName : null,
            'email'       => $user['email'] ?? $user['username'] ?? null,
            'phone'       => $user['phone'] ?? null,
            'phone_mobile' => $user['phone_mobile'] ?? $user['phone'] ?? null,
            'role'        => $user['role'],
            'status'      => $user['status'],
            'is_free'     => (int)($user['is_free'] ?? 0),
            // Legacy system-admin permissions for admin; org-level granular permissions otherwise.
            'permissions' => $user['role'] === 'admin'
                ? ($rolePermissions['admin'])
                : $orgPermissions,
            'is_owner'          => $isOwner,
            'organization_role' => $orgRole,
        ];


        // Get organization data with logo
        if (!empty($user['organization_id'])) {
            $organizationModel = model('OrganizationModel');

            if ($organizationModel) {
                $org = $organizationModel->find($user['organization_id']);

                if ($org) {
                    $organizationHasFreeAccess = (new SubscriptionService())
                        ->organizationHasFreeAccess((int) $org['id']);
                    $organization = [
                        'id' => $org['id'],
                        'name' => $org['name'],
                        'description' => $org['description'],
                        'is_active' => $org['is_active'],
                        'has_free_access' => $organizationHasFreeAccess,
                        'logo' => $org['logo'] ?? null,
                        'created_at' => $org['created_at'],
                        'updated_at' => $org['updated_at']
                    ];

                    $response['organization'] = $organization;
                }
            } else {
                log_message('error', 'OrganizationModel failed to load for user: ' . $user['id']);
            }
        }

        if ($user['role'] !== 'admin') {

            if ($organizationHasFreeAccess) {
                $plan = model('SubscriptionPlanModel')->getBySlug('expert');
                if ($plan) {
                    $plan['name'] = 'Free';
                    $plan['name_en'] = 'Free';
                    $plan['slug'] = 'free';
                }

                $response['subscription'] = [
                    'id'         => null,
                    'status'     => 'free',
                    'price'      => 0,
                    'currency'   => 'ILS',
                    'card_last4' => null,
                    'start_date' => null,
                    'end_date'   => null,
                    'plan'       => $plan,
                ];
            } elseif ($subscription) {
                $planModel = model('SubscriptionPlanModel');
                $plan = null;

                if ($planModel && !empty($subscription['plan_id'])) {
                    $plan = $planModel->find($subscription['plan_id']);
                } else {
                    log_message('error', 'SubscriptionPlanModel failed to load or plan_id missing for subscription: ' . ($subscription['id'] ?? 'unknown'));
                }

                $response['subscription'] = [
                    'id'         => $subscription['id'] ?? null,
                    'status'     => $subscription['status'] ?? null,
                    'price'      => $subscription['price'] ?? null,
                    'currency'   => $subscription['currency'] ?? 'ILS',
                    'card_last4' => $subscription['card_last4'] ?? null,
                    'start_date' => $subscription['start_date'] ?? null,
                    'end_date'   => $subscription['end_date'] ?? null,
                    'plan'       => $plan,
                ];
            } else {
                $response['subscription'] = null;
            }
        }

        return $response;
    }

    /**
     * Google OAuth - Handle token from JavaScript SDK
     */
    public function googleToken()
    {
        $data = $this->request->getJSON(true);
        $accessToken = $data['access_token'] ?? null;

        if (!$accessToken) {
            return $this->respondError('Missing access token', 400);
        }

        try {
            // Get user info from Google using the access token
            $userInfo = $this->getGoogleUserInfo($accessToken);

            if (!$userInfo) {
                log_message('error', 'Failed to get Google user info from token');
                return $this->respondError('Failed to verify Google token', 400);
            }

            log_message('info', 'Google token verified for email: ' . $userInfo['email']);

            // Check if user exists
            $user = $this->usersModel->withDeleted()->where('email', $userInfo['email'])->first();

            if ($user) {
                // User exists - verify google_id or update it

                // If the user was soft-deleted, restore them
                if (!empty($user['deleted_at'])) {
                    $this->restoreUser($user['id']);
                    $user['deleted_at'] = null;
                    $user['status'] = 'active';
                    $this->restoreOrganization($user['organization_id'] ?? null);
                    log_message('info', 'Restored soft-deleted Google user: ' . $user['email']);
                }

                if ($user['status'] !== 'active') {
                    return $this->respondError('User account is not active', 403);
                }

                // If user has google_id, verify it matches
                if (!empty($user['google_id']) && $user['google_id'] !== ($userInfo['id'] ?? null)) {
                    log_message('error', 'Google ID mismatch for user: ' . $user['email']);
                    return $this->respondError('Google account mismatch', 403);
                }

                // Update last login, google_id, and profile image
                $this->usersModel->update($user['id'], [
                    'last_login' => date('Y-m-d H:i:s'),
                    'google_id' => $userInfo['id'] ?? null,
                    'profile_image_url' => $userInfo['picture'] ?? null,
                ]);

                // Refresh user data
                $user = $this->usersModel->find($user['id']);
            } else {
                // User doesn't exist - create new account
                // Create organization first
                $organizationModel = model('OrganizationModel');
                $orgData = [
                    'name' => $userInfo['email'],
                    'description' => 'Organization for ' . $userInfo['email'],
                    'is_active' => 1,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ];
                $organizationId = $organizationModel->insert($orgData);

                $userData = [
                    'organization_id' => $organizationId,
                    'username' => $userInfo['email'],
                    'email' => $userInfo['email'],
                    'first_name' => $userInfo['given_name'] ?? '',
                    'last_name' => $userInfo['family_name'] ?? '',
                    'profile_image_url' => $userInfo['picture'] ?? null,
                    'google_id' => $userInfo['id'] ?? null,
                    'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                    'role' => 'supplier',
                    'status' => 'active',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ];

                $userId = $this->usersModel->insert($userData);
                $user = $this->usersModel->find($userId);

                // New organization: creator becomes Owner (org_manager role).
                $this->assignOrganizationOwner((int) $organizationId, (int) $userId);
                $user = $this->usersModel->find($userId);

                log_message('info', 'New Google user created via token: ' . $user['email']);
            }

            $this->provisionSampleReportsForOwner($user);

            // Generate JWT token
            $token = $this->tokenService->generateToken([
                'user_id' => $user['id'],
                'organization_id' => $user['organization_id'],
                'email'   => $user['email'],
                'role'    => $user['role'],
            ]);

            // Get subscription info
            $subscription = [];
            // if ($user['role'] !== 'admin') {
            //     $subscription = $this->subscriptionModel
            //         ->where('user_id', $user['id'])
            //         ->orderBy('created_at', 'DESC')
            //         ->first();
            // }

            $deviceInfo   = $this->request->getHeaderLine('User-Agent');
            $refreshToken = $this->tokenService->generateRefreshToken((int) $user['id'], $deviceInfo);

            $responseData = $this->buildUserResponse($user, $subscription ?? []);
            $responseData['token']         = $token;
            $responseData['refresh_token'] = $refreshToken;

            return $this->respondSuccess($responseData);
        } catch (\Exception $e) {
            log_message('error', 'Google token verification error: ' . $e->getMessage());
            return $this->respondError('Authentication failed', 500);
        }
    }

    /**
     * Apple Sign In - Handle token from JavaScript SDK
     */
    public function appleToken()
    {
        $data = $this->request->getJSON(true);
        $idToken = $data['id_token'] ?? null;
        $userData = $data['user'] ?? null; // Only sent on first sign in

        if (!$idToken) {
            return $this->respondError('Missing ID token', 400);
        }

        try {
            // Get type from request (app/web), default to 'web' for backward compatibility
            $type = $data['type'] ?? 'web';

            log_message('info', '=== APPLE TOKEN VERIFICATION START ===');
            log_message('info', 'appleToken() called with id_token length: ' . strlen($idToken));
            log_message('info', 'appleToken() user data: ' . json_encode($userData));
            log_message('info', 'appleToken() type from client: ' . $type);

            // Decode and verify Apple ID token with type from client
            $appleUserInfo = $this->verifyAppleToken($idToken, $type);

            if (!$appleUserInfo) {
                log_message('error', 'Failed to verify Apple ID token');
                return $this->respondError('Failed to verify Apple token', 400);
            }

            log_message('info', 'Apple token verified for sub: ' . $appleUserInfo['sub']);

            // Check if user exists by apple_id or email
            $user = null;

            // First try to find by apple_id
            if (!empty($appleUserInfo['sub'])) {
                $user = $this->usersModel->withDeleted()->where('apple_id', $appleUserInfo['sub'])->first();
            }

            // If not found and email exists, try by email
            if (!$user && !empty($appleUserInfo['email'])) {
                $user = $this->usersModel->withDeleted()->where('email', $appleUserInfo['email'])->first();
            }

            if ($user) {
                // User exists - verify apple_id or update it

                // If the user was soft-deleted, restore them
                if (!empty($user['deleted_at'])) {
                    $this->restoreUser($user['id']);
                    $user['deleted_at'] = null;
                    $user['status'] = 'active';
                    $this->restoreOrganization($user['organization_id'] ?? null);
                    log_message('info', 'Restored soft-deleted Apple user: ' . $user['email']);
                }

                if ($user['status'] !== 'active') {
                    return $this->respondError('User account is not active', 403);
                }

                // If user has apple_id, verify it matches
                if (!empty($user['apple_id']) && $user['apple_id'] !== $appleUserInfo['sub']) {
                    log_message('error', 'Apple ID mismatch for user: ' . $user['email']);
                    return $this->respondError('Apple account mismatch', 403);
                }

                // Update last login and apple_id
                $this->usersModel->update($user['id'], [
                    'last_login' => date('Y-m-d H:i:s'),
                    'apple_id' => $appleUserInfo['sub'],
                ]);

                // Refresh user data
                $user = $this->usersModel->find($user['id']);

                // Ensure organization_id is set (handle legacy users created before org system)
                if (empty($user['organization_id'])) {
                    $organizationModel = model('OrganizationModel');
                    $orgId = $organizationModel->insert([
                        'name'        => $user['email'],
                        'description' => 'Organization for ' . $user['email'],
                        'is_active'   => 1,
                        'created_at'  => date('Y-m-d H:i:s'),
                        'updated_at'  => date('Y-m-d H:i:s'),
                    ]);
                    $this->usersModel->update($user['id'], ['organization_id' => $orgId]);
                    $this->assignOrganizationOwner((int) $orgId, (int) $user['id']);
                    $user = $this->usersModel->find($user['id']);
                    log_message('info', 'Created missing organization for Apple user: ' . $user['email']);
                }
            } else {
                // User doesn't exist - create new account
                // Apple may hide email, use sub as fallback
                $email = $appleUserInfo['email'] ?? ($appleUserInfo['sub'] . '@privaterelay.appleid.com');

                // Get name from user data if provided (first sign in only)
                $firstName = '';
                $lastName = '';
                if ($userData && isset($userData['name'])) {
                    $firstName = $userData['name']['firstName'] ?? '';
                    $lastName = $userData['name']['lastName'] ?? '';
                }

                // Create organization first
                $organizationModel = model('OrganizationModel');
                $orgData = [
                    'name' => $email,
                    'description' => 'Organization for ' . $email,
                    'is_active' => 1,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ];
                $organizationId = $organizationModel->insert($orgData);

                $newUserData = [
                    'organization_id' => $organizationId,
                    'username' => $email,
                    'email' => $email,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'apple_id' => $appleUserInfo['sub'],
                    'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                    'role' => 'supplier',
                    'status' => 'active',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ];

                $userId = $this->usersModel->insert($newUserData);
                $user = $this->usersModel->find($userId);

                // New organization: creator becomes Owner (org_manager role).
                $this->assignOrganizationOwner((int) $organizationId, (int) $userId);
                $user = $this->usersModel->find($userId);

                log_message('info', 'New Apple user created via token: ' . $user['email']);
            }

            // Final guard: organization_id must exist before issuing token
            if (empty($user['organization_id'])) {
                log_message('error', 'appleToken: user ' . $user['id'] . ' has no organization_id after login');
                return $this->respondError('Account setup incomplete. Please contact support.', 500);
            }

            $this->provisionSampleReportsForOwner($user);

            log_message('info', 'appleToken: user ' . $user['email'] . ' authenticated successfully with organization_id: ' . $user['organization_id']);

            // Generate JWT token
            $token = $this->tokenService->generateToken([
                'user_id'         => $user['id'],
                'organization_id' => $user['organization_id'],
                'email'           => $user['email'],
                'role'            => $user['role'],
            ]);

            // Get subscription info
            $subscription = [];
            // if ($user['role'] !== 'admin') {
            //     $subscription = $this->subscriptionModel
            //         ->where('user_id', $user['id'])
            //         ->orderBy('created_at', 'DESC')
            //         ->first();
            // }

            $deviceInfo   = $this->request->getHeaderLine('User-Agent');
            $refreshToken = $this->tokenService->generateRefreshToken((int) $user['id'], $deviceInfo);

            $responseData = $this->buildUserResponse($user, $subscription ?? []);
            $responseData['token']         = $token;
            $responseData['refresh_token'] = $refreshToken;

            return $this->respondSuccess($responseData);
        } catch (\Exception $e) {
            log_message('error', 'Apple token verification error: ' . $e->getMessage());
            return $this->respondError('Authentication failed', 500);
        }
    }

    /**
     * Verify Apple ID token (JWT) with full signature verification
     */
    private function verifyAppleToken($idToken, $type = 'web')
    {
        try {
            if ($type === 'app') {
                // Native iOS: Apple sets `aud` to the Bundle ID, not the Service ID
                $clientId = getenv('APPLE_BUNDLE_ID');          // co.il.simpleai.app   (iOS Bundle ID)
            } elseif ($type === 'android') {
                $clientId = getenv('APPLE_CLIENT_ID_ANDROID');  // co.il.simpleai.auth (Android OAuth)
            } else {
                $clientId = getenv('APPLE_CLIENT_ID_WEB');      // co.il.simpleai.authweb (Web browser)
            }
            log_message('info', 'verifyAppleToken() type: ' . $type . ', clientId: ' . $clientId);

            // Decode JWT header to get key ID
            $parts = explode('.', $idToken);
            if (count($parts) !== 3) {
                log_message('error', 'Invalid Apple token format');
                return null;
            }

            // Get Apple's public keys
            $appleKeys = $this->getApplePublicKeys();
            if (!$appleKeys) {
                log_message('error', 'Failed to get Apple public keys');
                return null;
            }

            // Decode and verify using Firebase JWT
            try {
                $decoded = \Firebase\JWT\JWT::decode($idToken, $appleKeys);
                $payload = (array) $decoded;

                // Verify claims
                if ($payload['iss'] !== 'https://appleid.apple.com') {
                    log_message('error', 'Invalid Apple token issuer');
                    return null;
                }

                if ($payload['aud'] !== $clientId) {
                    log_message('error', 'Invalid Apple token audience. Expected: ' . $clientId . ', Got: ' . $payload['aud']);
                    return null;
                }

                if ($payload['exp'] < time()) {
                    log_message('error', 'Apple token expired');
                    return null;
                }

                return $payload;
            } catch (\Firebase\JWT\ExpiredException $e) {
                log_message('error', 'Apple token expired: ' . $e->getMessage());
                return null;
            } catch (\Firebase\JWT\SignatureInvalidException $e) {
                log_message('error', 'Invalid Apple token signature: ' . $e->getMessage());
                return null;
            } catch (\Exception $e) {
                log_message('error', 'Error verifying Apple token: ' . $e->getMessage());
                return null;
            }
        } catch (\Exception $e) {
            log_message('error', 'Error decoding Apple token: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get Apple's public keys for JWT verification
     */
    private function getApplePublicKeys()
    {
        try {
            $client = \Config\Services::curlrequest();
            $response = $client->get('https://appleid.apple.com/auth/keys');

            if ($response->getStatusCode() !== 200) {
                return null;
            }

            $keysData = json_decode($response->getBody(), true);
            if (!isset($keysData['keys'])) {
                return null;
            }

            // Convert Apple's JWK keys to PEM format
            $keys = [];
            foreach ($keysData['keys'] as $key) {
                $keys[$key['kid']] = \Firebase\JWT\JWK::parseKey($key);
            }

            return $keys;
        } catch (\Exception $e) {
            log_message('error', 'Error fetching Apple public keys: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Exchange Apple authorization code for tokens
     */
    private function exchangeAppleCode($code)
    {
        try {
            // Android OAuth flow uses the Services ID that has Return URLs registered
            $clientId = getenv('APPLE_CLIENT_ID_ANDROID');
            $teamId = getenv('APPLE_TEAM_ID');
            $keyId = getenv('APPLE_KEY_ID');
            $privateKey = getenv('APPLE_PRIVATE_KEY');

            if (!$clientId || !$teamId || !$keyId || !$privateKey) {
                log_message('error', 'Missing Apple credentials for token exchange');
                return null;
            }

            // Generate client secret (JWT)
            $now = time();
            $payload = [
                'iss' => $teamId,
                'iat' => $now,
                'exp' => $now + 86400 * 180, // 180 days
                'aud' => 'https://appleid.apple.com',
                'sub' => $clientId,
            ];

            $clientSecret = \Firebase\JWT\JWT::encode($payload, $privateKey, 'ES256', $keyId);

            // redirect_uri must match exactly what was registered in Apple Developer Console
            $baseUrl = rtrim(getenv('APP_BASE_URL'), '/');
            $redirectUri = $baseUrl . '/auth/apple/callback';

            log_message('info', 'exchangeAppleCode() clientId: ' . $clientId . ', redirectUri: ' . $redirectUri);

            // Exchange code for tokens
            $client = \Config\Services::curlrequest();
            $response = $client->post('https://appleid.apple.com/auth/token', [
                'http_errors' => false, // Don't throw on 4xx ΓÇö let us read the response body
                'form_params' => [
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'code' => $code,
                    'grant_type' => 'authorization_code',
                    'redirect_uri' => $redirectUri,
                ]
            ]);

            $statusCode = $response->getStatusCode();
            $responseBody = $response->getBody();
            log_message('info', 'Apple token exchange status: ' . $statusCode . ', body: ' . $responseBody);

            if ($statusCode !== 200) {
                log_message('error', 'Apple token exchange failed (' . $statusCode . '): ' . $responseBody);
                return null;
            }

            $tokens = json_decode($response->getBody(), true);
            log_message('info', 'Apple token exchange response: ' . json_encode($tokens));

            return $tokens;
        } catch (\Exception $e) {
            log_message('error', 'Error exchanging Apple code: ' . $e->getMessage());
            return null;
        }
    }




    /**
     * Get user info from Google
     */
    private function getGoogleUserInfo($accessToken)
    {
        $client = \Config\Services::curlrequest();

        try {
            // Detect if this is a JWT ID token (three base64 parts) or an OAuth access token
            $parts = explode('.', $accessToken);
            $isIdToken = count($parts) === 3 && strpos($accessToken, 'eyJ') === 0;

            if ($isIdToken) {
                // ID token (JWT) ΓÇö use Google's tokeninfo endpoint to verify and extract user info
                log_message('info', 'Google: token detected as JWT id_token, using tokeninfo endpoint');
                $response = $client->get('https://oauth2.googleapis.com/tokeninfo', [
                    'query' => ['id_token' => $accessToken]
                ]);

                $tokenInfo = json_decode($response->getBody(), true);

                if (isset($tokenInfo['email'])) {
                    // Normalize to match the userinfo API response format
                    return [
                        'id'          => $tokenInfo['sub'] ?? null,
                        'email'       => $tokenInfo['email'],
                        'given_name'  => $tokenInfo['given_name'] ?? '',
                        'family_name' => $tokenInfo['family_name'] ?? '',
                        'picture'     => $tokenInfo['picture'] ?? null,
                    ];
                }

                log_message('error', 'Google tokeninfo response: ' . $response->getBody());
                return null;
            } else {
                // Access token ΓÇö use standard userinfo endpoint
                log_message('info', 'Google: token detected as access_token, using userinfo endpoint');
                $response = $client->get('https://www.googleapis.com/oauth2/v2/userinfo', [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $accessToken
                    ]
                ]);

                $userInfo = json_decode($response->getBody(), true);

                if (isset($userInfo['email'])) {
                    return $userInfo;
                }

                log_message('error', 'Google userinfo response: ' . $response->getBody());
                return null;
            }
        } catch (\Exception $e) {
            log_message('error', 'Error getting Google user info: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Apple Sign In callback endpoint
     * This handles the POST callback from Apple after user authentication
     */
    public function appleCallback()
    {
        try {
            // Apple sends POST data in form format, but may also use GET for errors
            $code = $this->request->getPost('code') ?? $this->request->getGet('code');
            $idToken = $this->request->getPost('id_token') ?? $this->request->getGet('id_token');
            $state = $this->request->getPost('state') ?? $this->request->getGet('state');
            $user = $this->request->getPost('user'); // JSON string, only on first sign in

            // Check for errors from Apple
            $error = $this->request->getGet('error');

            if ($error) {
                log_message('error', 'Apple auth error: ' . $error);
                $errorLink = 'com.simpleai.app://auth/apple/callback?error=' . urlencode($error);
                return $this->response->setContentType('text/html')->setBody(
                    view('apple_redirect', ['deepLink' => $errorLink])
                );
            }

            // If we have a code but no id_token, exchange the code for tokens
            if ($code && !$idToken) {
                log_message('info', 'Exchanging authorization code for tokens...');
                $tokens = $this->exchangeAppleCode($code);

                if ($tokens && isset($tokens['id_token'])) {
                    $idToken = $tokens['id_token'];
                    log_message('info', 'Successfully exchanged code for id_token');
                } else {
                    log_message('error', 'Failed to exchange Apple code for tokens');
                    $errorLink = 'com.simpleai.app://auth/apple/callback?error=token_exchange_failed';
                    return $this->response->setContentType('text/html')->setBody(
                        view('apple_redirect', ['deepLink' => $errorLink])
                    );
                }
            }

            if (!$idToken) {
                log_message('error', 'No ID token in Apple callback');
                $errorLink = 'com.simpleai.app://auth/apple/callback?error=apple_auth_failed';
                return $this->response->setContentType('text/html')->setBody(
                    view('apple_redirect', ['deepLink' => $errorLink])
                );
            }

            // Decode user data if present
            $userData = null;
            if ($user) {
                $userData = json_decode($user, true);
            }

            // Verify and process the token
            // appleCallback is called from Android OAuth (web redirect) ΓÇö use 'android' client ID
            $appleUserInfo = $this->verifyAppleToken($idToken, 'android');
            if (!$appleUserInfo) {
                log_message('error', 'Failed to verify Apple ID token in callback');
                return redirect()->to('/?error=apple_token_invalid');
            }

            // Check if user exists by apple_id or email
            $existingUser = null;
            if (!empty($appleUserInfo['sub'])) {
                $existingUser = $this->usersModel->withDeleted()->where('apple_id', $appleUserInfo['sub'])->first();
            }
            if (!$existingUser && !empty($appleUserInfo['email'])) {
                $existingUser = $this->usersModel->withDeleted()->where('email', $appleUserInfo['email'])->first();
            }

            if ($existingUser) {
                // User exists - update

                // If the user was soft-deleted, restore them
                if (!empty($existingUser['deleted_at'])) {
                    $this->restoreUser($existingUser['id']);
                    $existingUser['deleted_at'] = null;
                    $existingUser['status'] = 'active';
                    $this->restoreOrganization($existingUser['organization_id'] ?? null);
                    log_message('info', 'Restored soft-deleted Apple callback user: ' . $existingUser['email']);
                }

                if ($existingUser['status'] !== 'active') {
                    return redirect()->to('/?error=account_inactive');
                }

                $this->usersModel->update($existingUser['id'], [
                    'last_login' => date('Y-m-d H:i:s'),
                    'apple_id' => $appleUserInfo['sub'],
                ]);

                $user = $this->usersModel->find($existingUser['id']);
            } else {
                // Create new user
                $email = $appleUserInfo['email'] ?? ($appleUserInfo['sub'] . '@privaterelay.appleid.com');

                $firstName = '';
                $lastName = '';
                if ($userData && isset($userData['name'])) {
                    $firstName = $userData['name']['firstName'] ?? '';
                    $lastName = $userData['name']['lastName'] ?? '';
                }

                $newUserData = [
                    'username' => $email,
                    'email' => $email,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'apple_id' => $appleUserInfo['sub'],
                    'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                    'role' => 'supplier',
                    'status' => 'active',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ];

                $userId = $this->usersModel->insert($newUserData);
                $user = $this->usersModel->find($userId);
                log_message('info', 'New Apple user created via callback: ' . $user['email']);
            }

            if (empty($user['organization_id'])) {
                $organizationId = model('OrganizationModel')->insert([
                    'name'        => $user['email'],
                    'description' => 'Organization for ' . $user['email'],
                    'is_active'   => 1,
                    'created_at'  => date('Y-m-d H:i:s'),
                    'updated_at'  => date('Y-m-d H:i:s'),
                ]);
                if (!$organizationId) {
                    throw new \RuntimeException('Failed to create organization for Apple callback user');
                }

                $this->usersModel->update((int) $user['id'], ['organization_id' => $organizationId]);
                $this->assignOrganizationOwner((int) $organizationId, (int) $user['id']);
                $user = $this->usersModel->find((int) $user['id']);
            }

            $this->provisionSampleReportsForOwner($user);

            // Generate JWT token
            $token = $this->tokenService->generateToken([
                'user_id' => $user['id'],
                'organization_id' => $user['organization_id'],
                'email'   => $user['email'],
                'role'    => $user['role'],
            ]);

            // Build user response
            $subscription = [];
            $responseData = $this->buildUserResponse($user, $subscription);

            // Redirect back to app with deep link for mobile or regular URL for web
            // Deep link format: com.simpleai.app://auth/apple/callback
            $redirectUrl = $state === 'register' ? '/register' : '/login';
            $userDataJson = json_encode([
                'id' => $user['id'],
                'email' => $user['email'],
                'name' => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')),
                'role' => $user['role'],
                'permissions' => $responseData['permissions'] ?? [],
                'subscription' => $responseData['subscription'] ?? null
            ]);

            // Use deep link for mobile app
            $deepLink = 'com.simpleai.app://auth/apple/callback?token=' . urlencode($token) . '&user=' . urlencode($userDataJson) . '&state=' . urlencode($state);

            // Return HTML page that will redirect to deep link
            return $this->response->setContentType('text/html')->setBody(
                view('apple_redirect', ['deepLink' => $deepLink])
            );
        } catch (\Exception $e) {
            log_message('error', 'Apple callback error: ' . $e->getMessage());
            $errorLink = 'com.simpleai.app://auth/apple/callback?error=apple_callback_failed';
            return $this->response->setContentType('text/html')->setBody(
                view('apple_redirect', ['deepLink' => $errorLink])
            );
        }
    }

    /**
     * Revoke the current device's refresh token (server-side logout).
     * Requires a valid JWT. Accepts { "refresh_token": "..." } in the body.
     */
    public function logout()
    {
        $userData = $this->checkToken();
        if (!$userData) {
            return $this->respondUnauthorized();
        }

        $data         = $this->request->getJSON(true);
        $refreshToken = $data['refresh_token'] ?? null;

        if ($refreshToken) {
            $this->tokenService->revokeRefreshToken($refreshToken);
        }

        return $this->respondSuccess(null, 'Logged out');
    }

    /**
     * Issue a new access + refresh token pair using a valid refresh token.
     * This endpoint is PUBLIC (no JWT required).
     * Accepts { "refresh_token": "..." } in the body.
     */
    public function refreshToken()
    {
        $data         = $this->request->getJSON(true);
        $rawToken     = $data['refresh_token'] ?? null;

        if (!$rawToken) {
            return $this->respondError('Missing refresh token', 400);
        }

        $result = $this->tokenService->validateAndRotateRefreshToken($rawToken);

        if (!$result) {
            return $this->respondError('Invalid or expired refresh token', 401);
        }

        $user = $this->usersModel->find($result['user_id']);

        if (!$user || !empty($user['deleted_at']) || $user['status'] !== 'active') {
            return $this->respondError('User not found or inactive', 401);
        }

        $newAccessToken = $this->tokenService->generateToken([
            'user_id'         => $user['id'],
            'organization_id' => $user['organization_id'],
            'email'           => $user['email'],
            'role'            => $user['role'],
        ]);

        return $this->respondSuccess([
            'token'         => $newAccessToken,
            'refresh_token' => $result['new_refresh_token'],
        ]);
    }
}
