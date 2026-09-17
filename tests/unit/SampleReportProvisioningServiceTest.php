<?php

use App\Services\SampleReportProvisioningService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\SampleReports;
use Ramsey\Uuid\Uuid;

final class SampleReportProvisioningServiceTest extends CIUnitTestCase
{
    public function testExactlyTwoDistinctTemplateMappingsAreConfigured(): void
    {
        $config = new SampleReports();

        $this->assertCount(2, $config->templates);
        $seedUuids = array_column($config->templates, 'seed_uuid');
        $sourceUuids = array_column($config->templates, 'source_uuid');
        $identityUuids = array_column($config->templates, 'identity_uuid');

        $this->assertCount(2, array_unique($seedUuids));
        $this->assertCount(2, array_unique($sourceUuids));
        $this->assertSame([], array_intersect($seedUuids, $sourceUuids));
        foreach (array_merge($seedUuids, $sourceUuids, $identityUuids) as $uuid) {
            $this->assertTrue(Uuid::isValid($uuid));
        }
        $this->assertSame($seedUuids, $identityUuids);
        $this->assertTrue(Uuid::isValid($config->namespaceUuid));
    }

    public function testTargetUuidIsStableAndScopedByOrganizationAndSource(): void
    {
        $config = new SampleReports();
        $service = (new ReflectionClass(SampleReportProvisioningService::class))
            ->newInstanceWithoutConstructor();
        $configProperty = new ReflectionProperty(SampleReportProvisioningService::class, 'config');
        $configProperty->setValue($service, $config);

        $firstIdentity = $config->templates[0]['identity_uuid'];
        $secondIdentity = $config->templates[1]['identity_uuid'];
        $first = $service->targetUuidFor(101, $firstIdentity);

        $this->assertSame($first, $service->targetUuidFor(101, $firstIdentity));
        $this->assertNotSame($first, $service->targetUuidFor(102, $firstIdentity));
        $this->assertNotSame($first, $service->targetUuidFor(101, $secondIdentity));
        $this->assertTrue(Uuid::isValid($first));
        $this->assertSame(
            '9483e760-d39d-5982-a3b7-30edfc2b7226',
            $service->targetUuidFor(8, $firstIdentity)
        );
    }
}
