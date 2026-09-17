<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\SampleReports;
use Ramsey\Uuid\Uuid;

class SampleReportProvisioningService
{
    private BaseConnection $db;
    private SampleReports $config;
    private ReportCloneService $cloneService;

    public function __construct(
        ?BaseConnection $db = null,
        ?SampleReports $config = null,
        ?ReportCloneService $cloneService = null
    ) {
        $this->db = $db ?? Database::connect();
        $this->config = $config ?? config('SampleReports');
        $this->cloneService = $cloneService ?? new ReportCloneService($this->db);
    }

    /**
     * @return array{created: int, skipped: int, would_create: int, failed: int, reports: array<int, array>}
     */
    public function ensureForOrganization(int $organizationId, int $ownerId, bool $dryRun = false): array
    {
        $result = [
            'created'      => 0,
            'skipped'      => 0,
            'would_create' => 0,
            'failed'       => 0,
            'reports'      => [],
        ];

        $owner = $this->db->table('users')
            ->where('id', $ownerId)
            ->where('organization_id', $organizationId)
            ->where('deleted_at', null)
            ->get()
            ->getRowArray();

        if (!$owner) {
            $result['failed'] = count($this->config->templates);
            $result['reports'][] = [
                'status' => 'failed',
                'reason' => 'organization_owner_not_found',
            ];
            return $result;
        }

        foreach ($this->config->templates as $template) {
            $sourceUuid = $template['source_uuid'];
            $identityUuid = $template['identity_uuid'];
            $targetUuid = $this->targetUuidFor($organizationId, $identityUuid);
            $sourceReport = $this->db->table('reports')
                ->where('uuid', $sourceUuid)
                ->where('deleted_at', null)
                ->get()
                ->getRowArray();

            if (!$sourceReport) {
                $result['failed']++;
                $result['reports'][] = [
                    'source_uuid' => $sourceUuid,
                    'target_uuid' => $targetUuid,
                    'status'      => 'failed',
                    'reason'      => 'source_report_not_found',
                ];
                continue;
            }

            if ($sourceReport['user_id'] !== null || $sourceReport['organization_id'] !== null) {
                $result['failed']++;
                $result['reports'][] = [
                    'source_uuid' => $sourceUuid,
                    'target_uuid' => $targetUuid,
                    'status'      => 'failed',
                    'reason'      => 'source_report_not_global',
                ];
                continue;
            }

            $existing = $this->db->table('reports')
                ->where('uuid', $targetUuid)
                ->get()
                ->getRowArray();

            if ($existing) {
                $result['skipped']++;
                $result['reports'][] = [
                    'source_uuid' => $sourceUuid,
                    'target_uuid' => $targetUuid,
                    'status'      => 'skipped',
                    'reason'      => !empty($existing['deleted_at']) ? 'previously_deleted' : 'already_exists',
                ];
                continue;
            }

            if ($dryRun) {
                $result['would_create']++;
                $result['reports'][] = [
                    'source_uuid' => $sourceUuid,
                    'target_uuid' => $targetUuid,
                    'status'      => 'would_create',
                ];
                continue;
            }

            try {
                $created = $this->cloneService->cloneReport(
                    $sourceReport,
                    $organizationId,
                    $ownerId,
                    [
                        'uuid'      => $targetUuid,
                        'title'     => $sourceReport['title'],
                        'file_name' => $sourceReport['file_name'],
                        'status'    => 'draft',
                    ]
                );

                $result['created']++;
                $result['reports'][] = [
                    'source_uuid' => $sourceUuid,
                    'target_uuid' => $targetUuid,
                    'status'      => 'created',
                    'report_id'   => $created['report_id'],
                ];
            } catch (\Throwable $e) {
                $concurrentReport = $this->db->table('reports')
                    ->where('uuid', $targetUuid)
                    ->get()
                    ->getRowArray();
                if ($concurrentReport) {
                    $result['skipped']++;
                    $result['reports'][] = [
                        'source_uuid' => $sourceUuid,
                        'target_uuid' => $targetUuid,
                        'status'      => 'skipped',
                        'reason'      => 'created_concurrently',
                    ];
                    continue;
                }

                $result['failed']++;
                $result['reports'][] = [
                    'source_uuid' => $sourceUuid,
                    'target_uuid' => $targetUuid,
                    'status'      => 'failed',
                    'reason'      => $e->getMessage(),
                ];
                log_message(
                    'error',
                    "[SampleReports] Failed organization={$organizationId} source={$sourceUuid}: {$e->getMessage()}"
                );
            }
        }

        return $result;
    }

    /**
     * @return array{created: int, skipped: int, would_create: int, failed: int, reports: array<int, array>}
     */
    public function seedGlobalTemplates(bool $dryRun = false): array
    {
        $result = [
            'created'      => 0,
            'skipped'      => 0,
            'would_create' => 0,
            'failed'       => 0,
            'reports'      => [],
        ];

        foreach ($this->config->templates as $template) {
            $seedUuid = $template['seed_uuid'];
            $sourceUuid = $template['source_uuid'];
            $existing = $this->db->table('reports')
                ->where('uuid', $sourceUuid)
                ->get()
                ->getRowArray();

            if ($existing) {
                $isValidGlobal = $existing['user_id'] === null
                    && $existing['organization_id'] === null
                    && $existing['deleted_at'] === null;
                if ($isValidGlobal) {
                    $result['skipped']++;
                    $result['reports'][] = [
                        'seed_uuid'   => $seedUuid,
                        'source_uuid' => $sourceUuid,
                        'status'      => 'skipped',
                        'reason'      => 'already_exists',
                    ];
                } else {
                    $result['failed']++;
                    $result['reports'][] = [
                        'seed_uuid'   => $seedUuid,
                        'source_uuid' => $sourceUuid,
                        'status'      => 'failed',
                        'reason'      => 'global_source_uuid_conflict',
                    ];
                }
                continue;
            }

            $seedReport = $this->db->table('reports')
                ->where('uuid', $seedUuid)
                ->where('deleted_at', null)
                ->get()
                ->getRowArray();

            if (!$seedReport) {
                $result['failed']++;
                $result['reports'][] = [
                    'seed_uuid'   => $seedUuid,
                    'source_uuid' => $sourceUuid,
                    'status'      => 'failed',
                    'reason'      => 'seed_report_not_found',
                ];
                continue;
            }

            if ($seedReport['user_id'] === null || $seedReport['organization_id'] === null) {
                $result['failed']++;
                $result['reports'][] = [
                    'seed_uuid'   => $seedUuid,
                    'source_uuid' => $sourceUuid,
                    'status'      => 'failed',
                    'reason'      => 'seed_report_has_no_owner',
                ];
                continue;
            }

            if ($dryRun) {
                $result['would_create']++;
                $result['reports'][] = [
                    'seed_uuid'   => $seedUuid,
                    'source_uuid' => $sourceUuid,
                    'status'      => 'would_create',
                ];
                continue;
            }

            try {
                $created = $this->cloneService->cloneReport(
                    $seedReport,
                    null,
                    null,
                    [
                        'uuid'      => $sourceUuid,
                        'title'     => $seedReport['title'],
                        'file_name' => $seedReport['file_name'],
                        'status'    => $seedReport['status'] ?? 'draft',
                    ]
                );

                $result['created']++;
                $result['reports'][] = [
                    'seed_uuid'   => $seedUuid,
                    'source_uuid' => $sourceUuid,
                    'status'      => 'created',
                    'report_id'   => $created['report_id'],
                ];
            } catch (\Throwable $e) {
                $result['failed']++;
                $result['reports'][] = [
                    'seed_uuid'   => $seedUuid,
                    'source_uuid' => $sourceUuid,
                    'status'      => 'failed',
                    'reason'      => $e->getMessage(),
                ];
                log_message('error', "[SampleReports] Failed seeding source={$sourceUuid}: {$e->getMessage()}");
            }
        }

        return $result;
    }

    public function targetUuidFor(int $organizationId, string $identityUuid): string
    {
        return Uuid::uuid5(
            $this->config->namespaceUuid,
            "organization:{$organizationId}:source:{$identityUuid}"
        )->toString();
    }
}
