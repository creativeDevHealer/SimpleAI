<?php

namespace App\Services;

use App\Models\PaymentTokenModel;
use App\Models\PaymentModel;
use App\Models\PaymentInvoiceModel;
use App\Models\UsersModel;

class CardcomService
{
    protected $cardComUrl = 'https://secure.cardcom.solutions';
    protected $charge_token_endpoint = 'https://secure.cardcom.solutions/api/v11/Transactions/Transaction';

    protected $terminalNumber;
    protected $apiName;

    // Invoice API credentials (separate from payment API)
    protected $invoiceApiName;
    protected $invoiceApiPassword;

    protected $tokenModel;
    protected $paymentModel;
    protected $invoiceModel;
    protected $userModel;

    public function __construct()
    {
        $this->tokenModel = new PaymentTokenModel();
        $this->paymentModel = new PaymentModel();
        $this->invoiceModel = new PaymentInvoiceModel();
        $this->userModel = new UsersModel();

        // Load terminal credentials from environment
        $this->terminalNumber = getenv('CARDCOM_TERMINAL_NUMBER') ?: '1000';
        $this->apiName        = getenv('CARDCOM_API_NAME')        ?: 'CardTest1994';

        // Load invoice API credentials from environment
        $this->invoiceApiName     = getenv('CARDCOM_INVOICE_API_NAME')     ?: 'CardTest1994';
        $this->invoiceApiPassword = getenv('CARDCOM_INVOICE_API_PASSWORD') ?: 'Terminaltest2026';
    }

    /**
     * Initialize CardCom LowProfile deal
     * 
     * @param int $userId User ID
     * @param float $amount Amount to charge
     * @param string $productName Product name
     * @param string $description Description
     * @param int|null $planId Plan ID
     * @param string|null $invoiceName Custom name for invoice (optional)
     * @return array ['status' => true/false, 'message' => '...', 'data' => [...]]
     */
    public function initLowProfile(int $userId, float $amount, string $productName, string $description, ?int $planId = null, ?string $invoiceName = null): array
    {
        try {
            // Get user
            $user = $this->userModel->find($userId);
            if (!$user) {
                return [
                    'status' => false,
                    'message' => 'User not found'
                ];
            }

            // Determine invoice name for the document
            $userFullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: null;
            $documentName = $invoiceName ?? $userFullName ?? $user['email'];

            // Create LowProfile request WITH inline Document (TaxInvoiceAndReceipt).
            // Creating the document inline is the only reliable way to get a
            // TaxInvoiceAndReceipt (חשבונית מס קבלה): CardCom validates the product
            // total against the actual charged amount, so no VAT arithmetic is needed.
            // The standalone Documents/CreateDocument API rejects TaxInvoiceAndReceipt
            // when UnitCost is VAT-inclusive (error 6311) because it tries to add 17%
            // on top before comparing to the payment total.
            $lpRequest = [
                'TerminalNumber' => $this->terminalNumber,
                'ApiName' => $this->apiName,
                'Operation' => '2',
                'Amount' => $amount,
                'WebHookUrl' => base_url() . 'payment/cardcom/webhook',
                'ProductName' => $productName,
                'Language' => 'he',
                'ISOCoinId' => 1, // ILS
                'FailedRedirectUrl' => base_url() . 'subscription?payment=failed',
                'SuccessRedirectUrl' => base_url() . 'subscription?payment=success',
                'Document' => [
                    'DocumentTypeToCreate' => 'TaxInvoiceAndReceipt',
                    'Name' => $documentName,
                    'TaxId' => $user['id_number'] ?? '',
                    'Email' => $user['email'] ?? '',
                    'IsSendByEmail' => true,
                    'Language' => 'he',
                    'Products' => [
                        [
                            'Description' => !empty($description) ? $description : $productName,
                            'Quantity' => 1,
                            // UnitCost inline = full charged amount. CardCom validates
                            // against the transaction total, so no division by 1.17 needed.
                            'UnitCost' => $amount,
                        ]
                    ],
                    'IsAllowEditDocument' => false,
                    'IsShowOnlyDocument' => false,
                ],
            ];

            // Call CardCom API
            $response = $this->callCardComAPI('/api/v11/LowProfile/create', $lpRequest);

            if (!$response || !isset($response['LowProfileId'])) {
                $errorMsg = $response['ResponseMessage'] ?? $response['ResponseCode'] ?? 'Unknown error';
                log_message('error', 'CardCom initLowProfile failed: ' . json_encode($response));
                return [
                    'status' => false,
                    'message' => 'CardCom error: ' . $errorMsg,
                    'data' => $response
                ];
            }

            // Store LP code in database for tracking
            $this->paymentModel->insert([
                'user_id' => $userId,
                'low_profile_code' => $response['LowProfileId'],
                'amount' => $amount,
                'product_name' => $productName,
                'invoice_name' => $invoiceName,
                'plan_id' => $planId,
                'status' => 'pending',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);

            return [
                'status' => true,
                'message' => 'Payment initialized successfully',
                'data' => $response
            ];
        } catch (\Exception $e) {
            log_message('error', 'CardCom initLowProfile error: ' . $e->getMessage());
            return [
                'status' => false,
                'message' => 'Internal server error: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Charge a saved token (recurring payment)
     * 
     * @param int $organizationId Organization ID to charge
     * @param float $amount Amount to charge
     * @param int|null $planId Subscription plan ID
     * @param string $description Payment description
     * @return array ['status' => true/false, 'message' => '...', 'data' => [...]]
     */
    public function chargeToken(int $organizationId, float $amount, ?int $planId = null, string $description = ''): array
    {
        try {
            // Resolve user for organization (for payment + invoice records)
            $user = $this->userModel->where('organization_id', $organizationId)->orderBy('id', 'ASC')->first();
            $userId = $user['id'] ?? null;

            if (!$userId) {
                log_message('warning', 'CardCom charge token: no user found for organization ' . $organizationId);
            }

            // Get default active token for organization
            $token = $this->tokenModel->getDefaultToken($organizationId, 'cardcom');

            if (!$token) {
                return [
                    'status' => false,
                    'message' => 'No payment token found for organization'
                ];
            }

            // Resolve invoice name: org invoice_name > card owner name > user full name > email
            $orgModel = model('OrganizationModel');
            $organization = $orgModel->find($organizationId);
            $userFullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: null;
            $invoiceDocName = $organization['invoice_name'] ?? $token['card_owner_name'] ?? $userFullName ?? ($user['email'] ?? 'לקוח');

            // Prepare JSON API request
            $postData = [
                'TerminalNumber' => $this->terminalNumber,
                'ApiName' => $this->apiName,
                'Amount' => $amount,
                'Token' => $token['token'],
                'CardExpirationMMYY' => sprintf('%02d%02d', $token['card_month'] ?? 12, substr($token['card_year'] ?? date('y'), -2)),
                'ExternalUniqTranId' => 'SUB_' . time() . '_' . $organizationId,
                'ExternalUniqUniqTranIdResponse' => false,
                'NumOfPayments' => 1,
                'CardOwnerInformation' => [
                    'FullName' => $token['card_owner_name'] ?? $userFullName ?? 'לקוח',
                    'CardOwnerEmail' => $user['email'] ?? '',
                ],
                'ISOCoinId' => 1, // ILS
                'Document' => [
                    'DocumentTypeToCreate' => 'TaxInvoiceAndReceipt',
                    'Name' => $invoiceDocName,
                    'TaxId' => $user['id_number'] ?? '',
                    'Email' => $user['email'] ?? '',
                    'IsSendByEmail' => true,
                    'Language' => 'he',
                    'Products' => [
                        [
                            'Description' => !empty($description) ? $description : 'תשלום מנוי חודשי',
                            'Quantity' => 1,
                            'UnitCost' => $amount,
                        ]
                    ],
                    'IsAllowEditDocument' => false,
                    'IsShowOnlyDocument' => false,
                ]
            ];

            log_message('info', 'CardCom charge token JSON request: ' . json_encode($postData));

            // Execute JSON API call
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $this->charge_token_endpoint);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
            ]);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);

            $response = curl_exec($ch);
            $curlError = curl_error($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($curlError) {
                log_message('error', 'CardCom charge token CURL error: ' . $curlError);
                return [
                    'status' => false,
                    'message' => 'CURL error: ' . $curlError
                ];
            }

            log_message('info', 'CardCom charge token response: ' . $response);

            // Parse JSON response
            $result = json_decode($response, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                log_message('error', 'CardCom JSON decode error: ' . json_last_error_msg());
                return [
                    'status' => false,
                    'message' => 'Invalid JSON response'
                ];
            }

            // Check response code
            $responseCode = $result['ResponseCode'] ?? null;
            $isSuccess = $responseCode === 0 || $responseCode === '0';

            if (!$isSuccess) {
                $errorMessage = $result['Description'] ?? 'Unknown CardCom error';
                log_message('error', 'CardCom charge failed: ' . $errorMessage);

                // Save failed payment
                $this->paymentModel->insert([
                    'user_id' => $userId,
                    'low_profile_code' => null,
                    'amount' => $amount,
                    'product_name' => $description,
                    'plan_id' => $planId,
                    'status' => 'failed',
                    'transaction_id' => $result['TranzactionId'] ?? null,
                    'response_code' => $responseCode,
                    'response_message' => $errorMessage,
                    'webhook_data' => json_encode($result),
                    'payment_method' => 'cardcom_token',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);

                return [
                    'status' => false,
                    'message' => $errorMessage,
                    'data' => $result
                ];
            }

            // Save successful payment record
            $this->paymentModel->insert([
                'user_id' => $userId,
                'low_profile_code' => $result['TranzactionId'] ?? null,
                'amount' => $amount,
                'product_name' => $description,
                'plan_id' => $planId,
                'status' => 'completed',
                'transaction_id' => $result['TranzactionId'] ?? null,
                'response_code' => $responseCode,
                'response_message' => $result['Description'] ?? null,
                'webhook_data' => json_encode($result),
                'payment_method' => 'cardcom_token',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);

            // Save invoice — for the token charge API, CardCom returns document fields
            // at the root level (DocumentNumber, DocumentType, DocumentUrl) rather than
            // inside a nested DocumentInfo object (which is the webhook format).
            // saveInvoice() already handles both formats via the $cardcomResponse['DocumentInfo'] ?? $cardcomResponse fallback.
            if ($userId && $planId) {
                $hasDocument = !empty($result['DocumentInfo']['DocumentNumber']) || !empty($result['DocumentNumber']);

                if ($hasDocument) {
                    log_message('info', 'CardCom charge token: saving invoice. DocumentNumber: ' . ($result['DocumentInfo']['DocumentNumber'] ?? $result['DocumentNumber']));
                    $this->saveInvoice($userId, $planId, $amount, $result);
                } else {
                    log_message('warning', 'CardCom charge token: no DocumentNumber in response. Invoice not saved for org: ' . $organizationId);
                }
            } else {
                log_message('warning', 'CardCom charge token: cannot save invoice (missing user or plan). Org: ' . $organizationId);
            }

            log_message('info', 'CardCom charge successful for organization ' . $organizationId);

            return [
                'status' => true,
                'message' => 'Payment successful',
                'data' => $result
            ];
        } catch (\Exception $e) {
            log_message('error', 'CardCom chargeToken exception: ' . $e->getMessage());
            return [
                'status' => false,
                'message' => 'Internal error: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Save invoice from CardCom response to payment_invoice table
     */
    public function saveInvoice(int $userId, int $planId, float $amount, array $cardcomResponse): bool
    {
        try {
            $user = $this->userModel->find($userId);

            if (!$user) {
                log_message('error', "Cannot save invoice: user $userId not found");
                return false;
            }

            $organizationId = $user['organization_id'] ?? null;

            $invoiceData = [
                'user_id' => $userId,
                'organization_id' => $organizationId,
                'plan_id' => $planId,
                'amount' => $amount,
                'currency' => 'ILS',
                'status' => 'completed',
                'payment_method' => 'credit_card',
                'cardcom_response' => json_encode($cardcomResponse),
            ];

            // Extract transaction ID
            if (isset($cardcomResponse['TranzactionId'])) {
                $invoiceData['transaction_id'] = (string)$cardcomResponse['TranzactionId'];
            }

            // Extract invoice details - support both direct (chargeToken) and DocumentInfo (webhook) formats
            $documentData = $cardcomResponse['DocumentInfo'] ?? $cardcomResponse;
            $transactionData = $cardcomResponse['TranzactionInfo'] ?? $cardcomResponse;

            // Support both snake_case (invoice_number) and PascalCase (DocumentNumber) formats
            if (isset($cardcomResponse['invoice_number']) || isset($documentData['DocumentNumber'])) {
                $invoiceData['invoice_number'] = (string)($cardcomResponse['invoice_number'] ?? $documentData['DocumentNumber']);
            }

            if (isset($cardcomResponse['invoice_url']) || isset($documentData['DocumentUrl'])) {
                $invoiceData['invoice_url'] = $cardcomResponse['invoice_url'] ?? $documentData['DocumentUrl'];
            }

            if (isset($cardcomResponse['document_type']) || isset($documentData['DocumentType'])) {
                $invoiceData['document_type'] = $cardcomResponse['document_type'] ?? $documentData['DocumentType'];
            }

            // Store all document-related data for reference
            $invoiceData['invoice_data'] = json_encode([
                'DocumentNumber' => $cardcomResponse['invoice_number'] ?? $documentData['DocumentNumber'] ?? null,
                'DocumentUrl' => $cardcomResponse['invoice_url'] ?? $documentData['DocumentUrl'] ?? null,
                'DocumentType' => $cardcomResponse['document_type'] ?? $documentData['DocumentType'] ?? null,
                'CouponNumber' => $transactionData['CouponNumber'] ?? null,
                'ApprovalNumber' => $transactionData['ApprovalNumber'] ?? null,
                'CardOwnerName' => $transactionData['CardOwnerName'] ?? $cardcomResponse['UIValues']['CardOwnerName'] ?? null,
                'CardOwnerEmail' => $transactionData['CardOwnerEmail'] ?? $cardcomResponse['UIValues']['CardOwnerEmail'] ?? null,
                'Last4CardDigits' => $transactionData['Last4CardDigitsString'] ?? null,
                'Brand' => $transactionData['Brand'] ?? null,
            ]);

            $planModel = model('SubscriptionPlanModel');
            $plan = $planModel->find($planId);
            $planName = $plan['name'] ?? 'Subscription';
            $invoiceData['description'] = "תשלום עבור מנוי - $planName";

            $invoiceId = $this->invoiceModel->insert($invoiceData);

            if ($invoiceId) {
                log_message('info', "Invoice saved successfully for user $userId: invoice ID $invoiceId");
                return true;
            }

            log_message('error', "Failed to save invoice for user $userId");
            return false;
        } catch (\Exception $e) {
            log_message('error', "Error saving invoice: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Save CardCom token for recurring payments
     * 
     * @param int $userId User ID
     * @param array $webhookData CardCom webhook data
     * @return bool Success status
     */
    public function saveCardComToken(int $userId, array $webhookData): bool
    {
        try {
            $tokenInfo = $webhookData['TokenInfo'] ?? null;

            if (!$tokenInfo || !isset($tokenInfo['Token'])) {
                log_message('warning', "No token info in webhook data for user $userId");
                return false;
            }

            // Get user's organization
            $user = $this->userModel->find($userId);

            if (!$user || !$user['organization_id']) {
                log_message('error', "Cannot save token: user $userId has no organization");
                return false;
            }

            // Prepare token data
            $tokenData = [
                'organization_id' => $user['organization_id'],
                'provider' => 'cardcom',
                'token' => $tokenInfo['Token'],
                'token_expiry' => $tokenInfo['TokenExDate'] ?? null,
                'card_last4' => $webhookData['TranzactionInfo']['Last4CardDigitsString'] ?? null,
                'card_brand' => $webhookData['TranzactionInfo']['CardName'] ?? null,
                'card_owner_name' => $webhookData['UIValues']['CardOwnerName'] ?? null,
                'card_month' => $tokenInfo['CardMonth'] ?? null,
                'card_year' => $tokenInfo['CardYear'] ?? null,
                'is_default' => 1,
                'is_active' => 1,
                'provider_data' => json_encode([
                    'terminal_number' => $webhookData['TerminalNumber'] ?? null,
                    'low_profile_id' => $webhookData['LowProfileId'] ?? null,
                    'transaction_id' => $webhookData['TranzactionId'] ?? null,
                    'approval_number' => $tokenInfo['TokenApprovalNumber'] ?? null
                ])
            ];

            // Check if token already exists for this organization
            $existingToken = $this->tokenModel
                ->where('organization_id', $user['organization_id'])
                ->where('provider', 'cardcom')
                ->where('token', $tokenInfo['Token'])
                ->first();

            if ($existingToken) {
                // Update existing token
                $this->tokenModel->update($existingToken['id'], $tokenData);
                log_message('info', "CardCom token updated for organization {$user['organization_id']}");
            } else {
                // Set existing tokens as non-default
                $this->tokenModel
                    ->where('organization_id', $user['organization_id'])
                    ->where('provider', 'cardcom')
                    ->set(['is_default' => 0])
                    ->update();

                // Insert new token
                $this->tokenModel->insert($tokenData);
                log_message('info', "CardCom token saved for organization {$user['organization_id']}");
            }

            return true;
        } catch (\Exception $e) {
            log_message('error', "Error saving CardCom token: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Call CardCom API (generic method)
     * 
     * @param string $endpoint API endpoint
     * @param array $data Request data
     * @return array|null Response data
     */
    private function callCardComAPI(string $endpoint, array $data): ?array
    {
        $url = $this->cardComUrl . $endpoint;

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            log_message('error', "CardCom cURL error: $curlError");
            return ['ResponseCode' => 999, 'ResponseMessage' => "Connection error: $curlError"];
        }

        if ($httpCode !== 200) {
            log_message('error', "CardCom API error: HTTP $httpCode - $response");
            return ['ResponseCode' => $httpCode, 'ResponseMessage' => "HTTP error: $httpCode", 'RawResponse' => $response];
        }

        $decoded = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            log_message('error', "CardCom JSON decode error: " . json_last_error_msg() . " - Raw response: $response");
            return ['ResponseCode' => 998, 'ResponseMessage' => 'Invalid JSON response', 'RawResponse' => $response];
        }

        return $decoded;
    }

    /**
     * @deprecated No longer called — invoice documents are now created inline
     *             inside initLowProfile (LowProfile flow) and chargeToken (recurring flow).
     *             CardCom's standalone Documents/CreateDocument API rejects TaxInvoiceAndReceipt
     *             when UnitCost is VAT-inclusive (error 6311). Kept here for reference only.
     *
     * Create invoice document after successful payment via CardCom Documents API
     * https://secure.cardcom.solutions/api/v11/DOCS - Documents/CreateDocument
     *
     * @param int $userId User ID
     * @param int $transactionId CardCom Transaction ID
     * @param float $amount Amount
     * @param string $description Description for invoice
     * @param string|null $customName Custom name for invoice (optional - highest priority)
     * @param string|null $cardOwnerName Card owner name from payment (optional - second priority)
     * @return array ['status' => bool, 'invoice_number' => string, 'invoice_url' => string, 'message' => string]
     */
    public function createInvoiceDocument(int $userId, int $transactionId, float $amount, string $description, ?string $customName = null, ?string $cardOwnerName = null): array
    {
        try {
            $user = $this->userModel->find($userId);

            if (!$user) {
                log_message('error', "Cannot create invoice: user $userId not found");
                return ['status' => false, 'message' => 'User not found'];
            }

            // Determine invoice name with priority:
            // 1. Custom name (if user entered one)
            // 2. Card owner name (from payment form/webhook)
            // 3. User full name (first_name + last_name)
            // 4. User email (fallback)
            $userFullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: null;
            $invoiceName = $customName ?? $cardOwnerName ?? $userFullName ?? $user['email'];

            log_message('info', "Invoice name selection - Custom: {$customName}, CardOwner: {$cardOwnerName}, FullName: {$userFullName}, Final: {$invoiceName}");

            // Build Document API request.
            // Use 'TaxInvoiceAndReceipt' (חשבונית מס קבלה) — the correct document type
            // for a completed payment. CardCom treats UnitCost as the VAT-inclusive total
            // price, so we pass the full charged amount directly and CardCom computes the
            // net + VAT breakdown internally. This avoids the floating-point mismatch that
            // occurred when dividing by 1.17 to derive a net price.
            $documentRequest = [
                'ApiName' => $this->invoiceApiName,
                'ApiPassword' => $this->invoiceApiPassword,
                'Document' => [
                    'DocumentTypeToCreate' => 'TaxInvoiceAndReceipt',
                    'Name' => $invoiceName,
                    'TaxId' => $user['id_number'] ?? '',
                    'Email' => $user['email'] ?? '',
                    'IsSendByEmail' => true,
                    'Language' => 'he',
                    'Products' => [
                        [
                            'Description' => $description,
                            'Quantity'    => 1,
                            // Pass the full VAT-inclusive amount; CardCom computes net + VAT internally.
                            'UnitCost'    => $amount,
                        ]
                    ],
                ],
            ];

            log_message('info', 'CardCom creating invoice document for transaction: ' . $transactionId);

            // Call CardCom Documents API
            $response = $this->callCardComAPI('/api/v11/Documents/CreateDocument', $documentRequest);

            if (!$response || ($response['ResponseCode'] ?? 1) !== 0) {
                $errorMsg = $response['Description'] ?? $response['ResponseMessage'] ?? 'Unknown error';
                log_message('error', "CardCom invoice creation failed: $errorMsg");
                return [
                    'status' => false,
                    'message' => $errorMsg,
                    'data' => $response
                ];
            }

            log_message('info', 'CardCom invoice document created successfully: ' . json_encode($response));

            // CardCom returns invoice data in root level (not in DocumentInfo)
            return [
                'status' => true,
                'invoice_number' => $response['invoice_number'] ?? $response['DocumentNumber'] ?? null,
                'invoice_url' => $response['invoice_url'] ?? $response['DocumentUrl'] ?? null,
                'document_type' => $response['document_type'] ?? $response['DocumentType'] ?? null,
                'DocumentInfo' => null, // For compatibility with saveInvoice()
                'TranzactionInfo' => $response['TranzactionInfo'] ?? null,
                'UIValues' => $response['UIValues'] ?? null,
                'TokenInfo' => $response['TokenInfo'] ?? null,
                'message' => 'Invoice created successfully'
            ];
        } catch (\Exception $e) {
            log_message('error', 'CardCom createInvoiceDocument exception: ' . $e->getMessage());
            return [
                'status' => false,
                'message' => 'Internal error: ' . $e->getMessage()
            ];
        }
    }
}
