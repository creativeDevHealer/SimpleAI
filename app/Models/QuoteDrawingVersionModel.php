<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Immutable drawing snapshots, taken each time quantities are calculated or an
 * AI take-off replaces the drawing.
 */
class QuoteDrawingVersionModel extends Model
{
    protected $table      = 'quote_drawing_versions';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'quote_id',
        'version',
        'revision',
        'source',
        'data',
        'created_by',
        'created_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    public function nextVersion(int $quoteId): int
    {
        $row = $this->selectMax('version', 'max_version')->where('quote_id', $quoteId)->first();
        return (int) ($row['max_version'] ?? 0) + 1;
    }
}
