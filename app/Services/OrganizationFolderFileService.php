<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Database;
use DomainException;
use Ramsey\Uuid\Uuid;
use RuntimeException;

class OrganizationFolderFileService
{
    public const MAX_FILE_SIZE = 30 * 1024 * 1024;

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function list(int $organizationId, string $folderUuid): array
    {
        $this->assertFolder($organizationId, $folderUuid);

        return $this->db->table('organization_folder_files files')
            ->select('files.uuid, files.folder_uuid, files.original_name, files.mime_type, files.file_size, files.created_by, files.created_at, files.updated_at')
            ->select("TRIM(CONCAT(COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, ''))) AS created_by_name", false)
            ->join('users', 'users.id = files.created_by', 'left')
            ->where('files.organization_id', $organizationId)
            ->where('files.folder_uuid', $folderUuid)
            ->where('files.deleted_at', null)
            ->orderBy('files.created_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function counts(int $organizationId): array
    {
        $rows = $this->db->table('organization_folder_files')
            ->select('folder_uuid, COUNT(*) AS file_count', false)
            ->where('organization_id', $organizationId)
            ->where('deleted_at', null)
            ->groupBy('folder_uuid')
            ->get()
            ->getResultArray();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['folder_uuid']] = (int) $row['file_count'];
        }
        return $counts;
    }

    public function upload(
        int $organizationId,
        int $userId,
        string $folderUuid,
        UploadedFile $file
    ): array {
        $this->assertFolder($organizationId, $folderUuid);
        $this->assertValidPdf($file);

        $storageName = Uuid::uuid4()->toString() . '.pdf';
        $directory = $this->requiredOrganizationDirectory($organizationId);

        $file->move($directory, $storageName);

        try {
            return $this->persistFileRow(
                $organizationId,
                $userId,
                $folderUuid,
                $storageName,
                (string) $file->getClientName(),
                (int) $file->getSize()
            );
        } catch (RuntimeException $exception) {
            @unlink($directory . DIRECTORY_SEPARATOR . $storageName);
            throw $exception;
        }
    }

    /**
     * Files a PDF this application generated (a quote document, for example) in
     * a folder, so it is listed and served exactly like an uploaded PDF.
     *
     * `$storageName` belongs to the source document and must stay the same for
     * it: regenerating the document then replaces the same stored file and
     * updates the same row instead of adding a duplicate.
     */
    public function storeGeneratedPdf(
        int $organizationId,
        int $userId,
        string $folderUuid,
        string $sourcePath,
        string $storageName,
        string $displayName
    ): array {
        $this->assertFolder($organizationId, $folderUuid);
        $storageName = basename($storageName);
        $this->assertStoredPdf($sourcePath, $storageName);

        $targetPath = $this->filePath($organizationId, $storageName);
        $this->requiredOrganizationDirectory($organizationId);
        if (
            realpath($sourcePath) !== realpath($targetPath)
            && !@copy($sourcePath, $targetPath)
        ) {
            throw new RuntimeException('Could not store the generated PDF');
        }

        return $this->persistFileRow(
            $organizationId,
            $userId,
            $folderUuid,
            $storageName,
            $displayName,
            (int) filesize($targetPath),
            $this->findGeneratedFile($organizationId, $storageName)
        );
    }

    /**
     * The row of an earlier generated PDF, including one that was deleted: the
     * stored file is addressed by name, so a new row for the same name would
     * leave two records pointing at the same file.
     */
    public function findGeneratedFile(int $organizationId, string $storageName): ?array
    {
        return $this->db->table('organization_folder_files')
            ->where('organization_id', $organizationId)
            ->where('storage_name', basename($storageName))
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();
    }

    /**
     * Stops listing a generated PDF (its document left every folder) while
     * keeping the stored file, which the document itself still serves.
     */
    public function forgetGeneratedFile(int $organizationId, string $storageName): void
    {
        $file = $this->findGeneratedFile($organizationId, $storageName);
        if (!$file || $file['deleted_at'] !== null) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('organization_folder_files')
            ->where('id', $file['id'])
            ->update(['deleted_at' => $now, 'updated_at' => $now]);
    }

    public function move(int $organizationId, string $fileUuid, string $folderUuid): array
    {
        $file = $this->requiredFile($organizationId, $fileUuid);
        $this->assertFolder($organizationId, $folderUuid);

        $this->db->table('organization_folder_files')
            ->where('id', $file['id'])
            ->update([
                'folder_uuid' => $folderUuid,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        return $this->requiredFile($organizationId, $fileUuid);
    }

    public function rename(int $organizationId, string $fileUuid, string $name): array
    {
        $file = $this->requiredFile($organizationId, $fileUuid);
        $displayName = $this->normalizePdfDisplayName($name);

        $this->db->table('organization_folder_files')
            ->where('id', $file['id'])
            ->update([
                'original_name' => $displayName,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        return $this->requiredFile($organizationId, $fileUuid);
    }

    public function delete(int $organizationId, string $fileUuid): void
    {
        $file = $this->requiredFile($organizationId, $fileUuid);
        $this->db->table('organization_folder_files')
            ->where('id', $file['id'])
            ->update([
                'deleted_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        $path = $this->filePath($organizationId, $file['storage_name']);
        if (is_file($path) && !@unlink($path)) {
            log_message('warning', '[OrganizationFolderFileService] Could not remove file ' . $fileUuid);
        }
    }

    public function requiredFile(int $organizationId, string $fileUuid): array
    {
        if (!Uuid::isValid($fileUuid)) {
            throw new DomainException('PDF file not found');
        }

        $file = $this->db->table('organization_folder_files')
            ->where('organization_id', $organizationId)
            ->where('uuid', $fileUuid)
            ->where('deleted_at', null)
            ->get()
            ->getRowArray();

        if (!$file) throw new DomainException('PDF file not found');
        return $file;
    }

    public function readablePath(int $organizationId, array $file): string
    {
        return $this->readableStoragePath($organizationId, (string) $file['storage_name']);
    }

    /** Readable path of a stored file, addressed by its storage name. */
    public function readableStoragePath(int $organizationId, string $storageName): string
    {
        $directory = realpath($this->organizationDirectory($organizationId));
        $path = realpath($this->filePath($organizationId, $storageName));
        if (!$directory || !$path || !str_starts_with($path, $directory . DIRECTORY_SEPARATOR)) {
            throw new DomainException('PDF file not found');
        }
        return $path;
    }

    /** Where a stored file lives, whether or not it exists yet. */
    public function storagePath(int $organizationId, string $storageName): string
    {
        return $this->filePath($organizationId, $storageName);
    }

    /** Creates the private storage directory of an organization on demand. */
    public function requiredOrganizationDirectory(int $organizationId): string
    {
        $directory = $this->organizationDirectory($organizationId);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create PDF storage directory');
        }
        return $directory;
    }

    private function persistFileRow(
        int $organizationId,
        int $userId,
        string $folderUuid,
        string $storageName,
        string $displayName,
        int $fileSize,
        ?array $existing = null
    ): array {
        $now = date('Y-m-d H:i:s');
        $row = [
            'folder_uuid' => $folderUuid,
            'original_name' => $this->safeDisplayName($displayName),
            'storage_name' => $storageName,
            'mime_type' => 'application/pdf',
            'file_size' => $fileSize,
            'updated_at' => $now,
            'deleted_at' => null,
        ];

        if ($existing) {
            $this->db->table('organization_folder_files')
                ->where('id', $existing['id'])
                ->update($row);
            return $this->requiredFile($organizationId, (string) $existing['uuid']);
        }

        $uuid = Uuid::uuid4()->toString();
        $inserted = $this->db->table('organization_folder_files')->insert(array_merge($row, [
            'uuid' => $uuid,
            'organization_id' => $organizationId,
            'created_by' => $userId,
            'created_at' => $now,
        ]));
        if (!$inserted) {
            throw new RuntimeException('Could not save PDF metadata');
        }

        return $this->requiredFile($organizationId, $uuid);
    }

    private function assertStoredPdf(string $path, string $name): void
    {
        if (!is_file($path)) {
            throw new DomainException('A valid PDF file is required');
        }
        $this->assertValidPdfPayload($path, $name, 'application/pdf', (int) filesize($path));
    }

    private function assertFolder(int $organizationId, string $folderUuid): void
    {
        if (!Uuid::isValid($folderUuid)) throw new DomainException('Folder not found');

        $folder = $this->db->table('organization_folders')
            ->select('uuid, is_default')
            ->where('organization_id', $organizationId)
            ->where('uuid', $folderUuid)
            ->where('deleted_at', null)
            ->get()
            ->getRowArray();

        if (!$folder || (int) $folder['is_default'] === 1) {
            throw new DomainException('Folder not found');
        }
    }

    private function assertValidPdf(UploadedFile $file): void
    {
        if (!$file->isValid() || $file->hasMoved()) {
            throw new DomainException('A valid PDF file is required');
        }
        $this->assertValidPdfPayload(
            $file->getTempName(),
            $file->getClientName(),
            $file->getMimeType(),
            $file->getSize()
        );
    }

    private function assertValidPdfPayload(
        string $path,
        string $name,
        string $mimeType,
        int $size
    ): void {
        if ($size <= 0 || $size > self::MAX_FILE_SIZE) {
            throw new DomainException('PDF files are limited to 30MB');
        }
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf' || $mimeType !== 'application/pdf') {
            throw new DomainException('Only PDF files can be uploaded');
        }

        $handle = fopen($path, 'rb');
        $signature = $handle ? fread($handle, 5) : false;
        if ($handle) fclose($handle);
        if ($signature !== '%PDF-') {
            throw new DomainException('Only PDF files can be uploaded');
        }
    }

    private function safeDisplayName(string $name): string
    {
        $name = trim(str_replace(["\0", '/', '\\'], '_', $name));
        return mb_substr($name !== '' ? $name : 'document.pdf', 0, 255);
    }

    private function normalizePdfDisplayName(string $name): string
    {
        $name = trim(str_replace(["\0", '/', '\\'], '_', $name));
        if ($name === '') throw new DomainException('A file name is required');

        if (!str_ends_with(strtolower($name), '.pdf')) {
            $name .= '.pdf';
        }

        $baseName = mb_substr($name, 0, -4);
        return mb_substr($baseName, 0, 251) . '.pdf';
    }

    private function organizationDirectory(int $organizationId): string
    {
        return WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'folder-files' . DIRECTORY_SEPARATOR . $organizationId;
    }

    private function filePath(int $organizationId, string $storageName): string
    {
        return $this->organizationDirectory($organizationId) . DIRECTORY_SEPARATOR . basename($storageName);
    }
}
