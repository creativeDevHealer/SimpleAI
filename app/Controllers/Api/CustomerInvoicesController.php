<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Models\CustomerInvoiceModel;
use App\Services\CustomerInvoiceService;
use App\Services\QuoteDocumentService;
use App\Traits\QuoteAccessTrait;

/**
 * Invoices a contractor issues to their clients (simpleai.pdf, screen 3.5).
 * Unrelated to InvoicesController, which lists SimpleAI subscription receipts.
 */
class CustomerInvoicesController extends BaseApiController
{
    use QuoteAccessTrait;

    protected CustomerInvoiceModel $invoiceModel;
    protected CustomerInvoiceService $invoices;
    protected QuoteDocumentService $documents;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);

        $this->invoiceModel = new CustomerInvoiceModel();
        $this->invoices     = new CustomerInvoiceService();
        $this->documents    = new QuoteDocumentService();
    }

    /** GET /api/customer-invoices?status=&search= */
    public function index()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $orgId = $this->currentOrganizationId($user);
        $q = $this->invoiceModel->select(
            'id, uuid, user_id, organization_id, quote_id, invoice_number, status, title, client_name, currency, total,'
            . ' invoice_date, due_date, paid_at, cancelled_at, created_at, updated_at'
        );
        if ($orgId && $this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS)) {
            $q->where('organization_id', $orgId);
        } else {
            $q->where('user_id', (int) $user->user_id);
        }

        $status = (string) $this->request->getGet('status');
        if (in_array($status, CustomerInvoiceService::STATUSES, true)) {
            $q->where('status', $status);
        }
        $search = trim((string) $this->request->getGet('search'));
        if ($search !== '') {
            $q->groupStart()->like('title', $search)->orLike('client_name', $search);
            $digits = preg_replace('/\D/', '', $search);
            if ($digits !== '') {
                $q->orWhere('invoice_number', (int) $digits);
            }
            $q->groupEnd();
        }

        $rows = $q->orderBy('updated_at', 'DESC')->findAll(300);
        $this->attachCreatorNames($rows);
        foreach ($rows as &$row) {
            $row['invoice_number'] = $row['invoice_number'] !== null ? (int) $row['invoice_number'] : null;
            $row['number_display'] = $row['invoice_number'] ? 'INV-' . $row['invoice_number'] : null;
            $row['total']          = (float) $row['total'];
        }
        unset($row);

        return $this->respondSuccess($rows);
    }

    /** POST /api/customer-invoices */
    public function create()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::CREATE_REPORTS)) {
            return $this->respondForbidden('You do not have permission to create invoices');
        }

        $invoice = $this->invoices->create($this->input(), $user);
        return $this->respondSuccess($this->payload($invoice, $user), 'Invoice created', 201);
    }

    /** GET /api/customer-invoices/{uuid} */
    public function show($uuid)
    {
        [$user, $invoice, $error] = $this->authorizeInvoice($uuid);
        if ($error) return $error;

        return $this->respondSuccess($this->payload($invoice, $user));
    }

    /** PUT /api/customer-invoices/{uuid} */
    public function update($uuid)
    {
        [$user, $invoice, $error] = $this->authorizeInvoice($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $result = $this->invoices->update($invoice, $this->input());
        if (!$result['ok']) {
            return $this->respond([
                'status'     => false,
                'message'    => 'An issued invoice cannot be changed. Cancel it and issue a new one.',
                'error_code' => $result['error'],
            ], 422);
        }
        return $this->respondSuccess($this->payload($result['invoice'], $user), 'Invoice saved');
    }

    /** DELETE /api/customer-invoices/{uuid} — drafts only. */
    public function delete($uuid)
    {
        [, $invoice, $error] = $this->authorizeInvoice($uuid, Permissions::DELETE_REPORTS);
        if ($error) return $error;
        if ($invoice['status'] !== 'draft') {
            return $this->respond([
                'status'     => false,
                'message'    => 'Only draft invoices can be deleted. Cancel an issued invoice instead.',
                'error_code' => 'only_drafts_can_be_deleted',
            ], 422);
        }

        $this->invoiceModel->delete((int) $invoice['id']);
        return $this->respondSuccess(null, 'Invoice deleted');
    }

    /** POST /api/customer-invoices/{uuid}/issue */
    public function issue($uuid)
    {
        [$user, $invoice, $error] = $this->authorizeInvoice($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;
        if ($invoice['status'] === 'cancelled') {
            return $this->respondError('A cancelled invoice cannot be issued', 422);
        }

        return $this->respondSuccess($this->payload($this->invoices->issue($invoice), $user), 'Invoice issued');
    }

    /** POST /api/customer-invoices/{uuid}/paid  { paid: bool } */
    public function markPaid($uuid)
    {
        [$user, $invoice, $error] = $this->authorizeInvoice($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;
        if ($invoice['status'] === 'cancelled') {
            return $this->respondError('A cancelled invoice cannot be marked as paid', 422);
        }

        $invoice = $this->invoices->issue($invoice);
        $paid    = !empty($this->input()['paid']);
        $this->invoiceModel->update((int) $invoice['id'], [
            'status'  => $paid ? 'paid' : ($invoice['sent_at'] ? 'sent' : 'issued'),
            'paid_at' => $paid ? date('Y-m-d H:i:s') : null,
        ]);
        return $this->respondSuccess($this->payload($this->invoiceModel->find((int) $invoice['id']), $user), 'Invoice updated');
    }

    /** POST /api/customer-invoices/{uuid}/cancel  { reason } */
    public function cancel($uuid)
    {
        [$user, $invoice, $error] = $this->authorizeInvoice($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $reason = mb_substr(trim(strip_tags((string) ($this->input()['reason'] ?? ''))), 0, 2000);
        $this->invoiceModel->update((int) $invoice['id'], [
            'status'        => 'cancelled',
            'cancelled_at'  => date('Y-m-d H:i:s'),
            'cancel_reason' => $reason !== '' ? $reason : null,
        ]);
        return $this->respondSuccess($this->payload($this->invoiceModel->find((int) $invoice['id']), $user), 'Invoice cancelled');
    }

    /** POST /api/customer-invoices/{uuid}/share */
    public function share($uuid)
    {
        [$user, $invoice, $error] = $this->authorizeInvoice($uuid, Permissions::SEND_REPORTS);
        if ($error) return $error;
        if ($invoice['status'] === 'cancelled') {
            return $this->respondError('A cancelled invoice cannot be shared', 422);
        }

        $invoice = $this->ensureShared($invoice);
        return $this->respondSuccess([
            'token'   => $invoice['share_token'],
            'url'     => $this->publicDocumentUrl('i', $invoice['share_token']),
            'invoice' => $this->invoices->present($invoice),
        ]);
    }

    /** POST /api/customer-invoices/{uuid}/send-email  { email? } */
    public function sendEmail($uuid)
    {
        [$user, $invoice, $error] = $this->authorizeInvoice($uuid, Permissions::SEND_REPORTS);
        if ($error) return $error;
        if ($invoice['status'] === 'cancelled') {
            return $this->respondError('A cancelled invoice cannot be sent', 422);
        }

        $email = trim((string) ($this->input()['email'] ?? '')) ?: (string) $invoice['client_email'];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->respond(['status' => false, 'message' => 'Enter the client\'s email address', 'error_code' => 'email_required'], 422);
        }
        if (empty($invoice['client_email'])) {
            $this->invoiceModel->update((int) $invoice['id'], ['client_email' => $email]);
        }

        $invoice = $this->ensureShared($this->invoiceModel->find((int) $invoice['id']));
        $stored  = $this->renderAndStore($invoice);
        if (!$stored) {
            return $this->respond(['status' => false, 'message' => 'Could not create the PDF', 'error_code' => 'pdf_failed'], 500);
        }

        $doc    = $this->documents->invoiceDocument($invoice);
        $queued = $this->documents->queueEmail($email, $doc, $this->publicDocumentUrl('i', $invoice['share_token']), $stored['full_path']);

        return $this->respondSuccess([
            'queued'   => $queued,
            'email'    => $email,
            'file_url' => $stored['url'],
            'invoice'  => $this->invoices->present($this->invoiceModel->find((int) $invoice['id'])),
        ], $queued ? 'Email sent' : 'Could not send the email');
    }

    /** POST /api/customer-invoices/{uuid}/pdf */
    public function generatePdf($uuid)
    {
        [, $invoice, $error] = $this->authorizeInvoice($uuid);
        if ($error) return $error;

        $stored = $this->renderAndStore($invoice);
        if (!$stored) {
            return $this->respond(['status' => false, 'message' => 'Could not create the PDF', 'error_code' => 'pdf_failed'], 500);
        }
        return $this->respondSuccess(['file_url' => $stored['url'], 'file_name' => $stored['file_name']]);
    }

    /** GET /api/customer-invoices/{uuid}/document — what the PDF and the client's link show. */
    public function document($uuid)
    {
        [$user, $invoice, $error] = $this->authorizeInvoice($uuid);
        if ($error) return $error;

        return $this->respondSuccess([
            'document'   => $this->documents->invoiceDocument($invoice),
            'public_url' => $invoice['share_token'] ? $this->publicDocumentUrl('i', $invoice['share_token']) : null,
        ]);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * @return array{0: ?object, 1: ?array, 2: ?\CodeIgniter\HTTP\ResponseInterface}
     */
    private function authorizeInvoice($uuid, ?string $permission = null): array
    {
        $user = $this->checkToken();
        if (!$user) {
            return [null, null, $this->respondUnauthorized()];
        }
        if ($permission !== null && !$this->userHasPermission($user, $permission)) {
            return [$user, null, $this->respondForbidden('You do not have permission to do this')];
        }
        $invoice = $this->invoiceModel->findByUuid((string) $uuid);
        if (!$invoice || !$this->canAccessRecord($invoice, $user)) {
            return [$user, null, $this->respondError('Invoice not found', 404)];
        }
        return [$user, $invoice, null];
    }

    private function payload(array $invoice, object $user): array
    {
        return [
            'invoice'     => $this->invoices->present($invoice),
            'permissions' => $this->quotePermissions($user),
        ];
    }

    private function ensureShared(array $invoice): array
    {
        $invoice = $this->invoices->issue($invoice);
        $update  = [];
        if (empty($invoice['share_token'])) {
            $update['share_token'] = bin2hex(random_bytes(20));
        }
        if ($invoice['status'] === 'issued') {
            $update['status']  = 'sent';
            $update['sent_at'] = date('Y-m-d H:i:s');
        }
        if ($update) {
            $this->invoiceModel->update((int) $invoice['id'], $update);
        }
        return $this->invoiceModel->find((int) $invoice['id']);
    }

    private function renderAndStore(array $invoice): ?array
    {
        set_time_limit(240);
        $doc = $this->documents->invoiceDocument($invoice, true);
        $pdf = $this->documents->renderPdf($doc);
        if (!$pdf) {
            return null;
        }
        $stored = $this->documents->storePdf($invoice, $doc, $pdf);
        $this->invoiceModel->update((int) $invoice['id'], ['last_pdf_path' => $stored['path']]);
        return $stored;
    }
}
