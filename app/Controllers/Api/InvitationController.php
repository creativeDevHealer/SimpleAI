<?php

namespace App\Controllers\Api;

use App\Models\UsersModel;
use App\Models\OrganizationModel;
use App\Models\OrganizationRoleModel;
use App\Models\OrganizationInvitationModel;
use App\Services\SubscriptionService;
use App\Services\TokenService;

/**
 * Invitation Controller (public)
 *
 * Handles the employee-facing side of email invitations: previewing an invite
 * by its single-use token and accepting it to create a member account.
 */
class InvitationController extends BaseApiController
{
    protected UsersModel $usersModel;
    protected OrganizationModel $orgModel;
    protected OrganizationRoleModel $roleModel;
    protected OrganizationInvitationModel $inviteModel;
    protected SubscriptionService $subscriptionService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->usersModel  = new UsersModel();
        $this->orgModel    = new OrganizationModel();
        $this->roleModel   = new OrganizationRoleModel();
        $this->inviteModel = new OrganizationInvitationModel();
        $this->subscriptionService = new SubscriptionService();
    }

    /**
     * GET /api/invitations/(:segment)
     * Preview a pending invitation (no auth required).
     */
    public function show($token = null)
    {
        $invite = $this->inviteModel->findValidByToken((string) $token);
        if (!$invite) {
            return $this->respondError('The invitation is invalid or has expired', 404);
        }

        $org  = $this->orgModel->find($invite['organization_id']);
        $role = !empty($invite['organization_role_id']) ? $this->roleModel->find($invite['organization_role_id']) : null;

        // Is there already an account for this email?
        $emailExists = (bool) $this->usersModel->withDeleted()->where('email', $invite['email'])->first();

        return $this->respondSuccess([
            'email'             => $invite['email'],
            'organization_name' => $org['name'] ?? null,
            'role_name'         => $role['name'] ?? null,
            'email_exists'      => $emailExists,
        ]);
    }

    /**
     * POST /api/invitations/(:segment)/accept
     * Body: { password, first_name, last_name }
     * Creates the member account, marks the invite accepted, returns auth tokens.
     */
    public function accept($token = null)
    {
        $invite = $this->inviteModel->findValidByToken((string) $token);
        if (!$invite) {
            return $this->respondError('The invitation is invalid or has expired', 404);
        }

        $data     = $this->request->getJSON(true) ?? [];
        $password = (string) ($data['password'] ?? '');
        if (strlen($password) < 6) {
            return $this->respondError('The password must contain at least 6 characters', 400);
        }

        $email          = strtolower(trim($invite['email']));
        $organizationId = (int) $invite['organization_id'];

        // Keep the one-org-per-user invariant: reject if the email already exists.
        if ($this->usersModel->withDeleted()->where('email', $email)->first()) {
            return $this->respondError('That email address is already registered. Please contact support.', 409);
        }

        $seatError = $this->checkSeatAvailability($organizationId);
        if ($seatError) return $seatError;

        $userId = $this->usersModel->insert([
            'organization_id'      => $organizationId,
            'organization_role_id' => (int) $invite['organization_role_id'] ?: null,
            'uuid'                 => \Ramsey\Uuid\Uuid::uuid4()->toString(),
            'username'             => $email,
            'email'                => $email,
            'password'             => password_hash($password, PASSWORD_DEFAULT),
            'first_name'           => trim($data['first_name'] ?? ''),
            'last_name'            => trim($data['last_name'] ?? ''),
            'role'                 => 'supplier',
            'status'               => 'active',
            'last_login'           => date('Y-m-d H:i:s'),
        ]);

        if (!$userId) {
            return $this->respondError('Account creation failed', 500);
        }

        // Single-use: mark invite accepted.
        $this->inviteModel->update($invite['id'], [
            'status'      => 'accepted',
            'accepted_at' => date('Y-m-d H:i:s'),
        ]);

        $user = $this->usersModel->find($userId);

        $tokenService = new TokenService();
        $jwt = $tokenService->generateToken([
            'user_id'         => $user['id'],
            'organization_id' => $user['organization_id'],
            'email'           => $user['email'],
            'role'            => $user['role'],
        ]);
        $deviceInfo   = $this->request->getHeaderLine('User-Agent');
        $refreshToken = $tokenService->generateRefreshToken((int) $user['id'], $deviceInfo);

        return $this->respondSuccess([
            'token'         => $jwt,
            'refresh_token' => $refreshToken,
            'user'          => [
                'id'              => $user['id'],
                'email'           => $user['email'],
                'organization_id' => $user['organization_id'],
            ],
        ], 'Welcome to the organization');
    }

    /**
     * POST /api/organization/join/(:segment)
     * Accept an invitation as an already-authenticated user.
     * Moves the user into the invited organisation and re-issues JWT tokens.
     */
    public function acceptExisting($token = null)
    {
        $authUser = $this->checkToken();
        if (!$authUser) return $this->respondUnauthorized();

        $invite = $this->inviteModel->findValidByToken((string) $token);
        if (!$invite) {
            return $this->respondError('The invitation is invalid or has expired', 404);
        }

        // The invite must be addressed to the logged-in user's email.
        if (strtolower((string) $authUser->email) !== strtolower($invite['email'])) {
            return $this->respondError('This invitation is not intended for this account', 403);
        }

        $organizationId = (int) $invite['organization_id'];

        $seatError = $this->checkSeatAvailability($organizationId);
        if ($seatError) return $seatError;

        // Move user to the new organisation.
        $this->usersModel->update((int) $authUser->user_id, [
            'organization_id'      => $organizationId,
            'organization_role_id' => (int) $invite['organization_role_id'] ?: null,
        ]);

        // Single-use: mark invite accepted.
        $this->inviteModel->update($invite['id'], [
            'status'      => 'accepted',
            'accepted_at' => date('Y-m-d H:i:s'),
        ]);

        // Re-issue JWT so the new org_id is reflected immediately.
        $updatedUser  = $this->usersModel->find((int) $authUser->user_id);
        $tokenService = new TokenService();
        $newJwt       = $tokenService->generateToken([
            'user_id'         => $updatedUser['id'],
            'organization_id' => $updatedUser['organization_id'],
            'email'           => $updatedUser['email'],
            'role'            => $updatedUser['role'],
        ]);
        $deviceInfo   = $this->request->getHeaderLine('User-Agent');
        $refreshToken = $tokenService->generateRefreshToken((int) $updatedUser['id'], $deviceInfo);

        return $this->respondSuccess([
            'token'         => $newJwt,
            'refresh_token' => $refreshToken,
        ], 'You have joined the organization successfully');
    }

    private function checkSeatAvailability(int $organizationId)
    {
        $plan = $this->subscriptionService->getOrganizationPlan($organizationId);
        $maxEmployees = min(
            OrganizationMembersController::MAX_SEATS,
            max(0, (int) ($plan['max_employees'] ?? 0))
        );

        if ($maxEmployees <= 0) {
            return $this->respondForbidden('The current plan does not include employee management');
        }

        $organization = $this->orgModel->find($organizationId);
        $ownerId = (int) ($organization['owner_id'] ?? 0);
        $members = $this->usersModel
            ->where('organization_id', $organizationId)
            ->where('deleted_at', null);
        if ($ownerId > 0) {
            $members->where('id !=', $ownerId);
        }

        if ($members->countAllResults() >= $maxEmployees) {
            return $this->respondError('The organization has reached its employee limit', 409);
        }

        return null;
    }
}
