<?php

namespace App\Controllers\Api;

use CodeIgniter\Controller;
use CodeIgniter\API\ResponseTrait;
use App\Services\SubscriptionService;
use App\Services\TokenService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * @property \CodeIgniter\HTTP\IncomingRequest $request
 */
class BaseApiController extends Controller
{
    use ResponseTrait;

    protected TokenService $tokenService;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        // חובה לקרוא ל-initController של ההורה
        parent::initController($request, $response, $logger);

        // אתחול ה-Service כאן
        $this->tokenService = new TokenService();
    }

    /**
     * Check JWT token from Authorization header
     * @return object|null Decoded token object or null
     */
    protected function checkToken()
    {
        // getHeaderLine works in both production and CI4 feature tests;
        // getServer('HTTP_AUTHORIZATION') only works when the web server
        // populates $_SERVER (not guaranteed in all setups or in PHPUnit).
        $authHeader = $this->request->getHeaderLine('Authorization')
            ?: $this->request->getServer('HTTP_AUTHORIZATION');

        if (!$authHeader || !str_starts_with($authHeader, 'Bearer ')) {
            return null;
        }

        $token = trim(str_replace('Bearer ', '', $authHeader));
        if (!$token) return null;

        try {
            return $this->tokenService->decodeToken($token);
        } catch (\Exception $e) {
            return null;
        }
    }


    /**
     * Check if user has admin role
     * @param object $userData Decoded token object
     * @return bool
     */
    protected function authorizeAdmin($userData)
    {
        return isset($userData->role) && $userData->role === 'admin';
    }


    /**
     * Standardized success response
     * @param mixed $data
     * @param string $message
     * @param int $code
     */
    protected function respondSuccess($data = null, string $message = 'Success', int $code = 200)
    {
        return $this->respond([
            'status' => true,
            'message' => $message,
            'data' => $data
        ], $code);
    }

    /**
     * Standardized error response
     * @param string $message
     * @param int $code
     * @param mixed $errors
     */
    protected function respondError(string $message = 'Error', int $code = 400, $errors = null)
    {
        $response = [
            'status' => false,
            'message' => $message
        ];

        if ($errors) $response['errors'] = $errors;

        return $this->respond($response, $code);
    }

    /**
     * Unauthorized response
     * @param string $message
     */
    protected function respondUnauthorized(string $message = 'Unauthorized')
    {
        return $this->respondError($message, 401);
    }

    /**
     * Forbidden response (authenticated but lacking permission)
     * @param string $message
     */
    protected function respondForbidden(string $message = 'You do not have permission to perform this action')
    {
        return $this->respondError($message, 403);
    }

    /**
     * Plan-level gate for organization features.
     *
     * Returns a 403 response unless the organization belongs to a free account
     * or its active subscription plan has `has_organization = 1`.
     * Call this after checkToken() + permission guards in every org controller.
     *
     * @param object $userData Decoded JWT token object (has organization_id)
     * @return \CodeIgniter\HTTP\ResponseInterface|null
     */
    protected function checkOrganizationFeature(object $userData)
    {
        $organizationId = (int) ($userData->organization_id ?? 0);
        if ($organizationId <= 0) {
            return $this->respondForbidden('Your subscription plan does not include organization management');
        }

        $plan = (new SubscriptionService())->getOrganizationPlan($organizationId);
        if (!$plan || empty($plan['has_organization'])) {
            return $this->respondForbidden('Your subscription plan does not include organization management. Upgrade to the Expert plan to access this feature.');
        }

        return null;
    }

    /**
     * Per-request cache of resolved permission context, keyed by user id.
     * @var array<int, array{permissions: string[], is_owner: bool, role: ?array}>
     */
    private array $permissionContextCache = [];

    /**
     * Resolve the effective permission context for the authenticated user.
     * The organization Owner implicitly has every permission.
     *
     * @param object $userData Decoded JWT token object (has user_id, organization_id)
     * @return array{permissions: string[], is_owner: bool, role: ?array}
     */
    protected function getPermissionContext($userData): array
    {
        $userId = (int) ($userData->user_id ?? 0);
        if ($userId <= 0) {
            return ['permissions' => [], 'is_owner' => false, 'role' => null];
        }

        if (isset($this->permissionContextCache[$userId])) {
            return $this->permissionContextCache[$userId];
        }

        $usersModel = model('UsersModel');
        $user = $usersModel->find($userId);

        $context = ['permissions' => [], 'is_owner' => false, 'role' => null];

        if ($user) {
            $organizationId = (int) ($user['organization_id'] ?? 0);

            // Owner check: organizations.owner_id === current user id.
            if ($organizationId > 0) {
                $org = model('OrganizationModel')->find($organizationId);
                if ($org && (int) ($org['owner_id'] ?? 0) === $userId) {
                    $context['is_owner'] = true;
                }
            }

            // Resolve role + permissions.
            $roleId = (int) ($user['organization_role_id'] ?? 0);
            if ($roleId > 0) {
                $roleModel = model('OrganizationRoleModel');
                $role = $roleModel->find($roleId);

                // Defense-in-depth: if the assigned role was soft-deleted (stale
                // reference), fall back to a valid role of the same slug so a
                // real member never silently loses every permission.
                if (!$role) {
                    $stale = $roleModel->withDeleted()->find($roleId);
                    $slug  = $stale['slug'] ?? null;
                    if ($slug) {
                        $role = $roleModel
                            ->where('organization_id', $organizationId)
                            ->where('slug', $slug)
                            ->first()
                            ?: $roleModel->getSystemRole($slug);
                    }
                }

                if ($role) {
                    $context['role']        = $role;
                    $context['permissions'] = \App\Libraries\Permissions::sanitize($role['permissions'] ?? '[]');
                }
            }

            // Owner always has all permissions.
            if ($context['is_owner']) {
                $context['permissions'] = \App\Libraries\Permissions::all();
            }
        }

        $this->permissionContextCache[$userId] = $context;
        return $context;
    }

    /**
     * Check whether the authenticated user holds a given permission.
     *
     * @param object $userData   Decoded JWT token object
     * @param string $permission Permission key from App\Libraries\Permissions
     * @return bool
     */
    protected function userHasPermission($userData, string $permission): bool
    {
        $context = $this->getPermissionContext($userData);
        return in_array($permission, $context['permissions'], true);
    }

    /**
     * Whether the authenticated user is the owner of their organization.
     *
     * @param object $userData Decoded JWT token object
     * @return bool
     */
    protected function isOrganizationOwner($userData): bool
    {
        return $this->getPermissionContext($userData)['is_owner'];
    }

    /**
     * Attach a `created_by_name` field to each report row, resolved from user_id.
     * Used when a manager/owner views reports created by other members.
     *
     * @param array $rows Array of report rows (by reference), each with a user_id.
     */
    protected function attachCreatorNames(array &$rows): void
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn($r) => $r['user_id'] ?? null,
            $rows
        ))));
        if (empty($ids)) {
            return;
        }

        $users = model('UsersModel')
            ->select('id, first_name, last_name')
            ->whereIn('id', $ids)
            ->findAll();

        $map = [];
        foreach ($users as $u) {
            $map[(int) $u['id']] = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
        }
        foreach ($rows as &$r) {
            $r['created_by_name'] = $map[(int) ($r['user_id'] ?? 0)] ?? null;
        }
        unset($r);
    }


    protected function handleImageUpload($fieldName, $type = 'stadiums', $recordId = null, $oldFile = null, $single = false)
    {
        $file = $this->request->getFile($fieldName);

        if (!$file || !$file->isValid()) {
            return ['error' => 'Invalid or missing file'];
        }

        $validTypes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($file->getMimeType(), $validTypes)) {
            return ['error' => 'Invalid file type. Allowed: JPG, PNG, WEBP'];
        }

        $newName = uniqid() . '_' . $file->getRandomName();

        $uploadPath = FCPATH . '/uploads/' . $type;
        if ($recordId) {
            $uploadPath .= '/' . $recordId;
        }

        // יצירת תיקייה אם לא קיימת
        if (!is_dir($uploadPath)) {
            mkdir($uploadPath, 0777, true);
        }

        // אם הדגל single פעיל – מוחק את כל הקבצים הקיימים בתיקייה
        if ($single) {
            $existingFiles = glob($uploadPath . '/*'); // כל הקבצים בתיקייה
            foreach ($existingFiles as $existingFile) {
                if (is_file($existingFile)) {
                    unlink($existingFile);
                }
            }
        } else {
            // מחיקת הקובץ הישן אם מוגדר
            if ($oldFile && file_exists($uploadPath . '/' . $oldFile)) {
                unlink($uploadPath . '/' . $oldFile);
            }
        }

        // העלאת הקובץ החדש
        $file->move($uploadPath, $newName);

        // מחזיר נתיב יחסי מתוך public/ לשימוש ב-frontend
        $relativePath = '/uploads/' . $type;
        if ($recordId) {
            $relativePath .= '/' . $recordId;
        }
        $relativePath .= '/' . $newName;

        return ['file' => $relativePath];
    }
}
