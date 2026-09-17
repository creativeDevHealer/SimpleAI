<?php

namespace App\Commands;

use App\Services\SampleReportProvisioningService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class ProvisionSampleReports extends BaseCommand
{
    protected $group = 'Reports';
    protected $name = 'sample-reports:provision';
    protected $description = 'Provision the two default sample reports for active organizations';
    protected $usage = 'sample-reports:provision [--seed-templates] [--dry-run] [--organization ID] [--batch-size N]';
    protected $options = [
        '--seed-templates' => 'Create ownerless global templates by cloning the configured existing reports',
        '--dry-run'     => 'Show what would be created without writing data',
        '--organization' => 'Process only one organization ID',
        '--batch-size'  => 'Number of organizations loaded per batch (default: 50)',
    ];

    public function run(array $params)
    {
        $this->loadEnvironmentConfig();

        $dryRun = CLI::getOption('dry-run') !== null;
        $organizationId = (int) (CLI::getOption('organization') ?? 0);
        $batchSize = max(1, min(500, (int) (CLI::getOption('batch-size') ?? 50)));
        $db = Database::connect();
        $service = new SampleReportProvisioningService($db);

        if (CLI::getOption('seed-templates') !== null) {
            $result = $service->seedGlobalTemplates($dryRun);
            CLI::write($dryRun ? 'Global sample template seeding (dry run)' : 'Global sample template seeding', 'yellow');
            foreach ($result['reports'] as $report) {
                $color = ($report['status'] ?? '') === 'failed' ? 'red' : 'green';
                CLI::write(sprintf(
                    'seed=%s source=%s status=%s%s',
                    $report['seed_uuid'] ?? 'unknown',
                    $report['source_uuid'] ?? 'unknown',
                    $report['status'] ?? 'unknown',
                    isset($report['reason']) ? ' reason=' . $report['reason'] : ''
                ), $color);
            }
            CLI::write(sprintf(
                'created=%d would_create=%d skipped=%d failed=%d',
                $result['created'],
                $result['would_create'],
                $result['skipped'],
                $result['failed']
            ), $result['failed'] > 0 ? 'red' : 'green');

            return $result['failed'] > 0 ? EXIT_ERROR : EXIT_SUCCESS;
        }

        $totals = [
            'organizations' => 0,
            'created'       => 0,
            'skipped'       => 0,
            'would_create'  => 0,
            'failed'        => 0,
        ];

        CLI::write($dryRun ? 'Sample report provisioning (dry run)' : 'Sample report provisioning', 'yellow');

        $lastId = 0;
        do {
            $query = $db->table('organizations')
                ->select('id, owner_id, name')
                ->where('deleted_at', null)
                ->where('is_active', 1)
                ->where('owner_id IS NOT NULL')
                ->orderBy('id', 'ASC');

            if ($organizationId > 0) {
                $query->where('id', $organizationId);
            } else {
                $query->where('id >', $lastId)->limit($batchSize);
            }

            $organizations = $query->get()->getResultArray();

            foreach ($organizations as $organization) {
                $orgId = (int) $organization['id'];
                $ownerId = (int) $organization['owner_id'];
                $result = $service->ensureForOrganization($orgId, $ownerId, $dryRun);

                $totals['organizations']++;
                foreach (['created', 'skipped', 'would_create', 'failed'] as $key) {
                    $totals[$key] += $result[$key];
                }

                $color = $result['failed'] > 0 ? 'red' : 'green';
                CLI::write(sprintf(
                    'org=%d owner=%d created=%d would_create=%d skipped=%d failed=%d',
                    $orgId,
                    $ownerId,
                    $result['created'],
                    $result['would_create'],
                    $result['skipped'],
                    $result['failed']
                ), $color);

                foreach ($result['reports'] as $report) {
                    if (($report['status'] ?? '') === 'failed') {
                        CLI::write('  failed: ' . ($report['source_uuid'] ?? 'unknown') . ' - ' . ($report['reason'] ?? 'unknown'), 'red');
                    }
                }

                $lastId = $orgId;
            }

            if ($organizationId > 0) {
                break;
            }
        } while (count($organizations) === $batchSize);

        CLI::newLine();
        CLI::write(sprintf(
            'organizations=%d created=%d would_create=%d skipped=%d failed=%d',
            $totals['organizations'],
            $totals['created'],
            $totals['would_create'],
            $totals['skipped'],
            $totals['failed']
        ), $totals['failed'] > 0 ? 'red' : 'green');

        return $totals['failed'] > 0 ? EXIT_ERROR : EXIT_SUCCESS;
    }

    private function loadEnvironmentConfig(): void
    {
        $environmentFile = str_contains(ROOTPATH, 'dev.') ? '.env.development' : '.env.production';
        if (!is_file(ROOTPATH . $environmentFile)) {
            return;
        }

        $dotenv = \Dotenv\Dotenv::createImmutable(ROOTPATH, $environmentFile);
        $dotenv->safeLoad();
        foreach ($_ENV as $key => $value) {
            putenv("{$key}={$value}");
            $_SERVER[$key] = $value;
        }
    }
}
