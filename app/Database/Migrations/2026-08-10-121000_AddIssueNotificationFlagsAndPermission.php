<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddIssueNotificationFlagsAndPermission extends Migration
{
    public function up()
    {
        $existingFields = $this->issueFieldNames();
        if (!in_array('assignment_email_queued_at', $existingFields, true)) {
            $this->forge->addColumn('report_issues', [
                'assignment_email_queued_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                    'after' => 'assigned_user_id',
                ],
                'assignment_email_sent_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                    'after' => 'assignment_email_queued_at',
                ],
            ]);
        }

        $roles = $this->db->table('organization_roles')
            ->where('organization_id', null)
            ->whereIn('slug', ['org_manager', 'project_manager'])
            ->get()
            ->getResultArray();

        foreach ($roles as $role) {
            $permissions = json_decode($role['permissions'] ?? '[]', true);
            $permissions = is_array($permissions) ? $permissions : [];
            if (!in_array('view_all_issues', $permissions, true)) {
                $permissions[] = 'view_all_issues';
                $this->db->table('organization_roles')
                    ->where('id', $role['id'])
                    ->update(['permissions' => json_encode(array_values($permissions))]);
            }
        }
    }

    public function down()
    {
        $roles = $this->db->table('organization_roles')
            ->where('organization_id', null)
            ->whereIn('slug', ['org_manager', 'project_manager'])
            ->get()
            ->getResultArray();

        foreach ($roles as $role) {
            $permissions = json_decode($role['permissions'] ?? '[]', true);
            $permissions = is_array($permissions) ? $permissions : [];
            $permissions = array_values(array_diff($permissions, ['view_all_issues']));
            $this->db->table('organization_roles')
                ->where('id', $role['id'])
                ->update(['permissions' => json_encode($permissions)]);
        }

        if (in_array('assignment_email_sent_at', $this->issueFieldNames(), true)) {
            $this->forge->dropColumn('report_issues', [
                'assignment_email_sent_at',
                'assignment_email_queued_at',
            ]);
        }
    }

    private function issueFieldNames(): array
    {
        return array_column($this->db->query(
            'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['report_issues']
        )->getResultArray(), 'COLUMN_NAME');
    }
}
