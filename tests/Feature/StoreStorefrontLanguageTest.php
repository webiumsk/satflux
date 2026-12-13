<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Services\BtcPay\BtcPayClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Storefront language of a store on BTCPay 2.5.0+, set through the
 * Store Language API plugin (GET/PUT /api/v1/stores/{id}/plugins/store-language).
 */
class StoreStorefrontLanguageTest extends TestCase
{
    use RefreshDatabase;

    private const STORE_URL = 'https://btcpay.test/api/v1/stores/store-1';

    private const LANGUAGE_URL = self::STORE_URL.'/plugins/store-language';

    private const SETTINGS = ['name' => 'Store', 'default_currency' => 'EUR', 'timezone' => 'UTC'];

    /** A BTCPay 2.5.0 store: none of the legacy checkout-language fields. */
    private const STORE_250 = ['id' => 'store-1', 'speedPolicy' => 'MediumSpeed'];

    private User $user;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.btcpay.base_url' => 'https://btcpay.test']);
        $this->app->forgetInstance(BtcPayClient::class);
        Cache::flush();

        $this->user = User::factory()->create(['btcpay_api_key' => 'merchant-key']);
        $this->store = Store::factory()->create(['user_id' => $this->user->id, 'btcpay_store_id' => 'store-1']);
    }

    /**
     * Fake a host. $plugin is the stored language state, or null for a host without the plugin.
     *
     * @param  array<string, mixed>  $btcpayStore
     * @param  array<string, mixed>|null  $plugin
     */
    private function fakeHost(array $btcpayStore, ?array &$plugin): void
    {
        Http::fake(function ($request) use ($btcpayStore, &$plugin) {
            $url = (string) $request->url();
            if ($url === self::STORE_URL) {
                return Http::response($btcpayStore, 200);
            }
            if ($url !== self::LANGUAGE_URL || $plugin === null) {
                return Http::response([], 404);
            }
            if ($request->method() === 'PUT') {
                $requested = $request['language'];
                $installed = array_column($plugin['languages'], 'name');
                if ($requested !== null && ! in_array($requested, $installed, true)) {
                    return Http::response([
                        'code' => 'language-not-installed',
                        'message' => 'The selected language is not installed on this server.',
                    ], 422);
                }
                $plugin['language'] = $requested;
            }

            return Http::response($plugin, 200);
        });
    }

    /** @return array<string, mixed> */
    private function pluginState(?string $language = null): array
    {
        return [
            'language' => $language,
            'serverLanguage' => 'English',
            'languages' => [
                ['name' => 'English', 'code' => 'en', 'rtl' => false],
                ['name' => 'Slovak', 'code' => 'sk-SK', 'rtl' => false],
            ],
        ];
    }

    private function settingsUrl(): string
    {
        return "/api/stores/{$this->store->id}/settings";
    }

    public function test_settings_report_the_store_language_and_the_installed_translations(): void
    {
        $plugin = $this->pluginState('Slovak');
        $this->fakeHost(self::STORE_250, $plugin);

        $this->actingAs($this->user)->getJson($this->settingsUrl())->assertOk()
            ->assertJsonPath('data.capabilities.checkout_language', false)
            ->assertJsonPath('data.capabilities.storefront_language', true)
            ->assertJsonPath('data.storefront_language', 'Slovak')
            ->assertJsonPath('data.storefront_server_language', 'English')
            ->assertJsonPath('data.storefront_languages', [
                ['name' => 'English', 'code' => 'en'],
                ['name' => 'Slovak', 'code' => 'sk-SK'],
            ]);

        Http::assertSent(fn ($request) => (string) $request->url() === self::LANGUAGE_URL
            && $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer merchant-key'));
    }

    public function test_a_host_without_the_plugin_leaves_the_language_to_the_administrator(): void
    {
        $plugin = null;
        $this->fakeHost(self::STORE_250, $plugin);

        $this->actingAs($this->user)->getJson($this->settingsUrl())->assertOk()
            ->assertJsonPath('data.capabilities.storefront_language', false)
            ->assertJsonPath('data.storefront_language', null)
            ->assertJsonPath('data.storefront_languages', []);
    }

    public function test_a_failing_plugin_does_not_take_the_settings_page_down(): void
    {
        Http::fake(fn ($request) => (string) $request->url() === self::STORE_URL
            ? Http::response(self::STORE_250, 200)
            : Http::response(['message' => 'boom'], 500));

        $this->actingAs($this->user)->getJson($this->settingsUrl())->assertOk()
            ->assertJsonPath('data.capabilities.storefront_language', false)
            ->assertJsonPath('data.speed_policy', 'MediumSpeed');
    }

    public function test_a_host_before_btcpay_250_is_never_asked_for_a_storefront_language(): void
    {
        $plugin = $this->pluginState('Slovak');
        $this->fakeHost(['id' => 'store-1', 'payJoinEnabled' => false, 'defaultLang' => 'sk-SK'], $plugin);

        $this->actingAs($this->user)->getJson($this->settingsUrl())->assertOk()
            ->assertJsonPath('data.capabilities.checkout_language', true)
            ->assertJsonPath('data.capabilities.storefront_language', false)
            ->assertJsonPath('data.storefront_language', null);

        Http::assertNotSent(fn ($request) => (string) $request->url() === self::LANGUAGE_URL);
    }

    public function test_update_saves_the_language_with_the_merchant_key_before_the_store(): void
    {
        $plugin = $this->pluginState();
        $this->fakeHost(self::STORE_250, $plugin);

        $this->actingAs($this->user)
            ->putJson($this->settingsUrl(), self::SETTINGS + ['storefront_language' => ' Slovak '])
            ->assertOk()
            ->assertJsonPath('data.capabilities.storefront_language', true)
            ->assertJsonPath('data.storefront_language', 'Slovak')
            ->assertJsonPath('data.storefront_languages.1.name', 'Slovak');

        $this->assertSame('Slovak', $plugin['language']);
        // The store update reads the store first; the language must precede both.
        $sent = Http::recorded()->map(fn ($pair) => $pair[0]->method().' '.$pair[0]->url())->all();
        $this->assertSame('PUT '.self::LANGUAGE_URL, $sent[0]);
        $this->assertContains('PUT '.self::STORE_URL, $sent);
        Http::assertSent(fn ($request) => (string) $request->url() === self::LANGUAGE_URL
            && $request->hasHeader('Authorization', 'Bearer merchant-key')
            && $request['language'] === 'Slovak');
    }

    public function test_an_empty_language_returns_the_store_to_the_server_language(): void
    {
        foreach (['', null, '   '] as $empty) {
            $plugin = $this->pluginState('Slovak');
            $this->fakeHost(self::STORE_250, $plugin);

            $this->actingAs($this->user)
                ->putJson($this->settingsUrl(), self::SETTINGS + ['storefront_language' => $empty])
                ->assertOk()
                ->assertJsonPath('data.storefront_language', null);

            $this->assertNull($plugin['language']);
            Http::assertSent(fn ($request) => (string) $request->url() === self::LANGUAGE_URL
                && $request->method() === 'PUT'
                && array_key_exists('language', $request->data())
                && $request['language'] === null);
        }
    }

    public function test_update_without_the_field_leaves_the_language_alone(): void
    {
        $plugin = $this->pluginState('Slovak');
        $this->fakeHost(self::STORE_250, $plugin);

        $this->actingAs($this->user)->putJson($this->settingsUrl(), self::SETTINGS)
            ->assertOk()
            ->assertJsonPath('data.capabilities.storefront_language', true)
            ->assertJsonPath('data.storefront_language', 'Slovak');

        $this->assertSame('Slovak', $plugin['language']);
        Http::assertNotSent(fn ($request) => (string) $request->url() === self::LANGUAGE_URL
            && $request->method() === 'PUT');
    }

    public function test_a_language_the_host_does_not_have_saves_nothing(): void
    {
        $plugin = $this->pluginState('Slovak');
        $this->fakeHost(self::STORE_250, $plugin);

        $this->actingAs($this->user)
            ->putJson($this->settingsUrl(), ['name' => 'Renamed'] + self::SETTINGS + ['storefront_language' => 'Klingon'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['storefront_language' => 'not installed']);

        $this->assertSame('Slovak', $plugin['language']);
        Http::assertNotSent(fn ($request) => (string) $request->url() === self::STORE_URL);
        $this->assertNotSame('Renamed', $this->store->fresh()->name);
    }

    public function test_a_language_sent_to_a_host_without_the_plugin_is_refused(): void
    {
        $plugin = null;
        $this->fakeHost(self::STORE_250, $plugin);

        $this->actingAs($this->user)
            ->putJson($this->settingsUrl(), self::SETTINGS + ['storefront_language' => 'Slovak'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('storefront_language');

        Http::assertNotSent(fn ($request) => (string) $request->url() === self::STORE_URL);
    }

    public function test_an_empty_language_does_not_block_a_save_on_a_host_without_the_plugin(): void
    {
        $plugin = null;
        $this->fakeHost(self::STORE_250, $plugin);

        $this->actingAs($this->user)
            ->putJson($this->settingsUrl(), ['name' => 'Renamed'] + self::SETTINGS + ['storefront_language' => null])
            ->assertOk()
            ->assertJsonPath('data.capabilities.storefront_language', false)
            ->assertJsonPath('data.storefront_language', null);

        $this->assertSame('Renamed', $this->store->fresh()->name);
    }

    public function test_the_language_is_validated_before_any_btcpay_call(): void
    {
        $plugin = $this->pluginState();
        $this->fakeHost(self::STORE_250, $plugin);

        foreach ([str_repeat('a', 101), ['Slovak'], 5] as $invalid) {
            $this->actingAs($this->user)
                ->putJson($this->settingsUrl(), self::SETTINGS + ['storefront_language' => $invalid])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('storefront_language');
        }
        Http::assertNothingSent();
    }

    public function test_another_users_store_language_cannot_be_read_or_changed(): void
    {
        $plugin = $this->pluginState('Slovak');
        $this->fakeHost(self::STORE_250, $plugin);
        $stranger = User::factory()->create(['btcpay_api_key' => 'stranger-key']);

        $this->actingAs($stranger)->getJson($this->settingsUrl())->assertForbidden();
        $this->putJson($this->settingsUrl(), self::SETTINGS + ['storefront_language' => 'English'])->assertForbidden();

        $this->assertSame('Slovak', $plugin['language']);
        Http::assertNothingSent();
    }
}
