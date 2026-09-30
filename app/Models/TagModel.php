<?php

namespace App\Models;

use CodeIgniter\Model;

class TagModel extends Model
{
    protected $table = 'tags';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $allowedFields = [
        'uuid',
        'name',
        'issue_name',
        'category_name',
        'area_name',
        'defect_text',
        'recommendation_text',
        'custom_standard_text',
        'is_active',
        'created_at',
        'updated_at',
        'deleted_at'
    ];

    protected $useTimestamps = true;
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';
    protected $deletedField = 'deleted_at';

    protected $validationRules = [
        'name' => 'required|max_length[255]',
    ];

    protected $validationMessages = [
        'name' => [
            'required' => 'Tag name is required',
            'max_length' => 'Tag name cannot be longer than 255 characters'
        ]
    ];

    /**
     * קבלת כל התגיות הפעילות
     */
    public function getActiveTags()
    {
        return $this->where('is_active', 1)
            ->where('deleted_at', null)
            ->orderBy('name', 'ASC')
            ->findAll();
    }

    /**
     * קבלת תגית לפי UUID
     */
    public function getByUuid($uuid)
    {
        return $this->where('uuid', $uuid)
            ->where('deleted_at', null)
            ->first();
    }

    /**
     * יצירת תגית חדשה
     */
    public function createTag($data)
    {
        // יצירת UUID אם לא סופק
        if (!isset($data['uuid']) || empty($data['uuid'])) {
            $data['uuid'] = $this->generateUUID();
        }

        // ודא שהזמנים נשמרים בפורמט נכון
        $now = date('Y-m-d H:i:s');
        $data['created_at'] = $now;
        $data['updated_at'] = $now;

        if ($this->insert($data)) {
            return $this->find($this->insertID());
        }

        return false;
    }

    /**
     * עדכון תגית
     */
    public function updateTag($id, $data)
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return $this->update($id, $data);
    }

    /**
     * מחיקה רכה של תגית
     */
    public function softDeleteTag($id)
    {
        return $this->delete($id);
    }

    /**
     * יצירת UUID ייחודי
     */
    private function generateUUID()
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff)
        );
    }
}
