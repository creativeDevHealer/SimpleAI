<?php

namespace App\Models;

use CodeIgniter\Model;

class IssueModel extends Model
{
    protected $table      = 'report_issues';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'report_id',
        'report_uuid',
        'category_id',
        'name',
        'recommendation',
        'location',
        'custom_standard',
        'has_cost',
        'price_per_unit',
        'quantity',
        'unit',
        'status',
        'control_status',
        'assigned_user_id',
        'assignment_email_queued_at',
        'assignment_email_sent_at',
        'display_order',
        'is_synced',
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
     * קבלת כל התקלות של דוח מסוים
     */
    public function getByReport($reportId, ?int $assignedUserId = null)
    {
        $query = $this->select('report_issues.*, report_categories.name as category_name, report_categories.icon as category_icon')
            ->join('report_categories', 'report_categories.id = report_issues.category_id', 'left')
            ->where('report_issues.report_id', $reportId);

        if ($assignedUserId !== null) {
            $query->where('report_issues.assigned_user_id', $assignedUserId);
        }

        return $query
            ->orderBy('report_issues.id', 'ASC')
            ->findAll();
    }

    /**
     * קבלת תקלה לפי UUID
     */
    public function getByUuid($uuid)
    {
        return $this->where('uuid', $uuid)->first();
    }

    /**
     * קבלת תקלה מלאה עם כל הקשורים (ליקויים, תקנים, תמונות)
     */
    public function getFullIssue($issueId)
    {
        $issue = $this->find($issueId);
        if (!$issue) return null;

        // טעינת ליקויים
        $defectModel = new IssueDefectModel();
        $issue['defects'] = $defectModel->where('issue_id', $issueId)
            ->orderBy('created_at', 'ASC')
            ->findAll();

        // טעינת תקנים
        $standardModel = new IssueStandardModel();
        $issue['standards'] = $standardModel->where('issue_id', $issueId)
            ->orderBy('created_at', 'ASC')
            ->findAll();

        // טעינת תמונות
        $imageModel = new IssueImageModel();
        $issue['images'] = $imageModel->where('issue_id', $issueId)
            ->orderBy('created_at', 'ASC')
            ->findAll();

        return $issue;
    }

    /**
     * חישוב עלות כוללת של תקלה
     */
    public function calculateCost($issueId)
    {
        $issue = $this->find($issueId);
        if (!$issue || !$issue['has_cost']) return 0;

        return $issue['price_per_unit'] * $issue['quantity'];
    }

    /**
     * חיפוש הצעות מדורגות בשדות הליקוי, ההמלצה והמיקום.
     */
    public function searchIssueSuggestions(string $rawQuery, string $field = 'defect', int $limit = 3): array
    {
        $rawQuery = trim($rawQuery);

        if (mb_strlen($rawQuery) < 2) {
            return [];
        }

        $sources = [
            'defect' => ['table' => 'issue_defects', 'column' => 'description'],
            'recommendation' => ['table' => 'report_issues', 'column' => 'recommendation'],
            'location' => ['table' => 'report_issues', 'column' => 'location'],
        ];

        if (!isset($sources[$field])) {
            return [];
        }

        $table = $sources[$field]['table'];
        $column = $sources[$field]['column'];

        $db = \Config\Database::connect();

        // פיצול למילות חיפוש (לפחות 2 תווים, ללא סימני פיסוק)
        $rawWords = preg_split('/[\s,\.;:!?\"\'\/\-\(\)]+/u', $rawQuery);
        $words = array_values(array_filter(
            $rawWords,
            fn($w) => mb_strlen($w) >= 2
        ));

        if (empty($words)) {
            return [];
        }

        // בניית ביטויי LIKE עם ניקוד:
        // +100 לפרייז מלא, +10 לכל מילה בנפרד שמגיחה
        $scoreParts   = [];
        $filterParts  = [];

        // phrase match בונוס
        $safePhrase  = str_replace(['%', '_'], ['\%', '\_'], $rawQuery);
        $scoreParts[] = "CASE WHEN {$column} LIKE '%" . $db->escapeLikeString($safePhrase) . "%' ESCAPE '\\\\' THEN 100 ELSE 0 END";

        foreach ($words as $word) {
            $safeWord     = str_replace(['%', '_'], ['\%', '\_'], $word);
            $escapedWord  = $db->escapeLikeString($safeWord);
            $scoreParts[] = "CASE WHEN {$column} LIKE '%" . $escapedWord . "%' ESCAPE '\\\\' THEN 10 ELSE 0 END";
            $filterParts[] = "{$column} LIKE '%" . $escapedWord . "%' ESCAPE '\\\\'";
        }

        $scoreExpr  = '(' . implode(' + ', $scoreParts) . ')';
        $filterExpr = '(' . implode(' OR ', $filterParts) . ')';

        $limitInt = (int) $limit;

        $sql = "
                        SELECT   {$column}     AS value,
                     {$scoreExpr}   AS score,
                     COUNT(*)       AS frequency
                        FROM     {$table}
            WHERE    deleted_at IS NULL
                            AND    CHAR_LENGTH(TRIM({$column})) > 5
              AND    {$filterExpr}
                        GROUP BY {$column}
            HAVING   score > 0
            ORDER BY score DESC, frequency DESC
            LIMIT    {$limitInt}
        ";

        $result = $db->query($sql);

        return $result ? $result->getResultArray() : [];
    }

    public function searchDefectSuggestions(string $rawQuery, int $limit = 3): array
    {
        return array_map(
            static fn(array $suggestion) => [
                'description' => $suggestion['value'],
                'score' => $suggestion['score'],
                'frequency' => $suggestion['frequency'],
            ],
            $this->searchIssueSuggestions($rawQuery, 'defect', $limit)
        );
    }
}
