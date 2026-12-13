<?php

namespace App\Services\BtcPay;

use App\Services\BtcPay\Exceptions\BtcPayException;
use Illuminate\Support\Facades\Log;

/**
 * Storefront language of a BTCPay store.
 *
 * BTCPay 2.5.0 moved the language of checkout and the other customer-facing
 * pages into a store setting the Greenfield store API does not expose. Our
 * Store Language API plugin adds the missing endpoint; a host without it
 * leaves the language to the server administrator.
 */
class StoreLanguageService
{
    public function __construct(protected BtcPayClient $client) {}

    /**
     * Read the store's language and the translations installed on the host.
     *
     * @return array{language: ?string, server_language: ?string, languages: list<array{name: string, code: ?string}>}|null
     *                                                                                                                      Null when the host does not offer the endpoint.
     */
    public function get(string $storeId, ?string $userApiKey = null): ?array
    {
        try {
            return $this->normalize($this->client->withUserKey(
                $userApiKey,
                fn () => $this->client->get($this->endpoint($storeId))
            ));
        } catch (BtcPayException $e) {
            // The language is one optional choice on the settings page: a host
            // without the plugin (404) or one that refuses it must not take the
            // whole page down.
            if ($e->getStatusCode() !== 404) {
                Log::warning('BTCPay store language could not be read', ['status' => $e->getStatusCode()]);
            }

            return null;
        }
    }

    /**
     * Save the store's language; null returns the store to the server language.
     *
     * @return array{language: ?string, server_language: ?string, languages: list<array{name: string, code: ?string}>}
     *
     * @throws BtcPayException
     */
    public function set(string $storeId, ?string $language, ?string $userApiKey = null): array
    {
        return $this->normalize($this->client->withUserKey(
            $userApiKey,
            fn () => $this->client->put($this->endpoint($storeId), ['language' => $language])
        ));
    }

    protected function endpoint(string $storeId): string
    {
        return "/api/v1/stores/{$storeId}/plugins/store-language";
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array{language: ?string, server_language: ?string, languages: list<array{name: string, code: ?string}>}
     */
    protected function normalize(array $response): array
    {
        $text = fn ($value): ?string => is_string($value) && trim($value) !== '' ? $value : null;

        $languages = [];
        foreach (is_array($response['languages'] ?? null) ? $response['languages'] : [] as $language) {
            $name = is_array($language) ? $text($language['name'] ?? null) : null;
            if ($name !== null) {
                $languages[] = ['name' => $name, 'code' => $text($language['code'] ?? null)];
            }
        }

        return [
            'language' => $text($response['language'] ?? null),
            'server_language' => $text($response['serverLanguage'] ?? null),
            'languages' => $languages,
        ];
    }
}
