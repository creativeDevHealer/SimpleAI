<?php

namespace App\Models;

use CodeIgniter\Model;

class PaymentTokenModel extends Model
{
    protected $table            = 'payment_tokens';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;
    protected $protectFields    = true;

    protected $allowedFields = [
        'organization_id',
        'provider',
        'token',
        'token_expiry',
        'card_last4',
        'card_brand',
        'card_owner_name',
        'card_month',
        'card_year',
        'is_default',
        'is_active',
        'provider_data'
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    protected $validationRules = [
        'organization_id' => 'required|integer',
        'provider'        => 'required|string|max_length[50]',
        'token'           => 'required|string|max_length[255]',
    ];

    protected $validationMessages = [
        'organization_id' => [
            'required' => 'Organization ID is required',
        ],
        'provider' => [
            'required' => 'Provider is required',
        ],
        'token' => [
            'required' => 'Token is required',
        ],
    ];

    /**
     * Get default payment token for organization
     */
    public function getDefaultToken($organizationId, $provider = null)
    {
        $builder = $this->where('organization_id', $organizationId)
            ->where('is_active', 1)
            ->where('is_default', 1);

        if ($provider) {
            $builder->where('provider', $provider);
        }

        return $builder->first();
    }

    /**
     * Get all active tokens for organization
     */
    public function getActiveTokens($organizationId, $provider = null)
    {
        $builder = $this->where('organization_id', $organizationId)
            ->where('is_active', 1);

        if ($provider) {
            $builder->where('provider', $provider);
        }

        return $builder->orderBy('is_default', 'DESC')
            ->orderBy('created_at', 'DESC')
            ->findAll();
    }

    /**
     * Set token as default for organization
     */
    public function setAsDefault($tokenId, $organizationId)
    {
        // First, unset all other default tokens for this organization
        $this->where('organization_id', $organizationId)
            ->set(['is_default' => 0])
            ->update();

        // Then set this token as default
        return $this->update($tokenId, ['is_default' => 1]);
    }

    /**
     * Deactivate token
     */
    public function deactivateToken($tokenId)
    {
        return $this->update($tokenId, ['is_active' => 0]);
    }

    /**
     * Check if token is expired
     */
    public function isTokenExpired($tokenId)
    {
        $token = $this->find($tokenId);

        if (!$token || !$token['token_expiry']) {
            return true;
        }

        $expiryDate = \DateTime::createFromFormat('Ymd', $token['token_expiry']);
        $now = new \DateTime();

        return $expiryDate < $now;
    }
}
