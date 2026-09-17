<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Seeds the 3 system-default organization roles and backfills existing data:
 *  - Sets organizations.owner_id to the earliest user of each org.
 *  - Assigns the owner the "org_manager" role and all other members "employee".
 *
 * System roles are global (organization_id = NULL) and read-only.
 */
class SeedAndBackfillOrganizationRoles extends Migration
{
    public function up()
    {
        $now = date('Y-m-d H:i:s');

        // Canonical permission keys (snapshot; source of truth is App\Libraries\Permissions).
        $all = [
            'create_reports',
            'edit_reports',
            'duplicate_reports',
            'send_reports',
            'delete_reports',
            'view_all_reports',
            'view_all_users',
            'invoices',
            'control_header',
            'manage_employees',
            'manage_roles',
        ];

        $projectManager = [
            'create_reports',
            'edit_reports',
            'duplicate_reports',
            'send_reports',
            'delete_reports',
            'view_all_reports',
            'view_all_users',
        ];

        $employee = [
            'create_reports',
            'edit_reports',
            'duplicate_reports',
            'send_reports',
        ];

        $rolesTable = $this->db->table('organization_roles');

        $systemRoles = [
            [
                'slug'              => 'org_manager',
                'name'              => 'מנהל ארגון',
                'permissions'       => json_encode($all),
            ],
            [
                'slug'              => 'project_manager',
                'name'              => 'מנהל פרויקט',
                'permissions'       => json_encode($projectManager),
            ],
            [
                'slug'              => 'employee',
                'name'              => 'עובד',
                'permissions'       => json_encode($employee),
            ],
        ];

        foreach ($systemRoles as $role) {
            $exists = $this->db->table('organization_roles')
                ->where('slug', $role['slug'])
                ->where('organization_id', null)
                ->countAllResults();

            if ($exists === 0) {
                $rolesTable->insert([
                    'organization_id'   => null,
                    'slug'              => $role['slug'],
                    'name'              => $role['name'],
                    'permissions'       => $role['permissions'],
                    'is_system_default' => 1,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
            }
        }

        // Resolve system role ids.
        $ownerRoleId = $this->db->table('organization_roles')
            ->where('slug', 'org_manager')->where('organization_id', null)
            ->get()->getRowArray()['id'] ?? null;

        $employeeRoleId = $this->db->table('organization_roles')
            ->where('slug', 'employee')->where('organization_id', null)
            ->get()->getRowArray()['id'] ?? null;

        if (!$ownerRoleId || !$employeeRoleId) {
            return;
        }

        // Backfill owner_id + role assignment per organization.
        $orgs = $this->db->table('organizations')->select('id')->get()->getResultArray();

        foreach ($orgs as $org) {
            $orgId = (int) $org['id'];

            // Earliest (lowest id) non-deleted user = owner.
            $owner = $this->db->table('users')
                ->where('organization_id', $orgId)
                ->where('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->get(1)
                ->getRowArray();

            if (!$owner) {
                continue;
            }

            $this->db->table('organizations')
                ->where('id', $orgId)
                ->update(['owner_id' => (int) $owner['id']]);

            // Owner gets org_manager role.
            $this->db->table('users')
                ->where('id', (int) $owner['id'])
                ->where('organization_role_id', null)
                ->update(['organization_role_id' => $ownerRoleId]);

            // All other members of the org get the employee role.
            $this->db->table('users')
                ->where('organization_id', $orgId)
                ->where('id !=', (int) $owner['id'])
                ->where('organization_role_id', null)
                ->update(['organization_role_id' => $employeeRoleId]);
        }
    }

    public function down()
    {
        // Unassign roles and clear owner references, then remove system roles.
        $this->db->table('users')->update(['organization_role_id' => null], ['organization_role_id !=' => null]);
        $this->db->table('organizations')->update(['owner_id' => null], ['owner_id !=' => null]);
        $this->db->table('organization_roles')->where('is_system_default', 1)->delete();
    }
}
