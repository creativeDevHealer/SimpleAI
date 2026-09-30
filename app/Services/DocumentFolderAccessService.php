<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;

class DocumentFolderAccessService
{
    private const TYPES = [
        'regular' => 'reports',
        'response' => 'response_reports',
        'worklog' => 'work_logs',
        'supervision' => 'supervision_reports',
        'meeting' => 'meeting_summary_reports',
        'quote' => 'quotes',
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function supportedTypes(): array
    {
        return array_keys(self::TYPES);
    }

    public function assertEditable(
        string $documentType,
        string $documentUuid,
        int $organizationId,
        int $userId,
        bool $canViewAllReports
    ): array {
        $document = $this->findEditable(
            $documentType,
            $documentUuid,
            $organizationId,
            $userId,
            $canViewAllReports
        );
        if (!$document) {
            throw new RuntimeException('Document not found or access denied');
        }

        return $document;
    }

    public function findEditable(
        string $documentType,
        string $documentUuid,
        int $organizationId,
        int $userId,
        bool $canViewAllReports
    ): ?array {
        $table = $this->tableFor($documentType);
        $query = $this->db->table($table)
            ->select('id, uuid, user_id, organization_id')
            ->where('uuid', $documentUuid)
            ->where('organization_id', $organizationId)
            ->where('deleted_at', null);

        $document = $query->get()->getRowArray();
        if ($document && !$canViewAllReports && (int) $document['user_id'] !== $userId) {
            throw new RuntimeException('Document not found or access denied');
        }

        return $document;
    }

    public function getVisibleAssignments(
        int $organizationId,
        int $userId,
        bool $canViewAllReports,
        int $limit = 500,
        int $cursor = 0
    ): array {
        $limit = max(1, min($limit, 500));
        $rows = $this->db->table('document_folder_assignments')
            ->where('organization_id', $organizationId)
            ->where('id >', $cursor)
            ->orderBy('id', 'ASC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        if (!$rows) {
            return [
                'assignments' => [],
                'next_cursor' => $cursor,
                'has_more' => false,
            ];
        }

        $visible = $this->filterVisibleAssignments(
            $rows,
            $organizationId,
            $userId,
            $canViewAllReports
        );
        $nextCursor = (int) $rows[count($rows) - 1]['id'];

        return [
            'assignments' => $visible,
            'next_cursor' => $nextCursor,
            'has_more' => count($rows) === $limit,
        ];
    }

    public function filterVisibleAssignments(
        array $assignments,
        int $organizationId,
        int $userId,
        bool $canViewAllReports
    ): array {
        $visibleByType = [];
        foreach ($this->groupDocumentUuidsByType($assignments) as $type => $uuids) {
            $table = $this->tableFor($type);
            $query = $this->db->table($table)
                ->select('uuid')
                ->where('organization_id', $organizationId)
                ->where('deleted_at', null)
                ->whereIn('uuid', $uuids);

            if (!$canViewAllReports) {
                $query->where('user_id', $userId);
            }

            $visibleByType[$type] = array_fill_keys(
                array_column($query->get()->getResultArray(), 'uuid'),
                true
            );
        }

        return array_values(array_filter(
            $assignments,
            static fn(array $row): bool => isset(
                $visibleByType[$row['document_type']][$row['document_uuid']]
            )
        ));
    }

    private function groupDocumentUuidsByType(array $assignments): array
    {
        $grouped = [];
        foreach ($assignments as $assignment) {
            $type = (string) ($assignment['document_type'] ?? '');
            if (!isset(self::TYPES[$type])) continue;
            $grouped[$type][] = (string) $assignment['document_uuid'];
        }

        foreach ($grouped as $type => $uuids) {
            $grouped[$type] = array_values(array_unique($uuids));
        }

        return $grouped;
    }

    private function tableFor(string $documentType): string
    {
        if (!isset(self::TYPES[$documentType])) {
            throw new InvalidArgumentException('Unsupported document type');
        }

        return self::TYPES[$documentType];
    }
}
