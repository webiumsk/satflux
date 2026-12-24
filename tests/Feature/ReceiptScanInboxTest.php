<?php

namespace Tests\Feature;

use App\Models\ReceiptScanItem;
use App\Models\ReceiptScanLink;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReceiptScanInboxTest extends TestCase
{
    use RefreshDatabase;

    private const COMPUTER = '/api/invoicing/ephemeral/receipt-scan/';

    private const PHONE = '/api/public/receipt-scan/';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->customer();
    }

    private function customer(): User
    {
        $plan = SubscriptionPlan::query()->firstOrCreate(['code' => 'pro'], [
            'name' => 'pro', 'display_name' => 'Pro', 'price_eur' => 99, 'billing_period' => 'year', 'max_stores' => 3,
            'max_api_keys' => 3, 'features' => ['business_invoicing'], 'is_active' => true,
        ]);
        $user = User::factory()->create();
        Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now(), 'expires_at' => now()->addYear()]);

        return $user;
    }

    private function open(?User $user = null): string
    {
        $token = $this->actingAs($user ?? $this->user)->postJson(self::COMPUTER.'link')->assertCreated()->json('data.token');
        // The phone has no session.
        $this->app['auth']->forgetGuards();

        return $token;
    }

    /** @param array<string, mixed> $data */
    private function send(string $token, array $data = []): TestResponse
    {
        return $this->withHeaders(['X-Receipt-Scan-Token' => $token])->postJson(self::PHONE.'items', $data + [
            'id' => (string) Str::uuid(), 'sealed' => ['v' => 1, 'epkB64' => 'a2V5', 'ivB64' => 'aXY=', 'ctB64' => 'c2VhbGVk'],
        ]);
    }

    #[Test]
    public function a_receipt_from_the_phone_waits_for_its_owner_until_it_is_taken_over(): void
    {
        $token = $this->open();
        $this->withHeaders(['X-Receipt-Scan-Token' => $token])->getJson(self::PHONE.'link')->assertNoContent();
        $id = (string) Str::uuid();
        $this->send($token, ['id' => $id])->assertCreated();
        $this->send($token, ['id' => $id])->assertCreated();
        $this->assertDatabaseCount('receipt_scan_items', 1);
        $this->assertDatabaseMissing('receipt_scan_links', ['token_hash' => $token]);

        $item = $this->actingAs($this->user)->getJson(self::COMPUTER.'items')->assertOk()
            ->assertJsonPath('data.0.sealed.ctB64', 'c2VhbGVk')->assertJsonPath('more', false)->assertJsonPath('link_active', true)->json('data.0.id');
        $this->getJson(self::COMPUTER.'items?after='.$item)->assertOk()->assertJsonCount(0, 'data');

        $other = $this->customer();
        $this->actingAs($other)->getJson(self::COMPUTER.'items')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('link_active', false);
        $this->deleteJson(self::COMPUTER.'items/'.$item)->assertNoContent();
        $this->assertDatabaseCount('receipt_scan_items', 1);

        $this->actingAs($this->user)->deleteJson(self::COMPUTER.'items/'.$item)->assertNoContent();
        $this->assertDatabaseCount('receipt_scan_items', 0);
    }

    #[Test]
    public function only_the_current_link_accepts_receipts(): void
    {
        $old = $this->open();
        $new = $this->open();
        $this->send($old)->assertStatus(410);
        $this->send('')->assertStatus(410);
        $this->withHeaders(['X-Receipt-Scan-Token' => $old])->getJson(self::PHONE.'link')->assertStatus(410);
        $this->send($new)->assertCreated();

        $this->actingAs($this->user)->deleteJson(self::COMPUTER.'link')->assertNoContent();
        $this->send($new)->assertStatus(410);
        $this->assertDatabaseCount('receipt_scan_items', 1);
    }

    #[Test]
    public function a_link_lasts_while_it_is_used_but_not_forever(): void
    {
        $token = $this->open();
        for ($used = 0; $used < 14; $used++) {
            $this->travel(50)->minutes();
            $this->send($token)->assertCreated();
        }
        $this->travel(50)->minutes();
        $this->send($token)->assertStatus(410);

        $unused = $this->open();
        $this->travel(61)->minutes();
        $this->send($unused)->assertStatus(410);
    }

    #[Test]
    public function the_inbox_is_limited_and_empties_itself(): void
    {
        $token = $this->open();
        $this->send($token, ['sealed' => ['v' => 1, 'epkB64' => 'a', 'ivB64' => 'a', 'ctB64' => str_repeat('a', 1_500_001)]])->assertUnprocessable();
        $this->send($token, ['sealed' => ['v' => 1, 'epkB64' => 'a', 'ivB64' => 'a', 'ctB64' => 'a', 'note' => 'a']])->assertUnprocessable();
        $this->send($token)->assertCreated();
        ReceiptScanItem::query()->update(['size' => 60 * 1024 * 1024]);
        $this->send($token)->assertStatus(409);

        $this->travel(6)->days();
        $this->artisan('model:prune', ['--model' => [ReceiptScanLink::class, ReceiptScanItem::class]]);
        $this->assertDatabaseCount('receipt_scan_links', 0);
        $this->assertDatabaseCount('receipt_scan_items', 1);
        $this->travel(2)->days();
        $this->artisan('model:prune', ['--model' => [ReceiptScanLink::class, ReceiptScanItem::class]]);
        $this->assertDatabaseCount('receipt_scan_items', 0);
    }

    #[Test]
    public function the_computer_side_needs_a_signed_in_user(): void
    {
        $this->postJson(self::COMPUTER.'link')->assertUnauthorized();
        $this->getJson(self::COMPUTER.'items')->assertUnauthorized();
        $this->deleteJson(self::COMPUTER.'items/1')->assertUnauthorized();
    }
}
