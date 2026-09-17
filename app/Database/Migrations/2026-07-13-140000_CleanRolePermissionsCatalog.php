<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Clean up stored role permissions after the catalog changes:
 *   - `invoices` and `view_all_users` permissions were removed entirely.
 *   - `manage_roles` became owner-only — it must never live on a stored role
 *     other than the `org_manager` system role (the Owner is governed by the
 *     is_owner flag anyway, so it can be dropped from every stored row).
 *
 * This rewrites the `permissions` JSON of every organization_roles row so no
 * stale/removed keys remain. `org_manager` is left untouched (it is the Owner
 * preset and is never read for non-owners).
 */
class CleanRolePermissionsCatalog extends Migration
{
    public function up()
    {
        $db = $this->db;

        $removeAlways   = ['invoices', 'view_all_users'];
        $removeIfNotOrg = 'manage_roles'; // stripped from every role except org_manager

        $roles = $db->table('organization_roles')
            ->select('id, slug, permissions')
            ->get()->getResultArray();

        foreach ($roles as $role) {
            // Never touch the owner preset.
            if (($role['slug'] ?? '') === 'org_manager') {
                continue;
            }

            $perms = json_decode($role['permissions'] ?? '[]', true);
            if (!is_array($perms)) {
                $perms = [];
            }

            $cleaned = array_values(array_filter(
                $perms,
                static fn($p) => !in_array($p, $removeAlways, true) && $p !== $removeIfNotOrg
            ));

            // Only write when something actually changed.
            if ($cleaned !== $perms) {
                $db->table('organization_roles')
                    ->where('id', (int) $role['id'])
                    ->update(['permissions' => json_encode($cleaned)]);
            }
        }
    }

    public function down()
    {
        // Non-reversible data cleanup — intentionally a no-op.
    }
}
