<?php

namespace App\Models;

use CodeIgniter\Model;

class MeetingSummaryNoteModel extends Model
{
    protected $table      = 'meeting_summary_notes';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'meeting_summary_report_id',
        'note_type',
        'description',
        'treatment_text',
        'sort_order',
        'created_at',
        'updated_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
}
