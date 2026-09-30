<?php

namespace App\Services;

use App\Models\QuoteDrawingModel;
use DomainException;
use RuntimeException;

/**
 * The picture of a quote drawing that the PDF appendix is made from.
 *
 * A quote drawing is vector data in `quote_drawings.data`, drawn by the editor
 * in the browser (screen 3.1); there is no image of it anywhere and nothing on
 * the server can produce one. The editor therefore rasterises its own SVG to a
 * PNG when the drawing is saved and posts it here.
 *
 * The snapshot shows the customer's property, so it is kept out of the web root
 * for the same reason the generated quote PDF is: it lives beside the folder
 * files in WRITEPATH, is addressed by a storage name derived from the quote
 * (so a new snapshot replaces the old one instead of piling up), and is only
 * ever read back by the PDF renderer.
 */
class QuoteDrawingSnapshotService
{
    /** A drawing snapshot is a flat-coloured plan; anything larger is not one. */
    public const MAX_BYTES = 8 * 1024 * 1024;

    private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    private QuoteDrawingModel $drawings;

    public function __construct(?QuoteDrawingModel $drawings = null)
    {
        $this->drawings = $drawings ?? new QuoteDrawingModel();
    }

    /** Stable name a quote's snapshot is stored under. */
    public static function storageName(string $quoteUuid): string
    {
        return 'quote-' . $quoteUuid . '.png';
    }

    /**
     * Takes the PNG data URI the editor produced and stores it for this quote,
     * replacing any earlier snapshot.
     *
     * @throws DomainException when the payload is not a usable PNG
     */
    public function store(array $quote, string $dataUri): string
    {
        $binary = self::decodePng($dataUri);
        $storageName = self::storageName((string) $quote['uuid']);
        $directory = $this->requiredDirectory($this->organizationId($quote));

        if (@file_put_contents($directory . DIRECTORY_SEPARATOR . $storageName, $binary) === false) {
            throw new RuntimeException('Could not store the drawing snapshot');
        }

        $this->remember((int) $quote['id'], $storageName);
        return $storageName;
    }

    /**
     * Readable path of a quote's stored snapshot, or null when the quote has
     * none — a standard quote, a drawing that was never opened, or a snapshot
     * the browser could not produce. Callers treat null as "no appendix".
     */
    public function path(array $quote): ?string
    {
        $row = $this->drawings->forQuote((int) $quote['id']);
        $storageName = basename((string) ($row['snapshot_name'] ?? ''));
        if ($storageName === '' || $storageName === '.') {
            return null;
        }

        $directory = realpath($this->directory($this->organizationId($quote)));
        $path = realpath($directory ? $directory . DIRECTORY_SEPARATOR . $storageName : '');
        if (!$directory || !$path || !str_starts_with($path, $directory . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return is_file($path) ? $path : null;
    }

    /** The snapshot as a data URI the PDF template can render, or null. */
    public function dataUri(array $quote): ?string
    {
        $path = $this->path($quote);
        if ($path === null) {
            return null;
        }

        $binary = @file_get_contents($path);
        if ($binary === false || $binary === '') {
            return null;
        }
        return 'data:image/png;base64,' . base64_encode($binary);
    }

    /** Drops the snapshot of a quote that was deleted. */
    public function purge(array $quote): void
    {
        $path = $this->path($quote);
        if ($path !== null) {
            @unlink($path);
        }

        $row = $this->drawings->forQuote((int) $quote['id']);
        if ($row && ($row['snapshot_name'] ?? null) !== null) {
            $this->drawings->update((int) $row['id'], ['snapshot_name' => null]);
        }
    }

    // =========================================================================
    // Internals
    // =========================================================================

    /**
     * @throws DomainException
     */
    private static function decodePng(string $dataUri): string
    {
        $dataUri = trim($dataUri);
        if ($dataUri === '' || !preg_match('#^data:image/png;base64,#i', $dataUri)) {
            throw new DomainException('The drawing snapshot must be a PNG image');
        }

        $binary = base64_decode(substr($dataUri, strpos($dataUri, ',') + 1), true);
        if ($binary === false || $binary === '') {
            throw new DomainException('The drawing snapshot could not be read');
        }
        if (strlen($binary) > self::MAX_BYTES) {
            throw new DomainException('The drawing snapshot is too large');
        }
        if (!str_starts_with($binary, self::PNG_SIGNATURE)) {
            throw new DomainException('The drawing snapshot must be a PNG image');
        }
        return $binary;
    }

    private function remember(int $quoteId, string $storageName): void
    {
        $row = $this->drawings->forQuote($quoteId);
        if ($row) {
            $this->drawings->update((int) $row['id'], ['snapshot_name' => $storageName]);
            return;
        }
        // A snapshot can only follow a saved drawing, but never lose the file
        // reference if the rows ever arrive the other way round.
        $this->drawings->insert(['quote_id' => $quoteId, 'snapshot_name' => $storageName]);
    }

    private function organizationId(array $quote): int
    {
        return (int) ($quote['organization_id'] ?? 0);
    }

    private function directory(int $organizationId): string
    {
        return WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'quote-drawings' . DIRECTORY_SEPARATOR . $organizationId;
    }

    private function requiredDirectory(int $organizationId): string
    {
        $directory = $this->directory($organizationId);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create the drawing snapshot directory');
        }
        return $directory;
    }
}
