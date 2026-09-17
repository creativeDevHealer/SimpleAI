<?php

namespace App\Controllers\Api;

use App\Models\StandardModel;
use App\Models\CategoryModel;
use App\Models\StandardCategoryModel;
use Ramsey\Uuid\Uuid;

class AdminStandardController extends BaseApiController
{
    protected StandardModel $standardModel;
    protected CategoryModel $categoryModel;
    protected StandardCategoryModel $standardCategoryModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->standardModel = new StandardModel();
        $this->categoryModel = new CategoryModel();
        $this->standardCategoryModel = new StandardCategoryModel();
    }

    /**
     * בדיקת הרשאות אדמין
     */
    private function checkAdminAccess()
    {
        $user = $this->checkToken();
        if (!$user) {
            return [false, $this->respondError('Unauthorized', 401)];
        }
        if (!$this->authorizeAdmin($user)) {
            return [false, $this->respondError('Admin access required', 403)];
        }
        return [true, $user];
    }

    /**
     * קבלת כל התקנים (כולל לא פעילים)
     */
    public function index()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $standards = $this->standardModel
            ->orderBy('created_at', 'DESC')
            ->findAll();

        // הוספת שם הקטגוריה ותקן אב לכל תקן
        foreach ($standards as &$standard) {
            if (!empty($standard['category_uuid'])) {
                $category = $this->standardCategoryModel->getByUuid($standard['category_uuid']);
                $standard['category_name'] = $category ? $category['name'] : null;
                $standard['category_id'] = $category ? $category['id'] : null;
            } else {
                $standard['category_name'] = null;
                $standard['category_id'] = null;
            }

            // הוספת שם תקן אב אם קיים
            if (!empty($standard['parent_uuid'])) {
                $parentStandard = $this->standardModel->getByUuid($standard['parent_uuid']);
                $standard['parent_standard_name'] = $parentStandard ? $parentStandard['name'] : null;
            } else {
                $standard['parent_standard_name'] = null;
            }
        }

        return $this->respondSuccess($standards);
    }

    /**
     * קבלת תקן לפי ID
     */
    public function show($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $standard = $this->standardModel->find($id);
        if (!$standard) {
            return $this->respondError('תקן לא נמצא', 404);
        }

        // הוספת שם הקטגוריה
        if (!empty($standard['category_uuid'])) {
            $category = $this->categoryModel->getByUuid($standard['category_uuid']);
            $standard['category_name'] = $category ? $category['name'] : null;
        }

        return $this->respondSuccess($standard);
    }

    /**
     * יצירת תקן חדש
     */
    public function create()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $data = $this->request->getPost();

        // Validation
        if (empty($data['name'])) {
            return $this->respondError('שם התקן הוא שדה חובה', 400);
        }

        // Handle image upload
        $image = $this->request->getFile('standard_image');
        if (!$image || !$image->isValid()) {
            return $this->respondError('יש להעלות תמונה לתקן', 400);
        }

        // Validate image type
        $validTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($image->getMimeType(), $validTypes)) {
            return $this->respondError('סוג קובץ לא נתמך. יש להעלות תמונה בפורמט: JPG, PNG, GIF או WEBP', 400);
        }

        // Generate unique filename
        $newName = $image->getRandomName();
        $uploadPath = FCPATH . 'uploads/standards/';

        // Create directory if not exists
        if (!is_dir($uploadPath)) {
            mkdir($uploadPath, 0755, true);
        }

        // Move uploaded file
        if (!$image->move($uploadPath, $newName)) {
            return $this->respondError('שגיאה בהעלאת התמונה', 500);
        }

        $standardData = [
            'uuid'           => Uuid::uuid4()->toString(),
            'name'           => $data['name'],
            'description'    => $data['description'] ?? null,
            'standard_image' => '/uploads/standards/' . $newName,
            'category_uuid'  => !empty($data['category_uuid']) ? $data['category_uuid'] : null,
            'is_active'      => isset($data['is_active']) ? (string)($data['is_active'] ? 1 : 0) : '1',
            'created_at'     => date('Y-m-d H:i:s'),
        ];

        try {
            // השתמש ב-Query Builder ישירות
            $db = \Config\Database::connect();
            $builder = $db->table('standards');

            log_message('debug', 'Attempting to insert standard: ' . json_encode($standardData));

            $inserted = $builder->insert($standardData);

            if (!$inserted) {
                log_message('error', 'Insert returned false');
                throw new \Exception('Insert failed');
            }

            // קבל את הרשומה החדשה לפי UUID
            $standard = $builder->where('uuid', $standardData['uuid'])->get()->getRowArray();

            if (!$standard) {
                log_message('error', 'Standard not found after insert');
                throw new \Exception('Standard not found after insert');
            }

            // הוספת שם הקטגוריה
            if (!empty($standard['category_uuid'])) {
                $category = $this->standardCategoryModel->getByUuid($standard['category_uuid']);
                $standard['category_name'] = $category ? $category['name'] : null;
            }

            return $this->respondSuccess($standard, 'תקן נוצר בהצלחה', 201);
        } catch (\Exception $e) {
            // Delete uploaded file on error
            if (file_exists($uploadPath . $newName)) {
                unlink($uploadPath . $newName);
            }
            log_message('error', 'Failed to create standard: ' . $e->getMessage());
            log_message('error', 'Stack trace: ' . $e->getTraceAsString());
            return $this->respondError('שגיאה ביצירת התקן: ' . $e->getMessage(), 500);
        }
    }

    /**
     * עדכון תקן
     */
    public function update($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $standard = $this->standardModel->find($id);
        if (!$standard) {
            return $this->respondError('תקן לא נמצא', 404);
        }

        $data = $this->request->getPost();
        $updateData = [];

        if (isset($data['name'])) {
            $updateData['name'] = $data['name'];
        }
        if (array_key_exists('description', $data)) {
            $updateData['description'] = $data['description'];
        }
        if (array_key_exists('category_uuid', $data)) {
            $updateData['category_uuid'] = !empty($data['category_uuid']) ? $data['category_uuid'] : null;
        }
        if (isset($data['is_active'])) {
            $updateData['is_active'] = (string)($data['is_active'] ? 1 : 0);
        }

        // Handle image upload if provided
        $image = $this->request->getFile('standard_image');
        if ($image && $image->isValid()) {
            // Validate image type
            $validTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!in_array($image->getMimeType(), $validTypes)) {
                return $this->respondError('סוג קובץ לא נתמך. יש להעלות תמונה בפורמט: JPG, PNG, GIF או WEBP', 400);
            }

            // Generate unique filename
            $newName = $image->getRandomName();
            $uploadPath = FCPATH . 'uploads/standards/';

            // Create directory if not exists
            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            // Move uploaded file
            if ($image->move($uploadPath, $newName)) {
                // Delete old image
                if (!empty($standard['standard_image'])) {
                    $oldPath = FCPATH . ltrim($standard['standard_image'], '/');
                    if (file_exists($oldPath)) {
                        unlink($oldPath);
                    }
                }
                $updateData['standard_image'] = '/uploads/standards/' . $newName;
            }
        }

        if (empty($updateData)) {
            return $this->respondError('אין נתונים לעדכון', 400);
        }

        try {
            // השתמש ב-Query Builder ישירות כדי למנוע בעיות binding
            $db = \Config\Database::connect();
            $builder = $db->table('standards');

            log_message('debug', 'Update data: ' . json_encode($updateData));
            log_message('debug', 'Standard ID: ' . $id);

            $result = $builder->where('id', (string)$id)->update($updateData);

            if ($result === false) {
                $error = $db->error();
                log_message('error', 'Update query failed: ' . json_encode($error));
                return $this->respondError('שגיאה בעדכון התקן: ' . ($error['message'] ?? 'Unknown error'), 500);
            }

            $updatedStandard = $builder->where('id', (string)$id)->get()->getRowArray();

            if (!$updatedStandard) {
                log_message('error', 'Standard not found after update');
                return $this->respondError('התקן לא נמצא לאחר העדכון', 500);
            }

            // הוספת שם הקטגוריה
            if (!empty($updatedStandard['category_uuid'])) {
                $category = $this->standardCategoryModel->getByUuid($updatedStandard['category_uuid']);
                $updatedStandard['category_name'] = $category ? $category['name'] : null;
            }

            return $this->respondSuccess($updatedStandard, 'תקן עודכן בהצלחה');
        } catch (\Exception $e) {
            log_message('error', 'Failed to update standard: ' . $e->getMessage());
            log_message('error', 'Stack trace: ' . $e->getTraceAsString());
            return $this->respondError('שגיאה בעדכון התקן: ' . $e->getMessage(), 500);
        }
    }

    /**
     * מחיקת תקן
     */
    public function delete($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $db = \Config\Database::connect();
        $builder = $db->table('standards');

        $standard = $builder->where('id', (string)$id)->get()->getRowArray();
        if (!$standard) {
            return $this->respondError('תקן לא נמצא', 404);
        }

        try {
            // Delete the image file if exists
            if (!empty($standard['standard_image'])) {
                $imagePath = FCPATH . ltrim($standard['standard_image'], '/');
                if (file_exists($imagePath)) {
                    unlink($imagePath);
                }
            }

            // Hard delete from database
            $result = $builder->where('id', (string)$id)->delete();

            if ($result === false) {
                $error = $db->error();
                log_message('error', 'Delete query failed: ' . json_encode($error));
                return $this->respondError('שגיאה במחיקת התקן: ' . ($error['message'] ?? 'Unknown error'), 500);
            }

            return $this->respondSuccess(null, 'תקן נמחק בהצלחה');
        } catch (\Exception $e) {
            log_message('error', 'Failed to delete standard: ' . $e->getMessage());
            return $this->respondError('שגיאה במחיקת התקן: ' . $e->getMessage(), 500);
        }
    }

    /**
     * דחיפת תקנים וקטגוריותיהם לכל המשתמשים באמצעות WebSocket
     */
    public function pushStandards()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        try {
            // טעינת קטגוריות תקנים
            $categories = $this->standardCategoryModel->findAll();

            // טעינת כל התקנים הפעילים
            $standards = $this->standardModel->getActiveStandards();

            // הוספת שם קטגוריה וURL מלא לתמונה לכל תקן
            foreach ($standards as &$standard) {
                if (!empty($standard['category_uuid'])) {
                    $cat = $this->standardCategoryModel->getByUuid($standard['category_uuid']);
                    $standard['category_name'] = $cat ? $cat['name'] : null;
                } else {
                    $standard['category_name'] = null;
                }
                if (!empty($standard['standard_image'])) {
                    $standard['standard_image_url'] = base_url($standard['standard_image']);
                }
            }

            // Broadcast דרך WebSocket לכל המחוברים
            $wsService = new \App\Services\WebSocketService();
            $response = $wsService->broadcast('standards_updated', [
                'standard_categories' => $categories,
                'standards'           => $standards,
                'pushed_at'           => date('Y-m-d H:i:s'),
            ]);

            if ($response === false) {
                return $this->respondError('שגיאה בשליחת עדכון WebSocket', 500);
            }

            return $this->respondSuccess([
                'standards_count'  => count($standards),
                'categories_count' => count($categories),
            ], 'תקנים נדחפו בהצלחה לכל המשתמשים');
        } catch (\Exception $e) {
            log_message('error', 'Failed to push standards: ' . $e->getMessage());
            return $this->respondError('שגיאה בדחיפת התקנים', 500);
        }
    }

    /**
     * קבלת תקנים פעילים (לשימוש צד לקוח)
     */
    public function getActive()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        $standards = $this->standardModel->getActiveStandards();

        // הוספת שם הקטגוריה לכל תקן
        foreach ($standards as &$standard) {
            if (!empty($standard['category_uuid'])) {
                $category = $this->standardCategoryModel->getByUuid($standard['category_uuid']);
                $standard['category_name'] = $category ? $category['name'] : null;
            } else {
                $standard['category_name'] = null;
            }
        }

        return $this->respondSuccess($standards);
    }

    /**
     * קבלת קטגוריות תקנים פעילות (למשתמשים רגילים)
     */
    public function getActiveStandardCategories()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        $categories = $this->standardCategoryModel->findAll();
        return $this->respondSuccess($categories);
    }

    /**
     * קבלת כל קטגוריות התקנים (אדמין בלבד)
     */
    public function getStandardCategories()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $categories = $this->standardCategoryModel
            ->orderBy('created_at', 'DESC')
            ->findAll();

        return $this->respondSuccess($categories);
    }

    /**
     * יצירת קטגוריית תקנים חדשה
     */
    public function createStandardCategory()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $data = $this->request->getJSON(true);

        if (empty($data['name'])) {
            return $this->respondError('שם הקטגוריה הוא שדה חובה', 400);
        }

        $uuid = Uuid::uuid4()->toString();
        $categoryData = [
            'uuid' => $uuid,
            'name' => $data['name'],
            'created_at' => date('Y-m-d H:i:s')
        ];

        try {
            // השתמש ב-Query Builder ישירות כדי להימנע מבעיית binding
            $db = \Config\Database::connect();
            $builder = $db->table('standard_categories');
            $inserted = $builder->insert($categoryData);

            if (!$inserted) {
                throw new \Exception('Insert failed');
            }

            // החזר את הנתונים שיצרנו
            $category = $builder->where('uuid', $uuid)->get()->getRowArray();

            return $this->respondSuccess($category, 'קטגוריית תקנים נוצרה בהצלחה', 201);
        } catch (\Exception $e) {
            log_message('error', 'Failed to create standard category: ' . $e->getMessage());
            return $this->respondError('שגיאה ביצירת קטגוריית התקנים', 500);
        }
    }

    /**
     * מחיקת קטגוריית תקנים
     */
    public function deleteStandardCategory($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $category = $this->standardCategoryModel->where('id', $id)->first();
        if (!$category) {
            return $this->respondError('קטגוריה לא נמצאה', 404);
        }

        try {
            $this->standardCategoryModel->where('id', $id)->delete();
            return $this->respondSuccess(null, 'קטגוריית תקנים נמחקה בהצלחה');
        } catch (\Exception $e) {
            log_message('error', 'Failed to delete standard category: ' . $e->getMessage());
            return $this->respondError('שגיאה במחיקת קטגוריית התקנים', 500);
        }
    }

    /**
     * Delta sync לתקנים - מחזיר רק שינויים
     * 
     * מקבל: { local_standards: { uuid: updated_at, ... } }
     * מחזיר: { to_download: [...], to_delete: [...uuids] }
     */
    public function delta()
    {
        $user = $this->checkToken();
        if (!$user) {
            return $this->respondError('Unauthorized', 401);
        }

        $input = $this->request->getJSON(true);
        $localStandards = $input['local_standards'] ?? []; // { uuid => created_at }

        // קבלת כל התקנים הפעילים מהשרת
        $serverStandards = $this->standardModel->getActiveStandards();

        // B4: Batch-load של שמות הקטגוריות למפה — מניעת N+1 (getByUuid בתוך הלולאה)
        $categoryNameByUuid = [];
        foreach ($this->standardCategoryModel->findAll() as $cat) {
            $categoryNameByUuid[$cat['uuid']] = $cat['name'];
        }

        $serverUuids = [];
        $toDownload = [];

        foreach ($serverStandards as $standard) {
            $serverUuids[] = $standard['uuid'];

            if (!isset($localStandards[$standard['uuid']])) {
                // תקן חדש - לא קיים במכשיר
                // הוספת שם הקטגוריה
                if (!empty($standard['category_uuid'])) {
                    $standard['category_name'] = $categoryNameByUuid[$standard['category_uuid']] ?? null;
                } else {
                    $standard['category_name'] = null;
                }
                $toDownload[] = $standard;
            } else {
                // תקן קיים - בדיקה אם השתנה (לפי created_at כי אין updated_at)
                $localCreatedAt = $localStandards[$standard['uuid']];
                if ($standard['created_at'] !== $localCreatedAt) {
                    // הוספת שם הקטגוריה
                    if (!empty($standard['category_uuid'])) {
                        $standard['category_name'] = $categoryNameByUuid[$standard['category_uuid']] ?? null;
                    } else {
                        $standard['category_name'] = null;
                    }
                    $toDownload[] = $standard;
                }
            }
        }

        // תקנים שנמחקו מהשרת - קיימים במכשיר אבל לא בשרת
        $toDelete = array_values(array_diff(array_keys($localStandards), $serverUuids));

        return $this->respondSuccess([
            'to_download' => $toDownload,
            'to_delete'   => $toDelete,
        ], 'Delta calculated: ' . count($toDownload) . ' to download, ' . count($toDelete) . ' to delete');
    }
}
