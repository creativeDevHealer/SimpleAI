<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPdfRecordUserReportIndex extends Migration
{
    private const INDEX_NAME = 'idx_pdf_records_report_user_generated';

    public function up()
    {
        if (!$this->indexExists()) {
            $this->db->query(
                'CREATE INDEX ' . self::INDEX_NAME .
                    ' ON pdf_records (report_id, user_id, generated_at)'
            );
        }
    }

    public function down()
    {
        if ($this->indexExists()) {
            $this->db->query('DROP INDEX ' . self::INDEX_NAME . ' ON pdf_records');
        }
    }

    private function indexExists(): bool
    {
        return (int) $this->db->query(
            'SELECT COUNT(*) AS count
             FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            ['pdf_records', self::INDEX_NAME]
        )->getRowArray()['count'] > 0;
    }
}
