<?php

namespace App\Services;

class WebSocketService
{
    /**
     * Get WebSocket server base URL
     */
    private function getBaseUrl(): string
    {
        $env = strtolower(trim((string) getenv('CI_ENVIRONMENT')));
        if ($env === '') {
            $env = 'production';
        }
        $wsHost = getenv('WEBSOCKET_HOST') ?: '127.0.0.1';
        $wsPort = getenv('WEBSOCKET_PORT') ?: ($env === 'development' ? '3001' : '3002');
        return "http://{$wsHost}:{$wsPort}";
    }

    /**
     * Send notification(s) to specific users via WebSocket server
     * @param array|string $users Single user_id or array of user_ids
     * @param string $type Event type (e.g. 'data_update', 'categories_updated')
     * @param array $data Extra payload
     * @return bool|string
     */
    public function send($users, string $type, array $data = [])
    {
        $users = (array) $users;
        $payload = [
            'users' => $users,
            'type'  => $type,
            'data'  => $data,
        ];

        return $this->post('/api/notify', $payload);
    }

    /**
     * Broadcast event to ALL connected clients
     * @param string $type Event type (e.g. 'categories_updated')
     * @param array $data Extra payload
     * @return bool|string
     */
    public function broadcast(string $type, array $data = [])
    {
        $payload = [
            'type' => $type,
            'data' => $data,
        ];

        return $this->post('/api/broadcast', $payload);
    }

    /**
     * Send POST request to WebSocket server
     * @param string $endpoint API endpoint path
     * @param array $payload JSON payload
     * @return bool|string
     */
    private function post(string $endpoint, array $payload)
    {
        $url = $this->getBaseUrl() . $endpoint;

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);

        $response = curl_exec($ch);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            log_message('error', "WebSocket {$endpoint} error: " . $error);
            return false;
        }
        return $response;
    }
}
