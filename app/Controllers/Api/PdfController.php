<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use CodeIgniter\Controller;
use App\Models\ReportModel;
use App\Models\IssueModel;
use App\Models\IssueDefectModel;
use App\Models\IssueStandardModel;
use App\Models\IssueImageModel;
use App\Models\ReportCategoryModel;
use App\Models\UsersModel;
use App\Models\ReportSettingsModel;
use App\Models\InspectorModel;
use App\Models\OrganizationModel;
use App\Models\PdfRecordModel;
use App\Models\ResponseReportModel;
use App\Models\WorkLogModel;
use App\Models\WorkLogWorkerModel;
use App\Models\WorkLogNoteModel;
use App\Services\PdfQuotaService;
use App\Services\TokenService;
use App\Services\ReportPdfRenderingService;
use App\Traits\BrowsershotTrait;

/**
 * PDF Controller
 *
 * קונטרולר ראשי ליצירת דוחות PDF
 * משתמש ב-Browsershot ליצירת PDF מ-HTML
 */
class PdfController extends BaseApiController
{
    use BrowsershotTrait;

    protected ReportModel $reportModel;
    protected IssueModel $issueModel;
    protected IssueDefectModel $defectModel;
    protected IssueStandardModel $standardModel;
    protected IssueImageModel $imageModel;
    protected ReportCategoryModel $categoryModel;
    protected ReportSettingsModel $settingsModel;
    protected ResponseReportModel $responseReportModel;
    protected WorkLogModel $workLogModel;
    protected WorkLogWorkerModel $workLogWorkerModel;
    protected WorkLogNoteModel $workLogNoteModel;
    protected PdfQuotaService $pdfQuotaService;
    protected PdfRecordModel $pdfRecordModel;
    protected TokenService $tokenService;
    protected ReportPdfRenderingService $renderingService;

    /**
     * אתחול הקונטרולר
     */
    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);

        // אתחול המודלים
        $this->reportModel = new ReportModel();
        $this->issueModel = new IssueModel();
        $this->defectModel = new IssueDefectModel();
        $this->standardModel = new IssueStandardModel();
        $this->imageModel = new IssueImageModel();
        $this->categoryModel = new ReportCategoryModel();
        $this->settingsModel = new ReportSettingsModel();
        $this->responseReportModel = new ResponseReportModel();
        $this->workLogModel = new WorkLogModel();
        $this->workLogWorkerModel = new WorkLogWorkerModel();
        $this->workLogNoteModel = new WorkLogNoteModel();
        $this->pdfQuotaService = new PdfQuotaService();
        $this->pdfRecordModel = new PdfRecordModel();
        $this->tokenService = new TokenService();
        $this->renderingService = new ReportPdfRenderingService();
    }

    // =========================================================================
    // אימות
    // =========================================================================

    /**
     * פענוח JWT — מנסה Authorization header, אחר כך ?token= query param.
     * משמש לנקודות קצה שנפתחות בדפדפן (browser navigation) ולא יכולות לשלוח header.
     */
    private function resolveAuthUser(): ?object
    {
        // ניסיון ראשון: Authorization: Bearer <token>
        $decoded = $this->checkToken();
        if ($decoded) {
            return $decoded;
        }

        // ניסיון שני: ?token=<jwt> (לניווט דפדפן / InAppBrowser)
        $queryToken = $this->request->getVar('token');
        if ($queryToken) {
            try {
                return $this->tokenService->decodeToken($queryToken);
            } catch (\Exception $e) {
                return null;
            }
        }

        return null;
    }

    /**
     * בדיקת גישה לדוח רגיל לפי ארגון, בעלות והרשאת צפייה ארגונית.
     */
    private function userOwnsReport(array $report, object $userData): bool
    {
        if ($this->authorizeAdmin($userData)) {
            return true;
        }

        if ((int) ($report['organization_id'] ?? -1) !== (int) ($userData->organization_id ?? -1)) {
            return false;
        }

        if (
            (int) ($report['user_id'] ?? -1) === (int) ($userData->user_id ?? -1)
            || $this->userHasPermission($userData, Permissions::VIEW_ALL_REPORTS)
        ) {
            return true;
        }

        return $this->issueModel
            ->where('report_id', $report['id'])
            ->where('assigned_user_id', $userData->user_id)
            ->where('deleted_at', null)
            ->countAllResults() > 0;
    }

    private function issueAssigneeFilter(object $userData): ?int
    {
        if (
            $this->authorizeAdmin($userData)
            || $this->userHasPermission($userData, Permissions::VIEW_ALL_ISSUES)
        ) {
            return null;
        }

        return (int) $userData->user_id;
    }

    private function streamPdfRecord(array $record, string $fileName): \CodeIgniter\HTTP\ResponseInterface
    {
        $relativePath = ltrim((string) ($record['file_path'] ?? ''), '/\\');
        $fullPath = realpath(FCPATH . $relativePath);
        $publicRoot = realpath(FCPATH);

        if (!$fullPath || !$publicRoot || !str_starts_with($fullPath, $publicRoot . DIRECTORY_SEPARATOR)) {
            return $this->response->setStatusCode(404)->setBody('PDF not found');
        }

        $safeFileName = preg_replace('/[^a-zA-Z0-9_\-\.\x{0590}-\x{05FF}]/u', '_', $fileName);
        if (!str_ends_with(strtolower($safeFileName), '.pdf')) {
            $safeFileName .= '.pdf';
        }

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $safeFileName . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('Expires', '0')
            ->setBody(file_get_contents($fullPath));
    }

    /**
     * בדיקת בעלות על יומן עבודה.
     */
    private function userOwnsWorkLog(array $workLog, object $userData): bool
    {
        if ($this->authorizeAdmin($userData)) {
            return true;
        }
        return (int)($workLog['user_id'] ?? -1) === (int)($userData->user_id ?? -1);
    }

    // =========================================================================
    // פונקציות ציבוריות - Routes
    // =========================================================================

    /**
     * עמוד בדיקה להורדת PDF (GET)
     * נתיב: /pdf/test
     * 
     * @return string HTML
     */
    public function testPage()
    {
        // אדמין בלבד
        $userData = $this->resolveAuthUser();
        if (!$userData || !$this->authorizeAdmin($userData)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        // שליפת כל הדוחות הרגילים (מוגבל ל-50 האחרונים)
        $reports = $this->reportModel
            ->orderBy('created_at', 'DESC')
            ->limit(50)
            ->findAll();

        // שליפת כל דוחות התגובה (מוגבל ל-50 האחרונים)
        $responseReports = $this->responseReportModel
            ->orderBy('created_at', 'DESC')
            ->limit(50)
            ->findAll();

        // שליפת יומני עבודה (מוגבל ל-50 האחרונים)
        $workLogs = $this->workLogModel
            ->where('deleted_at', null)
            ->orderBy('created_at', 'DESC')
            ->limit(50)
            ->findAll();

        return view('pdf/test_page', [
            'reports'         => $reports,
            'responseReports' => $responseReports,
            'workLogs'        => $workLogs,
            'token'           => $this->request->getVar('token')
                ?? trim(str_replace('Bearer ', '', $this->request->getHeaderLine('Authorization') ?? '')),
        ]);
    }

    /**
     * תצוגה מקדימה של דוח בדפדפן (GET)
     * נתיב: /pdf/preview/{id}
     * 
     * @param int|string $idOrUuid - ID מספרי או UUID של הדוח
     * @return string HTML
     */
    public function preview($idOrUuid)
    {
        // אימות JWT
        $userData = $this->resolveAuthUser();
        if (!$userData) {
            return $this->response->setStatusCode(401)->setBody('Unauthorized');
        }

        // UUID בלבד — אין גישה לפי ID מספרי
        if (is_numeric($idOrUuid)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        // משיכת נתוני הדוח המלאים
        $reportData = $this->renderingService->getFullReportData($idOrUuid);

        if (!$reportData) {
            return $this->response->setStatusCode(404)->setBody('Report not found');
        }

        // בדיקת בעלות
        if (!$this->userOwnsReport($reportData['report'], $userData)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $reportData = $this->renderingService->getFullReportData(
            $idOrUuid,
            $this->issueAssigneeFilter($userData)
        );

        // הכנת הנתונים עם מספור
        $viewData = $this->renderingService->prepareReportViewData($reportData);

        // מניעת cache בדפדפן / WebView — תמיד להציג נתונים עדכניים
        $this->response->setHeader('Cache-Control', 'no-cache, no-store, must-revalidate');
        $this->response->setHeader('Pragma', 'no-cache');
        $this->response->setHeader('Expires', '0');

        // הצגת ה-View
        return view('pdf/report_template', $viewData);
    }

    /**
     * תצוגה מקדימה של האדר בלבד (GET)
     * נתיב: /pdf/header/{id}
     * 
     * @param int|string $idOrUuid - ID מספרי או UUID של הדוח
     * @return string HTML
     */
    public function previewHeader($idOrUuid)
    {
        // אימות JWT
        $userData = $this->resolveAuthUser();
        if (!$userData) {
            return $this->response->setStatusCode(401)->setBody('Unauthorized');
        }

        // UUID בלבד
        if (is_numeric($idOrUuid)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        // משיכת נתוני הדוח המלאים
        $reportData = $this->renderingService->getFullReportData($idOrUuid);

        if (!$reportData) {
            return $this->response->setStatusCode(404)->setBody('Report not found');
        }

        // בדיקת בעלות
        if (!$this->userOwnsReport($reportData['report'], $userData)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $reportData = $this->renderingService->getFullReportData(
            $idOrUuid,
            $this->issueAssigneeFilter($userData)
        );

        $report = $reportData['report'];
        $user = $reportData['user'];
        $organization = $reportData['organization'];
        $reportDate = !empty($report['visit_date'])
            ? date('d/m/Y', strtotime($report['visit_date']))
            : date('d/m/Y');

        // הצגת ה-View של ההאדר בתוך wrapper של HTML
        $headerContent = view('pdf/header_template', [
            'report' => $report,
            'user' => $user,
            'organization' => $organization,
            'reportDate' => $reportDate
        ]);

        return $headerContent;
    }

    /**
     * יצירת PDF והורדה (GET)
     * נתיב: /pdf/generate/{id}
     * 
     * @param int|string $idOrUuid - ID מספרי או UUID של הדוח
     * @return Response PDF file
     */
    public function generate($idOrUuid)
    {
        // אימות JWT
        $userData = $this->resolveAuthUser();
        if (!$userData) {
            return $this->response->setStatusCode(401)->setBody('Unauthorized');
        }

        // UUID בלבד
        if (is_numeric($idOrUuid)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        // משיכת נתוני הדוח המלאים
        $reportData = $this->renderingService->getFullReportData($idOrUuid);

        if (!$reportData) {
            return $this->response->setStatusCode(404)->setBody('Report not found');
        }

        // בדיקת בעלות
        if (!$this->userOwnsReport($reportData['report'], $userData)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $reportData = $this->renderingService->getFullReportData(
            $idOrUuid,
            $this->issueAssigneeFilter($userData)
        );

        // הכנת הנתונים עם מספור
        $viewData = $this->renderingService->prepareReportViewData($reportData);

        // רינדור ה-HTML
        $html = view('pdf/report_template', $viewData);

        // יצירת ה-PDF עם Browsershot
        $pdfContent = $this->generatePdfFromHtml($html, $reportData);

        if (!$pdfContent) {
            return $this->response->setStatusCode(500)->setBody('Failed to generate the PDF');
        }

        // שם הקובץ
        $fileName = $reportData['report']['file_name'] ?? 'report';
        $fileName = preg_replace('/[^a-zA-Z0-9_\-\.\x{0590}-\x{05FF}]/u', '_', $fileName);
        $fileName .= '_' . date('Y-m-d') . '.pdf';

        // החזרת ה-PDF להורדה
        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('Expires', '0')
            ->setBody($pdfContent);
    }

    /**
     * תצוגת PDF שנשמר בשרת (GET)
     * נתיב: /pdf/view/{id}
     * 
     * @param int|string $idOrUuid - ID מספרי או UUID של הדוח
     * @return Response PDF file (inline)
     */
    public function view($idOrUuid)
    {
        $userData = $this->resolveAuthUser();

        // UUID בלבד — ID מספרי חוסם מניעת IDOR
        if (is_numeric($idOrUuid)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        // משיכת נתוני הדוח למציאת הנתיב
        $reportData = $this->renderingService->getFullReportData($idOrUuid);

        if (!$reportData) {
            return $this->response->setStatusCode(404)->setBody('Report not found');
        }

        if ($userData && !$this->userOwnsReport($reportData['report'], $userData)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $report = $reportData['report'];
        $user = $reportData['user'];
        $organizationId = $user['organization_id'] ?? 'default';
        $userId = $user['id'] ?? 'unknown';
        if ($userData && $this->issueAssigneeFilter($userData) !== null) {
            $userId = (int) $userData->user_id;
        }
        $reportUuid = $report['uuid'];

        // נתיב לתיקייה
        $relativePath = 'uploads/pdfs/' . $organizationId . '/' . $userId . '/' . $reportUuid;
        $fullDir = FCPATH . $relativePath;

        // בדיקה אם התיקייה קיימת
        if (!is_dir($fullDir)) {
            return $this->response->setStatusCode(404)->setBody('PDF not found - the report has not been generated yet');
        }

        // מציאת הקובץ האחרון בתיקייה (כל קבצי PDF)
        $files = glob($fullDir . '/*.pdf');
        if (empty($files)) {
            return $this->response->setStatusCode(404)->setBody('PDF not found - the report has not been generated yet');
        }

        // מיון לפי תאריך שינוי (האחרון)
        usort($files, function ($a, $b) {
            return filemtime($b) - filemtime($a);
        });

        $latestFile = $files[0];
        $pdfContent = file_get_contents($latestFile);

        // שם הקובץ לתצוגה
        $fileName = $report['file_name'] ?? 'report';
        $fileName = preg_replace('/[^a-zA-Z0-9_\-\.\x{0590}-\x{05FF}]/u', '_', $fileName);
        $fileName .= '.pdf';

        // החזרת ה-PDF לתצוגה inline
        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $fileName . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('Expires', '0')
            ->setBody($pdfContent);
    }

    public function viewMine($reportUuid)
    {
        $userData = $this->resolveAuthUser();
        if (!$userData) {
            return $this->response->setStatusCode(401)->setBody('Unauthorized');
        }

        $reportData = $this->renderingService->getFullReportData($reportUuid);
        if (!$reportData) {
            return $this->response->setStatusCode(404)->setBody('Report not found');
        }
        if (!$this->userOwnsReport($reportData['report'], $userData)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $record = $this->pdfRecordModel->getLatestForUserReport(
            (int) $userData->user_id,
            (int) $reportData['report']['id']
        );
        if (!$record) {
            return $this->response->setStatusCode(404)->setBody('PDF not found - it has not been generated for you yet');
        }

        return $this->streamPdfRecord(
            $record,
            $reportData['report']['file_name'] ?? 'report'
        );
    }

    public function viewShared($recordUuid)
    {
        $record = $this->pdfRecordModel->getByUuid($recordUuid);
        if (!$record || empty($record['report_id'])) {
            return $this->response->setStatusCode(404)->setBody('PDF not found');
        }

        $report = $this->reportModel->find((int) $record['report_id']);
        if (!$report || !empty($report['deleted_at'])) {
            return $this->response->setStatusCode(404)->setBody('PDF not found');
        }

        return $this->streamPdfRecord($record, $report['file_name'] ?? 'report');
    }

    /**
     * יצירת PDF ושמירה בשרת (API)
     * נתיב: POST /api/pdf/save/{id}
     * 
     * @param int|string $idOrUuid - ID מספרי או UUID של הדוח
     * @return Response JSON
     */
    public function save($idOrUuid)
    {
        log_message('info', 'PDF Save called with ID: ' . $idOrUuid);

        $userData = $this->resolveAuthUser();
        if (!$userData) {
            return $this->respondUnauthorized();
        }

        if (is_numeric($idOrUuid)) {
            return $this->respondForbidden('Forbidden');
        }

        // משיכת נתוני הדוח המלאים
        $reportData = $this->renderingService->getFullReportData($idOrUuid);

        if (!$reportData) {
            return $this->response->setJSON([
                'status' => false,
                'message' => 'Report not found'
            ])->setStatusCode(404);
        }

        if (!$this->userOwnsReport($reportData['report'], $userData)) {
            return $this->respondForbidden('Forbidden');
        }

        $assigneeFilter = $this->issueAssigneeFilter($userData);
        if ($assigneeFilter !== null) {
            $reportData = $this->renderingService->getFullReportData($idOrUuid, $assigneeFilter);
        }

        // קבלת פרטי המשתמש והארגון
        $report = $reportData['report'];
        $user = $reportData['user'];
        $userId = (int) $userData->user_id;
        $organizationId = $user['organization_id'] ?? null;

        // בדיקת מכסת PDF (לפי ארגון ומשתמש)
        if ($organizationId) {
            $quotaCheck = $this->pdfQuotaService->canOrganizationGeneratePdf($organizationId, $userId);

            if (!$quotaCheck['allowed']) {
                log_message('warning', "PDF quota exceeded for organization {$organizationId}: " . $quotaCheck['reason']);

                // קביעת הודעת שגיאה לפי סיבת הכישלון
                $errorMessage = 'Monthly PDF generation quota exceeded';
                $errorCode = 'quota_exceeded';

                if (
                    strpos($quotaCheck['reason'], 'no active subscription') !== false ||
                    strpos($quotaCheck['reason'], 'No active subscription') !== false
                ) {
                    $errorMessage = 'No active subscription. A subscription is required to generate PDF reports';
                    $errorCode = 'no_active_subscription';
                } elseif (strpos($quotaCheck['reason'], 'exceeded') !== false) {
                    $used = $quotaCheck['used'] ?? 0;
                    $limit = $quotaCheck['limit'] ?? 0;
                    $errorMessage = "You have used up your monthly document quota. You have used {$used} of {$limit} reports";
                    $errorCode = 'quota_exceeded';
                }

                return $this->response->setJSON([
                    'status' => false,
                    'message' => $errorMessage,
                    'error_code' => $errorCode,
                    'data' => [
                        'reason' => $quotaCheck['reason'],
                        'used' => $quotaCheck['used'] ?? 0,
                        'limit' => $quotaCheck['limit'] ?? 0,
                        'remaining' => $quotaCheck['remaining'] ?? 0,
                        'is_unlimited' => $quotaCheck['is_unlimited'] ?? false
                    ]
                ]); // HTTP 200 עם status: false
            }
        }

        // הכנת הנתונים עם מספור
        $viewData = $this->renderingService->prepareReportViewData($reportData);

        // רינדור ה-HTML
        $html = view('pdf/report_template', $viewData);

        // יצירת ה-PDF עם Browsershot
        $pdfContent = $this->generatePdfFromHtml($html, $reportData);

        if (!$pdfContent) {
            return $this->response->setJSON([
                'status' => false,
                'message' => 'Failed to generate the PDF'
            ])->setStatusCode(500);
        }

        // קבלת פרטי הארגון והמשתמש
        $report = $reportData['report'];
        $user = $reportData['user'];
        $organizationId = $user['organization_id'] ?? 'default';
        $userId = (int) $userData->user_id;
        $reportUuid = $report['uuid'];

        // יצירת מבנה תיקיות: public/uploads/pdfs/{organization_id}/{user_id}/{report_uuid}/
        $relativePath = 'uploads/pdfs/' . $organizationId . '/' . $userId . '/' . $reportUuid;
        $fullDir = FCPATH . $relativePath;

        // יצירת תיקיות אם לא קיימות
        if (!is_dir($fullDir)) {
            mkdir($fullDir, 0755, true);
        }

        // שם הקובץ - שימוש ב-file_name מהדאטה בייס
        $baseFileName = !empty($report['file_name']) ? preg_replace('/[^a-zA-Z0-9_\-\.\x{0590}-\x{05FF}]/u', '_', $report['file_name']) : 'report';
        $fileName = $baseFileName . '_' . date('Y-m-d_H-i') . '.pdf';
        $filePath = $fullDir . '/' . $fileName;

        // שמירת הקובץ
        file_put_contents($filePath, $pdfContent);

        // יצירת URL לקובץ
        $fileUrl = base_url($relativePath . '/' . $fileName);

        // שליחת מייל בבקגראונד (לא חוסם את התשובה)
        $recipient = (new UsersModel())->find($userId);
        if (
            !empty($recipient['email']) &&
            $this->settingsModel->isReportEmailEnabled($reportData['reportSettings'] ?? null)
        ) {
            $this->sendReportEmailAsync(
                $recipient['email'],
                $recipient['first_name'] ?? '',
                $filePath,
                $fileName,
                $report
            );
        }

        $pdfRecord = null;

        // רישום הפקת PDF למעקב מכסה (לפי ארגון)
        if ($organizationId && is_numeric($organizationId)) {
            $pdfRecordId = $this->pdfRecordModel->recordGeneration(
                (int)$organizationId,
                $userId ? (int)$userId : null,
                $report['id'] ?? null,
                $report['uuid'] ?? null,
                '/' . $relativePath . '/' . $fileName,
                strlen($pdfContent)
            );
            if ($pdfRecordId !== false) {
                $pdfRecord = $this->pdfRecordModel->find((int) $pdfRecordId);
            }
        }

        // קבלת נתוני מכסה מעודכנים
        $quotaInfo = [];
        if ($organizationId && is_numeric($organizationId)) {
            $usage = $this->pdfQuotaService->getOrganizationPdfUsage((int)$organizationId);
            $quotaInfo = [
                'monthly_used' => $usage['monthly_count'],
                'monthly_limit' => $usage['monthly_limit'],
                'remaining' => $usage['remaining'],
                'is_unlimited' => $usage['is_unlimited']
            ];
        }

        // הכנת נתוני PDF usage לשמירה מקומית (אופליין)
        $pdfUsageData = [];
        if ($organizationId && is_numeric($organizationId)) {
            $usage = $this->pdfQuotaService->getOrganizationPdfUsage((int)$organizationId);

            // בניית אובייקט זהה למה ש-usePdfUsage מצפה
            $pdfUsageData = [
                'monthly_count' => $usage['monthly_count'] ?? 0,
                'total_count' => $usage['total_count'] ?? 0,
                'monthly_limit' => $usage['monthly_limit'] ?? 0,
                'is_unlimited' => $usage['is_unlimited'] ?? false,
                'remaining' => $usage['remaining'] ?? 0,
                'usage_percent' => $usage['usage_percent'] ?? 0,
                'plan_name' => $usage['plan_name'] ?? 'Trial',
                'plan_slug' => $usage['plan_slug'] ?? 'trial',
            ];
        }

        return $this->response->setJSON([
            'status' => true,
            'message' => 'PDF generated successfully',
            'data' => [
                'file_name' => $fileName,
                'file_url' => $fileUrl,
                'file_path' => '/' . $relativePath . '/' . $fileName,
                'file_size' => strlen($pdfContent),
                'has_current_user_pdf' => $pdfRecord !== null,
                'current_user_pdf_record_uuid' => $pdfRecord['uuid'] ?? null,
                'current_user_pdf_view_url' => base_url('pdf/mine/' . $reportUuid),
                'current_user_pdf_share_url' => !empty($pdfRecord['uuid'])
                    ? base_url('pdf/shared/' . $pdfRecord['uuid'])
                    : null,
                'quota' => $quotaInfo,
                'pdf_usage' => $pdfUsageData // ✅ נתונים מלאים לשמירה מקומית
            ]
        ]);
    }

    // =========================================================================
    // יומן עבודה - תצוגה מקדימה והורדת PDF לבדיקות
    // =========================================================================

    /**
     * תצוגת HTML של תבנית יומן עבודה (GET)
     * נתיב: /pdf/worklog/preview/{uuid}
     */
    public function previewWorkLog($uuid)
    {
        // אימות JWT
        $userData = $this->resolveAuthUser();
        if (!$userData) {
            return $this->response->setStatusCode(401)->setBody('Unauthorized');
        }

        $viewData = $this->buildWorkLogViewData($uuid);
        if ($viewData === null) {
            return $this->response->setStatusCode(404)->setBody('Work log not found');
        }

        // בדיקת בעלות
        if (!$this->userOwnsWorkLog($viewData['workLog'], $userData)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $this->response->setHeader('Cache-Control', 'no-cache, no-store, must-revalidate');
        return view('pdf/work_log_template', $viewData);
    }

    /**
     * הורדת PDF של יומן עבודה (GET)
     * נתיב: /pdf/worklog/generate/{uuid}
     */
    public function generateWorkLogPdf($uuid)
    {
        // אימות JWT
        $userData = $this->resolveAuthUser();
        if (!$userData) {
            return $this->response->setStatusCode(401)->setBody('Unauthorized');
        }

        $viewData = $this->buildWorkLogViewData($uuid);
        if ($viewData === null) {
            return $this->response->setStatusCode(404)->setBody('Work log not found');
        }

        // בדיקת בעלות
        if (!$this->userOwnsWorkLog($viewData['workLog'], $userData)) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $html = view('pdf/work_log_template', $viewData);
        $reportData = ['report' => $viewData['workLog'], 'user' => $viewData['user']];
        $pdfContent = $this->generatePdfFromHtml($html, $reportData);

        if (!$pdfContent) {
            return $this->response->setStatusCode(500)->setBody('Failed to generate the PDF');
        }

        $workLog = $viewData['workLog'];
        $fileName = !empty($workLog['file_name'])
            ? preg_replace('/[^a-zA-Z0-9_\-\.\x{0590}-\x{05FF}]/u', '_', $workLog['file_name'])
            : 'work_log';
        $fileName .= '_' . date('Y-m-d') . '.pdf';

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setBody($pdfContent);
    }

    /**
     * בניית נתוני View ליומן עבודה
     */
    protected function buildWorkLogViewData(string $uuid): ?array
    {
        $workLog = $this->workLogModel->where('uuid', $uuid)->first();
        if (!$workLog) return null;

        $workers = $this->workLogWorkerModel
            ->where('work_log_id', $workLog['id'])
            ->orderBy('sort_order', 'ASC')
            ->findAll();

        $notes = $this->workLogNoteModel
            ->where('work_log_id', $workLog['id'])
            ->orderBy('sort_order', 'ASC')
            ->findAll();

        foreach ($notes as &$note) {
            if (!empty($note['image_path'])) {
                $note['image_base64'] = $this->imageToBase64($note['image_path']);
            }
        }

        $usersModel = new UsersModel();
        $user = $usersModel->find($workLog['user_id']);

        $organization = null;
        $orgLogo = null;
        $organizationId = $user['organization_id'] ?? null;
        if ($organizationId) {
            $orgModel = new OrganizationModel();
            $organization = $orgModel->find($organizationId);
            if (!empty($organization['logo'])) {
                $orgLogo = $this->imageToBase64($organization['logo']);
            }
        }

        $settingsModel = new ReportSettingsModel();
        $settings = $settingsModel->where('organization_id', $organizationId)->first();

        $signature = null;
        if (!empty($workLog['receiver_signature'])) {
            $signature = str_starts_with($workLog['receiver_signature'], 'data:image/')
                ? $workLog['receiver_signature']
                : $this->imageToBase64($workLog['receiver_signature']);
        }

        return [
            'workLog'      => $workLog,
            'workers'      => $workers,
            'notes'        => $notes,
            'user'         => $user,
            'organization' => $organization,
            'orgLogo'      => $orgLogo,
            'settings'     => $settings,
            'signature'    => $signature,
        ];
    }

    // =========================================================================
    // צינור ההפקה (טעינת נתונים, מספור, חישוב סיכומים והכנת view) הועבר ל-
    // App\Services\ReportPdfRenderingService — הצינור המשותף לכל הפקות הדוח.
    // גישה דרך $this->renderingService->getFullReportData() / prepareReportViewData().
    // =========================================================================

    // =========================================================================
    // פונקציות עזר - תמונות
    // =========================================================================

    /**
     * המרת נתיב תמונה לנתיב מלא
     * 
     * @param string|null $imagePath
     * @return string
     */
    protected function getFullImagePath(?string $imagePath): string
    {
        if (empty($imagePath)) {
            return '';
        }

        // אם זה כבר URL מלא
        if (str_starts_with($imagePath, 'http://') || str_starts_with($imagePath, 'https://')) {
            return $imagePath;
        }

        // אם זה נתיב יחסי
        return base_url($imagePath);
    }

    // imageToBase64, compressImageForPdf, compressBase64ImageForPdf,
    // compressLogoForHeader, generatePdfFromHtml → App\Traits\BrowsershotTrait


    // =========================================================================
    // פונקציות עזר - שליחת מייל
    // =========================================================================

    /**
     * שליחת מייל בבקגראונד (אסינכרונית) באמצעות CodeIgniter Command
     * 
     * @param string $email - כתובת מייל של המשתמש
     * @param string $userName - שם המשתמש
     * @param string $filePath - נתיב מלא לקובץ PDF
     * @param string $fileName - שם הקובץ
     * @param array $report - פרטי הדוח
     * @return void
     */
    protected function sendReportEmailAsync(string $email, string $userName, string $filePath, string $fileName, array $report): void
    {
        try {
            // הכנת נתוני הדוח לפרמטרים
            $reportTitle = $report['title'] ?? 'New Report';
            $reportDate = !empty($report['visit_date'])
                ? date('d/m/Y', strtotime($report['visit_date']))
                : date('d/m/Y');

            // נתיב ל-spark (CodeIgniter CLI)
            $sparkPath = FCPATH . '../spark';

            // יצירת JSON עם כל הנתונים וקידוד ב-base64
            $data = [
                'email' => $email,
                'userName' => $userName,
                'filePath' => $filePath,
                'reportTitle' => $reportTitle,
                'reportDate' => $reportDate,
                'baseUrl' => base_url(), // ✅ העברת base_url לסביבת CLI
            ];
            $encodedData = base64_encode(json_encode($data));

            // בניית פקודה להרצת Command בבקגראונד - פרמטר אחד בלבד
            $command = sprintf(
                'php %s email:send-report %s',
                $sparkPath,
                $encodedData
            );

            // הרצה בבקגראונד לפי מערכת הפעלה
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                // Windows - הרצה בבקגראונד
                $fullCommand = 'start /B ' . $command . ' > NUL 2>&1';
                pclose(popen($fullCommand, 'r'));
            } else {
                // Linux/Unix - הרצה בבקגראונד
                $fullCommand = $command . ' > /dev/null 2>&1 &';
                exec($fullCommand);
            }

            log_message('info', 'Report email command queued for: ' . $email . ' (Title: ' . $reportTitle . ')');
        } catch (\Exception $e) {
            log_message('error', 'Failed to queue email command: ' . $e->getMessage());
            // במקרה של שגיאה, נסה לשלוח ישירות (fallback)
            try {
                $this->sendReportEmail($email, $userName, $filePath, $fileName, $report);
            } catch (\Exception $fallbackException) {
                log_message('error', 'Fallback email send also failed: ' . $fallbackException->getMessage());
            }
        }
    }

    /**
     * שליחת מייל עם קובץ PDF מצורף
     * 
     * @param string $email - כתובת מייל של המשתמש
     * @param string $userName - שם המשתמש
     * @param string $filePath - נתיב מלא לקובץ PDF
     * @param string $fileName - שם הקובץ
     * @param array $report - פרטי הדוח
     * @return bool
     */
    public function sendReportEmail(string $email, string $userName, string $filePath, string $fileName, array $report): bool
    {
        try {
            if (!file_exists($filePath)) {
                log_message('error', 'PDF file not found: ' . $filePath);
                return false;
            }

            $reportTitle = $report['title'] ?? 'New Report';
            $reportDate = !empty($report['visit_date'])
                ? date('d/m/Y', strtotime($report['visit_date']))
                : date('d/m/Y');

            $subject = 'SimpleAI report - ' . $reportTitle;
            $bodyHtml = view('emails/report_ready', [
                'userName'    => $userName,
                'reportTitle' => $reportTitle,
                'reportDate'  => $reportDate,
                'baseUrl'     => base_url(),
            ]);

            $fromName = 'SimpleAI';
            $fromHeader = $fromName . ' <simple@block-eng.net>';

            $gmailService = new \App\Services\GmailApiService();
            $sent = $gmailService->send($fromHeader, $email, $subject, $bodyHtml);

            if (!$sent) {
                log_message('error', 'Failed to send report email (fallback) to: ' . $email);
                return false;
            }

            log_message('info', 'Report email sent successfully (fallback) to: ' . $email);
            return true;
        } catch (\Exception $e) {
            log_message('error', 'Error sending report email: ' . $e->getMessage());
            return false;
        }
    }

    // =========================================================================
    // פונקציות עזר - פורמט
    // =========================================================================

    /**
     * פורמט תאריך לעברית
     * 
     * @param string|null $date
     * @return string
     */
    protected function formatDateHebrew(?string $date): string
    {
        if (empty($date)) {
            return '-';
        }

        $timestamp = strtotime($date);
        return date('d/m/Y', $timestamp);
    }

    /**
     * פורמט מספר טלפון
     * 
     * @param string|null $phone
     * @return string
     */
    protected function formatPhone(?string $phone): string
    {
        if (empty($phone)) {
            return '-';
        }

        // הסרת תווים מיותרים
        $phone = preg_replace('/[^0-9]/', '', $phone);

        // פורמט ישראלי
        if (strlen($phone) === 10 && str_starts_with($phone, '05')) {
            return substr($phone, 0, 3) . '-' . substr($phone, 3, 3) . '-' . substr($phone, 6);
        }

        return $phone;
    }
}
