<?php

namespace App\Controllers\Api;

use App\Models\CustomerInvoiceModel;
use App\Models\QuoteModel;
use App\Services\QuoteDocumentService;
use App\Traits\QuoteAccessTrait;

/**
 * Documents shared with a contractor's client through a secret link — no login.
 * Remote signing of a price quote (simpleai.pdf 3.4) and viewing an invoice (3.5).
 *
 * Routes live under /api/public/*, which the JWT and user-status filters skip.
 */
class PublicDocumentsController extends BaseApiController
{
    use QuoteAccessTrait;

    private const MAX_SIGNATURE_BYTES = 700000;

    /** GET /api/public/quotes/{token} */
    public function quote($token)
    {
        $quote = (new QuoteModel())->findByShareToken((string) $token);
        if (!$quote) {
            return $this->respondError('Document not found', 404);
        }
        return $this->respondSuccess($this->quotePayload($quote, (string) $token));
    }

    /** POST /api/public/quotes/{token}/sign  { name, signature: data:image/png;base64,... } */
    public function signQuote($token)
    {
        $model = new QuoteModel();
        $quote = $model->findByShareToken((string) $token);
        if (!$quote) {
            return $this->respondError('Document not found', 404);
        }

        if ($quote['status'] !== 'sent') {
            $code = match ($quote['status']) {
                'signed'    => 'already_signed',
                'cancelled' => 'quote_cancelled',
                default     => 'quote_updating',
            };
            return $this->respond(['status' => false, 'message' => 'This quote cannot be signed right now', 'error_code' => $code], 409);
        }

        $data = $this->input();
        $name = mb_substr(trim(strip_tags((string) ($data['name'] ?? ''))), 0, 190);
        if ($name === '') {
            return $this->respond(['status' => false, 'message' => 'Please type your full name', 'error_code' => 'name_required'], 422);
        }

        $signature = (string) ($data['signature'] ?? '');
        if (
            strlen($signature) > self::MAX_SIGNATURE_BYTES
            || !preg_match('#^data:image/(png|jpeg);base64,([A-Za-z0-9+/=]+)$#', $signature, $m)
            || base64_decode($m[2], true) === false
        ) {
            return $this->respond(['status' => false, 'message' => 'Please sign in the box', 'error_code' => 'invalid_signature'], 422);
        }

        $model->update((int) $quote['id'], [
            'client_signature'   => $signature,
            'client_signed_name' => $name,
            'signed_at'          => date('Y-m-d H:i:s'),
            'signed_ip'          => $this->request->getIPAddress(),
            'status'             => 'signed',
        ]);

        return $this->respondSuccess($this->quotePayload($model->find((int) $quote['id']), (string) $token), 'Signed');
    }

    /** GET /api/public/quotes/{token}/pdf */
    public function quotePdf($token)
    {
        $quote = (new QuoteModel())->findByShareToken((string) $token);
        if (!$quote) {
            return $this->respondError('Document not found', 404);
        }
        $service = new QuoteDocumentService();
        return $this->streamPdf($service, $service->quoteDocument($quote, 'quote', true));
    }

    /** GET /api/public/invoices/{token} */
    public function invoice($token)
    {
        $invoice = (new CustomerInvoiceModel())->findByShareToken((string) $token);
        if (!$invoice || $invoice['status'] === 'draft') {
            return $this->respondError('Document not found', 404);
        }
        return $this->respondSuccess([
            'document' => (new QuoteDocumentService())->invoiceDocument($invoice),
            'status'   => $invoice['status'],
            'pdf_url'  => base_url('api/public/invoices/' . $token . '/pdf'),
        ]);
    }

    /** GET /api/public/invoices/{token}/pdf */
    public function invoicePdf($token)
    {
        $invoice = (new CustomerInvoiceModel())->findByShareToken((string) $token);
        if (!$invoice || $invoice['status'] === 'draft') {
            return $this->respondError('Document not found', 404);
        }
        $service = new QuoteDocumentService();
        return $this->streamPdf($service, $service->invoiceDocument($invoice, true));
    }

    private function quotePayload(array $quote, string $token): array
    {
        return [
            'document'  => (new QuoteDocumentService())->quoteDocument($quote, 'quote'),
            'status'    => $quote['status'],
            'can_sign'  => $quote['status'] === 'sent',
            'is_signed' => !empty($quote['signed_at']),
            'pdf_url'   => base_url('api/public/quotes/' . $token . '/pdf'),
        ];
    }

    private function streamPdf(QuoteDocumentService $service, array $doc)
    {
        set_time_limit(240);
        $pdf = $service->renderPdf($doc);
        if (!$pdf) {
            return $this->respondError('Could not create the PDF', 500);
        }
        $name = preg_replace('/[^A-Za-z0-9\-_]/', '_', $doc['title'] . '_' . ltrim($doc['number'], '#')) . '.pdf';
        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $name . '"')
            ->setBody($pdf);
    }
}
