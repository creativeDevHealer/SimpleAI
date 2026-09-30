<?php

namespace App\Controllers\Api;

use App\Models\PaymentInvoiceModel;
use App\Models\UsersModel;

/**
 * InvoicesController - ניהול חשבוניות
 */
class InvoicesController extends BaseApiController
{
    protected PaymentInvoiceModel $invoiceModel;
    protected UsersModel $usersModel;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->invoiceModel = new PaymentInvoiceModel();
        $this->usersModel   = new UsersModel();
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
     * קבלת כל החשבוניות (Admin only)
     * GET /api/invoices
     */
    public function index()
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        try {
            $limit = min((int)($this->request->getGet('limit') ?? 100), 500);
            $page  = max((int)($this->request->getGet('page') ?? 1), 1);
            $offset = ($page - 1) * $limit;

            $invoices = $this->invoiceModel
                ->orderBy('created_at', 'DESC')
                ->limit($limit, $offset)
                ->findAll();

            return $this->respondSuccess($invoices);
        } catch (\Exception $e) {
            log_message('error', 'Failed to list invoices: ' . $e->getMessage());
            return $this->respondError('Failed to load invoices', 500);
        }
    }

    /**
     * קבלת החשבוניות של המשתמש המחובר
     * GET /api/invoices/self
     */
    public function getSelf()
    {
        $userData = $this->checkToken();
        if (!$userData) {
            return $this->respondError('Unauthorized', 401);
        }

        try {
            $invoices = $this->invoiceModel->getUserInvoices($userData->user_id, 50);
            return $this->respondSuccess($invoices);
        } catch (\Exception $e) {
            log_message('error', 'Failed to get self invoices: ' . $e->getMessage());
            return $this->respondError('Failed to load invoices', 500);
        }
    }

    /**
     * קבלת חשבונית לפי ID (Admin only)
     * GET /api/invoices/:id
     */
    public function show($id)
    {
        [$authorized, $result] = $this->checkAdminAccess();
        if (!$authorized) return $result;

        $invoice = $this->invoiceModel->find($id);
        if (!$invoice) {
            return $this->respondError('Invoice not found', 404);
        }

        return $this->respondSuccess($invoice);
    }
}
