<?php

use App\Libraries\Permissions;
use App\Services\DocumentFolderAccessService;
use App\Services\OrganizationFolderFileService;
use App\Services\OrganizationFolderService;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;

final class OrganizationFolderRulesTest extends CIUnitTestCase
{
    public function testDocumentAccessExposesBulkVisibilityFilter(): void
    {
        $this->assertTrue(method_exists(
            DocumentFolderAccessService::class,
            'filterVisibleAssignments'
        ));
    }

    public function testSystemRolePresetsExposeApprovedFolderPermissions(): void
    {
        $presets = Permissions::systemRolePresets();

        $this->assertContains(Permissions::MANAGE_FOLDERS, $presets['org_manager']);
        $this->assertContains(Permissions::ASSIGN_FOLDERS, $presets['org_manager']);
        $this->assertContains(Permissions::MANAGE_FOLDERS, $presets['project_manager']);
        $this->assertContains(Permissions::ASSIGN_FOLDERS, $presets['project_manager']);
        $this->assertNotContains(Permissions::MANAGE_FOLDERS, $presets['employee']);
        $this->assertContains(Permissions::ASSIGN_FOLDERS, $presets['employee']);
    }

    public function testBootstrapAddsOneDefaultFolderWhenLegacyTreeHasNone(): void
    {
        $folders = $this->normalizeBootstrapFolders([[
            'uuid' => '11111111-1111-4111-8111-111111111111',
            'name' => 'Projects',
        ]]);

        $defaults = array_values(array_filter(
            $folders,
            static fn(array $folder): bool => $folder['is_default'] === 1
        ));
        $this->assertCount(1, $defaults);
        $this->assertSame('All reports', $defaults[0]['name']);
    }

    public function testBootstrapRejectsFoldersDeeperThanThreeLevels(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Maximum folder depth reached');

        $this->normalizeBootstrapFolders([
            ['uuid' => '11111111-1111-4111-8111-111111111111', 'name' => 'A'],
            ['uuid' => '22222222-2222-4222-8222-222222222222', 'name' => 'B', 'parent_uuid' => '11111111-1111-4111-8111-111111111111'],
            ['uuid' => '33333333-3333-4333-8333-333333333333', 'name' => 'C', 'parent_uuid' => '22222222-2222-4222-8222-222222222222'],
            ['uuid' => '44444444-4444-4444-8444-444444444444', 'name' => 'D', 'parent_uuid' => '33333333-3333-4333-8333-333333333333'],
        ]);
    }

    public function testFolderPdfLimitIsExactlyThirtyMegabytes(): void
    {
        $this->assertSame(30 * 1024 * 1024, OrganizationFolderFileService::MAX_FILE_SIZE);
    }

    public function testFolderPdfValidationAcceptsPdfSignature(): void
    {
        $file = $this->uploadedFile('%PDF-1.4' . PHP_EOL . '%%EOF', 'document.pdf');

        try {
            $this->validateFolderPdfPayload($file);
            $this->addToAssertionCount(1);
        } finally {
            @unlink($file->getTempName());
        }
    }

    public function testFolderPdfValidationRejectsDisguisedFile(): void
    {
        $file = $this->uploadedFile('not a pdf', 'document.pdf');

        try {
            $this->expectException(DomainException::class);
            $this->validateFolderPdfPayload($file);
        } finally {
            @unlink($file->getTempName());
        }
    }

    public function testFolderPdfValidationRejectsFilesOverThirtyMegabytes(): void
    {
        $file = $this->uploadedFile(
            '%PDF-1.4' . PHP_EOL . '%%EOF',
            'large.pdf',
            OrganizationFolderFileService::MAX_FILE_SIZE + 1
        );

        try {
            $this->expectException(DomainException::class);
            $this->validateFolderPdfPayload($file);
        } finally {
            @unlink($file->getTempName());
        }
    }

    private function normalizeBootstrapFolders(array $folders): array
    {
        $service = (new ReflectionClass(OrganizationFolderService::class))
            ->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(OrganizationFolderService::class, 'normalizeBootstrapFolders');

        return $method->invoke($service, $folders, 'All reports');
    }

    private function uploadedFile(string $content, string $name, ?int $size = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'folder-pdf-');
        file_put_contents($path, $content);

        return new UploadedFile(
            $path,
            $name,
            'application/pdf',
            $size ?? strlen($content),
            UPLOAD_ERR_OK
        );
    }

    private function validateFolderPdfPayload(UploadedFile $file): void
    {
        $service = (new ReflectionClass(OrganizationFolderFileService::class))
            ->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(OrganizationFolderFileService::class, 'assertValidPdfPayload');
        $method->invoke(
            $service,
            $file->getTempName(),
            $file->getClientName(),
            $file->getMimeType(),
            $file->getSize()
        );
    }
}
