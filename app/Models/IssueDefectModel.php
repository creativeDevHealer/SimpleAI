<?php

namespace App\Models;

use CodeIgniter\Model;

class IssueDefectModel extends Model
{
    protected $table      = 'issue_defects';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'issue_id',
        'description',
        'created_at',
        'updated_at',
        'deleted_at'
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField  = 'deleted_at';

    protected $returnType = 'array';

    /**
     * קבלת כל הליקויים של תקלה
     */
    public function getByIssue($issueId)
    {
        return $this->where('issue_id', $issueId)
            ->orderBy('display_order', 'ASC')
            ->findAll();
    }

    /**
     * קבלת ליקוי לפי UUID
     */
    public function getByUuid($uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }
}
