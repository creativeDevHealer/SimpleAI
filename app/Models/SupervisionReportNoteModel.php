<?php

namespace App\Models;

use CodeIgniter\Model;

class SupervisionReportNoteModel extends Model
{
    protected $table      = 'supervision_report_notes';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'supervision_report_id',
        'note_type',
        'description',
        'image_path',
        'image_paths',
        'treatment_text',
        'sort_order',
        'created_at',
        'updated_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
}
