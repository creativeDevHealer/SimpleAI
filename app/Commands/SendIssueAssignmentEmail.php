<?php

namespace App\Commands;

use App\Services\GmailApiService;
use CodeIgniter\CLI\BaseCommand;

class SendIssueAssignmentEmail extends BaseCommand
{
    protected $group = 'Email';
    protected $name = 'issue:send-assignment-email';
    protected $description = 'Send an issue assignment notification asynchronously';
    protected $usage = 'issue:send-assignment-email <base64EncodedJson>';

    public function run(array $params)
    {
        $environmentBaseUrl = $this->loadEnvironmentConfig();
        $baseUrl = filter_var($environmentBaseUrl, FILTER_VALIDATE_URL);
        if ($baseUrl && in_array(parse_url($baseUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
            config('App')->baseURL = rtrim($baseUrl, '/') . '/';
        }

        $data = json_decode(base64_decode($params[0] ?? ''), true);
        $issueId = (int) ($data['issue_id'] ?? 0);
        $assignedUserId = (int) ($data['assigned_user_id'] ?? 0);

        if (!$issueId || !$assignedUserId) {
            return EXIT_ERROR;
        }

        $db = \Config\Database::connect();
        $assignment = $db->table('report_issues')
            ->select('report_issues.id, report_issues.name AS issue_name, reports.uuid AS report_uuid, reports.title AS report_title, users.email, users.first_name, users.last_name')
            ->join('reports', 'reports.id = report_issues.report_id')
            ->join('users', 'users.id = report_issues.assigned_user_id')
            ->where('report_issues.id', $issueId)
            ->where('report_issues.assigned_user_id', $assignedUserId)
            ->where('report_issues.assignment_email_queued_at IS NOT NULL', null, false)
            ->where('report_issues.assignment_email_sent_at', null)
            ->where('report_issues.deleted_at', null)
            ->where('users.deleted_at', null)
            ->get()
            ->getRowArray();

        if (!$assignment || empty($assignment['email'])) {
            $db->table('report_issues')
                ->where('id', $issueId)
                ->where('assigned_user_id', $assignedUserId)
                ->where('assignment_email_sent_at', null)
                ->update(['assignment_email_queued_at' => null]);
            return EXIT_ERROR;
        }

        try {
            $userName = trim(($assignment['first_name'] ?? '') . ' ' . ($assignment['last_name'] ?? ''));
            $body = view('emails/issue_assigned', [
                'userName' => $userName,
                'issueName' => $assignment['issue_name'] ?? '',
                'reportTitle' => $assignment['report_title'] ?? '',
                'reportUrl' => $this->buildReportUrl($baseUrl ?: base_url(), $assignment['report_uuid']),
            ]);

            $sent = (new GmailApiService())->send(
                'SimpleAI <simple@block-eng.net>',
                $assignment['email'],
                'An issue was assigned to you - ' . ($assignment['report_title'] ?? 'Report'),
                $body
            );

            if (!$sent) {
                throw new \RuntimeException('Gmail API returned false');
            }

            $db->table('report_issues')
                ->where('id', $issueId)
                ->where('assigned_user_id', $assignedUserId)
                ->update(['assignment_email_sent_at' => date('Y-m-d H:i:s')]);
            return EXIT_SUCCESS;
        } catch (\Throwable $e) {
            $db->table('report_issues')
                ->where('id', $issueId)
                ->where('assigned_user_id', $assignedUserId)
                ->where('assignment_email_sent_at', null)
                ->update(['assignment_email_queued_at' => null]);
            log_message('error', 'Issue assignment email failed: ' . $e->getMessage());
            return EXIT_ERROR;
        }
    }

    protected function buildReportUrl(string $baseUrl, string $reportUuid): string
    {
        return rtrim($baseUrl, '/') . '/report/management/' . $reportUuid;
    }

    private function loadEnvironmentConfig(): ?string
    {
        $envFile = str_contains(ROOTPATH, 'dev.') ? '.env.development' : '.env.production';
        if (!file_exists(ROOTPATH . $envFile)) {
            $envFile = '.env';
        }
        if (file_exists(ROOTPATH . $envFile)) {
            $environment = \Dotenv\Dotenv::parse(file_get_contents(ROOTPATH . $envFile));
            $dotenv = \Dotenv\Dotenv::createImmutable(ROOTPATH, $envFile);
            $dotenv->safeLoad();
            foreach ($_ENV as $key => $value) {
                putenv("{$key}={$value}");
                $_SERVER[$key] = $value;
            }

            return $environment['app.baseURL'] ?? null;
        }

        return null;
    }
}
