<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Drag & Drop ordering — add display_order to report_categories, report_issues,
 * issue_images and backfill deterministically so existing reports keep their
 * current visible order.
 *
 * Backfill order (preserves the order the app currently renders):
 *   - report_categories : by id ASC within each report
 *   - report_issues     : by id ASC within each category
 *   - issue_images      : by created_at ASC, id ASC within each issue
 *
 * display_order is 0-based (matches DEFAULT 0). Visible numbering (1.1, 1.2 …)
 * is computed dynamically from this order, never stored.
 *
 * NON-BREAKING: old clients that never send display_order keep working; reads
 * fall back to the secondary "id ASC" sort so legacy order is preserved.
 */
class AddDisplayOrderColumns extends Migration
{
    public function up()
    {
        /** @var \CodeIgniter\Database\BaseConnection $db */
        $db = $this->db;

        // ── report_categories ───────────────────────────────────────────────
        if ($db->tableExists('report_categories') && !$db->fieldExists('display_order', 'report_categories')) {
            $this->forge->addColumn('report_categories', [
                'display_order' => [
                    'type'    => 'INT',
                    'null'    => false,
                    'default' => 0,
                    'after'   => 'color',
                ],
            ]);
            // Backfill by id ASC within each report (derived table avoids MySQL error 1093)
            $db->query(
                "UPDATE report_categories c
                 JOIN (
                     SELECT a.id,
                            (SELECT COUNT(*) FROM report_categories b
                             WHERE b.report_id = a.report_id AND b.id < a.id) AS rn
                     FROM report_categories a
                 ) t ON t.id = c.id
                 SET c.display_order = t.rn"
            );
            $this->addIndexIfMissing('report_categories', 'idx_rc_report_order', 'report_id, display_order');
        }

        // ── report_issues ───────────────────────────────────────────────────
        if ($db->tableExists('report_issues') && !$db->fieldExists('display_order', 'report_issues')) {
            $this->forge->addColumn('report_issues', [
                'display_order' => [
                    'type'    => 'INT',
                    'null'    => false,
                    'default' => 0,
                    'after'   => 'status',
                ],
            ]);
            // Backfill by id ASC within each category
            $db->query(
                "UPDATE report_issues i
                 JOIN (
                     SELECT a.id,
                            (SELECT COUNT(*) FROM report_issues b
                             WHERE b.category_id = a.category_id AND b.id < a.id) AS rn
                     FROM report_issues a
                 ) t ON t.id = i.id
                 SET i.display_order = t.rn"
            );
            $this->addIndexIfMissing('report_issues', 'idx_ri_category_order', 'category_id, display_order');
        }

        // ── issue_images ────────────────────────────────────────────────────
        if ($db->tableExists('issue_images') && !$db->fieldExists('display_order', 'issue_images')) {
            $this->forge->addColumn('issue_images', [
                'display_order' => [
                    'type'    => 'INT',
                    'null'    => false,
                    'default' => 0,
                    'after'   => 'caption',
                ],
            ]);
            // Backfill by created_at ASC, id ASC within each issue (current render order)
            $db->query(
                "UPDATE issue_images im
                 JOIN (
                     SELECT a.id,
                            (SELECT COUNT(*) FROM issue_images b
                             WHERE b.issue_id = a.issue_id
                               AND (b.created_at < a.created_at
                                    OR (b.created_at = a.created_at AND b.id < a.id))) AS rn
                     FROM issue_images a
                 ) t ON t.id = im.id
                 SET im.display_order = t.rn"
            );
            $this->addIndexIfMissing('issue_images', 'idx_iim_issue_order', 'issue_id, display_order');
        }
    }

    public function down()
    {
        $this->dropIndexIfExists('report_categories', 'idx_rc_report_order');
        $this->dropIndexIfExists('report_issues', 'idx_ri_category_order');
        $this->dropIndexIfExists('issue_images', 'idx_iim_issue_order');

        /** @var \CodeIgniter\Database\BaseConnection $db */
        $db = $this->db;
        if ($db->fieldExists('display_order', 'report_categories')) {
            $this->forge->dropColumn('report_categories', 'display_order');
        }
        if ($db->fieldExists('display_order', 'report_issues')) {
            $this->forge->dropColumn('report_issues', 'display_order');
        }
        if ($db->fieldExists('display_order', 'issue_images')) {
            $this->forge->dropColumn('issue_images', 'display_order');
        }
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
