<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class TokenService
{
    private string $secretKey;
    private string $algorithm = 'HS256';
    private int $expireTime = 86400; // 24 hours
    private static array $tokenCache = []; // Cache for decoded tokens

    public function __construct()
    {
        // רצוי לקרוא את המפתח מה-.env
        $this->secretKey = getenv('JWT_SECRET_KEY') ?: 'your-secret-key';
    }

    public function generateToken(array $data): string
    {
        $issuedAt = time();
        $expire = $issuedAt + $this->expireTime;

        $payload = array_merge($data, [
            'iat' => $issuedAt,
            'exp' => $expire,
        ]);

        return JWT::encode($payload, $this->secretKey, $this->algorithm);
    }

    public function decodeToken(string $token): object
    {
        // Check cache first
        $cacheKey = md5($token);
        if (isset(self::$tokenCache[$cacheKey])) {
            return self::$tokenCache[$cacheKey];
        }

        // Decode and cache
        $decoded = JWT::decode($token, new Key($this->secretKey, $this->algorithm));
        self::$tokenCache[$cacheKey] = $decoded;

        return $decoded;
    }

    public function validate(string $token): object
    {
        try {
            return $this->decodeToken($token);
        } catch (\Exception $e) {
            throw new \Exception('Invalid or expired token: ' . $e->getMessage());
        }
    }

    /**
     * Generate a refresh token, store its hash in the DB, and return the raw token.
     */
    public function generateRefreshToken(int $userId, string $deviceInfo = ''): string
    {
        $rawToken  = bin2hex(random_bytes(32)); // 256-bit random token
        $tokenHash = hash('sha256', $rawToken);

        $model = model('UserRefreshTokensModel');
        $model->insert([
            'user_id'     => $userId,
            'token_hash'  => $tokenHash,
            'device_info' => $deviceInfo !== '' ? substr($deviceInfo, 0, 255) : null,
            'expires_at'  => date('Y-m-d H:i:s', time() + 30 * 24 * 3600), // 30 days
            'revoked_at'  => null,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        return $rawToken;
    }

    /**
     * Validate a refresh token, revoke it, and issue a new one (rotation).
     * Returns ['user_id' => int, 'new_refresh_token' => string] or null if invalid.
     */
    public function validateAndRotateRefreshToken(string $rawToken): ?array
    {
        $tokenHash = hash('sha256', $rawToken);
        $model     = model('UserRefreshTokensModel');

        $record = $model
            ->where('token_hash', $tokenHash)
            ->where('revoked_at IS NULL')
            ->where('expires_at >', date('Y-m-d H:i:s'))
            ->first();

        if (!$record) {
            return null;
        }

        // Revoke the consumed token
        $model->update($record['id'], ['revoked_at' => date('Y-m-d H:i:s')]);

        // Issue a new refresh token (rotation)
        $newRawToken = $this->generateRefreshToken(
            (int) $record['user_id'],
            $record['device_info'] ?? ''
        );

        return [
            'user_id'           => (int) $record['user_id'],
            'new_refresh_token' => $newRawToken,
        ];
    }

    /**
     * Revoke a specific refresh token (logout).
     */
    public function revokeRefreshToken(string $rawToken): void
    {
        $tokenHash = hash('sha256', $rawToken);
        $model     = model('UserRefreshTokensModel');

        $record = $model->where('token_hash', $tokenHash)->first();
        if ($record && empty($record['revoked_at'])) {
            $model->update($record['id'], ['revoked_at' => date('Y-m-d H:i:s')]);
        }
    }
}
