<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Models\QuoteAttachmentModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;
use App\Services\AiTakeoffService;
use App\Services\CustomerInvoiceService;
use App\Services\QuoteAttachmentService;
use App\Services\QuoteDocumentService;
use App\Services\QuoteDrawingSnapshotService;
use App\Services\QuoteExcelExportService;
use App\Services\QuoteFolderService;
use App\Services\QuotePricingService;
use App\Services\QuoteService;
use App\Traits\QuoteAccessTrait;
use DomainException;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * Price quotes (simpleai.pdf, chapters 2–4).
 */
class QuotesController extends BaseApiController
{
    use QuoteAccessTrait;

    private const MAX_PHOTOS    = 40;
    private const MAX_PLAN_PAGES = 20;

    protected QuoteModel $quoteModel;
    protected QuoteItemModel $itemModel;
    protected QuoteAttachmentModel $attachmentModel;
    protected QuotePricingService $pricing;
    protected QuoteService $quotes;
    protected QuoteDocumentService $documents;
    protected QuoteFolderService $folders;
    protected QuoteDrawingSnapshotService $snapshots;
    protected QuoteAttachmentService $attachmentFiles;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);

        $this->quoteModel      = new QuoteModel();
        $this->itemModel       = new QuoteItemModel();
        $this->attachmentModel = new QuoteAttachmentModel();
        $this->pricing         = new QuotePricingService();
        $this->quotes          = new QuoteService($this->pricing);
        $this->documents       = new QuoteDocumentService();
        $this->folders         = new QuoteFolderService();
        $this->snapshots       = new QuoteDrawingSnapshotService();
        $this->attachmentFiles = new QuoteAttachmentService($this->attachmentModel);
    }

    // =========================================================================
    // Quotes
    // =========================================================================

    /** GET /api/quotes?status=&search= */
    public function index()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $orgId = $this->currentOrganizationId($user);
        $q = $this->quoteModel->select(
            'id, uuid, folder_uuid, user_id, organization_id, quote_number, quote_type, status, revision, title, client_name,'
            . ' recipient_first_name, recipient_last_name, address, currency, total, last_pdf_path, signed_at, sent_at, created_at, updated_at'
        );
        if ($orgId && $this->userHasPermission($user, Permissions::VIEW_ALL_REPORTS)) {
            $q->where('organization_id', $orgId);
        } else {
            $q->where('user_id', (int) $user->user_id);
        }

        $status = (string) $this->request->getGet('status');
        if (in_array($status, ['draft', 'sent', 'signed', 'cancelled'], true)) {
            $q->where('status', $status);
        }
        $search = trim((string) $this->request->getGet('search'));
        if ($search !== '') {
            $q->groupStart()
                ->like('title', $search)
                ->orLike('client_name', $search)
                ->orLike('recipient_last_name', $search)
                ->orLike('address', $search);
            if (ctype_digit($search)) {
                $q->orWhere('quote_number', (int) $search);
            }
            $q->groupEnd();
        }

        $rows = $q->orderBy('updated_at', 'DESC')->findAll(300);
        $this->attachCreatorNames($rows);

        foreach ($rows as &$row) {
            $recipient            = trim(($row['recipient_first_name'] ?? '') . ' ' . ($row['recipient_last_name'] ?? ''));
            $row['client_display'] = $recipient !== '' ? $recipient : $row['client_name'];
            $row['quote_number']   = (int) $row['quote_number'];
            $row['number_display'] = '#' . $row['quote_number'];
            $row['total']          = (float) $row['total'];
            $row['revision']       = (int) $row['revision'];
            // The stored path stays on the server; the app only needs to know
            // whether there is a PDF to open through the authenticated viewer.
            $row['has_pdf']        = !empty($row['last_pdf_path']);
            unset($row['last_pdf_path']);
        }
        unset($row);

        return $this->respondSuccess($rows);
    }

    /** POST /api/quotes */
    public function create()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::CREATE_REPORTS)) {
            return $this->respondForbidden('You do not have permission to create quotes');
        }

        $quote = $this->quotes->create($this->input(), $user);
        return $this->respondSuccess($this->full($quote, $user), 'Quote created', 201);
    }

    /** GET /api/quotes/{uuid} */
    public function show($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid);
        if ($error) return $error;

        return $this->respondSuccess($this->full($quote, $user));
    }

    /** PUT /api/quotes/{uuid} — screen 0 details and the quote recipient. */
    public function update($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $quote = $this->quotes->updateHeader($quote, $this->input());
        return $this->respondSuccess([
            'quote'  => $this->quotes->presentQuote($quote),
            'totals' => $this->quotes->totalsFor($quote),
        ], 'Quote saved');
    }

    /** DELETE /api/quotes/{uuid} */
    public function delete($uuid)
    {
        [, $quote, $error] = $this->authorizeQuote($uuid, Permissions::DELETE_REPORTS);
        if ($error) return $error;

        $this->quoteModel->delete((int) $quote['id']);
        // The generated PDF must not stay behind in the folder it was filed in,
        // and neither must the picture of the drawing it was built from or the
        // property photos and plan pages the take-off was made from.
        $this->folders->purge($quote);
        $this->snapshots->purge($quote);
        $this->attachmentFiles->purge($quote);
        return $this->respondSuccess(null, 'Quote deleted');
    }

    /** POST /api/quotes/{uuid}/duplicate — "save under a different project name". */
    public function duplicate($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::DUPLICATE_REPORTS);
        if ($error) return $error;

        $copy = $this->quotes->duplicate($quote, $this->input(), (int) $user->user_id);
        return $this->respondSuccess($this->full($copy, $user), 'Quote duplicated', 201);
    }

    // =========================================================================
    // Drawing (screen 3.1)
    // =========================================================================

    /** PUT /api/quotes/{uuid}/drawing  { drawing, base_revision?, force? } */
    public function saveDrawing($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $data = $this->input();
        if (!isset($data['drawing']) || !is_array($data['drawing'])) {
            return $this->respondError('The drawing is missing', 422);
        }
        $base   = isset($data['base_revision']) && is_numeric($data['base_revision']) ? (int) $data['base_revision'] : null;
        $result = $this->quotes->saveDrawing($quote, $data['drawing'], (int) $user->user_id, $base, !empty($data['force']));

        if ($result['conflict']) {
            return $this->respond([
                'status'     => false,
                'message'    => 'The drawing was changed on another device',
                'error_code' => 'drawing_conflict',
                'data'       => $result,
            ], 409);
        }

        $fresh = $this->quoteModel->find((int) $quote['id']);
        return $this->respondSuccess([
            'revision'            => $result['revision'],
            'quote'               => $this->quotes->presentQuote($fresh),
            'drawing_out_of_date' => $this->quotes->drawingOutOfDate($fresh),
        ], 'Drawing saved');
    }

    /**
     * POST /api/quotes/{uuid}/drawing/snapshot  { image: "data:image/png;base64,…" }
     *
     * The picture of the drawing that the PDF appendix is made from. Only the
     * editor can draw the quote's vector data, so it rasterises its own SVG
     * after a save and posts the PNG here. A failure is never fatal: the quote
     * PDF is simply produced without an appendix.
     */
    public function saveDrawingSnapshot($uuid)
    {
        [, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $image = (string) ($this->input()['image'] ?? '');

        // An empty payload means the drawing no longer has anything in it, so the
        // stored picture is stale and must go: a quote PDF should never carry an
        // appendix showing a drawing that has been emptied.
        if ($image === '') {
            $this->snapshots->purge($quote);
            return $this->respondSuccess(null, 'Drawing snapshot cleared');
        }

        try {
            $this->snapshots->store($quote, $image);
        } catch (DomainException $e) {
            return $this->respondError($e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', 'Quote drawing snapshot failed: ' . $e->getMessage());
            return $this->respondError('Could not save the drawing snapshot', 500);
        }

        return $this->respondSuccess(null, 'Drawing snapshot saved');
    }

    /** POST /api/quotes/{uuid}/drawing/validate  { drawing? } */
    public function validateDrawing($uuid)
    {
        [, $quote, $error] = $this->authorizeQuote($uuid);
        if ($error) return $error;

        $data    = $this->input();
        $drawing = isset($data['drawing']) && is_array($data['drawing']) ? QuoteService::sanitizeDrawing($data['drawing']) : null;
        return $this->respondSuccess($this->quotes->validateDrawing($quote, $drawing));
    }

    // =========================================================================
    // Bill of quantities (screen 3.2)
    // =========================================================================

    /**
     * POST /api/quotes/{uuid}/items/generate  { override_errors?, reason? }
     *
     * `override_errors` is the client's deliberate "produce the quote anyway":
     * the user was shown the errors and chose to approve them (a wall that does
     * not close, a size he will fill in later). It is never the default — the
     * app only sends it after the warning dialog — it needs the manager
     * permission that already covers overriding measured quantities, and it is
     * recorded on the quote so it can be audited afterwards.
     */
    public function generateItems($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $data     = $this->input();
        $override = !empty($data['override_errors']);
        if ($override && !$this->userHasPermission($user, Permissions::APPROVE_QUOTES)) {
            return $this->respond([
                'status'     => false,
                'message'    => 'Only a manager can approve a drawing that still has errors',
                'error_code' => 'errors_override_requires_manager',
            ], 403);
        }

        $result = $this->quotes->generateItems($quote, (int) $user->user_id, [
            'override_errors' => $override,
            'reason'          => (string) ($data['reason'] ?? ''),
        ]);
        if (!$result['ok']) {
            return $this->respond([
                'status'     => false,
                'message'    => $result['error'] === 'no_price_list' ? 'No price list is available' : 'The drawing is not complete yet',
                'error_code' => $result['error'],
                'data'       => [
                    'issues'       => $result['issues'],
                    // Whether the user may approve these errors and continue.
                    'can_override' => !empty($result['can_override']),
                    'can_approve'  => $this->userHasPermission($user, Permissions::APPROVE_QUOTES),
                ],
            ], 422);
        }

        $fresh = $this->quoteModel->find((int) $quote['id']);
        return $this->respondSuccess(array_merge($this->full($fresh, $user), [
            'summary'  => $result['summary'],
            'issues'   => $result['issues'],
            // Elements that genuinely could not be measured: reported, not dropped in silence.
            'skipped'  => $result['skipped'],
            'override' => $result['override'],
        ]), 'Quantities calculated');
    }

    /** POST /api/quotes/{uuid}/items — a manual line. */
    public function addItem($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $item = $this->quotes->addManualItem($quote, $this->input());
        return $this->itemResponse($quote, $item, 201);
    }

    /** PUT /api/quotes/{uuid}/items/{itemUuid} */
    public function updateItem($uuid, $itemUuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;
        $row = $this->findItem($quote, $itemUuid);
        if (!$row) return $this->respondError('Item not found', 404);

        $result = $this->quotes->updateItem($quote, $row, $this->input(), $this->userHasPermission($user, Permissions::APPROVE_QUOTES));
        if (!$result['ok']) {
            return $this->itemError($result['error']);
        }
        return $this->itemResponse($quote, $result['item']);
    }

    /** POST /api/quotes/{uuid}/items/{itemUuid}/override  { qty|null, reason } */
    public function overrideQty($uuid, $itemUuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;
        if (!$this->userHasPermission($user, Permissions::APPROVE_QUOTES)) {
            return $this->respond([
                'status'     => false,
                'message'    => 'Only a manager can override a quantity measured from the drawing',
                'error_code' => 'override_requires_manager',
            ], 403);
        }
        $row = $this->findItem($quote, $itemUuid);
        if (!$row) return $this->respondError('Item not found', 404);
        if ($row['source'] !== 'drawing') {
            return $this->itemError('override_only_drawing_items');
        }

        $data = $this->input();
        $item = $this->quotes->overrideQuantity($quote, $row, $data['qty'] ?? null, (string) ($data['reason'] ?? ''), $user);
        return $this->itemResponse($quote, $item);
    }

    /** POST /api/quotes/{uuid}/items/{itemUuid}/material  { price_list_item_id, update_drawing } */
    public function changeMaterial($uuid, $itemUuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;
        $row = $this->findItem($quote, $itemUuid);
        if (!$row) return $this->respondError('Item not found', 404);

        $data   = $this->input();
        $result = $this->quotes->changeMaterial($quote, $row, (int) ($data['price_list_item_id'] ?? 0), !empty($data['update_drawing']), (int) $user->user_id);
        if (!$result['ok']) {
            return $this->itemError($result['error']);
        }

        $fresh = $this->quoteModel->find((int) $quote['id']);
        return $this->respondSuccess(array_merge($this->full($fresh, $user), [
            'item' => $this->quotes->presentItem($result['item']),
        ]));
    }

    /** POST /api/quotes/{uuid}/items/{itemUuid}/save-price  { unit_price } — "save the price in the settings too". */
    public function savePrice($uuid, $itemUuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;
        if (!$this->userHasPermission($user, Permissions::APPROVE_QUOTES)) {
            return $this->respondForbidden('Only a manager can change the price list');
        }
        $row = $this->findItem($quote, $itemUuid);
        if (!$row) return $this->respondError('Item not found', 404);

        $result = $this->quotes->savePriceToList($quote, $row, (float) ($this->input()['unit_price'] ?? 0));
        if (!$result['ok']) {
            return $this->itemError($result['error']);
        }
        return $this->itemResponse($quote, $result['item']);
    }

    /**
     * DELETE /api/quotes/{uuid}/items/{itemUuid}
     * Manual lines are deleted; drawing lines are excluded from the quote
     * (they would come back on the next calculation otherwise).
     */
    public function deleteItem($uuid, $itemUuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;
        $row = $this->findItem($quote, $itemUuid);
        if (!$row) return $this->respondError('Item not found', 404);

        if ($row['source'] === 'manual') {
            $this->itemModel->delete((int) $row['id']);
            $this->quotes->touchRevision($quote);
            $fresh = $this->quoteModel->find((int) $quote['id']);
            $this->quotes->recalcTotals($fresh);
            $fresh = $this->quoteModel->find((int) $quote['id']);
            return $this->respondSuccess([
                'item'   => null,
                'quote'  => $this->quotes->presentQuote($fresh),
                'totals' => $this->quotes->totalsFor($fresh),
            ], 'Item removed');
        }

        $result = $this->quotes->updateItem($quote, $row, ['include_in_quote' => 0], true);
        return $this->itemResponse($quote, $result['item']);
    }

    /** POST /api/quotes/{uuid}/price-list  { price_list_uuid } */
    public function switchPriceList($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $list = $this->pricing->findListByUuid((string) ($this->input()['price_list_uuid'] ?? ''));
        if (!$list || !$this->pricing->canUseList($list, $this->currentOrganizationId($user))) {
            return $this->respondError('Price list not found', 404);
        }

        $result = $this->quotes->switchPriceList($quote, $list, (int) $user->user_id);
        $fresh  = $this->quoteModel->find((int) $quote['id']);
        return $this->respondSuccess(array_merge($this->full($fresh, $user), ['switch' => $result]), 'Price list changed');
    }

    // =========================================================================
    // Final quote (screen 3.4)
    // =========================================================================

    /** POST /api/quotes/{uuid}/finalize — approve the quote before it is produced. */
    public function finalize($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;
        if ($gate = $this->missingPriceGate($quote, $user)) return $gate;

        $missing = $this->quotes->missingPriceCount($quote);
        $this->quoteModel->update((int) $quote['id'], [
            'finalized_at'                  => date('Y-m-d H:i:s'),
            'finalized_by'                  => (int) $user->user_id,
            'finalized_with_missing_prices' => $missing > 0 ? 1 : 0,
        ]);
        return $this->respondSuccess($this->full($this->quoteModel->find((int) $quote['id']), $user), 'Quote approved');
    }

    /** POST /api/quotes/{uuid}/share — creates the client link used for remote signing. */
    public function share($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::SEND_REPORTS);
        if ($error) return $error;
        if ($gate = $this->missingPriceGate($quote, $user)) return $gate;

        $quote = $this->ensureShared($quote, $user);
        return $this->respondSuccess([
            'token' => $quote['share_token'],
            'url'   => $this->publicDocumentUrl('q', $quote['share_token']),
            'quote' => $this->quotes->presentQuote($quote),
        ]);
    }

    /** POST /api/quotes/{uuid}/send-email  { email? } */
    public function sendEmail($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::SEND_REPORTS);
        if ($error) return $error;
        if ($gate = $this->missingPriceGate($quote, $user)) return $gate;

        $email = trim((string) ($this->input()['email'] ?? '')) ?: (string) $quote['recipient_email'];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->respond(['status' => false, 'message' => 'Enter the client\'s email address', 'error_code' => 'email_required'], 422);
        }
        if (empty($quote['recipient_email'])) {
            $this->quoteModel->update((int) $quote['id'], ['recipient_email' => $email]);
        }

        $quote  = $this->ensureShared($this->quoteModel->find((int) $quote['id']), $user);
        $stored = $this->renderAndStore($quote, 'quote', $user);
        if (!$stored) {
            return $this->respond(['status' => false, 'message' => 'Could not create the PDF', 'error_code' => 'pdf_failed'], 500);
        }

        $doc    = $this->documents->quoteDocument($quote, 'quote');
        $queued = $this->documents->queueEmail($email, $doc, $this->publicDocumentUrl('q', $quote['share_token']), $stored['full_path']);

        return $this->respondSuccess([
            'queued'      => $queued,
            'email'       => $email,
            'file_url'    => $stored['url'],
            'folder_uuid' => $stored['folder_uuid'],
            'url'         => $this->publicDocumentUrl('q', $quote['share_token']),
            'quote'       => $this->quotes->presentQuote($this->quoteModel->find((int) $quote['id'])),
        ], $queued ? 'Email sent' : 'Could not send the email');
    }

    /** POST /api/quotes/{uuid}/pdf  { mode: quote|boq_priced|boq_unpriced } */
    public function generatePdf($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid);
        if ($error) return $error;

        $mode = (string) ($this->input()['mode'] ?? 'quote');
        $mode = in_array($mode, QuoteDocumentService::QUOTE_MODES, true) ? $mode : 'quote';
        if ($mode === 'quote' && ($gate = $this->missingPriceGate($quote, $user))) {
            return $gate;
        }

        $stored = $this->renderAndStore($quote, $mode, $user);
        if (!$stored) {
            return $this->respond(['status' => false, 'message' => 'Could not create the PDF', 'error_code' => 'pdf_failed'], 500);
        }
        return $this->respondSuccess([
            'file_url'    => $stored['url'],
            'file_name'   => $stored['file_name'],
            'mode'        => $mode,
            'folder_uuid' => $stored['folder_uuid'],
        ]);
    }

    /**
     * GET /api/quotes/{uuid}/pdf?mode=quote|boq_priced|boq_unpriced
     *
     * The stored PDF, served the way folder files are served: a quote carries
     * customer names, prices and claim numbers, so it is never readable from
     * the public web root. A token in the query string is accepted because the
     * app opens the PDF in a browser tab (the same way it opens a report).
     */
    public function viewPdf($uuid)
    {
        $user = $this->resolveViewUser();
        if (!$user) return $this->respondUnauthorized();

        $quote = $this->quoteModel->findByUuid((string) $uuid);
        if (!$quote || !$this->canAccessRecord($quote, $user)) {
            return $this->respondError('Quote not found', 404);
        }

        $mode = (string) ($this->request->getGet('mode') ?: 'quote');
        $mode = in_array($mode, QuoteDocumentService::QUOTE_MODES, true) ? $mode : 'quote';

        try {
            $path = $this->folders->readablePdfPath($quote, $mode);
        } catch (DomainException) {
            return $this->respondError('The PDF has not been generated yet', 404);
        }

        $name = preg_replace(
            '/[^a-zA-Z0-9_\-.\x{0590}-\x{05FF}]/u',
            '_',
            basename((string) $quote['title']) ?: 'quote'
        );

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $name . '.pdf"')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody(file_get_contents($path));
    }

    /** GET /api/quotes/{uuid}/excel?prices=1|0 */
    public function excel($uuid)
    {
        [, $quote, $error] = $this->authorizeQuote($uuid);
        if ($error) return $error;

        $withPrices = (string) $this->request->getGet('prices') !== '0';
        try {
            $doc    = $this->documents->quoteDocument($quote, $withPrices ? 'boq_priced' : 'boq_unpriced');
            $export = (new QuoteExcelExportService())->export($doc);
        } catch (\Throwable $e) {
            log_message('error', 'Quote Excel export failed: ' . $e->getMessage());
            return $this->respondError('Could not create the Excel file', 500);
        }

        register_shutdown_function(static function () use ($export): void {
            if (is_file($export['path'])) {
                unlink($export['path']);
            }
        });

        return $this->response->download($export['path'], null, true)->setFileName($export['file_name']);
    }

    /** POST /api/quotes/{uuid}/invoice — duplicate the quote into a matching standard invoice. */
    public function convertToInvoice($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::CREATE_REPORTS);
        if ($error) return $error;

        $service = new CustomerInvoiceService();
        $invoice = $service->fromQuote($quote, $user);
        return $this->respondSuccess(['invoice' => $service->present($invoice)], 'Invoice created', 201);
    }

    /**
     * GET /api/quotes/{uuid}/document?mode=quote|boq_priced|boq_unpriced
     * The same document the PDF and the client's link show.
     */
    public function document($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid);
        if ($error) return $error;

        $mode = (string) ($this->request->getGet('mode') ?: 'quote');
        $mode = in_array($mode, QuoteDocumentService::QUOTE_MODES, true) ? $mode : 'quote';

        return $this->respondSuccess([
            'document'            => $this->documents->quoteDocument($quote, $mode),
            'quote'               => $this->quotes->presentQuote($quote),
            'missing_count'       => $this->quotes->missingPriceCount($quote),
            'drawing_out_of_date' => $this->quotes->drawingOutOfDate($quote),
            'public_url'          => $quote['share_token'] ? $this->publicDocumentUrl('q', $quote['share_token']) : null,
            'permissions'         => $this->quotePermissions($user),
        ]);
    }

    // =========================================================================
    // Photos, video frames and plans (chapter 4)
    // =========================================================================

    /** POST /api/quotes/{uuid}/attachments  multipart: file, kind, meta */
    public function uploadAttachment($uuid)
    {
        [, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $kind = (string) ($this->request->getPost('kind') ?: 'photo');
        if (!in_array($kind, ['photo', 'video_frame', 'plan_pdf'], true)) {
            return $this->respondError('Invalid attachment type', 422);
        }
        $file = $this->request->getFile('file');
        if (!$file || !$file->isValid()) {
            return $this->respondError('No file was uploaded', 422);
        }

        $mime = $file->getMimeType();
        if ($kind === 'plan_pdf') {
            if ($mime !== 'application/pdf') {
                return $this->respondError('Upload a PDF file', 422);
            }
            if ($file->getSize() > 30 * 1024 * 1024) {
                return $this->respondError('The PDF may be up to 30MB', 422);
            }
        } else {
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                return $this->respondError('Upload a JPG, PNG or WEBP image', 422);
            }
            if ($file->getSize() > 10 * 1024 * 1024) {
                return $this->respondError('Images may be up to 10MB', 422);
            }
            $count = count($this->attachmentModel->forQuote((int) $quote['id'], ['photo', 'video_frame']));
            if ($count >= self::MAX_PHOTOS) {
                return $this->respondError('You can add up to ' . self::MAX_PHOTOS . ' images', 422);
            }
        }

        // Never the web root: these are the customer's property photos and their
        // architect's plans, served by viewAttachment() to the quote's owner only.
        $ext  = $kind === 'plan_pdf' ? 'pdf' : ($file->guessExtension() ?: 'jpg');
        $name = bin2hex(random_bytes(8)) . '.' . $ext;
        try {
            $file->move($this->attachmentFiles->requiredDirectory($this->attachmentFiles->relativeDirectory($quote)), $name);
        } catch (Throwable $e) {
            log_message('error', 'Quote attachment upload failed: ' . $e->getMessage());
            return $this->respondError('The file could not be stored', 500);
        }

        $meta = json_decode((string) $this->request->getPost('meta'), true);
        $meta = is_array($meta) ? array_filter([
            'step'  => isset($meta['step']) ? mb_substr((string) $meta['step'], 0, 40) : null,
            'label' => isset($meta['label']) ? mb_substr(strip_tags((string) $meta['label']), 0, 120) : null,
            'name'  => $kind === 'plan_pdf' ? mb_substr((string) $file->getClientName(), 0, 190) : null,
        ]) : ($kind === 'plan_pdf' ? ['name' => mb_substr((string) $file->getClientName(), 0, 190)] : []);

        $id = $this->attachmentModel->insert([
            'uuid'       => Uuid::uuid4()->toString(),
            'quote_id'   => (int) $quote['id'],
            'kind'       => $kind,
            'path'       => $this->attachmentFiles->relativePath($quote, $name),
            'meta'       => $meta ? json_encode($meta) : null,
            'sort_order' => count($this->attachmentModel->forQuote((int) $quote['id'])),
        ], true);

        return $this->respondSuccess(
            $this->quotes->presentAttachment($this->attachmentModel->find($id), (string) $quote['uuid']),
            'Uploaded',
            201
        );
    }

    /**
     * GET /api/quotes/{uuid}/attachments/{attachmentUuid}
     *
     * A stored attachment, served the way the quote's PDF is: property photos,
     * video frames and the pages of an architect's plan are never readable from
     * the public web root. A token in the query string is accepted because the
     * app loads these in `<img>` tags, which cannot carry a header, and the
     * native build runs on a different origin from the API.
     */
    public function viewAttachment($uuid, $attachmentUuid)
    {
        $user = $this->resolveViewUser();
        if (!$user) return $this->respondUnauthorized();

        $quote = $this->quoteModel->findByUuid((string) $uuid);
        if (!$quote || !$this->canAccessRecord($quote, $user)) {
            return $this->respondError('Quote not found', 404);
        }

        $attachment = $this->attachmentModel
            ->where('quote_id', (int) $quote['id'])
            ->where('uuid', (string) $attachmentUuid)
            ->first();
        if (!$attachment) {
            return $this->respondError('Attachment not found', 404);
        }

        try {
            $path = $this->attachmentFiles->readablePath($attachment);
        } catch (DomainException) {
            return $this->respondError('Attachment not found', 404);
        }

        $name = preg_replace('/[^a-zA-Z0-9_\-.]/', '_', basename($path));

        return $this->response
            ->setHeader('Content-Type', QuoteAttachmentService::mimeType($path))
            ->setHeader('Content-Disposition', 'inline; filename="' . $name . '"')
            // The stored file never changes under its name, so let the browser
            // keep it: the plan grid, the full-screen viewer and the crop all
            // ask for the same page image. `private` keeps it out of any proxy.
            ->setHeader('Cache-Control', 'private, max-age=86400')
            ->setBody((string) file_get_contents($path));
    }

    /** DELETE /api/quotes/{uuid}/attachments/{attachmentUuid} */
    public function deleteAttachment($uuid, $attachmentUuid)
    {
        [, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $att = $this->attachmentModel->where('quote_id', (int) $quote['id'])->where('uuid', (string) $attachmentUuid)->first();
        if (!$att) return $this->respondError('Attachment not found', 404);

        $related = [$att];
        if ($att['kind'] === 'plan_pdf') {
            foreach ($this->attachmentModel->forQuote((int) $quote['id'], ['plan_page']) as $page) {
                $meta = json_decode((string) $page['meta'], true);
                if (($meta['source'] ?? null) === $att['uuid']) {
                    $related[] = $page;
                }
            }
        }
        foreach ($related as $row) {
            $this->attachmentFiles->remove($row);
            $this->attachmentModel->delete((int) $row['id']);
        }
        return $this->respondSuccess(null, 'Removed');
    }

    /** POST /api/quotes/{uuid}/plan-pages  { attachment_uuid } — split a plan PDF into page images. */
    public function planPages($uuid)
    {
        [, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $pdf = $this->attachmentModel->where('quote_id', (int) $quote['id'])
            ->where('uuid', (string) ($this->input()['attachment_uuid'] ?? ''))
            ->where('kind', 'plan_pdf')
            ->first();
        if (!$pdf) return $this->respondError('Plan not found', 404);

        if (!extension_loaded('imagick')) {
            return $this->respond([
                'status'     => false,
                'message'    => 'PDF conversion is not available on this server',
                'error_code' => 'pdf_conversion_unavailable',
            ], 501);
        }

        // Replace pages of an earlier conversion of the same plan.
        foreach ($this->attachmentModel->forQuote((int) $quote['id'], ['plan_page']) as $page) {
            $meta = json_decode((string) $page['meta'], true);
            if (($meta['source'] ?? null) === $pdf['uuid']) {
                $this->attachmentFiles->remove($page);
                $this->attachmentModel->delete((int) $page['id']);
            }
        }

        // The pages are stored beside the plan, inside the private store: a page
        // of an architect's drawing is as private as the drawing itself.
        $sub = 'plan-' . $pdf['uuid'];
        try {
            $source = $this->attachmentFiles->readablePath($pdf);
            $dir    = $this->attachmentFiles->requiredDirectory($this->attachmentFiles->relativeDirectory($quote, $sub));
        } catch (DomainException) {
            return $this->respondError('Plan not found', 404);
        }

        $pages = [];
        try {
            set_time_limit(240);
            $counter = new \Imagick();
            $counter->pingImage($source);
            $pageCount = min(self::MAX_PLAN_PAGES, $counter->getNumberImages());
            $counter->clear();

            for ($i = 0; $i < $pageCount; $i++) {
                $page = new \Imagick();
                $page->setResolution(150, 150);
                $page->readImage($source . '[' . $i . ']');
                $page->setImageFormat('jpeg');
                $page->setImageCompressionQuality(85);
                $page->setImageBackgroundColor('white');
                $page->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
                $flat = $page->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
                $page->clear();

                $name = 'page-' . ($i + 1) . '.jpg';
                $flat->writeImage($dir . DIRECTORY_SEPARATOR . $name);
                $flat->clear();

                $id = $this->attachmentModel->insert([
                    'uuid'       => Uuid::uuid4()->toString(),
                    'quote_id'   => (int) $quote['id'],
                    'kind'       => 'plan_page',
                    'path'       => $this->attachmentFiles->relativePath($quote, $name, $sub),
                    'meta'       => json_encode(['page' => $i + 1, 'source' => $pdf['uuid']]),
                    'sort_order' => $i,
                ], true);
                $pages[] = $this->quotes->presentAttachment($this->attachmentModel->find($id), (string) $quote['uuid']);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Plan PDF conversion failed: ' . $e->getMessage());
            return $this->respond(['status' => false, 'message' => 'Could not read the PDF', 'error_code' => 'pdf_conversion_failed'], 500);
        }

        return $this->respondSuccess(['pages' => $pages]);
    }

    /**
     * POST /api/quotes/{uuid}/ai-takeoff
     * { attachment_uuids: [], source: photos|plan, space_mode: full|room|wall, description }
     */
    public function aiTakeoff($uuid)
    {
        [$user, $quote, $error] = $this->authorizeQuote($uuid, Permissions::EDIT_REPORTS);
        if ($error) return $error;

        $data      = $this->input();
        $source    = in_array($data['source'] ?? '', AiTakeoffService::SOURCES, true) ? $data['source'] : 'photos';
        $spaceMode = in_array($data['space_mode'] ?? '', AiTakeoffService::SPACE_MODES, true) ? $data['space_mode'] : 'full';
        $wanted    = array_values(array_filter((array) ($data['attachment_uuids'] ?? []), 'is_string'));
        // Without an explicit selection a plan uses its PDF pages; a selection may also
        // include plan images uploaded as pictures (e.g. when PDF conversion is unavailable).
        $kinds = $wanted !== []
            ? ['photo', 'video_frame', 'plan_page']
            : ($source === 'plan' ? ['plan_page'] : ['photo', 'video_frame']);

        $paths  = [];
        $labels = [];
        foreach ($this->attachmentModel->forQuote((int) $quote['id'], $kinds) as $att) {
            if ($wanted !== [] && !in_array($att['uuid'], $wanted, true)) {
                continue;
            }
            try {
                // Also migrates an image still sitting in the web root.
                $paths[]  = $this->attachmentFiles->readablePath($att);
                $labels[] = $this->attachmentLabel($att);
            } catch (DomainException) {
                log_message('warning', 'Quote attachment ' . $att['uuid'] . ' has no readable file');
            }
        }
        if ($paths === []) {
            return $this->respond(['status' => false, 'message' => 'Add photos or plan pages first', 'error_code' => 'no_images'], 422);
        }

        // Photos identify, they do not measure: they are added to a room that
        // was measured with AR or drawn by hand, and there has to be one.
        $existing = null;
        if ($source === 'photos') {
            $existing = $this->quotes->currentDrawing($quote);
            $rooms    = array_values(array_filter($existing['elements'] ?? [], static fn($e) => ($e['type'] ?? '') === 'room' && count((array) ($e['points'] ?? [])) >= 3));
            if ($rooms === []) {
                return $this->respond(['status' => false, 'message' => 'Measure the room with AR or draw it first', 'error_code' => 'no_measured_room'], 422);
            }
        }

        $ai = new AiTakeoffService();
        if (!$ai->isConfigured()) {
            return $this->respond(['status' => false, 'message' => 'AI is not configured yet', 'error_code' => 'ai_not_configured'], 503);
        }

        $list     = $this->quotes->listForQuote($quote);
        $items    = $list ? $this->pricing->presentItems((int) $list['id'], true) : [];
        $defaults = [];
        foreach ($this->pricing->catalog()['types'] as $type) {
            $defaults[$type['code']] = $type;
        }

        $description = mb_substr((string) ($data['description'] ?? ''), 0, 4000);

        if ($existing !== null) {
            try {
                set_time_limit(240);
                $roomNames = array_map(static fn($r) => (string) ($r['label'] ?? ''), $rooms);
                $raw       = $ai->identify($paths, $labels, $description, $items, $roomNames, (string) ($quote['locale'] ?? 'en'));
                $existing['meta']['space_mode'] = $spaceMode;
                $result    = $ai->applyFindings($existing, $raw, $items, $defaults, (string) ($quote['locale'] ?? 'en'));
            } catch (\Throwable $e) {
                log_message('error', 'AI photo identification failed: ' . $e->getMessage());
                return $this->respond(['status' => false, 'message' => 'The AI could not analyse the images', 'error_code' => 'ai_failed'], 502);
            }

            $this->quotes->saveDrawing($quote, $result['drawing'], (int) $user->user_id, null, true, 'ai');
            $fresh = $this->quoteModel->find((int) $quote['id']);

            return $this->respondSuccess(array_merge($this->full($fresh, $user), [
                'ai'      => $result['drawing']['meta'],
                'summary' => $result['summary'],
            ]), 'Photos analysed');
        }

        try {
            set_time_limit(240);
            $result = $ai->analyze($paths, $source, $spaceMode, $description, $items, $defaults, (string) $quote['unit_system']);
        } catch (\Throwable $e) {
            log_message('error', 'AI take-off failed: ' . $e->getMessage());
            return $this->respond(['status' => false, 'message' => 'The AI could not analyse the images', 'error_code' => 'ai_failed'], 502);
        }

        if (empty($result['drawing']['elements'])) {
            return $this->respond(['status' => false, 'message' => 'No room could be recognised', 'error_code' => 'ai_no_rooms'], 422);
        }

        $this->quotes->saveDrawing($quote, $result['drawing'], (int) $user->user_id, null, true, 'ai');
        $fresh = $this->quoteModel->find((int) $quote['id']);

        return $this->respondSuccess(array_merge($this->full($fresh, $user), [
            'ai' => $result['drawing']['meta'],
        ]), 'Drawing created');
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /** What an uploaded image shows, from the capture step it was taken at. */
    private function attachmentLabel(array $att): string
    {
        $meta = is_string($att['meta'] ?? null) ? (json_decode($att['meta'], true) ?: []) : (array) ($att['meta'] ?? []);
        $step = (string) ($meta['step'] ?? '');
        if (($att['kind'] ?? '') === 'video_frame') {
            return 'video frame ' . ($meta['label'] ?? '');
        }
        return match (true) {
            str_starts_with($step, 'wall_') => 'wall ' . strtoupper(substr($step, 5, 1)),
            $step === 'floor'               => 'floor',
            $step === 'ceiling'             => 'ceiling',
            $step === 'openings'            => 'doors and windows',
            $step === 'rooms'               => 'other rooms',
            default                         => 'site photo',
        };
    }

    /**
     * @return array{0: ?object, 1: ?array, 2: ?\CodeIgniter\HTTP\ResponseInterface}
     */
    private function authorizeQuote($uuid, ?string $permission = null): array
    {
        $user = $this->checkToken();
        if (!$user) {
            return [null, null, $this->respondUnauthorized()];
        }
        if ($permission !== null && !$this->userHasPermission($user, $permission)) {
            return [$user, null, $this->respondForbidden('You do not have permission to do this')];
        }
        $quote = $this->quoteModel->findByUuid((string) $uuid);
        if (!$quote || !$this->canAccessRecord($quote, $user)) {
            return [$user, null, $this->respondError('Quote not found', 404)];
        }
        return [$user, $quote, null];
    }

    /** Authorization header, or a token in the query string for a browser tab. */
    private function resolveViewUser(): ?object
    {
        $user = $this->checkToken();
        if ($user) return $user;

        $token = (string) ($this->request->getGet('token') ?? '');
        if ($token === '') return null;

        try {
            return $this->tokenService->decodeToken($token);
        } catch (Throwable) {
            return null;
        }
    }

    private function full(array $quote, object $user): array
    {
        return array_merge($this->quotes->loadFull($quote), ['permissions' => $this->quotePermissions($user)]);
    }

    private function findItem(array $quote, $itemUuid): ?array
    {
        return $this->itemModel->where('quote_id', (int) $quote['id'])->where('uuid', (string) $itemUuid)->first();
    }

    private function itemResponse(array $quote, ?array $item, int $code = 200)
    {
        $fresh = $this->quoteModel->find((int) $quote['id']);
        return $this->respondSuccess([
            'item'   => $item ? $this->quotes->presentItem($item) : null,
            'quote'  => $this->quotes->presentQuote($fresh),
            'totals' => $this->quotes->totalsFor($fresh),
        ], 'Saved', $code);
    }

    private function itemError(string $code)
    {
        $messages = [
            'qty_requires_override'       => 'This quantity comes from the drawing — override it instead',
            'invalid_unit'                => 'Unknown unit',
            'unit_locked'                 => 'Only a manager can change the unit of a drawing item',
            'unit_dimension_mismatch'     => 'The new unit must measure the same thing (area, length…)',
            'material_not_found'          => 'Material not found in this price list',
            'material_wrong_element'      => 'This material belongs to a different element',
            'element_not_found'           => 'The drawing element no longer exists',
            'unit_incompatible'           => 'This material cannot be measured on this element',
            'system_list_readonly'        => 'Create your own price list in the price settings to save prices',
            'override_only_drawing_items' => 'Only drawing items can be overridden',
        ];
        return $this->respond([
            'status'     => false,
            'message'    => $messages[$code] ?? 'Could not save',
            'error_code' => $code,
        ], 422);
    }

    /** Quotes with unpriced items can only be approved by a manager. */
    private function missingPriceGate(array $quote, object $user)
    {
        $missing = $this->quotes->missingPriceCount($quote);
        if ($missing > 0 && !$this->userHasPermission($user, Permissions::APPROVE_QUOTES)) {
            return $this->respond([
                'status'     => false,
                'message'    => 'Some items have no price. Price them or ask a manager to approve the quote.',
                'error_code' => 'missing_prices',
                'data'       => ['missing_count' => $missing],
            ], 422);
        }
        return null;
    }

    private function ensureShared(array $quote, object $user): array
    {
        $update = [];
        if (empty($quote['share_token'])) {
            $update['share_token'] = bin2hex(random_bytes(20));
        }
        if ($quote['status'] === 'draft') {
            $update['status']  = 'sent';
            $update['sent_at'] = date('Y-m-d H:i:s');
        }
        if (empty($quote['finalized_at'])) {
            $update['finalized_at']                  = date('Y-m-d H:i:s');
            $update['finalized_by']                  = (int) $user->user_id;
            $update['finalized_with_missing_prices'] = $this->quotes->missingPriceCount($quote) > 0 ? 1 : 0;
        }
        if ($update) {
            $this->quoteModel->update((int) $quote['id'], $update);
        }
        return $this->quoteModel->find((int) $quote['id']);
    }

    /**
     * Renders the document, takes the PDF out of the public web root and files
     * it in the quote's folder.
     *
     * @return array{file_name: string, full_path: string, stored_path: string, url: string, folder_uuid: ?string, folder_file_uuid: ?string}|null
     */
    private function renderAndStore(array $quote, string $mode, object $user): ?array
    {
        set_time_limit(240);
        $doc = $this->documents->quoteDocument($quote, $mode, true);
        $pdf = $this->documents->renderPdf($doc);
        if (!$pdf) {
            return null;
        }

        $stored = $this->folders->fileGeneratedPdf(
            $quote,
            $mode,
            $this->documents->storePdf($quote, $doc, $pdf),
            (int) $user->user_id
        );
        if ($mode === 'quote') {
            $this->quoteModel->update((int) $quote['id'], ['last_pdf_path' => $stored['stored_path']]);
        }
        return $stored;
    }

}
