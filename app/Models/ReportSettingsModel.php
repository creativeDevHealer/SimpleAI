<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Report Settings Model
 * 
 * הגדרות דוח קבועות לפי ארגון
 * נתונים אלו יופיעו בכל דוחות הארגון
 */
class ReportSettingsModel extends Model
{
    protected $table            = 'report_settings';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;

    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;

    protected $allowedFields = [
        'organization_id',
        'inspector_uuid',         // UUID של הבודק הנבחר
        'show_inspector_details', // האם להציג פרטי בודק ב-PDF
        'education',              // פרטי השכלה
        'experience',             // ניסיון רלוונטי
        'professional_tools',     // כלי מקצועיים
        'inspection_principles',  // עקרונות הבדיקה
        'additional_notes',       // נקודות נוספות
        'signature',              // חתימה (base64 או URL)
        'vat_percent',            // אחוז מע"מ
        'supervision_percent',    // אחוז פיקוח
        'batzam_percent',         // בצ"מ (בלתי צפויים ומגוונים)
        'hide_toc',               // האם להסתיר תוכן עניינים ב-PDF
        'show_handled_issues',    // האם להציג תקלות שטופלו ב-PDF
        'hide_summary_boxes',     // האם להסתיר את ריבועי הסיכום ב-PDF
        'send_report_email',      // האם לשלוח את הדוח המופק במייל
        'attach_quote_drawing',   // האם לצרף את השרטוט כנספח ל-PDF של הצעת המחיר
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * Get settings by organization ID
     * 
     * @param int $organizationId
     * @return array|null
     */
    public function getByOrganization(int $organizationId): ?array
    {
        return $this->where('organization_id', $organizationId)->first();
    }

    public function isReportEmailEnabled(?array $settings): bool
    {
        if (!array_key_exists('send_report_email', $settings ?? [])) {
            return true;
        }

        return !in_array($settings['send_report_email'], [0, '0', false], true);
    }

    /**
     * Whether the quote drawing is attached to the quote PDF as an appendix.
     * On unless the organization turned it off, including for organizations
     * that have never opened the settings screen.
     */
    public function isQuoteDrawingAttached(?array $settings): bool
    {
        if (!array_key_exists('attach_quote_drawing', $settings ?? [])) {
            return true;
        }

        return !in_array($settings['attach_quote_drawing'], [0, '0', false], true);
    }

    /**
     * Save or update settings for organization
     * 
     * @param int $organizationId
     * @param array $data
     * @return bool
     */
    public function saveForOrganization(int $organizationId, array $data): bool
    {
        $existing = $this->getByOrganization($organizationId);

        $data['organization_id'] = $organizationId;

        if ($existing) {
            return $this->update($existing['id'], $data);
        } else {
            return $this->insert($data) !== false;
        }
    }
}
