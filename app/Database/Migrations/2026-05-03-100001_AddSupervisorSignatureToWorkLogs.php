<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddSupervisorSignatureToWorkLogs extends Migration
{
    public function up()
    {
        $this->db->query('ALTER TABLE work_logs ADD COLUMN supervisor_signature LONGTEXT NULL AFTER receiver_signature');
    }

    public function down()
    {
        $this->forge->dropColumn('work_logs', 'supervisor_signature');
    }
}
