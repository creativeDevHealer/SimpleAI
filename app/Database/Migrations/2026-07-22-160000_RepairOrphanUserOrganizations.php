<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class RepairOrphanUserOrganizations extends Migration
{
    public function up()
    {
        $db = $this->db;

        $ownerRole = $db->table('organization_roles')
            ->where('slug', 'org_manager')
            ->where('organization_id', null)
            ->get()
            ->getRowArray();

        $orphans = $db->query(
            'SELECT u.*
             FROM users u
             LEFT JOIN organizations o ON o.id = u.organization_id
             WHERE u.deleted_at IS NULL
               AND (u.organization_id IS NULL OR o.id IS NULL)
             ORDER BY u.id ASC'
        )->getResultArray();

        $userOwnedTables = [
            'meeting_summary_reports',
            'payment_invoice',
            'pdf_records',
            'reports',
            'response_reports',
            'stg_reports',
            'subscriptions',
            'supervision_reports',
            'work_logs',
        ];

        foreach ($orphans as $user) {
            $oldOrganizationId = $user['organization_id'];
            $now = date('Y-m-d H:i:s');
            $fullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
            $organizationName = $user['company_name'] ?: ($fullName ?: ($user['email'] ?: 'Organization'));

            $db->transStart();

            $db->table('organizations')->insert([
                'name'        => $organizationName,
                'description' => 'Organization for ' . ($user['email'] ?: ('user ' . $user['id'])),
                'is_active'   => 1,
                'owner_id'    => (int) $user['id'],
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            $organizationId = (int) $db->insertID();

            $userUpdate = ['organization_id' => $organizationId];
            if (!empty($ownerRole['id'])) {
                $userUpdate['organization_role_id'] = (int) $ownerRole['id'];
            }
            $db->table('users')->where('id', (int) $user['id'])->update($userUpdate);

            foreach ($userOwnedTables as $table) {
                if (!$db->tableExists($table)) {
                    continue;
                }

                $builder = $db->table($table)->where('user_id', (int) $user['id']);
                if ($oldOrganizationId === null) {
                    $builder->where('organization_id', null);
                } else {
                    $builder->where('organization_id', $oldOrganizationId);
                }
                $builder->update(['organization_id' => $organizationId]);
            }

            $db->transComplete();
        }
    }

    public function down()
    {
        // Data repair is intentionally irreversible.
    }
}
