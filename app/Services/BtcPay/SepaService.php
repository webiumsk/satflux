<?php

namespace App\Services\BtcPay;

use App\Services\BtcPay\Exceptions\BtcPayException;

/**
 * SEPA Instant QR plugin management (BTCPay plugin
 * BTCPayServer.Plugins.SepaInstantQr >= 0.4.0 Greenfield API).
 *
 * Certificate material only travels towards BTCPay - responses contain the
 * nopCertSet flag and the parsed identity, never secrets.
 */
class SepaService
{
    public function __construct(protected BtcPayClient $client) {}

    private function base(string $storeId): string
    {
        return "/api/v1/stores/{$storeId}/plugins/sepa-instant-qr";
    }

    /**
     * Probe whether the SEPA Instant QR plugin is installed on the server.
     */
    public function probe(string $storeId, ?string $userApiKey = null): bool
    {
        try {
            $this->getSettings($storeId, $userApiKey);

            return true;
        } catch (BtcPayException $e) {
            if ($e->getStatusCode() === 404) {
                return false;
            }

            throw $e;
        }
    }

    public function getSettings(string $storeId, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId) {
            return $this->client->get($this->base($storeId).'/settings');
        });
    }

    /**
     * @param  array  $data  camelCase plugin payload (enabled, countryProfile,
     *                       iban, beneficiary, bic, message, confirmationBackend,
     *                       skQrVariant, amountTolerance, nopEnvironment)
     */
    public function updateSettings(string $storeId, array $data, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $data) {
            return $this->client->put($this->base($storeId).'/settings', $data);
        });
    }

    /**
     * @param  array  $data  { pfxBase64?, pfxPassword?, certPem?, keyPem?, nopEnvironment? }
     */
    public function uploadCertificate(string $storeId, array $data, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $data) {
            return $this->client->post($this->base($storeId).'/certificate', $data);
        });
    }

    public function deleteCertificate(string $storeId, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId) {
            return $this->client->delete($this->base($storeId).'/certificate');
        });
    }

    /**
     * @param  array  $data  { token }
     */
    public function setFioToken(string $storeId, array $data, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $data) {
            return $this->client->post($this->base($storeId).'/fio-token', $data);
        });
    }

    public function clearFioToken(string $storeId, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId) {
            return $this->client->delete($this->base($storeId).'/fio-token');
        });
    }

    /**
     * @param  array{apiKey?: string, environment?: string, signingPrivateKeyPem?: string}  $data
     */
    public function setRevolutCredentials(string $storeId, array $data, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $data) {
            return $this->client->post($this->base($storeId).'/revolut/credentials', $data);
        });
    }

    public function clearRevolutCredentials(string $storeId, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId) {
            return $this->client->delete($this->base($storeId).'/revolut/credentials');
        });
    }

    public function generateRevolutSigningKey(string $storeId, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId) {
            return $this->client->post($this->base($storeId).'/revolut/signing-key/generate', [], retry: false);
        });
    }

    /**
     * @param  array{publicBaseUrl: ?string}  $data
     */
    public function registerRevolutWebhook(string $storeId, array $data = ['publicBaseUrl' => null], ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $data) {
            return $this->client->post($this->base($storeId).'/revolut/webhook/register', $data, retry: false);
        });
    }

    /**
     * @param  array{signingSecret: string}  $data
     */
    public function setRevolutWebhookSecret(string $storeId, array $data, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $data) {
            return $this->client->post($this->base($storeId).'/revolut/webhook/secret', $data);
        });
    }

    public function deleteRevolutWebhook(string $storeId, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId) {
            return $this->client->delete($this->base($storeId).'/revolut/webhook');
        });
    }

    /**
     * @param  array{apiToken?: string, environment?: string, profileId?: int, clearProfileId?: bool, scaPrivateKeyPem?: string}  $data
     */
    public function setWiseCredentials(string $storeId, array $data, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $data) {
            return $this->client->post($this->base($storeId).'/wise/credentials', $data);
        });
    }

    public function clearWiseCredentials(string $storeId, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId) {
            return $this->client->delete($this->base($storeId).'/wise/credentials');
        });
    }

    public function generateWiseScaKey(string $storeId, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId) {
            return $this->client->post($this->base($storeId).'/wise/sca-key/generate', [], retry: false);
        });
    }

    public function clearWiseScaKey(string $storeId, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId) {
            return $this->client->delete($this->base($storeId).'/wise/sca-key');
        });
    }

    /**
     * @param  array{publicBaseUrl: ?string}  $data
     */
    public function registerWiseWebhook(string $storeId, array $data = ['publicBaseUrl' => null], ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $data) {
            return $this->client->post($this->base($storeId).'/wise/webhook/register', $data, retry: false);
        });
    }

    public function deleteWiseWebhook(string $storeId, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId) {
            return $this->client->delete($this->base($storeId).'/wise/webhook');
        });
    }

    /**
     * @return array { ok, message }
     */
    public function testBackend(string $storeId, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId) {
            return $this->client->post($this->base($storeId).'/test', []);
        });
    }

    /**
     * Contract-v2 confirmation report: the plugin requires trusted bank origin,
     * receiving IBAN and store-bound amount/currency evidence. Callers must
     * check confirmationContractVersion before sending to an older plugin.
     *
     * @param  array{reference: string, amount: float, currency: string, creditorIban: string, bankOriginVerified: bool, dedupKey?: string}  $data
     * @return array { outcome }
     */
    public function reportPayment(string $storeId, array $data, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $data) {
            return $this->client->post($this->base($storeId).'/payment-requests/report', $data);
        });
    }

    /**
     * @param  string|null  $state  pending | review | null (both)
     */
    public function listPaymentRequests(string $storeId, ?string $state = null, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $state) {
            return $this->client->get(
                $this->base($storeId).'/payment-requests',
                $state !== null ? ['state' => $state] : []
            );
        });
    }

    /**
     * "Where is my payment": public NOP diagnostics timeline of a QR-
     * payment request (plugin >= 0.8.0). Read-only; status found |
     * not_found | invalid_id | unavailable.
     */
    public function nopHistory(string $storeId, string $reference, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $reference) {
            return $this->client->get($this->base($storeId).'/payment-requests/'.rawurlencode($reference).'/nop-history');
        });
    }

    /**
     * @return array { outcome }
     */
    public function confirmPaymentRequest(string $storeId, string $reference, ?string $userApiKey = null): array
    {
        return $this->client->withUserKey($userApiKey, function () use ($storeId, $reference) {
            return $this->client->post($this->base($storeId).'/payment-requests/'.rawurlencode($reference).'/confirm', []);
        });
    }
}
