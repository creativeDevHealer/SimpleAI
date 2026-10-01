<?php

namespace App\Services;

use App\Models\ReportModel;
use App\Models\IssueModel;
use App\Models\IssueDefectModel;
use App\Models\IssueStandardModel;
use App\Models\IssueImageModel;
use App\Models\ReportCategoryModel;
use App\Models\ReportSettingsModel;
use App\Models\UsersModel;
use App\Models\OrganizationModel;
use App\Models\InspectorModel;
use App\Traits\BrowsershotTrait;

/**
 * ReportPdfRenderingService
 *
 * צינור ההפקה המרכזי של דוח PDF (טעינת נתונים → הכנת view → Browsershot).
 * מרכז את לוגיקת הרינדור כך שהיא משותפת בין ההפקה הרגילה (PdfController)
 * לבין הפקות טסט של האדמין, ללא שכפול קוד.
 *
 * חשוב: השירות מבצע *רק* רינדור. הוא אינו כותב קבצים, אינו מעדכן מכסות
 * ואינו נוגע בנתוני הלקוח.
 */
class ReportPdfRenderingService
{
    use BrowsershotTrait;

    protected ReportModel $reportModel;
    protected IssueModel $issueModel;
    protected IssueDefectModel $defectModel;
    protected IssueStandardModel $standardModel;
    protected IssueImageModel $imageModel;
    protected ReportCategoryModel $categoryModel;
    protected ReportSettingsModel $settingsModel;

    public function __construct()
    {
        $this->reportModel   = new ReportModel();
        $this->issueModel    = new IssueModel();
        $this->defectModel   = new IssueDefectModel();
        $this->standardModel = new IssueStandardModel();
        $this->imageModel    = new IssueImageModel();
        $this->categoryModel = new ReportCategoryModel();
        $this->settingsModel = new ReportSettingsModel();
    }

    /**
     * רינדור מלא של דוח ל-PDF בינארי.
     *
     * @param string $uuid UUID של הדוח
     * @return string|null תוכן ה-PDF (binary) או null בכישלון
     */
    public function renderReportPdf(string $uuid, ?int $assignedUserId = null): ?string
    {
        $reportData = $this->getFullReportData($uuid, $assignedUserId);
        if (!$reportData) {
            return null;
        }

        $viewData = $this->prepareReportViewData($reportData);
        $html     = view('pdf/report_template', $viewData);

        return $this->generatePdfFromHtml($html, $reportData);
    }

    /**
     * משיכת כל נתוני הדוח (תקלות, קטגוריות, תמונות, משתמש, ארגון, הגדרות).
     *
     * @param string $uuid UUID של הדוח
     * @return array|null
     */
    public function getFullReportData($uuid, ?int $assignedUserId = null): ?array
    {
        // UUID בלבד — ID מספרי אינו מתקבל
        $report = $this->reportModel->where('uuid', $uuid)->first();

        if (!$report) {
            return null;
        }

        $reportId = $report['id'];

        // שליפת קטגוריות הדוח - ממוינות לפי display_order (עם id כמשני)
        $categories = $this->categoryModel
            ->where('report_id', $reportId)
            ->where('deleted_at', null)
            ->orderBy('display_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        // שליפת תקלות
        $issuesQuery = $this->issueModel
            ->where('report_id', $reportId)
            ->where('deleted_at', null)
            ->orderBy('display_order', 'ASC')
            ->orderBy('id', 'ASC');
        if ($assignedUserId !== null) {
            $issuesQuery->where('assigned_user_id', $assignedUserId);
        }
        $issues = $issuesQuery->findAll();

        if ($assignedUserId !== null) {
            $visibleCategoryIds = array_flip(array_filter(array_column($issues, 'category_id')));
            $categories = array_values(array_filter(
                $categories,
                static fn(array $category): bool => isset($visibleCategoryIds[$category['id']])
            ));
        }

        // לכל תקלה - שליפת הליקויים, תקנים ותמונות
        foreach ($issues as &$issue) {
            // קטגוריה
            if (!empty($issue['category_id'])) {
                $category = $this->categoryModel->find($issue['category_id']);
                $issue['category_name'] = $category['name'] ?? null;
                $issue['category_icon'] = $category['icon'] ?? null;
            }

            // ליקויים
            $issue['defects'] = $this->getIssueDefects($issue['id']);

            // תקנים
            $issue['standards'] = $this->getIssueStandards($issue['id']);

            // תמונות
            $issue['images'] = $this->getIssueImages($issue['id']);
        }

        // משיכת פרטי המשתמש (עורך הדוח)
        $user = null;
        $organizationId = null;
        $organization = null;
        if (!empty($report['user_id'])) {
            $usersModel = new UsersModel();
            $user = $usersModel->find($report['user_id']);
            $organizationId = $user['organization_id'] ?? null;

            // משיכת פרטי הארגון (לוגו, שם וכו')
            if ($organizationId) {
                $organizationModel = new OrganizationModel();
                $organization = $organizationModel->find($organizationId);
            }
        }

        // משיכת הגדרות דוח לפי ארגון
        $reportSettings = null;
        if ($organizationId) {
            $reportSettings = $this->settingsModel->getByOrganization($organizationId);
        }

        // משיכת פרטי בודק אם נבחר
        // `reports` has no inspector_id column — the report carries inspector_name —
        // so reading the key directly threw as soon as a report had the inspector
        // details switched on, and the PDF failed with a 500. ReportCloneService
        // guards the same key the same way.
        $inspectorDetails = null;
        if (!empty($report['show_inspector_details']) && !empty($report['inspector_id'])) {
            $inspectorModel = new InspectorModel();
            $inspectorDetails = $inspectorModel->find($report['inspector_id']);
        }

        // אם אין הגדרות, נשתמש בברירות מחדל
        if (!$reportSettings) {
            $reportSettings = [
                'education' => '',
                'experience' => '',
                'professional_tools' => '',
                'inspection_principles' => '',
                'additional_notes' => '',
                'signature' => '',
                'vat_percent' => 18,
                'supervision_percent' => 10,
                'batzam_percent' => 0,
                'hide_toc' => false,
                'show_handled_issues' => true,
            ];
        }

        return [
            'report' => $report,
            'categories' => $categories,
            'issues' => $issues,
            'user' => $user,
            'organization' => $organization,
            'reportSettings' => $reportSettings,
            'inspectorDetails' => $inspectorDetails
        ];
    }

    /**
     * משיכת ליקויים של תקלה
     */
    protected function getIssueDefects(int $issueId): array
    {
        return $this->defectModel
            ->where('issue_id', $issueId)
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /**
     * משיכת תקנים של תקלה
     */
    protected function getIssueStandards(int $issueId): array
    {
        return $this->standardModel
            ->where('issue_id', $issueId)
            ->orderBy('created_at', 'ASC')
            ->findAll();
    }

    /**
     * משיכת תמונות של תקלה
     */
    protected function getIssueImages(int $issueId): array
    {
        return $this->imageModel
            ->where('issue_id', $issueId)
            ->orderBy('display_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /**
     * הכנת נתוני הדוח לתצוגה עם מספור
     */
    public function prepareReportViewData(array $reportData): array
    {
        $report = $reportData['report'];
        $categories = $reportData['categories'];
        $issues = $reportData['issues'];
        $user = $reportData['user'];
        $organization = $reportData['organization'];
        $reportSettings = $reportData['reportSettings'] ?? [];

        // מספור קטגוריות ותקלות
        $numberedCategories = $this->numberCategories($categories);
        $numberedIssues = $this->numberIssuesByCategory($issues, $numberedCategories);
        $numberedIssues = $this->preparePdfImageSources($numberedIssues);

        foreach (['structure_image', 'client_signature'] as $imageField) {
            if (!empty($report[$imageField])) {
                $report[$imageField . '_pdf_src'] = $this->imageToBase64($report[$imageField])
                    ?? $report[$imageField];
            }
        }
        if (!empty($reportSettings['signature'])) {
            $reportSettings['signature_pdf_src'] = $this->imageToBase64($reportSettings['signature'])
                ?? $reportSettings['signature'];
        }

        // חישוב סיכומים עם אחוזים מהגדרות הדוח
        $totals = $this->calculateTotals($numberedIssues, $reportSettings);

        // המרת לוגו ארגון ל-base64 עבור PDF
        $organizationLogoBase64 = null;
        if (!empty($organization['logo'])) {
            $logoPath = $organization['logo'];
            // הוספת uploads/ אם חסר
            if (!str_starts_with($logoPath, 'uploads/') && !str_starts_with($logoPath, 'http')) {
                $logoPath = 'uploads/' . $logoPath;
            }
            $organizationLogoBase64 = $this->imageToBase64($logoPath);
        }

        // בסיס URL לתמונות
        $baseUrl = rtrim(config('App')->baseURL, '/') . '/';

        return [
            'report' => $report,
            'categories' => $numberedCategories,
            'issues' => $numberedIssues,
            'user' => $user,
            'organization' => $organization,
            'organizationLogoBase64' => $organizationLogoBase64,
            'reportSettings' => $reportSettings,
            'totals' => $totals,
            'baseUrl' => $baseUrl,
            'generatedAt' => date('d/m/Y H:i'),
            'reportDate' => !empty($report['visit_date'])
                ? date('d/m/Y', strtotime($report['visit_date']))
                : date('d/m/Y')
        ];
    }

    /**
     * מכין מקורות תמונה מכווצים לרינדור ומונע עיבוד חוזר של אותו קובץ.
     */
    protected function preparePdfImageSources(array $issues): array
    {
        $cache = [];

        foreach ($issues as &$issue) {
            $imageProfiles = [
                'images' => ['path_field' => 'image_path', 'max_width' => 560, 'max_height' => 560, 'quality' => 68],
                'standards' => ['path_field' => 'standard_image', 'max_width' => 1000, 'max_height' => 1000, 'quality' => 75],
            ];

            foreach ($imageProfiles as $collection => $profile) {
                if (empty($issue[$collection]) || !is_array($issue[$collection])) {
                    continue;
                }

                foreach ($issue[$collection] as &$item) {
                    $imagePath = $item[$profile['path_field']] ?? null;
                    if (empty($imagePath)) {
                        continue;
                    }

                    $cacheKey = implode(':', [
                        $profile['max_width'],
                        $profile['max_height'],
                        $profile['quality'],
                        $imagePath,
                    ]);
                    if (!array_key_exists($cacheKey, $cache)) {
                        $cache[$cacheKey] = $this->imageToBase64(
                            $imagePath,
                            $profile['max_width'],
                            $profile['max_height'],
                            $profile['quality']
                        );
                    }

                    if ($cache[$cacheKey]) {
                        $item['pdf_src'] = $cache[$cacheKey];
                    }
                }
                unset($item);
            }
        }
        unset($issue);

        return $issues;
    }

    /**
     * מספור קטגוריות
     */
    protected function numberCategories(array $categories): array
    {
        $numbered = [];
        $index = 1;

        foreach ($categories as $category) {
            $category['number'] = $index;
            $category['display_number'] = $index . '.';
            $numbered[$category['id']] = $category;
            $index++;
        }

        return $numbered;
    }

    /**
     * מספור תקלות לפי קטגוריות
     */
    protected function numberIssuesByCategory(array $issues, array $numberedCategories): array
    {
        // קיבוץ תקלות לפי קטגוריה
        $issuesByCategory = [];
        foreach ($issues as $issue) {
            $catId = $issue['category_id'] ?? 0;
            if (!isset($issuesByCategory[$catId])) {
                $issuesByCategory[$catId] = [];
            }
            $issuesByCategory[$catId][] = $issue;
        }

        // מיפוי מספרי קטגוריות - לפי סדר הקטגוריות מה-DB (created_at ASC),
        // מספור רציף רק לקטגוריות שיש בהן תקלות — זהה לסדר שמציג ה-template
        $categoryNumberMapping = [];
        $newCategoryNumber = 1;
        foreach ($numberedCategories as $catId => $category) {
            if (!empty($issuesByCategory[$catId])) {
                $categoryNumberMapping[$catId] = $newCategoryNumber;
                $newCategoryNumber++;
            }
        }

        // מספור תקלות — לפי סדר הקטגוריות מה-DB
        $numberedIssues = [];
        foreach ($numberedCategories as $catId => $category) {
            $categoryIssues = $issuesByCategory[$catId] ?? [];
            if (empty($categoryIssues)) {
                continue;
            }

            $categoryNumber = $categoryNumberMapping[$catId] ?? 0;

            $issueIndex = 1;
            foreach ($categoryIssues as $issue) {
                $issue['category_number'] = $categoryNumber;
                $issue['issue_number'] = $issueIndex;
                $issue['display_number'] = $categoryNumber . '.' . $issueIndex;

                // מספור ליקויים
                $issue['defects'] = $this->numberDefects($issue['defects'] ?? [], $issue['display_number']);

                $numberedIssues[] = $issue;
                $issueIndex++;
            }
        }

        return $numberedIssues;
    }

    /**
     * מספור ליקויים בתוך תקלה
     */
    protected function numberDefects(array $defects, string $issueNumber): array
    {
        $numbered = [];
        $index = 1;

        foreach ($defects as $defect) {
            $defect['defect_number'] = $index;
            $defect['display_number'] = $issueNumber . '.' . $index;
            $numbered[] = $defect;
            $index++;
        }

        return $numbered;
    }

    /**
     * חישוב סיכומי עלויות
     */
    protected function calculateTotals(array $issues, array $reportSettings = []): array
    {
        $totalCost = 0;
        $issueCount = count($issues);
        $defectCount = 0;

        foreach ($issues as $issue) {
            // חישוב עלות
            if (!empty($issue['has_cost']) && !empty($issue['price_per_unit'])) {
                $quantity = $issue['quantity'] ?? 1;
                $totalCost += $issue['price_per_unit'] * $quantity;
            }

            // ספירת ליקויים
            $defectCount += count($issue['defects'] ?? []);
        }

        // אחוזים מהגדרות הדוח או ברירת מחדל
        $vatPercent = $reportSettings['vat_percent'] ?? 18;
        $supervisionPercent = $reportSettings['supervision_percent'] ?? 10;
        $batzamPercent = $reportSettings['batzam_percent'] ?? 0;

        // חישוב סכומות עם אחוזים
        $afterSupervision = $totalCost * (1 + $supervisionPercent / 100);
        $afterBatzam = $afterSupervision * (1 + $batzamPercent / 100);
        $finalTotal = $afterBatzam * (1 + $vatPercent / 100);

        return [
            'total_cost' => $totalCost,
            'formatted_cost' => number_format($totalCost, 2) . ' ₪',
            'issue_count' => $issueCount,
            'defect_count' => $defectCount,
            'vat_percent' => $vatPercent,
            'supervision_percent' => $supervisionPercent,
            'batzam_percent' => $batzamPercent,
            'after_supervision' => $afterSupervision,
            'after_batzam' => $afterBatzam,
            'final_total' => $finalTotal,
            'formatted_after_supervision' => number_format($afterSupervision, 2) . ' ₪',
            'formatted_after_batzam' => number_format($afterBatzam, 2) . ' ₪',
            'formatted_final_total' => number_format($finalTotal, 2) . ' ₪'
        ];
    }
}
