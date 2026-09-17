<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds view_profile and view_subscription to the permission catalog.
 *
 * - Appends view_profile + view_subscription to the org_manager system role.
 * - Appends view_profile + view_subscription to the project_manager system role.
 * - Appends view_profile to the employee system role.
 *
 * Org-level fork roles are NOT touched — owners can adjust them via the UI.
 */
class AddViewProfileAndSubscriptionPermissions extends Migration
{
    /** Roles that get the new permissions, keyed by slug. */
    private array $additions = [
        'org_manager'     => ['view_profile', 'view_subscription'],
        'project_manager' => ['view_profile', 'view_subscription'],
        'employee'        => ['view_profile'],
    ];

    public function up()
    {
        foreach ($this->additions as $slug => $newPerms) {
            $row = $this->db->table('organization_roles')
                ->where('slug', $slug)
                ->where('organization_id', null)
                ->get()->getRowArray();

            if (!$row) {
                continue;
            }

            $current = json_decode($row['permissions'] ?? '[]', true) ?: [];
            $merged  = array_values(array_unique(array_merge($current, $newPerms)));

            $this->db->table('organization_roles')
                ->where('id', (int) $row['id'])
                ->update([
                    'permissions' => json_encode($merged),
                    'updated_at'  => date('Y-m-d H:i:s'),
                ]);
        }
    }

    public function down()
    {
        $remove = ['view_profile', 'view_subscription'];

        foreach (array_keys($this->additions) as $slug) {
            $row = $this->db->table('organization_roles')
                ->where('slug', $slug)
                ->where('organization_id', null)
                ->get()->getRowArray();

            if (!$row) {
                continue;
            }

            $current = json_decode($row['permissions'] ?? '[]', true) ?: [];
            $trimmed = array_values(array_diff($current, $remove));

            $this->db->table('organization_roles')
                ->where('id', (int) $row['id'])
                ->update([
                    'permissions' => json_encode($trimmed),
                    'updated_at'  => date('Y-m-d H:i:s'),
                ]);
        }
    }
}
