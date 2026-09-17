<?php

namespace App\Models;

use CodeIgniter\Model;

class SupervisionReportWorkerModel extends Model
{
    protected $table      = 'supervision_report_workers';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'supervision_report_id',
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
