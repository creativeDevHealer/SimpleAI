<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Slim Sync — backfill report_uuid + add sync hot-path indexes.
 *
 * 1. Backfills report_issues.report_uuid from reports.id so the sync
 *    JOINs can drop the heavy "OR reports.id = report_issues.report_id"
 *    condition (B3).
 * 2. Adds indexes on the columns hit by the sync delta/pull queries (B6).
 */
class SlimSyncBackfillAndIndexes extends Migration
{
    public function up()
    {
        /** @var \CodeIgniter\Database\BaseConnection $db */
        $db = $this->db;

        // 1) Backfill report_uuid on report_issues from reports.id (OR-JOIN removal)
        if ($db->tableExists('report_issues') && $db->tableExists('reports')) {
            $db->query(
                "UPDATE report_issues ri
                 JOIN reports r ON r.id = ri.report_id
                 SET ri.report_uuid = r.uuid
                 WHERE (ri.report_uuid IS NULL OR ri.report_uuid = '')
                   AND ri.report_id IS NOT NULL"
            );
        }

        // 2) Indexes on sync hot paths
        $this->addIndexIfMissing('report_issues', 'idx_ri_report_uuid', 'report_uuid');
        $this->addIndexIfMissing('report_issues', 'idx_ri_uuid', 'uuid');
        $this->addIndexIfMissing('issue_defects', 'idx_idf_issue_id', 'issue_id');
        $this->addIndexIfMissing('issue_defects', 'idx_idf_uuid', 'uuid');
        $this->addIndexIfMissing('issue_standards', 'idx_ist_issue_id', 'issue_id');
        $this->addIndexIfMissing('issue_standards', 'idx_ist_uuid', 'uuid');
        $this->addIndexIfMissing('issue_images', 'idx_iim_issue_id', 'issue_id');
        $this->addIndexIfMissing('issue_images', 'idx_iim_uuid', 'uuid');
        $this->addIndexIfMissing('standards', 'idx_std_category_created', 'category_uuid, created_at');
    }

    public function down()
    {
        $this->dropIndexIfExists('report_issues', 'idx_ri_report_uuid');
        $this->dropIndexIfExists('report_issues', 'idx_ri_uuid');
        $this->dropIndexIfExists('issue_defects', 'idx_idf_issue_id');
        $this->dropIndexIfExists('issue_defects', 'idx_idf_uuid');
        $this->dropIndexIfExists('issue_standards', 'idx_ist_issue_id');
        $this->dropIndexIfExists('issue_standards', 'idx_ist_uuid');
        $this->dropIndexIfExists('issue_images', 'idx_iim_issue_id');
        $this->dropIndexIfExists('issue_images', 'idx_iim_uuid');
        $this->dropIndexIfExists('standards', 'idx_std_category_created');
    }

    private function addIndexIfMissing(string $table, string $indexName, string $columns): void
    {
        /** @var \CodeIgniter\Database\BaseConnection $db */
        $db = $this->db;
        if (!$db->tableExists($table)) {
            return;
        }

        $existing = $db->query(
            "SHOW INDEX FROM `{$table}` WHERE Key_name = " . $db->escape($indexName)
        )->getResultArray();

        if (empty($existing)) {
            $db->query("CREATE INDEX `{$indexName}` ON `{$table}` ({$columns})");
        }
    }

    private function dropIndexIfExists(string $table, string $indexName): void
    {
        /** @var \CodeIgniter\Database\BaseConnection $db */
        $db = $this->db;
        if (!$db->tableExists($table)) {
            return;
        }

        $existing = $db->query(
            "SHOW INDEX FROM `{$table}` WHERE Key_name = " . $db->escape($indexName)
        )->getResultArray();

        if (!empty($existing)) {
            $db->query("DROP INDEX `{$indexName}` ON `{$table}`");
        }
    }
}
