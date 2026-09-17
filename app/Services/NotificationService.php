<?php

namespace App\Services;

use App\Models\NotificationModel;
use App\Models\FirebaseTokenModel;

class NotificationService
{
    protected $notificationModel;
    protected $firebaseTokenModel;
    protected $serverKey;

    public function __construct()
    {
        $this->notificationModel = new NotificationModel();
        $this->firebaseTokenModel = new FirebaseTokenModel();
        $this->serverKey = getenv('FIREBASE_SERVER_KEY');
    }


    /**
     * Create notification in DB and optionally send push
     */
    public function createNotification($userId, $type, $title, $message, $data = [], $sendPush = true)
    {
        $dataJson = json_encode($data);

        $notificationId = $this->notificationModel->insert([
            'user_id'    => $userId,
            'type'       => $type,
            'title'      => $title,
            'message'    => $message,
            'data'       => $dataJson,
            'is_read'    => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if ($sendPush) {
            $tokens = $this->firebaseTokenModel->where('user_id', $userId)->findAll();
            if (!empty($tokens)) {
                $this->sendPush(array_column($tokens, 'token'), $title, $message, $data);
            }
        }

        return $notificationId;
    }



    /**
     * Send notification(s) to WebSocket server
     *
     * @param array|string $users Single user_id or array of user_ids
     * @param string $type Notification type
     * @param array $data Extra payload
     */
    function notifyWebSocket($users, string $type, array $data = [])
    {
        // Always cast to array so we support both single & multiple users
        $users = (array) $users;

        $payload = [
            'users' => $users,  // multiple user IDs
            'type'  => $type,
            'data'  => $data,
        ];

        // Determine environment and websocket host/port
        $env = strtolower(trim((string) getenv('CI_ENVIRONMENT')));
        if ($env === '') {
            // default to production if not set
            $env = 'production';
        }

        // Allow overriding host/port via environment variables (useful for Docker, remote hosts, etc.)
        $wsHost = getenv('WEBSOCKET_HOST') ?: '127.0.0.1';
        $wsPort = getenv('WEBSOCKET_PORT') ?: ($env === 'development' ? '3001' : '3002');

        $url = "http://{$wsHost}:{$wsPort}/notify";

        $ch = curl_init($url); // WebSocket server endpoint
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        // small timeout so PHP doesn't hang if socket server is down
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);

        $response = curl_exec($ch);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            log_message('error', 'WebSocket notify error: ' . $error);
            return false;
        }

        return $response;
    }




    /**
     * Send Firebase Push only (without creating DB notification)
     * Public method for sending push notifications to specific user
     */
    public function sendPushToUser($userId, string $title, string $body, array $data = [])
    {
        $tokens = $this->firebaseTokenModel->where('user_id', $userId)->findAll();
        if (!empty($tokens)) {
            return $this->sendPush(array_column($tokens, 'token'), $title, $body, $data);
        }
        return false;
    }

    /**
     * Send Firebase Push
     */
    protected function sendPush(array $tokens, string $title, string $body, array $data = [])
    {
        $url = 'https://fcm.googleapis.com/fcm/send';
        $fields = [
            'registration_ids' => $tokens,
            'notification' => [
                'title' => $title,
                'body'  => $body,
            ],
            'data' => $data,
        ];

        $headers = [
            'Authorization: key=' . $this->serverKey,
            'Content-Type: application/json',
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
        $result = curl_exec($ch);
        curl_close($ch);

        return $result;
    }

    public function markAsRead(int $id, int $userId)
    {
        return $this->notificationModel->where('id', $id)->where('user_id', $userId)->set('is_read', 1)->update();
    }

    public function markAllAsRead(int $userId)
    {
        return $this->notificationModel->where('user_id', $userId)->set('is_read', 1)->update();
    }

    public function getUserNotifications(int $userId, int $limit = 20, int $offset = 0)
    {
        $notifications = $this->notificationModel
            ->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->findAll($limit, $offset);

        // Convert data from JSON string to object and is_read to int for each notification
        foreach ($notifications as &$notif) {
            if (!empty($notif['data'])) {
                $notif['data'] = json_decode($notif['data'], true);
            } else {
                $notif['data'] = null;
            }
            // Convert is_read to integer (0 or 1)
            $notif['is_read'] = (int) $notif['is_read'];
        }

        return $notifications;
    }



    public function getUserNotificationById($userId, $id)
    {
        $notification = $this->notificationModel
            ->where('user_id', $userId)
            ->where('id', $id)
            ->first();

        if ($notification) {
            if (!empty($notification['data'])) {
                $notification['data'] = json_decode($notification['data'], true);
            }
            // Convert is_read to integer (0 or 1)
            $notification['is_read'] = (int) $notification['is_read'];
        }

        return $notification;
    }

    /**
     * Delete a notification belonging to a user
     *
     * @param int $id
     * @param int $userId
     * @return bool|int
     */
    public function deleteNotification(int $id, int $userId)
    {
        return $this->notificationModel->where('id', $id)->where('user_id', $userId)->delete();
    }



    /**
     * Delete all notifications for a user
     *
     * @param int $userId
     * @return bool|int
     */
    public function deleteAllNotifications(int $userId)
    {
        return $this->notificationModel->where('user_id', $userId)->delete();
    }



    /**
     * Get unread notifications count for user
     */
    public function getUnreadCount(int $userId)
    {
        return $this->notificationModel
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->countAllResults();
    }
}
