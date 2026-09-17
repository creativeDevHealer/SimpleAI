<?php

namespace App\Models;

use CodeIgniter\Model;

class UsersModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;

    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;

    protected $allowedFields = [
        'organization_id',
        'organization_role_id',
        'uuid',
        'role',
        'email',
        'username',
        'google_id',
        'apple_id',
        'password',
        'otp_code',
        'otp_expires_at',
        'first_name',
        'last_name',
        'company_name',
        'website_url',
        'phone_mobile',
        'phone',
        'profile_image_url',
        'language',
        'status',
        'last_login',
        'is_free',
        'admin_notes'
    ];



    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';
}
