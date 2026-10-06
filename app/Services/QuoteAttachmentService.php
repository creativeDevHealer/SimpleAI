<?php

namespace App\Services;

use App\Models\QuoteAttachmentModel;
use DomainException;

/**
 * Keeps the files collected for an AI take-off out of the public web root.
 *
 * Photos of the property, frames pulled out of a walk-through video, the
 * architect's plan PDF and the pages and regions rasterised from it used to be
 * written into `public/uploads/quotes/{org}/{quote}/attachments`, where anybody
 * who guessed or was handed the link could look at a customer's home and at
 * their architect's drawings. They are the same class of data as the generated
 * quote PDF, so this service stores and serves them the same way: the file lives
 * beside the folder files and the drawing snapshots under WRITEPATH, and the
 * only way to read it is QuotesController::viewAttachment, which checks the
 * caller's token and that the quote is theirs.
 *
 * `quote_attachments.path` holds the name the file is stored under, relative to
 * the private root: `{organization}/{quote uuid}/{file}`. A row written before
 * this release still holds the old public path (`/uploads/quotes/…`); that row
 * is migrated the first time somebody asks for the file, and
 * `php spark quotes:secure-attachments` does the same for every row at once.
 */
class QuoteAttachmentService
{
    /** Where the public copies were written before this release. */
    public const LEGACY_PREFIX = 'uploads/quotes/';

    private QuoteAttachmentModel $attachments;

    public function __construct(?QuoteAttachmentModel $attachments = null)
    {
        $this->attachments = $attachments ?? new QuoteAttachmentModel();
    }

    // =========================================================================
    // Storing
    // =========================================================================

    /** Directory a quote's attachments live in, relative to the private root. */
    public function relativeDirectory(array $quote, string $subDirectory = ''): string
    {
        $directory = $this->organizationSegment($quote) . '/' . $this->segment((string) ($quote['uuid'] ?? ''));

        return $subDirectory === '' ? $directory : $directory . '/' . $this->segment($subDirectory);
    }

    /** The value `quote_attachments.path` takes for a newly stored file. */
    public function relativePath(array $quote, string $name, string $subDirectory = ''): string
    {
        return $this->relativeDirectory($quote, $subDirectory) . '/' . $this->segment($name);
    }

    /**
     * Creates a directory of the private store on demand and returns it.
     *
     * @throws DomainException when the directory cannot be created
     */
    public function requiredDirectory(string $relativeDirectory): string
    {
        $directory = $this->absolutePath($relativeDirectory);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new DomainException('Could not create the attachment storage directory');
        }

        return $directory;
    }

    /** Where a stored name lives, whether or not the file exists yet. */
    public function absolutePath(string $relativePath): string
    {
        $this->assertSafeRelative($relativePath);

        return $this->rootDirectory()
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, trim($relativePath, '/'));
    }

    // =========================================================================
    // Reading
    // =========================================================================

    /** True when this row's file is already in the private store. */
    public function isStoredPrivately(array $attachment): bool
    {
        try {
            return is_file($this->absolutePath($this->storedName($attachment)));
        } catch (DomainException) {
            return false;
        }
    }

    /**
     * Readable path of an attachment's file, moving a file that predates the
     * private store out of the web root on the way.
     *
     * @throws DomainException when there is no readable file for this row
     */
    public function readablePath(array $attachment): string
    {
        $relative = $this->storedName($attachment);
        $target   = $this->absolutePath($relative);

        if (!is_file($target)) {
            $legacy = $this->legacyPublicPath($attachment);
            if ($legacy === null || !$this->moveIntoPrivateStore($legacy, $target)) {
                throw new DomainException('Attachment file not found');
            }
            $this->rememberMigrated($attachment, $relative);
        }

        $root = realpath($this->rootDirectory());
        $real = realpath($target);
        if ($root === false || $real === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            throw new DomainException('Attachment file not found');
        }

        return $real;
    }

    /** Authenticated URL the app uses to load an attachment. */
    public function viewUrl(string $quoteUuid, string $attachmentUuid): string
    {
        return rtrim(base_url(), '/')
            . '/api/quotes/' . rawurlencode($quoteUuid)
            . '/attachments/' . rawurlencode($attachmentUuid);
    }

    /** Content type an attachment is served with, from the name it is stored under. */
    public static function mimeType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png'         => 'image/png',
            'webp'        => 'image/webp',
            'pdf'         => 'application/pdf',
            default       => 'application/octet-stream',
        };
    }

    // =========================================================================
    // Removing
    // =========================================================================

    /**
     * Drops the file of one attachment row, in the private store and in the web
     * root. A file that another quote's row also points at is left alone: a
     * duplicated quote copies the rows, not the files.
     */
    public function remove(array $attachment): void
    {
        if ($this->sharedWithAnotherQuote($attachment)) {
            return;
        }

        $legacy = $this->legacyPublicPath($attachment);
        if ($legacy !== null) {
            @unlink($legacy);
            $this->pruneEmptyDirectories(dirname($legacy), FCPATH . self::LEGACY_PREFIX);
        }

        try {
            $target = $this->absolutePath($this->storedName($attachment));
        } catch (DomainException) {
            return;
        }
        if (is_file($target)) {
            @unlink($target);
        }
        $this->pruneEmptyDirectories(dirname($target), $this->rootDirectory());
    }

    /** Drops every attachment of a quote that was deleted, rows and files. */
    public function purge(array $quote): void
    {
        foreach ($this->attachments->forQuote((int) ($quote['id'] ?? 0)) as $attachment) {
            $this->remove($attachment);
            $this->attachments->delete((int) $attachment['id']);
        }

        $this->pruneEmptyDirectories(
            $this->rootDirectory() . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $this->relativeDirectory($quote)),
            $this->rootDirectory()
        );
        $this->pruneEmptyDirectories(
            FCPATH . self::LEGACY_PREFIX . $this->organizationSegment($quote)
                . DIRECTORY_SEPARATOR . $this->segment((string) ($quote['uuid'] ?? ''))
                . DIRECTORY_SEPARATOR . 'attachments',
            FCPATH . self::LEGACY_PREFIX
        );
    }

    // =========================================================================
    // Internals
    // =========================================================================

    private function rootDirectory(): string
    {
        return rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'quote-attachments';
    }

    /**
     * The name a row's file is (or will be) stored under in the private store.
     * A row that still holds a public path keeps the same shape, minus the
     * `uploads/quotes` prefix and the `attachments` segment.
     *
     * @throws DomainException when the stored path is not one this store wrote
     */
    private function storedName(array $attachment): string
    {
        $path = ltrim((string) ($attachment['path'] ?? ''), '/');
        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
            throw new DomainException('Attachment file not found');
        }

        if (!str_starts_with($path, self::LEGACY_PREFIX)) {
            return $path;
        }

        $relative = preg_replace(
            '#^([^/]+/[^/]+)/attachments/#',
            '$1/',
            substr($path, strlen(self::LEGACY_PREFIX)),
            1,
            $replaced
        );
        if ($replaced !== 1 || !is_string($relative) || $relative === '') {
            throw new DomainException('Attachment file not found');
        }

        return $relative;
    }

    /** The public copy of an attachment stored before the private store existed. */
    private function legacyPublicPath(array $attachment): ?string
    {
        $path = ltrim((string) ($attachment['path'] ?? ''), '/');
        if (
            !str_starts_with($path, self::LEGACY_PREFIX)
            || str_contains($path, '..')
            || str_contains($path, "\0")
        ) {
            return null;
        }

        $full = FCPATH . str_replace('/', DIRECTORY_SEPARATOR, $path);

        return is_file($full) ? $full : null;
    }

    /**
     * Both values `quote_attachments.path` can hold for the same file: the
     * private name and the public path it was migrated from.
     *
     * @return string[]
     */
    private function pathCandidates(array $attachment): array
    {
        $stored = (string) ($attachment['path'] ?? '');
        try {
            $relative = $this->storedName($attachment);
        } catch (DomainException) {
            return [$stored];
        }

        $legacy = preg_replace('#^([^/]+/[^/]+)/#', '$1/attachments/', $relative, 1, $replaced);
        $candidates = [$stored, $relative];
        if ($replaced === 1 && is_string($legacy)) {
            $candidates[] = '/' . self::LEGACY_PREFIX . $legacy;
            $candidates[] = self::LEGACY_PREFIX . $legacy;
        }

        return array_values(array_unique(array_filter($candidates, static fn(string $v): bool => $v !== '')));
    }

    /** Whether a different quote's row points at the same stored file. */
    private function sharedWithAnotherQuote(array $attachment): bool
    {
        return $this->attachments
            ->whereIn('path', $this->pathCandidates($attachment))
            ->where('quote_id !=', (int) ($attachment['quote_id'] ?? 0))
            ->countAllResults() > 0;
    }

    private function moveIntoPrivateStore(string $source, string $target): bool
    {
        if (!is_file($source)) {
            return false;
        }
        if (realpath($source) === realpath($target)) {
            return true;
        }

        $directory = dirname($target);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            log_message('error', '[QuoteAttachmentService] Could not create ' . $directory);
            return false;
        }

        if (@rename($source, $target)) {
            return true;
        }
        if (@copy($source, $target)) {
            @unlink($source);
            return true;
        }

        log_message(
            'error',
            '[QuoteAttachmentService] Could not move ' . $source . ' into the private attachment store'
        );
        return false;
    }

    /** Records where a lazily migrated attachment now lives. */
    private function rememberMigrated(array $attachment, string $relative): void
    {
        $this->attachments->update((int) $attachment['id'], ['path' => $relative]);
        $this->pruneEmptyDirectories(
            dirname(FCPATH . str_replace('/', DIRECTORY_SEPARATOR, ltrim((string) $attachment['path'], '/'))),
            FCPATH . self::LEGACY_PREFIX
        );
    }

    /** Removes directories left empty by a move or a delete, never the boundary itself. */
    private function pruneEmptyDirectories(string $directory, string $boundary): void
    {
        $stop = realpath($boundary);
        if ($stop === false) {
            return;
        }

        $current = realpath($directory);
        while (
            $current !== false
            && $current !== $stop
            && str_starts_with($current, $stop . DIRECTORY_SEPARATOR)
            && @rmdir($current)
        ) {
            $current = dirname($current);
        }
    }

    private function organizationSegment(array $quote): string
    {
        return ($quote['organization_id'] ?? null) !== null
            ? (string) (int) $quote['organization_id']
            : 'default';
    }

    /** One path segment, with anything that could climb out of the store removed. */
    private function segment(string $value): string
    {
        $value = str_replace(['\\', '/', "\0"], '', $value);
        $value = trim(preg_replace('/[^A-Za-z0-9._-]/', '', $value) ?? '', '.');

        return $value !== '' ? $value : 'file';
    }

    private function assertSafeRelative(string $relativePath): void
    {
        $relativePath = trim($relativePath, '/');
        if (
            $relativePath === ''
            || str_contains($relativePath, '..')
            || str_contains($relativePath, "\0")
            || preg_match('#^[A-Za-z]:#', $relativePath) === 1
        ) {
            throw new DomainException('Attachment file not found');
        }
    }
}
