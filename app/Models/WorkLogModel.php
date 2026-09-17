<?php

namespace App\Models;

use CodeIgniter\Model;

class WorkLogModel extends Model
{
    protected $table      = 'work_logs';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'user_id',
        'organization_id',
        'project_name',
        'file_name',
        'log_date',
        'log_date_from',
        'log_date_to',
        'serial_number',
        'address',
        'weather',
        'work_hours',
        'project_manager',
        'site_manager',
        'additional_roles',
        'author_name',
        'receiver_signature',
        'supervisor_signature',
        'equipment_materials',
        'status',
        'folder_uuid',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField  = 'deleted_at';
}
