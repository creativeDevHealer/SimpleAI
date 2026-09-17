<?php

namespace App\Models;

use CodeIgniter\Model;

class PaymentModel extends Model
{
    protected $table = 'payments';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;
    protected $returnType = 'array';
    protected $useSoftDeletes = false;
    protected $protectFields = true;
    protected $allowedFields = [
        'user_id',
        'low_profile_code',
        'amount',
        'product_name',
        'invoice_name',
        'plan_id',
        'status',
        'transaction_id',
        'response_code',
        'response_message',
        'webhook_data',
        'payment_method',
        'coupon_id',
        'original_amount',
        'created_at',
        'updated_at'
    ];

    // Dates
    protected $useTimestamps = false;
    protected $dateFormat = 'datetime';
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';

    // Validation
    protected $validationRules = [
        'user_id' => 'required|integer',
        'low_profile_code' => 'required|string|max_length[100]',
        'amount' => 'required|decimal',
        'product_name' => 'required|string|max_length[255]',
        'status' => 'required|in_list[pending,completed,failed,refunded]'
    ];

    protected $validationMessages = [];
    protected $skipValidation = false;

    /**
     * Get payments by user ID
     */
    public function getByUser($userId)
    {
        return $this->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->findAll();
    }

    /**
     * Get payment by LowProfile code
     */
    public function getByLowProfileCode($code)
    {
        return $this->where('low_profile_code', $code)->first();
    }

    /**
     * Get successful payments by user
     */
    public function getSuccessfulPayments($userId)
    {
        return $this->where('user_id', $userId)
            ->where('status', 'completed')
            ->orderBy('created_at', 'DESC')
            ->findAll();
    }
}
