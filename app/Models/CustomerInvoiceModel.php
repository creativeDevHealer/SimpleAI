<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Invoices a contractor issues to their own client (screen 3.5).
 * Not to be confused with PaymentInvoiceModel (SimpleAI subscription receipts).
 */
class CustomerInvoiceModel extends Model
{
    protected $table      = 'customer_invoices';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'user_id',
        'organization_id',
        'quote_id',
        'invoice_number',
        'status',
        'locale',
        'title',
        'client_name',
        'client_address',
        'client_zip',
        'client_phone',
        'client_email',
        'claim_number',
        'invoice_date',
        'due_date',
        'currency',
        'tax_label',
        'tax_rate',
        'subtotal',
        'tax_amount',
        'total',
        'notes',
        'internal_notes',
        'issued_at',
        'sent_at',
        'paid_at',
        'cancelled_at',
        'cancel_reason',
        'share_token',
        'last_pdf_path',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField   = 'deleted_at';

    public function findByUuid(string $uuid): ?array
    {
        return $this->where('uuid', $uuid)->first();
    }

    public function findByShareToken(string $token): ?array
    {
        if (strlen($token) < 20) {
            return null;
        }
        return $this->where('share_token', $token)->first();
    }
}
