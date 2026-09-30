<?php

namespace App\Controllers\Api;

use App\Models\UsersModel;
use App\Models\ReportModel;
use App\Models\OrganizationModel;
use App\Services\AdminReportTestService;

/**
 * AdminUserControlController
 *
 * מסך "בקרת משתמש" באדמין — נתוני משתמש בסיסיים + טאב דוחות עם פעולות טסט.
 * גישה לאדמין בלבד. כל הלוגיקה הכבדה נמצאת ב-Services; הקונטרולר דק.
 */
class AdminUserControlController extends BaseApiController
{
    protected UsersModel $usersModel;
    protected ReportModel $reportModel;
    protected OrganizationModel $organizationModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->usersModel        = new UsersModel();
        $this->reportModel       = new ReportModel();
        $this->organizationModel = new OrganizationModel();
    }

    /**
     * בדיקת הרשאת אדמין.
     * @return array{0:bool, 1:mixed, 2:object|null}
     */
    private function checkAdminAccess(): array
    {
        $user = $this->checkToken();
        if (!$user) {
            return [false, $this->respondError('Unauthorized', 401), null];
        }
        if (!$this->authorizeAdmin($user)) {
            return [false, $this->respondError('Admin access required', 403), null];
        }
        return [true, null, $user];
    }

    /**
     * נתוני משתמש בסיסיים לכותרת עמוד הבקרה.
     * GET /api/admin/user-control/{userId}/overview
     */
    public function overview(int $userId)
    {
        [$ok, $err] = $this->checkAdminAccess();
        if (!$ok) return $err;

        $user = $this->usersModel->find($userId);
        if (!$user) {
            return $this->respondError('User not found', 404);
        }

        $orgId       = $user['organization_id'] ?? null;
        $companyName = $user['company_name'] ?? null;
        if (empty($companyName) && $orgId) {
            $org = $this->organizationModel->find($orgId);
            $companyName = $org['name'] ?? null;
        }

        $employeesCount = 0;
        if ($orgId) {
            $employeesCount = $this->usersModel->where('organization_id', $orgId)->countAllResults();
        }

        $phone = !empty($user['phone_mobile']) ? $user['phone_mobile'] : ($user['phone'] ?? null);

        return $this->respondSuccess([
            'id'              => (int) $user['id'],
            'name'            => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')),
            'company'         => $companyName,
            'email'           => $user['email'] ?? null,
            'phone'           => $phone,
            'registered_at'   => $user['created_at'] ?? null,
            'status'          => $user['status'] ?? null,
            'employees_count' => $employeesCount,
            'reports_count'   => $this->reportModel->countUserReports($userId),
        ]);
    }

    /**
     * רשימת דוחות של המשתמש עם ספירות מצרפיות + pagination.
     * GET /api/admin/user-control/{userId}/reports?page=1&perPage=20
     */
    public function reports(int $userId)
    {
        [$ok, $err] = $this->checkAdminAccess();
        if (!$ok) return $err;

        $user = $this->usersModel->find($userId);
        if (!$user) {
            return $this->respondError('User not found', 404);
        }

        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = (int) ($this->request->getGet('perPage') ?? 20);
        $perPage = max(1, min($perPage, 100));
        $offset  = ($page - 1) * $perPage;

        $total = $this->reportModel->countUserReports($userId);
        $rows  = $this->reportModel->getUserReportsWithCounts($userId, $perPage, $offset);

        foreach ($rows as &$row) {
            $row['id']               = (int) $row['id'];
            $row['issues_count']     = (int) $row['issues_count'];
            $row['categories_count'] = (int) $row['categories_count'];
            $row['images_count']     = (int) $row['images_count'];
        }
        unset($row);

        return $this->respondSuccess([
            'items'      => $rows,
            'total'      => $total,
            'page'       => $page,
            'perPage'    => $perPage,
            'totalPages' => (int) ceil($total / $perPage),
        ]);
    }

    /**
     * Generate (טסט): הפקה מחדש של הדוח דרך צינור ההפקה המרכזי ושליחה
     * למייל של האדמין המחובר. לא נוגע בנתוני הלקוח.
     * POST /api/admin/user-control/{userId}/reports/{reportUuid}/generate
     */
    public function generateTest(int $userId, string $reportUuid)
    {
        [$ok, $err, $admin] = $this->checkAdminAccess();
        if (!$ok) return $err;

        $report = $this->findScopedReport($userId, $reportUuid);
        if (!$report) {
            return $this->respondError('Report not found', 404);
        }

        $adminUser  = $this->usersModel->find((int) ($admin->user_id ?? 0));
        $adminEmail = $adminUser['email'] ?? null;
        if (!$adminEmail) {
            return $this->respondError('No email address was found for the admin', 400);
        }

        $this->dispatchTest($report, $adminEmail, $adminUser);

        return $this->respondSuccess(
            ['queued' => true, 'email' => $adminEmail],
            'Generation has been queued. The report will be sent to your email'
        );
    }

    /**
     * Send Test Email (טסט): הפקה מחדש של הדוח ושליחתו לכתובת מייל שנבחרה.
     * לא נוגע בנתוני הלקוח.
     * POST /api/admin/user-control/{userId}/reports/{reportUuid}/send-test-email  { email }
     */
    public function sendTestEmail(int $userId, string $reportUuid)
    {
        [$ok, $err, $admin] = $this->checkAdminAccess();
        if (!$ok) return $err;

        $report = $this->findScopedReport($userId, $reportUuid);
        if (!$report) {
            return $this->respondError('Report not found', 404);
        }

        $data  = $this->request->getJSON(true) ?? [];
        $email = trim($data['email'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->respondError('Invalid email address', 400);
        }

        $adminUser = $this->usersModel->find((int) ($admin->user_id ?? 0));
        $this->dispatchTest($report, $email, $adminUser);

        return $this->respondSuccess(
            ['queued' => true, 'email' => $email],
            'Generation has been queued. The report will be sent to the selected address'
        );
    }

    /**
     * שליפת דוח מסונן לפי המשתמש (הגנה מפני גישה לדוח של משתמש אחר).
     */
    private function findScopedReport(int $userId, string $reportUuid): ?array
    {
        $report = $this->reportModel
            ->where('uuid', $reportUuid)
            ->where('user_id', $userId)
            ->where('deleted_at', null)
            ->first();

        return $report ?: null;
    }

    /**
     * הכנסת הפקת הטסט לתור (אסינכרוני, דרך spark command).
     */
    private function dispatchTest(array $report, string $email, ?array $adminUser): void
    {
        $userName = $adminUser
            ? trim(($adminUser['first_name'] ?? '') . ' ' . ($adminUser['last_name'] ?? ''))
            : '';
        $reportTitle = !empty($report['title']) ? $report['title'] : 'Report';

        (new AdminReportTestService())->dispatch($report['uuid'], $email, $userName, $reportTitle);
    }
}
