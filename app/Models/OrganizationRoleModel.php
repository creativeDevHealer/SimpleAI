<?php

namespace App\Models;

use CodeIgniter\Model;

class OrganizationRoleModel extends Model
{
    protected $table      = 'organization_roles';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $returnType = 'array';

    protected $allowedFields = [
        'organization_id',
        'slug',
        'name',
        'permissions',
        'is_system_default',
        'created_at',
        'updated_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField   = 'deleted_at';

    /**
     * Roles available to an organization: its own custom roles + the global
     * system-default roles (organization_id IS NULL).
     */
    public function getForOrganization(int $organizationId): array
    {
        // Return org-specific roles (custom + forks) PLUS global system roles
        // whose slug the org has NOT yet forked. This prevents duplicates when
        // a system role has been forked: only the fork is shown, not both.
        $sql = "
            SELECT * FROM organization_roles
            WHERE deleted_at IS NULL
              AND (
                organization_id = ?
                OR (
                  organization_id IS NULL
                  AND (slug IS NULL OR slug NOT IN (
                    SELECT slug FROM organization_roles
                    WHERE organization_id = ? AND deleted_at IS NULL AND slug IS NOT NULL
                  ))
                )
              )
            ORDER BY is_system_default DESC, name ASC
        ";

        return $this->db->query($sql, [$organizationId, $organizationId])->getResultArray();
    }

    /**
     * Fetch a system-default role by its stable slug.
     */
    public function getSystemRole(string $slug): ?array
    {
        return $this->where('slug', $slug)
            ->where('organization_id', null)
            ->first();
    }

    /**
     * Decode the permissions JSON column into an array of keys.
     */
    public function decodePermissions(?array $role): array
    {
        if (!$role) {
            return [];
        }

        $decoded = json_decode($role['permissions'] ?? '[]', true);
        return is_array($decoded) ? $decoded : [];
    }
}
