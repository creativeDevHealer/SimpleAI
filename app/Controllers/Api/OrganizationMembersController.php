<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Models\UsersModel;
use App\Models\OrganizationModel;
use App\Models\OrganizationRoleModel;
use App\Models\OrganizationInvitationModel;
use App\Services\SubscriptionService;

/**
 * Organization Members Controller
 *
 * Owner-facing employee management: list members, invite by email, create a
 * secondary user directly, update a member's role, and remove members.
 * All mutating actions require the `manage_employees` permission (Owner by default).
 */
class OrganizationMembersController extends BaseApiController
{
    /**
     * Absolute hard ceiling on members (active users + pending invites) per
     * organization, regardless of plan configuration. Defense-in-depth so a
     * mis-configured plan can never grant an unbounded number of seats.
     */
    public const MAX_SEATS = 15;

    protected UsersModel $usersModel;
    protected OrganizationModel $orgModel;
    protected OrganizationRoleModel $roleModel;
    protected OrganizationInvitationModel $inviteModel;
    protected SubscriptionService $subscriptionService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->usersModel        = new UsersModel();
        $this->orgModel          = new OrganizationModel();
        $this->roleModel         = new OrganizationRoleModel();
        $this->inviteModel       = new OrganizationInvitationModel();
        $this->subscriptionService = new SubscriptionService();
    }

    /**
     * GET /api/organization/members/assignable
     * Minimal active-member list for assigning report issues.
     */
    public function assignable()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        if (!$this->userHasPermission($user, Permissions::VIEW_ALL_ISSUES)) {
            return $this->respondForbidden();
        }

        $organizationId = (int) $user->organization_id;
        $organization = $this->orgModel->find($organizationId);
        $ownerId = (int) ($organization['owner_id'] ?? 0);

        $members = $this->usersModel
            ->select('users.id, users.uuid, users.first_name, users.last_name')
            ->join('organization_roles', 'organization_roles.id = users.organization_role_id', 'left')
            ->where('users.organization_id', $organizationId)
            ->where('users.status', 'active')
            ->where('users.deleted_at', null)
            ->groupStart()
            ->where('organization_roles.slug !=', 'org_manager')
            ->orWhere('organization_roles.slug', null)
            ->groupEnd()
            ->orderBy('users.first_name', 'ASC')
            ->orderBy('users.last_name', 'ASC')
            ->findAll();

        if ($ownerId > 0) {
            $members = array_values(array_filter(
                $members,
                static fn(array $member): bool => (int) $member['id'] !== $ownerId
            ));
        }

        foreach ($members as &$member) {
            $member['name'] = trim(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? ''));
        }
        unset($member);

        $members = array_values(array_filter(
            $members,
            static fn(array $member): bool => $member['name'] !== ''
        ));

        return $this->respondSuccess($members);
    }

    /**
     * GET /api/organization/members
     * List active members + pending invitations with seat usage.
     */
    public function index()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        if (
            !$this->userHasPermission($user, Permissions::MANAGE_EMPLOYEES)
        ) {
            return $this->respondForbidden();
        }

        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $organizationId = (int) $user->organization_id;
        $org = $this->orgModel->find($organizationId);
        $ownerId = (int) ($org['owner_id'] ?? 0);

        $members = $this->usersModel
            ->select('users.id, users.uuid, users.first_name, users.last_name, users.email, users.status, users.organization_role_id, users.last_login, users.created_at')
            ->where('organization_id', $organizationId)
            ->where('deleted_at', null)
            ->orderBy('created_at', 'ASC')
            ->findAll();

        // Attach role info + owner flag.
        $roleCache = [];
        foreach ($members as &$m) {
            $roleId = (int) ($m['organization_role_id'] ?? 0);
            if ($roleId && !isset($roleCache[$roleId])) {
                $roleCache[$roleId] = $this->roleModel->find($roleId);
            }
            $role = $roleId ? ($roleCache[$roleId] ?? null) : null;
            $m['role'] = $role ? [
                'id'   => (int) $role['id'],
                'slug' => $role['slug'],
                'name' => $role['name'],
            ] : null;
            $m['is_owner'] = ((int) $m['id'] === $ownerId);
            $m['name'] = trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? ''));
        }
        unset($m);

        $invites = $this->inviteModel
            ->select('id, email, organization_role_id, status, expires_at, created_at')
            ->where('organization_id', $organizationId)
            ->where('status', 'pending')
            ->where('deleted_at', null)
            ->orderBy('created_at', 'DESC')
            ->findAll();

        foreach ($invites as &$inv) {
            $roleId = (int) ($inv['organization_role_id'] ?? 0);
            $role = $roleId ? $this->roleModel->find($roleId) : null;
            $inv['role'] = $role ? ['id' => (int) $role['id'], 'slug' => $role['slug'], 'name' => $role['name']] : null;
        }
        unset($inv);

        // Seats are counted as EMPLOYEES only (the owner never consumes a seat).
        $employeesUsed = count($invites);
        foreach ($members as $m) {
            if (empty($m['is_owner'])) {
                $employeesUsed++;
            }
        }

        $maxEmployees = $this->getMaxEmployees($organizationId);

        return $this->respondSuccess([
            'members'               => $members,
            'invitations'           => $invites,
            'seats_used'            => $employeesUsed,
            'seats_max'             => $maxEmployees,
            'plan_allows_employees' => $maxEmployees > 0,
            'can_add_employees'     => $maxEmployees > 0 && $employeesUsed < $maxEmployees,
        ]);
    }

    /**
     * POST /api/organization/members/invite
     * Body: { email, organization_role_id }
     * Creates a single-use email invitation bound to that email + organization.
     */
    public function invite()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::MANAGE_EMPLOYEES)) {
            return $this->respondForbidden();
        }
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $organizationId = (int) $user->organization_id;
        $data  = $this->request->getJSON(true) ?? [];
        $email = strtolower(trim($data['email'] ?? ''));
        $roleId = (int) ($data['organization_role_id'] ?? 0);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->respondError('Invalid email address', 400);
        }

        $roleError = $this->validateAssignableRole($organizationId, $roleId);
        if ($roleError) return $this->respondError($roleError, 400);

        // Email must not already belong to an active member of this org.
        $existing = $this->usersModel
            ->where('email', $email)
            ->where('organization_id', $organizationId)
            ->where('deleted_at', null)
            ->first();
        if ($existing) {
            return $this->respondError('A user with this email already exists in the organization', 409);
        }

        // Enforce the plan-based employee allowance (a restored seat counts too).
        $seatError = $this->checkSeatAvailability($organizationId);
        if ($seatError) return $seatError;

        // If the email belongs to a soft-deleted member of THIS org, reactivate
        // them directly with the chosen role — no invitation round-trip needed.
        $deletedMember = $this->usersModel->onlyDeleted()
            ->where('email', $email)
            ->where('organization_id', $organizationId)
            ->first();
        if ($deletedMember) {
            $db = \Config\Database::connect();
            $db->table('users')->where('id', (int) $deletedMember['id'])->update([
                'deleted_at'           => null,
                'status'               => 'active',
                'organization_role_id' => $roleId,
                'updated_at'           => date('Y-m-d H:i:s'),
            ]);

            // Close any dangling invitations for this email/org.
            $this->inviteModel
                ->where('organization_id', $organizationId)
                ->where('email', $email)
                ->where('status', 'pending')
                ->set(['status' => 'accepted', 'accepted_at' => date('Y-m-d H:i:s')])
                ->update();

            log_message('info', 'OrganizationMembersController: reactivated member ID=' . $deletedMember['id'] . ' with role=' . $roleId);
            return $this->respondSuccess(['email' => $email, 'reactivated' => true], 'The employee was restored to the organization successfully');
        }

        // Reuse an existing pending invite for the same email, else create one.
        $invite = $this->inviteModel
            ->where('organization_id', $organizationId)
            ->where('email', $email)
            ->where('status', 'pending')
            ->where('deleted_at', null)
            ->first();

        $token     = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+7 days'));

        if ($invite) {
            $this->inviteModel->update($invite['id'], [
                'organization_role_id' => $roleId,
                'token'                => $token,
                'expires_at'           => $expiresAt,
                'invited_by'           => (int) $user->user_id,
            ]);
        } else {
            $this->inviteModel->insert([
                'organization_id'      => $organizationId,
                'organization_role_id' => $roleId,
                'email'                => $email,
                'token'                => $token,
                'status'               => 'pending',
                'invited_by'           => (int) $user->user_id,
                'expires_at'           => $expiresAt,
            ]);
        }

        $this->sendInviteEmail($email, $token, $organizationId, $roleId, $expiresAt);

        return $this->respondSuccess(['email' => $email], 'The invitation was sent successfully');
    }

    /**
     * POST /api/organization/members/create
     * Body: { email, password, first_name, last_name, organization_role_id }
     * Directly creates an active secondary user in the organization.
     */
    public function createDirect()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::MANAGE_EMPLOYEES)) {
            return $this->respondForbidden();
        }
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $organizationId = (int) $user->organization_id;
        $data  = $this->request->getJSON(true) ?? [];
        $email = strtolower(trim($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $roleId = (int) ($data['organization_role_id'] ?? 0);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->respondError('Invalid email address', 400);
        }
        if (strlen($password) < 6) {
            return $this->respondError('The password must contain at least 6 characters', 400);
        }

        $roleError = $this->validateAssignableRole($organizationId, $roleId);
        if ($roleError) return $this->respondError($roleError, 400);

        // Email must be globally unique (users.email is unique).
        $existing = $this->usersModel->withDeleted()->where('email', $email)->first();
        if ($existing) {
            return $this->respondError('A user with this email already exists', 409);
        }

        // Enforce the plan-based employee allowance.
        $seatError = $this->checkSeatAvailability($organizationId);
        if ($seatError) return $seatError;

        $newUserId = $this->usersModel->insert([
            'organization_id'      => $organizationId,
            'organization_role_id' => $roleId,
            'uuid'                 => \Ramsey\Uuid\Uuid::uuid4()->toString(),
            'username'             => $email,
            'email'                => $email,
            'password'             => password_hash($password, PASSWORD_DEFAULT),
            'first_name'           => trim($data['first_name'] ?? ''),
            'last_name'            => trim($data['last_name'] ?? ''),
            'role'                 => 'supplier',
            'status'               => 'active',
        ]);

        if (!$newUserId) {
            return $this->respondError('Failed to create the user', 500);
        }

        return $this->respondSuccess(['id' => $newUserId, 'email' => $email], 'Employee created successfully');
    }

    /**
     * PUT /api/organization/members/(:num)/role
     * Body: { organization_role_id }
     */
    public function updateRole($memberId = null)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::MANAGE_EMPLOYEES)) {
            return $this->respondForbidden();
        }
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $organizationId = (int) $user->organization_id;
        $memberId = (int) $memberId;
        $data = $this->request->getJSON(true) ?? [];
        $roleId = (int) ($data['organization_role_id'] ?? 0);

        $member = $this->getOrgMember($memberId, $organizationId);
        if (!$member) return $this->respondError('Employee not found', 404);

        $org = $this->orgModel->find($organizationId);
        if ((int) ($org['owner_id'] ?? 0) === $memberId) {
            return $this->respondError('The role of the organization owner cannot be changed', 403);
        }

        $roleError = $this->validateAssignableRole($organizationId, $roleId);
        if ($roleError) return $this->respondError($roleError, 400);

        $this->usersModel->update($memberId, ['organization_role_id' => $roleId]);

        return $this->respondSuccess(null, 'Role updated successfully');
    }

    /**
     * DELETE /api/organization/members/(:num)
     * Soft-deletes a member from the organization.
     */
    public function remove($memberId = null)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::MANAGE_EMPLOYEES)) {
            return $this->respondForbidden();
        }
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $organizationId = (int) $user->organization_id;
        $memberId = (int) $memberId;

        if ($memberId === (int) $user->user_id) {
            return $this->respondError('You cannot remove yourself', 403);
        }

        $member = $this->getOrgMember($memberId, $organizationId);
        if (!$member) return $this->respondError('Employee not found', 404);

        $org = $this->orgModel->find($organizationId);
        if ((int) ($org['owner_id'] ?? 0) === $memberId) {
            return $this->respondError('The organization owner cannot be removed', 403);
        }

        $this->usersModel->delete($memberId);

        return $this->respondSuccess(null, 'Employee removed successfully');
    }

    /**
     * POST /api/organization/members/invitations/(:num)/resend
     */
    public function resendInvite($inviteId = null)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::MANAGE_EMPLOYEES)) {
            return $this->respondForbidden();
        }

        $organizationId = (int) $user->organization_id;
        $invite = $this->inviteModel
            ->where('id', (int) $inviteId)
            ->where('organization_id', $organizationId)
            ->where('status', 'pending')
            ->first();

        if (!$invite) return $this->respondError('Invitation not found', 404);

        $token     = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+7 days'));
        $this->inviteModel->update($invite['id'], ['token' => $token, 'expires_at' => $expiresAt]);

        $this->sendInviteEmail($invite['email'], $token, $organizationId, (int) $invite['organization_role_id'], $expiresAt);

        return $this->respondSuccess(null, 'The invitation was resent');
    }

    /**
     * DELETE /api/organization/members/invitations/(:num)
     */
    public function revokeInvite($inviteId = null)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::MANAGE_EMPLOYEES)) {
            return $this->respondForbidden();
        }

        $organizationId = (int) $user->organization_id;
        $invite = $this->inviteModel
            ->where('id', (int) $inviteId)
            ->where('organization_id', $organizationId)
            ->where('status', 'pending')
            ->first();

        if (!$invite) return $this->respondError('Invitation not found', 404);

        $this->inviteModel->update($invite['id'], ['status' => 'revoked']);

        return $this->respondSuccess(null, 'The invitation was cancelled');
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * Number of employee seats the organization's current plan grants (the
     * owner never consumes a seat). 0 = the plan does not include employees.
     * The value is additionally clamped to the absolute MAX_SEATS ceiling as
     * defense against a mis-configured plan.
     */
    private function getMaxEmployees(int $organizationId): int
    {
        $plan = $this->subscriptionService->getOrganizationPlan($organizationId);
        $max = $plan ? (int) ($plan['max_employees'] ?? 0) : 0;

        return max(0, min($max, self::MAX_SEATS));
    }

    /** Employees currently occupying seats: active non-owner users + pending invites. */
    private function employeesUsed(int $organizationId): int
    {
        $org     = $this->orgModel->find($organizationId);
        $ownerId = (int) ($org['owner_id'] ?? 0);

        $builder = $this->usersModel
            ->where('organization_id', $organizationId)
            ->where('deleted_at', null);
        if ($ownerId > 0) {
            $builder->where('id !=', $ownerId);
        }
        $activeEmployees = $builder->countAllResults();

        return $activeEmployees + $this->inviteModel->countPending($organizationId);
    }

    /**
     * Authoritative server-side gate for adding an employee. Returns a Response
     * (403/409) if the plan forbids employees or the seat limit is reached,
     * otherwise null.
     */
    private function checkSeatAvailability(int $organizationId)
    {
        $maxEmployees = $this->getMaxEmployees($organizationId);
        if ($maxEmployees <= 0) {
            return $this->respondForbidden('Your current plan does not include employee management. Upgrade to the Expert plan to add employees.');
        }
        if ($this->employeesUsed($organizationId) >= $maxEmployees) {
            return $this->respondError('You have reached the limit of ' . $maxEmployees . ' employees on your plan', 409);
        }
        return null;
    }

    /** Fetch a non-deleted user that belongs to the given organization. */
    private function getOrgMember(int $memberId, int $organizationId): ?array
    {
        return $this->usersModel
            ->where('id', $memberId)
            ->where('organization_id', $organizationId)
            ->where('deleted_at', null)
            ->first();
    }

    /**
     * Ensure the role id is a valid role for this organization (custom role of
     * the org, or a global system role). Returns an error string or null.
     */
    private function validateAssignableRole(int $organizationId, int $roleId): ?string
    {
        if ($roleId <= 0) {
            return 'Please select a role';
        }
        $role = $this->roleModel->find($roleId);
        if (!$role) {
            return 'Role not found';
        }
        $roleOrg = (int) ($role['organization_id'] ?? 0);
        if ($roleOrg !== 0 && $roleOrg !== $organizationId) {
            return 'The role does not belong to this organization';
        }
        return null;
    }

    private function sendInviteEmail(string $email, string $token, int $organizationId, int $roleId, string $expiresAt): void
    {
        $org  = $this->orgModel->find($organizationId);
        $role = $roleId ? $this->roleModel->find($roleId) : null;

        $inviteUrl = rtrim(base_url(), '/') . '/invite/' . $token;

        $message = view('emails/organization_invite', [
            'organizationName' => $org['name'] ?? 'SimpleAI',
            'roleName'         => $role['name'] ?? '',
            'inviteUrl'        => $inviteUrl,
            'expiresAt'        => date('d/m/Y', strtotime($expiresAt)),
        ]);

        $fromHeader = 'SimpleAI <simple@block-eng.net>';
        $subject    = 'Invitation to join an organization on SimpleAI';

        try {
            $gmailService = new \App\Services\GmailApiService();
            if (!$gmailService->send($fromHeader, $email, $subject, $message)) {
                log_message('error', 'Failed to send organization invite email to: ' . $email);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Organization invite email error: ' . $e->getMessage());
        }
    }
}
