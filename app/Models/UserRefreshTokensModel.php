<?php

namespace App\Models;

use CodeIgniter\Model;

class UserRefreshTokensModel extends Model
{
    protected $table      = 'user_refresh_tokens';
    protected $primaryKey = 'id';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'user_id',
        'token_hash',
        'device_info',
        'expires_at',
        'revoked_at',
        'created_at',
    ];
}
