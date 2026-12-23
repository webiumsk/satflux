<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\User;
use App\Services\BtcPay\Exceptions\BtcPayException;
use App\Services\BtcPay\SepaService;
use App\Services\Invoicing\BankInboundAddressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * SEPA Instant QR management - proxies the BTCPay plugin Greenfield API.
 *
 * Deliberately available to every role including guest accounts: accepting
 * instant SEPA payments to the merchant's own IBAN is a core free feature
 * (Slovak cashless mandate), so these routes carry no guest.restrict and no
 * plan middleware - only EnsureStoreOwnership.
 */
class SepaController extends Controller
{
    public function __construct(protected SepaService $sepaService) {}

    /**
     * Store-scoped b-mail inbound address: the merchant points the bank's
     * credit-notification e-mails here and pending SEPA requests confirm
     * automatically (amount-verified plugin report). Safe to expose
     * unconditionally - the channel can only settle a matching pending
     * reference with a matching amount.
     */
    public function inboundEmail(Store $store, BankInboundAddressService $addressService): JsonResponse
    {
        $enabled = (bool) config('bank_inbound.enabled', false);
        $address = null;
        if ($enabled) {
            // Token generation is a write - never do it while the channel is
            // disabled, and never let a misconfigured domain/prefix break
            // the SEPA page.
            try {
                $address = $addressService->buildStoreAddress($store);
            } catch (\InvalidArgumentException $e) {
                Log::error('SEPA b-mail address unavailable', [
                    'store_id' => $store->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json(['data' => [
            'enabled' => $enabled && $address !== null,
            'address' => $address,
        ]]);
    }

    public function status(Request $request, Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);
        $cacheKey = "btcpay:sepa_probe:{$store->id}:".hash('sha256', $userApiKey);

        if ($request->boolean('refresh')) {
            Cache::forget($cacheKey);
        }

        try {
            $available = Cache::remember($cacheKey, 900, function () use ($store, $userApiKey) {
                return $this->sepaService->probe($store->btcpay_store_id, $userApiKey);
            });

            return response()->json(['data' => ['available' => (bool) $available]]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function getSettings(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->getSettings($store->btcpay_store_id, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function updateSettings(Request $request, Store $store): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'country_profile' => 'required|string|in:SK,CZ,EU',
            'iban' => 'required|string|max:42',
            'beneficiary' => 'required|string|max:70',
            'bic' => 'nullable|string|max:11',
            'message' => 'nullable|string|max:60',
            'confirmation_backend' => 'required|string|in:manual,fio,revolut,wise,nop-mqtt,nop-rest',
            'sk_qr_variant' => 'required|string|in:payme,bysquare',
            'checkout_confirm_enabled' => 'sometimes|boolean',
            'amount_tolerance' => 'required|numeric|min:0|max:10',
            'nop_environment' => 'nullable|string|in:INT,PROD',
            'revolut_environment' => 'nullable|string|in:SANDBOX,PROD',
            'wise_environment' => 'nullable|string|in:SANDBOX,PROD',
        ]);

        $payload = [
            'enabled' => (bool) $validated['enabled'],
            'countryProfile' => $validated['country_profile'],
            'iban' => $validated['iban'],
            'beneficiary' => $validated['beneficiary'],
            'bic' => $validated['bic'] ?? null,
            'message' => $validated['message'] ?? null,
            'confirmationBackend' => $validated['confirmation_backend'],
            'skQrVariant' => $validated['sk_qr_variant'],
            'checkoutConfirmEnabled' => (bool) ($validated['checkout_confirm_enabled'] ?? false),
            'amountTolerance' => (float) $validated['amount_tolerance'],
        ];
        if (! empty($validated['nop_environment'])) {
            $payload['nopEnvironment'] = $validated['nop_environment'];
        }
        if (! empty($validated['revolut_environment'])) {
            $payload['revolutEnvironment'] = $validated['revolut_environment'];
        }
        if (! empty($validated['wise_environment'])) {
            $payload['wiseEnvironment'] = $validated['wise_environment'];
        }

        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->updateSettings($store->btcpay_store_id, $payload, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    /**
     * eKasa certificate upload: the browser sends the file(s), satflux
     * relays the contents as the plugin's JSON shape. Nothing is persisted
     * on the satflux side - material goes straight to BTCPay.
     */
    public function uploadCertificate(Request $request, Store $store): JsonResponse
    {
        $validated = $request->validate([
            'pfx_file' => 'nullable|file|max:64',
            'pfx_password' => 'nullable|string|max:200',
            'cert_pem_file' => 'nullable|file|max:64',
            'key_pem_file' => 'nullable|file|max:64',
            'nop_environment' => 'nullable|string|in:INT,PROD',
        ]);

        $hasPfx = $request->hasFile('pfx_file');
        $hasPemPair = $request->hasFile('cert_pem_file') && $request->hasFile('key_pem_file');
        if (! $hasPfx && ! $hasPemPair) {
            return response()->json([
                'message' => __('messages.sepa_certificate_files_required'),
            ], 422);
        }

        $payload = [];
        if ($hasPfx) {
            $payload['pfxBase64'] = base64_encode((string) $request->file('pfx_file')->get());
            if (($validated['pfx_password'] ?? '') !== '') {
                $payload['pfxPassword'] = $validated['pfx_password'];
            }
        } else {
            $payload['certPem'] = (string) $request->file('cert_pem_file')->get();
            $payload['keyPem'] = (string) $request->file('key_pem_file')->get();
        }
        if (! empty($validated['nop_environment'])) {
            $payload['nopEnvironment'] = $validated['nop_environment'];
        }

        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->uploadCertificate($store->btcpay_store_id, $payload, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function setFioToken(Request $request, Store $store): JsonResponse
    {
        // Normalize before validating so surrounding whitespace is tolerated
        // but anything that is not exactly a 64-char token never reaches the
        // plugin (Fio tokens are exactly 64 characters).
        $request->merge(['token' => trim((string) $request->input('token'))]);
        $validated = $request->validate([
            'token' => 'required|string|size:64',
        ]);

        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->setFioToken(
                $store->btcpay_store_id,
                ['token' => $validated['token']],
                $userApiKey
            );

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function clearFioToken(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->clearFioToken($store->btcpay_store_id, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function setRevolutCredentials(Request $request, Store $store): JsonResponse
    {
        if ($request->has('api_key')) {
            $request->merge(['api_key' => trim((string) $request->input('api_key'))]);
        }
        $validated = $request->validate([
            'api_key' => 'nullable|string|min:10|max:512',
            'environment' => 'nullable|string|in:SANDBOX,PROD',
            'signing_private_key_pem' => 'nullable|string|max:8192',
        ]);

        $payload = [];
        if (($validated['api_key'] ?? '') !== '') {
            $payload['apiKey'] = $validated['api_key'];
        }
        if (! empty($validated['environment'])) {
            $payload['environment'] = $validated['environment'];
        }
        if (($validated['signing_private_key_pem'] ?? '') !== '') {
            $payload['signingPrivateKeyPem'] = $validated['signing_private_key_pem'];
        }

        if ($payload === []) {
            return response()->json([
                'message' => 'Provide an API key, environment, or signing key to update.',
            ], 422);
        }

        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->setRevolutCredentials($store->btcpay_store_id, $payload, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function clearRevolutCredentials(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->clearRevolutCredentials($store->btcpay_store_id, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function generateRevolutSigningKey(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->generateRevolutSigningKey($store->btcpay_store_id, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function registerRevolutWebhook(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);
        $publicUrl = rtrim((string) config('services.btcpay.public_url', ''), '/');
        // Always send an object (never JSON []) so ASP.NET Core [FromBody] binds cleanly.
        $payload = ['publicBaseUrl' => $publicUrl !== '' ? $publicUrl : null];

        try {
            $settings = $this->sepaService->registerRevolutWebhook($store->btcpay_store_id, $payload, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function setRevolutWebhookSecret(Request $request, Store $store): JsonResponse
    {
        $request->merge(['signing_secret' => trim((string) $request->input('signing_secret'))]);
        $validated = $request->validate([
            'signing_secret' => 'required|string|min:8|max:256',
        ]);

        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->setRevolutWebhookSecret(
                $store->btcpay_store_id,
                ['signingSecret' => $validated['signing_secret']],
                $userApiKey,
            );

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function deleteRevolutWebhook(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->deleteRevolutWebhook($store->btcpay_store_id, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function setWiseCredentials(Request $request, Store $store): JsonResponse
    {
        if ($request->has('api_token')) {
            $request->merge(['api_token' => trim((string) $request->input('api_token'))]);
        }
        $validated = $request->validate([
            'api_token' => 'nullable|string|min:10|max:512',
            'environment' => 'nullable|string|in:SANDBOX,PROD',
            'profile_id' => 'nullable|integer|min:1',
            'clear_profile_id' => 'sometimes|boolean',
            'sca_private_key_pem' => 'nullable|string|max:16384',
        ]);

        $payload = [];
        if (($validated['api_token'] ?? '') !== '') {
            $payload['apiToken'] = $validated['api_token'];
        }
        if (! empty($validated['environment'])) {
            $payload['environment'] = $validated['environment'];
        }
        if (isset($validated['profile_id'])) {
            $payload['profileId'] = (int) $validated['profile_id'];
        }
        if (! empty($validated['clear_profile_id'])) {
            $payload['clearProfileId'] = true;
        }
        if (($validated['sca_private_key_pem'] ?? '') !== '') {
            $payload['scaPrivateKeyPem'] = $validated['sca_private_key_pem'];
        }

        if ($payload === []) {
            return response()->json([
                'message' => 'Provide an API token, environment, profile ID, or SCA key to update.',
            ], 422);
        }

        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->setWiseCredentials($store->btcpay_store_id, $payload, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function clearWiseCredentials(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->clearWiseCredentials($store->btcpay_store_id, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function generateWiseScaKey(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->generateWiseScaKey($store->btcpay_store_id, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function clearWiseScaKey(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->clearWiseScaKey($store->btcpay_store_id, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function registerWiseWebhook(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);
        $publicUrl = rtrim((string) config('services.btcpay.public_url', ''), '/');
        $payload = ['publicBaseUrl' => $publicUrl !== '' ? $publicUrl : null];

        try {
            $settings = $this->sepaService->registerWiseWebhook($store->btcpay_store_id, $payload, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function deleteWiseWebhook(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->deleteWiseWebhook($store->btcpay_store_id, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function deleteCertificate(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $settings = $this->sepaService->deleteCertificate($store->btcpay_store_id, $userApiKey);

            return response()->json(['data' => $this->hydrateSettings($settings)]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function testBackend(Store $store): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $result = $this->sepaService->testBackend($store->btcpay_store_id, $userApiKey);

            return response()->json(['data' => $result]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function paymentRequests(Request $request, Store $store): JsonResponse
    {
        $validated = $request->validate([
            'state' => 'nullable|string|in:pending,review',
        ]);

        $userApiKey = $this->ownerApiKey($store);

        try {
            $rows = $this->sepaService->listPaymentRequests(
                $store->btcpay_store_id,
                $validated['state'] ?? null,
                $userApiKey
            );

            return response()->json(['data' => $rows]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    /**
     * Public NOP diagnostics ("Kde je moja platba") for one payment request.
     * Only NOP-shaped references (QR- + 32 hex) can be looked up - anything
     * else answers invalid_id here without a round trip to BTCPay.
     */
    public function nopHistory(Store $store, string $reference): JsonResponse
    {
        if (preg_match('/^QR-[0-9a-fA-F]{32}$/', $reference) !== 1) {
            return response()->json(['data' => [
                'reference' => $reference,
                'status' => 'invalid_id',
                'environment' => 'PROD',
                'message' => null,
            ]]);
        }

        $userApiKey = $this->ownerApiKey($store);

        try {
            $result = $this->sepaService->nopHistory($store->btcpay_store_id, $reference, $userApiKey);

            return response()->json(['data' => $result]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    public function confirmPaymentRequest(Store $store, string $reference): JsonResponse
    {
        $userApiKey = $this->ownerApiKey($store);

        try {
            $result = $this->sepaService->confirmPaymentRequest($store->btcpay_store_id, $reference, $userApiKey);

            return response()->json(['data' => $result]);
        } catch (BtcPayException $e) {
            return $this->handleBtcPayError($e);
        }
    }

    private function ownerApiKey(Store $store): string
    {
        /** @var User $owner */
        $owner = $store->user;

        return $owner->getBtcPayApiKeyOrFail();
    }

    /**
     * Resolve the public HTTPS webhook URL when BTCPay is reached over an
     * internal Docker base_url and returns a relative revolutWebhookPath.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function hydrateSettings(array $settings): array
    {
        $publicUrl = rtrim((string) config('services.btcpay.public_url', ''), '/');
        $hasHttpsPublicUrl = $publicUrl !== '' && str_starts_with(strtolower($publicUrl), 'https://');

        foreach ([
            'revolutWebhookPath' => 'revolutWebhookUrl',
            'wiseWebhookPath' => 'wiseWebhookUrl',
        ] as $pathKey => $urlKey) {
            $path = $settings[$pathKey] ?? null;
            if ($hasHttpsPublicUrl && is_string($path) && str_starts_with($path, '/plugins/sepa-instant-qr/webhooks/')) {
                $settings[$urlKey] = $publicUrl.$path;
            }
        }

        return $settings;
    }

    /**
     * What the plugin answers when the bank of a store did not carry a
     * request out (webhook registration): the bank refused the credentials,
     * refused the request, or gave no usable answer.
     */
    private const BANK_FAILURE_CODES = [
        'sepa-bank-unauthorized',
        'sepa-bank-refused',
        'sepa-bank-unavailable',
    ];

    protected function handleBtcPayError(BtcPayException $e): JsonResponse
    {
        // The plugin reports these as 502, which would reach the merchant as
        // a bare "server error". Neither BTCPay nor this application failed:
        // the bank said no, and the merchant can act on that (another API
        // token, try later). So it is answered as a request that could not be
        // carried out, with the kind of failure and the bank's own status and
        // short code - the page words the message from them.
        if (in_array($e->getErrorCode(), self::BANK_FAILURE_CODES, true)) {
            return response()->json([
                'message' => 'The bank did not carry out the request.',
                'code' => $e->getErrorCode(),
            ] + $e->getDetails(), 422);
        }

        $statusCode = $e->getStatusCode() ?: 500;

        return response()->json(['message' => $e->getMessage()], $statusCode);
    }
}
