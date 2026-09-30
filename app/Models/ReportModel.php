<?php

namespace App\Models;

use CodeIgniter\Model;

class ReportModel extends Model
{
    protected $table      = 'reports';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'user_id',
        'organization_id',
        'title',
        'file_name',
        'client_name',
        'claim_number',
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
        'conclusions',
        'client_signature',
        'status',
        'created_at',
        'updated_at',
        'deleted_at',
        'synced',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * רשימת דוחות של משתמש עם ספירות מצרפיות (תקלות, קטגוריות, תמונות),
     * עם pagination. ללא N+1 — ספירות מבוצעות ב-correlated subqueries בשאילתה אחת.
     *
     * @param int $userId מזהה המשתמש (עורך הדוח)
     * @param int $limit  מספר שורות לעמוד
     * @param int $offset היסט
     * @return array<int, array<string, mixed>>
     */
    public function getUserReportsWithCounts(int $userId, int $limit, int $offset): array
    {
        return $this->select("
                reports.id,
                reports.uuid,
                reports.title,
                reports.status,
                reports.created_at,
                (SELECT COUNT(*) FROM report_issues ri
                    WHERE ri.report_id = reports.id AND ri.deleted_at IS NULL) AS issues_count,
                (SELECT COUNT(*) FROM report_categories rc
                    WHERE rc.report_id = reports.id AND rc.deleted_at IS NULL) AS categories_count,
                (SELECT COUNT(*) FROM issue_images img
                    JOIN report_issues ri2 ON img.issue_id = ri2.id
                    WHERE ri2.report_id = reports.id
                      AND ri2.deleted_at IS NULL
                      AND img.deleted_at IS NULL) AS images_count
            ")
            ->where('reports.user_id', $userId)
            ->where('reports.deleted_at', null)
            ->orderBy('reports.created_at', 'DESC')
            ->limit($limit, $offset)
            ->findAll();
    }

    /**
     * ספירת סך הדוחות של משתמש (לצורך pagination).
     */
    public function countUserReports(int $userId): int
    {
        return $this->where('user_id', $userId)
            ->where('deleted_at', null)
            ->countAllResults();
    }
}
