<?php

namespace Tests\Feature;

use App\Enums\BusinessDocumentStatus;
use App\Enums\CompanyJurisdiction;
use App\Models\AuditLog;
use App\Models\BusinessDocument;
use App\Models\BusinessDocumentLine;
use App\Models\Company;
use App\Models\ExpenseIsdocCreditBalance;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Invoicing\BusinessDocumentIsdocService;
use App\Services\Invoicing\BusinessExpenseIsdocQuotaService;
use App\Services\Invoicing\BusinessExpensePdfTextImportService;
use App\Support\Invoicing\ExpensePaymentReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SyntheticFacturX;
use Tests\TestCase;

class BusinessExpensePdfTextImportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        config(['access.free_pro_enabled' => false]);
        Storage::fake('local');
        $plan = SubscriptionPlan::create([
            'code' => 'pro', 'name' => 'pro', 'display_name' => 'Pro',
            'price_eur' => 99, 'billing_period' => 'year', 'max_stores' => 3,
            'max_api_keys' => 3, 'features' => ['business_invoicing'], 'is_active' => true,
        ]);
        $this->user = User::factory()->create();
        Subscription::create([
            'user_id' => $this->user->id, 'plan_id' => $plan->id, 'status' => 'active',
            'starts_at' => now(), 'expires_at' => now()->addYear(),
        ]);
        $this->company = Company::create([
            'user_id' => $this->user->id, 'legal_name' => 'Synthetic buyer s.r.o.',
            'jurisdiction' => CompanyJurisdiction::EuSk, 'default_currency' => 'EUR',
            'registration_number' => '12345678', 'street' => 'Synthetic street 1',
            'city' => 'Synthetic city', 'postal_code' => '00000', 'country' => 'SK',
            'vat_payer' => false,
        ]);
    }

    /** @return array<string, array{bool}> */
    public static function storageModes(): array
    {
        return ['server' => [false], 'ephemeral' => [true]];
    }

    private function root(bool $ephemeral): string
    {
        return $ephemeral ? '/api/invoicing/ephemeral/expenses/'
            : "/api/invoicing/companies/{$this->company->id}/expenses/";
    }

    private function invoice(): string
    {
        return "Supplier: Synthetic carrier s.r.o.\nIBAN: SK6807200002891987426353\nCustomer: Synthetic buyer\nInvoice no.: INV-001\nInvoice date: 2026-11-01\nDue date: 2026-11-15\nVariable symbol: 0000123\nTotal due: 19.50 EUR";
    }

    /** Create an actual small PDF with only synthetic contents and optional attachment. */
    private function pdf(string|array $text, string|array|null $embedded = null, int $pages = 1, bool $embeddedType = true, bool $inlineFileSpec = false, ?string $flateStream = null): UploadedFile
    {
        $pages = is_array($text) ? count($text) : $pages;
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
        $kids = [];
        for ($i = 0; $i < $pages; $i++) {
            $page = count($objects) + 1;
            $content = $page + 1;
            $kids[] = "{$page} 0 R";
            $contents = "{$content} 0 R";
            if ($flateStream !== null) {
                $contents = '['.$contents.' '.($content + 1).' 0 R]';
            }
            $objects[$page] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contents} >>";
            $stream = "BT /F1 10 Tf 40 790 Td\n";
            foreach (explode("\n", is_array($text) ? $text[$i] : $text) as $line) {
                $line = mb_convert_encoding($line, 'Windows-1252', 'UTF-8');
                $line = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
                $stream .= "({$line}) Tj 0 -15 Td\n";
            }
            $stream .= 'ET';
            $objects[$content] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
            if ($flateStream !== null) {
                $objects[$content + 1] = '<< /Filter /FlateDecode /Length '.strlen($flateStream)." >>\nstream\n{$flateStream}\nendstream";
            }
        }
        $objects[2] = '<< /Type /Pages /Count '.$pages.' /Kids ['.implode(' ', $kids).'] >>';
        if (is_array($embedded)) {
            $names = '';
            foreach ($embedded as $index => $attachment) {
                $stream = count($objects) + 1;
                // Without the type flag only the first of several attachment streams carries the optional type.
                $objects[$stream] = '<< '.($embeddedType || $index === 0 ? '/Type /EmbeddedFile ' : '').'/Subtype /application#2Fxml /Length '.strlen($attachment)." >>\nstream\n{$attachment}\nendstream";
                $objects[$stream + 1] = "<< /Type /Filespec /F (attachment-{$index}.xml) /EF << /F {$stream} 0 R >> >>";
                $names .= "(attachment-{$index}.xml) ".($stream + 1).' 0 R ';
            }
            $objects[1] = "<< /Type /Catalog /Pages 2 0 R /Names << /EmbeddedFiles << /Names [{$names}] >> >> >>";
        } elseif ($embedded !== null) {
            $stream = count($objects) + 1;
            $file = $stream + 1;
            $objects[$stream] = '<< '.($embeddedType ? '/Type /EmbeddedFile ' : '').'/Subtype /application#2Fxml /Length '.strlen($embedded)." >>\nstream\n{$embedded}\nendstream";
            $fileSpec = "<< /Type /Filespec /F (invoice.isdoc) /EF << /F {$stream} 0 R >> >>";
            if ($inlineFileSpec) {
                $objects[1] = "<< /Type /Catalog /Pages 2 0 R /Names << /EmbeddedFiles << /Names [(invoice.isdoc) {$fileSpec}] >> >> >>";
            } else {
                $objects[$file] = $fileSpec;
                $objects[1] = "<< /Type /Catalog /Pages 2 0 R /Names << /EmbeddedFiles << /Names [(invoice.isdoc) {$file} 0 R] >> >> >>";
            }
        }
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= 'trailer << /Size '.(count($objects) + 1).' /Root 1 0 R >>'."\nstartxref\n{$xref}\n%%EOF\n";

        return UploadedFile::fake()->createWithContent('synthetic.pdf', $pdf);
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function detection_offers_text_draft_without_returning_fields_or_using_quota(bool $ephemeral): void
    {
        $this->actingAs($this->user)->postJson($this->root($ephemeral).'detect-isdoc', ['file' => $this->pdf($this->invoice())])
            ->assertOk()->assertJsonPath('data.has_isdoc', false)
            ->assertJsonPath('data.extraction_source', 'pdf_text')->assertJsonPath('data.quota.used', 0)
            ->assertJsonMissingPath('data.total')->assertJsonMissingPath('data.text')
            ->assertJsonMissingPath('data.supplier_iban');
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function text_extraction_returns_a_reviewable_draft_and_records_one_usage(bool $ephemeral): void
    {
        $this->actingAs($this->user)->postJson($this->root($ephemeral).'extract', ['file' => $this->pdf($this->invoice())])
            ->assertOk()->assertJsonPath('data.source', 'pdf_text')
            ->assertJsonPath('data.payment_review_required', true)
            ->assertJsonPath('data.external_number', 'INV-001')
            ->assertJsonPath('data.variable_symbol', '0000123')
            ->assertJsonPath('data.supplier_iban', 'SK6807200002891987426353')
            ->assertJsonPath('data.total', 19.5)->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('quota.used', 1)->assertJsonMissingPath('data.mark_paid')
            ->assertJsonMissingPath('data.paid_at')->assertJsonMissingPath('data.text');
        $audit = AuditLog::where('action', BusinessExpenseIsdocQuotaService::EXTRACT_ACTION)->sole();
        $this->assertSame($this->user->id, $audit->user_id);
        $this->assertNull($audit->target_id);
        $this->assertSame($ephemeral ? ['billing' => 'free'] : ['company_id' => $this->company->id, 'billing' => 'free'], $audit->metadata);
        $this->assertNoExpenseStored();
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function english_pdf_with_joined_invoice_number_offers_and_prefills_an_expense_draft(bool $ephemeral): void
    {
        $text = "Invoice\nInvoice number7F00ABCD-00000042\nDate of issue February 29, 2028\nDate due March 5, 2028\nBill to: Synthetic buyer\nSubtotal\t€40.00\nTotal\t€48.00\nAmount due\t€48.00";
        $this->actingAs($this->user)->postJson($this->root($ephemeral).'detect-isdoc', ['file' => $this->pdf($text)])
            ->assertOk()->assertJsonPath('data.extraction_source', 'pdf_text')->assertJsonPath('data.quota.used', 0);
        $this->postJson($this->root($ephemeral).'extract', ['file' => $this->pdf($text)])
            ->assertOk()->assertJsonPath('data.source', 'pdf_text')
            ->assertJsonPath('data.external_number', '7F00ABCD-00000042')
            ->assertJsonPath('data.issue_date', '2028-02-29')->assertJsonPath('data.due_date', '2028-03-05')
            ->assertJsonPath('data.total', 48)->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('data.payment_review_required', true)->assertJsonMissingPath('data.supplier_name')
            ->assertJsonPath('quota.used', 1);
        $this->assertNoExpenseStored();
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function hosting_invoice_with_a_numbered_heading_and_dollar_totals_prefills_an_expense_draft(bool $ephemeral): void
    {
        $text = "UNPAID\nSynthetic Hosting LLC\nVAT Number: EU100000000\nInvoice #100042\nInvoice Date: 03.11.2026\nDue Date: 10.11.2026\nInvoiced To\nSynthetic buyer\nSub Total $48.50\nCredit $0.00\nTotal $48.50\nBalance $48.50";
        $this->actingAs($this->user)->postJson($this->root($ephemeral).'detect-isdoc', ['file' => $this->pdf($text)])
            ->assertOk()->assertJsonPath('data.extraction_source', 'pdf_text')->assertJsonPath('data.quota.used', 0);
        $this->postJson($this->root($ephemeral).'extract', ['file' => $this->pdf($text)])
            ->assertOk()->assertJsonPath('data.source', 'pdf_text')
            ->assertJsonPath('data.external_number', '100042')
            ->assertJsonPath('data.issue_date', '2026-11-03')->assertJsonPath('data.due_date', '2026-11-10')
            ->assertJsonPath('data.total', 48.50)->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.payment_review_required', true)
            ->assertJsonPath('data.supplier_name', 'Synthetic Hosting LLC')->assertJsonPath('data.supplier_inferred', true)
            ->assertJsonMissingPath('data.supplier_iban')->assertJsonPath('quota.used', 1);
        $this->assertNoExpenseStored();
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function vat_invoice_with_an_empty_compressed_stream_returns_the_gross_total(bool $ephemeral): void
    {
        $text = "VAT Invoice\nVAT Invoice Number: VAT-0042\nVAT Invoice Date: 2028-03-04\nSynthetic service\tUSD 50.00\nExchange rate: 1 USD = 0.80 EUR\nTOTAL AMOUNT\tEUR 48.00\nTOTAL VAT\tEUR 8.00";
        $stream = gzcompress('');
        $this->assertIsString($stream);
        $file = $this->pdf($text, flateStream: $stream);
        $this->actingAs($this->user)->postJson($this->root($ephemeral).'detect-isdoc', ['file' => $file])
            ->assertOk()->assertJsonPath('data.extraction_source', 'pdf_text')->assertJsonPath('data.quota.used', 0);
        $this->postJson($this->root($ephemeral).'extract', ['file' => $file])
            ->assertOk()->assertJsonPath('data.external_number', 'VAT-0042')->assertJsonPath('data.issue_date', '2028-03-04')
            ->assertJsonPath('data.total', 48)->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('data.payment_review_required', true)->assertJsonMissingPath('data.supplier_name')
            ->assertJsonPath('quota.used', 1);
        $this->assertNoExpenseStored();
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function invalid_compressed_streams_reject_an_otherwise_readable_invoice(bool $ephemeral): void
    {
        $file = $this->pdf($this->invoice(), flateStream: 'invalid compressed data');
        $this->actingAs($this->user);
        foreach (['detect-isdoc', 'extract'] as $action) {
            $this->postJson($this->root($ephemeral).$action, ['file' => $file])
                ->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function an_addressee_repeated_in_the_postal_window_is_not_a_payment_recipient(bool $ephemeral): void
    {
        $text = "BANK DETAILS\nIBAN\nBIC/SWIFT\nSynthetic Savings s.r.o.\nSK6807200002891987426353\nBREXSKBX\nSynthetic Shop Ltd.\n1 Example Street\nCustomer:\nSynthetic Shop Ltd.\nInvoice no.: INV-001\nTotal due: 19.50 EUR";
        $this->actingAs($this->user)->postJson($this->root($ephemeral).'extract', ['file' => $this->pdf($text)])
            ->assertOk()->assertJsonMissingPath('data.supplier_name')->assertJsonMissingPath('data.title')
            ->assertJsonPath('data.supplier_iban', 'SK6807200002891987426353')->assertJsonPath('data.total', 19.5)
            ->assertJsonPath('data.payment_review_required', true);
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function detection_and_extraction_accept_the_same_invoice_number_in_a_paginated_footer(bool $ephemeral): void
    {
        $text = "Invoice no.: 000123\nInvoice no.: 000123        strana 1/1";
        $this->actingAs($this->user)->postJson($this->root($ephemeral).'detect-isdoc', ['file' => $this->pdf($text)])
            ->assertOk()->assertJsonPath('data.extraction_source', 'pdf_text');
        $this->postJson($this->root($ephemeral).'extract', ['file' => $this->pdf($text)])
            ->assertOk()->assertJsonPath('data.external_number', '000123')->assertJsonPath('data.payment_review_required', true);
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function quota_remains_required_before_text_extraction_and_detection_remains_free(bool $ephemeral): void
    {
        config(['invoicing.expense_isdoc_extract_free_limit' => 0]);
        $this->actingAs($this->user)->postJson($this->root($ephemeral).'extract', [
            'file' => UploadedFile::fake()->createWithContent('synthetic.pdf', '%PDF invalid'),
        ])->assertUnprocessable()->assertJsonValidationErrors('quota');
        $this->postJson($this->root($ephemeral).'detect-isdoc', ['file' => $this->pdf($this->invoice())])
            ->assertOk()->assertJsonPath('data.extraction_source', 'pdf_text')->assertJsonPath('data.quota.can_extract', false);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    #[Test]
    public function purchased_text_extraction_uses_only_the_authenticated_users_existing_credit(): void
    {
        config(['invoicing.expense_isdoc_extract_free_limit' => 0]);
        $other = User::factory()->create();
        ExpenseIsdocCreditBalance::create(['user_id' => $this->user->id, 'balance' => 2]);
        ExpenseIsdocCreditBalance::create(['user_id' => $other->id, 'balance' => 7]);
        $this->actingAs($this->user)->postJson($this->root(true).'extract', ['file' => $this->pdf($this->invoice())])
            ->assertOk()->assertJsonPath('quota.purchased_credits', 1);
        $this->assertSame(7, (int) ExpenseIsdocCreditBalance::where('user_id', $other->id)->value('balance'));
        $this->assertSame(['billing' => 'purchased'], AuditLog::where('user_id', $this->user->id)->sole()->metadata);
    }

    #[Test]
    public function malformed_empty_and_over_limit_pdfs_do_not_consume_quota_or_leak_text(): void
    {
        $files = [
            UploadedFile::fake()->createWithContent('synthetic.pdf', '%PDF invalid PRIVATE-SYNTHETIC-MARKER'),
            $this->pdf(''), $this->pdf('ordinary document'),
            $this->pdf($this->invoice(), null, 26),
            $this->pdf('Invoice no.: INV-001'.str_repeat('x', 200001)),
        ];
        $this->actingAs($this->user);
        foreach ($files as $file) {
            $response = $this->postJson($this->root(true).'extract', ['file' => $file]);
            $response->assertUnprocessable()->assertJsonValidationErrors('file');
            $this->assertStringNotContainsString('PRIVATE-SYNTHETIC-MARKER', $response->getContent());
        }
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    public function embedded_xml_failures_never_downgrade_to_the_visible_text(): void
    {
        $this->actingAs($this->user);
        foreach (['<?xml version="1.0"?><Invoice broken>', str_repeat('x', 262144).'<?xml version="1.0"?><Invoice/>'] as $case => $xml) {
            $detection = $this->postJson($this->root(true).'detect-isdoc', ['file' => $this->pdf($this->invoice(), $xml)]);
            if ($case === 0) {
                $detection->assertUnprocessable()->assertJsonValidationErrors('file');
                $this->assertStringNotContainsString('Premature end', $detection->getContent());
            } else {
                $detection->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', null);
            }
            $this->postJson($this->root(true).'extract', ['file' => $this->pdf($this->invoice(), $xml)])
                ->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function file_specification_references_keep_untyped_embedded_streams_off_the_text_path(bool $ephemeral): void
    {
        $this->actingAs($this->user);
        foreach ([false, true] as $inlineFileSpec) {
            $file = $this->pdf($this->invoice(), 'not valid structured data', 1, false, $inlineFileSpec);
            $inspection = app(BusinessExpensePdfTextImportService::class)->inspectFromPath($file->getRealPath());
            $this->assertTrue($inspection['has_embedded_files']);
            $this->assertSame('', $inspection['text']);
            $this->postJson($this->root($ephemeral).'detect-isdoc', ['file' => $file])
                ->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', null);
            $this->postJson($this->root($ephemeral).'extract', ['file' => $file])
                ->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    public function valid_embedded_isdoc_wins_over_conflicting_visible_text(): void
    {
        $doc = BusinessDocument::create([
            'company_id' => $this->company->id, 'type' => 'invoice', 'status' => BusinessDocumentStatus::Issued,
            'number' => 'STRUCTURED-001', 'variable_symbol' => '0000042', 'total' => 25,
            'subtotal' => 25, 'tax_total' => 0, 'currency' => 'EUR', 'issue_date' => '2026-11-01',
            'due_date' => '2026-11-15', 'payment_bank_enabled' => true,
        ]);
        BusinessDocumentLine::create([
            'business_document_id' => $doc->id, 'sort_order' => 0, 'name' => 'Synthetic service',
            'quantity' => 1, 'unit' => 'unit', 'unit_price' => 25, 'line_total' => 25, 'tax_rate' => 0,
        ]);
        $xml = app(BusinessDocumentIsdocService::class)->xml($doc->fresh(['company', 'contact', 'lines']));
        $this->actingAs($this->user)->postJson($this->root(true).'detect-isdoc', ['file' => $this->pdf($this->invoice(), $xml)])
            ->assertOk()->assertJsonPath('data.has_isdoc', true)->assertJsonPath('data.extraction_source', 'isdoc');
        $this->postJson($this->root(true).'extract', ['file' => $this->pdf($this->invoice(), $xml)])
            ->assertOk()->assertJsonPath('data.source', 'isdoc')
            ->assertJsonPath('data.external_number', 'STRUCTURED-001')->assertJsonPath('data.total', 25);
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function an_attached_factur_x_invoice_is_read_instead_of_the_conflicting_visible_text(bool $ephemeral): void
    {
        $this->actingAs($this->user)->postJson($this->root($ephemeral).'detect-isdoc', ['file' => $this->pdf($this->invoice(), SyntheticFacturX::xml())])
            ->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', 'facturx')
            ->assertJsonPath('data.quota.used', 0)->assertJsonMissingPath('data.total');
        $this->postJson($this->root($ephemeral).'extract', ['file' => $this->pdf($this->invoice(), SyntheticFacturX::xml())])
            ->assertOk()->assertJsonPath('data.source', 'facturx')
            ->assertJsonPath('data.supplier_name', 'Synthetic Hosting GmbH')
            ->assertJsonPath('data.external_number', 'FX-2026-0042')
            ->assertJsonPath('data.issue_date', '2026-11-03')->assertJsonPath('data.due_date', '2026-11-17')
            ->assertJsonPath('data.total', 48.5)->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('data.supplier_iban', 'DE89370400440532013000')
            ->assertJsonPath('data.payment_review_required', true)
            ->assertJsonPath('quota.used', 1)->assertJsonMissingPath('data.supplier_inferred');
        $this->assertSame(1, AuditLog::where('action', BusinessExpenseIsdocQuotaService::EXTRACT_ACTION)->count());
        $this->assertNoExpenseStored();
    }

    #[Test]
    public function an_unreadable_factur_x_attachment_neither_offers_a_draft_nor_falls_back_to_the_text(): void
    {
        $this->actingAs($this->user);
        foreach ([SyntheticFacturX::xml(['number' => '']), substr(SyntheticFacturX::xml(), 0, -30)] as $xml) {
            $this->postJson($this->root(true).'detect-isdoc', ['file' => $this->pdf($this->invoice(), $xml)])
                ->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', null);
            $this->postJson($this->root(true).'extract', ['file' => $this->pdf($this->invoice(), $xml)])
                ->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    public function an_attachment_over_the_size_limit_leaves_the_other_attachments_unread(): void
    {
        // The oversized attachment may be the invoice that the pages show, so the small one is not read alone.
        $oversized = str_replace('</rsm:CrossIndustryInvoice>', '<!--'.str_repeat('x', 2 * 1024 * 1024).'--></rsm:CrossIndustryInvoice>', SyntheticFacturX::xml(['number' => 'FX-2026-0043']));
        $this->actingAs($this->user);
        foreach ([[SyntheticFacturX::xml(), $oversized], [$oversized, SyntheticFacturX::xml()]] as $attachments) {
            $this->postJson($this->root(true).'detect-isdoc', ['file' => $this->pdf($this->invoice(), $attachments)])
                ->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', null);
            $this->postJson($this->root(true).'extract', ['file' => $this->pdf($this->invoice(), $attachments)])
                ->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        // Two attachments within the limit are both handed over, and one invoice among them is read.
        $this->postJson($this->root(true).'detect-isdoc', ['file' => $this->pdf($this->invoice(), ['synthetic terms and conditions', SyntheticFacturX::xml()])])
            ->assertOk()->assertJsonPath('data.extraction_source', 'facturx');
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    public function an_attachment_without_the_stream_type_leaves_the_typed_attachments_unread(): void
    {
        // The untyped stream cannot be handed over, and it may be the invoice that the pages show.
        $attachments = [SyntheticFacturX::xml(), SyntheticFacturX::xml(['number' => 'FX-2026-0043'])];
        $this->actingAs($this->user);
        $this->postJson($this->root(true).'detect-isdoc', ['file' => $this->pdf($this->invoice(), $attachments, 1, false)])
            ->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', null);
        $this->postJson($this->root(true).'extract', ['file' => $this->pdf($this->invoice(), $attachments, 1, false)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        // With every stream typed, the same two invoices are both seen and stay ambiguous.
        $this->postJson($this->root(true).'detect-isdoc', ['file' => $this->pdf($this->invoice(), $attachments)])
            ->assertOk()->assertJsonPath('data.extraction_source', null);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    public function factur_x_cannot_bypass_review_through_the_legacy_direct_import_endpoint(): void
    {
        $this->actingAs($this->user)->postJson($this->root(false).'import', ['file' => $this->pdf($this->invoice(), SyntheticFacturX::xml()), 'mark_paid' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    private function isdocXml(string $number): string
    {
        $doc = BusinessDocument::create([
            'company_id' => $this->company->id, 'type' => 'invoice', 'status' => BusinessDocumentStatus::Issued,
            'number' => $number, 'variable_symbol' => '0000042', 'total' => 25,
            'subtotal' => 25, 'tax_total' => 0, 'currency' => 'EUR', 'issue_date' => '2026-11-01',
            'due_date' => '2026-11-15', 'payment_bank_enabled' => true,
        ]);
        BusinessDocumentLine::create([
            'business_document_id' => $doc->id, 'sort_order' => 0, 'name' => 'Synthetic service',
            'quantity' => 1, 'unit' => 'unit', 'unit_price' => 25, 'line_total' => 25, 'tax_rate' => 0,
        ]);

        return app(BusinessDocumentIsdocService::class)->xml($doc->fresh(['company', 'contact', 'lines']), auditDownload: false);
    }

    #[Test]
    #[DataProvider('storageModes')]
    public function an_embedded_isdoc_that_starts_with_a_byte_order_mark_is_read(bool $ephemeral): void
    {
        $xml = "\xEF\xBB\xBF".$this->isdocXml('BOM-001');
        $this->actingAs($this->user);
        // The mark alone, and the mark beside Factur-X data: ISDOC keeps its priority.
        foreach ([$xml, [SyntheticFacturX::xml(), $xml]] as $attachments) {
            $this->postJson($this->root($ephemeral).'detect-isdoc', ['file' => $this->pdf($this->invoice(), $attachments)])
                ->assertOk()->assertJsonPath('data.has_isdoc', true)->assertJsonPath('data.extraction_source', 'isdoc');
            $this->postJson($this->root($ephemeral).'extract', ['file' => $this->pdf($this->invoice(), $attachments)])
                ->assertOk()->assertJsonPath('data.source', 'isdoc')
                ->assertJsonPath('data.external_number', 'BOM-001')->assertJsonPath('data.total', 25);
        }
        $this->assertNoExpenseStored();
    }

    #[Test]
    public function two_embedded_isdoc_documents_behind_a_byte_order_mark_are_ambiguous(): void
    {
        $attachments = ["\xEF\xBB\xBF".$this->isdocXml('BOM-001'), "\xEF\xBB\xBF".$this->isdocXml('BOM-002')];
        $this->actingAs($this->user)->postJson($this->root(true).'detect-isdoc', ['file' => $this->pdf($this->invoice(), $attachments)])
            ->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', null);
        $this->postJson($this->root(true).'extract', ['file' => $this->pdf($this->invoice(), $attachments)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    public function an_oversized_isdoc_attachment_leaves_a_marked_one_beside_it_unread(): void
    {
        // The oversized document is too large to read and may be the invoice that the pages show.
        $marked = "\xEF\xBB\xBF".$this->isdocXml('BOM-001');
        $padding = '<!--'.str_repeat('x', 300000).'-->';
        $this->actingAs($this->user);
        foreach ([[$marked, $marked.$padding], [$marked.$padding, $marked], [$marked, substr($marked, 3).$padding]] as $attachments) {
            $this->postJson($this->root(true).'detect-isdoc', ['file' => $this->pdf($this->invoice(), $attachments)])
                ->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', null);
            $this->postJson($this->root(true).'extract', ['file' => $this->pdf($this->invoice(), $attachments)])
                ->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    public function a_malformed_marked_isdoc_attachment_is_refused_like_a_malformed_unmarked_one(): void
    {
        $this->actingAs($this->user);
        // Beside Factur-X data too: a broken ISDOC document does not hand the PDF over to the next source.
        foreach (["\xEF\xBB\xBF".'<?xml version="1.0"?><Invoice broken>', [SyntheticFacturX::xml(), "\xEF\xBB\xBF".'<?xml version="1.0"?><Invoice broken>']] as $attachments) {
            foreach (['detect-isdoc', 'extract'] as $endpoint) {
                $response = $this->postJson($this->root(true).$endpoint, ['file' => $this->pdf($this->invoice(), $attachments)]);
                $response->assertUnprocessable()->assertJsonValidationErrors('file');
                $this->assertStringNotContainsString('Premature end', $response->getContent());
            }
        }
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    public function text_pdf_cannot_bypass_review_through_the_legacy_direct_import_endpoint(): void
    {
        $this->actingAs($this->user)->postJson($this->root(false).'import', ['file' => $this->pdf($this->invoice()), 'mark_paid' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNoExpenseStored();
    }

    #[Test]
    public function actual_pdf_page_boundaries_distinguish_an_invoice_summary_from_an_annex(): void
    {
        $main = $this->invoice();
        $annex = "Synthetic annex\nTotal due: 3.00 EUR\nPaid: 3.00 EUR";
        $this->actingAs($this->user);
        foreach ([[$main, $annex], [$annex, $main]] as $pages) {
            $response = $this->postJson($this->root(true).'extract', ['file' => $this->pdf($pages)]);
            $response->assertOk()->assertJsonPath('data.total', 19.5)->assertJsonPath('data.payment_review_required', true);
            $this->assertTrue(ExpensePaymentReview::hasPaymentEvidence($response->json('data.internal_note')));
        }
    }

    private function assertNoExpenseStored(): void
    {
        $this->assertDatabaseCount('business_expenses', 0);
        $this->assertDatabaseCount('business_expense_attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
