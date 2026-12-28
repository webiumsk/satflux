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
use PHPUnit\Framework\Attributes\TestWith;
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
        config(['invoicing.local_first' => true, 'invoicing.receipt_scan_phone' => true]);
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
            ->assertJsonPath('data.0.sealed.ctB64', 'c2VhbGVk')->assertJsonPath('more', false)->json('data.0.id');
        $link = ReceiptScanLink::query()->sole()->id;
        $this->getJson(self::COMPUTER.'items')->assertJsonPath('link', $link)->assertJsonPath('data.0.link', $link);
        $this->getJson(self::COMPUTER.'items?after='.$item)->assertOk()->assertJsonCount(0, 'data');

        $other = $this->customer();
        $this->actingAs($other)->getJson(self::COMPUTER.'items')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('link', null);
        $this->deleteJson(self::COMPUTER.'items/'.$item)->assertNoContent();
        $this->actingAs($this->user)->getJson(self::COMPUTER.'items')->assertJsonPath('data.0.sealed.ctB64', 'c2VhbGVk');

        $this->deleteJson(self::COMPUTER.'items/'.$item)->assertNoContent();
        // The phone missed the answer to its upload: the receipt does not come back.
        $this->send($token, ['id' => $id])->assertCreated();
        $this->getJson(self::COMPUTER.'items')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame([[], 0], [ReceiptScanItem::query()->sole()->sealed, ReceiptScanItem::query()->sole()->size]);
    }

    #[Test]
    public function received_receipts_can_be_taken_over_and_the_link_ended_without_the_plan(): void
    {
        $token = $this->open();
        $this->send($token)->assertCreated();
        Subscription::query()->update(['status' => 'expired', 'expires_at' => now()->subYear()]);
        $user = User::query()->findOrFail($this->user->id);

        $this->actingAs($user)->postJson(self::COMPUTER.'link')->assertForbidden();
        $page = $this->getJson(self::COMPUTER.'items')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson(self::COMPUTER.'items/'.$page->json('data.0.id'))->assertNoContent();
        $this->deleteJson(self::COMPUTER.'link/'.$page->json('link'))->assertNoContent();
        $this->send($token)->assertStatus(410);
    }

    #[Test]
    #[TestWith(['invoicing.receipt_scan_phone'])]
    #[TestWith(['invoicing.local_first'])]
    public function switched_off_it_accepts_nothing_new_but_hands_over_what_was_sent(string $flag): void
    {
        $token = $this->open();
        $this->send($token)->assertCreated();
        config([$flag => false]);

        $this->send($token)->assertStatus(410);
        $this->withHeaders(['X-Receipt-Scan-Token' => $token])->getJson(self::PHONE.'link')->assertStatus(410);
        $this->actingAs($this->user)->postJson(self::COMPUTER.'link')->assertStatus(503);
        $page = $this->getJson(self::COMPUTER.'items')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('link', null);
        $this->deleteJson(self::COMPUTER.'items/'.$page->json('data.0.id'))->assertNoContent();
        $this->assertSame(0, ReceiptScanItem::query()->where('size', '>', 0)->count());
    }

    #[Test]
    public function only_the_current_link_accepts_receipts(): void
    {
        $old = $this->open();
        $replaced = ReceiptScanLink::query()->sole()->id;
        $new = $this->open();
        $current = ReceiptScanLink::query()->sole()->id;
        $this->actingAs($this->user)->deleteJson(self::COMPUTER.'link/'.$replaced)->assertNoContent();
        $this->actingAs($this->customer())->deleteJson(self::COMPUTER.'link/'.$current)->assertNoContent();
        $this->send($old)->assertStatus(410);
        $this->send('')->assertStatus(410);
        $this->withHeaders(['X-Receipt-Scan-Token' => $old])->getJson(self::PHONE.'link')->assertStatus(410);
        $this->send($new)->assertCreated();

        $this->actingAs($this->user)->deleteJson(self::COMPUTER.'link/'.$current)->assertNoContent();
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

        $this->travel(61)->minutes();
        $this->artisan('model:prune', ['--model' => [ReceiptScanLink::class]]);
        $this->assertDatabaseCount('receipt_scan_links', 1);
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
        $this->deleteJson(self::COMPUTER.'link/'.Str::uuid())->assertUnauthorized();
    }
}
