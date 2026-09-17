<?php

namespace App\Traits;

use App\Libraries\Permissions;

/**
 * Shared helpers for the quote and invoice controllers.
 *
 * A quote or invoice is visible to the user who created it, and to members of
 * the same organization who hold `view_all_reports` (the same rule the reports use).
 */
trait QuoteAccessTrait
{
    /** Organization of the current user, read from the database so role/org changes apply at once. */
    protected function currentOrganizationId(object $user): ?int
    {
        $row = model('UsersModel')->find((int) $user->user_id);
        return !empty($row['organization_id']) ? (int) $row['organization_id'] : null;
    }

    protected function canAccessRecord(array $record, object $user): bool
    {
        if ((int) $record['user_id'] === (int) $user->user_id) {
            return true;
        }
        $orgId = $this->currentOrganizationId($user);
        return $orgId !== null
            && (int) ($record['organization_id'] ?? 0) === $orgId
            && $this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS);
    }

    /** JSON body, or form fields for multipart requests. */
    protected function input(): array
    {
        try {
            $data = $this->request->getJSON(true);
        } catch (\Throwable $e) {
            $data = null;
        }
        if (!is_array($data)) {
            $data = $this->request->getPost() ?: [];
        }
        return is_array($data) ? $data : [];
    }

    protected function quotePermissions(object $user): array
    {
        return [
            'can_create'    => $this->userHasPermission($user, Permissions::CREATE_REPORTS),
            'can_edit'      => $this->userHasPermission($user, Permissions::EDIT_REPORTS),
            'can_delete'    => $this->userHasPermission($user, Permissions::DELETE_REPORTS),
            'can_duplicate' => $this->userHasPermission($user, Permissions::DUPLICATE_REPORTS),
            'can_share'     => $this->userHasPermission($user, Permissions::SEND_REPORTS),
            'can_approve'   => $this->userHasPermission($user, Permissions::APPROVE_QUOTES),
        ];
    }

    /** Public page of a shared document, served by the web app (q = quote, i = invoice). */
    protected function publicDocumentUrl(string $kind, string $token): string
    {
        return rtrim(base_url(), '/') . '/' . $kind . '/' . $token;
    }
}
