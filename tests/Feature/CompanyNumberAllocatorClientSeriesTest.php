<?php

namespace Tests\Feature;

use App\Enums\CompanyJurisdiction;
use App\Models\BusinessDocument;
use App\Models\Company;
use App\Models\CompanyDocumentSequence;
use App\Models\DocumentNumberReservation;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Invoicing\DocumentSequenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A local-first company can number some documents in a second series
 * (Bitcoin invoices). The allocator keeps a separate, gapless counter for it,
 * addressed by the id of the series in the client's local database.
 */
class CompanyNumberAllocatorClientSeriesTest extends TestCase
{
    use RefreshDatabase;

    protected const BITCOIN_SERIES = 'bitcoinSeriesId00001';

    protected User $user;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = SubscriptionPlan::create([
            'code' => 'pro',
            'name' => 'pro',
            'display_name' => 'Pro',
            'price_eur' => 99,
            'billing_period' => 'year',
            'max_stores' => 3,
            'max_api_keys' => 3,
            'max_ln_addresses' => null,
            'features' => ['business_invoicing'],
            'is_active' => true,
        ]);

        $this->user = User::factory()->create();
        Subscription::create([
            'user_id' => $this->user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'expires_at' => now()->addYear(),
        ]);

        $this->company = Company::create([
            'user_id' => $this->user->id,
            'legal_name' => 'Acme s.r.o.',
            'jurisdiction' => CompanyJurisdiction::EuSk,
            'default_currency' => 'EUR',
            'vat_payer' => false,
        ]);
    }

    protected function reserve(array $payload): TestResponse
    {
        return $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/number-allocator/reserve",
            ['document_type' => 'invoice', ...$payload],
        );
    }

    /** @return array<string, mixed> */
    protected function bitcoin(string $issueRequestId, array $extra = []): array
    {
        return [
            'issue_request_id' => $issueRequestId,
            'series_ref' => self::BITCOIN_SERIES,
            'series_format' => 'XBTYYYYNNNN',
            'series_reset_period' => 'yearly',
            'series_purpose' => 'bitcoin',
            ...$extra,
        ];
    }

    #[Test]
    public function a_client_series_counts_independently_of_the_default_sequence(): void
    {
        $this->reserve(['issue_request_id' => 'doc-default-1'])
            ->assertOk()
            ->assertJsonPath('data.counter', 1)
            ->assertJsonPath('data.series_ref', null);
        $this->reserve(['issue_request_id' => 'doc-default-2'])
            ->assertOk()
            ->assertJsonPath('data.counter', 2);

        $this->reserve($this->bitcoin('doc-bitcoin-1'))
            ->assertOk()
            ->assertJsonPath('data.counter', 1)
            ->assertJsonPath('data.series_ref', self::BITCOIN_SERIES)
            ->assertJsonPath('data.number', 'XBT'.now()->year.'0001');
        $this->reserve($this->bitcoin('doc-bitcoin-2'))
            ->assertOk()
            ->assertJsonPath('data.counter', 2);

        // The default sequence did not move.
        $this->reserve(['issue_request_id' => 'doc-default-3'])
            ->assertOk()
            ->assertJsonPath('data.counter', 3)
            ->assertJsonPath('data.series_ref', null);

        $this->assertSame(1, CompanyDocumentSequence::query()
            ->where('company_id', $this->company->id)
            ->where('client_series_ref', self::BITCOIN_SERIES)
            ->where('is_default', false)
            ->count());
    }

    #[Test]
    public function a_retried_request_in_another_series_is_refused(): void
    {
        // Issue interrupted after the reservation in the default sequence;
        // the draft is then switched to the Bitcoin series and issued again.
        $this->reserve(['issue_request_id' => 'doc-switched'])
            ->assertOk()
            ->assertJsonPath('data.counter', 1);

        $this->reserve($this->bitcoin('doc-switched'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['series_changed']);

        // No sequence, and so no number, was taken in the Bitcoin series.
        $this->assertDatabaseMissing('company_document_sequences', [
            'company_id' => $this->company->id,
            'client_series_ref' => self::BITCOIN_SERIES,
        ]);

        // The other direction: reserved in the Bitcoin series first. A build
        // from before client series asks like this and does not look at the
        // series of the answer - it must not get the Bitcoin counter.
        $this->reserve($this->bitcoin('doc-switched-back'))->assertOk();
        $this->reserve(['issue_request_id' => 'doc-switched-back'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['series_changed']);
        $this->reserve($this->bitcoin('doc-switched-back', ['series_ref' => 'anotherSeriesId00001']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['series_changed']);

        // Both reservations are kept, and each still answers its own series.
        $this->reserve(['issue_request_id' => 'doc-switched'])
            ->assertOk()
            ->assertJsonPath('data.counter', 1)
            ->assertJsonPath('data.series_ref', null);
        $this->reserve($this->bitcoin('doc-switched-back'))
            ->assertOk()
            ->assertJsonPath('data.counter', 1)
            ->assertJsonPath('data.series_ref', self::BITCOIN_SERIES);
        $this->assertSame(2, DocumentNumberReservation::query()->where('company_id', $this->company->id)->count());
    }

    #[Test]
    public function the_client_series_follows_the_clients_reset_period(): void
    {
        $this->reserve($this->bitcoin('doc-monthly-1', ['series_reset_period' => 'monthly']))
            ->assertOk()
            ->assertJsonPath('data.period_key', now()->format('Y-m'));

        // The client changed the series to never reset.
        $this->reserve($this->bitcoin('doc-never-1', ['series_reset_period' => 'never']))
            ->assertOk()
            ->assertJsonPath('data.period_key', 'all');
    }

    #[Test]
    public function a_reset_policy_change_does_not_hand_out_a_counter_again(): void
    {
        $never = ['series_format' => 'XBTNNNN', 'series_reset_period' => 'never'];
        foreach ([1, 2, 3] as $counter) {
            $this->reserve($this->bitcoin("doc-never-{$counter}", $never))
                ->assertOk()
                ->assertJsonPath('data.counter', $counter);
        }

        // A device that does not have those documents yet (local high
        // counter 0) sends the series with a yearly reset: another period
        // key, but the format does not show the period - XBT0001 again
        // would be a duplicate number.
        $this->reserve($this->bitcoin('doc-yearly-1', [
            'series_format' => 'XBTNNNN',
            'series_reset_period' => 'yearly',
            'local_high_counter' => 0,
        ]))
            ->assertOk()
            ->assertJsonPath('data.period_key', now()->format('Y'))
            ->assertJsonPath('data.counter', 4)
            ->assertJsonPath('data.number', 'XBT0004');

        // And back: the yearly number counts for "never" as well.
        $this->reserve($this->bitcoin('doc-never-4', [...$never, 'local_high_counter' => 0]))
            ->assertOk()
            ->assertJsonPath('data.period_key', 'all')
            ->assertJsonPath('data.counter', 5);
    }

    #[Test]
    public function a_yearly_series_still_restarts_in_the_next_year_after_a_policy_change(): void
    {
        $this->reserve($this->bitcoin('doc-never-1', ['series_reset_period' => 'never']))->assertOk();
        $this->reserve($this->bitcoin('doc-yearly-2', ['series_reset_period' => 'yearly']))
            ->assertOk()
            ->assertJsonPath('data.counter', 2);

        $this->travelTo(now()->addYear()->startOfYear()->addMonths(2));

        $this->reserve($this->bitcoin('doc-next-year', ['series_reset_period' => 'yearly']))
            ->assertOk()
            ->assertJsonPath('data.counter', 1);
    }

    #[Test]
    public function numbers_released_across_a_reset_policy_change_are_handed_out_again(): void
    {
        $never = ['series_format' => 'XBTNNNN', 'series_reset_period' => 'never'];
        $yearly = ['series_format' => 'XBTNNNN', 'series_reset_period' => 'yearly', 'local_high_counter' => 0];
        foreach ([1, 2, 3] as $counter) {
            $this->reserve($this->bitcoin("doc-never-{$counter}", $never))->assertOk();
        }
        $this->reserve($this->bitcoin('doc-yearly-4', $yearly))
            ->assertOk()
            ->assertJsonPath('data.counter', 4);

        // The two newest documents are deleted, newest first: one numbered
        // after the policy change, one before it.
        foreach (['doc-yearly-4', 'doc-never-3'] as $issueRequestId) {
            $this->actingAs($this->user)->postJson(
                "/api/invoicing/companies/{$this->company->id}/number-allocator/release",
                ['document_type' => 'invoice', 'issue_request_id' => $issueRequestId],
            )->assertOk()->assertJsonPath('data.released', true);
        }

        // The counter carried into the yearly period goes down with the
        // reservation it came from - 3 is free again, not skipped.
        $this->reserve($this->bitcoin('doc-yearly-next', $yearly))
            ->assertOk()
            ->assertJsonPath('data.counter', 3)
            ->assertJsonPath('data.number', 'XBT0003');
    }

    #[Test]
    public function a_format_the_server_cannot_store_does_not_block_the_reservation(): void
    {
        $this->reserve($this->bitcoin('doc-odd-format', ['series_format' => 'XBT-YYYY/NNNN']))
            ->assertOk()
            ->assertJsonPath('data.counter', 1)
            ->assertJsonPath('data.series_ref', self::BITCOIN_SERIES)
            ->assertJsonPath('data.number', 'X00000001');
    }

    #[Test]
    public function the_local_high_counter_is_a_floor_for_the_client_series_only(): void
    {
        $this->reserve($this->bitcoin('doc-floor', ['local_high_counter' => 40]))
            ->assertOk()
            ->assertJsonPath('data.counter', 41);

        $this->reserve(['issue_request_id' => 'doc-default-after-floor'])
            ->assertOk()
            ->assertJsonPath('data.counter', 1);
    }

    #[Test]
    public function a_server_document_with_a_number_of_the_series_is_never_duplicated(): void
    {
        // A server-mode document whose number already lies in the series.
        BusinessDocument::create([
            'company_id' => $this->company->id,
            'user_id' => $this->user->id,
            'type' => 'invoice',
            'status' => 'issued',
            'number' => 'XBT'.now()->year.'0077',
            'title' => 'Legacy',
            'issue_date' => now()->toDateString(),
            'currency' => 'EUR',
        ]);

        $this->reserve($this->bitcoin('doc-after-legacy'))
            ->assertOk()
            ->assertJsonPath('data.counter', 78);

        // An ordinary server invoice does not move the Bitcoin counter.
        BusinessDocument::create([
            'company_id' => $this->company->id,
            'user_id' => $this->user->id,
            'type' => 'invoice',
            'status' => 'issued',
            'number' => 'INV'.now()->year.'0500',
            'title' => 'Ordinary',
            'issue_date' => now()->toDateString(),
            'currency' => 'EUR',
        ]);
        $this->reserve($this->bitcoin('doc-after-ordinary'))
            ->assertOk()
            ->assertJsonPath('data.counter', 79);
    }

    #[Test]
    public function the_purpose_of_a_client_series_is_recorded_and_kept_while_it_holds_numbers(): void
    {
        $this->reserve($this->bitcoin('doc-purpose-1'))->assertOk();
        $this->assertDatabaseHas('company_document_sequences', [
            'company_id' => $this->company->id,
            'client_series_ref' => self::BITCOIN_SERIES,
            'client_series_purpose' => 'bitcoin',
        ]);

        // The series was made ordinary on a device that does not know its
        // documents: no ordinary number is handed out from a sequence that
        // holds Bitcoin documents, and the purpose stays.
        $this->reserve($this->bitcoin('doc-purpose-2', ['series_purpose' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['series_purpose']);
        $this->assertDatabaseHas('company_document_sequences', [
            'client_series_ref' => self::BITCOIN_SERIES,
            'client_series_purpose' => 'bitcoin',
        ]);
        $this->assertDatabaseMissing('document_number_reservations', ['issue_request_id' => 'doc-purpose-2']);

        $this->reserve($this->bitcoin('doc-purpose-bad', ['series_purpose' => 'cash']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['series_purpose']);
    }

    #[Test]
    public function an_ordinary_series_that_holds_numbers_does_not_become_a_bitcoin_series(): void
    {
        // An ordinary non-default series with one document.
        $this->reserve($this->bitcoin('doc-ordinary-1', ['series_purpose' => null]))->assertOk();

        // Another member, or a device without that document, marks the series
        // as Bitcoin: the earlier document must not be reclassified with it.
        $this->reserve($this->bitcoin('doc-bitcoin-late'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['series_purpose']);
        $this->assertDatabaseHas('company_document_sequences', [
            'client_series_ref' => self::BITCOIN_SERIES,
            'client_series_purpose' => null,
        ]);
        $this->assertDatabaseMissing('document_number_reservations', ['issue_request_id' => 'doc-bitcoin-late']);
        $this->assertSame([], app(DocumentSequenceService::class)
            ->bitcoinClientSeriesIssueIds(['doc-ordinary-1'], $this->user->id, $this->company));
    }

    #[Test]
    public function a_retried_request_must_name_the_purpose_its_number_was_reserved_under(): void
    {
        $first = $this->reserve($this->bitcoin('doc-retry'))->assertOk();

        // The same request again is idempotent.
        $this->reserve($this->bitcoin('doc-retry'))
            ->assertOk()
            ->assertJsonPath('data.number', $first->json('data.number'));

        // The series was made ordinary locally before the issue finished (its
        // only number is this unissued one): the retry is refused, and the
        // reservation and the purpose stay as they are.
        $this->reserve($this->bitcoin('doc-retry', ['series_purpose' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['series_purpose']);
        $this->assertDatabaseHas('document_number_reservations', [
            'issue_request_id' => 'doc-retry',
            'status' => 'reserved',
        ]);
        $this->assertDatabaseHas('company_document_sequences', [
            'client_series_ref' => self::BITCOIN_SERIES,
            'client_series_purpose' => 'bitcoin',
        ]);

        // A retry that names no series at all asks for another series.
        $this->reserve(['issue_request_id' => 'doc-retry'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['series_changed']);
    }

    #[Test]
    public function the_confirmation_stores_the_number_the_document_was_saved_under(): void
    {
        $service = app(DocumentSequenceService::class);
        $year = now()->format('Y');
        $confirm = fn (array $payload) => $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/number-allocator/confirm",
            ['document_type' => 'invoice', ...$payload],
        );

        // Issue interrupted after the reservation; the format of the series
        // is edited, and the same draft is issued again in the same series.
        $this->reserve($this->bitcoin('doc-reformatted'))
            ->assertOk()
            ->assertJsonPath('data.number', "XBT{$year}0001");
        // The retry itself changes nothing: the attempt may still give up.
        $this->reserve($this->bitcoin('doc-reformatted', ['series_format' => 'BTYYYYNNNNN']))
            ->assertOk()
            ->assertJsonPath('data.counter', 1)
            ->assertJsonPath('data.number', "XBT{$year}0001");

        // The client saved the document in the new format and says so.
        $confirm(['issue_request_id' => 'doc-reformatted', 'number' => "BT{$year}00001"])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.number', "BT{$year}00001");
        $this->assertSame(
            ["BT{$year}00001"],
            $service->bitcoinClientSeriesNumbers(["BT{$year}00001", "XBT{$year}0001"], $this->company, 'invoice'),
        );

        // A format the server cannot store renders another number at the
        // reservation; the confirmation brings the real one.
        $long = 'XBT-INVOICE-PAID-IN-BITCOIN-YYYY-NNNN';
        $this->reserve($this->bitcoin('doc-long-format', ['series_format' => $long]))->assertOk();
        $confirm(['issue_request_id' => 'doc-long-format', 'number' => "XBT-INVOICE-PAID-IN-BITCOIN-{$year}-0002"])->assertOk();
        $this->assertSame(
            ["XBT-INVOICE-PAID-IN-BITCOIN-{$year}-0002"],
            $service->bitcoinClientSeriesNumbers(["XBT-INVOICE-PAID-IN-BITCOIN-{$year}-0002"], $this->company, 'invoice'),
        );

        // A confirmation without the number (an older client) keeps the stored one,
        // and a reservation of the default sequence keeps the server's rendering.
        $stored = $this->reserve($this->bitcoin('doc-plain-confirm'))->assertOk()->json('data.number');
        $confirm(['issue_request_id' => 'doc-plain-confirm'])->assertOk()->assertJsonPath('data.number', $stored);
        $default = $this->reserve(['issue_request_id' => 'doc-default-seq'])->assertOk()->json('data.number');
        $confirm(['issue_request_id' => 'doc-default-seq', 'number' => 'FV-1'])->assertOk()->assertJsonPath('data.number', $default);
    }

    #[Test]
    public function the_stand_in_number_of_a_format_the_server_cannot_store_answers_no_number_match(): void
    {
        $year = now()->format('Y');
        $service = app(DocumentSequenceService::class);
        $confirm = fn (array $payload) => $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/number-allocator/confirm",
            ['document_type' => 'invoice', ...$payload],
        )->assertOk();

        // The document is issued as XBT-<year>-0001; the server cannot store
        // that format and keeps a stand-in until the confirmation arrives.
        $this->reserve($this->bitcoin('doc-stand-in', ['series_format' => 'XBT-YYYY-NNNN']))
            ->assertOk()
            ->assertJsonPath('data.number', 'X00000001');

        // No document carries the stand-in: an ordinary one numbered so is
        // not taken for a Bitcoin document. The document id answers as before.
        $this->assertSame([], $service->bitcoinClientSeriesNumbers(['X00000001'], $this->company, 'invoice'));
        $this->assertSame(
            ['doc-stand-in'],
            $service->bitcoinClientSeriesIssueIds(['doc-stand-in'], $this->user->id, $this->company, 'invoice'),
        );

        $confirm(['issue_request_id' => 'doc-stand-in', 'number' => "XBT-{$year}-0001"]);
        $this->assertSame(
            ["XBT-{$year}-0001"],
            $service->bitcoinClientSeriesNumbers(['X00000001', "XBT-{$year}-0001"], $this->company, 'invoice'),
        );

        // A number of that shape which the client itself issued and confirmed
        // is a real number.
        $this->reserve($this->bitcoin('doc-real-x', ['series_format' => 'XNNNNNNNN']))
            ->assertOk()
            ->assertJsonPath('data.number', 'X00000002');
        $confirm(['issue_request_id' => 'doc-real-x', 'number' => 'X00000002']);
        $this->assertSame(['X00000002'], $service->bitcoinClientSeriesNumbers(['X00000002'], $this->company, 'invoice'));
    }

    #[Test]
    public function a_confirmation_that_replaces_the_number_brings_its_own_hash(): void
    {
        $year = now()->format('Y');
        $confirm = fn (array $payload) => $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/number-allocator/confirm",
            ['document_type' => 'invoice', 'issue_request_id' => 'doc-two-saves', ...$payload],
        )->assertOk();
        $stored = fn () => DocumentNumberReservation::query()->where('issue_request_id', 'doc-two-saves')->firstOrFail();
        $first = str_repeat('a', 64);
        $second = str_repeat('b', 64);

        $number = $this->reserve($this->bitcoin('doc-two-saves'))->assertOk()->json('data.number');
        $confirm(['number' => $number, 'snapshot_hash' => $first, 'snapshot_format_version' => '1']);
        $this->assertSame($first, $stored()->confirmed_hash);

        // The same save confirmed again: nothing changes, whatever it carries.
        $confirm(['number' => $number, 'snapshot_hash' => $second, 'snapshot_format_version' => '2']);
        $this->assertSame($first, $stored()->confirmed_hash);
        $this->assertSame('1', $stored()->confirmed_format_version);

        // Another save of the document, under another rendering: number,
        // hash and format version all come from that confirmation.
        $confirm(['number' => "BT{$year}00001", 'snapshot_hash' => $second, 'snapshot_format_version' => '2']);
        $this->assertSame("BT{$year}00001", $stored()->number);
        $this->assertSame($second, $stored()->confirmed_hash);
        $this->assertSame('2', $stored()->confirmed_format_version);

        // Without a hash the old one is not left paired with the new number.
        $confirm(['number' => "B{$year}000001"]);
        $this->assertSame("B{$year}000001", $stored()->number);
        $this->assertNull($stored()->confirmed_hash);
        $this->assertNull($stored()->confirmed_format_version);
    }

    #[Test]
    public function a_late_confirmation_of_a_released_reservation_leaves_its_successor_alone(): void
    {
        $year = now()->format('Y');
        $base = "/api/invoicing/companies/{$this->company->id}/number-allocator";
        $confirm = fn (array $payload) => $this->actingAs($this->user)->postJson(
            "{$base}/confirm",
            ['document_type' => 'invoice', 'issue_request_id' => 'doc-reissued', ...$payload],
        )->assertOk();
        $stored = fn () => DocumentNumberReservation::query()->where('issue_request_id', 'doc-reissued')->firstOrFail();

        // Issued on one device; its confirmation is still on the way.
        $firstKey = $this->reserve($this->bitcoin('doc-reissued'))->assertOk()->json('data.reservation_key');
        $this->assertNotEmpty($firstKey);

        // The number is released (the document is being deleted) and a device
        // that still holds the draft issues it again, in another rendering.
        $this->actingAs($this->user)->postJson("{$base}/release", [
            'document_type' => 'invoice',
            'issue_request_id' => 'doc-reissued',
            'series_ref' => self::BITCOIN_SERIES,
        ])->assertOk()->assertJsonPath('data.released', true);
        $secondKey = $this->reserve($this->bitcoin('doc-reissued'))->assertOk()->json('data.reservation_key');
        $this->assertNotSame($firstKey, $secondKey);
        // A retry of the same reservation keeps its key.
        $this->assertSame($secondKey, $this->reserve($this->bitcoin('doc-reissued'))->json('data.reservation_key'));

        $second = str_repeat('b', 64);
        $confirm(['number' => "BT{$year}00001", 'snapshot_hash' => $second, 'reservation_key' => $secondKey]);

        // The first confirmation arrives now: nothing of it is stored.
        $confirm(['number' => "XBT{$year}0001", 'snapshot_hash' => str_repeat('a', 64), 'reservation_key' => $firstKey]);
        $this->assertSame("BT{$year}00001", $stored()->number);
        $this->assertSame($second, $stored()->confirmed_hash);

        // Nor does it confirm a successor that is still only reserved.
        $this->reserve($this->bitcoin('doc-reissued-2'))->assertOk();
        $this->actingAs($this->user)->postJson("{$base}/confirm", [
            'document_type' => 'invoice',
            'issue_request_id' => 'doc-reissued-2',
            'number' => 'XBT-OTHER',
            'reservation_key' => $firstKey,
        ])->assertOk()->assertJsonPath('data.status', 'reserved');
    }

    #[Test]
    public function a_release_that_names_a_client_series_never_falls_back_to_a_default_series_number(): void
    {
        $default = $this->reserve(['issue_request_id' => 'doc-default-1'])->assertOk()->json('data.number');
        $route = "/api/invoicing/companies/{$this->company->id}/number-allocator/release";

        // The Bitcoin document's own reservation is already gone (released
        // before, the answer got lost) and its number equals an ordinary one.
        $this->actingAs($this->user)->postJson($route, [
            'document_type' => 'invoice',
            'issue_request_id' => 'doc-bitcoin-gone',
            'number' => $default,
            'series_ref' => self::BITCOIN_SERIES,
        ])->assertOk()->assertJsonPath('data.released', false)->assertJsonPath('data.reason', 'not_found');
        $this->assertDatabaseHas('document_number_reservations', ['issue_request_id' => 'doc-default-1']);

        // Without a series the number lookup of the default series still works.
        $this->actingAs($this->user)->postJson($route, [
            'document_type' => 'invoice',
            'issue_request_id' => 'doc-unknown-key',
            'number' => $default,
        ])->assertOk()->assertJsonPath('data.released', true);
    }

    #[Test]
    public function a_bitcoin_reservation_answers_for_its_own_company_and_document_type_only(): void
    {
        $service = app(DocumentSequenceService::class);
        $member = User::factory()->create();
        $other = Company::create([
            'user_id' => $this->user->id,
            'legal_name' => 'Second s.r.o.',
            'jurisdiction' => CompanyJurisdiction::EuSk,
            'default_currency' => 'EUR',
            'vat_payer' => false,
        ]);

        $number = $this->reserve($this->bitcoin('doc-bitcoin-1'))->assertOk()->json('data.number');
        // Somebody else reserved the same document id in the user's other company.
        $service->reserveNumberForIssue(
            $other, 'invoice', 'doc-of-this-company', null, $member->id, null,
            'bitcoinSeriesId00009', 'XBTYYYYNNNN', 'yearly', 'bitcoin',
        );

        // A number is matched within one document type.
        $this->assertSame([$number], $service->bitcoinClientSeriesNumbers([$number], $this->company, 'invoice'));
        $this->assertSame([], $service->bitcoinClientSeriesNumbers([$number], $this->company, 'credit_note'));

        // A request that names its company is not answered by another one...
        $this->assertSame([], $service->bitcoinClientSeriesIssueIds(['doc-of-this-company'], $this->user->id, $this->company));
        // ...the company-less routes still look at every company of the user.
        $this->assertSame(['doc-of-this-company'], $service->bitcoinClientSeriesIssueIds(['doc-of-this-company'], $this->user->id));
        $this->assertSame(['doc-bitcoin-1'], $service->bitcoinClientSeriesIssueIds(['doc-bitcoin-1'], $this->user->id, $this->company));

        // The allocator keys a reservation by type as well: one made under the
        // id of an ordinary invoice in a Bitcoin series of another type does
        // not decide about the invoice.
        $this->reserve(['issue_request_id' => 'doc-ordinary-invoice'])->assertOk();
        $this->reserve($this->bitcoin('doc-ordinary-invoice', [
            'document_type' => 'quote',
            'series_ref' => 'bitcoinSeriesId00002',
        ]))->assertOk();
        $this->assertSame([], $service->bitcoinClientSeriesIssueIds(['doc-ordinary-invoice'], $this->user->id, $this->company, 'invoice'));
        $this->assertFalse($service->isIssuedInBitcoinClientSeries('doc-ordinary-invoice', $this->user->id, $this->company, 'invoice'));
        $this->assertTrue($service->isIssuedInBitcoinClientSeries('doc-ordinary-invoice', $this->user->id, $this->company, 'quote'));
        $this->assertTrue($service->isIssuedInBitcoinClientSeries('doc-bitcoin-1', $this->user->id, $this->company, 'invoice'));
    }

    #[Test]
    public function a_voided_bitcoin_reservation_still_marks_its_document(): void
    {
        $service = app(DocumentSequenceService::class);

        // The client stores the issued document before it confirms the
        // number, so a void can reach a reservation that a document carries.
        $number = $this->reserve($this->bitcoin('doc-voided'))->assertOk()->json('data.number');
        $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/number-allocator/void",
            ['document_type' => 'invoice', 'issue_request_id' => 'doc-voided'],
        )->assertOk()->assertJsonPath('data.status', 'voided');

        $this->assertTrue($service->isIssuedInBitcoinClientSeries('doc-voided', $this->user->id, $this->company, 'invoice'));
        $this->assertSame([$number], $service->bitcoinClientSeriesNumbers([$number], $this->company, 'invoice'));

        // ...and the series it stands in does not become ordinary under it.
        $this->reserve($this->bitcoin('doc-after-void', ['series_purpose' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['series_purpose']);
        $this->assertDatabaseHas('company_document_sequences', [
            'client_series_ref' => self::BITCOIN_SERIES,
            'client_series_purpose' => 'bitcoin',
        ]);
    }

    #[Test]
    public function a_series_that_holds_no_number_may_become_ordinary_again(): void
    {
        $this->reserve($this->bitcoin('doc-only'))->assertOk();
        $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/number-allocator/release",
            ['document_type' => 'invoice', 'issue_request_id' => 'doc-only'],
        )->assertOk()->assertJsonPath('data.released', true);

        $this->reserve($this->bitcoin('doc-ordinary', ['series_purpose' => null]))
            ->assertOk()
            ->assertJsonPath('data.counter', 1);
        $this->assertDatabaseHas('company_document_sequences', [
            'client_series_ref' => self::BITCOIN_SERIES,
            'client_series_purpose' => null,
        ]);
    }

    #[Test]
    public function releasing_the_top_number_lowers_only_its_own_series(): void
    {
        $this->reserve(['issue_request_id' => 'doc-default-keep'])->assertOk();
        $this->reserve($this->bitcoin('doc-bitcoin-keep'))->assertOk();
        $this->reserve($this->bitcoin('doc-bitcoin-delete'))->assertOk()->assertJsonPath('data.counter', 2);

        $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/number-allocator/release",
            ['document_type' => 'invoice', 'issue_request_id' => 'doc-bitcoin-delete'],
        )->assertOk()->assertJsonPath('data.released', true);

        // The released Bitcoin number is handed out again ...
        $this->reserve($this->bitcoin('doc-bitcoin-next'))
            ->assertOk()
            ->assertJsonPath('data.counter', 2);
        // ... and the default sequence continues where it was.
        $this->reserve(['issue_request_id' => 'doc-default-next'])
            ->assertOk()
            ->assertJsonPath('data.counter', 2);
    }

    #[Test]
    public function the_number_of_client_series_per_document_type_is_bounded(): void
    {
        for ($i = 1; $i <= DocumentSequenceService::MAX_CLIENT_SERIES_PER_TYPE; $i++) {
            $this->reserve([
                'issue_request_id' => "doc-series-{$i}",
                'series_ref' => "clientSeries{$i}",
            ])->assertOk();
        }

        $this->reserve([
            'issue_request_id' => 'doc-series-too-many',
            'series_ref' => 'clientSeriesTooMany',
        ])->assertStatus(422)->assertJsonValidationErrors(['series_ref']);
    }

    #[Test]
    public function a_malformed_series_reference_is_rejected(): void
    {
        $this->reserve(['issue_request_id' => 'doc-bad-ref', 'series_ref' => 'bad ref!'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['series_ref']);

        $this->reserve($this->bitcoin('doc-bad-period', ['series_reset_period' => 'weekly']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['series_reset_period']);
    }

    #[Test]
    public function client_series_sequences_are_not_listed_for_editing(): void
    {
        $this->reserve(['issue_request_id' => 'doc-default'])->assertOk();
        $this->reserve($this->bitcoin('doc-bitcoin'))->assertOk();

        $rows = $this->actingAs($this->user)
            ->getJson("/api/invoicing/companies/{$this->company->id}/number-series")
            ->assertOk()
            ->json('data');

        $this->assertNotEmpty($rows);
        $this->assertNotContains('XBTYYYYNNNN', array_column($rows, 'format'));
        $this->assertSame([], array_values(array_filter(
            $rows,
            fn (array $row) => $row['document_type'] === 'invoice' && ! $row['is_default'],
        )));
    }

    #[Test]
    public function a_client_series_sequence_never_becomes_the_default(): void
    {
        $this->reserve(['issue_request_id' => 'doc-default'])->assertOk();
        $this->reserve($this->bitcoin('doc-bitcoin'))->assertOk();

        $clientSequence = CompanyDocumentSequence::query()
            ->where('company_id', $this->company->id)
            ->where('client_series_ref', self::BITCOIN_SERIES)
            ->firstOrFail();

        $this->actingAs($this->user)->patchJson(
            "/api/invoicing/companies/{$this->company->id}/number-series/{$clientSequence->id}",
            [
                'name' => 'Bitcoin',
                'document_type' => 'invoice',
                'format' => 'XBTYYYYNNNN',
                'reset_period' => 'yearly',
                'is_default' => true,
            ],
        )->assertStatus(422)->assertJsonValidationErrors(['series']);

        $this->assertFalse((bool) $clientSequence->fresh()->is_default);
    }
}
