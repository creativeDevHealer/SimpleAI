<?php

namespace App\Models;

use CodeIgniter\Model;

class MyCategoriesModel extends Model
{
    protected $table      = 'my_categories';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'user_id',
        'name',
        'description',
        'icon',
        'color',
        'is_active',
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

    protected $validationRules = [
        'uuid'    => 'required|min_length[36]|max_length[36]',
        'user_id' => 'required|integer',  // user_id הוא מספר רגיל (INT), לא UUID
        'name'    => 'required|min_length[2]|max_length[255]',
    ];

    /**
     * קבלת כל הקטגוריות הפעילות של משתמש
     * @param string $userId - UUID של המשתמש
     * @return array
     */
    public function getUserActiveCategories($userId)
    {
        return $this->where('user_id', $userId)
            ->where('is_active', 1)
            ->where('deleted_at', null)
            ->findAll();
    }

    /**
     * קבלת קטגוריה לפי UUID
     * @param string $uuid
     * @return array|null
     */
    public function getByUuid($uuid)
    {
        return $this->where('uuid', $uuid)
            ->where('deleted_at', null)
            ->first();
    }

    /**
     * קבלת קטגוריה לפי UUID ומשתמש (לבטיחות)
     * @param string $uuid
     * @param string $userId
     * @return array|null
     */
    public function getByUuidAndUser($uuid, $userId)
    {
        return $this->where('uuid', $uuid)
            ->where('user_id', $userId)
            ->where('deleted_at', null)
            ->first();
    }

    /**
     * קבלת קטגוריה לפי UUID ומשתמש (כולל מחוקות)
     * לשימוש בסנכרון ועדכונים
     * @param string $uuid
     * @param string $userId
     * @return array|null
     */
    public function getByUuidAndUserWithDeleted($uuid, $userId)
    {
        return $this->withDeleted()
            ->where('uuid', $uuid)
            ->where('user_id', $userId)
            ->first();
    }

    /**
     * יצירת או עדכון קטגוריה (UPSERT)
     * @param array $data
     * @return bool|int
     */
    public function upsertByUuid($data)
    {
        if (!isset($data['uuid'])) {
            return false;
        }

        $existing = $this->where('uuid', $data['uuid'])->first();

        if ($existing) {
            // עדכון רשומה קיימת
            return $this->update($existing['id'], $data);
        } else {
            // הכנסת רשומה חדשה
            return $this->insert($data);
        }
    }

    /**
     * מחיקה רכה לפי UUID
     * @param string $uuid
     * @return bool
     */
    public function softDeleteByUuid($uuid)
    {
        $category = $this->getByUuid($uuid);
        if (!$category) {
            return false;
        }

        return $this->delete($category['id']);
    }

    /**
     * קבלת כל הקטגוריות של משתמש (כולל מחוקות) לסנכרון
     * @param string $userId
     * @param string|null $since - תאריך updated_at מינימלי (ISO 8601)
     * @return array
     */
    public function getAllForSync($userId, $since = null)
    {
        $builder = $this->where('user_id', $userId);

        if ($since) {
            $builder->where('updated_at >=', $since);
        }

        return $builder->withDeleted()->findAll();
    }
}
