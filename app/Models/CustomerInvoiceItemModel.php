<?php

namespace App\Models;

use CodeIgniter\Model;

class CustomerInvoiceItemModel extends Model
{
    protected $table      = 'customer_invoice_items';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'invoice_id',
        'name',
        'description',
        'qty',
        'unit',
        'unit_price',
        'discount_pct',
        'line_total',
        'sort_order',
        'created_at',
        'updated_at',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public function forInvoice(int $invoiceId): array
    {
        return $this->where('invoice_id', $invoiceId)->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll();
    }
}
