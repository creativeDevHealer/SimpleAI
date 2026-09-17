<?php

namespace App\Filters;

use App\Services\TokenService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class JwtAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {

        // Get current URI path
        $uri = $request->getUri();
        $path = $uri->getPath();

        // List of public routes that don't require user status check
        $publicRoutes = [
            'api/login',
            'api/register',
            'api/register/send-otp',
            'api/register/verify-otp',
            'api/auth/forgot-password',
            'api/auth/reset-password',
            'api/auth/verify-email',
            'api/auth/apple/token',
            'api/auth/google/token',
            'api/auth/refresh',
            'api/password/forgot',
            'api/password/verify-code',
            'api/password/reset',
            'api/invitations',
            'api/register/*',
            'api/public/*',
            // strpos() matching: the '*' entries above never match, so list the prefix itself.
            'api/public/',
            'api/settings/site_policy'
        ];

        // Check if current path matches any public route
        foreach ($publicRoutes as $publicRoute) {
            if (strpos($path, $publicRoute) !== false) {
                return $request; // Allow public routes
            }
        }



        $header = $request->getHeaderLine('Authorization');
        $token = $header && str_starts_with($header, 'Bearer ')
            ? trim(substr($header, 7))
            : $this->browserViewToken($request, $path);

        if (!$token) {
            return Services::response()
                ->setJSON(['error' => 'Token missing'])
                ->setStatusCode(401);
        }

        try {
            $tokenService = new TokenService();
            $tokenService->validate($token);

            // הטוקן תקף - Controllers משתמשים ב-checkToken() לקבלת הנתונים מה-cache
            return $request;
        } catch (\Throwable $e) {
            return Services::response()
                ->setJSON(['error' => 'Invalid or expired token'])
                ->setStatusCode(401);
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

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null) {}
}
