<?php

namespace App\Models;

use CodeIgniter\Model;

class PasswordResetModel extends Model
{
    protected $table            = 'password_resets';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['email', 'code', 'token', 'is_verified', 'created_at', 'expires_at'];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    protected array $casts = [];
    protected array $castHandlers = [];

    // Dates
    protected $useTimestamps = false;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    // Validation
    protected $validationRules      = [];
    protected $validationMessages   = [];
    protected $skipValidation       = false;
    protected $cleanValidationRules = true;

    // Callbacks
    protected $allowCallbacks = true;
    protected $beforeInsert   = [];
    protected $afterInsert    = [];
    protected $beforeUpdate   = [];
    protected $afterUpdate    = [];
    protected $beforeFind     = [];
    protected $afterFind      = [];
    protected $beforeDelete   = [];
    protected $afterDelete    = [];

    /**
     * Create a new password reset with verification code
     */
    public function createResetCode(string $email): string
    {
        // Delete old codes for this email
        $this->where('email', $email)->delete();

        // Generate 6-digit code
        $code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);

        // Code expires in 30 minutes
        $expiresAt = date('Y-m-d H:i:s', strtotime('+30 minutes'));

        $this->insert([
            'email'      => $email,
            'code'       => $code,
            'is_verified' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'expires_at' => $expiresAt,
        ]);

        return $code;
    }

    /**
     * Verify if code is valid and mark as verified
     */
    public function verifyCode(string $email, string $code): ?array
    {
        $reset = $this->where('email', $email)
            ->where('code', $code)
            ->where('expires_at >', date('Y-m-d H:i:s'))
            ->first();

        if ($reset) {
            // Mark as verified
            $this->update($reset['id'], [
                'is_verified' => true
            ]);
        }

        return $reset;
    }

    /**
     * Verify if code was verified and still valid
     */
    public function isVerified(string $email, string $code): ?array
    {
        $reset = $this->where('email', $email)
            ->where('code', $code)
            ->where('is_verified', 1)
            ->where('expires_at >', date('Y-m-d H:i:s'))
            ->first();

        return $reset;
    }
    /**
     * Delete reset record after use
     */
    public function deleteReset(string $email): bool
    {
        return $this->where('email', $email)->delete();
    }

    /**
     * Clean expired tokens (can be run by cron)
     */
    public function cleanExpiredTokens(): void
    {
        $this->where('expires_at <', date('Y-m-d H:i:s'))->delete();
    }
}
