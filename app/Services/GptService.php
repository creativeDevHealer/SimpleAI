<?php

namespace App\Services;

use Config\Services;
use App\Models\SettingsModel;

class GptService
{
    // Model configurations based on OpenAI best practices (2026)
    // 
    // gpt-5.x models (e.g., gpt-5.4):
    //   - Full vision support: image analysis, OCR, document understanding
    //   - Supports base64 images and multi-modal input
    //   - Context window: 128k tokens
    //   - Supports detail levels: 'low', 'high', 'auto'
    //
    // Detail levels and token consumption:
    //   - 'low' (512px):  ~85 tokens per image   → fast, general understanding
    //   - 'high' (2048px): ~765 tokens per image → OCR, small text, detailed analysis
    //   - 'auto': OpenAI chooses based on image size (default)
    //
    // Best practices:
    //   - For documents/reports with text: use 'high' detail
    //   - For simple images/icons: use 'low' detail
    //   - temperature 0.1-0.3: deterministic extraction
    //   - max_completion_tokens: adjust based on expected output length
    //
    private const DEFAULT_MODEL = 'gpt-5.4';  // Primary model (text + vision)
    private const VISION_MODEL = 'gpt-5.4';   // Same model for vision tasks

    /**
     * Generate issue fields using OpenAI GPT
     *
     * @param string $problemDescription
     * @param string $aiPrompt
     * @param string $apiKey
     * @return array
     */
    /**
     * @param string $locale The app language the text is written for: the
     *                       generated defect lands in a report, so it has to be
     *                       in the same language as the rest of that report.
     */
    public function generateIssueFields(string $problemDescription, string $aiPrompt, string $apiKey, string $locale = 'en'): array
    {
        $client = Services::curlrequest();

        $inHebrew = $locale === 'he';
        $language = $inHebrew ? 'Hebrew' : 'English';

        $systemPrompt = trim($aiPrompt);
        if ($systemPrompt === '') {
            $systemPrompt = "You are an assistant that generates inspection issue text in {$language}.";
        }

        $systemPrompt .= "\n\nInstructions:\n- Respond in {$language}.\n- Return JSON only with keys: defect, recommendation, location, custom_standard.\n- Keep each value concise and relevant.\n- For custom_standard: cite the most specific real, published standard that governs this issue (its official name or number), following any citation format the admin prompt defines.\n- Most common building defects are covered by a published standard, so name one wherever you reasonably can rather than leaving the field blank.\n- Return an empty string for custom_standard only when you genuinely cannot name a real published standard. Never invent one, never guess at a number, and never cite a standard you are not confident exists.\n- No markdown, no extra text.";

        $userPrompt = $inHebrew
            ? "תיאור הבעיה: {$problemDescription}\n\nהחזר JSON בלבד במבנה: {\"defect\":\"...\",\"recommendation\":\"...\",\"location\":\"...\",\"custom_standard\":\"...\"}\n\nהערה: בשדה custom_standard יש לציין את התקן הרשמי הספציפי ביותר שחל על הליקוי (שם או מספר תקן אמיתי). יש להשאיר ריק רק כאשר באמת לא קיים תקן מתאים, ואין להמציא או לנחש מספר תקן."
            : "Problem description: {$problemDescription}\n\nReturn JSON only, in this shape: {\"defect\":\"...\",\"recommendation\":\"...\",\"location\":\"...\",\"custom_standard\":\"...\"}\n\nNote: custom_standard should name the most specific real published standard that governs the defect (its official name or number). Leave it empty only when no published standard genuinely applies — never invent or guess a standard number.";

        $payload = [
            'model' => self::DEFAULT_MODEL,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt]
            ],
            'temperature' => 0.3,
            'max_completion_tokens' => 2048,  // Sufficient for JSON response with 4 fields
            'response_format' => [
                'type' => 'json_object'
            ]
        ];

        $logContext = [
            'method' => 'POST',
            'url' => 'https://api.openai.com/v1/chat/completions',
            'headers' => [
                'Authorization' => 'Bearer ***',
                'Content-Type' => 'application/json'
            ],
            'payload' => $payload,
            'timeout' => 30
        ];

        $prettyLog = json_encode($logContext, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        log_message('info', "GptService: sending request to OpenAI API:\n" . $prettyLog);

        try {
            $response = $client->post('https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json'
                ],
                'json' => $payload,
                'timeout' => 30,
                'http_errors' => false
            ]);
        } catch (\Exception $e) {
            log_message('error', 'GptService: Network/CURL error: ' . $e->getMessage());
            throw new \RuntimeException('Network error connecting to OpenAI: ' . $e->getMessage());
        }

        $statusCode = $response->getStatusCode();
        $body = $response->getBody();

        if ($statusCode < 200 || $statusCode >= 300) {
            $errorData = json_decode($body, true);
            $errorMsg = $errorData['error']['message'] ?? 'Unknown error';
            $errorType = $errorData['error']['type'] ?? 'unknown';
            $errorCode = $errorData['error']['code'] ?? '';
            log_message('error', "GptService: OpenAI API error HTTP {$statusCode}, type={$errorType}, code={$errorCode}, message={$errorMsg}");
            throw new \RuntimeException("OpenAI API error: {$errorMsg}", $statusCode);
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new \RuntimeException('Invalid OpenAI response');
        }

        $content = $data['choices'][0]['message']['content'] ?? '';
        if (!is_string($content) || trim($content) === '') {
            throw new \RuntimeException('Empty AI response');
        }

        $parsed = $this->parseJsonContent($content);

        return [
            'defect' => (string)($parsed['defect'] ?? ''),
            'recommendation' => (string)($parsed['recommendation'] ?? ''),
            'location' => (string)($parsed['location'] ?? ''),
            'custom_standard' => (string)($parsed['custom_standard'] ?? '')
        ];
    }

    /**
     * Parse JSON content from AI response
     *
     * @param string $content
     * @return array
     */
    private function parseJsonContent(string $content): array
    {
        $content = trim($content);

        $decoded = json_decode($content, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{.*\}/s', $content, $matches)) {
            $decoded = json_decode($matches[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        log_message('error', 'GptService: failed to parse JSON response. Raw content: ' . $content);
        throw new \RuntimeException('Failed to parse AI JSON response');
    }

    /**
     * Extract claims/allegations from PDF page images using GPT Vision
     *
     * @param array  $imagePaths  Absolute file paths to page JPEG images
     * @param string $apiKey      OpenAI API key
     * @return array  Array of claim texts: [{text: "..."}, ...]
     */
    public function extractClaimsFromPdf(array $imagePaths, string $apiKey): array
    {
        $totalPages = count($imagePaths);
        log_message('info', "GptService: extractClaimsFromPdf - starting with {$totalPages} pages");

        // Split into batches to avoid payload size limits and token limits
        // Batch size calculation for gpt-5.4 with 'high' detail:
        //   - Each image: ~765 tokens
        //   - System prompt: ~2,000 tokens
        //   - 6 images: ~4,590 tokens
        //   - Total input: ~6,590 tokens
        //   - Response budget: 16,384 tokens
        //   - Total: ~23k tokens (well within 128k context window)
        //
        // Batch size of 6: optimal balance between:
        //   - API efficiency (fewer calls)
        //   - Payload size (within HTTP limits)
        //   - Response quality (focused extraction)
        $batchSize = 6;
        $allClaims = [];

        $batches = array_chunk($imagePaths, $batchSize);
        $batchCount = count($batches);

        log_message('info', "GptService: splitting into {$batchCount} batches ({$batchSize} pages each)");

        foreach ($batches as $batchIndex => $batchPaths) {
            $batchNum = $batchIndex + 1;
            log_message('info', "GptService: processing batch {$batchNum}/{$batchCount} (" . count($batchPaths) . " pages)");

            $batchClaims = $this->extractClaimsFromBatch($batchPaths, $apiKey, $batchNum);
            $allClaims = array_merge($allClaims, $batchClaims);
        }

        log_message('info', "GptService: extractClaimsFromPdf - total extracted: " . count($allClaims) . " claims");

        return $allClaims;
    }

    /**
     * Extract claims from a single batch of pages using gpt-5.4 Vision API
     *
     * Uses 'high' detail level for accurate OCR and text extraction from engineering documents.
     * 
     * Supported detail levels (gpt-5.4):
     *   - 'low': 512px resolution, ~85 tokens/image, fast processing
     *   - 'high': 2048px resolution, ~765 tokens/image, detailed analysis (USED)
     *   - 'auto': OpenAI decides based on image size
     *
     * @param array  $imagePaths  Absolute file paths to JPEG page images
     * @param string $apiKey      OpenAI API key
     * @param int    $batchNum    Batch number (for logging)
     * @return array              Array of extracted claims: [{text: "..."}, ...]
     */
    private function extractClaimsFromBatch(array $imagePaths, string $apiKey, int $batchNum): array
    {
        $client = \Config\Services::curlrequest();

        // Load system prompt from config (DB only, no fallback)
        try {
            $systemPrompt = \App\Config\ResponseReportPrompt::getSystemPrompt();
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'response_report_prompt_not_configured') {
                log_message('error', 'GptService: response_report_prompt not configured in admin settings');
                throw new \RuntimeException('The service is currently unavailable. A prompt must be configured in the admin settings.');
            }
            throw $e;
        }

        $userPrompt = \App\Config\ResponseReportPrompt::getUserPrompt();

        // Build content array with page images
        $contentParts = [];
        $contentParts[] = [
            'type' => 'text',
            'text' => $userPrompt
        ];

        foreach ($imagePaths as $imagePath) {
            if (!file_exists($imagePath)) {
                log_message('warning', "GptService: image not found: {$imagePath}");
                continue;
            }
            $imageData = base64_encode(file_get_contents($imagePath));
            $mimeType = mime_content_type($imagePath) ?: 'image/jpeg';

            // Detail level: 'high' for engineering documents
            // gpt-5.4 with 'high' detail provides:
            //   - 2048px resolution (vs 512px in 'low')
            //   - Better OCR for small text and tables
            //   - Accurate extraction of technical details
            //   - Cost: ~765 tokens per image (vs ~85 in 'low')
            // 
            // For engineering reports with dense text and technical data: 'high' is essential
            $contentParts[] = [
                'type' => 'image_url',
                'image_url' => [
                    'url' => "data:{$mimeType};base64,{$imageData}",
                    'detail' => 'high'
                ]
            ];
        }

        if (count($contentParts) < 2) {
            log_message('warning', "GptService: batch {$batchNum} - no valid images");
            return [];
        }

        // Model configuration for vision-based claim extraction
        // gpt-5.4 advantages:
        //   - Native vision support with improved accuracy
        //   - 128k context window (can handle 6 high-detail images + full prompt)
        //   - Better understanding of Hebrew technical documents
        //   - Consistent JSON output with response_format
        //
        // temperature 0.2: Low randomness for deterministic, repeatable extraction
        // max_completion_tokens: 16384 allows extraction of 50+ claims per batch
        $payload = [
            'model'    => self::VISION_MODEL,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $contentParts]
            ],
            'temperature'          => 0.2,
            'max_completion_tokens' => 16384,
            'response_format'      => ['type' => 'json_object']
        ];

        log_message('info', "GptService: batch {$batchNum} - sending " . count($imagePaths) . " page images to GPT Vision");

        // Send request with proper error handling
        $response = null;
        $curlError = null;

        try {
            $response = $client->post('https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type'  => 'application/json'
                ],
                'json'    => $payload,
                'timeout' => 120,
                'http_errors' => false  // Don't throw on 4xx/5xx
            ]);
        } catch (\Exception $e) {
            $curlError = $e->getMessage();
        }

        // If CURL itself failed
        if ($curlError !== null) {
            log_message('error', "GptService: batch {$batchNum} - CURL error: {$curlError}");
            throw new \RuntimeException("Network error connecting to OpenAI: {$curlError}");
        }

        $statusCode = $response->getStatusCode();
        $body = $response->getBody();

        // Log full response for debugging
        if ($statusCode < 200 || $statusCode >= 300) {
            log_message('error', "GptService: batch {$batchNum} - OpenAI returned HTTP {$statusCode}");
            log_message('error', "GptService: batch {$batchNum} - Full response body: " . substr($body, 0, 2000));

            $errorData = json_decode($body, true);
            $errorMsg = $errorData['error']['message'] ?? 'Unknown error';
            $errorType = $errorData['error']['type'] ?? 'unknown';
            $errorCode = $errorData['error']['code'] ?? '';

            log_message('error', "GptService: batch {$batchNum} - Error type: {$errorType}, code: {$errorCode}, message: {$errorMsg}");

            throw new \RuntimeException("OpenAI API error: {$errorMsg} (type: {$errorType}, code: {$errorCode})");
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new \RuntimeException('Invalid OpenAI Vision response');
        }

        $content = $data['choices'][0]['message']['content'] ?? '';
        if (!is_string($content) || trim($content) === '') {
            throw new \RuntimeException('Empty AI Vision response');
        }

        // Log the actual AI response for debugging
        log_message('info', "GptService: batch {$batchNum} - AI response content: " . substr($content, 0, 500));

        $parsed = $this->parseJsonContent($content);
        $claims = $parsed['claims'] ?? [];

        log_message('info', "GptService: batch {$batchNum} - Parsed structure: " . json_encode(array_keys($parsed)));
        log_message('info', "GptService: batch {$batchNum} - Claims type: " . gettype($claims) . ", count: " . (is_array($claims) ? count($claims) : 'N/A'));

        if (!is_array($claims)) {
            throw new \RuntimeException('AI response missing claims array');
        }

        // Normalize: ensure each item has a "text" key
        // AI may return different field names: "text", "exact_quote", or just a string
        $result = [];
        foreach ($claims as $claim) {
            if (is_string($claim)) {
                $result[] = ['text' => $claim];
            } elseif (is_array($claim)) {
                // Try multiple possible field names
                $text = $claim['text'] ?? $claim['exact_quote'] ?? $claim['claim'] ?? null;
                if ($text !== null) {
                    $result[] = ['text' => (string)$text];
                }
            }
        }

        log_message('info', "GptService: batch {$batchNum} - extracted " . count($result) . " claims");

        return $result;
    }

    /**
     * Generic vision request that must answer with a JSON object.
     * Used by the quote AI take-off (photos, video frames, architectural plans).
     *
     * @param string   $systemPrompt
     * @param string   $userText     Instructions and context sent with the images
     * @param string[] $imagePaths   Absolute paths of JPEG/PNG/WEBP images
     * @param string   $apiKey       OpenAI API key
     * @param int      $maxTokens    Completion budget
     * @param string   $detail       'low' | 'high' | 'auto'
     * @return array Decoded JSON object
     */
    public function visionJson(string $systemPrompt, string $userText, array $imagePaths, string $apiKey, int $maxTokens = 8192, string $detail = 'auto'): array
    {
        $client  = Services::curlrequest();
        $content = [['type' => 'text', 'text' => $userText]];

        foreach ($imagePaths as $path) {
            if (!is_file($path)) {
                log_message('warning', "GptService::visionJson - image not found: {$path}");
                continue;
            }
            $mime      = mime_content_type($path) ?: 'image/jpeg';
            $content[] = [
                'type'      => 'image_url',
                'image_url' => [
                    'url'    => "data:{$mime};base64," . base64_encode(file_get_contents($path)),
                    'detail' => in_array($detail, ['low', 'high', 'auto'], true) ? $detail : 'auto',
                ],
            ];
        }

        $payload = [
            'model'                 => self::VISION_MODEL,
            'messages'              => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $content],
            ],
            'temperature'           => 0.2,
            'max_completion_tokens' => $maxTokens,
            'response_format'       => ['type' => 'json_object'],
        ];

        log_message('info', 'GptService::visionJson - sending ' . (count($content) - 1) . ' images');

        try {
            $response = $client->post('https://api.openai.com/v1/chat/completions', [
                'headers'     => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type'  => 'application/json',
                ],
                'json'        => $payload,
                'timeout'     => 180,
                'http_errors' => false,
            ]);
        } catch (\Exception $e) {
            log_message('error', 'GptService::visionJson - network error: ' . $e->getMessage());
            throw new \RuntimeException('OpenAI network error: ' . $e->getMessage());
        }

        $statusCode = $response->getStatusCode();
        $body       = $response->getBody();
        if ($statusCode < 200 || $statusCode >= 300) {
            $errorData = json_decode($body, true);
            $errorMsg  = $errorData['error']['message'] ?? 'Unknown error';
            log_message('error', "GptService::visionJson - HTTP {$statusCode}: {$errorMsg}");
            throw new \RuntimeException("OpenAI API error: {$errorMsg}", $statusCode);
        }

        $data    = json_decode($body, true);
        $message = is_array($data) ? ($data['choices'][0]['message']['content'] ?? '') : '';
        if (!is_string($message) || trim($message) === '') {
            throw new \RuntimeException('Empty AI response');
        }

        return $this->parseJsonContent($message);
    }
}
