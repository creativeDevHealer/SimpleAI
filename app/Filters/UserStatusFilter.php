<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use App\Services\TokenService;

/**
 * User Status Filter
 * 
 * This filter checks if the authenticated user is:
 * - Not blocked (is_blocked = 0)
 * - Approved (is_approved = 1)
 * - Has an active subscription
 * 
 * The filter is applied to all API routes except public routes like login, register, etc.
 */
class UserStatusFilter implements FilterInterface
{
    /**
     * Do whatever processing this filter needs to do.
     * By default it should not return anything during
     * normal execution. However, when an abnormal state
     * is found, it should return an instance of
     * CodeIgniter\HTTP\Response. If it does, script
     * execution will end and that Response will be
     * sent back to the client, allowing for error pages,
     * redirects, etc.
     *
     * @param RequestInterface $request
     * @param array|null       $arguments
     *
     * @return RequestInterface|ResponseInterface|string|void
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        $response = Services::response();

        // Get current URI path
        $uri = $request->getUri();
        $path = $uri->getPath();

        // List of public routes that don't require user status check
        $publicRoutes = [
            'api/register',
            'api/settings/site_policy',
            'api/login',
            'api/auth/*',
            'api/auth/verify-code',
            'api/auth/reset-password',
            'api/auth/request-reset',
            'api/auth/apple/token',
            'api/auth/google/token',
            'api/password/forgot',
            'api/password/verify-code',
            'api/password/reset',
            'api/invitations',
            'api/public/', // documents shared with a client by secret link
            'api/me',
            'api/user/permissions',
            'api/payments',
            'api/subscriptions',
            'api/plans',
            'api/notifications',
            'api/import',
            'webhooks',
            'app-updates',
            'cron',
        ];

        // Check if current path matches any public route
        foreach ($publicRoutes as $publicRoute) {
            if (strpos($path, $publicRoute) !== false) {
                return $request; // Allow public routes
            }
        }

        // Get Authorization header (same as BaseApiController)
        $authHeader = $request->getHeaderLine('Authorization')
            ?: $request->getServer('HTTP_AUTHORIZATION');
        $token = $authHeader && str_starts_with($authHeader, 'Bearer ')
            ? trim(substr($authHeader, 7))
            : $this->browserViewToken($request, $path);
        if (!$token) {
            return $response->setJSON([
                'status' => 'error',
                'message' => 'Unauthorized - No token provided',
            ])->setStatusCode(401);
        }

        if (!$token) {
            return $response->setJSON([
                'status' => 'error',
                'message' => 'Unauthorized - Invalid token format',
            ])->setStatusCode(401);
        }

        // Decode JWT token using TokenService (same as BaseApiController)
        try {
            $tokenService = new TokenService();
            $decoded = $tokenService->decodeToken($token);

            if (!$decoded) {
                return $response->setJSON([
                    'status' => 'error',
                    'message' => 'Unauthorized - Invalid token',
                ])->setStatusCode(401);
            }

            $userId = $decoded->user_id ?? null;

            if (!$userId) {
                return $response->setJSON([
                    'status' => 'error',
                    'message' => 'Unauthorized - Invalid token',
                ])->setStatusCode(401);
            }

            // Get user from database (withDeleted to support restored accounts)
            $usersModel = model('UsersModel');
            $user = $usersModel->withDeleted()->find($userId);

            if (!$user || !empty($user['deleted_at'])) {
                return $response->setJSON([
                    'status' => 'error',
                    'message' => 'Unauthorized - User not found',
                ])->setStatusCode(401);
            }

            // Skip checks for admin users
            if ($user['role'] === 'admin') {
                return $request;
            }

            // Check if user is blocked
            if ($user['status'] == 0) {
                return $response->setJSON([
                    'status' => 'error',
                    'message' => 'Your account is inactive. Please contact support.',
                    'error_code' => 'USER_INACTIVE'
                ])->setStatusCode(403);
            }

            // Check if user is approved
            // if ($user['is_approved'] == 0) {
            //     return $response->setJSON([
            //         'status' => 'error',
            //         'message' => 'Your account is pending approval. Please wait for admin approval.',
            //         'error_code' => 'USER_NOT_APPROVED'
            //     ])->setStatusCode(403);
            // }

            // Check if user has an active subscription
            // $subscriptionModel = model('SubscriptionModel');
            // $activeSubscription = $subscriptionModel
            //     ->where('user_id', $userId)
            //     ->whereIn('status', ['active', 'cancelled']) // cancelled users can still use until end of period
            //     ->first();

            // if (!$activeSubscription) {
            //     return $response->setJSON([
            //         'status' => 'error',
            //         'message' => 'You do not have an active subscription. Please subscribe to access this feature.',
            //         'error_code' => 'NO_ACTIVE_SUBSCRIPTION'
            //     ])->setStatusCode(403);
            // }

            // All checks passed
            return $request;
        } catch (\Exception $e) {
            return $response->setJSON([
                'status' => 'error',
                'message' => 'Unauthorized - Invalid token',
                'error' => $e->getMessage()
            ])->setStatusCode(401);
        }
    }

    private function browserViewToken(RequestInterface $request, string $path): ?string
    {
        $isFolderFileView = strtoupper($request->getMethod()) === 'GET'
            && preg_match('#(?:^|/)api/folder-files/[0-9a-f-]{36}$#i', trim($path, '/')) === 1;
        if (!$isFolderFileView || !method_exists($request, 'getGet')) return null;

        $token = trim((string) $request->getGet('token'));
        return $token !== '' ? $token : null;
    }

    /**
     * Allows After filters to inspect and modify the response
     * object as needed. This method does not allow any way
     * to stop execution of other after filters, short of
     * throwing an Exception or Error.
     *
     * @param RequestInterface  $request
     * @param ResponseInterface $response
     * @param array|null        $arguments
     *
     * @return ResponseInterface|void
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Do nothing
    }
}
