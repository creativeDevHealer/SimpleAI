<?php

namespace App\Services;

use Google\Client;
use Google\Service\Gmail;
use Google\Service\Gmail\Message;

class GmailApiService
{
    protected $client;
    protected $gmail;

    // The Workspace email address that will appear as sender (must exist in your domain)
    protected string $senderEmail = 'simple@block-eng.net';

    /** 'gmail' = Gmail API with the service account; 'smtp' = the SMTP account from .env */
    protected string $mode = 'gmail';

    public function __construct()
    {
        $serviceAccountPath = APPPATH . 'Config/simpleai-480718-9955e80aff2b.json';

        // Without the service account key (e.g. a staging server) send through the
        // SMTP account configured in .env (email.SMTPHost, …) when there is one.
        if (!file_exists($serviceAccountPath) && trim((string) env('email.SMTPHost')) !== '') {
            $this->mode = 'smtp';
            log_message('info', 'GmailApiService: no service account key, sending through SMTP ' . env('email.SMTPHost'));
            return;
        }

        log_message('info', 'GmailApiService: initializing (Service Account)');

        if (!class_exists(Client::class)) {
            log_message('error', 'Google Client library not found. Run "composer require google/apiclient".');
            throw new \RuntimeException('Google Client library not found. Run "composer require google/apiclient".');
        }

        if (!file_exists($serviceAccountPath)) {
            log_message('error', 'GmailApiService: service account JSON not found at: ' . $serviceAccountPath);
            throw new \RuntimeException('Service account JSON not found at: ' . $serviceAccountPath);
        }

        $this->client = new Client();
        $this->client->setAuthConfig($serviceAccountPath);
        $this->client->addScope(Gmail::GMAIL_SEND);
        // Impersonate the Workspace sender — required for Domain-Wide Delegation
        $this->client->setSubject($this->senderEmail);

        $this->gmail = new Gmail($this->client);

        log_message('info', 'GmailApiService: Service Account initialized, impersonating ' . $this->senderEmail);
    }

    /**
     * Send through the SMTP account from .env. Mail providers only accept their own
     * account as sender, so the address comes from email.fromEmail / email.SMTPUser;
     * the display name from $from is kept.
     */
    private function sendViaSmtp($from, $to, $subject, $bodyHtml, array $extraHeaders = [], ?string $attachmentPath = null): bool
    {
        $name = trim((string) env('email.fromName'));
        $address = trim((string) (env('email.fromEmail') ?: env('email.SMTPUser')));
        if (preg_match('/^\s*"?([^"<]*?)"?\s*<([^>]+)>\s*$/', (string) $from, $m)) {
            $name = trim($m[1]) !== '' ? trim($m[1]) : $name;
            $address = $address !== '' ? $address : trim($m[2]);
        } elseif ($address === '') {
            $address = trim((string) $from);
        }

        $email = \Config\Services::email(config('Email'), false);
        $email->setFrom($address, $name);
        $email->setTo($to);
        $email->setSubject($subject);
        $email->setMessage($bodyHtml);

        foreach ($extraHeaders as $hName => $hValue) {
            if (!is_string($hName) || !preg_match('/^[A-Za-z0-9-]+$/', $hName) || !is_string($hValue)) continue;
            if (in_array(strtolower($hName), ['from', 'to', 'subject'], true)) continue;
            $email->setHeader($hName, str_replace(["\r", "\n"], ' ', $hValue));
        }

        if ($attachmentPath && file_exists($attachmentPath)) {
            $email->attach($attachmentPath);
        }

        if ($email->send(false)) {
            log_message('info', 'GmailApiService: message sent via SMTP to ' . $to . ' subject=' . $subject);
            return true;
        }

        log_message('error', 'GmailApiService: SMTP send failed: ' . $email->printDebugger(['headers']));
        return false;
    }

    /**
     * Send an email using Gmail API (Service Account / Domain-Wide Delegation)
     *
     * @param string      $from         Sender header e.g. "Name <email@domain.com>"
     * @param string      $to           Recipient email
     * @param string      $subject      Email subject (UTF-8)
     * @param string      $bodyHtml     HTML body
     * @param array       $extraHeaders Additional headers (key => value)
     * @param string|null $attachmentPath  Full path to a file to attach (optional)
     */
    public function send($from, $to, $subject, $bodyHtml, array $extraHeaders = [], ?string $attachmentPath = null, int $maxRetries = 2): bool
    {
        if ($this->mode === 'smtp') {
            return $this->sendViaSmtp($from, $to, $subject, $bodyHtml, $extraHeaders, $attachmentPath);
        }

        $lastException = null;

        for ($attempt = 1; $attempt <= $maxRetries + 1; $attempt++) {
            try {
                $result = $this->sendOnce($from, $to, $subject, $bodyHtml, $extraHeaders, $attachmentPath);
                if ($result) return true;

                // sendOnce returned false without exception — no point retrying
                return false;
            } catch (\Throwable $e) {
                $lastException = $e;
                $isRetryable = str_contains($e->getMessage(), '503')
                    || str_contains($e->getMessage(), 'backendError')
                    || str_contains($e->getMessage(), 'UNAVAILABLE');

                if (!$isRetryable || $attempt > $maxRetries) {
                    log_message('error', 'GmailApiService: Gmail API send error: ' . $e->getMessage());
                    log_message('debug', 'GmailApiService: stack: ' . $e->getTraceAsString());
                    return false;
                }

                log_message('warning', 'GmailApiService: transient error (attempt ' . $attempt . '), retrying in 1s: ' . $e->getMessage());
                sleep(1);
            }
        }

        return false;
    }

    private function sendOnce($from, $to, $subject, $bodyHtml, array $extraHeaders = [], ?string $attachmentPath = null): bool
    {
        try {
            log_message('info', 'GmailApiService: preparing message from ' . $from . ' to ' . $to . ' subject=' . $subject);

            // Encode subject for non-ASCII characters (RFC 2047)
            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

            $boundary = '----=_Part_' . md5(uniqid((string)mt_rand(), true));

            // --- Headers ---
            $strRawMessage = "From: {$from}\r\n";
            $strRawMessage .= "To: {$to}\r\n";
            $strRawMessage .= "Subject: {$encodedSubject}\r\n";

            foreach ($extraHeaders as $hName => $hValue) {
                if (!is_string($hName) || !preg_match('/^[A-Za-z0-9-]+$/', $hName)) continue;
                if (!is_string($hValue)) continue;
                $cleanValue = str_replace(["\r", "\n"], ' ', $hValue);
                $strRawMessage .= $hName . ': ' . $cleanValue . "\r\n";
            }

            $strRawMessage .= "MIME-Version: 1.0\r\n";

            if ($attachmentPath && file_exists($attachmentPath)) {
                // Multipart message with attachment
                $strRawMessage .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n\r\n";
                $strRawMessage .= "--{$boundary}\r\n";
                $strRawMessage .= "Content-Type: text/html; charset=utf-8\r\n";
                $strRawMessage .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
                $strRawMessage .= quoted_printable_encode($bodyHtml) . "\r\n\r\n";

                $attachmentData = base64_encode(file_get_contents($attachmentPath));
                $attachmentName = '=?UTF-8?B?' . base64_encode(basename($attachmentPath)) . '?=';
                $strRawMessage .= "--{$boundary}\r\n";
                $strRawMessage .= "Content-Type: application/pdf; name=\"{$attachmentName}\"\r\n";
                $strRawMessage .= "Content-Transfer-Encoding: base64\r\n";
                $strRawMessage .= "Content-Disposition: attachment; filename=\"{$attachmentName}\"\r\n\r\n";
                $strRawMessage .= chunk_split($attachmentData) . "\r\n";
                $strRawMessage .= "--{$boundary}--";
            } else {
                // Simple HTML-only message
                $strRawMessage .= "Content-Type: text/html; charset=utf-8\r\n\r\n";
                $strRawMessage .= $bodyHtml;
            }

            // Gmail expects base64url (RFC 4648 §5) without padding
            $raw = strtr(base64_encode($strRawMessage), ['+' => '-', '/' => '_']);
            $raw = rtrim($raw, '=');

            $msg = new Message();
            $msg->setRaw($raw);

            $result = $this->gmail->users_messages->send('me', $msg);

            $msgId = is_object($result) && method_exists($result, 'getId') ? $result->getId() : null;
            log_message('info', 'GmailApiService: message sent via Gmail API' . ($msgId ? ' messageId=' . $msgId : ' (no id returned)'));

            return true;
        } catch (\Throwable $e) {
            // Rethrow so the retry wrapper in send() can handle it
            throw $e;
        }
    }
}
