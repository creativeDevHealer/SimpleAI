<?php

namespace App\Models;

use CodeIgniter\Model;

class IssueStandardModel extends Model
{
    protected $table      = 'issue_standards';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'issue_id',
        'standard_uuid',
        'standard_image',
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
     * קבלת כל התקנים של תקלה
     */
    public function getByIssue($issueId)
    {
        return $this->where('issue_id', $issueId)->findAll();
    }

    /**
     * קבלת תקן לפי UUID
     */
    public function getByUuid($uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }
}
