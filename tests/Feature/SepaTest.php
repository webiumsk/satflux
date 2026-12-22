<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * SEPA Instant QR management proxy. The routes are deliberately open to
 * every role including guest accounts (no guest.restrict, no plan gate) -
 * accepting SEPA payments is a core free feature for the cashless mandate.
 */
class SepaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.btcpay.base_url' => 'https://btcpay.test']);

        $this->user = User::factory()->create();
        $this->store = Store::factory()->create(['user_id' => $this->user->id]);
        Sanctum::actingAs($this->user);
    }

    private function pluginBase(): string
    {
        return "https://btcpay.test/api/v1/stores/{$this->store->btcpay_store_id}/plugins/sepa-instant-qr";
    }

    private function settingsBody(array $overrides = []): array
    {
        return array_merge([
            'configured' => true,
            'enabled' => true,
            'countryProfile' => 'SK',
            'iban' => 'SK6807200002891987426353',
            'beneficiary' => 'My Company s.r.o.',
            'bic' => null,
            'message' => null,
            'confirmationBackend' => 'manual',
            'skQrVariant' => 'payme',
            'amountTolerance' => 0,
            'nopEnvironment' => 'INT',
            'nopCertSet' => false,
            'fioTokenSet' => false,
            'checkoutConfirmEnabled' => false,
            'nopVatsk' => null,
            'nopPokladnica' => null,
        ], $overrides);
    }

    public function test_get_settings_proxies_the_plugin_response(): void
    {
        Http::fake([
            $this->pluginBase().'/settings' => Http::response($this->settingsBody()),
        ]);

        $response = $this->getJson("/api/stores/{$this->store->id}/sepa/settings");

        $response->assertOk();
        $response->assertJsonPath('data.iban', 'SK6807200002891987426353');
        $response->assertJsonPath('data.skQrVariant', 'payme');
    }

    public function test_update_settings_maps_snake_case_to_plugin_payload(): void
    {
        Http::fake([
            $this->pluginBase().'/settings' => Http::response($this->settingsBody(['skQrVariant' => 'bysquare'])),
        ]);

        $response = $this->putJson("/api/stores/{$this->store->id}/sepa/settings", [
            'enabled' => true,
            'country_profile' => 'SK',
            'iban' => 'SK68 0720 0002 8919 8742 6353',
            'beneficiary' => 'My Company s.r.o.',
            'bic' => null,
            'message' => 'Kiosk 1',
            'confirmation_backend' => 'manual',
            'sk_qr_variant' => 'bysquare',
            'checkout_confirm_enabled' => true,
            'amount_tolerance' => 0.05,
            'nop_environment' => 'PROD',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.skQrVariant', 'bysquare');
        Http::assertSent(function (Request $request) {
            return $request->method() === 'PUT'
                && str_ends_with((string) $request->url(), '/plugins/sepa-instant-qr/settings')
                && $request->data()['countryProfile'] === 'SK'
                && $request->data()['skQrVariant'] === 'bysquare'
                && $request->data()['amountTolerance'] === 0.05
                && $request->data()['nopEnvironment'] === 'PROD'
                && $request->data()['checkoutConfirmEnabled'] === true
                && $request->data()['message'] === 'Kiosk 1';
        });
    }

    public function test_update_settings_validates_locally_before_calling_btcpay(): void
    {
        Http::fake();

        $response = $this->putJson("/api/stores/{$this->store->id}/sepa/settings", [
            'enabled' => true,
            'country_profile' => 'XX',
            'iban' => 'SK6807200002891987426353',
            'beneficiary' => 'My Company s.r.o.',
            'confirmation_backend' => 'nope',
            'sk_qr_variant' => 'payme',
            'amount_tolerance' => 0,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['country_profile', 'confirmation_backend']);
        Http::assertNothingSent();
    }

    public function test_certificate_upload_relays_pfx_as_base64(): void
    {
        Http::fake([
            $this->pluginBase().'/certificate' => Http::response($this->settingsBody([
                'nopCertSet' => true,
                'nopVatsk' => 'VATSK-1234567890',
                'nopPokladnica' => '88812345678900001',
            ])),
        ]);

        $pfx = UploadedFile::fake()->createWithContent('cert.p12', 'binary-pfx-bytes');

        $response = $this->post("/api/stores/{$this->store->id}/sepa/certificate", [
            'pfx_file' => $pfx,
            'pfx_password' => 'secret',
            'nop_environment' => 'INT',
        ], ['Accept' => 'application/json']);

        $response->assertOk();
        $response->assertJsonPath('data.nopVatsk', 'VATSK-1234567890');
        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && str_ends_with((string) $request->url(), '/plugins/sepa-instant-qr/certificate')
                && $request->data()['pfxBase64'] === base64_encode('binary-pfx-bytes')
                && $request->data()['pfxPassword'] === 'secret'
                && $request->data()['nopEnvironment'] === 'INT';
        });
    }

    public function test_certificate_upload_requires_files(): void
    {
        Http::fake();

        $response = $this->postJson("/api/stores/{$this->store->id}/sepa/certificate", [
            'nop_environment' => 'INT',
        ]);

        $response->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_certificate_delete_proxies(): void
    {
        Http::fake([
            $this->pluginBase().'/certificate' => Http::response($this->settingsBody()),
        ]);

        $response = $this->deleteJson("/api/stores/{$this->store->id}/sepa/certificate");

        $response->assertOk();
        $response->assertJsonPath('data.nopCertSet', false);
    }

    public function test_backend_test_returns_result(): void
    {
        Http::fake([
            $this->pluginBase().'/test' => Http::response(['ok' => true, 'message' => 'INT status OK']),
        ]);

        $response = $this->postJson("/api/stores/{$this->store->id}/sepa/test");

        $response->assertOk();
        $response->assertJsonPath('data.ok', true);
        $response->assertJsonPath('data.message', 'INT status OK');
    }

    public function test_payment_requests_pass_state_filter(): void
    {
        Http::fake([
            $this->pluginBase().'/payment-requests*' => Http::response([[
                'reference' => 'QR-ab29e346f1d841c8a95a63d857490818',
                'invoiceId' => 'inv1',
                'state' => 'PENDING',
                'amountDue' => 12.5,
                'currency' => 'EUR',
                'createdAt' => '2026-07-31T10:00:00+00:00',
                'reviewReason' => null,
            ]]),
        ]);

        $response = $this->getJson("/api/stores/{$this->store->id}/sepa/payment-requests?state=pending");

        $response->assertOk();
        $response->assertJsonPath('data.0.state', 'PENDING');
        Http::assertSent(fn (Request $request) => str_contains((string) $request->url(), 'state=pending'));
    }

    public function test_nop_history_proxies_the_public_nop_timeline(): void
    {
        $reference = 'QR-ab29e346f1d841c8a95a63d857490818';
        Http::fake([
            $this->pluginBase().'/payment-requests/'.$reference.'/nop-history' => Http::response([
                'reference' => $reference,
                'status' => 'found',
                'environment' => 'PROD',
                'message' => null,
                'createdAt' => '2026-09-16T08:00:00+00:00',
                'indexedAt' => '2026-09-16T08:01:10+00:00',
                'matchedAt' => null,
                'organizationName' => 'Kaviaren s.r.o.',
                'amount' => 12.5,
                'currency' => 'EUR',
            ]),
        ]);

        $response = $this->getJson("/api/stores/{$this->store->id}/sepa/payment-requests/{$reference}/nop-history");

        $response->assertOk();
        $response->assertJsonPath('data.status', 'found');
        $response->assertJsonPath('data.amount', 12.5);
        $response->assertJsonPath('data.organizationName', 'Kaviaren s.r.o.');
    }

    public function test_nop_history_rejects_non_nop_references_without_calling_btcpay(): void
    {
        Http::fake();

        $response = $this->getJson("/api/stores/{$this->store->id}/sepa/payment-requests/1234567890/nop-history");

        $response->assertOk();
        $response->assertJsonPath('data.status', 'invalid_id');
        Http::assertNothingSent();
    }

    public function test_nop_history_is_owner_scoped(): void
    {
        Http::fake();
        $otherStore = Store::factory()->create();

        $this->getJson("/api/stores/{$otherStore->id}/sepa/payment-requests/QR-ab29e346f1d841c8a95a63d857490818/nop-history")
            ->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_confirm_payment_request_proxies(): void
    {
        $reference = 'QR-ab29e346f1d841c8a95a63d857490818';
        Http::fake([
            $this->pluginBase().'/payment-requests/'.$reference.'/confirm' => Http::response(['outcome' => 'settled']),
        ]);

        $response = $this->postJson("/api/stores/{$this->store->id}/sepa/payment-requests/{$reference}/confirm");

        $response->assertOk();
        $response->assertJsonPath('data.outcome', 'settled');
    }

    public function test_status_reports_missing_plugin_as_unavailable(): void
    {
        Http::fake([
            $this->pluginBase().'/settings' => Http::response(['message' => 'not found'], 404),
        ]);

        $response = $this->getJson("/api/stores/{$this->store->id}/sepa/status?refresh=1");

        $response->assertOk();
        $response->assertJsonPath('data.available', false);
    }

    public function test_status_propagates_upstream_server_errors(): void
    {
        Http::fake([
            $this->pluginBase().'/settings' => Http::response(['message' => 'boom'], 500),
        ]);

        $response = $this->getJson("/api/stores/{$this->store->id}/sepa/status?refresh=1");

        $response->assertStatus(500);
    }

    public function test_status_reuses_the_cached_probe(): void
    {
        Http::fake([
            $this->pluginBase().'/settings' => Http::response($this->settingsBody()),
        ]);

        $this->getJson("/api/stores/{$this->store->id}/sepa/status")
            ->assertOk()
            ->assertJsonPath('data.available', true);
        $this->getJson("/api/stores/{$this->store->id}/sepa/status")
            ->assertOk()
            ->assertJsonPath('data.available', true);

        Http::assertSentCount(1);
    }

    public function test_fio_token_set_relays_trimmed_token(): void
    {
        Http::fake([
            $this->pluginBase().'/fio-token' => Http::response($this->settingsBody(['fioTokenSet' => true])),
        ]);

        $token = str_repeat('a', 64);
        $response = $this->postJson("/api/stores/{$this->store->id}/sepa/fio-token", [
            'token' => "  {$token}  ",
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.fioTokenSet', true);
        Http::assertSent(function (Request $request) use ($token) {
            return $request->method() === 'POST'
                && str_ends_with((string) $request->url(), '/plugins/sepa-instant-qr/fio-token')
                && $request->data()['token'] === $token;
        });
    }

    public function test_fio_token_requires_a_value(): void
    {
        Http::fake();

        $this->postJson("/api/stores/{$this->store->id}/sepa/fio-token", [])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_fio_token_rejects_invalid_lengths_locally(): void
    {
        Http::fake();

        foreach (['   ', str_repeat('a', 63), str_repeat('a', 65)] as $invalid) {
            $this->postJson("/api/stores/{$this->store->id}/sepa/fio-token", [
                'token' => $invalid,
            ])->assertStatus(422);
        }

        Http::assertNothingSent();
    }

    public function test_fio_token_clear_proxies(): void
    {
        Http::fake([
            $this->pluginBase().'/fio-token' => Http::response($this->settingsBody(['confirmationBackend' => 'manual'])),
        ]);

        $response = $this->deleteJson("/api/stores/{$this->store->id}/sepa/fio-token");

        $response->assertOk();
        $response->assertJsonPath('data.confirmationBackend', 'manual');
    }

    public function test_fio_backend_is_a_valid_option(): void
    {
        Http::fake([
            $this->pluginBase().'/settings' => Http::response($this->settingsBody(['confirmationBackend' => 'fio'])),
        ]);

        $response = $this->putJson("/api/stores/{$this->store->id}/sepa/settings", [
            'enabled' => true,
            'country_profile' => 'SK',
            'iban' => 'SK6807200002891987426353',
            'beneficiary' => 'My Company s.r.o.',
            'confirmation_backend' => 'fio',
            'sk_qr_variant' => 'payme',
            'amount_tolerance' => 0,
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.confirmationBackend', 'fio');
    }

    public function test_guest_accounts_have_full_access(): void
    {
        $guest = User::factory()->guest()->create();
        $guestStore = Store::factory()->create(['user_id' => $guest->id]);
        Sanctum::actingAs($guest);

        Http::fake([
            "https://btcpay.test/api/v1/stores/{$guestStore->btcpay_store_id}/plugins/sepa-instant-qr/settings" => Http::response($this->settingsBody()),
        ]);

        $this->getJson("/api/stores/{$guestStore->id}/sepa/settings")->assertOk();
        $this->putJson("/api/stores/{$guestStore->id}/sepa/settings", [
            'enabled' => false,
            'country_profile' => 'SK',
            'iban' => 'SK6807200002891987426353',
            'beneficiary' => 'Guest s.r.o.',
            'confirmation_backend' => 'manual',
            'sk_qr_variant' => 'payme',
            'amount_tolerance' => 0,
        ])->assertOk();
    }

    public function test_foreign_store_is_rejected(): void
    {
        $other = User::factory()->create();
        $foreignStore = Store::factory()->create(['user_id' => $other->id]);

        Http::fake();

        $response = $this->getJson("/api/stores/{$foreignStore->id}/sepa/settings");

        $response->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_revolut_credentials_set_and_clear_proxy(): void
    {
        Http::fake([
            $this->pluginBase().'/revolut/credentials' => Http::sequence()
                ->push($this->settingsBody([
                    'revolutEnvironment' => 'SANDBOX',
                    'revolutApiKeySet' => true,
                ]))
                ->push($this->settingsBody([
                    'confirmationBackend' => 'manual',
                    'revolutApiKeySet' => false,
                ])),
        ]);

        $this->postJson("/api/stores/{$this->store->id}/sepa/revolut/credentials", [
            'api_key' => '  rev_synthetic_key_12345  ',
            'environment' => 'SANDBOX',
        ])->assertOk()
            ->assertJsonPath('data.revolutApiKeySet', true)
            ->assertJsonPath('data.revolutEnvironment', 'SANDBOX');

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && str_ends_with((string) $request->url(), '/plugins/sepa-instant-qr/revolut/credentials')
                && $request->data()['apiKey'] === 'rev_synthetic_key_12345'
                && $request->data()['environment'] === 'SANDBOX';
        });

        $this->deleteJson("/api/stores/{$this->store->id}/sepa/revolut/credentials")
            ->assertOk()
            ->assertJsonPath('data.revolutApiKeySet', false);
    }

    public function test_revolut_signing_key_generate_and_webhook_registration_use_public_url(): void
    {
        config(['services.btcpay.public_url' => 'https://satflux.org']);

        Http::fake([
            $this->pluginBase().'/revolut/signing-key/generate' => Http::response($this->settingsBody([
                'revolutSigningKeySet' => true,
                'revolutPublicKeyPem' => "-----BEGIN PUBLIC KEY-----\nTEST\n-----END PUBLIC KEY-----",
            ])),
            $this->pluginBase().'/revolut/webhook/register' => Http::response($this->settingsBody([
                'revolutWebhookRegistered' => true,
                'revolutWebhookPath' => '/plugins/sepa-instant-qr/webhooks/revolut/tok123',
                'revolutWebhookUrl' => null,
            ])),
            $this->pluginBase().'/revolut/webhook/secret' => Http::response($this->settingsBody([
                'revolutWebhookRegistered' => true,
                'revolutWebhookPath' => '/plugins/sepa-instant-qr/webhooks/revolut/tok123',
            ])),
            $this->pluginBase().'/revolut/webhook' => Http::response($this->settingsBody([
                'revolutWebhookRegistered' => false,
                'revolutWebhookPath' => null,
            ])),
        ]);

        $this->postJson("/api/stores/{$this->store->id}/sepa/revolut/signing-key/generate")
            ->assertOk()
            ->assertJsonPath('data.revolutSigningKeySet', true);

        $this->postJson("/api/stores/{$this->store->id}/sepa/revolut/webhook/register")
            ->assertOk()
            ->assertJsonPath('data.revolutWebhookRegistered', true)
            ->assertJsonPath('data.revolutWebhookUrl', 'https://satflux.org/plugins/sepa-instant-qr/webhooks/revolut/tok123');

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && str_ends_with((string) $request->url(), '/plugins/sepa-instant-qr/revolut/webhook/register')
                && ($request->data()['publicBaseUrl'] ?? null) === 'https://satflux.org';
        });

        $this->postJson("/api/stores/{$this->store->id}/sepa/revolut/webhook/secret", [
            'signing_secret' => 'whsec_synthetic_123456',
        ])->assertOk()
            ->assertJsonPath('data.revolutWebhookUrl', 'https://satflux.org/plugins/sepa-instant-qr/webhooks/revolut/tok123');

        $this->deleteJson("/api/stores/{$this->store->id}/sepa/revolut/webhook")
            ->assertOk()
            ->assertJsonPath('data.revolutWebhookRegistered', false);
    }

    public function test_revolut_backend_is_valid_and_foreign_store_revolut_routes_are_forbidden(): void
    {
        Http::fake([
            $this->pluginBase().'/settings' => Http::response($this->settingsBody([
                'confirmationBackend' => 'revolut',
                'revolutEnvironment' => 'PROD',
            ])),
        ]);

        $this->putJson("/api/stores/{$this->store->id}/sepa/settings", [
            'enabled' => true,
            'country_profile' => 'EU',
            'iban' => 'LT601010012345678901',
            'beneficiary' => 'My Company s.r.o.',
            'confirmation_backend' => 'revolut',
            'sk_qr_variant' => 'payme',
            'amount_tolerance' => 0,
            'revolut_environment' => 'PROD',
        ])->assertOk()
            ->assertJsonPath('data.confirmationBackend', 'revolut');

        $other = User::factory()->create();
        $foreignStore = Store::factory()->create(['user_id' => $other->id]);

        $this->postJson("/api/stores/{$foreignStore->id}/sepa/revolut/credentials", [
            'api_key' => 'rev_synthetic_key_12345',
        ])->assertForbidden();
        $this->deleteJson("/api/stores/{$foreignStore->id}/sepa/revolut/credentials")->assertForbidden();
        $this->postJson("/api/stores/{$foreignStore->id}/sepa/revolut/signing-key/generate")->assertForbidden();
        $this->postJson("/api/stores/{$foreignStore->id}/sepa/revolut/webhook/register")->assertForbidden();
        $this->postJson("/api/stores/{$foreignStore->id}/sepa/revolut/webhook/secret", [
            'signing_secret' => 'whsec_synthetic_123456',
        ])->assertForbidden();
        $this->deleteJson("/api/stores/{$foreignStore->id}/sepa/revolut/webhook")->assertForbidden();
    }

    public function test_revolut_endpoints_validate_inputs_and_send_object_when_public_url_empty(): void
    {
        config(['services.btcpay.public_url' => '']);
        Http::fake([
            $this->pluginBase().'/revolut/webhook/register' => Http::response($this->settingsBody([
                'revolutWebhookRegistered' => true,
            ])),
        ]);

        // Empty payload rejected locally with 422
        $this->postJson("/api/stores/{$this->store->id}/sepa/revolut/credentials", [])->assertStatus(422);
        // Short api_key rejected locally with 422
        $this->postJson("/api/stores/{$this->store->id}/sepa/revolut/credentials", [
            'api_key' => 'short',
        ])->assertStatus(422)->assertJsonValidationErrors(['api_key']);
        // Short webhook secret rejected locally with 422
        $this->postJson("/api/stores/{$this->store->id}/sepa/revolut/webhook/secret", [
            'signing_secret' => 'short',
        ])->assertStatus(422)->assertJsonValidationErrors(['signing_secret']);

        // Webhook registration sends JSON object { "publicBaseUrl": null } when public_url is empty
        $this->postJson("/api/stores/{$this->store->id}/sepa/revolut/webhook/register")->assertOk();
        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && str_ends_with((string) $request->url(), '/plugins/sepa-instant-qr/revolut/webhook/register')
                && array_key_exists('publicBaseUrl', $request->data())
                && $request->data()['publicBaseUrl'] === null;
        });
    }

    public function test_wise_credentials_sca_key_webhook_and_tenant_isolation(): void
    {
        config(['services.btcpay.public_url' => 'https://satflux.org']);
        Http::fake([
            $this->pluginBase().'/wise/credentials' => Http::response($this->settingsBody([
                'wiseApiTokenSet' => true,
                'wiseEnvironment' => 'SANDBOX',
                'wiseProfileId' => 222,
            ])),
            $this->pluginBase().'/wise/sca-key/generate' => Http::response($this->settingsBody([
                'wiseScaKeySet' => true,
                'wiseScaPublicKeyPem' => "-----BEGIN PUBLIC KEY-----\nWISE\n-----END PUBLIC KEY-----",
            ])),
            $this->pluginBase().'/wise/sca-key' => Http::response($this->settingsBody([
                'wiseScaKeySet' => false,
                'wiseScaPublicKeyPem' => null,
            ])),
            $this->pluginBase().'/wise/webhook/register' => Http::response($this->settingsBody([
                'wiseWebhookRegistered' => true,
                'wiseWebhookPath' => '/plugins/sepa-instant-qr/webhooks/wise/wtok123',
            ])),
            $this->pluginBase().'/wise/webhook' => Http::response($this->settingsBody([
                'wiseWebhookRegistered' => false,
                'wiseWebhookPath' => null,
            ])),
            $this->pluginBase().'/settings' => Http::response($this->settingsBody([
                'confirmationBackend' => 'wise',
                'wiseEnvironment' => 'SANDBOX',
            ])),
        ]);

        // Empty payload rejected with 422
        $this->postJson("/api/stores/{$this->store->id}/sepa/wise/credentials", [])->assertStatus(422);
        // Short api_token rejected with 422
        $this->postJson("/api/stores/{$this->store->id}/sepa/wise/credentials", [
            'api_token' => 'short',
        ])->assertStatus(422)->assertJsonValidationErrors(['api_token']);

        // Valid Wise credentials + settings update
        $this->postJson("/api/stores/{$this->store->id}/sepa/wise/credentials", [
            'api_token' => 'wise_synthetic_token_123456',
            'environment' => 'SANDBOX',
            'profile_id' => 222,
        ])->assertOk()
            ->assertJsonPath('data.wiseApiTokenSet', true)
            ->assertJsonPath('data.wiseProfileId', 222);

        // Clearing profile_id forwards clearProfileId: true
        $this->postJson("/api/stores/{$this->store->id}/sepa/wise/credentials", [
            'clear_profile_id' => true,
        ])->assertOk();
        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && str_ends_with((string) $request->url(), '/plugins/sepa-instant-qr/wise/credentials')
                && ($request->data()['clearProfileId'] ?? false) === true;
        });

        $this->putJson("/api/stores/{$this->store->id}/sepa/settings", [
            'enabled' => true,
            'country_profile' => 'EU',
            'iban' => 'BE68539007547034',
            'beneficiary' => 'My Company s.r.o.',
            'confirmation_backend' => 'wise',
            'sk_qr_variant' => 'payme',
            'amount_tolerance' => 0,
            'wise_environment' => 'SANDBOX',
        ])->assertOk()
            ->assertJsonPath('data.confirmationBackend', 'wise');

        // SCA key generate + clear
        $this->postJson("/api/stores/{$this->store->id}/sepa/wise/sca-key/generate")
            ->assertOk()
            ->assertJsonPath('data.wiseScaKeySet', true);
        $this->deleteJson("/api/stores/{$this->store->id}/sepa/wise/sca-key")
            ->assertOk()
            ->assertJsonPath('data.wiseScaKeySet', false);

        // Webhook register hydrates wiseWebhookUrl from public_url + wiseWebhookPath
        $this->postJson("/api/stores/{$this->store->id}/sepa/wise/webhook/register")
            ->assertOk()
            ->assertJsonPath('data.wiseWebhookRegistered', true)
            ->assertJsonPath('data.wiseWebhookUrl', 'https://satflux.org/plugins/sepa-instant-qr/webhooks/wise/wtok123');
        $this->deleteJson("/api/stores/{$this->store->id}/sepa/wise/webhook")
            ->assertOk()
            ->assertJsonPath('data.wiseWebhookRegistered', false);
        $this->deleteJson("/api/stores/{$this->store->id}/sepa/wise/credentials")
            ->assertOk();
    }

    public function test_foreign_store_wise_routes_are_forbidden(): void
    {
        $other = User::factory()->create();
        $foreignStore = Store::factory()->create(['user_id' => $other->id]);

        $this->postJson("/api/stores/{$foreignStore->id}/sepa/wise/credentials", [
            'api_token' => 'wise_synthetic_token_123456',
        ])->assertForbidden();
        $this->deleteJson("/api/stores/{$foreignStore->id}/sepa/wise/credentials")->assertForbidden();
        $this->postJson("/api/stores/{$foreignStore->id}/sepa/wise/sca-key/generate")->assertForbidden();
        $this->deleteJson("/api/stores/{$foreignStore->id}/sepa/wise/sca-key")->assertForbidden();
        $this->postJson("/api/stores/{$foreignStore->id}/sepa/wise/webhook/register")->assertForbidden();
        $this->deleteJson("/api/stores/{$foreignStore->id}/sepa/wise/webhook")->assertForbidden();
    }

    public function test_a_webhook_registration_the_bank_refused_says_why(): void
    {
        Http::fake([
            // Members at the top level, as the plugin's host writes them.
            $this->pluginBase().'/wise/webhook/register' => Http::response([
                'title' => 'Bad Gateway',
                'status' => 502,
                'detail' => 'Wise webhook registration failed: Wise API returned 403 for webhook subscriptions (unauthorized).',
                'code' => 'sepa-bank-unauthorized',
                'bank' => 'wise',
                'bankStatus' => 403,
                'bankErrorCode' => 'unauthorized',
            ], 502),
            // The same members under "extensions", and values that are not
            // shaped like a status or a code.
            $this->pluginBase().'/revolut/webhook/register' => Http::response([
                'status' => 502,
                'detail' => 'Revolut webhook registration failed: no answer.',
                'extensions' => [
                    'code' => 'sepa-bank-unavailable',
                    'bank' => 'revolut',
                    'bankStatus' => '502 https://pay.example.org/plugins/sepa-instant-qr/webhooks/revolut/secret',
                    'bankErrorCode' => 'Invalid access token: secret-token',
                ],
            ], 502),
        ]);

        $this->postJson("/api/stores/{$this->store->id}/sepa/wise/webhook/register")
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'The bank did not carry out the request.',
                'code' => 'sepa-bank-unauthorized',
                'bank' => 'wise',
                'bank_status' => 403,
                'bank_error_code' => 'unauthorized',
            ]);

        $this->postJson("/api/stores/{$this->store->id}/sepa/revolut/webhook/register")
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'The bank did not carry out the request.',
                'code' => 'sepa-bank-unavailable',
                'bank' => 'revolut',
            ]);
    }

    public function test_a_bank_error_code_shaped_like_a_token_is_not_passed_on(): void
    {
        Http::fake([
            $this->pluginBase().'/wise/webhook/register' => Http::response([
                'status' => 502,
                'code' => 'sepa-bank-refused',
                'bank' => 'wise',
                'bankStatus' => 400,
                'bankErrorCode' => '3f2b8c1e-9a4d-4c7b-8e21-0d5f6a7b8c9d',
            ], 502),
        ]);

        $this->postJson("/api/stores/{$this->store->id}/sepa/wise/webhook/register")
            ->assertStatus(422)
            ->assertExactJson([
                'message' => 'The bank did not carry out the request.',
                'code' => 'sepa-bank-refused',
                'bank' => 'wise',
                'bank_status' => 400,
            ]);
    }

    public function test_another_server_error_of_the_plugin_stays_a_server_error_without_its_text(): void
    {
        Http::fake([
            $this->pluginBase().'/wise/webhook/register' => Http::response([
                'status' => 502,
                'detail' => 'Something internal went wrong at 10.0.0.5.',
                'bank' => 'wise',
                'bankStatus' => 403,
            ], 502),
        ]);

        $this->postJson("/api/stores/{$this->store->id}/sepa/wise/webhook/register")
            ->assertStatus(502)
            ->assertExactJson(['message' => 'BTCPay Server error (HTTP 502)']);
    }
}
