<?php

namespace App\Models;

use CodeIgniter\Model;

class SupervisionReportModel extends Model
{
    protected $table      = 'supervision_reports';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'user_id',
        'organization_id',
        'project_name',
        'file_name',
        'log_date_from',
        'log_date_to',
        'serial_number',
        'address',
        'attendees',
        'additional_roles',
        'author_name',
        'receiver_signature',
        'supervisor_signature',
        'status',
        'folder_uuid',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField   = 'deleted_at';
}
