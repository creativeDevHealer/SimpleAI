<?php

namespace App\Models;

use CodeIgniter\Model;

class ResponseReportModel extends Model
{
    protected $table      = 'response_reports';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'user_id',
        'organization_id',
        'folder_uuid',
        'title',
        'file_name',
        'client_name',
        'phone',
        'purpose',
        'address',
        'visit_date',
        'revisit_date',
        'editor_name',
        'inspector_name',
        'show_inspector_details',
        'include_testimony',
        'testimony_text',
        'structure_description',
        'structure_image',
        'documents_reviewed',
        'notes',
        'client_signature',
        'original_pdf_path',
        'mode',
        'status',
        'numbering_enabled',
        'claims_count',
        'ai_extracted_at',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField  = 'deleted_at';

    protected $returnType = 'array';

    /**
     * קבלת דוח תגובה לפי UUID
     */
    public function getByUuid(string $uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }

    /**
     * קבלת כל דוחות התגובה של משתמש
     */
    public function getByUser(int $userId)
    {
        return $this->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->findAll();
    }
}
