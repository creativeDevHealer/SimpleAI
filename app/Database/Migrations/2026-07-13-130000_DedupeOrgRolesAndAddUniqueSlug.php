<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Consolidate duplicate organization-role forks and enforce uniqueness.
 *
 * Historically, editing a system role created a per-organization "fork"
 * (same slug, organization_id set). A race / repeated-edit bug allowed several
 * forks of the same slug to accumulate for one organization, and members could
 * end up assigned to a soft-deleted fork — silently losing all permissions.
 *
 * This migration:
 *   1. Collapses every (organization_id, slug) group to a single canonical row,
 *      re-assigning members off the duplicates and hard-deleting the extras.
 *   2. Re-maps any member still pointing at a soft-deleted / missing role to a
 *      valid role of the same slug (org fork first, else the global system role).
 *   3. Adds a UNIQUE index on (organization_id, slug) so duplicates can never
 *      be created again at the database level.
 */
class DedupeOrgRolesAndAddUniqueSlug extends Migration
{
    public function up()
    {
        $db = $this->db;

        // ---------------------------------------------------------------
        // 1. Consolidate duplicate org-specific forks per (org_id, slug).
        // ---------------------------------------------------------------
        $dupGroups = $db->query(
            "SELECT organization_id, slug, COUNT(*) AS cnt
               FROM organization_roles
              WHERE organization_id IS NOT NULL AND slug IS NOT NULL
              GROUP BY organization_id, slug
             HAVING cnt > 1"
        )->getResultArray();

        foreach ($dupGroups as $group) {
            $orgId = (int) $group['organization_id'];
            $slug  = $group['slug'];

            // Non-deleted first, then newest — the survivor keeps the latest data.
            $rows = $db->table('organization_roles')
                ->where('organization_id', $orgId)
                ->where('slug', $slug)
                ->orderBy('deleted_at IS NULL', 'DESC', false)
                ->orderBy('id', 'DESC')
                ->get()->getResultArray();

            if (count($rows) < 2) {
                continue;
            }

            $canonicalId = (int) $rows[0]['id'];

            // Ensure the survivor is active.
            $db->table('organization_roles')
                ->where('id', $canonicalId)
                ->update(['deleted_at' => null]);

            $siblingIds = [];
            foreach (array_slice($rows, 1) as $r) {
                $siblingIds[] = (int) $r['id'];
            }

            // Move members off the duplicates onto the survivor.
            $db->table('users')
                ->where('organization_id', $orgId)
                ->whereIn('organization_role_id', $siblingIds)
                ->update(['organization_role_id' => $canonicalId]);

            // Hard-delete the duplicates so the UNIQUE index can be created
            // (soft-deleted rows still occupy the (org_id, slug) slot).
            $db->table('organization_roles')->whereIn('id', $siblingIds)->delete();
        }

        // ---------------------------------------------------------------
        // 2. Re-map members pointing at a soft-deleted role to a valid one.
        // ---------------------------------------------------------------
        $orphans = $db->query(
            "SELECT u.id AS user_id, u.organization_id, r.slug AS role_slug
               FROM users u
               JOIN organization_roles r ON r.id = u.organization_role_id
              WHERE u.organization_role_id IS NOT NULL
                AND r.deleted_at IS NOT NULL"
        )->getResultArray();

        foreach ($orphans as $orphan) {
            $orgId = (int) $orphan['organization_id'];
            $slug  = $orphan['role_slug'];
            $newRoleId = null;

            if ($slug !== null && $slug !== '') {
                // Prefer the organization's active fork of the same slug.
                $fork = $db->table('organization_roles')
                    ->where('organization_id', $orgId)
                    ->where('slug', $slug)
                    ->where('deleted_at', null)
                    ->get()->getRowArray();
                if ($fork) {
                    $newRoleId = (int) $fork['id'];
                }

                // Else fall back to the global system role of the same slug.
                if (!$newRoleId) {
                    $sys = $db->table('organization_roles')
                        ->where('organization_id', null)
                        ->where('slug', $slug)
                        ->where('deleted_at', null)
                        ->get()->getRowArray();
                    if ($sys) {
                        $newRoleId = (int) $sys['id'];
                    }
                }
            }

            $db->table('users')
                ->where('id', (int) $orphan['user_id'])
                ->update(['organization_role_id' => $newRoleId]);
        }

        // ---------------------------------------------------------------
        // 3. Enforce uniqueness of (organization_id, slug) going forward.
        //    NULL organization_id (global system roles) and NULL slug
        //    (custom roles) are treated as distinct by MySQL, so multiple
        //    custom roles per org remain allowed.
        // ---------------------------------------------------------------
        $indexExists = $db->query(
            "SELECT COUNT(1) AS c
               FROM information_schema.statistics
              WHERE table_schema = DATABASE()
                AND table_name = 'organization_roles'
                AND index_name = 'uniq_org_slug'"
        )->getRow()->c ?? 0;

        if (!$indexExists) {
            $db->query('ALTER TABLE organization_roles ADD UNIQUE INDEX uniq_org_slug (organization_id, slug)');
        }
    }

    public function down()
    {
        $this->db->query('ALTER TABLE organization_roles DROP INDEX uniq_org_slug');
    }
}
