<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddOrganizationFolderPermissions extends Migration
{
    private array $additions = [
        'org_manager' => ['manage_folders', 'assign_folders'],
        'project_manager' => ['manage_folders', 'assign_folders'],
        'employee' => ['assign_folders'],
    ];

    public function up()
    {
        foreach ($this->additions as $slug => $newPermissions) {
            $role = $this->systemRole($slug);
            if (!$role) continue;

            $permissions = json_decode($role['permissions'] ?? '[]', true);
            $permissions = is_array($permissions) ? $permissions : [];

            $this->db->table('organization_roles')
                ->where('id', (int) $role['id'])
                ->update([
                    'permissions' => json_encode(array_values(array_unique(array_merge(
                        $permissions,
                        $newPermissions
                    )))),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
        }
    }

    public function down()
    {
        foreach (array_keys($this->additions) as $slug) {
            $role = $this->systemRole($slug);
            if (!$role) continue;

            $permissions = json_decode($role['permissions'] ?? '[]', true);
            $permissions = is_array($permissions) ? $permissions : [];

            $this->db->table('organization_roles')
                ->where('id', (int) $role['id'])
                ->update([
                    'permissions' => json_encode(array_values(array_diff(
                        $permissions,
                        ['manage_folders', 'assign_folders']
                    ))),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
        }
    }

    private function systemRole(string $slug): ?array
    {
        return $this->db->table('organization_roles')
            ->where('slug', $slug)
            ->where('organization_id', null)
            ->get()
            ->getRowArray();
    }
}
