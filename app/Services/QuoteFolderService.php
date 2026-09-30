<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * Keeps a quote and its generated PDF inside the organization folders.
 *
 * Two things used to be missing (client feedback, round 1): a generated quote
 * never appeared in the folders area, and the PDF was written into the public
 * web root, where anyone with the link could read the customer's name, prices
 * and claim number. This service is the single place that
 *
 *  - moves a generated quote PDF out of `public/uploads` into the private
 *    folder-file store, so it can only be read through an authenticated
 *    endpoint (QuotesController::viewPdf, the same store the folder viewer
 *    uses),
 *  - files the quote document as a folder file through
 *    OrganizationFolderFileService, under a storage name derived from the
 *    quote, so regenerating the PDF updates that one row instead of adding
 *    another,
 *  - follows the quote when it is moved between folders, and
 *  - migrates a quote whose only copy is still the old public file the first
 *    time somebody asks for it.
 */
class QuoteFolderService
{
    public const DOCUMENT_TYPE = 'quote';

    private BaseConnection $db;
    private OrganizationFolderFileService $files;

    public function __construct(
        ?BaseConnection $db = null,
        ?OrganizationFolderFileService $files = null
    ) {
        $this->db = $db ?? Database::connect();
        $this->files = $files ?? new OrganizationFolderFileService($this->db);
    }

    /**
     * Name the quote's PDF is stored under. It is stable for the quote and the
     * document mode, which is what keeps regenerated PDFs from piling up.
     */
    public static function storageName(string $quoteUuid, string $mode = 'quote'): string
    {
        $suffix = $mode === 'quote' ? '' : '-' . $mode;
        return 'quote-' . $quoteUuid . $suffix . '.pdf';
    }

    /** Folder the quote belongs to, or null when it is not filed. */
    public function folderUuid(array $quote): ?string
    {
        $organizationId = (int) ($quote['organization_id'] ?? 0);
        if ($organizationId <= 0) {
            return null;
        }

        $assignment = $this->db->table('document_folder_assignments')
            ->select('folder_uuid')
            ->where('organization_id', $organizationId)
            ->where('document_type', self::DOCUMENT_TYPE)
            ->where('document_uuid', (string) $quote['uuid'])
            ->get()
            ->getRowArray();

        // Organizations that have not initialized the shared folders yet have
        // no assignments at all: the column on the quote is then all we have.
        return $assignment
            ? (($assignment['folder_uuid'] ?? null) ?: null)
            : ((($quote['folder_uuid'] ?? null) ?: null));
    }

    /**
     * Takes over a PDF that QuoteDocumentService just wrote into the web root.
     *
     * @param array $stored file_name/path/url/full_path from storePdf()
     * @return array{file_name: string, full_path: string, stored_path: string, url: string, folder_uuid: ?string, folder_file_uuid: ?string}
     */
    public function fileGeneratedPdf(array $quote, string $mode, array $stored, int $userId): array
    {
        $organizationId = (int) ($quote['organization_id'] ?? 0);
        $storageName = self::storageName((string) $quote['uuid'], $mode);
        $storagePath = $this->files->storagePath($organizationId, $storageName);
        $isPrivate = $this->moveIntoPrivateStore(
            $organizationId,
            (string) $stored['full_path'],
            $storagePath
        );

        $result = [
            'file_name' => (string) $stored['file_name'],
            'full_path' => $isPrivate ? $storagePath : (string) $stored['full_path'],
            'stored_path' => $isPrivate ? $storageName : (string) $stored['path'],
            'url' => $isPrivate
                ? $this->viewUrl((string) $quote['uuid'], $mode)
                : (string) $stored['url'],
            'folder_uuid' => null,
            'folder_file_uuid' => null,
        ];

        // Only the quote document itself is filed; the bill of quantities is a
        // working export the user asks for on the spot.
        if (!$isPrivate || $mode !== 'quote') {
            return $result;
        }

        $folderUuid = $this->folderUuid($quote);
        $this->mirrorFolderColumn($quote, $folderUuid);
        if ($folderUuid === null) {
            return $result;
        }

        $file = $this->fileInFolder(
            $organizationId,
            $userId,
            $folderUuid,
            $storageName,
            $result['file_name'],
            (string) $quote['uuid']
        );
        if ($file) {
            $result['folder_uuid'] = $folderUuid;
            $result['folder_file_uuid'] = (string) $file['uuid'];
        }

        return $result;
    }

    /**
     * Called when a quote is assigned to a folder (or removed from one) so the
     * generated PDF is listed in the folder the quote now lives in.
     */
    public function onFolderAssigned(
        int $organizationId,
        string $quoteUuid,
        ?string $folderUuid,
        int $userId
    ): void {
        $quote = $this->db->table('quotes')
            ->select('id, uuid, quote_number, organization_id, folder_uuid')
            ->where('uuid', $quoteUuid)
            ->where('organization_id', $organizationId)
            ->get()
            ->getRowArray();
        if (!$quote) {
            return;
        }

        $this->mirrorFolderColumn($quote, $folderUuid);

        $storageName = self::storageName($quoteUuid);
        $previous = $this->files->findGeneratedFile($organizationId, $storageName);
        $previousFolderUuid = $previous && $previous['deleted_at'] === null
            ? (string) $previous['folder_uuid']
            : null;

        if ($folderUuid === null) {
            $this->files->forgetGeneratedFile($organizationId, $storageName);
            if ($previousFolderUuid !== null) {
                $this->notifyFolderFilesChanged($organizationId, [$previousFolderUuid]);
            }
            return;
        }

        // Nothing to file until the user has generated the PDF at least once.
        if (!is_file($this->files->storagePath($organizationId, $storageName))) {
            return;
        }

        $this->fileInFolder(
            $organizationId,
            $userId,
            $folderUuid,
            $storageName,
            $previous ? (string) $previous['original_name'] : $this->displayName($quote),
            $quoteUuid,
            $previousFolderUuid
        );
    }

    /**
     * Readable path of a quote's stored PDF, moving a quote that predates the
     * private store out of the web root on the way.
     */
    public function readablePdfPath(array $quote, string $mode = 'quote'): string
    {
        $organizationId = (int) ($quote['organization_id'] ?? 0);
        $storageName = self::storageName((string) $quote['uuid'], $mode);
        $storagePath = $this->files->storagePath($organizationId, $storageName);

        if (!is_file($storagePath)) {
            $legacyPath = $this->legacyPublicPdf($quote, $mode);
            if (
                $legacyPath === null
                || !$this->moveIntoPrivateStore($organizationId, $legacyPath, $storagePath)
            ) {
                throw new DomainException('PDF file not found');
            }
            $this->adoptMigratedPdf($quote, $mode, $storageName);
        }

        return $this->files->readableStoragePath($organizationId, $storageName);
    }

    /** Drops the stored PDFs and the folder entry of a quote that was deleted. */
    public function purge(array $quote): void
    {
        $organizationId = (int) ($quote['organization_id'] ?? 0);
        $folderUuids = [];

        foreach (QuoteDocumentService::QUOTE_MODES as $mode) {
            $storageName = self::storageName((string) $quote['uuid'], $mode);
            $file = $this->files->findGeneratedFile($organizationId, $storageName);
            if ($file && $file['deleted_at'] === null) {
                $folderUuids[] = (string) $file['folder_uuid'];
            }
            $this->files->forgetGeneratedFile($organizationId, $storageName);

            $storagePath = $this->files->storagePath($organizationId, $storageName);
            if (is_file($storagePath)) {
                @unlink($storagePath);
            }
        }

        $this->notifyFolderFilesChanged($organizationId, $folderUuids);
    }

    /** Where a quote's PDF is kept, whether or not it has been generated yet. */
    public function storedPdfPath(array $quote, string $mode = 'quote'): string
    {
        return $this->files->storagePath(
            (int) ($quote['organization_id'] ?? 0),
            self::storageName((string) $quote['uuid'], $mode)
        );
    }

    /** Authenticated URL the app uses to open a stored quote PDF. */
    public function viewUrl(string $quoteUuid, string $mode = 'quote'): string
    {
        $url = rtrim(base_url(), '/') . '/api/quotes/' . rawurlencode($quoteUuid) . '/pdf';
        return $mode === 'quote' ? $url : $url . '?mode=' . $mode;
    }

    // =========================================================================
    // Internals
    // =========================================================================

    private function fileInFolder(
        int $organizationId,
        int $userId,
        string $folderUuid,
        string $storageName,
        string $displayName,
        string $quoteUuid,
        ?string $previousFolderUuid = null
    ): ?array {
        try {
            $file = $this->files->storeGeneratedPdf(
                $organizationId,
                $userId,
                $folderUuid,
                $this->files->storagePath($organizationId, $storageName),
                $storageName,
                $displayName
            );
        } catch (DomainException | RuntimeException $exception) {
            log_message(
                'error',
                '[QuoteFolderService] Could not file the PDF of quote ' . $quoteUuid
                    . ': ' . $exception->getMessage()
            );
            return null;
        }

        $this->notifyFolderFilesChanged(
            $organizationId,
            array_filter([$folderUuid, $previousFolderUuid])
        );
        return $file;
    }

    private function mirrorFolderColumn(array $quote, ?string $folderUuid): void
    {
        if (((($quote['folder_uuid'] ?? null) ?: null)) === $folderUuid) {
            return;
        }

        $this->db->table('quotes')
            ->where('id', (int) $quote['id'])
            ->update(['folder_uuid' => $folderUuid]);
    }

    /** Records where a lazily migrated PDF now lives, and files it if it can be. */
    private function adoptMigratedPdf(array $quote, string $mode, string $storageName): void
    {
        if ($mode !== 'quote') {
            return;
        }

        $this->db->table('quotes')
            ->where('id', (int) $quote['id'])
            ->update(['last_pdf_path' => $storageName]);

        $folderUuid = $this->folderUuid($quote);
        if ($folderUuid === null) {
            return;
        }

        $organizationId = (int) ($quote['organization_id'] ?? 0);
        $existing = $this->files->findGeneratedFile($organizationId, $storageName);
        $this->fileInFolder(
            $organizationId,
            (int) ($quote['user_id'] ?? 0),
            $folderUuid,
            $storageName,
            $existing ? (string) $existing['original_name'] : $this->displayName($quote),
            (string) $quote['uuid']
        );
    }

    /** The public copy of a quote PDF generated before the private store existed. */
    private function legacyPublicPdf(array $quote, string $mode): ?string
    {
        $directory = 'uploads/quotes/'
            . (($quote['organization_id'] ?? null) !== null
                ? (string) (int) $quote['organization_id']
                : 'default')
            . '/' . $quote['uuid'];

        $recorded = (string) ($quote['last_pdf_path'] ?? '');
        if (
            $mode === 'quote'
            && str_starts_with($recorded, '/' . $directory . '/')
            && !str_contains($recorded, '..')
            && is_file(FCPATH . ltrim($recorded, '/'))
        ) {
            return FCPATH . ltrim($recorded, '/');
        }

        $prefix = match ($mode) {
            'boq_priced'   => 'BOQ_',
            'boq_unpriced' => 'BOQ_no_prices_',
            default        => 'Quote_',
        };
        $candidates = glob(FCPATH . $directory . '/' . $prefix . '*.pdf') ?: [];
        if ($mode === 'boq_priced') {
            $candidates = array_values(array_filter(
                $candidates,
                static fn(string $path): bool => !str_starts_with(basename($path), 'BOQ_no_prices_')
            ));
        }
        if (!$candidates) {
            return null;
        }

        usort($candidates, static fn(string $first, string $second): int => filemtime($second) <=> filemtime($first));
        return $candidates[0];
    }

    private function moveIntoPrivateStore(int $organizationId, string $source, string $target): bool
    {
        if (!is_file($source)) {
            return false;
        }
        if (realpath($source) === realpath($target)) {
            return true;
        }

        try {
            $this->files->requiredOrganizationDirectory($organizationId);
        } catch (RuntimeException $exception) {
            log_message('error', '[QuoteFolderService] ' . $exception->getMessage());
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
            '[QuoteFolderService] Could not move ' . $source . ' into the private PDF store'
        );
        return false;
    }

    private function displayName(array $quote): string
    {
        $number = preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($quote['quote_number'] ?? ''));
        return 'Quote_' . ($number !== '' ? $number : substr((string) $quote['uuid'], 0, 8)) . '.pdf';
    }

    private function notifyFolderFilesChanged(int $organizationId, array $folderUuids): void
    {
        $folderUuids = array_values(array_unique(array_filter($folderUuids)));
        if (!$folderUuids) {
            return;
        }

        try {
            $users = $this->db->table('users')
                ->select('id')
                ->where('organization_id', $organizationId)
                ->where('status', 'active')
                ->where('deleted_at', null)
                ->get()
                ->getResultArray();
            $userIds = array_column($users, 'id');
            if (!$userIds) {
                return;
            }

            (new WebSocketService())->send($userIds, 'folder_files_changed', [
                'folder_uuids' => $folderUuids,
            ]);
        } catch (Throwable $exception) {
            log_message(
                'error',
                '[QuoteFolderService] WebSocket notification failed: ' . $exception->getMessage()
            );
        }
    }
}
