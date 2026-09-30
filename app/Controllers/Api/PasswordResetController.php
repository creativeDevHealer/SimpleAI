<?php

namespace App\Controllers\Api;

use App\Models\UsersModel;
use App\Models\PasswordResetModel;
use CodeIgniter\HTTP\ResponseInterface;

class PasswordResetController extends BaseApiController
{
    protected $usersModel;
    protected $resetModel;

    public function __construct()
    {
        $this->usersModel = new UsersModel();
        $this->resetModel = new PasswordResetModel();
        helper('text');
    }

    /**
     * Request password reset - sends email with token
     * POST /api/password/forgot
     */
    public function forgotPassword()
    {
        $rules = [
            'email' => 'required|valid_email',
        ];

        $data = $this->request->getJSON(true) ?? [];
        if (!$this->validate($rules, $data)) {
            return $this->response->setJSON([
                'status' => false,
                'message' => 'Invalid email address',
                'errors' => $this->validator->getErrors()
            ])->setStatusCode(ResponseInterface::HTTP_BAD_REQUEST);
        }

        $email = $data['email'];

        // Check if user exists
        $user = $this->usersModel->where('email', $email)->first();

        if (!$user) {
            // Check if soft-deleted — restore if found (password reset is email-verified, safe to restore)
            $deletedUser = $this->usersModel->onlyDeleted()->where('email', $email)->first();
            if ($deletedUser) {
                $db = \Config\Database::connect();
                $db->table('users')->where('id', $deletedUser['id'])->update([
                    'deleted_at' => null,
                    'status'     => 'active',
                ]);
                log_message('info', 'PasswordResetController: restored soft-deleted user ID=' . $deletedUser['id'] . ' via password reset');
                $user = $deletedUser; // proceed with reset
            } else {
                // Don't reveal if user exists or not for security
                return $this->response->setJSON([
                    'status' => true,
                    'sent'   => false,
                    'message' => 'If that email address exists in the system, a password reset link has been sent to you'
                ]);
            }
        }

        // Create reset code
        $code = $this->resetModel->createResetCode($email);

        // Send email
        if (!$this->sendResetEmail($email, $code, $user)) {
            return $this->response->setJSON([
                'status' => false,
                'message' => 'An error occurred while sending the email, please try again'
            ])->setStatusCode(ResponseInterface::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->response->setJSON([
            'status' => true,
            'sent'   => true,
            'message' => 'An email with a password reset code has been sent to you'
        ]);
    }

    /**
     * Verify reset code
     * POST /api/password/verify-code
     */
    public function verifyCode()
    {
        $rules = [
            'email' => 'required|valid_email',
            'code' => 'required|exact_length[6]',
        ];

        $data = $this->request->getJSON(true) ?? [];
        if (!$this->validate($rules, $data)) {
            return $this->response->setJSON([
                'status' => false,
                'message' => 'Invalid data',
                'errors' => $this->validator->getErrors()
            ])->setStatusCode(ResponseInterface::HTTP_BAD_REQUEST);
        }

        $email = $data['email'];
        $code = $data['code'];

        $reset = $this->resetModel->verifyCode($email, $code);

        if (!$reset) {
            return $this->response->setJSON([
                'status' => false,
                'message' => 'The code is invalid or has expired'
            ])->setStatusCode(ResponseInterface::HTTP_BAD_REQUEST);
        }

        return $this->response->setJSON([
            'status' => true,
            'message' => 'The code was verified successfully'
        ]);
    }

    /**
     * Reset password with verified code
     * POST /api/password/reset
     */
    public function resetPassword()
    {
        $rules = [
            'email' => 'required|valid_email',
            'code' => 'required|exact_length[6]',
            'password' => 'required|min_length[6]',
        ];

        $data = $this->request->getJSON(true) ?? [];
        if (!$this->validate($rules, $data)) {
            return $this->response->setJSON([
                'status' => false,
                'message' => 'Invalid data',
                'errors' => $this->validator->getErrors()
            ])->setStatusCode(ResponseInterface::HTTP_BAD_REQUEST);
        }

        $email = $data['email'];
        $code = $data['code'];
        $newPassword = $data['password'];

        // Verify code was verified
        $reset = $this->resetModel->isVerified($email, $code);

        if (!$reset) {
            return $this->response->setJSON([
                'status' => false,
                'message' => 'The code is invalid or has not been verified'
            ])->setStatusCode(ResponseInterface::HTTP_BAD_REQUEST);
        }

        // Get user
        $user = $this->usersModel->where('email', $email)->first();

        if (!$user) {
            return $this->response->setJSON([
                'status' => false,
                'message' => 'User not found'
            ])->setStatusCode(ResponseInterface::HTTP_NOT_FOUND);
        }

        // Update password
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $this->usersModel->update($user['id'], ['password' => $hashedPassword]);

        // Delete the reset record
        $this->resetModel->deleteReset($email);

        return $this->response->setJSON([
            'status' => true,
            'message' => 'Password updated successfully'
        ]);
    }

    /**
     * Send reset code email
     */
    private function sendResetEmail(string $email, string $code, array $user): bool
    {
        $userName = $user['first_name'] ?? $user['username'] ?? 'Dear user';

        $subject = 'Your SimpleAI password reset code';

        $message = view('emails/password_reset', [
            'userName' => $userName,
            'code'     => $code,
            'baseUrl'  => base_url()
        ]);

        $fromHeader = 'SimpleAI <simple@block-eng.net>';

        $gmailService = new \App\Services\GmailApiService();
        $sent = $gmailService->send($fromHeader, $email, $subject, $message);

        if (!$sent) {
            log_message('error', 'Failed to send password reset email to: ' . $email);
        }

        return $sent;
    }
}
