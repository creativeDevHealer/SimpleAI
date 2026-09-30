<?php

namespace App\Models;

use CodeIgniter\Model;

class IssueImageModel extends Model
{
    protected $table      = 'issue_images';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'issue_id',
        'image_path',
        'original_path',
        'is_edited',
        'caption',
        'captured_lat',
        'captured_lng',
        'captured_at',
        'display_order',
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
     * קבלת כל התמונות של תקלה
     */
    public function getByIssue($issueId)
    {
        return $this->where('issue_id', $issueId)
            ->findAll();
    }

    /**
     * קבלת תמונה לפי UUID
     */
    public function getByUuid($uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }
}
