<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddControlAssignmentToReportIssues extends Migration
{
    public function up()
    {
        $fields = [];
        $existingFields = array_column($this->db->query(
            'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['report_issues']
        )->getResultArray(), 'COLUMN_NAME');

        if (!in_array('control_status', $existingFields, true)) {
            $fields['control_status'] = [
                'type' => 'VARCHAR',
                'constraint' => 20,
                'null' => true,
                'after' => 'status',
            ];
        }

        if (!in_array('assigned_user_id', $existingFields, true)) {
            $fields['assigned_user_id'] = [
                'type' => 'INT',
                'unsigned' => true,
                'null' => true,
                'after' => 'control_status',
            ];
        }

        if ($fields) {
            $this->forge->addColumn('report_issues', $fields);
        }

        $this->db->query(
            'CREATE INDEX idx_issues_assignee_report ON report_issues (assigned_user_id, report_id, deleted_at)'
        );
    }

    public function down()
    {
        $this->db->query('DROP INDEX idx_issues_assignee_report ON report_issues');
        $existingFields = array_column($this->db->query(
            'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['report_issues']
        )->getResultArray(), 'COLUMN_NAME');

        if (in_array('assigned_user_id', $existingFields, true)) {
            $this->forge->dropColumn('report_issues', 'assigned_user_id');
        }

        if (in_array('control_status', $existingFields, true)) {
            $this->forge->dropColumn('report_issues', 'control_status');
        }
    }
}
