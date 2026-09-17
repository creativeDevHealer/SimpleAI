<?php

namespace App\Services;

class IssueAssignmentNotificationService
{
    public function dispatch(int $issueId, int $assignedUserId): bool
    {
        $db = \Config\Database::connect();
        $db->query(
            'UPDATE report_issues
             SET assignment_email_queued_at = NOW()
             WHERE id = ? AND assigned_user_id = ?
               AND assignment_email_queued_at IS NULL
               AND assignment_email_sent_at IS NULL',
            [$issueId, $assignedUserId]
        );

        if ($db->affectedRows() !== 1) {
            return false;
        }

        try {
            $payload = base64_encode(json_encode([
                'issue_id' => $issueId,
                'assigned_user_id' => $assignedUserId,
            ]));
            $command = sprintf(
                'php %s issue:send-assignment-email %s',
                escapeshellarg(ROOTPATH . 'spark'),
                escapeshellarg($payload)
            );

            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                pclose(popen('start /B ' . $command . ' > NUL 2>&1', 'r'));
            } else {
                exec($command . ' > /dev/null 2>&1 &');
            }

            log_message('info', "Issue assignment email queued for issue {$issueId}, user {$assignedUserId}");
            return true;
        } catch (\Throwable $e) {
            $db->table('report_issues')
                ->where('id', $issueId)
                ->where('assigned_user_id', $assignedUserId)
                ->where('assignment_email_sent_at', null)
                ->update(['assignment_email_queued_at' => null]);
            log_message('error', 'Failed to queue issue assignment email: ' . $e->getMessage());
            return false;
        }
    }

    public function resend(int $issueId, int $assignedUserId): bool
    {
        \Config\Database::connect()->table('report_issues')
            ->where('id', $issueId)
            ->where('assigned_user_id', $assignedUserId)
            ->where('deleted_at', null)
            ->update([
                'assignment_email_queued_at' => null,
                'assignment_email_sent_at' => null,
            ]);

        return $this->dispatch($issueId, $assignedUserId);
    }
}
