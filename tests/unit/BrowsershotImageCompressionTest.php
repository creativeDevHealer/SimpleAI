<?php

use App\Services\ReportPdfRenderingService;
use App\Traits\BrowsershotTrait;
use CodeIgniter\Test\CIUnitTestCase;
use Spatie\Browsershot\Browsershot;

final class BrowsershotImageCompressionTest extends CIUnitTestCase
{
    public function testLargeBase64ImageIsResizedAndCompressed(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('GD is required for image compression tests.');
        }

        $sourceImage = imagecreatetruecolor(2400, 1600);
        for ($offset = 0; $offset < 2400; $offset += 20) {
            $color = imagecolorallocate(
                $sourceImage,
                ($offset * 13) % 255,
                ($offset * 29) % 255,
                ($offset * 47) % 255
            );
            imageline($sourceImage, $offset, 0, 2399 - $offset, 1599, $color);
        }

        ob_start();
        imagejpeg($sourceImage, null, 100);
        $sourceBytes = ob_get_clean();
        $sourceImage = null;

        $sourceDataUri = 'data:image/jpeg;base64,' . base64_encode($sourceBytes);
        $compressedDataUri = (new BrowsershotImageCompressionHarness())
            ->compressBase64($sourceDataUri);
        $compressedBytes = base64_decode(explode(',', $compressedDataUri, 2)[1], true);
        $compressedInfo = getimagesizefromstring($compressedBytes);

        $this->assertStringStartsWith('data:image/jpeg;base64,', $compressedDataUri);
        $this->assertLessThanOrEqual(1200, $compressedInfo[0]);
        $this->assertLessThanOrEqual(1200, $compressedInfo[1]);
        $this->assertLessThan(strlen($sourceBytes), strlen($compressedBytes));
    }

    public function testReportImagesAreCompressedOncePerUniquePath(): void
    {
        $service = new ReportPdfRenderingServiceImageHarness();
        $issues = $service->prepareImages([[
            'images' => [
                ['image_path' => 'uploads/reports/shared.jpg'],
                ['image_path' => 'uploads/reports/shared.jpg'],
            ],
            'standards' => [
                ['standard_image' => 'uploads/standards/standard.png'],
            ],
        ]]);

        $this->assertSame(2, $service->compressionCalls);
        $this->assertSame([560, 560, 68], $service->compressionProfiles[0]);
        $this->assertSame([1000, 1000, 75], $service->compressionProfiles[1]);
        $this->assertSame($issues[0]['images'][0]['pdf_src'], $issues[0]['images'][1]['pdf_src']);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $issues[0]['standards'][0]['pdf_src']);
    }

    public function testHeavyPdfUsesDirectFileNavigationAndExtendedProtocolTimeout(): void
    {
        $browsershot = (new BrowsershotImageCompressionHarness())
            ->configure(Browsershot::html('<html><body>Heavy report</body></html>'));
        $command = $browsershot->createPdfCommand();

        $this->assertStringStartsWith('file://', $command['url']);
        $this->assertArrayNotHasKey('contentUrl', $command['options']);
        $this->assertSame(180000, $command['options']['timeout']);
        $this->assertSame(180000, $command['options']['protocolTimeout']);
        $this->assertContains('--no-sandbox', $command['options']['args']);
        $this->assertContains('--disable-dev-shm-usage', $command['options']['args']);
        $this->assertNotContains('----disable-dev-shm-usage', $command['options']['args']);
    }

    public function testPdfErrorsExcludeEmbeddedHtmlPayload(): void
    {
        $embeddedPayload = str_repeat('data:image/jpeg;base64,large-payload', 500);
        $message = 'The command contains ' . $embeddedPayload
            . "\nError Output:\n================\nNavigating frame was detached";

        $summary = (new BrowsershotImageCompressionHarness())->summarizeError($message);

        $this->assertStringNotContainsString('large-payload', $summary);
        $this->assertStringContainsString('Navigating frame was detached', $summary);
    }
}

final class BrowsershotImageCompressionHarness
{
    use BrowsershotTrait;

    public function compressBase64(string $dataUri): string
    {
        return $this->compressBase64ImageForPdf($dataUri);
    }

    public function configure(Browsershot $browsershot): Browsershot
    {
        return $this->configurePdfBrowsershot($browsershot, '<header></header>', '<footer></footer>');
    }

    public function summarizeError(string $message): string
    {
        $method = new ReflectionMethod(self::class, 'summarizePdfGenerationError');

        return $method->invoke($this, $message);
    }
}

final class ReportPdfRenderingServiceImageHarness extends ReportPdfRenderingService
{
    public int $compressionCalls = 0;
    public array $compressionProfiles = [];

    public function __construct()
    {
    }

    public function prepareImages(array $issues): array
    {
        return $this->preparePdfImageSources($issues);
    }

    protected function imageToBase64(
        ?string $imagePath,
        int $maxWidth = 1200,
        int $maxHeight = 1200,
        int $jpegQuality = 78
    ): ?string
    {
        $this->compressionCalls++;
        $this->compressionProfiles[] = [$maxWidth, $maxHeight, $jpegQuality];

        return 'data:image/jpeg;base64,' . base64_encode((string) $imagePath);
    }
}