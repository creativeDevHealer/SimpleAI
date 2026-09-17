<?php

namespace App\Models;

use CodeIgniter\Model;

class PaymentInvoiceModel extends Model
{
    protected $table = 'payment_invoice';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;
    protected $returnType = 'array';
    protected $useSoftDeletes = false;
    protected $protectFields = true;

    protected $allowedFields = [
        'user_id',
        'organization_id',
        'amount',
        'currency',
        'status',
        'transaction_id',
        'invoice_number',
        'invoice_url',
        'invoice_data',
        'plan_id',
        'description',
        'payment_method',
        'cardcom_response',
        'created_at',
        'updated_at'
    ];

    // Dates
    protected $useTimestamps = true;
    protected $dateFormat = 'datetime';
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';
    protected $deletedField = 'deleted_at';

    // Validation
    protected $validationRules = [
        'user_id' => 'required|integer',
        'amount' => 'required|decimal',
        'currency' => 'required|string|max_length[10]',
        'status' => 'required|in_list[completed,failed,pending,refunded]',
    ];

    protected $validationMessages = [
        'user_id' => [
            'required' => 'User ID is required',
            'integer' => 'User ID must be an integer'
        ],
        'amount' => [
            'required' => 'Amount is required',
            'decimal' => 'Amount must be a valid decimal number'
        ],
    ];

    protected $skipValidation = false;
    protected $cleanValidationRules = true;

    // Callbacks
    protected $allowCallbacks = true;
    protected $beforeInsert = [];
    protected $afterInsert = [];
    protected $beforeUpdate = [];
    protected $afterUpdate = [];
    protected $beforeFind = [];
    protected $afterFind = [];
    protected $beforeDelete = [];
    protected $afterDelete = [];

    /**
     * Get invoices for a user
     */
    public function getUserInvoices($userId, $limit = 50)
    {
        return $this->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->limit($limit)
            ->findAll();
    }

    /**
     * Get invoices for an organization
     */
    public function getOrganizationInvoices($organizationId, $limit = 50)
    {
        return $this->where('organization_id', $organizationId)
            ->orderBy('created_at', 'DESC')
            ->limit($limit)
            ->findAll();
    }

    /**
     * Get invoice by transaction ID
     */
    public function getByTransactionId($transactionId)
    {
        return $this->where('transaction_id', $transactionId)->first();
    }

    /**
     * Create invoice from CardCom response
     */
    public function createFromCardComResponse($userId, $organizationId, $planId, $amount, $cardcomResponse)
    {
        $data = [
            'user_id' => $userId,
            'organization_id' => $organizationId,
            'plan_id' => $planId,
            'amount' => $amount,
            'currency' => 'ILS',
            'status' => 'pending',
            'cardcom_response' => json_encode($cardcomResponse),
        ];

        // Extract data from CardCom response
        if (isset($cardcomResponse['InternalDealNumber'])) {
            $data['transaction_id'] = $cardcomResponse['InternalDealNumber'];
        }

        if (
            isset($cardcomResponse['ExtShvaParams']['InvoiceResponseCode']) &&
            $cardcomResponse['ExtShvaParams']['InvoiceResponseCode'] == '0'
        ) {
            $data['status'] = 'completed';

            // Extract invoice details
            if (isset($cardcomResponse['InvoiceResponse']['InvoiceNumber'])) {
                $data['invoice_number'] = $cardcomResponse['InvoiceResponse']['InvoiceNumber'];
            }

            if (isset($cardcomResponse['InvoiceResponse']['InvoiceUrl'])) {
                $data['invoice_url'] = $cardcomResponse['InvoiceResponse']['InvoiceUrl'];
            }

            // Store full invoice data
            if (isset($cardcomResponse['InvoiceResponse'])) {
                $data['invoice_data'] = json_encode($cardcomResponse['InvoiceResponse']);
            }
        } elseif (isset($cardcomResponse['ResponseCode']) && $cardcomResponse['ResponseCode'] != '0') {
            $data['status'] = 'failed';
        }

        $data['description'] = 'Subscription payment - Plan ID: ' . $planId;

        return $this->insert($data);
    }

    /**
     * Update invoice status
     */
    public function updateStatus($id, $status, $additionalData = [])
    {
        $data = ['status' => $status];

        if (!empty($additionalData)) {
            $data = array_merge($data, $additionalData);
        }

        return $this->update($id, $data);
    }
}
