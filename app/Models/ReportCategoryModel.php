<?php

namespace App\Models;

use CodeIgniter\Model;

class ReportCategoryModel extends Model
{
    protected $table      = 'report_categories';
    protected $primaryKey = 'id';

    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;

    protected $allowedFields = [
        'uuid',
        'report_id',
        'report_uuid',
        'name',
        'icon',
        'color',
        'display_order',
        'created_at',
        'updated_at',
        'deleted_at'
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    protected $validationRules = [
        'uuid'      => 'required|min_length[36]|max_length[36]',
        'name'      => 'required|min_length[2]|max_length[255]',
        'icon'      => 'permit_empty|max_length[255]',
        'color'     => 'permit_empty|max_length[20]'
    ];

    protected $validationMessages = [];
    protected $skipValidation     = false;

    protected $beforeInsert = ['generateUUID'];
    protected $beforeUpdate = [];

    /**
     * יצירת UUID אוטומטית אם לא סופק
     */
    protected function generateUUID(array $data)
    {
        if (empty($data['data']['uuid'])) {
            $data['data']['uuid'] = $this->createUUID();
        }
        return $data;
    }

    /**
     * יצירת UUID
     */
    private function createUUID(): string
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

    /**
     * קבלת קטגוריות של דוח ספציפי (לפי ID או UUID)
     */
    public function getCategoriesByReport($reportIdOrUuid)
    {
        return $this->groupStart()
            ->where('report_id', $reportIdOrUuid)
            ->orWhere('report_uuid', $reportIdOrUuid)
            ->groupEnd()
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /**
     * קבלת קטגוריה לפי UUID
     */
    public function getByUuid($uuid)
    {
        return $this->where('uuid', $uuid)
            ->where('deleted_at', null)
            ->first();
    }

    /**
     * יצירת או עדכון קטגוריה (UPSERT)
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
     * העתקת קטגוריה גלובלית לדוח
     */
    public function copyFromGlobal($reportId, $globalCategoryId)
    {
        $categoryModel = new CategoryModel();
        $globalCategory = $categoryModel->find($globalCategoryId);

        if (!$globalCategory) {
            return false;
        }

        return $this->insert([
            'report_id' => $reportId,
            'name'      => $globalCategory['name'],
            'icon'      => $globalCategory['icon']
        ]);
    }
}
