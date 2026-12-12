<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Services\BtcPay\BtcPayClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StoreSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.btcpay.base_url' => 'https://btcpay.test']);
        $this->app->forgetInstance(BtcPayClient::class);
        Cache::flush();
    }

    protected function fakeStoreGet(string $storeId, array $btcpayStore): void
    {
        $baseUrl = 'https://btcpay.test';
        Http::fake(function ($request) use ($baseUrl, $storeId, $btcpayStore) {
            $url = (string) $request->url();
            $method = $request->method();
            if ($method === 'GET' && $url === $baseUrl."/api/v1/stores/{$storeId}") {
                return Http::response($btcpayStore, 200);
            }
            if ($method === 'PUT' && $url === $baseUrl."/api/v1/stores/{$storeId}") {
                return Http::response($btcpayStore, 200);
            }

            return Http::response([], 404);
        });
    }

    /**
     * Like fakeStoreGet, but the test can change what the host returns between requests.
     *
     * @param  array<string, mixed>  $btcpayStore
     */
    protected function fakeChangingStore(string $storeId, array &$btcpayStore): void
    {
        Http::fake(function ($request) use ($storeId, &$btcpayStore) {
            return (string) $request->url() === "https://btcpay.test/api/v1/stores/{$storeId}"
                ? Http::response($btcpayStore, 200)
                : Http::response([], 404);
        });
    }

    public function test_unauthenticated_user_cannot_access_store_settings(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create(['user_id' => $user->id, 'btcpay_store_id' => 'store-1']);

        $response = $this->getJson("/api/stores/{$store->id}/settings");

        $response->assertStatus(401);
    }

    public function test_user_can_get_store_settings_for_own_store(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $store = Store::factory()->create([
            'user_id' => $user->id,
            'btcpay_store_id' => 'store-1',
            'name' => 'My Store',
            'timezone' => 'Europe/Vienna',
        ]);
        $btcpayStore = [
            'id' => 'store-1',
            'name' => 'My Store',
            'defaultCurrency' => 'EUR',
            'timeZone' => 'Europe/Vienna',
            'preferredExchange' => 'kraken',
            'logoUrl' => null,
        ];
        $this->fakeStoreGet('store-1', $btcpayStore);

        $response = $this->actingAs($user)->getJson("/api/stores/{$store->id}/settings");

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'My Store')
            ->assertJsonPath('data.default_currency', 'EUR')
            ->assertJsonPath('data.timezone', 'Europe/Vienna')
            ->assertJsonPath('data.preferred_exchange', 'kraken')
            ->assertJsonPath('data.store_url', rtrim(config('app.url'), '/').'/stores/'.$store->id);
    }

    public function test_store_timezone_survives_real_btcpay_response_without_zone_and_ordinary_save_reload(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $store = Store::factory()->create([
            'user_id' => $user->id, 'btcpay_store_id' => 'store-1',
            'name' => 'Venue store', 'default_currency' => 'EUR', 'timezone' => 'Europe/Bratislava',
        ]);
        // The pinned host returns no timeZone field; do not invent support in the fake.
        $this->fakeStoreGet('store-1', ['id' => 'store-1', 'name' => 'Venue store', 'defaultCurrency' => 'EUR']);
        $response = $this->actingAs($user)->getJson("/api/stores/{$store->id}/settings")->assertOk()
            ->assertJsonPath('data.timezone', 'Europe/Bratislava');
        $this->putJson("/api/stores/{$store->id}/settings", [
            'name' => 'Renamed store', 'default_currency' => 'EUR', 'timezone' => $response->json('data.timezone'),
        ])->assertOk()->assertJsonPath('data.timezone', 'Europe/Bratislava');
        $this->getJson("/api/stores/{$store->id}/settings")->assertOk()->assertJsonPath('data.timezone', 'Europe/Bratislava');
        $this->assertDatabaseHas('stores', ['id' => $store->id, 'timezone' => 'Europe/Bratislava']);
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request->hasHeader('Authorization', 'Bearer merchant-key'));
    }

    public function test_local_timezone_is_authoritative_even_if_a_provider_reports_another_zone(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $store = Store::factory()->create([
            'user_id' => $user->id, 'btcpay_store_id' => 'store-1', 'timezone' => 'Pacific/Chatham',
        ]);
        $this->fakeStoreGet('store-1', ['id' => 'store-1', 'timeZone' => 'UTC']);
        $this->actingAs($user)->getJson("/api/stores/{$store->id}/settings")->assertOk()
            ->assertJsonPath('data.timezone', 'Pacific/Chatham');
        $this->assertDatabaseHas('stores', ['id' => $store->id, 'timezone' => 'Pacific/Chatham']);
    }

    public function test_user_cannot_get_store_settings_for_other_users_store(): void
    {
        $owner = User::factory()->create(['btcpay_api_key' => 'key']);
        $other = User::factory()->create();
        $store = Store::factory()->create(['user_id' => $owner->id, 'btcpay_store_id' => 'store-1']);
        $this->fakeStoreGet('store-1', ['id' => 'store-1', 'defaultCurrency' => 'EUR', 'timeZone' => 'UTC']);

        $response = $this->actingAs($other)->getJson("/api/stores/{$store->id}/settings");

        $response->assertStatus(403);
    }

    public function test_store_settings_returns_500_when_user_has_no_btcpay_api_key(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => null]);
        $store = Store::factory()->create(['user_id' => $user->id, 'btcpay_store_id' => 'store-1']);

        $response = $this->actingAs($user)->getJson("/api/stores/{$store->id}/settings");

        $response->assertStatus(500)
            ->assertJsonPath('message', 'BTCPay API key not configured. Please contact support.');
    }

    public function test_user_can_update_store_settings_for_own_store(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $store = Store::factory()->create([
            'user_id' => $user->id,
            'btcpay_store_id' => 'store-1',
            'name' => 'Old Name',
        ]);
        $this->fakeStoreGet('store-1', [
            'id' => 'store-1',
            'name' => 'Old Name',
            'defaultCurrency' => 'EUR',
            'timeZone' => 'Europe/Vienna',
            'preferredExchange' => 'kraken',
        ]);

        $response = $this->actingAs($user)->putJson("/api/stores/{$store->id}/settings", [
            'name' => 'Updated Store Name',
            'default_currency' => 'USD',
            'timezone' => 'America/New_York',
            'preferred_exchange' => 'binance',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Updated Store Name')
            ->assertJsonPath('data.default_currency', 'USD')
            ->assertJsonPath('data.timezone', 'America/New_York')
            ->assertJsonPath('data.preferred_exchange', 'binance')
            ->assertJsonPath('message', 'Store settings updated successfully');
        $store->refresh();
        $this->assertSame('Updated Store Name', $store->name);
    }

    public function test_store_settings_update_validates_required_fields(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $store = Store::factory()->create(['user_id' => $user->id, 'btcpay_store_id' => 'store-1']);
        $this->fakeStoreGet('store-1', ['id' => 'store-1', 'defaultCurrency' => 'EUR', 'timeZone' => 'UTC']);

        $response = $this->actingAs($user)->putJson("/api/stores/{$store->id}/settings", [
            'name' => '',
            'default_currency' => '',
            'timezone' => 'Invalid/Timezone',
        ]);

        $response->assertStatus(422);
    }

    public function test_user_cannot_update_store_settings_for_other_users_store(): void
    {
        $owner = User::factory()->create(['btcpay_api_key' => 'key']);
        $other = User::factory()->create();
        $store = Store::factory()->create(['user_id' => $owner->id, 'btcpay_store_id' => 'store-1']);
        $this->fakeStoreGet('store-1', ['id' => 'store-1', 'defaultCurrency' => 'EUR', 'timeZone' => 'UTC']);

        $response = $this->actingAs($other)->putJson("/api/stores/{$store->id}/settings", [
            'name' => 'Hacked Name',
            'default_currency' => 'EUR',
            'timezone' => 'Europe/Vienna',
        ]);

        $response->assertStatus(403);
    }

    public function test_settings_report_whether_the_host_still_configures_checkout_language(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $store = Store::factory()->create(['user_id' => $user->id, 'btcpay_store_id' => 'store-1']);

        // Hosts before BTCPay 2.5.0 always return payJoinEnabled; defaultLang is omitted while unset.
        $btcpayStore = ['id' => 'store-1', 'payJoinEnabled' => false, 'autoDetectLanguage' => true, 'defaultLang' => 'sk-SK'];
        $this->fakeChangingStore('store-1', $btcpayStore);
        $this->actingAs($user)->getJson("/api/stores/{$store->id}/settings")->assertOk()
            ->assertJsonPath('data.capabilities.checkout_language', true)
            ->assertJsonPath('data.default_lang', 'sk-SK')
            ->assertJsonPath('data.auto_detect_language', true);

        $btcpayStore = ['id' => 'store-1', 'payJoinEnabled' => false];
        $this->getJson("/api/stores/{$store->id}/settings")->assertOk()
            ->assertJsonPath('data.capabilities.checkout_language', true);

        // BTCPay 2.5.0 removed the three fields from the store API.
        $btcpayStore = ['id' => 'store-1', 'speedPolicy' => 'MediumSpeed', 'publicInvoiceExpiration' => null];
        $this->getJson("/api/stores/{$store->id}/settings")->assertOk()
            ->assertJsonPath('data.capabilities.checkout_language', false)
            ->assertJsonPath('data.speed_policy', 'MediumSpeed');
    }

    public function test_settings_are_always_read_fresh_from_btcpay(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $store = Store::factory()->create(['user_id' => $user->id, 'btcpay_store_id' => 'store-1']);

        $btcpayStore = ['id' => 'store-1', 'speedPolicy' => 'LowSpeed'];
        $this->fakeChangingStore('store-1', $btcpayStore);
        $this->actingAs($user)->getJson("/api/stores/{$store->id}/settings")->assertJsonPath('data.speed_policy', 'LowSpeed');
        $btcpayStore['speedPolicy'] = 'MediumSpeed';
        $this->getJson("/api/stores/{$store->id}/settings")->assertJsonPath('data.speed_policy', 'MediumSpeed');
    }

    public function test_update_keeps_public_link_lifetimes_btcpay_250_would_otherwise_reset(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $store = Store::factory()->create(['user_id' => $user->id, 'btcpay_store_id' => 'store-1']);
        $this->fakeStoreGet('store-1', [
            'id' => 'store-1',
            'publicInvoiceExpiration' => 7,
            'receipt' => ['enabled' => true, 'showQR' => true, 'showPayments' => true, 'publicReceiptExpiration' => 0],
        ]);

        $this->actingAs($user)->putJson("/api/stores/{$store->id}/settings", [
            'name' => 'Store', 'default_currency' => 'EUR', 'timezone' => 'UTC',
            'default_lang' => 'sk-SK', 'auto_detect_language' => true, 'pay_join_enabled' => true,
        ])->assertOk()
            ->assertJsonPath('data.capabilities.checkout_language', false)
            ->assertJsonPath('data.default_lang', 'en')
            ->assertJsonPath('data.auto_detect_language', false)
            ->assertJsonPath('data.pay_join_enabled', false);
        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && $request['publicInvoiceExpiration'] === 7
            && $request['receipt'] === ['publicReceiptExpiration' => 0]);

        // The receipt toggles Satflux edits travel together with the kept lifetime.
        $this->putJson("/api/stores/{$store->id}/settings", [
            'name' => 'Store', 'default_currency' => 'EUR', 'timezone' => 'UTC',
            'receipt' => ['enabled' => true, 'show_qr' => false, 'show_payments' => true],
        ])->assertOk();
        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && $request['publicInvoiceExpiration'] === 7
            && $request['receipt'] === ['enabled' => true, 'showQR' => false, 'showPayments' => true, 'publicReceiptExpiration' => 0]);
    }

    public function test_update_on_a_host_before_btcpay_250_sends_the_payload_unchanged(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $store = Store::factory()->create(['user_id' => $user->id, 'btcpay_store_id' => 'store-1']);
        $this->fakeStoreGet('store-1', [
            'id' => 'store-1', 'payJoinEnabled' => false, 'autoDetectLanguage' => false, 'defaultLang' => 'en',
            'receipt' => ['enabled' => true, 'showQR' => true, 'showPayments' => true],
        ]);

        $this->actingAs($user)->putJson("/api/stores/{$store->id}/settings", [
            'name' => 'Store', 'default_currency' => 'EUR', 'timezone' => 'UTC',
            'default_lang' => 'sk-SK', 'auto_detect_language' => true,
        ])->assertOk()
            ->assertJsonPath('data.capabilities.checkout_language', true)
            ->assertJsonPath('data.default_lang', 'sk-SK')
            ->assertJsonPath('data.auto_detect_language', true);
        Http::assertSent(function ($request) {
            if ($request->method() !== 'PUT') {
                return false;
            }
            $payload = $request->data();

            return $payload['defaultLang'] === 'sk-SK' && $payload['autoDetectLanguage'] === true
                && ! array_key_exists('publicInvoiceExpiration', $payload) && ! array_key_exists('receipt', $payload);
        });
    }

    public function test_speed_policy_accepts_every_btcpay_confirmation_policy(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $store = Store::factory()->create(['user_id' => $user->id, 'btcpay_store_id' => 'store-1']);
        $this->fakeStoreGet('store-1', ['id' => 'store-1']);
        $settings = ['name' => 'Store', 'default_currency' => 'EUR', 'timezone' => 'UTC'];

        foreach (['MediumSpeed', 'LowMediumSpeed', 'LowSpeed', 'HighSpeed'] as $policy) {
            $this->actingAs($user)->putJson("/api/stores/{$store->id}/settings", $settings + ['speed_policy' => $policy])
                ->assertOk()->assertJsonPath('data.speed_policy', $policy);
            Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request['speedPolicy'] === $policy);
        }

        $this->putJson("/api/stores/{$store->id}/settings", $settings + ['speed_policy' => 'InstantSpeed'])
            ->assertUnprocessable()->assertJsonValidationErrors('speed_policy');
    }

    public function test_website_rejects_non_http_and_relative_urls_before_btcpay_calls(): void
    {
        $user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $store = Store::factory()->create(['user_id' => $user->id]);
        foreach (['ftp://example.com', 'javascript:alert(1)', '/relative', '//example.com'] as $website) {
            $this->actingAs($user)->putJson("/api/stores/{$store->id}/settings", [
                'name' => 'Store', 'website' => $website,
            ])->assertUnprocessable()->assertJsonValidationErrors('website');
        }
        Http::assertNothingSent();
    }
}
