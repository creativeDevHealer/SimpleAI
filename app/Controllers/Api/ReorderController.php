<?php

namespace App\Controllers\Api;

use App\Models\ReportModel;
use App\Models\ReportCategoryModel;
use App\Models\IssueModel;
use App\Models\IssueImageModel;
use App\Libraries\Permissions;

/**
 * ReorderController
 *
 * Focused endpoints for drag & drop ordering of report categories, issues and
 * issue images. Persists `display_order` transactionally with a single
 * CASE-based batch UPDATE (no per-row query).
 *
 * Security: every operation is scoped to the authenticated user's organization
 * and (unless the user holds VIEW_ALL_REPORTS) to their own reports. Every
 * submitted UUID must belong to the target parent — cross-tenant / wrong-parent
 * ids are rejected, and the UPDATE is always constrained by the parent id so a
 * client can never touch rows outside its scope.
 *
 * Idempotent: re-sending the same ordered list yields the same result, so an
 * offline sync retry cannot corrupt the order.
 */
class ReorderController extends BaseApiController
{
    protected ReportModel $reportModel;
    protected ReportCategoryModel $categoryModel;
    protected IssueModel $issueModel;
    protected IssueImageModel $imageModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->reportModel   = new ReportModel();
        $this->categoryModel = new ReportCategoryModel();
        $this->issueModel    = new IssueModel();
        $this->imageModel    = new IssueImageModel();
    }

    /**
     * POST /api/reports/{reportUuid}/categories/reorder
     * Body: { "ordered_uuids": ["uuid", ...] }
     */
    public function categories($reportUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden();
        }

        $report = $this->loadOwnedReportByUuid((string) $reportUuid, $user);
        if (!$report) return $this->respondError('Report not found', 404);
        if ($locked = $this->assertNotLocked($report)) return $locked;

        $orderedUuids = $this->extractOrderedUuids();
        if ($orderedUuids === null) return $this->respondError('Invalid list of IDs', 400);

        return $this->applyReorder(
            'report_categories',
            'report_id',
            (int) $report['id'],
            $orderedUuids
        );
    }

    /**
     * POST /api/categories/{categoryUuid}/issues/reorder
     * Body: { "ordered_uuids": ["uuid", ...] }
     */
    public function issues($categoryUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden();
        }

        $category = $this->categoryModel->where('uuid', $categoryUuid)->where('deleted_at', null)->first();
        if (!$category) return $this->respondError('Category not found', 404);

        $report = $this->loadOwnedReportById((int) $category['report_id'], $user);
        if (!$report) return $this->respondForbidden();
        if ($locked = $this->assertNotLocked($report)) return $locked;

        $orderedUuids = $this->extractOrderedUuids();
        if ($orderedUuids === null) return $this->respondError('Invalid list of IDs', 400);

        return $this->applyReorder(
            'report_issues',
            'category_id',
            (int) $category['id'],
            $orderedUuids
        );
    }

    /**
     * POST /api/issues/{issueUuid}/images/reorder
     * Body: { "ordered_uuids": ["uuid", ...] }
     */
    public function images($issueUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden();
        }

        $issue = $this->issueModel->where('uuid', $issueUuid)->first();
        if (!$issue) return $this->respondError('Issue not found', 404);

        $report = $this->loadOwnedReportById((int) $issue['report_id'], $user);
        if (!$report) return $this->respondForbidden();
        if ($locked = $this->assertNotLocked($report)) return $locked;

        $orderedUuids = $this->extractOrderedUuids();
        if ($orderedUuids === null) return $this->respondError('Invalid list of IDs', 400);

        return $this->applyReorder(
            'issue_images',
            'issue_id',
            (int) $issue['id'],
            $orderedUuids
        );
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Load a report by numeric id scoped to the user's organization and (unless
     * VIEW_ALL_REPORTS) ownership.
     */
    private function loadOwnedReportById(int $reportId, $user): ?array
    {
        $q = $this->reportModel->where('organization_id', $user->organization_id);
        if (!$this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS)) {
            $q->where('user_id', $user->user_id);
        }
        return $q->find($reportId);
    }

    /**
     * Load a report by UUID scoped to the user's organization and (unless
     * VIEW_ALL_REPORTS) ownership.
     */
    private function loadOwnedReportByUuid(string $uuid, $user): ?array
    {
        $q = $this->reportModel->where('organization_id', $user->organization_id);
        if (!$this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS)) {
            $q->where('user_id', $user->user_id);
        }
        return $q->where('uuid', $uuid)->first();
    }

    /**
     * Reordering is disabled for locked/signed/finalized reports.
     * Completed reports can still be reordered so the user can regenerate the PDF.
     * Returns a Response when locked, or null when editing is allowed.
     */
    private function assertNotLocked(array $report)
    {
        $status = $report['status'] ?? '';
        if (in_array($status, ['locked', 'signed', 'finalized'], true)) {
            return $this->respondForbidden('The order cannot be changed in a report that has been generated or locked');
        }
        return null;
    }

    /**
     * Parse and normalize the `ordered_uuids` payload.
     * Returns array of non-empty string uuids, or null when the payload is invalid.
     */
    private function extractOrderedUuids(): ?array
    {
        $data = $this->request->getJSON(true);
        $list = $data['ordered_uuids'] ?? $data['ordered_ids'] ?? null;
        if (!is_array($list)) {
            return null;
        }
        $out = [];
        foreach ($list as $v) {
            if (!is_string($v) && !is_numeric($v)) {
                return null;
            }
            $v = trim((string) $v);
            if ($v === '') {
                return null;
            }
            $out[] = $v;
        }
        return $out;
    }

    /**
     * Validate + persist a new order in a single transactional CASE update.
     *
     * @param string $table      report_categories | report_issues | issue_images
     * @param string $parentCol  report_id | category_id | issue_id
     * @param int    $parentId   the owning parent's numeric id
     * @param array  $orderedUuids submitted order (must be a subset of the parent's children)
     */
    private function applyReorder(string $table, string $parentCol, int $parentId, array $orderedUuids)
    {
        $db = \Config\Database::connect();

        // Current, non-deleted children of this parent (source of truth for scope).
        $rows = $db->table($table)
            ->select('uuid')
            ->where($parentCol, $parentId)
            ->where('deleted_at', null)
            ->get()
            ->getResultArray();
        $validUuids = array_column($rows, 'uuid');
        $validSet   = array_flip($validUuids);

        if (empty($orderedUuids)) {
            return $this->respondError('The list of IDs is empty', 400);
        }

        // No duplicates.
        if (count($orderedUuids) !== count(array_unique($orderedUuids))) {
            return $this->respondError('The list of IDs contains duplicates', 400);
        }

        // Every submitted uuid must belong to this parent (no unknown / cross-tenant).
        foreach ($orderedUuids as $u) {
            if (!isset($validSet[$u])) {
                return $this->respondError('The list contains an ID that does not belong to the parent item', 422);
            }
        }

        // Build the final order: submitted first, then any remaining children appended
        // (defensive — keeps concurrently-added rows at the end instead of at 0).
        $submittedSet = array_flip($orderedUuids);
        $finalOrder   = $orderedUuids;
        foreach ($validUuids as $u) {
            if (!isset($submittedSet[$u])) {
                $finalOrder[] = $u;
            }
        }

        // Single CASE-based batch UPDATE inside a transaction.
        $now    = date('Y-m-d H:i:s');
        $cases  = '';
        $params = [];
        foreach ($finalOrder as $i => $u) {
            $cases   .= ' WHEN ? THEN ? ';
            $params[] = $u;
            $params[] = $i;
        }
        $inPlaceholders = implode(',', array_fill(0, count($finalOrder), '?'));
        $sql = "UPDATE `{$table}` "
            . "SET display_order = CASE uuid {$cases} END, updated_at = ? "
            . "WHERE {$parentCol} = ? AND uuid IN ({$inPlaceholders})";
        $bind = array_merge($params, [$now, $parentId], $finalOrder);

        $db->transStart();
        $db->query($sql, $bind);
        $db->transComplete();

        if ($db->transStatus() === false) {
            return $this->respondError('Failed to save the order', 500);
        }

        return $this->respondSuccess(
            ['ordered_uuids' => $finalOrder],
            'Order updated successfully'
        );
    }
}
