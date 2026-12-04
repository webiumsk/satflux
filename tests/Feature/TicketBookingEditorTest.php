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

class TicketBookingEditorTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $owner;

    private string $path;

    private const ENDPOINT = 'https://tickets.test/api/v1/stores/provider-store/satflux-tickets/events/family/booking-editor';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.btcpay.base_url' => 'https://tickets.test', 'services.btcpay.api_key' => 'test-server']);
        $this->owner = User::factory()->create(['btcpay_api_key' => 'test-owner']);
        $this->store = Store::factory()->create(['user_id' => $this->owner->id, 'btcpay_store_id' => 'provider-store']);
        $this->path = '/api/stores/'.$this->store->id.'/tickets/events/family/booking-editor';
    }

    private function draft(): array
    {
        return [
            'enabled' => true, 'revision' => str_repeat('A', 64),
            'groups' => [['id' => 'weekend', 'name' => 'Weekend', 'arrival' => '2028-02-29', 'departure' => '2028-03-02', 'freeChildren' => 1, 'perAdult' => false, 'includeLodging' => true]],
            'pools' => [['id' => 'shared', 'name' => 'Shared room', 'kind' => 'beds', 'units' => [['id' => '203', 'capacity' => 4]]]],
            'offers' => [
                ['ticketTypeId' => 'adult', 'groupId' => 'weekend', 'role' => 'adult', 'maxAge' => null, 'poolId' => 'shared', 'lodgingPrice' => '0'],
                ['ticketTypeId' => 'child', 'groupId' => 'weekend', 'role' => 'child', 'maxAge' => 12, 'poolId' => 'shared', 'lodgingPrice' => '0'],
            ],
        ];
    }

    private function document(): array
    {
        return $this->draft() + [
            'version' => 1, 'currency' => 'EUR',
            'ticketTypes' => [
                ['id' => 'adult', 'name' => 'Adult', 'price' => 85, 'active' => true],
                ['id' => 'child', 'name' => 'Child', 'price' => 60, 'active' => true],
            ],
        ];
    }

    public function test_owner_can_load_and_replace_the_complete_document_without_exposing_provider_fields(): void
    {
        Sanctum::actingAs($this->owner);
        $safe = $this->document();
        $raw = $safe + ['storeId' => 'provider-store'];
        $raw['pools'][0]['units'][0]['privateDetail'] = 'private';
        $raw['ticketTypes'][0]['privateDetail'] = 'private';
        $saved = array_replace($safe, ['revision' => str_repeat('B', 64)]);
        Http::fakeSequence()->push($raw)->push($saved);

        $res = $this->getJson($this->path)->assertOk()->assertExactJson(['data' => $safe]);
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->putJson($this->path, $this->draft())->assertOk()->assertExactJson(['data' => $saved]);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === self::ENDPOINT && $r->hasHeader('Authorization', 'Bearer test-owner'));
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === self::ENDPOINT && $r->hasHeader('Authorization', 'Bearer test-owner') && $r->data() === $this->draft());
        Http::assertSentCount(2);
    }

    public function test_renaming_an_offer_preserves_the_exact_saved_accommodation_price_on_the_wire(): void
    {
        Sanctum::actingAs($this->owner);
        $document = $this->document();
        $document['offers'][0]['lodgingPrice'] = '987654321.12345678';
        $updated = $document;
        $updated['groups'][0]['name'] = 'Family weekend';
        Http::fakeSequence()->push($document)->push($updated);

        $read = $this->getJson($this->path)->assertOk()->json('data');
        $draft = array_intersect_key($read, $this->draft());
        $draft['groups'][0]['name'] = 'Family weekend';
        $this->putJson($this->path, $draft)->assertOk()->assertJsonPath('data.offers.0.lodgingPrice', '987654321.12345678');
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->data()['offers'][0]['lodgingPrice'] === '987654321.12345678');
    }

    public function test_preview_forwards_draft_and_quantities_without_persisting_or_returning_private_fields(): void
    {
        Sanctum::actingAs($this->owner);
        $tickets = [['ticketTypeId' => 'adult', 'quantity' => 1], ['ticketTypeId' => 'child', 'quantity' => 2]];
        $draft = $this->draft() + ['tickets' => $tickets];
        $lines = [
            $tickets[0] + ['total' => 85, 'discount' => 0, 'discountedQuantity' => 0, 'freeQuantity' => 0],
            $tickets[1] + ['total' => 60, 'discount' => 60, 'discountedQuantity' => 1, 'freeQuantity' => 1],
        ];
        $quote = ['currency' => 'EUR', 'total' => 145, 'totalText' => '145', 'lines' => $lines];
        $raw = $quote + ['version' => 1, 'quoteToken' => 'private'];
        $raw['lines'][0]['privateDetail'] = 'private';
        Http::fake(['*' => Http::response($raw)]);
        $this->postJson($this->path.'/preview', $draft)->assertOk()->assertExactJson(['data' => $quote]);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::ENDPOINT.'/preview' && $r->hasHeader('Authorization', 'Bearer test-owner') && $r->data() === $draft);
    }

    public static function invalidFields(): array
    {
        return [
            ['revision', ''], ['enabled', 'false'], ['storeId', 'outside'], ['pools', (object) []], ['offers', null],
            ['groups.0.freeChildren', '2'], ['groups.0.arrival', '2027-02-29'], ['pools.0.units.0.capacity', 0],
            ['offers.0.lodgingPrice', 3.50], ['offers.0.lodgingPrice', '1000000000.00000001'],
            ['offers.0.lodgingPrice', '0.'.str_repeat('1', 29)], ['offers.0.lodgingPrice', '1e-8'], ['offers.0.chargeChildren', false], ['offers.0.ticketTypeId', 'child'],
        ];
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_or_partial_full_replacements_never_reach_provider(string $field, mixed $value): void
    {
        Sanctum::actingAs($this->owner);
        Http::fake();
        $draft = $this->draft();
        data_set($draft, $field, $value);
        $this->putJson($this->path, $draft)->assertUnprocessable()->assertExactJson(['code' => 'booking_invalid']);
        Http::assertNothingSent();
    }

    public function test_empty_and_wrong_media_type_cannot_clear_the_saved_editor(): void
    {
        Sanctum::actingAs($this->owner);
        Http::fake();
        $this->putJson($this->path, ['enabled' => false])->assertUnprocessable();
        $this->call('PUT', $this->path, [], [], [], ['CONTENT_TYPE' => 'text/plain'], json_encode($this->draft()))->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_unreadable_success_and_incomplete_tier_data_cannot_be_used_as_editable_data(): void
    {
        Sanctum::actingAs($this->owner);
        $raw = $this->document();
        $raw['offers'][0]['ticketTypeId'] = 'different';
        $wrongList = array_replace($this->document(), ['groups' => (object) []]);
        Http::fakeSequence()->push('"scalar"')->push($raw)->push($wrongList);
        $this->getJson($this->path)->assertStatus(502)->assertExactJson(['code' => 'booking_provider_unavailable']);
        $this->getJson($this->path)->assertStatus(502)->assertExactJson(['code' => 'booking_provider_unavailable']);
        $this->getJson($this->path)->assertStatus(502)->assertExactJson(['code' => 'booking_provider_unavailable']);
    }

    public function test_unsupported_editor_and_missing_event_are_distinct(): void
    {
        Sanctum::actingAs($this->owner);
        Http::fakeSequence()->push('', 404)->push(['code' => 'event-not-found'], 404);
        $this->getJson($this->path)->assertNotFound()->assertExactJson(['code' => 'booking_unsupported']);
        $this->getJson($this->path)->assertNotFound()->assertExactJson(['code' => 'booking_event_not_found']);
    }

    public static function rejectedSaves(): array
    {
        return [[409, 'BookingConflict', 'booking_conflict'], [422, 'BookingPending', 'booking_pending'], [422, 'BookingInventoryInUse', 'booking_inventory_in_use']];
    }

    #[DataProvider('rejectedSaves')]
    public function test_rejected_saves_return_actionable_codes_without_retry(int $status, string $code, string $expected): void
    {
        Sanctum::actingAs($this->owner);
        Http::fakeSequence()->push(['code' => $code, 'message' => 'Private provider detail'], $status);
        $this->putJson($this->path, $this->draft())->assertStatus($status)->assertExactJson(['code' => $expected]);
        Http::assertSentCount(1);
    }

    public function test_rate_limited_replacement_is_not_replayed(): void
    {
        Sanctum::actingAs($this->owner);
        Http::fakeSequence()->push([], 429, ['Retry-After' => 1]);
        $this->putJson($this->path, $this->draft())->assertStatus(502);
        Http::assertSentCount(1);
    }

    public function test_missing_merchant_key_cannot_fall_back_to_server_key(): void
    {
        $this->owner->update(['btcpay_api_key' => null]);
        Sanctum::actingAs($this->owner);
        Http::fake();
        $this->putJson($this->path, $this->draft())->assertServerError();
        Http::assertNothingSent();
    }

    public function test_new_endpoints_require_authentication_and_store_authorization(): void
    {
        Http::fake();
        foreach ([401, 403] as $status) {
            if ($status === 403) {
                Sanctum::actingAs(User::factory()->create());
            }
            $this->getJson($this->path)->assertStatus($status);
            $this->putJson($this->path, $this->draft())->assertStatus($status);
            $this->postJson($this->path.'/preview', [])->assertStatus($status);
        }
        Http::assertNothingSent();
    }

    public function test_preview_rejects_non_numeric_excess_or_duplicate_quantities_without_provider_request(): void
    {
        Sanctum::actingAs($this->owner);
        Http::fake();
        foreach ([['1'], [11], [1, 1]] as $quantities) {
            $tickets = array_map(fn ($q) => ['ticketTypeId' => 'adult', 'quantity' => $q], $quantities);
            $this->postJson($this->path.'/preview', $this->draft() + ['tickets' => $tickets])->assertUnprocessable();
        }
        Http::assertNothingSent();
    }
}
