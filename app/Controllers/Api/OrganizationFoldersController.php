<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Services\OrganizationFolderService;
use App\Services\WebSocketService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class OrganizationFoldersController extends BaseApiController
{
    protected OrganizationFolderService $folderService;
    protected WebSocketService $webSocketService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->folderService = new OrganizationFolderService();
        $this->webSocketService = new WebSocketService();
    }

    public function status()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        return $this->respondSuccess(
            $this->folderService->getStatus((int) $user->organization_id)
        );
    }

    public function snapshot()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $limit = (int) ($this->request->getGet('limit') ?? 500);
        $cursor = (int) ($this->request->getGet('cursor') ?? 0);

        return $this->respondSuccess($this->folderService->getSnapshot(
            (int) $user->organization_id,
            (int) $user->user_id,
            $this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS),
            $limit,
            $cursor
        ));
    }

    public function bootstrap()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::MANAGE_FOLDERS)) {
            return $this->respondForbidden();
        }
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $data = $this->request->getJSON(true) ?? [];
        try {
            $result = $this->folderService->bootstrap(
                (int) $user->organization_id,
                (int) $user->user_id,
                is_array($data['folders'] ?? null) ? $data['folders'] : [],
                is_array($data['assignments'] ?? null) ? $data['assignments'] : [],
                (string) ($data['default_folder_name'] ?? 'All reports'),
                $this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS)
            );
            $this->broadcastFolderChange(
                (int) $user->organization_id,
                (int) $result['revision']
            );
            return $this->respondSuccess($result, 'Organization folders initialized');
        } catch (InvalidArgumentException $exception) {
            return $this->respondError($exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            return $this->respondError($exception->getMessage(), 409);
        } catch (Throwable $exception) {
            log_message('error', '[OrganizationFoldersController::bootstrap] ' . $exception->getMessage());
            return $this->respondError('Folder initialization failed', 500);
        }
    }

    public function sync()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if ($planError = $this->checkOrganizationFeature($user)) return $planError;

        $data = $this->request->getJSON(true) ?? [];
        $operations = is_array($data['operations'] ?? null)
            ? $data['operations']
            : [];
        $sinceRevision = max(0, (int) ($data['since_revision'] ?? 0));
        $limit = (int) ($data['limit'] ?? 200);

        try {
            $operationResults = $this->folderService->processOperations(
                (int) $user->organization_id,
                (int) $user->user_id,
                $operations,
                [
                    'manage_folders' => $this->userHasPermission($user, Permissions::MANAGE_FOLDERS),
                    'assign_folders' => $this->userHasPermission($user, Permissions::ASSIGN_FOLDERS),
                    'edit_reports' => $this->userHasPermission($user, Permissions::EDIT_REPORTS),
                    'view_all_reports' => $this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS),
                ]
            );
            $changes = $this->folderService->getChanges(
                (int) $user->organization_id,
                (int) $user->user_id,
                $this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS),
                $sinceRevision,
                $limit
            );

            $completedRevisions = array_values(array_filter(array_map(
                static fn(array $result): int => ($result['status'] ?? '') === 'completed'
                    ? (int) ($result['revision'] ?? 0)
                    : 0,
                $operationResults
            )));
            if ($completedRevisions) {
                $this->broadcastFolderChange(
                    (int) $user->organization_id,
                    max($completedRevisions)
                );
            }

            return $this->respondSuccess([
                'operations' => $operationResults,
                'changes' => $changes,
            ]);
        } catch (InvalidArgumentException $exception) {
            return $this->respondError($exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            return $this->respondError($exception->getMessage(), 409);
        } catch (Throwable $exception) {
            log_message('error', '[OrganizationFoldersController::sync] ' . $exception->getMessage());
            return $this->respondError('Folder sync failed', 500);
        }
    }

    private function broadcastFolderChange(int $organizationId, int $revision): void
    {
        try {
            $rows = \Config\Database::connect()->table('users')
                ->select('id')
                ->where('organization_id', $organizationId)
                ->where('status', 'active')
                ->where('deleted_at', null)
                ->get()
                ->getResultArray();
            $userIds = array_column($rows, 'id');
            if (!$userIds) return;

            $this->webSocketService->send($userIds, 'folders_changed', [
                'revision' => $revision,
            ]);
        } catch (Throwable $exception) {
            log_message('error', '[OrganizationFoldersController] WebSocket notification failed: ' . $exception->getMessage());
        }
    }
}
