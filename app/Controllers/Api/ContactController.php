<?php

namespace App\Controllers\Api;

use App\Models\UsersModel;

class ContactController extends BaseApiController
{
    /**
     * Submit contact form
     * POST /api/contact
     */
    public function submit()
    {
        try {
            // Check authentication
            $decoded = $this->checkToken();
            if (!$decoded) {
                return $this->fail('Unauthorized', 401);
            }

            // Get user details
            $usersModel = new UsersModel();
            $user = $usersModel->find($decoded->user_id);

            if (!$user) {
                return $this->fail('User not found', 404);
            }


            $input = $this->request->getJSON(true);

            // Prepare email data
            $emailData = [
                'user_id'   => $user['id'],
                'user_name' => $user['first_name'] . ' ' . $user['last_name'],
                'user_email' => $user['email'],
                'name'      => $input['name'],
                'email'     => $input['email'],
                'phone'     => $input['phone'] ?? '',
                'subject'   => $input['subject'],
                'message'   => $input['message'],
                'sent_at'   => date('Y-m-d H:i:s')
            ];

            // Here you can:
            // 1. Save to database (create a ContactMessages table)
            // 2. Send email notification
            // 3. Both

            // שליחת מייל לאדמין דרך Gmail API
            $emailBody = view('emails/contact_form', $emailData);

            $fromHeader = $input['name'] . ' <simple@block-eng.net>';
            $adminEmail = 'office@simpleai.co.il';
            $subject    = 'New contact request: ' . $input['subject'];

            $gmailService = new \App\Services\GmailApiService();
            if (!$gmailService->send($fromHeader, $adminEmail, $subject, $emailBody, ['Reply-To' => $input['email']])) {
                log_message('error', 'Failed to send contact email from: ' . $input['email']);
                return $this->fail('Failed to send message', 500);
            }

            // Log the contact submission
            log_message('info', 'Contact form submitted by user: ' . $user['id'] . ' - ' . $input['email']);

            return $this->respond([
                'status'  => 'success',
                'message' => 'Message sent successfully'
            ], 200);
        } catch (\Exception $e) {
            log_message('error', 'Contact form error: ' . $e->getMessage());
            return $this->fail('Internal server error', 500);
        }
    }
}
