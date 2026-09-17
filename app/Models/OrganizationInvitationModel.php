<?php

namespace App\Models;

use CodeIgniter\Model;

class OrganizationInvitationModel extends Model
{
    protected $table      = 'organization_invitations';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $returnType = 'array';

    protected $allowedFields = [
        'organization_id',
        'organization_role_id',
        'email',
        'token',
        'status',
        'invited_by',
        'expires_at',
        'accepted_at',
        'created_at',
        'updated_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField   = 'deleted_at';

    /**
     * Find a still-valid pending invitation by token.
     */
    public function findValidByToken(string $token): ?array
    {
        $invite = $this->where('token', $token)
            ->where('status', 'pending')
            ->first();

        if (!$invite) {
            return null;
        }

        if (!empty($invite['expires_at']) && strtotime($invite['expires_at']) < time()) {
            return null;
        }

        return $invite;
    }

    /**
     * Count active (pending, non-expired) invitations for an organization.
     */
    public function countPending(int $organizationId): int
    {
        return $this->where('organization_id', $organizationId)
            ->where('status', 'pending')
            ->groupStart()
            ->where('expires_at >=', date('Y-m-d H:i:s'))
            ->orWhere('expires_at', null)
            ->groupEnd()
            ->countAllResults();
    }
}
