<?php

namespace App\Controllers\Api;

/**
 * Field reports from the app about things that can only fail on a real
 * device — today, an AR room scan that never opened or failed on the phone.
 *
 * Nothing is stored in the database: each report becomes one line in the
 * server log (writable/logs), tagged "[diagnostic]", with the user and
 * organization it came from. Everything is size-limited and stripped of
 * markup, so a report can never carry a payload of any size.
 */
class DiagnosticsController extends BaseApiController
{
    private const KINDS = ['ar_scan'];

    /**
     * POST /api/diagnostics
     * { kind: "ar_scan", code, stage, message, platform, user_agent }
     */
    public function create()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        $data = (array) ($this->request->getJSON(true) ?? []);
        $kind = (string) ($data['kind'] ?? '');
        if (!in_array($kind, self::KINDS, true)) {
            return $this->respondError('Unknown diagnostic kind', 422);
        }

        $clean = static fn($v, int $max = 200) => mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags((string) $v))), 0, $max);
        $line  = [
            'kind'       => $kind,
            'user_id'    => (int) ($user->user_id ?? 0),
            'org_id'     => (int) ($user->organization_id ?? 0),
            'code'       => $clean($data['code'] ?? '', 60),
            'stage'      => $clean($data['stage'] ?? '', 60),
            'message'    => $clean($data['message'] ?? '', 300),
            'platform'   => $clean($data['platform'] ?? '', 20),
            'user_agent' => $clean($data['user_agent'] ?? '', 300),
        ];

        log_message('warning', '[diagnostic] ' . json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $this->respondSuccess(null, 'Reported');
    }
}
