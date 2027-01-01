<?php

namespace Tests\Unit\Services;

use App\Services\BtcPay\BtcPayClient;
use App\Services\BtcPay\StoreService;
use App\Services\BtcPay\UserService;
use App\Services\BtcPay\WebhookService;
use App\Services\GuestBtcPayDecommissioner;
use App\Services\GuestProvisioningService;
use App\Services\StoreWebhookProvisioningService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestProvisioningServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_provision_guest_aborts_when_btcpay_returns_no_api_key(): void
    {
        $userService = $this->createMock(UserService::class);
        $userService->method('createUser')->willReturn([
            'id' => 'btcpay-user-1',
            'emailConfirmed' => true,
        ]);
        $userService->expects($this->once())->method('createApiKey')->willReturn(['label' => 'ignored']);

        $storeService = $this->createMock(StoreService::class);
        $storeService->expects($this->never())->method('createStore');

        $webhookService = $this->createMock(WebhookService::class);
        $decommissioner = $this->createMock(GuestBtcPayDecommissioner::class);
        $decommissioner->expects($this->once())->method('decommissionPartial')
            ->with(null, 'btcpay-user-1', null);

        $btcPayClient = $this->createMock(BtcPayClient::class);

        $svc = new GuestProvisioningService(
            $userService,
            $storeService,
            $webhookService,
            $decommissioner,
            $btcPayClient,
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('merchant API key');

        $svc->provisionGuest();
    }

    public function test_guest_store_name_is_derived_from_guest_email_token(): void
    {
        $svc = $this->makeServiceForHappyPath(provisions: false);

        $this->assertSame(
            'My Store - 6WPQ3GRT',
            $svc->guestStoreName('guest+01j5x8z2ka9fbn3d4e6wpq3grt@guest.example.com')
        );

        // Different tokens -> different names.
        $this->assertNotSame(
            $svc->guestStoreName($svc->generateGuestEmail()),
            $svc->guestStoreName($svc->generateGuestEmail())
        );

        // Unexpected email shape still yields a unique 8-char suffix.
        $this->assertMatchesRegularExpression('/^My Store - [0-9A-Z]{8}$/', $svc->guestStoreName('foo@bar.test'));
    }

    public function test_provision_guest_names_btcpay_and_local_store_with_unique_suffix(): void
    {
        config(['services.btcpay.api_key' => 'server-key']);

        $guestEmail = 'guest+01j5x8z2ka9fbn3d4e6wpq3grt@guest.example.com';
        $capturedName = null;

        $svc = $this->makeServiceForHappyPath(function (array $data) use (&$capturedName) {
            $capturedName = $data['name'];
        });

        [$user, $store] = $svc->provisionGuest(null, $guestEmail);

        $this->assertSame('My Store - 6WPQ3GRT', $capturedName);
        $this->assertSame('My Store - 6WPQ3GRT', $store->name);
        $this->assertSame($guestEmail, $user->email);
        $this->assertDatabaseHas('stores', ['id' => $store->id, 'name' => 'My Store - 6WPQ3GRT']);
    }

    public function test_guest_signup_survives_a_webhook_outage_and_scheduled_retries_eventually_repair_it(): void
    {
        config(['services.btcpay.api_key' => 'server-key']);
        $svc = $this->makeServiceForHappyPath(webhookFails: true);
        [$user, $store] = $svc->provisionGuest();
        $this->assertTrue($user->is_guest);
        $this->assertNull($store->btcpay_webhook_id);

        $webhooks = $this->createMock(WebhookService::class);
        $attempt = 0;
        $webhooks->expects($this->exactly(2))->method('replacePanelWebhookForStore')
            ->with('btcpay-store-1', null)
            ->willReturnCallback(function () use (&$attempt) {
                if (++$attempt === 1) {
                    throw new \RuntimeException('BTCPay still unavailable');
                }

                return ['id' => 'repaired-webhook', 'secret' => 'repaired-secret'];
            });
        $this->app->instance(WebhookService::class, $webhooks);

        $this->artisan('stores:setup-webhooks')->assertFailed();
        $this->assertNull($store->fresh()->btcpay_webhook_id);
        $this->artisan('stores:setup-webhooks')->assertSuccessful();
        $this->assertSame('repaired-webhook', $store->fresh()->btcpay_webhook_id);
        $this->assertSame('repaired-secret', $store->fresh()->webhook_secret);
        // Both the next scheduler run and a stale immediate attempt are idempotent.
        $this->artisan('stores:setup-webhooks')->assertSuccessful();
        $this->assertFalse(app(StoreWebhookProvisioningService::class)->provisionMissing($store->id));
    }

    public function test_missing_webhook_repair_runs_automatically_every_five_minutes(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();
        $events = app(Schedule::class)->events();
        $repair = collect($events)->first(fn ($event) => str_contains($event->command ?? '', 'stores:setup-webhooks'));
        $this->assertNotNull($repair);
        $this->assertStringContainsString('--retry', $repair->command);
        $this->assertSame('*/5 * * * *', $repair->expression);
        $this->assertTrue($repair->withoutOverlapping);
    }

    private function makeServiceForHappyPath(?callable $onCreateStore = null, bool $webhookFails = false, bool $provisions = true): GuestProvisioningService
    {
        $userService = $this->createMock(UserService::class);
        $userService->method('createUser')->willReturn(['id' => 'btcpay-user-1', 'emailConfirmed' => true]);
        $userService->method('createApiKey')->willReturn(['apiKey' => 'merchant-key']);

        $storeService = $this->createMock(StoreService::class);
        $storeService->method('createStore')->willReturnCallback(function (array $data) use ($onCreateStore) {
            if ($onCreateStore) {
                $onCreateStore($data);
            }

            return ['id' => 'btcpay-store-1'];
        });
        // Only the guest: the server key user already owns the store it created.
        $storeService->expects($provisions ? $this->once() : $this->never())->method('addUserToStore')->with('btcpay-store-1', 'btcpay-user-1', 'Owner')->willReturn([]);

        $webhookService = $this->createMock(WebhookService::class);
        if ($webhookFails) {
            $webhookService->method('replacePanelWebhookForStore')->willThrowException(new \RuntimeException('BTCPay unavailable'));
        } else {
            $webhookService->method('replacePanelWebhookForStore')->willReturn(['id' => 'wh-1', 'secret' => 'sec']);
        }

        return new GuestProvisioningService(
            $userService,
            $storeService,
            $webhookService,
            $this->createMock(GuestBtcPayDecommissioner::class),
            $this->createMock(BtcPayClient::class),
        );
    }
}
