<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;

class UserDeletionService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function delete(int $userId, string $mode = 'soft', ?int $replacementOwnerId = null): array
    {
        if (!in_array($mode, ['soft', 'hard'], true)) {
            throw new InvalidArgumentException('Invalid deletion mode');
        }

        $user = $this->db->table('users')->where('id', $userId)->get()->getRowArray();
        if (!$user) {
            throw new RuntimeException('User not found');
        }

        return $mode === 'hard'
                ? $this->hardDelete($user, $replacementOwnerId)
                : $this->softDelete($user, $replacementOwnerId);
    }

            private function softDelete(array $user, ?int $replacementOwnerId): array
    {
        $userId = (int) $user['id'];
        $organizationId = !empty($user['organization_id']) ? (int) $user['organization_id'] : null;
        $deletedAt = date('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            $this->db->table('users')->where('id', $userId)->update([
                'status'     => 'blocked',
                'deleted_at' => $deletedAt,
                'updated_at' => $deletedAt,
            ]);

            $this->transferOrganizationOwnership($organizationId, $userId, $replacementOwnerId);

            foreach ($this->personalContentTables() as $table) {
                $this->softDeleteRows($table, 'user_id', $userId, $deletedAt);
            }

            $this->deleteRows('user_refresh_tokens', 'user_id', $userId);
            $this->deleteRows('firebase_tokens', 'user_id', $userId);

            if ($organizationId && !$this->hasOtherUsers($organizationId, $userId)) {
                $this->softDeleteRows('organizations', 'id', $organizationId, $deletedAt);
            }

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Soft deletion transaction failed');
            }

            $this->db->transCommit();
        } catch (\Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }

        return ['mode' => 'soft', 'deleted_files' => 0];
    }

    private function hardDelete(array $user, ?int $replacementOwnerId): array
    {
        $userId = (int) $user['id'];
        $organizationId = !empty($user['organization_id']) ? (int) $user['organization_id'] : null;
        $deleteOrganization = $organizationId && !$this->hasAnyOtherUsers($organizationId, $userId);
        $filePaths = array_filter([$user['profile_image_url'] ?? null]);

        $this->db->transBegin();

        try {
            $reportIds = $this->idsFor('reports', 'user_id', $userId);
            $issueIds = $this->idsForMany('report_issues', 'report_id', $reportIds);
            $filePaths = array_merge(
                $filePaths,
                $this->columnForMany('issue_images', 'issue_id', $issueIds, ['image_path', 'original_path'])
            );
            $this->deleteMany('issue_defects', 'issue_id', $issueIds);
            $this->deleteMany('issue_standards', 'issue_id', $issueIds);
            $this->deleteMany('issue_images', 'issue_id', $issueIds);
            $this->deleteMany('report_issues', 'report_id', $reportIds);
            $this->deleteMany('report_categories', 'report_id', $reportIds);

            $responseReportIds = $this->idsFor('response_reports', 'user_id', $userId);
            $claimIds = $this->idsForMany('response_claims', 'response_report_id', $responseReportIds);
            $filePaths = array_merge(
                $filePaths,
                $this->columnForMany('response_claims', 'id', $claimIds, ['content_image_path']),
                $this->columnForMany('response_claim_images', 'claim_id', $claimIds, ['image_path', 'original_path']),
                $this->columnForMany('response_reports', 'id', $responseReportIds, ['original_pdf_path'])
            );
            $this->deleteMany('response_claim_standards', 'claim_id', $claimIds);
            $this->deleteMany('response_claim_images', 'claim_id', $claimIds);
            $this->deleteMany('response_claims', 'response_report_id', $responseReportIds);

            $supervisionIds = $this->idsFor('supervision_reports', 'user_id', $userId);
            $filePaths = array_merge(
                $filePaths,
                $this->columnForMany('supervision_report_notes', 'supervision_report_id', $supervisionIds, ['image_path'])
            );
            $this->deleteMany('supervision_report_notes', 'supervision_report_id', $supervisionIds);
            $this->deleteMany('supervision_report_workers', 'supervision_report_id', $supervisionIds);

            $meetingIds = $this->idsFor('meeting_summary_reports', 'user_id', $userId);
            $this->deleteMany('meeting_summary_notes', 'meeting_summary_report_id', $meetingIds);

            $workLogIds = $this->idsFor('work_logs', 'user_id', $userId);
            $filePaths = array_merge(
                $filePaths,
                $this->columnForMany('work_log_notes', 'work_log_id', $workLogIds, ['image_path'])
            );
            $this->deleteMany('work_log_notes', 'work_log_id', $workLogIds);
            $this->deleteMany('work_log_workers', 'work_log_id', $workLogIds);

            $filePaths = array_merge(
                $filePaths,
                $this->columnFor('pdf_records', 'user_id', $userId, ['file_path'])
            );

            foreach ($this->personalContentTables() as $table) {
                $this->deleteRows($table, 'user_id', $userId);
            }
            $this->deleteRows('notifications', 'user_id', $userId);
            $this->deleteRows('firebase_tokens', 'user_id', $userId);
            $this->deleteRows('user_refresh_tokens', 'user_id', $userId);

            if ($this->tableHasField('password_resets', 'email') && !empty($user['email'])) {
                $this->deleteRows('password_resets', 'email', $user['email']);
            }

            if ($organizationId) {
                if ($deleteOrganization) {
                    $filePaths = array_merge($filePaths, $this->organizationFiles($organizationId));
                    foreach ($this->organizationOwnedTables() as $table) {
                        $this->deleteRows($table, 'organization_id', $organizationId);
                    }
                    $this->deleteRows('organizations', 'id', $organizationId);
                } else {
                    $this->transferOrganizationOwnership($organizationId, $userId, $replacementOwnerId);
                    $this->anonymizeOrganizationHistory($userId);
                }
            }

            $this->deleteRows('users', 'id', $userId);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Permanent deletion transaction failed');
            }

            $this->db->transCommit();
        } catch (\Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }

        return [
            'mode'          => 'hard',
            'deleted_files' => $this->deleteFiles($filePaths),
        ];
    }

    private function personalContentTables(): array
    {
        return [
            'reports',
            'response_reports',
            'supervision_reports',
            'meeting_summary_reports',
            'work_logs',
            'stg_reports',
            'my_categories',
            'inspectors',
            'folders',
        ];
    }

    private function organizationOwnedTables(): array
    {
        return [
            'organization_invitations',
            'organization_roles',
            'report_settings',
            'payment_tokens',
            'subscriptions',
            'payment_invoice',
            'payments',
            'pdf_records',
            'reports',
            'response_reports',
            'supervision_reports',
            'meeting_summary_reports',
            'work_logs',
            'stg_reports',
        ];
    }

    private function hasOtherUsers(int $organizationId, int $userId): bool
    {
        return $this->db->table('users')
            ->where('organization_id', $organizationId)
            ->where('id !=', $userId)
            ->where('deleted_at', null)
            ->countAllResults() > 0;
    }

    private function hasAnyOtherUsers(int $organizationId, int $userId): bool
    {
        return $this->db->table('users')
            ->where('organization_id', $organizationId)
            ->where('id !=', $userId)
            ->countAllResults() > 0;
    }

    private function transferOrganizationOwnership(?int $organizationId, int $deletedUserId, ?int $replacementOwnerId): void
    {
        if (!$organizationId || !$this->tableHasField('organizations', 'owner_id')) {
            return;
        }

        $organization = $this->db->table('organizations')
            ->select('owner_id')
            ->where('id', $organizationId)
            ->get()
            ->getRowArray();

        if ((int) ($organization['owner_id'] ?? 0) !== $deletedUserId) {
            return;
        }

        if (!$this->hasOtherUsers($organizationId, $deletedUserId)) {
            $this->db->table('organizations')->where('id', $organizationId)->update(['owner_id' => null]);
            return;
        }

        if (!$replacementOwnerId) {
            throw new InvalidArgumentException('A replacement organization owner is required');
        }

        $replacement = $this->db->table('users')
            ->select('id')
            ->where('id', $replacementOwnerId)
            ->where('organization_id', $organizationId)
            ->where('id !=', $deletedUserId)
            ->where('deleted_at', null)
            ->get(1)
            ->getRowArray();

        if (!$replacement) {
            throw new InvalidArgumentException('Invalid replacement organization owner');
        }

        $this->db->table('organizations')->where('id', $organizationId)->update([
            'owner_id' => $replacement['id'],
        ]);
    }

    private function anonymizeOrganizationHistory(int $userId): void
    {
        foreach (['subscriptions', 'payment_invoice', 'payments'] as $table) {
            if ($this->tableHasField($table, 'user_id')) {
                $this->db->table($table)->where('user_id', $userId)->update(['user_id' => null]);
            }
        }

        if ($this->tableHasField('pdf_records', 'user_id')) {
            $data = ['user_id' => null];
            if ($this->tableHasField('pdf_records', 'file_path')) {
                $data['file_path'] = null;
            }
            $this->db->table('pdf_records')->where('user_id', $userId)->update($data);
        }

        if ($this->tableHasField('organization_invitations', 'invited_by')) {
            $this->db->table('organization_invitations')->where('invited_by', $userId)->update(['invited_by' => null]);
        }
    }

    private function organizationFiles(int $organizationId): array
    {
        $paths = $this->columnFor('organizations', 'id', $organizationId, ['logo']);
        $paths = array_merge($paths, $this->columnFor('pdf_records', 'organization_id', $organizationId, ['file_path']));
        return array_merge($paths, $this->reportFilesForOrganization($organizationId));
    }

    private function reportFilesForOrganization(int $organizationId): array
    {
        $paths = [];
        $reportIds = $this->idsFor('reports', 'organization_id', $organizationId);
        $issueIds = $this->idsForMany('report_issues', 'report_id', $reportIds);
        $paths = array_merge($paths, $this->columnForMany('issue_images', 'issue_id', $issueIds, ['image_path', 'original_path']));

        $responseIds = $this->idsFor('response_reports', 'organization_id', $organizationId);
        $claimIds = $this->idsForMany('response_claims', 'response_report_id', $responseIds);
        return array_merge(
            $paths,
            $this->columnForMany('response_claims', 'id', $claimIds, ['content_image_path']),
            $this->columnForMany('response_claim_images', 'claim_id', $claimIds, ['image_path', 'original_path']),
            $this->columnForMany('response_reports', 'id', $responseIds, ['original_pdf_path'])
        );
    }

    private function softDeleteRows(string $table, string $field, $value, string $deletedAt): void
    {
        if (!$this->tableHasField($table, $field) || !$this->tableHasField($table, 'deleted_at')) {
            return;
        }

        $data = ['deleted_at' => $deletedAt];
        if ($this->tableHasField($table, 'updated_at')) {
            $data['updated_at'] = $deletedAt;
        }
        $this->db->table($table)->where($field, $value)->update($data);
    }

    private function idsFor(string $table, string $field, $value): array
    {
        if (!$this->tableHasField($table, $field)) {
            return [];
        }

        return array_map('intval', array_column(
            $this->db->table($table)->select('id')->where($field, $value)->get()->getResultArray(),
            'id'
        ));
    }

    private function idsForMany(string $table, string $field, array $values): array
    {
        if (!$values || !$this->tableHasField($table, $field)) {
            return [];
        }

        return array_map('intval', array_column(
            $this->db->table($table)->select('id')->whereIn($field, $values)->get()->getResultArray(),
            'id'
        ));
    }

    private function columnFor(string $table, string $field, $value, array $columns): array
    {
        if (!$this->tableHasField($table, $field)) {
            return [];
        }

        $availableColumns = array_values(array_filter($columns, fn ($column) => $this->tableHasField($table, $column)));
        if (!$availableColumns) {
            return [];
        }

        return $this->flattenColumns(
            $this->db->table($table)->select($availableColumns)->where($field, $value)->get()->getResultArray()
        );
    }

    private function columnForMany(string $table, string $field, array $values, array $columns): array
    {
        if (!$values || !$this->tableHasField($table, $field)) {
            return [];
        }

        $availableColumns = array_values(array_filter($columns, fn ($column) => $this->tableHasField($table, $column)));
        if (!$availableColumns) {
            return [];
        }

        return $this->flattenColumns(
            $this->db->table($table)->select($availableColumns)->whereIn($field, $values)->get()->getResultArray()
        );
    }

    private function flattenColumns(array $rows): array
    {
        $values = [];
        foreach ($rows as $row) {
            foreach ($row as $value) {
                if (is_string($value) && $value !== '') {
                    $values[] = $value;
                }
            }
        }
        return $values;
    }

    private function deleteRows(string $table, string $field, $value): void
    {
        if ($this->tableHasField($table, $field)) {
            $this->db->table($table)->where($field, $value)->delete();
        }
    }

    private function deleteMany(string $table, string $field, array $values): void
    {
        if ($values && $this->tableHasField($table, $field)) {
            $this->db->table($table)->whereIn($field, $values)->delete();
        }
    }

    private function tableHasField(string $table, string $field): bool
    {
        return $this->db->tableExists($table) && $this->db->fieldExists($field, $table);
    }

    private function deleteFiles(array $paths): int
    {
        $deleted = 0;
        $roots = array_filter([
            realpath(FCPATH),
            realpath(WRITEPATH),
        ]);

        foreach (array_unique(array_filter($paths)) as $path) {
            $urlPath = parse_url((string) $path, PHP_URL_PATH) ?: (string) $path;
            $relativePath = ltrim(str_replace('\\', '/', $urlPath), '/');
            $candidates = [FCPATH . $relativePath, WRITEPATH . $relativePath];

            foreach ($candidates as $candidate) {
                $realPath = realpath($candidate);
                if (!$realPath || !is_file($realPath)) {
                    continue;
                }

                foreach ($roots as $root) {
                    if (str_starts_with($realPath, $root . DIRECTORY_SEPARATOR) && @unlink($realPath)) {
                        $deleted++;
                        break 2;
                    }
                }
            }
        }

        return $deleted;
    }
}