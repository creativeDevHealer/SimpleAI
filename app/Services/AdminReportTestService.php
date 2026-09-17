<?php

namespace App\Services;

/**
 * AdminReportTestService
 *
 * תזמור הפקת "טסט" של דוח עבור מסך בקרת המשתמש באדמין.
 *
 * חשוב: פעולה זו מיועדת לבדיקות בלבד ואינה נוגעת בנתוני הלקוח:
 *   - אינה שומרת PDF קבוע (uploads/pdfs)
 *   - אינה מעדכנת סטטוס/גרסה/generated_at
 *   - אינה רושמת מכסת הפקה (pdf_records)
 *
 * הזרימה: רינדור דרך צינור ההפקה המרכזי (ReportPdfRenderingService) →
 * כתיבת PDF זמני ל-writable/temp → צירוף למייל (GmailApiService) → מחיקת הקובץ הזמני.
 *
 * ההפקה נכנסת לתור/רקע דרך spark command (admin:test-generate-report), בדיוק
 * כמו שאר ההפקות במערכת — לעולם לא סינכרונית מתוך בקשת ה-HTTP של האדמין.
 */
class AdminReportTestService
{
    protected ReportPdfRenderingService $renderingService;

    public function __construct(?ReportPdfRenderingService $renderingService = null)
    {
        $this->renderingService = $renderingService ?? new ReportPdfRenderingService();
    }

    /**
     * הכנסת הפקת טסט לתור (הרצה אסינכרונית ברקע דרך spark command).
     * לא חוסם את בקשת ה-HTTP.
     */
    public function dispatch(string $reportUuid, string $email, string $userName, string $reportTitle, ?string $subject = null): void
    {
        $payload = [
            'reportUuid'  => $reportUuid,
            'email'       => $email,
            'userName'    => $userName,
            'reportTitle' => $reportTitle,
            'subject'     => $subject ?? ('בדיקת דוח (טסט) - ' . $reportTitle),
            'baseUrl'     => base_url(),
        ];

        $encodedData = base64_encode(json_encode($payload));
        $sparkPath   = FCPATH . '../spark';

        $command = sprintf('php %s admin:test-generate-report %s', $sparkPath, $encodedData);

        try {
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                pclose(popen('start /B ' . $command . ' > NUL 2>&1', 'r'));
            } else {
                exec($command . ' > /dev/null 2>&1 &');
            }
            log_message('info', '[ADMIN TEST GEN] Queued test generation for report ' . $reportUuid . ' → ' . $email);
        } catch (\Throwable $e) {
            log_message('error', '[ADMIN TEST GEN] Failed to queue command: ' . $e->getMessage());
        }
    }

    /**
     * ביצוע ההפקה בפועל (נקרא מתוך ה-spark command).
     * מפיק PDF זמני, שולח במייל ומוחק את הקובץ הזמני.
     *
     * @return bool האם המייל נשלח בהצלחה
     */
    public function process(string $reportUuid, string $email, string $userName, string $reportTitle, string $subject): bool
    {
        // 1. רינדור PDF דרך צינור ההפקה המרכזי (זהה להפקה רגילה)
        $pdfContent = $this->renderingService->renderReportPdf($reportUuid);
        if (!$pdfContent) {
            log_message('error', '[ADMIN TEST GEN] Rendering failed for report ' . $reportUuid);
            return false;
        }

        // 2. כתיבת PDF זמני מחוץ ל-public (writable/temp) — לא נגיש ללקוח.
        //    שימוש בתת-תיקייה ייחודית כך ששם הקובץ המצורף למייל יהיה קריא.
        $safeName     = preg_replace('/[^a-zA-Z0-9_\-\.\x{0590}-\x{05FF}]/u', '_', $reportTitle) ?: 'report';
        $downloadName = $safeName . '_' . date('Y-m-d') . '.pdf';

        $tempDir = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'temp'
            . DIRECTORY_SEPARATOR . 'admin_test_' . uniqid();
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $tempFile = $tempDir . DIRECTORY_SEPARATOR . $downloadName;

        if (file_put_contents($tempFile, $pdfContent) === false) {
            log_message('error', '[ADMIN TEST GEN] Failed to write temp PDF for report ' . $reportUuid);
            $this->cleanupTemp($tempFile, $tempDir);
            return false;
        }

        // 3. שליחת המייל עם ה-PDF המצורף
        $sent = false;
        try {
            $bodyHtml = view('emails/report_ready', [
                'userName'    => $userName,
                'reportTitle' => $reportTitle,
                'reportDate'  => date('d/m/Y'),
                'baseUrl'     => base_url(),
            ]);

            $fromName   = getenv('email.fromName') ?: 'SimpleAI';
            $fromHeader = $fromName . ' <simple@block-eng.net>';

            $gmailService = new GmailApiService();
            $sent = $gmailService->send($fromHeader, $email, $subject, $bodyHtml, [], $tempFile);

            if ($sent) {
                log_message('info', '[ADMIN TEST GEN] Test report emailed to ' . $email . ' (report ' . $reportUuid . ')');
            } else {
                log_message('error', '[ADMIN TEST GEN] Failed to email test report to ' . $email);
            }
        } catch (\Throwable $e) {
            log_message('error', '[ADMIN TEST GEN] Email error: ' . $e->getMessage());
        } finally {
            // 4. מחיקת הקובץ הזמני — המערכת נשארת כאילו לא בוצעה הפקה
            $this->cleanupTemp($tempFile, $tempDir);
        }

        return $sent;
    }

    /**
     * מחיקת קובץ ה-PDF הזמני והתת-תיקייה שלו.
     */
    private function cleanupTemp(string $tempFile, string $tempDir): void
    {
        if (is_file($tempFile)) {
            @unlink($tempFile);
        }
        if (is_dir($tempDir)) {
            @rmdir($tempDir);
        }
    }
}
