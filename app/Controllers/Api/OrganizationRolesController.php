<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Models\UsersModel;
use App\Models\OrganizationRoleModel;
use App\Services\WebSocketService;

/**
 * Organization Roles Controller
 *
 * Owner-facing management of custom roles (Mor's model): the Owner defines named
 * roles with a chosen set of permissions and assigns them to employees.
 * System-default roles are read-only. Requires the `manage_roles` permission.
 */
class OrganizationRolesController extends BaseApiController
{
    protected OrganizationRoleModel $roleModel;
    protected UsersModel $usersModel;
    protected WebSocketService $wsService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->roleModel  = new OrganizationRoleModel();
        $this->usersModel = new UsersModel();
        $this->wsService  = new WebSocketService();
    }

    /**
     * GET /api/organization/roles
     * List the organization's roles (system + custom) and the permission catalog.
     */
    public function index()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        // Any member who can manage employees or roles may read the role list
        // (needed to populate role pickers). Fall back to manage_roles.
        if (
            !$this->userHasPermission($user, Permissions::MANAGE_ROLES)
            && !$this->userHasPermission($user, Permissions::MANAGE_EMPLOYEES)
        ) {
            return $this->respondForbidden();
        }

        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $roles = $this->roleModel->getForOrganization((int) $user->organization_id);
        foreach ($roles as &$role) {
            $role['permissions'] = $this->roleModel->decodePermissions($role);
            $role['is_system_default'] = (int) $role['is_system_default'];
        }
        unset($role);

        return $this->respondSuccess([
            'roles'                 => $roles,
            'available_permissions' => Permissions::assignable(),
        ]);
    }

    /**
     * POST /api/organization/roles
     * Body: { name, permissions: string[] }
     */
    public function create()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::MANAGE_ROLES)) {
            return $this->respondForbidden();
        }
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $data = $this->request->getJSON(true) ?? [];
        $name = trim($data['name'] ?? '');
        if ($name === '') {
            return $this->respondError('Please enter a role name', 400);
        }

        $permissions = Permissions::sanitize($data['permissions'] ?? []);

        $id = $this->roleModel->insert([
            'organization_id'   => (int) $user->organization_id,
            'slug'              => null,
            'name'              => $name,
            'permissions'       => json_encode($permissions),
            'is_system_default' => 0,
        ]);

        if (!$id) {
            return $this->respondError('Failed to create the role', 500);
        }

        return $this->respondSuccess(['id' => $id], 'Role created successfully');
    }

    /**
     * PUT /api/organization/roles/(:num)
     * Body: { name?, permissions?: string[] }
     *
     * System roles cannot be edited globally, but an org owner can customise
     * them by creating a single org-specific fork (same slug, organization_id set).
     * All org members who held the global role — or any stale duplicate fork —
     * are transparently re-assigned to that one canonical fork.
     */
    public function update($id = null)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::MANAGE_ROLES)) {
            return $this->respondForbidden();
        }
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $organizationId = (int) $user->organization_id;

        // Include soft-deleted so a stale reference still resolves to its slug.
        $target = $this->roleModel->withDeleted()->find((int) $id);
        if (!$target) {
            return $this->respondError('Role not found', 404);
        }

        // The owner role is immutable (owners are governed by the is_owner flag).
        if (($target['slug'] ?? '') === 'org_manager') {
            return $this->respondError('The organization manager role cannot be edited', 403);
        }

        // Ownership guard: an org-specific role must belong to the caller's org.
        $targetOrg = (int) ($target['organization_id'] ?? 0);
        if ($targetOrg !== 0 && $targetOrg !== $organizationId) {
            return $this->respondError('The role does not belong to this organization', 403);
        }

        $data = $this->request->getJSON(true) ?? [];

        $newName = array_key_exists('name', $data) ? trim((string) ($data['name'] ?? '')) : null;
        if ($newName === '') {
            return $this->respondError('Please enter a role name', 400);
        }
        $newPermissions = array_key_exists('permissions', $data)
            ? Permissions::sanitize($data['permissions'])
            : null;

        $isSystem = (int) ($target['is_system_default'] ?? 0) === 1 || empty($target['organization_id']);

        // Editing a global system role → resolve/create the org's single canonical fork.
        if ($isSystem) {
            $forkId = $this->resolveOrgFork($organizationId, $target, $newName, $newPermissions);
            if ($forkId === null) {
                return $this->respondError('Failed to update the role', 500);
            }
            if ($newPermissions !== null) {
                $this->broadcastPermissionsUpdated($organizationId, $forkId);
            }
            return $this->respondSuccess(['id' => $forkId], 'Role updated successfully');
        }

        // Regular org-owned custom role — update in place.
        $update = [];
        if ($newName !== null)        $update['name']        = $newName;
        if ($newPermissions !== null) $update['permissions'] = json_encode($newPermissions);
        if (!empty($update)) {
            $this->roleModel->update((int) $id, $update);
        }
        if ($newPermissions !== null) {
            $this->broadcastPermissionsUpdated($organizationId, (int) $id);
        }

        return $this->respondSuccess(['id' => (int) $id], 'Role updated successfully');
    }

    /**
     * Broadcast permissions_updated WebSocket event to all org users with the given role.
     * Non-blocking (fire-and-forget via HTTP to ws-server).
     */
    private function broadcastPermissionsUpdated(int $organizationId, int $roleId): void
    {
        try {
            $db = \Config\Database::connect();
            $rows = $db->table('users')
                ->select('id')
                ->where('organization_id', $organizationId)
                ->where('organization_role_id', $roleId)
                ->where('deleted_at IS NULL')
                ->get()->getResultArray();

            $userIds = array_column($rows, 'id');
            if (empty($userIds)) return;

            $this->wsService->send($userIds, 'permissions_updated', []);
        } catch (\Throwable $e) {
            log_message('error', '[OrganizationRolesController] broadcastPermissionsUpdated error: ' . $e->getMessage());
        }
    }

    /**
     * Resolve the organization's single canonical fork of a system role,
     * creating it if missing and consolidating any duplicates. Members holding
     * the global system role or any sibling fork (including soft-deleted ones)
     * are re-assigned to the canonical fork. Runs in a transaction.
     *
     * @param int         $organizationId
     * @param array       $systemRole     The global system role row being edited.
     * @param string|null $newName        New name, or null to keep existing.
     * @param array|null  $newPermissions Sanitized permission keys, or null to keep.
     * @return int|null   Canonical fork id, or null on failure.
     */
    private function resolveOrgFork(int $organizationId, array $systemRole, ?string $newName, ?array $newPermissions): ?int
    {
        $slug = $systemRole['slug'] ?? null;
        if ($slug === null || $slug === '') {
            return null; // system roles always carry a stable slug
        }

        $db     = \Config\Database::connect();
        $now    = date('Y-m-d H:i:s');
        $rolesT = $db->table('organization_roles');
        $usersT = $db->table('users');

        $name        = $newName ?? ($systemRole['name'] ?? $slug);
        $permissions = $newPermissions ?? Permissions::sanitize(
            json_decode($systemRole['permissions'] ?? '[]', true) ?: []
        );

        $db->transStart();

        // Every fork of this slug for the org (raw builder → includes soft-deleted).
        $forks = $rolesT
            ->where('organization_id', $organizationId)
            ->where('slug', $slug)
            ->orderBy('id', 'ASC')
            ->get()->getResultArray();

        if (empty($forks)) {
            $rolesT->insert([
                'organization_id'   => $organizationId,
                'slug'              => $slug,
                'name'              => $name,
                'permissions'       => json_encode($permissions),
                'is_system_default' => 0,
                'created_at'        => $now,
                'updated_at'        => $now,
                'deleted_at'        => null,
            ]);
            $canonicalId = (int) $db->insertID();
            $siblingIds  = [];
        } else {
            $canonicalId = (int) $forks[0]['id'];
            $db->table('organization_roles')
                ->where('id', $canonicalId)
                ->update([
                    'name'        => $name,
                    'permissions' => json_encode($permissions),
                    'deleted_at'  => null,
                    'updated_at'  => $now,
                ]);
            $siblingIds = array_map(
                static fn($r) => (int) $r['id'],
                array_slice($forks, 1)
            );
        }

        // Collect every role id members might still point at: the global system
        // role plus any stale sibling forks.
        $fromIds = $siblingIds;
        if ((int) ($systemRole['is_system_default'] ?? 0) === 1) {
            $fromIds[] = (int) $systemRole['id'];
        }
        $fromIds = array_values(array_filter(
            array_unique($fromIds),
            static fn($v) => $v !== $canonicalId
        ));

        if (!empty($fromIds)) {
            $usersT
                ->where('organization_id', $organizationId)
                ->whereIn('organization_role_id', $fromIds)
                ->update(['organization_role_id' => $canonicalId]);
        }

        // Retire stale sibling forks so only the canonical row survives.
        foreach ($siblingIds as $sid) {
            if ($sid !== $canonicalId) {
                $db->table('organization_roles')
                    ->where('id', $sid)
                    ->update(['deleted_at' => $now, 'slug' => null]);
            }
        }

        $db->transComplete();

        return $db->transStatus() === false ? null : $canonicalId;
    }

    /**
     * DELETE /api/organization/roles/(:num)
     */
    public function delete($id = null)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::MANAGE_ROLES)) {
            return $this->respondForbidden();
        }
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $role = $this->ownedRole((int) $id, (int) $user->organization_id);
        if ($role === 'not_found') return $this->respondError('Role not found', 404);
        if ($role === 'system')    return $this->respondError('A system role cannot be deleted', 403);

        // Block deletion while the role is still assigned to members.
        $assigned = $this->usersModel
            ->where('organization_role_id', (int) $id)
            ->where('deleted_at', null)
            ->countAllResults();
        if ($assigned > 0) {
            return $this->respondError('A role that is assigned to employees cannot be deleted', 409);
        }

        $this->roleModel->delete((int) $id);

        return $this->respondSuccess(null, 'Role deleted successfully');
    }

    /**
     * Resolve a custom role owned by the organization.
     * @return array|string The role array, or 'not_found' / 'system'.
     */
    private function ownedRole(int $id, int $organizationId)
    {
        $role = $this->roleModel->find($id);
        if (!$role) return 'not_found';
        if ((int) $role['is_system_default'] === 1 || empty($role['organization_id'])) return 'system';
        if ((int) $role['organization_id'] !== $organizationId) return 'not_found';
        return $role;
    }
}
