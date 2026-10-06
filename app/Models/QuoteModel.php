<?php

namespace App\Models;

use CodeIgniter\Model;

class QuoteModel extends Model
{
    protected $table      = 'quotes';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'folder_uuid',
        'user_id',
        'organization_id',
        'quote_number',
        'quote_type',
        'status',
        'revision',
        'locale',
        'title',
        'file_name',
        'client_name',
        'phone',
        'address',
        'visit_date',
        'purpose',
        'structure_description',
        'structure_image',
        'notes',
        'recipient_first_name',
        'recipient_last_name',
        'recipient_address',
        'recipient_zip',
        'recipient_phone',
        'recipient_email',
        'claim_number',
        'received_date',
        'price_list_id',
        'currency',
        'tax_label',
        'tax_rate',
        'unit_system',
        'subtotal',
        'tax_amount',
        'total',
        'quote_date',
        'valid_until',
        'terms',
        'drawing_revision',
        'items_drawing_revision',
        'items_generated_at',
        'share_token',
        'sent_at',
        'client_signature',
        'client_signed_name',
        'signed_at',
        'signed_ip',
        'finalized_at',
        'finalized_by',
        'finalized_with_missing_prices',
        // Manual approval of a drawing that still has errors (walls that do not meet…).
        'errors_overridden_at',
        'errors_overridden_by',
        'errors_override_reason',
        'errors_override_meta',
        'last_pdf_path',
        'source_quote_id',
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
