<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Photos, video frames and plan pages collected for an AI take-off.
 */
class QuoteAttachmentModel extends Model
{
    protected $table      = 'quote_attachments';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'quote_id',
        'kind',
        'path',
        'meta',
        'sort_order',
        'created_at',
        'updated_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public function forQuote(int $quoteId, ?array $kinds = null): array
    {
        $q = $this->where('quote_id', $quoteId);
        if ($kinds) {
            $q->whereIn('kind', $kinds);
        }
        return $q->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll();
    }
}
