<?php

namespace App\Controllers\Api;

use App\Models\PaymentTokenModel;
use App\Models\UsersModel;

class PaymentTokenController extends BaseApiController
{
    /**
     * Get all payment tokens for user's organization
     * GET /api/payment-tokens
     */
    public function index()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }

            // Get user's organization
            $userModel = new UsersModel();
            $user = $userModel->find($userData->user_id);

            if (!$user || !$user['organization_id']) {
                return $this->respondError('Organization not found', 404);
            }

            $paymentTokenModel = new PaymentTokenModel();
            $tokens = $paymentTokenModel->getActiveTokens($user['organization_id']);

            // Hide sensitive data
            foreach ($tokens as &$token) {
                $token['token'] = '***' . substr($token['token'], -8); // Show only last 8 chars
                unset($token['deleted_at']);
            }

            return $this->respondSuccess([
                'tokens' => $tokens,
                'organization_id' => $user['organization_id']
            ]);
        } catch (\Exception $e) {
            log_message('error', 'Get payment tokens error: ' . $e->getMessage());
            return $this->respondError('Internal server error', 500);
        }
    }

    /**
     * Set a token as default
     * PUT /api/payment-tokens/:id/set-default
     */
    public function setDefault($tokenId)
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }

            // Get user's organization
            $userModel = new UsersModel();
            $user = $userModel->find($userData->user_id);

            if (!$user || !$user['organization_id']) {
                return $this->respondError('Organization not found', 404);
            }

            $paymentTokenModel = new PaymentTokenModel();

            // Verify token belongs to user's organization
            $token = $paymentTokenModel->find($tokenId);
            if (!$token || $token['organization_id'] != $user['organization_id']) {
                return $this->respondError('Token not found', 404);
            }

            // Set as default
            $success = $paymentTokenModel->setAsDefault($tokenId, $user['organization_id']);

            if ($success) {
                return $this->respondSuccess(['message' => 'Token set as default']);
            } else {
                return $this->respondError('Failed to set token as default', 500);
            }
        } catch (\Exception $e) {
            log_message('error', 'Set default token error: ' . $e->getMessage());
            return $this->respondError('Internal server error', 500);
        }
    }

    /**
     * Deactivate a token
     * DELETE /api/payment-tokens/:id
     */
    public function delete($tokenId)
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }

            // Get user's organization
            $userModel = new UsersModel();
            $user = $userModel->find($userData->user_id);

            if (!$user || !$user['organization_id']) {
                return $this->respondError('Organization not found', 404);
            }

            $paymentTokenModel = new PaymentTokenModel();

            // Verify token belongs to user's organization
            $token = $paymentTokenModel->find($tokenId);
            if (!$token || $token['organization_id'] != $user['organization_id']) {
                return $this->respondError('Token not found', 404);
            }

            // Cannot delete default token if there are other active tokens
            if ($token['is_default']) {
                $activeTokens = $paymentTokenModel->getActiveTokens($user['organization_id']);
                if (count($activeTokens) > 1) {
                    return $this->respondError('Cannot delete default token. Set another token as default first.', 400);
                }
            }

            // Soft delete
            $success = $paymentTokenModel->delete($tokenId);

            if ($success) {
                return $this->respondSuccess(['message' => 'Token deleted successfully']);
            } else {
                return $this->respondError('Failed to delete token', 500);
            }
        } catch (\Exception $e) {
            log_message('error', 'Delete token error: ' . $e->getMessage());
            return $this->respondError('Internal server error', 500);
        }
    }

    /**
     * Get default payment token
     * GET /api/payment-tokens/default
     */
    public function getDefault()
    {
        try {
            $userData = $this->checkToken();
            if (!$userData) {
                return $this->respondError('Unauthorized', 401);
            }

            // Get user's organization
            $userModel = new UsersModel();
            $user = $userModel->find($userData->user_id);

            if (!$user || !$user['organization_id']) {
                return $this->respondError('Organization not found', 404);
            }

            $paymentTokenModel = new PaymentTokenModel();
            $token = $paymentTokenModel->getDefaultToken($user['organization_id']);

            if (!$token) {
                return $this->respondError('No default payment token found', 404);
            }

            // Hide sensitive data
            $token['token'] = '***' . substr($token['token'], -8);
            unset($token['deleted_at']);

            return $this->respondSuccess($token);
        } catch (\Exception $e) {
            log_message('error', 'Get default token error: ' . $e->getMessage());
            return $this->respondError('Internal server error', 500);
        }
    }
}
