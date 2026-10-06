<?php

namespace App\Services;

use App\Models\CustomerInvoiceItemModel;
use App\Models\OrganizationModel;
use App\Models\QuoteItemModel;
use App\Models\ReportSettingsModel;
use App\Models\UsersModel;
use App\Traits\BrowsershotTrait;
use Spatie\Browsershot\Browsershot;

/**
 * Client-facing documents: the price quote (3.4), the bill of quantities with
 * or without prices (3.2) and the invoice (3.5).
 *
 * One document array feeds the PDF template, the public signing page and the
 * email, so all three always show the same thing. Documents are rendered in
 * the record's own language (English/LTR or Hebrew/RTL).
 */
class QuoteDocumentService
{
    use BrowsershotTrait;

    public const QUOTE_MODES = ['quote', 'boq_priced', 'boq_unpriced'];

    // =========================================================================
    // Document data
    // =========================================================================

    public function quoteDocument(array $quote, string $mode = 'quote', bool $forPdf = false): array
    {
        $mode   = in_array($mode, self::QUOTE_MODES, true) ? $mode : 'quote';
        $locale = ($quote['locale'] ?? 'en') === 'he' ? 'he' : 'en';
        $labels = self::labels($locale);
        $isBoq  = $mode !== 'quote';

        $items = [];
        foreach ((new QuoteItemModel())->forQuote((int) $quote['id']) as $row) {
            if ((int) $row['include_in_quote'] !== 1) {
                continue;
            }
            $items[] = [
                'name'         => $row['name'],
                'description'  => $row['description'],
                'client_note'  => $row['client_note'],
                'room'         => $row['room_label'],
                'element'      => $row['element_label'],
                'qty'          => (float) $row['qty_final'],
                'unit'         => $row['unit'],
                'unit_label'   => self::unitLabel($row['unit'], $locale),
                'unit_price'   => (float) $row['unit_price'],
                'discount_pct' => (float) $row['discount_pct'],
                'line_total'   => (float) $row['line_total'],
                'min_applied'  => (int) $row['min_applied'] === 1,
            ];
        }

        $recipient = trim(($quote['recipient_first_name'] ?? '') . ' ' . ($quote['recipient_last_name'] ?? ''));

        return [
            'kind'                 => 'quote',
            'mode'                 => $mode,
            'show_prices'          => $mode !== 'boq_unpriced',
            'locale'               => $locale,
            'dir'                  => $locale === 'he' ? 'rtl' : 'ltr',
            'labels'               => $labels,
            'title'                => $isBoq ? $labels['bill_of_quantities'] : $labels['price_quote'],
            'number'               => '#' . $quote['quote_number'],
            'project'              => $quote['title'],
            'revision'             => (int) $quote['revision'],
            'status'               => $quote['status'],
            'date'                 => $quote['quote_date'],
            'date_label'           => $labels['date'],
            'second_date'          => $isBoq ? null : $quote['valid_until'],
            'second_date_label'    => $labels['valid_until'],
            'contractor'           => $this->contractor($quote, $forPdf),
            'client'               => [
                'name'          => $recipient !== '' ? $recipient : (string) ($quote['client_name'] ?? ''),
                'address'       => $quote['recipient_address'] ?: ($quote['address'] ?? null),
                'zip'           => $quote['recipient_zip'],
                'phone'         => $quote['recipient_phone'] ?: ($quote['phone'] ?? null),
                'email'         => $quote['recipient_email'],
                'claim_number'  => $quote['claim_number'],
                'received_date' => $quote['received_date'],
            ],
            'property_address'     => $quote['address'],
            // The intake details the client fills in on the quote screen. Each
            // one is null when it was left empty, and the template then skips it
            // entirely — "what is not filled in must not appear".
            'purpose'              => self::text($quote['purpose'] ?? null),
            'structure_description' => self::text($quote['structure_description'] ?? null),
            'structure_image'      => $this->structureImage($quote, $forPdf),
            'items'                => $items,
            'currency'             => $quote['currency'],
            'currency_symbol'      => self::currencySymbol($quote['currency']),
            'subtotal'             => (float) $quote['subtotal'],
            'tax_label'            => $quote['tax_label'] ?: $labels['tax'],
            'tax_rate'             => (float) $quote['tax_rate'],
            'tax_amount'           => (float) $quote['tax_amount'],
            'total'                => (float) $quote['total'],
            'terms'                => $isBoq ? null : $quote['terms'],
            'notes'                => self::text($quote['notes'] ?? null),
            'contractor_signature' => $isBoq ? null : $this->contractorSignature($quote, $forPdf),
            'client_signature'     => $isBoq ? null : ($quote['client_signature'] ?: null),
            'client_signed_name'   => $isBoq ? null : $quote['client_signed_name'],
            'signed_at'            => $isBoq ? null : $quote['signed_at'],
            'drawing'              => $forPdf ? $this->drawingAppendix($quote) : null,
            'stamp'                => $quote['status'] === 'cancelled' ? $labels['cancelled'] : null,
        ];
    }

    public function invoiceDocument(array $invoice, bool $forPdf = false): array
    {
        $locale = ($invoice['locale'] ?? 'en') === 'he' ? 'he' : 'en';
        $labels = self::labels($locale);

        $items = [];
        foreach ((new CustomerInvoiceItemModel())->forInvoice((int) $invoice['id']) as $row) {
            $items[] = [
                'name'         => $row['name'],
                'description'  => $row['description'],
                'client_note'  => null,
                'room'         => null,
                'element'      => null,
                'qty'          => (float) $row['qty'],
                'unit'         => $row['unit'],
                'unit_label'   => self::unitLabel($row['unit'], $locale),
                'unit_price'   => (float) $row['unit_price'],
                'discount_pct' => (float) $row['discount_pct'],
                'line_total'   => (float) $row['line_total'],
                'min_applied'  => false,
            ];
        }

        $stamp = null;
        if ($invoice['status'] === 'cancelled') {
            $stamp = $labels['cancelled'];
        } elseif ($invoice['status'] === 'paid') {
            $stamp = $labels['paid'];
        }

        return [
            'kind'                 => 'invoice',
            'mode'                 => 'invoice',
            'show_prices'          => true,
            'locale'               => $locale,
            'dir'                  => $locale === 'he' ? 'rtl' : 'ltr',
            'labels'               => $labels,
            'title'                => $labels['invoice'],
            'number'               => 'INV-' . $invoice['invoice_number'],
            'project'              => $invoice['title'],
            'revision'             => null,
            'status'               => $invoice['status'],
            'date'                 => $invoice['invoice_date'],
            'date_label'           => $labels['date'],
            'second_date'          => $invoice['due_date'],
            'second_date_label'    => $labels['due_date'],
            'contractor'           => $this->contractor($invoice, $forPdf),
            'client'               => [
                'name'          => (string) ($invoice['client_name'] ?? ''),
                'address'       => $invoice['client_address'],
                'zip'           => $invoice['client_zip'],
                'phone'         => $invoice['client_phone'],
                'email'         => $invoice['client_email'],
                'claim_number'  => $invoice['claim_number'],
                'received_date' => null,
            ],
            'property_address'     => null,
            // An invoice has no intake screen behind it, so these never show.
            'purpose'              => null,
            'structure_description' => null,
            'structure_image'      => null,
            'items'                => $items,
            'currency'             => $invoice['currency'],
            'currency_symbol'      => self::currencySymbol($invoice['currency']),
            'subtotal'             => (float) $invoice['subtotal'],
            'tax_label'            => $invoice['tax_label'] ?: $labels['tax'],
            'tax_rate'             => (float) $invoice['tax_rate'],
            'tax_amount'           => (float) $invoice['tax_amount'],
            'total'                => (float) $invoice['total'],
            'terms'                => null,
            'notes'                => self::text($invoice['notes'] ?? null),
            'contractor_signature' => $this->contractorSignature($invoice, $forPdf),
            'client_signature'     => null,
            'client_signed_name'   => null,
            'signed_at'            => null,
            'drawing'              => null,
            'stamp'                => $stamp,
            'cancel_reason'        => $invoice['status'] === 'cancelled' ? $invoice['cancel_reason'] : null,
        ];
    }

    // =========================================================================
    // PDF
    // =========================================================================

    public function renderPdf(array $doc): ?string
    {
        try {
            if (!class_exists(Browsershot::class)) {
                log_message('error', 'QuoteDocumentService: Browsershot is not installed');
                return null;
            }

            $html   = view('pdf/quote_document', ['doc' => $doc]);
            $footer = '<div style="width:100%;font-size:8px;color:#9ca3af;padding:0 10mm;font-family:Arial,sans-serif;'
                . 'direction:' . $doc['dir'] . ';display:flex;justify-content:space-between;">'
                . '<span>' . esc(($doc['contractor']['name'] ?? '') . ' · ' . $doc['title'] . ' ' . $doc['number']) . '</span>'
                . '<span><span class="pageNumber"></span> / <span class="totalPages"></span></span></div>';

            return $this->configurePdfBrowsershot(\App\Libraries\PortableBrowsershot::html($html), '<div></div>', $footer)
                ->margins(12, 10, 16, 10)
                ->pdf();
        } catch (\Throwable $e) {
            log_message('error', 'QuoteDocumentService PDF error: ' . $this->summarizePdfGenerationError($e->getMessage()));
            return null;
        }
    }

    /**
     * @return array{file_name: string, path: string, url: string, full_path: string}
     */
    public function storePdf(array $record, array $doc, string $pdf): array
    {
        $folder = $doc['kind'] === 'invoice' ? 'invoices' : 'quotes';
        $org    = $record['organization_id'] ?? 'default';
        $dir    = 'uploads/' . $folder . '/' . $org . '/' . $record['uuid'];
        if (!is_dir(FCPATH . $dir)) {
            mkdir(FCPATH . $dir, 0755, true);
        }

        $prefix = match ($doc['mode']) {
            'invoice'      => 'Invoice',
            'boq_priced'   => 'BOQ',
            'boq_unpriced' => 'BOQ_no_prices',
            default        => 'Quote',
        };
        $number   = preg_replace('/[^A-Za-z0-9\-]/', '', (string) $doc['number']);
        $fileName = $prefix . '_' . $number . '_' . date('Y-m-d_H-i') . '.pdf';
        file_put_contents(FCPATH . $dir . '/' . $fileName, $pdf);

        return [
            'file_name' => $fileName,
            'path'      => '/' . $dir . '/' . $fileName,
            'url'       => base_url($dir . '/' . $fileName),
            'full_path' => FCPATH . $dir . '/' . $fileName,
        ];
    }

    // =========================================================================
    // Email
    // =========================================================================

    /**
     * Email a document to the client in the background (same spark command the
     * reports use), with the PDF attached and a link to the online document.
     */
    public function queueEmail(string $to, array $doc, string $link, string $pdfPath): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !is_file($pdfPath)) {
            return false;
        }

        $labels   = $doc['labels'];
        $viewData = [
            'locale'         => $doc['locale'],
            'dir'            => $doc['dir'],
            'labels'         => $labels,
            'recipientName'  => $doc['client']['name'] ?? '',
            'documentTitle'  => $doc['title'],
            'documentNumber' => $doc['number'],
            'projectName'    => $doc['project'],
            'contractorName' => $doc['contractor']['name'] ?? '',
            'totalFormatted' => $doc['show_prices'] ? self::money($doc['total'], $doc['currency_symbol']) : null,
            'link'           => $link,
            'isInvoice'      => $doc['kind'] === 'invoice',
        ];
        $payload = [
            'email'       => $to,
            'userName'    => $viewData['recipientName'],
            'filePath'    => $pdfPath,
            'reportTitle' => $doc['title'] . ' ' . $doc['number'],
            'reportDate'  => date('d/m/Y'),
            'baseUrl'     => base_url(),
            'template'    => 'emails/quote_document',
            'subject'     => $doc['title'] . ' ' . $doc['number'] . ' — ' . ($viewData['contractorName'] ?: 'SimpleAI'),
            'viewData'    => $viewData,
        ];

        try {
            $command = sprintf(
                'php %s email:send-report %s',
                escapeshellarg(FCPATH . '../spark'),
                escapeshellarg(base64_encode(json_encode($payload, JSON_UNESCAPED_UNICODE)))
            );
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                pclose(popen('start /B ' . $command . ' > NUL 2>&1', 'r'));
            } else {
                exec($command . ' > /dev/null 2>&1 &');
            }
            log_message('info', 'Quote document email queued for: ' . $to);
            return true;
        } catch (\Throwable $e) {
            log_message('error', 'Failed to queue quote document email: ' . $e->getMessage());
            return false;
        }
    }

    // =========================================================================
    // Contractor details
    // =========================================================================

    private function contractor(array $record, bool $forPdf): array
    {
        $org  = !empty($record['organization_id']) ? (new OrganizationModel())->find((int) $record['organization_id']) : null;
        $user = (new UsersModel())->find((int) $record['user_id']) ?? [];
        $person = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

        $logo = null;
        if (!empty($org['logo'])) {
            $path = ltrim((string) $org['logo'], '/');
            if (!str_starts_with($path, 'uploads/') && !str_starts_with($path, 'http')) {
                $path = 'uploads/' . $path;
            }
            if (str_starts_with($path, 'http')) {
                // A logo stored as an absolute URL. Headless Chrome fetches it
                // like any other image (the report header does the same), and
                // the PDF waits for the network to go idle before printing.
                $logo = $path;
            } elseif (is_file(FCPATH . $path)) {
                $logo = $forPdf ? $this->imageToBase64($path, 400, 200) : base_url($path);
            }
        }

        $name = $org['invoice_name'] ?? null;
        if (!$name) {
            $name = $org['name'] ?? null;
        }
        if (!$name) {
            $name = $user['company_name'] ?? null;
        }

        return [
            'name'    => $name ?: $person,
            'person'  => $person,
            'address' => $org['address'] ?? null,
            'phone'   => ($org['header_phone'] ?? null) ?: ($user['phone_mobile'] ?? null),
            'mobile'  => $org['header_phone_mobile'] ?? null,
            'email'   => ($org['header_email'] ?? null) ?: ($user['email'] ?? null),
            'website' => ($org['header_website'] ?? null) ?: ($user['website_url'] ?? null),
            'logo'    => $logo,
        ];
    }

    /**
     * The photo of the property taken on the quote intake screen
     * (`structure_image`), ready to be used as an `<img src>`.
     *
     * Stored either as a data URI (the usual case — the browser uploads it
     * inline, exactly as the reports do), as a path under `uploads/` or as an
     * absolute URL. Returns null when there is no photo, so the template leaves
     * the figure out altogether.
     */
    private function structureImage(array $quote, bool $forPdf): ?string
    {
        $image = $quote['structure_image'] ?? null;
        if (!is_string($image) || trim($image) === '') {
            return null;
        }
        $image = trim($image);

        if ($forPdf) {
            // Inline it so the PDF does not depend on the file being reachable;
            // fall back to the original value (a URL Chrome can fetch itself).
            return $this->imageToBase64($image, 900, 700) ?? $image;
        }

        if (str_starts_with($image, 'data:image/') || str_starts_with($image, 'http')) {
            return $image;
        }
        return base_url(ltrim($image, '/'));
    }

    /**
     * The contractor's signature comes from the existing report settings
     * ("there is already a place to define it", simpleai.pdf 3.4).
     */
    private function contractorSignature(array $record, bool $forPdf): ?string
    {
        if (empty($record['organization_id'])) {
            return null;
        }
        $settings  = (new ReportSettingsModel())->getByOrganization((int) $record['organization_id']);
        $signature = $settings['signature'] ?? null;
        if (!$signature) {
            return null;
        }
        if (str_starts_with($signature, 'data:image/')) {
            return $signature;
        }
        $path = ltrim($signature, '/');
        if (!is_file(FCPATH . $path)) {
            return null;
        }
        return $forPdf ? $this->imageToBase64($path) : base_url($path);
    }

    /**
     * The drawing, as an appendix image for the PDF (client feedback, round 1:
     * "when sending a quote, attach the drawing to the PDF as an appendix").
     *
     * Returns null — and the document then has no appendix at all — when the
     * quote has no drawing (a `standard` quote), when the browser never managed
     * to upload a snapshot of it, or when the organization turned the appendix
     * off in the settings. It is only ever built for the PDF: the snapshot is a
     * private file with no public URL, and the online document and the email
     * would otherwise carry a megabyte of base64 for nothing.
     */
    private function drawingAppendix(array $quote): ?string
    {
        if (($quote['quote_type'] ?? '') === 'standard') {
            return null;
        }

        if (!empty($quote['organization_id'])) {
            $model    = new ReportSettingsModel();
            $settings = $model->getByOrganization((int) $quote['organization_id']);
            if (!$model->isQuoteDrawingAttached($settings)) {
                return null;
            }
        }

        try {
            return (new QuoteDrawingSnapshotService())->dataUri($quote);
        } catch (\Throwable $e) {
            log_message('error', 'QuoteDocumentService drawing appendix error: ' . $e->getMessage());
            return null;
        }
    }

    // =========================================================================
    // Formatting
    // =========================================================================

    /**
     * A free-text field as the document should carry it: the trimmed text, or
     * null when it is empty or only whitespace. The template tests every field
     * before printing it, so null is what keeps an unfilled field off the page.
     */
    public static function text($value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    public static function money(float $value, string $symbol): string
    {
        return $symbol . number_format($value, 2);
    }

    public static function quantity(float $value): string
    {
        return floor($value) == $value ? number_format($value, 0) : number_format($value, 2);
    }

    public static function currencySymbol(?string $currency): string
    {
        $map = ['USD' => '$', 'ILS' => '₪', 'EUR' => '€', 'GBP' => '£', 'CAD' => 'C$', 'AUD' => 'A$'];
        $currency = strtoupper((string) $currency);
        return $map[$currency] ?? ($currency !== '' ? $currency . ' ' : '$');
    }

    public static function unitLabel(?string $unit, string $locale): string
    {
        $unit = strtoupper((string) $unit);
        $en = ['SF' => 'SF', 'SY' => 'SY', 'M2' => 'm²', 'LF' => 'LF', 'M' => 'm', 'CF' => 'CF', 'CY' => 'CY', 'M3' => 'm³', 'EA' => 'ea', 'HR' => 'hr', 'DAY' => 'day'];
        $he = ['SF' => 'רגל²', 'SY' => 'יארד²', 'M2' => 'מ״ר', 'LF' => 'רגל', 'M' => 'מ׳', 'CF' => 'רגל³', 'CY' => 'יארד³', 'M3' => 'מ״ק', 'EA' => 'יח׳', 'HR' => 'שעה', 'DAY' => 'יום'];
        $map = $locale === 'he' ? $he : $en;
        return $map[$unit] ?? $unit;
    }

    public static function labels(string $locale): array
    {
        $en = [
            'price_quote'          => 'Price Quote',
            'bill_of_quantities'   => 'Bill of Quantities',
            'invoice'              => 'Invoice',
            'date'                 => 'Date',
            'valid_until'          => 'Valid until',
            'due_date'             => 'Due date',
            'revision'             => 'Revision',
            'from'                 => 'From',
            'prepared_for'         => 'Prepared for',
            'bill_to'              => 'Bill to',
            'project'              => 'Project',
            'property_address'     => 'Property address',
            'scope_of_work'        => 'Scope of work',
            'property_description' => 'Property description',
            'property_photo'       => 'Property photo',
            'claim_number'         => 'Claim #',
            'received_date'        => 'Received',
            'phone'                => 'Phone',
            'mobile'               => 'Mobile',
            'email'                => 'Email',
            'zip'                  => 'ZIP',
            'item'                 => 'Item',
            'description'          => 'Description',
            'qty'                  => 'Qty',
            'unit'                 => 'Unit',
            'unit_price'           => 'Unit price',
            'discount'             => 'Discount',
            'line_total'           => 'Total',
            'subtotal'             => 'Subtotal',
            'tax'                  => 'Tax',
            'grand_total'          => 'Total',
            'terms'                => 'Terms & conditions',
            'notes'                => 'Notes',
            'contractor_signature' => 'Contractor signature',
            'client_signature'     => 'Client signature',
            'signed_by'            => 'Signed by',
            'signed_on'            => 'Signed on',
            'cancelled'            => 'CANCELLED',
            'paid'                 => 'PAID',
            'cancel_reason'        => 'Cancellation reason',
            'minimum_charge'       => 'Minimum charge',
            'appendix_drawing'     => 'Appendix — Drawing',
            'appendix_drawing_note' => 'The drawing the quantities in this quote were measured from.',
            'no_items'             => 'No items',
            'general'              => 'General',
            'email_greeting'       => 'Hello',
            'email_intro_quote'    => 'Please find attached your price quote. You can also review and sign it online:',
            'email_intro_invoice'  => 'Please find attached your invoice. You can also view it online:',
            'email_button_quote'   => 'Review & sign',
            'email_button_invoice' => 'View invoice',
            'email_total'          => 'Total',
            'email_thanks'         => 'Thank you,',
        ];
        $he = [
            'price_quote'          => 'הצעת מחיר',
            'bill_of_quantities'   => 'כתב כמויות',
            'invoice'              => 'חשבונית',
            'date'                 => 'תאריך',
            'valid_until'          => 'בתוקף עד',
            'due_date'             => 'לתשלום עד',
            'revision'             => 'גרסה',
            'from'                 => 'מאת',
            'prepared_for'         => 'עבור',
            'bill_to'              => 'לכבוד',
            'project'              => 'פרויקט',
            'property_address'     => 'כתובת הנכס',
            'scope_of_work'        => 'היקף העבודה',
            'property_description' => 'תיאור הנכס',
            'property_photo'       => 'תמונת הנכס',
            'claim_number'         => 'מס׳ תביעה',
            'received_date'        => 'התקבל',
            'phone'                => 'טלפון',
            'mobile'               => 'נייד',
            'email'                => 'אימייל',
            'zip'                  => 'מיקוד',
            'item'                 => 'פריט',
            'description'          => 'תיאור',
            'qty'                  => 'כמות',
            'unit'                 => 'יחידה',
            'unit_price'           => 'מחיר יחידה',
            'discount'             => 'הנחה',
            'line_total'           => 'סה״כ',
            'subtotal'             => 'סכום ביניים',
            'tax'                  => 'מע״מ',
            'grand_total'          => 'סה״כ לתשלום',
            'terms'                => 'תנאים והערות',
            'notes'                => 'הערות',
            'contractor_signature' => 'חתימת הקבלן',
            'client_signature'     => 'חתימת הלקוח',
            'signed_by'            => 'נחתם על ידי',
            'signed_on'            => 'נחתם בתאריך',
            'cancelled'            => 'מבוטל',
            'paid'                 => 'שולם',
            'cancel_reason'        => 'סיבת ביטול',
            'minimum_charge'       => 'חיוב מינימום',
            'appendix_drawing'     => 'נספח — שרטוט',
            'appendix_drawing_note' => 'השרטוט שממנו נמדדו הכמויות בהצעה זו.',
            'no_items'             => 'אין פריטים',
            'general'              => 'כללי',
            'email_greeting'       => 'שלום',
            'email_intro_quote'    => 'מצורפת הצעת המחיר שלך. ניתן גם לעיין בה ולחתום עליה אונליין:',
            'email_intro_invoice'  => 'מצורפת החשבונית שלך. ניתן גם לצפות בה אונליין:',
            'email_button_quote'   => 'עיון וחתימה',
            'email_button_invoice' => 'צפייה בחשבונית',
            'email_total'          => 'סה״כ',
            'email_thanks'         => 'תודה,',
        ];
        return $locale === 'he' ? $he : $en;
    }
}
