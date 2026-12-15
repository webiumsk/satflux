<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TicketBookingPreviewTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.btcpay.base_url' => 'https://tickets.test', 'services.btcpay.api_key' => 'test-server']);
        $owner = User::factory()->create(['btcpay_api_key' => 'test-owner']);
        $this->store = Store::factory()->create(['user_id' => $owner->id, 'btcpay_store_id' => 'remote-store']);
        Sanctum::actingAs($owner);
        $this->path = '/api/stores/'.$this->store->id.'/tickets/events/family-event';
    }

    private function summary(): array
    {
        return [
            'groupName' => 'Weekend', 'role' => 'child', 'maxAge' => 12, 'freeChildren' => 1,
            'perAdult' => false, 'includeLodging' => false, 'startNight' => null, 'endNightExclusive' => null,
            'poolName' => null, 'poolKind' => null, 'basePrice' => 60, 'lodgingPrice' => 0, 'available' => 6,
        ];
    }

    public function test_policy_uses_store_owner_credentials_and_exposes_only_booking_fields(): void
    {
        $summary = $this->summary();
        Http::fake(['*' => Http::response([
            'version' => 1, 'currency' => 'EUR', 'enabled' => true, 'policyRevision' => 'internal-revision',
            'typeSummaries' => ['child' => $summary + ['privateRoomCode' => 'internal-code']],
        ])]);

        $response = $this->getJson($this->path.'/booking-policy')
            ->assertOk()->assertExactJson(['data' => ['version' => 1, 'currency' => 'EUR', 'enabled' => true, 'typeSummaries' => ['child' => $summary]]]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === 'https://tickets.test/api/v1/stores/remote-store/satflux-tickets/events/family-event/booking-policy'
            && $r->hasHeader('Authorization', 'Bearer test-owner'));
    }

    public static function stayDates(): array
    {
        return [
            ['2028-02-29', '2028-03-01', 200],
            ['2027-02-29', '2027-03-01', 502],
            ['not-a-date', '2027-03-01', 502],
            ['2027-02-28', null, 502],
            ['2027-03-01', '2027-02-28', 502],
        ];
    }

    #[DataProvider('stayDates')]
    public function test_only_valid_stays_reach_the_preview(?string $arrival, ?string $departure, int $status): void
    {
        $summary = array_replace($this->summary(), ['startNight' => $arrival, 'endNightExclusive' => $departure]);
        Http::fake(['*' => Http::response([
            'version' => 1, 'currency' => 'EUR', 'enabled' => true, 'typeSummaries' => ['child' => $summary],
        ])]);

        $this->getJson($this->path.'/booking-policy')->assertStatus($status);
    }

    public function test_disabled_rules_are_reported_as_disabled(): void
    {
        Http::fake(['*' => Http::response(['version' => 1, 'currency' => 'BTC', 'enabled' => false, 'typeSummaries' => (object) []])]);
        $response = $this->getJson($this->path.'/booking-policy')->assertOk()->assertJsonPath('data.enabled', false);
        $this->assertTrue(is_object(json_decode($response->getContent())->data->typeSummaries));
    }

    private function selection(): array
    {
        return [['ticketTypeId' => 'adult', 'quantity' => 1], ['ticketTypeId' => 'child', 'quantity' => 2]];
    }

    private function quote(): array
    {
        return [
            'currency' => 'EUR', 'total' => 145, 'totalText' => '145',
            'lines' => [
                ['ticketTypeId' => 'adult', 'quantity' => 1, 'total' => 85, 'discount' => 0, 'discountedQuantity' => 0, 'freeQuantity' => 0],
                ['ticketTypeId' => 'child', 'quantity' => 2, 'total' => 60, 'discount' => 60, 'discountedQuantity' => 1, 'freeQuantity' => 1],
            ],
        ];
    }

    public function test_sample_order_forwards_only_quantities_and_displays_the_provider_quote(): void
    {
        $quote = $this->quote();
        $raw = $quote + ['version' => 1, 'policyRevision' => 'unused', 'quoteToken' => 'unused'];
        $raw['lines'][1]['bookingId'] = 'private';
        Http::fake(['*' => Http::response($raw)]);

        $this->postJson($this->path.'/booking-quote', ['tickets' => $this->selection(), 'expectedTotal' => 0])
            ->assertOk()->assertExactJson(['data' => $quote]);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://tickets.test/api/v1/stores/remote-store/satflux-tickets/events/family-event/booking-quote'
            && $r->hasHeader('Authorization', 'Bearer test-owner') && $r->data() === ['tickets' => $this->selection()]);
    }

    public static function invalidSelections(): array
    {
        return [
            [[]],
            [[['ticketTypeId' => 'a', 'quantity' => 1], ['ticketTypeId' => 'a', 'quantity' => 1]]],
            [[['ticketTypeId' => 'a', 'quantity' => 99], ['ticketTypeId' => 'b', 'quantity' => 2]]],
            [[['ticketTypeId' => 'a', 'quantity' => 1.5]]],
            [[['ticketTypeId' => 'a', 'quantity' => 0]]],
            [[['ticketTypeId' => 'a', 'quantity' => 1, 'price' => 1]]],
        ];
    }

    #[DataProvider('invalidSelections')]
    public function test_invalid_selections_do_not_reach_provider(array $tickets): void
    {
        Http::fake();
        $this->postJson($this->path.'/booking-quote', ['tickets' => $tickets])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public static function errors(): array
    {
        return [
            [404, [], 404, 'booking_unsupported'],
            [404, ['code' => 'event-not-found'], 404, 'booking_event_not_found'],
            [422, ['code' => 'booking-unavailable'], 422, 'booking_unavailable'],
            [403, [], 403, 'booking_forbidden'],
            [500, [], 502, 'booking_provider_unavailable'],
            [200, ['version' => 2], 502, 'booking_provider_unavailable'],
        ];
    }

    #[DataProvider('errors')]
    public function test_upstream_errors_are_scoped_and_actionable(int $upstream, array $fields, int $status, string $code): void
    {
        Http::fake(['*' => Http::response($fields + ['message' => 'private provider detail'], $upstream)]);
        $this->postJson($this->path.'/booking-quote', ['tickets' => $this->selection()])->assertStatus($status)->assertExactJson(['code' => $code]);
    }

    public function test_unreadable_or_wrong_tier_quote_cannot_show_a_total(): void
    {
        $quote = $this->quote() + ['version' => 1];
        $quote['lines'][1]['ticketTypeId'] = 'another-tier';
        Http::fakeSequence()->push($quote)->push('"invalid JSON shape"');
        $this->postJson($this->path.'/booking-quote', ['tickets' => $this->selection()])->assertStatus(502);
        $this->getJson($this->path.'/booking-policy')->assertStatus(502);
    }

    public function test_another_merchant_cannot_request_this_stores_rules_or_prices(): void
    {
        Http::fake();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($this->path.'/booking-policy')->assertForbidden();
        $this->postJson($this->path.'/booking-quote', ['tickets' => $this->selection()])->assertForbidden();
        Http::assertNothingSent();
    }
}
