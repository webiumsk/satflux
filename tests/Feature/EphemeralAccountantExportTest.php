<?php

namespace Tests\Feature;

use App\Enums\CompanyJurisdiction;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Invoicing\DocumentSequenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ZipArchive;

class EphemeralAccountantExportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Company}
     */
    private function proUserWithCompany(): array
    {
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
        $user = User::factory()->create();
        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'expires_at' => now()->addYear(),
        ]);
        $company = Company::create([
            'user_id' => $user->id,
            'legal_name' => 'Bridge s.r.o.',
            'jurisdiction' => CompanyJurisdiction::EuSk,
            'default_currency' => 'EUR',
            'registration_number' => '47615681',
            'country' => 'SK',
            'vat_payer' => true,
            'vat_status' => 'payer',
        ]);

        return [$user, $company];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        $document = [
            'contact' => ['name' => 'Client Ltd', 'registration_number' => '12345678', 'country' => 'SK'],
            'document' => [
                'type' => 'invoice',
                'status' => 'issued',
                'number' => 'LOCAL-2026-001',
                'issue_date' => '2026-03-05',
                'due_date' => '2026-03-19',
                'currency' => 'EUR',
                'pdf_locale' => 'sk',
            ],
            'lines' => [
                ['name' => 'Consulting', 'quantity' => 1, 'unit' => 'h', 'unit_price' => 100, 'tax_rate' => 23],
            ],
        ];

        return array_merge([
            'company' => [
                'legal_name' => 'Local Studio s.r.o.',
                'registration_number' => '47615681',
                'street' => 'Main 1',
                'city' => 'Bratislava',
                'postal_code' => '81101',
                'country' => 'SK',
                'default_currency' => 'EUR',
                'jurisdiction' => 'eu_sk',
                'vat_payer' => true,
                'vat_status' => 'payer',
            ],
            'documents' => [$document],
            'expenses' => [
                [
                    'internal_number' => 'EXP20260001',
                    'external_number' => 'IN-7788',
                    'supplier_name' => 'Supplier s.r.o.',
                    'issue_date' => '2026-03-02',
                    'total' => 88.5,
                    'currency' => 'EUR',
                    'status' => 'recorded',
                    'attachments' => [
                        ['filename' => 'faktura.pdf', 'mime' => 'application/pdf', 'content_base64' => base64_encode('%PDF-1.4 fake')],
                    ],
                ],
            ],
            'options' => ['from' => '2026-03-01', 'to' => '2026-03-31'],
        ], $overrides);
    }

    /**
     * @return array<string, string>
     */
    private function zipEntries(string $binary): array
    {
        $path = tempnam(sys_get_temp_dir(), 'acc-');
        file_put_contents($path, $binary);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($path);
        ksort($entries);

        return $entries;
    }

    #[Test]
    public function local_first_client_downloads_a_package_without_persisting_anything(): void
    {
        [$user] = $this->proUserWithCompany();

        $response = $this->actingAs($user)->postJson('/api/invoicing/ephemeral/accountant-export', $this->payload());

        $response->assertOk();
        $this->assertStringContainsString('application/zip', (string) $response->headers->get('content-type'));

        $entries = $this->zipEntries($response->getContent());
        $this->assertSame([
            'csv/issued.csv',
            'csv/received.csv',
            'csv/vat_summary.csv',
            'issued/LOCAL-2026-001.isdoc',
            'issued/LOCAL-2026-001.pdf',
            'manifest.txt',
            'pohoda/invoices.xml',
            'received/EXP20260001/faktura.pdf',
        ], array_keys($entries));
        $this->assertSame('%PDF-1.4 fake', $entries['received/EXP20260001/faktura.pdf']);
        $this->assertStringContainsString('IN-7788', $entries['pohoda/invoices.xml']);

        $this->assertDatabaseCount('business_documents', 0);
        $this->assertDatabaseCount('business_expenses', 0);
        $this->assertDatabaseCount('business_expense_attachments', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'business_document.ephemeral_accountant_export']);
    }

    #[Test]
    public function company_scoped_variant_uses_the_route_company(): void
    {
        [$user, $company] = $this->proUserWithCompany();

        $response = $this->actingAs($user)->postJson(
            "/api/invoicing/companies/{$company->id}/documents/ephemeral/accountant-export",
            $this->payload(),
        );

        $response->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'business_document.ephemeral_accountant_export',
            'target_id' => $company->id,
        ]);
    }

    #[Test]
    public function the_count_of_documents_left_out_by_their_series_goes_to_the_audit_log_only(): void
    {
        [$user] = $this->proUserWithCompany();

        $payload = $this->payload();
        $payload['options']['excluded_series_documents'] = 3;

        $response = $this->actingAs($user)->postJson('/api/invoicing/ephemeral/accountant-export', $payload);

        $response->assertOk();
        $manifest = $this->zipEntries($response->getContent())['manifest.txt'];
        $this->assertStringContainsString('Vystavene doklady: 1', $manifest);
        // The package does not mention the left-out documents.
        $this->assertStringNotContainsString('Bitcoin', $manifest);
        $this->assertStringNotContainsString('nie je zaradenych', $manifest);

        $audit = AuditLog::query()
            ->where('action', 'business_document.ephemeral_accountant_export')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(3, $audit->metadata['excluded_series_documents'] ?? null);
    }

    #[Test]
    public function a_document_numbered_in_a_bitcoin_series_is_dropped_even_when_the_client_sends_it(): void
    {
        [$user, $company] = $this->proUserWithCompany();

        // The number of this document was reserved in a Bitcoin series.
        $this->actingAs($user)->postJson(
            "/api/invoicing/companies/{$company->id}/number-allocator/reserve",
            [
                'document_type' => 'invoice',
                'issue_request_id' => 'evolu-doc-bitcoin-reserved',
                'series_ref' => 'bitcoinSeriesId00001',
                'series_format' => 'XBTYYYYNNNN',
                'series_reset_period' => 'yearly',
                'series_purpose' => 'bitcoin',
            ],
        )->assertOk();

        // A stale tab or an older client build still sends it, next to an ordinary one.
        $payload = $this->payload();
        $ordinary = $payload['documents'][0];
        $bitcoin = $ordinary;
        $bitcoin['evolu_document_id'] = 'evolu-doc-bitcoin-reserved';
        $bitcoin['document']['number'] = 'XBT20260001';
        $ordinary['evolu_document_id'] = 'evolu-doc-ordinary';
        $payload['documents'] = [$ordinary, $bitcoin];

        $response = $this->actingAs($user)->postJson('/api/invoicing/ephemeral/accountant-export', $payload);

        $response->assertOk();
        $entries = $this->zipEntries($response->getContent());
        $this->assertArrayHasKey('issued/LOCAL-2026-001.pdf', $entries);
        $this->assertArrayNotHasKey('issued/XBT20260001.pdf', $entries);
        $this->assertArrayNotHasKey('issued/XBT20260001.isdoc', $entries);
        $this->assertStringNotContainsString('XBT20260001', $entries['csv/issued.csv']);
        $this->assertStringNotContainsString('XBT20260001', $entries['pohoda/invoices.xml']);
        $this->assertStringContainsString('Vystavene doklady: 1', $entries['manifest.txt']);
        $this->assertStringNotContainsString('XBT', $entries['manifest.txt']);
    }

    #[Test]
    public function a_bitcoin_reservation_of_another_document_type_does_not_drop_the_document(): void
    {
        [$user, $company] = $this->proUserWithCompany();

        // Somebody admitted to the company reserved a Bitcoin QUOTE number
        // under the id of an ordinary invoice.
        $this->actingAs($user)->postJson(
            "/api/invoicing/companies/{$company->id}/number-allocator/reserve",
            [
                'document_type' => 'quote',
                'issue_request_id' => 'evolu-doc-ordinary',
                'series_ref' => 'bitcoinSeriesId00002',
                'series_format' => 'XBQYYYYNNNN',
                'series_reset_period' => 'yearly',
                'series_purpose' => 'bitcoin',
            ],
        )->assertOk();

        $payload = $this->payload();
        $payload['documents'][0]['evolu_document_id'] = 'evolu-doc-ordinary';

        $response = $this->actingAs($user)->postJson(
            "/api/invoicing/companies/{$company->id}/documents/ephemeral/accountant-export",
            $payload,
        );

        $response->assertOk();
        $entries = $this->zipEntries($response->getContent());
        $this->assertArrayHasKey('issued/LOCAL-2026-001.pdf', $entries);
        $this->assertStringContainsString('Vystavene doklady: 1', $entries['manifest.txt']);
    }

    #[Test]
    public function a_bitcoin_series_document_without_its_id_is_dropped_by_its_number(): void
    {
        [$user, $company] = $this->proUserWithCompany();
        $number = 'XBT'.now()->year.'0001';

        $this->actingAs($user)->postJson(
            "/api/invoicing/companies/{$company->id}/number-allocator/reserve",
            [
                'document_type' => 'invoice',
                'issue_request_id' => 'evolu-doc-bitcoin-reserved',
                'series_ref' => 'bitcoinSeriesId00001',
                'series_format' => 'XBTYYYYNNNN',
                'series_reset_period' => 'yearly',
                'series_purpose' => 'bitcoin',
            ],
        )->assertOk()->assertJsonPath('data.number', $number);

        // A data-only export sends no document id with its items.
        $payload = $this->payload();
        $ordinary = $payload['documents'][0];
        $bitcoin = $ordinary;
        $bitcoin['document']['number'] = $number;
        unset($ordinary['evolu_document_id'], $bitcoin['evolu_document_id']);
        $payload['documents'] = [$ordinary, $bitcoin];

        $response = $this->actingAs($user)->postJson(
            "/api/invoicing/companies/{$company->id}/documents/ephemeral/accountant-export",
            $payload,
        );

        $response->assertOk();
        $entries = $this->zipEntries($response->getContent());
        $this->assertStringContainsString('LOCAL-2026-001', $entries['csv/issued.csv']);
        $this->assertStringNotContainsString($number, $entries['csv/issued.csv']);
        $this->assertStringContainsString('Vystavene doklady: 1', $entries['manifest.txt']);
    }

    #[Test]
    public function the_same_number_in_a_bitcoin_series_of_another_company_drops_nothing(): void
    {
        [$user, $company] = $this->proUserWithCompany();
        $other = Company::create([
            'user_id' => $user->id,
            'legal_name' => 'Second s.r.o.',
            'jurisdiction' => CompanyJurisdiction::EuSk,
            'default_currency' => 'EUR',
            'registration_number' => '36421928',
            'country' => 'SK',
        ]);
        $number = 'XBT'.now()->year.'0001';

        // The user's other company holds this number in its Bitcoin series.
        app(DocumentSequenceService::class)->reserveNumberForIssue(
            $other,
            'invoice',
            'evolu-doc-of-the-other-company',
            null,
            $user->id,
            null,
            'bitcoinSeriesId00002',
            'XBTYYYYNNNN',
            'yearly',
            'bitcoin',
        );

        // Here it is an ordinary document, sent without its id. The payload
        // names this company, so the route without a company knows it too.
        $payload = $this->payload();
        $payload['company']['legal_name'] = $company->legal_name;
        $payload['documents'][0]['document']['number'] = $number;
        unset($payload['documents'][0]['evolu_document_id']);

        foreach ([
            "/api/invoicing/companies/{$company->id}/documents/ephemeral/accountant-export",
            '/api/invoicing/ephemeral/accountant-export',
        ] as $route) {
            $response = $this->actingAs($user)->postJson($route, $payload);

            $response->assertOk();
            $this->assertStringContainsString($number, $this->zipEntries($response->getContent())['csv/issued.csv']);
        }
    }

    #[Test]
    public function the_company_less_route_drops_a_bitcoin_series_document_without_its_id_by_its_number(): void
    {
        [$user, $company] = $this->proUserWithCompany();
        $number = 'XBT'.now()->year.'0001';

        app(DocumentSequenceService::class)->reserveNumberForIssue(
            $company,
            'invoice',
            'evolu-doc-bitcoin-reserved',
            null,
            $user->id,
            null,
            'bitcoinSeriesId00001',
            'XBTYYYYNNNN',
            'yearly',
            'bitcoin',
        );

        // The browser asks this route first. A build that does not know the
        // series rule sends the item, and a data-only export sends no id.
        // The company is found by the identity in the payload (case and
        // surrounding spaces do not matter), as the allocator client finds it.
        $payload = $this->payload();
        $payload['company']['legal_name'] = '  BRIDGE s.r.o. ';
        $ordinary = $payload['documents'][0];
        $bitcoin = $ordinary;
        $bitcoin['document']['number'] = $number;
        unset($ordinary['evolu_document_id'], $bitcoin['evolu_document_id']);
        $payload['documents'] = [$ordinary, $bitcoin];

        $response = $this->actingAs($user)->postJson('/api/invoicing/ephemeral/accountant-export', $payload);

        $response->assertOk();
        $entries = $this->zipEntries($response->getContent());
        $this->assertStringContainsString('LOCAL-2026-001', $entries['csv/issued.csv']);
        $this->assertStringNotContainsString($number, $entries['csv/issued.csv']);
        $this->assertStringContainsString('Vystavene doklady: 1', $entries['manifest.txt']);
    }

    #[Test]
    public function the_company_less_route_picks_the_company_the_allocator_client_would_pick(): void
    {
        [$user, $company] = $this->proUserWithCompany();
        $number = 'XBT'.now()->year.'0001';

        // Same name twice: this one without a registration number, the other
        // with a number that is not the payload's. The client reserves in the
        // first (the second is a different company), so its numbers answer.
        $company->update(['registration_number' => null]);
        Company::create([
            'user_id' => $user->id,
            'legal_name' => 'Bridge s.r.o.',
            'jurisdiction' => CompanyJurisdiction::EuSk,
            'default_currency' => 'EUR',
            'registration_number' => '36421928',
            'country' => 'SK',
        ]);
        app(DocumentSequenceService::class)->reserveNumberForIssue(
            $company,
            'invoice',
            'evolu-doc-bitcoin-reserved',
            null,
            $user->id,
            null,
            'bitcoinSeriesId00001',
            'XBTYYYYNNNN',
            'yearly',
            'bitcoin',
        );

        $payload = $this->payload();
        $payload['company']['legal_name'] = 'Bridge s.r.o.';
        $ordinary = $payload['documents'][0];
        $bitcoin = $ordinary;
        $bitcoin['document']['number'] = $number;
        unset($ordinary['evolu_document_id'], $bitcoin['evolu_document_id']);
        $payload['documents'] = [$ordinary, $bitcoin];

        $response = $this->actingAs($user)->postJson('/api/invoicing/ephemeral/accountant-export', $payload);

        $response->assertOk();
        $entries = $this->zipEntries($response->getContent());
        $this->assertStringContainsString('LOCAL-2026-001', $entries['csv/issued.csv']);
        $this->assertStringNotContainsString($number, $entries['csv/issued.csv']);
    }

    #[Test]
    public function the_company_less_route_matches_no_number_when_the_payload_names_no_single_company(): void
    {
        [$user, $company] = $this->proUserWithCompany();
        $number = 'XBT'.now()->year.'0001';

        app(DocumentSequenceService::class)->reserveNumberForIssue(
            $company,
            'invoice',
            'evolu-doc-bitcoin-reserved',
            null,
            $user->id,
            null,
            'bitcoinSeriesId00001',
            'XBTYYYYNNNN',
            'yearly',
            'bitcoin',
        );

        $unknown = $this->payload();
        $unknown['documents'][0]['document']['number'] = $number;
        unset($unknown['documents'][0]['evolu_document_id']);

        // Two companies of the name, neither with the registration number of
        // the payload: the name alone does not say which one is meant.
        $company->update(['registration_number' => null]);
        Company::create([
            'user_id' => $user->id,
            'legal_name' => 'Bridge s.r.o.',
            'jurisdiction' => CompanyJurisdiction::EuSk,
            'default_currency' => 'EUR',
            'country' => 'SK',
        ]);
        $ambiguous = $unknown;
        $ambiguous['company']['legal_name'] = 'Bridge s.r.o.';

        // Without a registration number the payload matches both exactly.
        // The client would reserve in the older one - unless the company is
        // shared, where it uses the company the share names - so the payload
        // alone does not say which of the two the package is for.
        $duplicates = $ambiguous;
        $duplicates['company']['registration_number'] = null;

        // $unknown names a company the user does not have ("Local Studio").
        foreach ([$unknown, $ambiguous, $duplicates] as $payload) {
            $response = $this->actingAs($user)->postJson('/api/invoicing/ephemeral/accountant-export', $payload);

            $response->assertOk();
            $this->assertStringContainsString($number, $this->zipEntries($response->getContent())['csv/issued.csv']);
        }
    }

    #[Test]
    public function a_bitcoin_series_document_issued_by_another_member_is_dropped_on_the_company_less_route(): void
    {
        [$user, $company] = $this->proUserWithCompany();
        $member = User::factory()->create();

        // Reserved by another member of the shared company.
        app(DocumentSequenceService::class)->reserveNumberForIssue(
            $company,
            'invoice',
            'evolu-doc-reserved-by-member',
            null,
            $member->id,
            null,
            'bitcoinSeriesId00001',
            'XBTYYYYNNNN',
            'yearly',
            'bitcoin',
        );

        $payload = $this->payload();
        $ordinary = $payload['documents'][0];
        $bitcoin = $ordinary;
        $bitcoin['evolu_document_id'] = 'evolu-doc-reserved-by-member';
        $bitcoin['document']['number'] = 'XBT-MEMBER-1';
        $ordinary['evolu_document_id'] = 'evolu-doc-ordinary';
        $payload['documents'] = [$ordinary, $bitcoin];

        // The owner exports through the route that names no company.
        $response = $this->actingAs($user)->postJson('/api/invoicing/ephemeral/accountant-export', $payload);

        $response->assertOk();
        $entries = $this->zipEntries($response->getContent());
        $this->assertStringNotContainsString('XBT-MEMBER-1', $entries['csv/issued.csv']);
        $this->assertStringContainsString('Vystavene doklady: 1', $entries['manifest.txt']);
    }

    #[Test]
    public function expenses_only_period_is_allowed(): void
    {
        [$user] = $this->proUserWithCompany();

        $response = $this->actingAs($user)->postJson(
            '/api/invoicing/ephemeral/accountant-export',
            $this->payload(['documents' => []]),
        );

        $response->assertOk();
        $this->assertArrayHasKey('received/EXP20260001/faktura.pdf', $this->zipEntries($response->getContent()));
    }

    #[Test]
    public function invalid_attachment_mime_and_missing_options_are_rejected(): void
    {
        [$user] = $this->proUserWithCompany();
        $payload = $this->payload();
        $payload['expenses'][0]['attachments'][0]['mime'] = 'application/x-msdownload';

        $this->actingAs($user)
            ->postJson('/api/invoicing/ephemeral/accountant-export', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['expenses.0.attachments.0.mime']);

        $this->actingAs($user)
            ->postJson('/api/invoicing/ephemeral/accountant-export', $this->payload(['options' => []]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['options.from']);
    }

    #[Test]
    public function oversized_attachment_budget_returns_413(): void
    {
        [$user] = $this->proUserWithCompany();
        config(['invoicing.accountant_export_max_attachment_bytes' => 1_000]);
        $payload = $this->payload();
        $payload['expenses'][0]['attachments'] = [
            ['filename' => 'big.pdf', 'mime' => 'application/pdf', 'content_base64' => base64_encode(str_repeat('x', 2_000))],
        ];

        $this->actingAs($user)
            ->postJson('/api/invoicing/ephemeral/accountant-export', $payload)
            ->assertStatus(413);
    }

    #[Test]
    public function row_cap_is_enforced_on_the_ephemeral_payload(): void
    {
        [$user] = $this->proUserWithCompany();
        config(['invoicing.accountant_export_max_rows' => 1]);
        $payload = $this->payload();
        $payload['expenses'][] = array_merge($payload['expenses'][0], ['internal_number' => 'EXP20260002', 'attachments' => []]);

        $this->actingAs($user)
            ->postJson('/api/invoicing/ephemeral/accountant-export', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['expenses']);
    }

    #[Test]
    public function unauthenticated_requests_are_rejected(): void
    {
        $this->postJson('/api/invoicing/ephemeral/accountant-export', $this->payload())
            ->assertStatus(401);
    }
}
