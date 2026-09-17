<?php

namespace App\Services;

use App\Libraries\QuoteCalculator;
use App\Models\CustomerInvoiceItemModel;
use App\Models\CustomerInvoiceModel;
use App\Models\QuoteItemModel;
use App\Models\UsersModel;
use Ramsey\Uuid\Uuid;

/**
 * Customer invoices (simpleai.pdf, screen 3.5) — a simple standard invoicing
 * flow: draft → issued (numbered) → sent → paid, or cancelled.
 *
 * Once issued, the printed content is locked; corrections are made by
 * cancelling and issuing a new invoice, as in any standard invoicing system.
 */
class CustomerInvoiceService
{
    public const STATUSES = ['draft', 'issued', 'sent', 'paid', 'cancelled'];

    private const HEADER_FIELDS = [
        'title', 'client_name', 'client_address', 'client_zip', 'client_phone', 'client_email', 'claim_number',
        'invoice_date', 'due_date', 'currency', 'tax_label', 'tax_rate', 'notes', 'internal_notes', 'locale',
    ];
    /** Fields that may still change after the invoice was issued. */
    private const LOCKED_EDITABLE = ['internal_notes', 'due_date'];

    protected CustomerInvoiceModel $invoices;
    protected CustomerInvoiceItemModel $items;

    public function __construct()
    {
        $this->invoices = new CustomerInvoiceModel();
        $this->items    = new CustomerInvoiceItemModel();
    }

    public function create(array $data, object $user): array
    {
        $userId  = (int) $user->user_id;
        $userRow = (new UsersModel())->find($userId) ?? [];
        $orgId   = !empty($userRow['organization_id']) ? (int) $userRow['organization_id'] : null;
        $list    = (new QuotePricingService())->activeList($orgId);

        $uuid = isset($data['uuid']) && Uuid::isValid((string) $data['uuid']) ? (string) $data['uuid'] : Uuid::uuid4()->toString();
        $existing = $this->invoices->withDeleted()->where('uuid', $uuid)->first();
        if ($existing) {
            if ((int) $existing['user_id'] === $userId && $existing['deleted_at'] === null) {
                return $existing;
            }
            $uuid = Uuid::uuid4()->toString();
        }

        $row = array_merge([
            'currency'  => $list['currency'] ?? 'USD',
            'tax_label' => $list['tax_label'] ?? null,
            'tax_rate'  => $list['tax_rate'] ?? 0,
            'locale'    => 'en',
        ], $this->pickHeader($data, self::HEADER_FIELDS), [
            'uuid'            => $uuid,
            'user_id'         => $userId,
            'organization_id' => $orgId,
            'status'          => 'draft',
        ]);
        $row['invoice_date'] = $row['invoice_date'] ?? date('Y-m-d');
        $row['due_date']     = $row['due_date'] ?? date('Y-m-d', strtotime('+30 days'));

        $id = $this->invoices->insert($row, true);
        $this->replaceItems($id, is_array($data['items'] ?? null) ? $data['items'] : []);
        return $this->recalc($this->invoices->find($id));
    }

    /**
     * "Duplicate to a matching standard invoice" — every included quote line
     * becomes an invoice line with the same total.
     */
    public function fromQuote(array $quote, object $user): array
    {
        $recipient = trim(($quote['recipient_first_name'] ?? '') . ' ' . ($quote['recipient_last_name'] ?? ''));
        $lines     = [];
        foreach ((new QuoteItemModel())->forQuote((int) $quote['id']) as $row) {
            if ((int) $row['include_in_quote'] !== 1) {
                continue;
            }
            $description = trim(implode("\n", array_filter([(string) $row['description'], (string) $row['client_note']])));
            if ((int) $row['min_applied'] === 1) {
                // A minimum charge is one fixed-price line on the invoice.
                $lines[] = [
                    'name'         => $row['name'],
                    'description'  => trim($description . "\n" . (($quote['locale'] ?? 'en') === 'he' ? 'חיוב מינימום' : 'Minimum charge')),
                    'qty'          => 1,
                    'unit'         => 'EA',
                    'unit_price'   => (float) $row['line_total'],
                    'discount_pct' => 0,
                ];
                continue;
            }
            $lines[] = [
                'name'         => $row['name'],
                'description'  => $description,
                'qty'          => (float) $row['qty_final'],
                'unit'         => $row['unit'],
                'unit_price'   => (float) $row['unit_price'],
                'discount_pct' => (float) $row['discount_pct'],
            ];
        }

        $invoice = $this->create([
            'title'          => $quote['title'],
            'client_name'    => $recipient !== '' ? $recipient : $quote['client_name'],
            'client_address' => $quote['recipient_address'] ?: $quote['address'],
            'client_zip'     => $quote['recipient_zip'],
            'client_phone'   => $quote['recipient_phone'] ?: $quote['phone'],
            'client_email'   => $quote['recipient_email'],
            'claim_number'   => $quote['claim_number'],
            'currency'       => $quote['currency'],
            'tax_label'      => $quote['tax_label'],
            'tax_rate'       => $quote['tax_rate'],
            'locale'         => $quote['locale'],
            'items'          => $lines,
        ], $user);

        $this->invoices->update((int) $invoice['id'], ['quote_id' => (int) $quote['id']]);
        return $this->invoices->find((int) $invoice['id']);
    }

    /**
     * @return array{ok: bool, error?: string, invoice?: array}
     */
    public function update(array $invoice, array $data): array
    {
        $status = $invoice['status'];
        if ($status === 'cancelled') {
            $allowed = ['internal_notes'];
        } elseif ($status === 'draft') {
            $allowed = self::HEADER_FIELDS;
        } else {
            $allowed = self::LOCKED_EDITABLE;
        }

        $editable      = $status === 'draft' ? array_merge($allowed, ['items']) : $allowed;
        $touchesLocked = array_diff(array_intersect(array_keys($data), array_merge(self::HEADER_FIELDS, ['items'])), $editable);
        if ($touchesLocked !== []) {
            return ['ok' => false, 'error' => 'invoice_locked'];
        }

        $update = $this->pickHeader($data, $allowed);
        if ($update) {
            $this->invoices->update((int) $invoice['id'], $update);
        }
        if ($status === 'draft' && isset($data['items']) && is_array($data['items'])) {
            $this->replaceItems((int) $invoice['id'], $data['items']);
        }
        return ['ok' => true, 'invoice' => $this->recalc($this->invoices->find((int) $invoice['id']))];
    }

    /** Issue a draft: it gets its sequential number and its content locks. */
    public function issue(array $invoice): array
    {
        if ($invoice['status'] !== 'draft') {
            return $invoice;
        }
        $number = (new QuoteService())->nextNumber(
            'customer_invoices',
            'invoice_number',
            $invoice['organization_id'] !== null ? (int) $invoice['organization_id'] : null,
            (int) $invoice['user_id']
        );
        $this->invoices->update((int) $invoice['id'], [
            'status'         => 'issued',
            'invoice_number' => $number,
            'issued_at'      => date('Y-m-d H:i:s'),
        ]);
        return $this->invoices->find((int) $invoice['id']);
    }

    public function replaceItems(int $invoiceId, array $lines): void
    {
        $this->items->where('invoice_id', $invoiceId)->delete();
        foreach (array_slice(array_values(array_filter($lines, 'is_array')), 0, 500) as $i => $line) {
            $name = mb_substr(trim(strip_tags((string) ($line['name'] ?? ''))), 0, 255);
            if ($name === '') {
                continue;
            }
            $unit = strtoupper((string) ($line['unit'] ?? 'EA'));
            $qty      = max(0.0, round((float) ($line['qty'] ?? 1), 4));
            $price    = round(max(0.0, (float) ($line['unit_price'] ?? 0)), 2);
            $discount = max(0.0, min(100.0, (float) ($line['discount_pct'] ?? 0)));
            $this->items->insert([
                'invoice_id'   => $invoiceId,
                'name'         => $name,
                'description'  => mb_substr(trim(strip_tags((string) ($line['description'] ?? ''))), 0, 5000) ?: null,
                'qty'          => $qty,
                'unit'         => isset(QuoteCalculator::UNITS[$unit]) ? $unit : 'EA',
                'unit_price'   => $price,
                'discount_pct' => $discount,
                'line_total'   => round($qty * $price * (1 - $discount / 100), 2),
                'sort_order'   => $i,
            ]);
        }
    }

    public function recalc(array $invoice): array
    {
        $subtotal = 0.0;
        foreach ($this->items->forInvoice((int) $invoice['id']) as $line) {
            $subtotal += (float) $line['line_total'];
        }
        $subtotal = round($subtotal, 2);
        $tax      = round($subtotal * (float) $invoice['tax_rate'] / 100, 2);
        $this->invoices->update((int) $invoice['id'], [
            'subtotal'   => $subtotal,
            'tax_amount' => $tax,
            'total'      => round($subtotal + $tax, 2),
        ]);
        return $this->invoices->find((int) $invoice['id']);
    }

    public function present(array $invoice, bool $withItems = true): array
    {
        $out = $invoice;
        foreach (['id', 'user_id', 'quote_id', 'invoice_number'] as $k) {
            $out[$k] = $invoice[$k] !== null ? (int) $invoice[$k] : null;
        }
        $out['organization_id'] = $invoice['organization_id'] !== null ? (int) $invoice['organization_id'] : null;
        foreach (['tax_rate', 'subtotal', 'tax_amount', 'total'] as $k) {
            $out[$k] = (float) $invoice[$k];
        }
        $out['number_display'] = $invoice['invoice_number'] ? 'INV-' . $invoice['invoice_number'] : null;
        $out['is_locked']      = $invoice['status'] !== 'draft';
        if ($withItems) {
            $out['items'] = array_map(static function (array $line) {
                return [
                    'id'           => (int) $line['id'],
                    'name'         => $line['name'],
                    'description'  => $line['description'],
                    'qty'          => (float) $line['qty'],
                    'unit'         => $line['unit'],
                    'unit_price'   => (float) $line['unit_price'],
                    'discount_pct' => (float) $line['discount_pct'],
                    'line_total'   => (float) $line['line_total'],
                ];
            }, $this->items->forInvoice((int) $invoice['id']));
        }
        return $out;
    }

    private function pickHeader(array $data, array $allowed): array
    {
        $out = [];
        foreach ($allowed as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $value = $data[$field];
            switch ($field) {
                case 'invoice_date':
                case 'due_date':
                    $ts          = is_string($value) && trim($value) !== '' ? strtotime($value) : false;
                    $out[$field] = $ts === false ? null : date('Y-m-d', $ts);
                    break;
                case 'tax_rate':
                    $out[$field] = max(0.0, min(100.0, (float) $value));
                    break;
                case 'currency':
                    $cur = strtoupper(substr((string) $value, 0, 3));
                    if (preg_match('/^[A-Z]{3}$/', $cur)) {
                        $out[$field] = $cur;
                    }
                    break;
                case 'locale':
                    if (in_array($value, ['en', 'he'], true)) {
                        $out[$field] = $value;
                    }
                    break;
                default:
                    $max         = in_array($field, ['notes', 'internal_notes'], true) ? 10000 : 1000;
                    $clean       = is_scalar($value) ? mb_substr(trim(strip_tags((string) $value)), 0, $max) : '';
                    $out[$field] = $clean === '' ? null : $clean;
            }
        }
        return $out;
    }
}
