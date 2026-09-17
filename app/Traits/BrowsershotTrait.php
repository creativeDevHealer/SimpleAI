<?php

namespace App\Traits;

use Spatie\Browsershot\Browsershot;

/**
 * BrowsershotTrait
 *
 * שיתוף לוגיקת יצירת PDF באמצעות Browsershot בין קונטרולרים שונים.
 * משמש ב-PdfController וב-ResponseReportController.
 */
trait BrowsershotTrait
{
    private const PDF_IMAGE_MAX_WIDTH = 1200;
    private const PDF_IMAGE_MAX_HEIGHT = 1200;
    private const PDF_IMAGE_JPEG_QUALITY = 78;

    // =========================================================================
    // פונקציות עזר - תמונות
    // =========================================================================

    /**
     * המרת תמונה ל-Base64 (עבור PDF)
     */
    protected function imageToBase64(
        ?string $imagePath,
        int $maxWidth = self::PDF_IMAGE_MAX_WIDTH,
        int $maxHeight = self::PDF_IMAGE_MAX_HEIGHT,
        int $jpegQuality = self::PDF_IMAGE_JPEG_QUALITY
    ): ?string
    {
        if (empty($imagePath)) {
            return null;
        }

        if (str_starts_with($imagePath, 'data:image/')) {
            return $this->compressBase64ImageForPdf($imagePath, $maxWidth, $maxHeight, $jpegQuality);
        }

        $fullPath = str_starts_with($imagePath, '/')
            ? FCPATH . ltrim($imagePath, '/')
            : FCPATH . $imagePath;

        if (!file_exists($fullPath)) {
            return null;
        }

        $compressedImage = $this->compressImageForPdf($fullPath, $maxWidth, $maxHeight, $jpegQuality);
        if (!$compressedImage) {
            $type = pathinfo($fullPath, PATHINFO_EXTENSION);
            $data = file_get_contents($fullPath);
            return 'data:image/' . $type . ';base64,' . base64_encode($data);
        }

        return $compressedImage;
    }

    /**
     * כיווץ תמונה (מנתיב קובץ) לפני שימוש ב-PDF
     */
    protected function compressImageForPdf(
        string $imagePath,
        int $maxWidth = self::PDF_IMAGE_MAX_WIDTH,
        int $maxHeight = self::PDF_IMAGE_MAX_HEIGHT,
        int $jpegQuality = self::PDF_IMAGE_JPEG_QUALITY
    ): ?string
    {
        $image = null;

        try {
            if (!extension_loaded('gd')) {
                log_message('warning', 'GD library not loaded, skipping image compression');
                return null;
            }

            $imageInfo = @getimagesize($imagePath);
            if (!$imageInfo) {
                return null;
            }

            $image = match ($imageInfo['mime']) {
                'image/jpeg' => @imagecreatefromjpeg($imagePath),
                'image/png'  => @imagecreatefrompng($imagePath),
                'image/gif'  => @imagecreatefromgif($imagePath),
                'image/webp' => @imagecreatefromwebp($imagePath),
                default      => null
            };

            if (!$image) {
                return null;
            }

            return $this->compressGdImageForPdf(
                $image,
                (int) filesize($imagePath),
                'File',
                $maxWidth,
                $maxHeight,
                $jpegQuality
            );
        } catch (\Throwable $e) {
            log_message('error', 'Image compression failed: ' . $e->getMessage());
            return null;
        } finally {
            $image = null;
        }
    }

    /**
     * כיווץ תמונת Base64 לפני שימוש ב-PDF
     */
    protected function compressBase64ImageForPdf(
        string $base64Image,
        int $maxWidth = self::PDF_IMAGE_MAX_WIDTH,
        int $maxHeight = self::PDF_IMAGE_MAX_HEIGHT,
        int $jpegQuality = self::PDF_IMAGE_JPEG_QUALITY
    ): string
    {
        $image = null;

        try {
            if (!extension_loaded('gd')) {
                return $base64Image;
            }

            $parts = explode(',', $base64Image, 2);
            if (count($parts) !== 2 || !preg_match('/^data:image\/(?:jpeg|png|gif|webp);base64$/i', $parts[0])) {
                return $base64Image;
            }

            $imageData = base64_decode($parts[1], true);
            if ($imageData === false || $imageData === '') {
                return $base64Image;
            }

            $image = @imagecreatefromstring($imageData);
            if (!$image) {
                return $base64Image;
            }

            return $this->compressGdImageForPdf(
                $image,
                strlen($imageData),
                'Base64',
                $maxWidth,
                $maxHeight,
                $jpegQuality
            ) ?? $base64Image;
        } catch (\Throwable $e) {
            log_message('error', 'Base64 image compression failed: ' . $e->getMessage());
            return $base64Image;
        } finally {
            $image = null;
        }
    }

    /**
     * מקטין תמונת GD לגודל הדפסה סביר ומחזיר JPEG מכווץ.
     */
    private function compressGdImageForPdf(
        \GdImage $image,
        int $originalBytes,
        string $source,
        int $maxWidth,
        int $maxHeight,
        int $jpegQuality
    ): ?string
    {
        $originalWidth = imagesx($image);
        $originalHeight = imagesy($image);
        $scale = min(
            1,
            $maxWidth / $originalWidth,
            $maxHeight / $originalHeight
        );
        $newWidth = max(1, (int) round($originalWidth * $scale));
        $newHeight = max(1, (int) round($originalHeight * $scale));
        $resized = $newWidth !== $originalWidth || $newHeight !== $originalHeight;

        $compressedImage = imagecreatetruecolor($newWidth, $newHeight);
        if (!$compressedImage) {
            return null;
        }

        try {
            $white = imagecolorallocate($compressedImage, 255, 255, 255);
            imagefill($compressedImage, 0, 0, $white);
            imagealphablending($compressedImage, true);
            imagecopyresampled(
                $compressedImage,
                $image,
                0,
                0,
                0,
                0,
                $newWidth,
                $newHeight,
                $originalWidth,
                $originalHeight
            );

            ob_start();
            imagejpeg($compressedImage, null, $jpegQuality);
            $compressedData = ob_get_clean();

            if (!is_string($compressedData) || $compressedData === '') {
                return null;
            }

            if (!$resized && $originalBytes > 0 && strlen($compressedData) >= $originalBytes) {
                return null;
            }

            $savedPercent = $originalBytes > 0
                ? round((1 - strlen($compressedData) / $originalBytes) * 100, 1)
                : 0;
            log_message(
                'info',
                "{$source} image compressed for PDF: {$originalWidth}x{$originalHeight} -> "
                    . "{$newWidth}x{$newHeight}, {$savedPercent}% smaller"
            );

            return 'data:image/jpeg;base64,' . base64_encode($compressedData);
        } finally {
            $compressedImage = null;
        }
    }

    /**
     * כיווץ לוגו לשימוש ב-header של PDF
     * מקטין ל-400x160px מקסימום, איכות 70%
     */
    protected function compressLogoForHeader(string $imagePath): ?string
    {
        try {
            if (!extension_loaded('gd')) {
                return null;
            }

            $imageInfo = getimagesize($imagePath);
            if (!$imageInfo) {
                return null;
            }

            $image = match ($imageInfo['mime']) {
                'image/jpeg' => imagecreatefromjpeg($imagePath),
                'image/png'  => imagecreatefrompng($imagePath),
                'image/gif'  => imagecreatefromgif($imagePath),
                'image/webp' => imagecreatefromwebp($imagePath),
                default      => null
            };

            if (!$image) {
                return null;
            }

            $origW = imagesx($image);
            $origH = imagesy($image);
            $maxW  = 400;
            $maxH  = 160;

            $ratio = $origW / $origH;
            $newW  = $origW;
            $newH  = $origH;

            if ($origW > $maxW || $origH > $maxH) {
                if ($origW / $maxW > $origH / $maxH) {
                    $newW = $maxW;
                    $newH = (int)($maxW / $ratio);
                } else {
                    $newH = $maxH;
                    $newW = (int)($maxH * $ratio);
                }
            }

            $thumb = imagecreatetruecolor($newW, $newH);
            imagecopyresampled($thumb, $image, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

            ob_start();
            imagejpeg($thumb, null, 70);
            $data = ob_get_clean();

            imagedestroy($image);
            imagedestroy($thumb);

            log_message('info', "Logo compressed for header: {$newW}x{$newH}, " . strlen($data) . " bytes");

            return 'data:image/jpeg;base64,' . base64_encode($data);
        } catch (\Exception $e) {
            log_message('error', 'compressLogoForHeader failed: ' . $e->getMessage());
            return null;
        }
    }

    // =========================================================================
    // פונקציות עזר - יצירת PDF
    // =========================================================================

    /**
     * יצירת PDF מ-HTML באמצעות Browsershot
     *
     * @param string $html - תוכן ה-HTML
     * @param array  $reportData - נתוני הדוח { report, user, organization }
     * @return string|null PDF content (binary)
     */
    protected function generatePdfFromHtml(string $html, array $reportData = []): ?string
    {
        try {
            if (!class_exists('\Spatie\Browsershot\Browsershot')) {
                log_message('error', 'Browsershot is not installed. Run: composer require spatie/browsershot');
                return null;
            }

            $nodePaths = array_filter([env('browsershot.nodeBinary'), '/usr/bin/node', '/usr/local/bin/node']);
            $nodePath  = null;
            foreach ($nodePaths as $path) {
                if (file_exists($path)) {
                    $nodePath = $path;
                    break;
                }
            }

            if (!$nodePath) {
                log_message('error', 'Node.js not found. Browsershot requires Node.js to be installed.');
                return null;
            }

            $report       = $reportData['report'] ?? [];
            $user         = $reportData['user'] ?? [];
            $organization = $reportData['organization'] ?? null;
            $reportDate   = !empty($report['visit_date'])
                ? date('d/m/Y', strtotime($report['visit_date']))
                : date('d/m/Y');

            $organizationLogoForHeader = null;
            if (!empty($organization['logo'])) {
                $logoPath = $organization['logo'];
                if (!str_starts_with($logoPath, 'uploads/') && !str_starts_with($logoPath, 'http')) {
                    $logoPath = 'uploads/' . $logoPath;
                }
                $fullLogoPath = FCPATH . $logoPath;
                if (file_exists($fullLogoPath)) {
                    $organizationLogoForHeader = $this->compressLogoForHeader($fullLogoPath);
                }
            }

            $headerHtml = view('pdf/header_template', [
                'report'               => $report,
                'user'                 => $user,
                'organization'         => $organization,
                'organizationLogoBase64' => $organizationLogoForHeader,
                'reportDate'           => $reportDate,
            ]);

            $footerHtml = view('pdf/footer_template', [
                'reportDate' => $reportDate,
            ]);

            $embeddedImageCount = substr_count($html, 'data:image/');
            if ($embeddedImageCount > 200 || strlen($html) > 20 * 1024 * 1024) {
                log_message('warning', 'Heavy PDF render started: ' . json_encode([
                    'report_uuid' => $report['uuid'] ?? null,
                    'embedded_images' => $embeddedImageCount,
                    'html_bytes' => strlen($html),
                ]));
            }

            $browsershot = $this->configurePdfBrowsershot(
                \App\Libraries\PortableBrowsershot::html($html),
                $headerHtml,
                $footerHtml
            );

            $pdf = $browsershot->pdf();

            return $pdf;
        } catch (\Exception $e) {
            $errorMessage = $this->summarizePdfGenerationError($e->getMessage());
            log_message('error', 'PDF Generation Error: ' . json_encode([
                'report_uuid' => $reportData['report']['uuid'] ?? null,
                'error' => $errorMessage,
            ]));
            log_message('error', 'Error details: ' . json_encode([
                'message' => $errorMessage,
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
            ]));

            if (
                strpos($errorMessage, 'Failed to launch') !== false ||
                strpos($errorMessage, 'browser process') !== false
            ) {
                foreach (['/usr/bin/chromium-browser', '/usr/bin/chromium', '/usr/bin/google-chrome', '/snap/bin/chromium'] as $path) {
                    log_message('error', "Chrome path check: {$path} - " . (file_exists($path) ? 'EXISTS' : 'NOT FOUND'));
                }
            }

            return null;
        }
    }

    protected function configurePdfBrowsershot(
        Browsershot $browsershot,
        string $headerHtml,
        string $footerHtml
    ): Browsershot {
        // Optional .env overrides (browsershot.chromePath / nodeModulePath / nodeBinary)
        // for rendering outside the Linux server, e.g. local development on Windows.
        if ($chromePath = env('browsershot.chromePath')) {
            $browsershot->setChromePath($chromePath);
        }
        if ($modulePath = env('browsershot.nodeModulePath')) {
            $browsershot->setNodeModulePath($modulePath);
        }

        return $browsershot
                ->noSandbox()
                ->setNodeBinary(env('browsershot.nodeBinary', '/usr/bin/node'))
                ->addChromiumArguments([
                    'disable-setuid-sandbox',
                    'disable-dev-shm-usage',
                    'disable-gpu',
                ])
                ->format('A4')
                ->margins(40, 10, 15, 10)
                ->showBackground()
                ->showBrowserHeaderAndFooter()
                ->headerHtml($headerHtml)
                ->footerHtml($footerHtml)
                ->waitUntilNetworkIdle()
                ->timeout(180)
                ->protocolTimeout(180);
    }

    protected function summarizePdfGenerationError(string $errorMessage): string
    {
        $errorOutputPosition = strrpos($errorMessage, 'Error Output:');
        if ($errorOutputPosition !== false) {
            $errorMessage = substr($errorMessage, $errorOutputPosition);
        }

        $maxLogBytes = 8000;
        if (strlen($errorMessage) > $maxLogBytes) {
            $errorMessage = substr($errorMessage, -$maxLogBytes);
        }

        return trim($errorMessage);
    }
}
