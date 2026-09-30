<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Ramsey\Uuid\Uuid;

class ReportCloneService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @return array{report_id: int, uuid: string, title: string}
     */
    public function cloneReport(
        array $sourceReport,
        ?int $organizationId,
        ?int $userId,
        array $options = []
    ): array {
        if (empty($sourceReport['id']) || empty($sourceReport['uuid'])) {
            throw new \InvalidArgumentException('Source report is missing id or uuid');
        }

        $targetUuid = $options['uuid'] ?? Uuid::uuid4()->toString();
        $existing = $this->db->table('reports')->where('uuid', $targetUuid)->get()->getRowArray();
        if ($existing) {
            throw new \RuntimeException('Target report UUID already exists: ' . $targetUuid);
        }

        $title = $options['title'] ?? (($sourceReport['title'] ?? 'Report') . ' - Copy');
        $fileName = $options['file_name'] ?? (($sourceReport['file_name'] ?? 'report') . '_copy');
        $status = $options['status'] ?? 'draft';
        $now = date('Y-m-d H:i:s');
        $createdFiles = [];

        if (!$this->db->transBegin()) {
            throw new \RuntimeException('Failed to start report clone transaction');
        }

        try {
            $this->insertOrFail('reports', [
                'uuid'                   => $targetUuid,
                'organization_id'        => $organizationId,
                'user_id'                => $userId,
                'title'                  => $title,
                'file_name'              => $fileName,
                'client_name'            => $sourceReport['client_name'] ?? null,
                'phone'                  => $sourceReport['phone'] ?? null,
                'purpose'                => $sourceReport['purpose'] ?? null,
                'address'                => $sourceReport['address'] ?? null,
                'visit_date'             => $sourceReport['visit_date'] ?? null,
                'revisit_date'           => $sourceReport['revisit_date'] ?? null,
                'editor_name'            => $sourceReport['editor_name'] ?? null,
                'inspector_name'         => $sourceReport['inspector_name'] ?? null,
                'inspector_id'           => $sourceReport['inspector_id'] ?? null,
                'show_inspector_details' => $sourceReport['show_inspector_details'] ?? 0,
                'include_testimony'      => $sourceReport['include_testimony'] ?? 0,
                'testimony_text'         => $sourceReport['testimony_text'] ?? null,
                'structure_description'  => $sourceReport['structure_description'] ?? null,
                'documents_reviewed'     => $sourceReport['documents_reviewed'] ?? null,
                'notes'                  => $sourceReport['notes'] ?? null,
                'client_signature'       => $sourceReport['client_signature'] ?? null,
                'status'                 => $status,
                'synced'                 => 1,
                'created_at'             => $now,
                'updated_at'             => $now,
                'deleted_at'             => null,
            ]);
            $targetReportId = (int) $this->db->insertID();

            $categoryIdMap = $this->cloneCategories(
                (int) $sourceReport['id'],
                $targetReportId,
                $targetUuid,
                $now
            );

            $sourceIssues = $this->db->table('report_issues')
                ->where('report_id', (int) $sourceReport['id'])
                ->where('deleted_at', null)
                ->orderBy('display_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($sourceIssues as $sourceIssue) {
                $targetIssueUuid = Uuid::uuid4()->toString();
                $sourceCategoryId = (int) ($sourceIssue['category_id'] ?? 0);

                $this->insertOrFail('report_issues', [
                    'uuid'            => $targetIssueUuid,
                    'report_id'       => $targetReportId,
                    'report_uuid'     => $targetUuid,
                    'category_id'     => $categoryIdMap[$sourceCategoryId] ?? null,
                    'name'            => $sourceIssue['name'] ?? '',
                    'recommendation'  => $sourceIssue['recommendation'] ?? null,
                    'location'        => $sourceIssue['location'] ?? null,
                    'custom_standard' => $sourceIssue['custom_standard'] ?? null,
                    'has_cost'        => $sourceIssue['has_cost'] ?? 0,
                    'price_per_unit'  => $sourceIssue['price_per_unit'] ?? null,
                    'quantity'        => $sourceIssue['quantity'] ?? null,
                    'unit'            => $sourceIssue['unit'] ?? null,
                    'status'          => $sourceIssue['status'] ?? 'pending',
                    'control_status'  => $sourceIssue['control_status'] ?? 'not-display',
                    'assigned_user_id' => null,
                    'display_order'   => $sourceIssue['display_order'] ?? 0,
                    'is_synced'       => 1,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                    'deleted_at'      => null,
                ]);
                $targetIssueId = (int) $this->db->insertID();

                $this->cloneDefects((int) $sourceIssue['id'], $targetIssueId, $now);
                $this->cloneStandards(
                    (int) $sourceIssue['id'],
                    $targetReportId,
                    $targetIssueId,
                    $now,
                    $createdFiles
                );
                $this->cloneImages(
                    (int) $sourceIssue['id'],
                    $targetReportId,
                    $targetIssueId,
                    $now,
                    $createdFiles
                );
            }

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Database transaction failed while cloning report');
            }

            if (!$this->db->transCommit()) {
                throw new \RuntimeException('Failed to commit report clone transaction');
            }

            return [
                'report_id' => $targetReportId,
                'uuid'      => $targetUuid,
                'title'     => $title,
            ];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            $this->removeCreatedFiles($createdFiles);
            throw $e;
        }
    }

    /**
     * @return array<int, int>
     */
    private function cloneCategories(
        int $sourceReportId,
        int $targetReportId,
        string $targetReportUuid,
        string $now
    ): array {
        $sourceCategories = $this->db->table('report_categories')
            ->where('report_id', $sourceReportId)
            ->where('deleted_at', null)
            ->orderBy('display_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $categoryIdMap = [];
        foreach ($sourceCategories as $sourceCategory) {
            $this->insertOrFail('report_categories', [
                'uuid'          => Uuid::uuid4()->toString(),
                'report_id'     => $targetReportId,
                'report_uuid'   => $targetReportUuid,
                'name'          => $sourceCategory['name'] ?? '',
                'icon'          => $sourceCategory['icon'] ?? null,
                'color'         => $sourceCategory['color'] ?? null,
                'display_order' => $sourceCategory['display_order'] ?? 0,
                'created_at'    => $now,
                'updated_at'    => $now,
                'deleted_at'    => null,
            ]);
            $categoryIdMap[(int) $sourceCategory['id']] = (int) $this->db->insertID();
        }

        return $categoryIdMap;
    }

    private function cloneDefects(int $sourceIssueId, int $targetIssueId, string $now): void
    {
        $sourceDefects = $this->db->table('issue_defects')
            ->where('issue_id', $sourceIssueId)
            ->where('deleted_at', null)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($sourceDefects as $sourceDefect) {
            $this->insertOrFail('issue_defects', [
                'uuid'        => Uuid::uuid4()->toString(),
                'issue_id'    => $targetIssueId,
                'description' => $sourceDefect['description'] ?? '',
                'created_at'  => $now,
                'updated_at'  => $now,
                'deleted_at'  => null,
            ]);
        }
    }

    private function cloneStandards(
        int $sourceIssueId,
        int $targetReportId,
        int $targetIssueId,
        string $now,
        array &$createdFiles
    ): void {
        $sourceStandards = $this->db->table('issue_standards')
            ->where('issue_id', $sourceIssueId)
            ->where('deleted_at', null)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($sourceStandards as $sourceStandard) {
            $targetStandardUuid = Uuid::uuid4()->toString();
            $standardImage = $this->copyAsset(
                $sourceStandard['standard_image'] ?? null,
                $targetReportId,
                $targetIssueId,
                'standards',
                $targetStandardUuid,
                $createdFiles
            );

            $this->insertOrFail('issue_standards', [
                'uuid'           => $targetStandardUuid,
                'issue_id'       => $targetIssueId,
                'standard_uuid'  => $sourceStandard['standard_uuid'] ?? null,
                'standard_image' => $standardImage,
                'created_at'     => $now,
                'updated_at'     => $now,
                'deleted_at'     => null,
            ]);
        }
    }

    private function cloneImages(
        int $sourceIssueId,
        int $targetReportId,
        int $targetIssueId,
        string $now,
        array &$createdFiles
    ): void {
        $sourceImages = $this->db->table('issue_images')
            ->where('issue_id', $sourceIssueId)
            ->where('deleted_at', null)
            ->orderBy('display_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($sourceImages as $sourceImage) {
            $targetImageUuid = Uuid::uuid4()->toString();
            $imagePath = $this->copyAsset(
                $sourceImage['image_path'] ?? null,
                $targetReportId,
                $targetIssueId,
                'images',
                $targetImageUuid,
                $createdFiles
            );
            $originalPath = $this->copyAsset(
                $sourceImage['original_path'] ?? null,
                $targetReportId,
                $targetIssueId,
                'images',
                $targetImageUuid . '_original',
                $createdFiles
            );

            $this->insertOrFail('issue_images', [
                'uuid'          => $targetImageUuid,
                'issue_id'      => $targetIssueId,
                'image_path'    => $imagePath,
                'original_path' => $originalPath,
                'is_edited'     => $sourceImage['is_edited'] ?? 0,
                'image_type'    => $sourceImage['image_type'] ?? 'photo',
                'caption'       => $sourceImage['caption'] ?? null,
                'display_order' => $sourceImage['display_order'] ?? 0,
                'created_at'    => $now,
                'updated_at'    => $now,
                'deleted_at'    => null,
            ]);
        }
    }

    private function copyAsset(
        ?string $sourcePath,
        int $targetReportId,
        int $targetIssueId,
        string $assetType,
        string $targetName,
        array &$createdFiles
    ): ?string {
        if (!$sourcePath) {
            return null;
        }

        if (str_starts_with($sourcePath, 'http://') || str_starts_with($sourcePath, 'https://')) {
            return $sourcePath;
        }

        $normalizedPath = strtok(ltrim($sourcePath, '/'), '?');
        if (!$normalizedPath || !str_starts_with($normalizedPath, 'uploads/')) {
            return null;
        }

        $sourceFullPath = FCPATH . $normalizedPath;
        if (!is_file($sourceFullPath)) {
            log_message('warning', '[ReportCloneService] Missing source asset: ' . $normalizedPath);
            return null;
        }

        $extension = strtolower((string) pathinfo($normalizedPath, PATHINFO_EXTENSION));
        $extension = preg_match('/^[a-z0-9]{1,8}$/', $extension) ? '.' . $extension : '.jpg';
        $targetDirectory = FCPATH . "uploads/reports/{$targetReportId}/issues/{$targetIssueId}/{$assetType}/";

        if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0755, true) && !is_dir($targetDirectory)) {
            throw new \RuntimeException('Failed to create report asset directory');
        }

        $targetFullPath = $targetDirectory . $targetName . $extension;
        if (!copy($sourceFullPath, $targetFullPath)) {
            throw new \RuntimeException('Failed to copy report asset: ' . $normalizedPath);
        }

        $createdFiles[] = $targetFullPath;

        return str_replace(FCPATH, '', $targetFullPath);
    }

    private function insertOrFail(string $table, array $data): void
    {
        if (!$this->db->table($table)->insert($data)) {
            $error = $this->db->error();
            throw new \RuntimeException("Failed to insert into {$table}: " . ($error['message'] ?? 'unknown error'));
        }
    }

    private function removeCreatedFiles(array $createdFiles): void
    {
        foreach (array_reverse($createdFiles) as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
}
