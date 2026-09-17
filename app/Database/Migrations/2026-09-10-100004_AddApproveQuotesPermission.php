<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds the `approve_quotes` permission (the "manager permission" in
 * simpleai.pdf) to the stored org_manager and project_manager system roles.
 *
 * Holders can finalize a quote that still has unpriced items, override a
 * quantity measured from the drawing, change a locked unit, and edit the
 * organization's price list. The Owner has it implicitly.
 */
class AddApproveQuotesPermission extends Migration
{
    private const PERMISSION = 'approve_quotes';

    public function up()
    {
        $roles = $this->db->table('organization_roles')
            ->select('id, permissions')
            ->whereIn('slug', ['org_manager', 'project_manager'])
            ->get()->getResultArray();

        foreach ($roles as $role) {
            $perms = json_decode($role['permissions'] ?? '[]', true);
            if (!is_array($perms)) {
                $perms = [];
            }
            if (in_array(self::PERMISSION, $perms, true)) {
                continue;
            }
            $perms[] = self::PERMISSION;
            $this->db->table('organization_roles')
                ->where('id', (int) $role['id'])
                ->update(['permissions' => json_encode(array_values($perms))]);
        }
    }

    public function down()
    {
        $roles = $this->db->table('organization_roles')
            ->select('id, permissions')
            ->get()->getResultArray();

        foreach ($roles as $role) {
            $perms = json_decode($role['permissions'] ?? '[]', true);
            if (!is_array($perms) || !in_array(self::PERMISSION, $perms, true)) {
                continue;
            }
            $perms = array_values(array_filter($perms, static fn($p) => $p !== self::PERMISSION));
            $this->db->table('organization_roles')
                ->where('id', (int) $role['id'])
                ->update(['permissions' => json_encode($perms)]);
        }
    }
}
