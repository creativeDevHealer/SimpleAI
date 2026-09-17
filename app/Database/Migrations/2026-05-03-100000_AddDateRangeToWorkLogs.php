<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDateRangeToWorkLogs extends Migration
{
    public function up()
    {
        // Add log_date_from and log_date_to columns after log_date
        $this->db->query('ALTER TABLE work_logs ADD COLUMN log_date_from DATE NULL AFTER log_date');
        $this->db->query('ALTER TABLE work_logs ADD COLUMN log_date_to DATE NULL AFTER log_date_from');

        // Migrate existing log_date values to the new columns
        $this->db->query('UPDATE work_logs SET log_date_from = log_date, log_date_to = log_date WHERE log_date IS NOT NULL AND log_date_from IS NULL');
    }

    public function down()
    {
        $fields = ['log_date_from', 'log_date_to'];
        $this->forge->dropColumn('work_logs', $fields);
    }
}
