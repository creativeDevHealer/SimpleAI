<?php

namespace App\Models;

use CodeIgniter\Model;

class InspectorModel extends Model
{
    protected $table = 'inspectors';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $protectFields = true;
    protected $allowedFields = [
        'uuid',
        'user_id',
        'name',
        'education',
        'experience',
        'professional_tools',
        'inspection_principles',
        'additional_notes',
        'is_default',
        'created_at',
        'updated_at',
        'deleted_at'
    ];

    // Dates
    protected $useTimestamps = true;
    protected $dateFormat = 'datetime';
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';
    protected $deletedField = 'deleted_at';

    // Validation
    protected $validationRules = [
        'uuid' => 'required|min_length[36]|max_length[36]',
        'user_id' => 'required|integer',
        'name' => 'required|min_length[2]|max_length[255]',
    ];

    protected $validationMessages = [
        'name' => [
            'required' => 'Inspector name is required',
            'min_length' => 'Inspector name must contain at least 2 characters',
        ],
    ];

    protected $skipValidation = false;
    protected $cleanValidationRules = true;

    // Callbacks
    protected $allowCallbacks = true;
    protected $beforeInsert = [];
    protected $afterInsert = [];
    protected $beforeUpdate = [];
    protected $afterUpdate = [];
    protected $beforeFind = [];
    protected $afterFind = [];
    protected $beforeDelete = [];
    protected $afterDelete = [];

    /**
     * קבלת כל הבודקים של משתמש
     */
    public function getInspectorsByUser(int $userId)
    {
        return $this->where('user_id', $userId)
            ->orderBy('is_default', 'DESC')
            ->orderBy('name', 'ASC')
            ->findAll();
    }

    /**
     * קבלת בודק לפי UUID
     */
    public function getByUuid(string $uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }

    /**
     * קבלת בודק ברירת המחדל של משתמש
     */
    public function getDefaultInspector(int $userId)
    {
        return $this->where('user_id', $userId)
            ->where('is_default', 1)
            ->first();
    }

    /**
     * הגדרת בודק כברירת מחדל (מבטל את כל האחרים)
     */
    public function setAsDefault(int $inspectorId, int $userId)
    {
        // ביטול כל בודקי ברירת המחדל של המשתמש
        $this->where('user_id', $userId)
            ->set(['is_default' => 0])
            ->update();

        // הגדרת הבודק הנוכחי כברירת מחדל
        return $this->update($inspectorId, ['is_default' => 1]);
    }

    /**
     * בדיקת מגבלת 5 בודקים למשתמש
     */
    public function canAddInspector(int $userId): bool
    {
        $count = $this->where('user_id', $userId)->countAllResults();
        return $count < 5;
    }

    /**
     * מחיקה קשיחה של בודקים שנמחקו לפני X ימים
     */
    public function hardDeleteOldRecords(int $days = 30)
    {
        $date = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        return $this->where('deleted_at <', $date)
            ->purgeDeleted();
    }
}
