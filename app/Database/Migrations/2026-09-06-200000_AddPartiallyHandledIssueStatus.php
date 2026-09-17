<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPartiallyHandledIssueStatus extends Migration
{
    public function up()
    {
        $this->db->query(
            "ALTER TABLE report_issues MODIFY COLUMN status ENUM('not-display', 'not-relevant', 'not-handled', 'completed', 'partially-handled') NULL DEFAULT 'not-display'"
        );
    }

    public function down()
    {
        $this->db->query(
            "UPDATE report_issues SET status = 'not-handled' WHERE status = 'partially-handled'"
        );
        $this->db->query(
            "ALTER TABLE report_issues MODIFY COLUMN status ENUM('not-display', 'not-relevant', 'not-handled', 'completed') NULL DEFAULT 'not-display'"
        );
    }
}