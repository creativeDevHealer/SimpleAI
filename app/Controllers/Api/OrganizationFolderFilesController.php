<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Services\OrganizationFolderFileService;
use App\Services\WebSocketService;
use DomainException;
use RuntimeException;
use Throwable;

class OrganizationFolderFilesController extends BaseApiController
{
    protected OrganizationFolderFileService $fileService;
    protected WebSocketService $webSocketService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->fileService = new OrganizationFolderFileService();
        $this->webSocketService = new WebSocketService();
    }

    public function index(string $folderUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        try {
            return $this->respondSuccess(
                $this->fileService->list((int) $user->organization_id, $folderUuid)
            );
        } catch (DomainException $exception) {
            return $this->respondError($exception->getMessage(), 404);
        }
    }

    public function counts()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        return $this->respondSuccess(
            $this->fileService->counts((int) $user->organization_id)
        );
    }

    public function upload(string $folderUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (
            !$this->userHasPermission($user, Permissions::CREATE_REPORTS)
            || !$this->userHasPermission($user, Permissions::ASSIGN_FOLDERS)
        ) {
            return $this->respondForbidden();
        }
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $file = $this->request->getFile('pdf');
        if (!$file) return $this->respondError('A PDF file is required', 422);

        try {
            $saved = $this->fileService->upload(
                (int) $user->organization_id,
                (int) $user->user_id,
                $folderUuid,
                $file
            );
            $this->broadcastFileChange((int) $user->organization_id, [$folderUuid]);
            return $this->respondSuccess($this->publicFile($saved), 'PDF uploaded', 201);
        } catch (DomainException $exception) {
            return $this->respondError($exception->getMessage(), 422);
        } catch (RuntimeException | Throwable $exception) {
            log_message('error', '[OrganizationFolderFilesController::upload] ' . $exception->getMessage());
            return $this->respondError('PDF upload failed', 500);
        }
    }

    public function view(string $fileUuid)
    {
        $user = $this->resolveViewUser();
        if (!$user) return $this->respondUnauthorized();
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        try {
            $file = $this->fileService->requiredFile((int) $user->organization_id, $fileUuid);
            $path = $this->fileService->readablePath((int) $user->organization_id, $file);
            $name = preg_replace('/[^a-zA-Z0-9_\-.\x{0590}-\x{05FF}]/u', '_', $file['original_name']);

            return $this->response
                ->setHeader('Content-Type', 'application/pdf')
                ->setHeader('Content-Disposition', 'inline; filename="' . $name . '"')
                ->setHeader('Cache-Control', 'private, no-store')
                ->setBody(file_get_contents($path));
        } catch (DomainException $exception) {
            return $this->respondError($exception->getMessage(), 404);
        }
    }

    public function move(string $fileUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (
            !$this->userHasPermission($user, Permissions::EDIT_REPORTS)
            || !$this->userHasPermission($user, Permissions::ASSIGN_FOLDERS)
        ) {
            return $this->respondForbidden();
        }
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $data = $this->request->getJSON(true) ?? [];
        try {
            $existing = $this->fileService->requiredFile((int) $user->organization_id, $fileUuid);
            $file = $this->fileService->move(
                (int) $user->organization_id,
                $fileUuid,
                (string) ($data['folder_uuid'] ?? '')
            );
            $this->broadcastFileChange((int) $user->organization_id, [
                (string) $existing['folder_uuid'],
                (string) $file['folder_uuid'],
            ]);
            return $this->respondSuccess($this->publicFile($file), 'PDF moved');
        } catch (DomainException $exception) {
            return $this->respondError($exception->getMessage(), 422);
        }
    }

    public function rename(string $fileUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::EDIT_REPORTS)) {
            return $this->respondForbidden();
        }
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $data = $this->request->getJSON(true) ?? [];
        try {
            $file = $this->fileService->rename(
                (int) $user->organization_id,
                $fileUuid,
                (string) ($data['name'] ?? '')
            );
            $this->broadcastFileChange(
                (int) $user->organization_id,
                [(string) $file['folder_uuid']]
            );
            return $this->respondSuccess($this->publicFile($file), 'PDF renamed');
        } catch (DomainException $exception) {
            return $this->respondError($exception->getMessage(), 422);
        }
    }

    public function delete(string $fileUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        try {
            $file = $this->fileService->requiredFile((int) $user->organization_id, $fileUuid);
            $canDelete = (int) $file['created_by'] === (int) $user->user_id
                || $this->userHasPermission($user, Permissions::DELETE_REPORTS);
            if (!$canDelete) return $this->respondForbidden();

            $this->fileService->delete((int) $user->organization_id, $fileUuid);
            $this->broadcastFileChange(
                (int) $user->organization_id,
                [(string) $file['folder_uuid']]
            );
            return $this->respondSuccess(null, 'PDF deleted');
        } catch (DomainException $exception) {
            return $this->respondError($exception->getMessage(), 404);
        }
    }

    private function publicFile(array $file): array
    {
        return array_intersect_key($file, array_flip([
            'uuid',
            'folder_uuid',
            'original_name',
            'mime_type',
            'file_size',
            'created_by',
            'created_at',
            'updated_at',
        ]));
    }

    private function resolveViewUser(): ?object
    {
        $user = $this->checkToken();
        if ($user) return $user;

        $token = (string) ($this->request->getGet('token') ?? '');
        if ($token === '') return null;

        try {
            return $this->tokenService->decodeToken($token);
        } catch (Throwable) {
            return null;
        }
    }

    private function broadcastFileChange(int $organizationId, array $folderUuids): void
    {
        try {
            $users = \Config\Database::connect()->table('users')
                ->select('id')
                ->where('organization_id', $organizationId)
                ->where('status', 'active')
                ->where('deleted_at', null)
                ->get()
                ->getResultArray();
            $userIds = array_column($users, 'id');
            if (!$userIds) return;

            $this->webSocketService->send($userIds, 'folder_files_changed', [
                'folder_uuids' => array_values(array_unique($folderUuids)),
            ]);
        } catch (Throwable $exception) {
            log_message('error', '[OrganizationFolderFilesController] WebSocket notification failed: ' . $exception->getMessage());
        }
    }
}
