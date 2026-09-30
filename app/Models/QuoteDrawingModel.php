<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * The live drawing of a quote (screen 3.1). One row per quote; `revision`
 * increments on every save so the quantities screen can tell it is out of date.
 */
class QuoteDrawingModel extends Model
{
    protected $table      = 'quote_drawings';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'quote_id',
        'data',
        'revision',
        // PNG of the drawing, rasterised by the editor, kept in the private
        // store behind App\Services\QuoteDrawingSnapshotService.
        'snapshot_name',
        'updated_by',
        'created_at',
        'updated_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public function forQuote(int $quoteId): ?array
    {
        return $this->where('quote_id', $quoteId)->first();
    }
}
