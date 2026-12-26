<?php

namespace App\Services\BtcPay;

use App\Services\BtcPay\Exceptions\BtcPayException;
use App\Services\BtcPay\Exceptions\BtcPayRateLimitException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BtcPayClient
{
    protected PendingRequest $client;

    protected string $baseUrl;

    protected string $apiKey;

    protected int $maxRetries = 3;

    protected int $initialBackoff = 1; // seconds

    public function __construct(?string $apiKey = null)
    {
        $this->baseUrl = rtrim(config('services.btcpay.base_url', env('BTCPAY_BASE_URL')), '/');
        $this->apiKey = $apiKey ?? config('services.btcpay.api_key', env('BTCPAY_API_KEY'));

        $this->assertSecureBaseUrl();
        $this->initializeClient();
    }

    /**
     * Every request carries the Bearer API key (and some bodies carry account
     * credentials) - refuse to send them to a PUBLIC host over plain HTTP.
     * localhost and dot-less hosts (Docker service names, only resolvable
     * inside the network) stay allowed; BTCPAY_ALLOW_INSECURE_HTTP opts in
     * dotted private hosts (e.g. LAN IPs).
     */
    protected function assertSecureBaseUrl(): void
    {
        if (config('services.btcpay.allow_insecure_http', false)) {
            return;
        }

        if (strtolower((string) parse_url($this->baseUrl, PHP_URL_SCHEME)) === 'https') {
            return;
        }

        $host = strtolower((string) parse_url($this->baseUrl, PHP_URL_HOST));
        $isLocal = in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            || ! str_contains($host, '.');
        if ($isLocal) {
            return;
        }

        throw new \RuntimeException(
            'BTCPay base URL must use HTTPS for public hosts. Set BTCPAY_ALLOW_INSECURE_HTTP=true only for trusted private networks.'
        );
    }

    /**
     * Initialize the HTTP client with current API key.
     */
    protected function initializeClient(): void
    {
        $this->client = Http::baseUrl($this->baseUrl)
            ->withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])
            // An API client must never follow redirects: a 307/308 would
            // re-send the Authorization header and request body (which can
            // carry credentials, e.g. currentPassword) to the redirect target.
            ->withOptions(['allow_redirects' => false])
            ->timeout(30);
    }

    /**
     * Get the current API key.
     */
    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    /**
     * Set a different API key for this client instance.
     * Useful for using user-level API keys instead of server-level.
     */
    public function setApiKey(string $apiKey): void
    {
        $this->apiKey = $apiKey;
        $this->initializeClient();
    }

    /**
     * Execute a closure with an optional user/merchant API key, then restore the prior key.
     * Never skip restore when $userApiKey was applied: an empty captured key must not leave the client on the merchant key.
     */
    public function withUserKey(?string $userApiKey, callable $fn): mixed
    {
        if ($userApiKey === null || $userApiKey === '') {
            return $fn();
        }

        $previousApiKey = $this->apiKey;
        $this->setApiKey($userApiKey);

        try {
            return $fn();
        } finally {
            $restore = $previousApiKey !== ''
                ? $previousApiKey
                : (string) config('services.btcpay.api_key', '');

            $this->setApiKey($restore);
        }
    }

    /**
     * Make a GET request to BTCPay API.
     */
    public function get(string $endpoint, array $query = []): array
    {
        return $this->request('GET', $endpoint, ['query' => self::normalizeQuery($query)]);
    }

    /** Read a JSON list without treating a malformed successful response as an empty list. */
    public function getList(string $endpoint, array $query = []): array
    {
        return $this->request('GET', $endpoint, ['query' => self::normalizeQuery($query), 'expect_list' => true]);
    }

    private static function normalizeQuery(array $query): array
    {
        array_walk_recursive($query, function (&$value): void {
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
        });

        return $query;
    }

    /**
     * Make a POST request to BTCPay API.
     */
    public function post(string $endpoint, array $data = [], bool $retry = true): array
    {
        if (in_array($this->privateCashuSuffix($endpoint), ['change/export', 'change/verify'], true)) {
            $retry = false;
        }
        $previous = $this->maxRetries;
        if (! $retry) {
            $this->maxRetries = 0;
        }
        try {
            return $this->request('POST', $endpoint, ['json' => $data]);
        } finally {
            $this->maxRetries = $previous;
        }
    }

    /**
     * Make a PUT request to BTCPay API.
     *
     * @param  array<string, string|int|bool>  $query  Optional query parameters
     */
    public function put(string $endpoint, array $data = [], array $query = [], bool $retry = true): array
    {
        $options = ['json' => $data];
        if ($query !== []) {
            $options['query'] = $query;
        }

        $previous = $this->maxRetries;
        if (! $retry) {
            $this->maxRetries = 0;
        }
        try {
            return $this->request('PUT', $endpoint, $options);
        } finally {
            $this->maxRetries = $previous;
        }
    }

    /** Read or replace a JSON document while preserving the distinction between arrays and objects. */
    public function jsonDocument(string $endpoint, ?array $replacement = null): \stdClass
    {
        $method = $replacement === null ? 'GET' : 'PUT';
        $options = $replacement === null ? [] : ['json' => $replacement];

        return $this->executeWithRetry(
            $method,
            $endpoint,
            $options,
            fn () => $this->performRequest($method, $endpoint, $options),
            function (Response $response) use ($method, $endpoint): \stdClass {
                $document = $response->object();
                if (! $document instanceof \stdClass) {
                    throw new BtcPayException('BTCPay returned an invalid JSON document.');
                }
                $this->logRequest($method, $endpoint, [], $response, null);

                return $document;
            },
            $replacement === null ? $this->maxRetries : 0
        );
    }

    /**
     * Make a PATCH request to BTCPay API.
     */
    public function patch(string $endpoint, array $data = []): array
    {
        return $this->request('PATCH', $endpoint, ['json' => $data]);
    }

    /**
     * Make a DELETE request to BTCPay API.
     *
     * @param  array<string, string|int|bool>  $query  Optional query parameters
     */
    public function delete(string $endpoint, array $query = []): array
    {
        $options = $query !== [] ? ['query' => self::normalizeQuery($query)] : [];

        return $this->request('DELETE', $endpoint, $options);
    }

    /**
     * Single POST returning the raw Response (no retries, no error mapping).
     * For callers that need response headers (e.g. Location on app creation)
     * rather than the JSON body.
     */
    public function postForResponse(string $endpoint, array $data = []): Response
    {
        return $this->performRequest('POST', $endpoint, ['json' => $data]);
    }

    /**
     * Make a POST request with multipart form data (for file uploads).
     *
     * @param  string  $endpoint  API endpoint
     * @param  UploadedFile  $file  The uploaded file
     * @return array Response data
     */
    public function postMultipart(string $endpoint, $file): array
    {
        // Use safe filename derived from MIME type + uniqid to avoid malicious client names (.php, path traversal, etc.)
        $safeFilename = $this->getSafeFilenameFromUploadedFile($file);
        $fileContents = $file->get();

        return $this->executeWithRetry(
            'POST',
            $endpoint,
            ['multipart' => true],
            // New client without Content-Type header - Laravel sets it automatically for multipart
            fn (): Response => Http::baseUrl($this->baseUrl)
                ->withHeaders([
                    'Authorization' => "Bearer {$this->apiKey}",
                    'Accept' => 'application/json',
                ])
                ->withOptions(['allow_redirects' => false])
                ->timeout(30)
                ->attach('file', $fileContents, $safeFilename)
                ->post($endpoint),
            function (Response $response) use ($endpoint): array {
                $responseData = $response->json();
                $this->logRequest('POST', $endpoint, ['multipart' => true], $response, $responseData);

                return $responseData ?? [];
            }
        );
    }

    /**
     * Make a request with retry logic and error handling.
     */
    protected function request(string $method, string $endpoint, array $options = []): array
    {
        return $this->executeWithRetry(
            $method,
            $endpoint,
            $options,
            fn (): Response => $this->performRequest($method, $endpoint, $options),
            function (Response $response) use ($method, $endpoint, $options): array {
                // For DELETE requests, BTCPay may return 204 No Content (empty body)
                // or 200 OK with empty/null body
                $data = $response->json();

                if (($options['expect_list'] ?? false)
                    && (! is_array($data) || ! array_is_list($data) || ! str_starts_with(ltrim($response->body()), '['))) {
                    throw new BtcPayException('BTCPay returned an invalid JSON list.', $response->status());
                }

                if ($data !== null && ! is_array($data)) {
                    throw new BtcPayException('BTCPay returned an invalid JSON response.', $response->status());
                }
                $this->logRequest($method, $endpoint, $options, $response, $data);

                return $data ?? [];
            }
        );
    }

    /**
     * Shared retry loop: retries 429s and transport failures with exponential
     * backoff (blocking sleep), delegates other error responses to handleErrorResponse().
     *
     * @template T
     *
     * @param  array  $logOptions  Context passed to logRequest()
     * @param  \Closure(): Response  $send
     * @param  \Closure(Response): T  $onSuccess
     * @return T
     */
    protected function executeWithRetry(string $method, string $endpoint, array $logOptions, \Closure $send, \Closure $onSuccess, ?int $maxRetries = null): mixed
    {
        $maxRetries ??= $this->maxRetries;
        $attempt = 0;
        $backoff = $this->initialBackoff;

        while ($attempt <= $maxRetries) {
            try {
                $response = $send();

                if ($response->successful()) {
                    return $onSuccess($response);
                }

                // Handle rate limiting
                if ($response->status() === 429) {
                    $retryAfter = (int) ($response->header('Retry-After') ?? $backoff);
                    $this->logRequest($method, $endpoint, $logOptions, $response, null, "Rate limit exceeded, retry after {$retryAfter}s");

                    if ($attempt < $maxRetries) {
                        sleep($backoff);
                        $backoff = $this->exponentialBackoff($backoff);
                        $attempt++;

                        continue;
                    }

                    throw new BtcPayRateLimitException('Rate limit exceeded', $retryAfter);
                }

                // Handle other errors
                $this->handleErrorResponse($response, $method, $endpoint);

            } catch (BtcPayException $e) {
                // Includes BtcPayRateLimitException - already logged, never retried here
                throw $e;
            } catch (\Exception $e) {
                // Transport errors (Guzzle/cURL) quote the full request URL, which
                // may carry an API key secret in its path - redact before it
                // reaches the log or the rethrown message. The original exception
                // is deliberately not chained as previous for the same reason.
                $safetyRequest = $this->privateCashuSuffix($endpoint) !== null;
                $safeMessage = $safetyRequest ? 'Private Cashu request failed.' : self::redactEndpoint($e->getMessage());
                $this->logRequest($method, $endpoint, $logOptions, null, null, "Exception: {$safeMessage}");

                if ($attempt < $maxRetries) {
                    sleep($backoff);
                    $backoff = $this->exponentialBackoff($backoff);
                    $attempt++;

                    continue;
                }

                if ($safetyRequest) {
                    throw new BtcPayException("Private Cashu request failed after {$maxRetries} retries.");
                }
                throw new BtcPayException("Request failed after {$maxRetries} retries: ".get_class($e).": {$safeMessage}");
            }
        }

        throw new BtcPayException("Request failed after {$maxRetries} retries");
    }

    /**
     * Perform the actual HTTP request.
     */
    protected function performRequest(string $method, string $endpoint, array $options): Response
    {
        $client = $this->client;

        if (isset($options['query'])) {
            $client = $client->withQueryParameters($options['query']);
        }

        if (isset($options['json'])) {
            $client = $client->withBody(json_encode($options['json']), 'application/json');
        }

        return $client->send($method, $endpoint);
    }

    /**
     * Handle error response and throw appropriate exception.
     */
    protected function handleErrorResponse(Response $response, string $method, string $endpoint): void
    {
        $statusCode = $response->status();
        if ($this->privateCashuSuffix($endpoint) !== null) {
            $this->logRequest($method, $endpoint, [], $response, null);
            throw new BtcPayException("Private Cashu request failed (HTTP {$statusCode}).", $statusCode);
        }
        $body = $response->body();
        $json = $response->json();

        $message = $json['message'] ?? $json['error'] ?? null;
        if (is_array($message)) {
            $message = json_encode($message);
        }
        if ($message === null || $message === '') {
            $trimmed = trim($body);
            $message = $trimmed !== '' ? $trimmed : "HTTP {$statusCode}";
        }

        // Never log BTCPay response bodies or validation details: they can echo
        // customer data or wallet configuration. The status/route shape below
        // retains enough operational context without carrying response values.
        $this->logRequest($method, $endpoint, [], $response, null);

        // For server-side errors (5xx), expose only a generic message to callers so
        // internal BTCPay details don't leak to the frontend. The full message is logged above.
        $clientMessage = $statusCode >= 500 ? "BTCPay Server error (HTTP {$statusCode})" : $message;

        // A problem document carries its extra members at the top level or,
        // depending on the serializer of the host, under "extensions".
        $members = is_array($json) ? $json : [];
        if (is_array($members['extensions'] ?? null)) {
            $members += $members['extensions'];
        }

        $errorCode = is_string($members['code'] ?? null) ? $members['code'] : null;

        throw new BtcPayException($clientMessage, $statusCode, null, $errorCode, self::bankFailureDetails($members));
    }

    /**
     * What a plugin says about a request its bank did not carry out (SEPA
     * Instant QR: `bank`, `bankStatus`, `bankErrorCode`). The text of a 5xx
     * stays hidden from callers; these members say what happened without it.
     * Only shaped values are taken - a status number and short codes - so
     * nothing a bank echoes back (a token, an address) can ride along. The
     * bank's error code is words only (no digits): a token or an id of any
     * kind has digits in it and is not taken for a code.
     *
     * @param  array<mixed>  $members
     * @return array<string, int|string>
     */
    protected static function bankFailureDetails(array $members): array
    {
        $details = [];

        $bank = $members['bank'] ?? null;
        if (is_string($bank) && preg_match('/^[a-z][a-z0-9-]{0,31}$/', $bank) === 1) {
            $details['bank'] = $bank;
        }

        $status = $members['bankStatus'] ?? null;
        if (is_int($status) && $status >= 100 && $status <= 599) {
            $details['bank_status'] = $status;
        }

        $code = $members['bankErrorCode'] ?? null;
        if (is_string($code) && preg_match('/^[A-Za-z][A-Za-z_.-]{0,39}$/', $code) === 1) {
            $details['bank_error_code'] = $code;
        }

        return $details;
    }

    /**
     * Derive a safe filename from the uploaded file (MIME type + uniqid).
     * Never use getClientOriginalName() for the sent filename to avoid malicious names.
     */
    protected function getSafeFilenameFromUploadedFile($file): string
    {
        $mimeToExt = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/svg+xml' => 'svg',
        ];
        $mime = $file->getMimeType();
        $ext = $mimeToExt[$mime] ?? 'bin';

        return 'upload_'.uniqid('', true).'.'.$ext;
    }

    /**
     * GET non-JSON body (e.g. SamRock QR image). Uses current API key Bearer auth.
     */
    public function getBinary(string $endpoint, string $accept = 'image/png'): string
    {
        return $this->executeWithRetry(
            'GET',
            $endpoint,
            ['accept' => $accept],
            fn (): Response => Http::baseUrl($this->baseUrl)
                ->withHeaders([
                    'Authorization' => "Bearer {$this->apiKey}",
                    'Accept' => $accept,
                ])
                ->withOptions(['allow_redirects' => false])
                ->timeout(30)
                ->get($endpoint),
            function (Response $response) use ($endpoint, $accept): string {
                $this->logRequest('GET', $endpoint, ['accept' => $accept], $response, null, 'binary response');

                return $response->body();
            }
        );
    }

    /**
     * Calculate exponential backoff delay.
     */
    protected function exponentialBackoff(int $currentBackoff): int
    {
        return min($currentBackoff * 2, 60); // Max 60 seconds
    }

    /**
     * Log request/response (sanitized, no secrets).
     */
    protected function logRequest(string $method, string $endpoint, array $options, ?Response $response, ?array $data, ?string $additional = null): void
    {
        $privateCashuSuffix = $this->privateCashuSuffix($endpoint);
        if ($privateCashuSuffix !== null) {
            try {
                Log::channel('btcpay')->info('BTCPay API Request', [
                    'method' => $method,
                    'endpoint' => '/api/v1/stores/[redacted]/plugins/cashumelt/'.$privateCashuSuffix,
                    'status' => $response?->status(),
                ]);
            } catch (\Exception $e) {
                if (! app()->environment('testing')) {
                    throw $e;
                }
            }

            return;
        }
        // Greenfield responses can contain subscriber identities, invoices,
        // wallet configuration, and settlement material. Field-level redaction
        // is brittle as BTCPay adds response shapes, so routine diagnostics log
        // only the request shape and status, never query/body/response values.
        $logData = [
            'method' => $method,
            'endpoint' => self::redactEndpointForLog($endpoint),
        ];

        if ($response) {
            $logData['status'] = $response->status();
        }

        try {
            Log::channel('btcpay')->info('BTCPay API Request', $logData);
        } catch (\Exception $e) {
            // Silently fail logging in tests to avoid permission errors
            if (! app()->environment('testing')) {
                throw $e;
            }
        }
    }

    private function privateCashuSuffix(string $endpoint): ?string
    {
        return preg_match('~^/api/v1/stores/[^/?]+/plugins/cashumelt/(safety|change(?:/(?:export|verify))?)(?:\?.*)?$~D', $endpoint, $matches) === 1
            ? $matches[1] : null;
    }

    /**
     * Redact API key secrets that travel in the request path before logging.
     *
     * DELETE /api/v1/users/{id}/api-keys/{x} takes the "akid_" key ID on
     * BTCPay >= 2.4.4, but the transitional fallback in
     * UserService::deleteUserApiKey still sends the raw secret on older hosts.
     * IDs are safe to log; anything else in that segment is a secret.
     */
    public static function redactEndpoint(string $endpoint): string
    {
        return preg_replace_callback(
            '#(/api-keys/)([^/?\#]+)#i',
            fn (array $m) => $m[1].(str_starts_with(strtolower($m[2]), 'akid_') || strtolower($m[2]) === 'current'
                ? $m[2]
                : '***REDACTED***'),
            $endpoint
        ) ?? $endpoint;
    }

    /**
     * Keep useful route shape while removing merchant, user, invoice and
     * subscriber selectors that may occur in path segments or query strings.
     */
    public static function redactEndpointForLog(string $endpoint): string
    {
        $path = parse_url($endpoint, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return '[endpoint]';
        }
        $staticSegments = array_fill_keys([
            'api', 'v1', 'stores', 'users', 'offerings', 'subscribers', 'credits',
            'invoices', 'payments', 'payment-methods', 'webhooks', 'deliveries',
            'apps', 'pos', 'crowdfund', 'points', 'lnurl', 'lightning-addresses',
            'rates', 'currencies', 'refunds', 'checkout', 'sessions', 'files',
            'server', 'api-keys', 'tokens', 'plans', 'addresses', 'payouts',
            'onchain', 'derivation-schemes', 'pull-payments', 'cashumelt',
            'satflux-tickets', 'store', 'settings', 'name', 'logo', 'current',
        ], true);
        $segments = explode('/', trim($path, '/'));
        foreach ($segments as &$segment) {
            if (! isset($staticSegments[strtolower($segment)])) {
                $segment = '[redacted]';
            }
        }
        unset($segment);

        return '/'.implode('/', $segments);
    }

    /**
     * Sanitize data to remove secrets before logging.
     *
     * Keys are matched exactly (approval codes, invitation URLs, wallet
     * derivations) or by substring (anything *password*, *secret*, *token*,
     * *macaroon*, ...). String values are additionally scrubbed of inline
     * credentials such as "macaroon=..." / "token=..." in connection strings,
     * extended public keys (which reveal the whole wallet history) and
     * extended private keys.
     */
    protected function sanitizeData(array $data): array
    {
        $sanitized = $data;
        $exactKeys = array_map('strtolower', [
            'approvalCode',
            'approval_code',
            'invitationUrl',
            'invitation_url',
            'accountDerivation',
            'derivationScheme',
            'derivation_scheme',
            // Core Lightning rune (exact: a "rune" fragment would also hit e.g. "prune")
            'rune',
        ]);
        $keyFragments = ['password', 'secret', 'token', 'apikey', 'api_key', 'macaroon', 'mnemonic', 'privatekey', 'connectionstring', 'uri'];

        foreach ($sanitized as $key => $value) {
            $normalizedKey = strtolower((string) $key);
            $isSecretKey = in_array($normalizedKey, $exactKeys, true)
                || array_filter($keyFragments, fn (string $fragment) => str_contains($normalizedKey, $fragment)) !== [];

            if ($isSecretKey) {
                $sanitized[$key] = '***REDACTED***';
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->sanitizeData($value);
            } elseif (is_string($value)) {
                $sanitized[$key] = self::redactInlineSecrets($value);
            }
        }

        return $sanitized;
    }

    /**
     * Scrub credentials embedded in free-form strings (connection strings,
     * error messages echoing a request body).
     */
    public static function redactInlineSecrets(string $value): string
    {
        return preg_replace(
            [
                '/\b(macaroon|api[-_]?key|access[-_]?key|password|secret|rune|token)=([^;\s"\']+)/i',
                // Extended public (history) and private (spending) keys
                '/\b[xyztuv](?:pub|prv)[1-9A-HJ-NP-Za-km-z]{20,}/',
            ],
            ['$1=***REDACTED***', '***REDACTED***'],
            $value
        ) ?? $value;
    }
}
