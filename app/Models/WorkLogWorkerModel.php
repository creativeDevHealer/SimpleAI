<?php

namespace App\Models;

use CodeIgniter\Model;

class WorkLogWorkerModel extends Model
{
    protected $table      = 'work_log_workers';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'work_log_id',
        'contractor_name',
        'workers_count',
        'work_location',
        'work_description',
        'sort_order',
        'created_at',
        'updated_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
}
