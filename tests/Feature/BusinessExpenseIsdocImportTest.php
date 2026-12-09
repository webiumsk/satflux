<?php

namespace Tests\Feature;

use Adawolfa\ISDOC\Manager;
use Adawolfa\ISDOC\Schema\Invoice as IsdocInvoiceSchema;
use Adawolfa\ISDOC\Schema\Invoice\DocumentType;
use Adawolfa\ISDOC\Schema\Invoice\Payment;
use Adawolfa\ISDOC\Schema\Invoice\PaymentMeansCode;
use App\Enums\BusinessDocumentStatus;
use App\Enums\CompanyJurisdiction;
use App\Models\AuditLog;
use App\Models\BusinessDocument;
use App\Models\BusinessDocumentLine;
use App\Models\BusinessExpense;
use App\Models\Company;
use App\Models\CompanyContact;
use App\Models\ExpenseIsdocCreditBalance;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Invoicing\BusinessDocumentIsdocService;
use App\Services\Invoicing\BusinessDocumentPdfService;
use App\Services\Invoicing\BusinessExpenseIsdocImportService;
use App\Services\Invoicing\BusinessExpenseIsdocQuotaService;
use App\Services\Invoicing\BusinessExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SyntheticFacturX;
use Tests\Support\SyntheticUbl;
use Tests\TestCase;
use ZipArchive;

class BusinessExpenseIsdocImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $proPlan = SubscriptionPlan::create([
            'code' => 'pro',
            'name' => 'pro',
            'display_name' => 'Pro',
            'price_eur' => 99,
            'billing_period' => 'year',
            'max_stores' => 3,
            'max_api_keys' => 3,
            'features' => ['business_invoicing'],
            'is_active' => true,
        ]);
        $this->user = User::factory()->create();
        Subscription::create([
            'user_id' => $this->user->id,
            'plan_id' => $proPlan->id,
            'status' => 'active',
            'starts_at' => now(),
            'expires_at' => now()->addYear(),
        ]);
        $this->company = Company::create([
            'user_id' => $this->user->id,
            'legal_name' => 'Webium s.r.o.',
            'trade_name' => 'Webium',
            'jurisdiction' => CompanyJurisdiction::EuSk,
            'default_currency' => 'EUR',
            'registration_number' => '47615681',
            'street' => 'Bohunice 47',
            'city' => 'Bohunice',
            'postal_code' => '93505',
            'country' => 'SK',
            'iban' => 'SK3112000000198747547509',
            'bank_name' => 'Tatra banka',
            'bank_account' => '8747547509',
            'bank_code' => '1100',
            'vat_payer' => false,
        ]);
    }

    protected function sampleIsdocXml(): string
    {
        $contact = CompanyContact::create([
            'company_id' => $this->company->id,
            'name' => 'Dodávateľ s.r.o.',
            'registration_number' => '12345678',
            'street' => 'Hlavná 1',
            'city' => 'Bratislava',
            'postal_code' => '81101',
            'country' => 'SK',
        ]);

        $doc = BusinessDocument::create([
            'company_id' => $this->company->id,
            'company_contact_id' => $contact->id,
            'type' => 'invoice',
            'status' => BusinessDocumentStatus::Issued,
            'number' => 'FV20261234',
            'variable_symbol' => '20261234',
            'constant_symbol' => '0308',
            'total' => 121.50,
            'subtotal' => 100,
            'tax_total' => 21.50,
            'currency' => 'EUR',
            'issue_date' => '2026-06-01',
            'due_date' => '2026-06-15',
            'payment_bank_enabled' => true,
        ]);

        BusinessDocumentLine::create([
            'business_document_id' => $doc->id,
            'sort_order' => 0,
            'name' => 'Služba',
            'quantity' => 1,
            'unit' => 'ks.',
            'unit_price' => 100,
            'line_total' => 100,
            'tax_rate' => 21,
        ]);

        return app(BusinessDocumentIsdocService::class)->xml($doc->fresh(['company', 'contact', 'lines']));
    }

    #[Test]
    public function service_extracts_isdoc_when_temp_path_has_no_extension(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'exp-isdoc-');
        file_put_contents($path, $this->sampleIsdocXml());

        $service = app(BusinessExpenseIsdocImportService::class);
        $this->assertTrue($service->hasIsdocAtPath($path, 'isdoc'));

        $draft = $service->extractFromPath($path, 'isdoc');
        @unlink($path);

        $this->assertSame('FV20261234', $draft['external_number']);
    }

    #[Test]
    public function service_extracts_fields_from_isdoc_xml(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'exp-isdoc-');
        file_put_contents($path, $this->sampleIsdocXml());

        $draft = app(BusinessExpenseIsdocImportService::class)->extractFromPath($path, 'isdoc');
        @unlink($path);

        $this->assertSame('isdoc', $draft['source']);
        $this->assertSame('FV20261234', $draft['external_number']);
        $this->assertSame('EUR', $draft['currency']);
        $this->assertSame('2026-06-01', $draft['issue_date']);
        $this->assertGreaterThan(0, $draft['total']);
        $this->assertNotEmpty($draft['title']);
    }

    #[Test]
    public function supplier_payment_metadata_requires_one_creditor_account_and_no_ambiguous_payment(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'exp-isdoc-payment-');
        file_put_contents($path, $this->sampleIsdocXml());
        $service = new class extends BusinessExpenseIsdocImportService
        {
            /** @return array<string, mixed> */
            public function mapForPaymentTest(IsdocInvoiceSchema $invoice): array
            {
                return $this->mapInvoice($invoice);
            }
        };

        try {
            foreach (['valid', 'multiple', 'same-account-multiple', 'no-variable-symbol', 'unsupported-variable-symbol', 'long-variable-symbol', 'different-payment-amount', 'partial-payment', 'bad-checksum', 'short-iban', 'unknown-iban-country', 'account-injection', 'name-injection', 'cash', 'credit-note', 'negative-credit-note', 'deposit', 'claimed-advance', 'zero-payable', 'negative-payable'] as $case) {
                $invoice = Manager::create()->getReader()->file($path, IsdocInvoiceSchema::class, Manager::FORMAT_ISDOC);
                $payments = $invoice->getPaymentMeans();
                $this->assertNotNull($payments);
                $payment = iterator_to_array($payments)[0];
                $payment->setPaidAmount($invoice->getLegalMonetaryTotal()->getPayableAmount());
                $payment->setPartialPayment(false);
                $details = $payment->getDetails();
                $this->assertNotNull($details);
                $details->setIban('SK6807200002891987426353');
                $details->setVariableSymbol('0000042');
                $name = $invoice->getAccountingSupplierParty()->getParty()->getPartyName();
                $name->setName('Synthetic supplier');
                if (in_array($case, ['multiple', 'same-account-multiple'], true)) {
                    $otherDetails = clone $details;
                    $otherDetails->setIban($case === 'multiple' ? 'DE89370400440532013000' : 'SK6807200002891987426353');
                    $other = new Payment('1.00', PaymentMeansCode::CreditTransfer);
                    $other->setDetails($otherDetails);
                    $payments->add($other);
                } elseif ($case === 'no-variable-symbol') {
                    $invoice->setId('20260001');
                    $details->setVariableSymbol(null);
                } elseif ($case === 'unsupported-variable-symbol') {
                    $details->setVariableSymbol('INV-0000042');
                } elseif ($case === 'long-variable-symbol') {
                    $details->setVariableSymbol('12345678901');
                } elseif ($case === 'different-payment-amount') {
                    $payment->setPaidAmount('1.00');
                } elseif ($case === 'partial-payment') {
                    $payment->setPartialPayment(true);
                } elseif ($case === 'bad-checksum') {
                    $details->setIban('SK6807200002891987426354');
                } elseif ($case === 'short-iban') {
                    $details->setIban('SK7700000000000');
                } elseif ($case === 'unknown-iban-country') {
                    $details->setIban('ZZ6600000000000');
                } elseif ($case === 'account-injection') {
                    $details->setIban("SK6807200002891987426353\nSupplier: Other");
                } elseif ($case === 'name-injection') {
                    $name->setName("Synthetic supplier\nSupplier bank account: Other");
                } elseif ($case === 'cash') {
                    $payment->setPaymentMeansCode(PaymentMeansCode::CashPayment);
                } elseif ($case === 'credit-note') {
                    $invoice->setDocumentType(DocumentType::CreditNote);
                } elseif ($case === 'negative-credit-note') {
                    $invoice->setDocumentType(DocumentType::CreditNote);
                    $invoice->getLegalMonetaryTotal()->setPayableAmount('-1.00');
                } elseif ($case === 'deposit') {
                    $invoice->getLegalMonetaryTotal()->setPaidDepositsAmount('1.00');
                } elseif ($case === 'claimed-advance') {
                    $invoice->getLegalMonetaryTotal()->setAlreadyClaimedTaxInclusiveAmount('1.00');
                } elseif ($case === 'zero-payable') {
                    $invoice->getLegalMonetaryTotal()->setPayableAmount('0.00');
                } elseif ($case === 'negative-payable') {
                    $invoice->getLegalMonetaryTotal()->setPayableAmount('-1.00');
                }

                $draft = $service->mapForPaymentTest($invoice);
                $this->assertSame($case === 'valid', str_contains($draft['internal_note'], 'Supplier bank account:'), $case);
                $this->assertSame($case === 'valid' ? 'SK6807200002891987426353' : null, $draft['supplier_iban'], $case);
                $repairable = ['valid', 'no-variable-symbol', 'unsupported-variable-symbol', 'long-variable-symbol', 'bad-checksum', 'short-iban', 'unknown-iban-country', 'account-injection', 'name-injection'];
                $this->assertSame(! in_array($case, $repairable, true), $draft['payment_review_required'], $case);
                if ($case === 'credit-note') {
                    $this->assertLessThan(0, $draft['total']);
                } elseif ($case === 'negative-credit-note') {
                    $this->assertSame(1.0, $draft['total']);
                }
                if ($case === 'valid') {
                    $this->assertStringContainsString('Supplier bank account: SK6807200002891987426353', $draft['internal_note']);
                    $this->assertSame('0000042', $draft['variable_symbol']);
                } elseif (in_array($case, ['multiple', 'same-account-multiple', 'no-variable-symbol', 'unsupported-variable-symbol', 'long-variable-symbol'], true)) {
                    $this->assertNull($draft['variable_symbol'], $case);
                }
                $this->assertStringNotContainsString('DE89370400440532013000', $draft['internal_note'], $case);
                $this->assertStringContainsString('Imported from ISDOC.', $draft['internal_note']);
            }
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    #[DataProvider('expensePaymentCurrencyContexts')]
    public function supplier_payment_metadata_requires_the_legacy_amount_to_be_in_the_invoice_currency(
        string $localCurrency,
        ?string $foreignCurrency,
        string $localPayable,
        ?string $foreignPayable,
    ): void {
        $path = tempnam(sys_get_temp_dir(), 'exp-isdoc-currency-');
        file_put_contents($path, $this->sampleIsdocXml());
        $service = new class extends BusinessExpenseIsdocImportService
        {
            /** @return array<string, mixed> */
            public function mapForPaymentTest(IsdocInvoiceSchema $invoice): array
            {
                return $this->mapInvoice($invoice);
            }
        };

        try {
            $invoice = Manager::create()->getReader()->file($path, IsdocInvoiceSchema::class, Manager::FORMAT_ISDOC);
            $invoice->setLocalCurrencyCode($localCurrency);
            $invoice->setForeignCurrencyCode($foreignCurrency);
            $monetary = $invoice->getLegalMonetaryTotal();
            $monetary->setPayableAmount($localPayable);
            $monetary->setTaxInclusiveAmount($localPayable);
            $monetary->setPayableAmountCurr($foreignPayable);
            $monetary->setTaxInclusiveAmountCurr($foreignPayable);
            $payments = $invoice->getPaymentMeans();
            $this->assertNotNull($payments);
            $this->assertCount(1, $payments);
            $payment = iterator_to_array($payments)[0];
            $payment->setPaymentMeansCode(PaymentMeansCode::CreditTransfer);
            $payment->setPaidAmount($localPayable);
            $payment->setPartialPayment(false);
            $details = $payment->getDetails();
            $this->assertNotNull($details);
            $details->setIban('SK6807200002891987426353');
            $details->setVariableSymbol('0000042');
            $invoice->getAccountingSupplierParty()->getParty()->getPartyName()->setName('Synthetic supplier');

            $draft = $service->mapForPaymentTest($invoice);

            $this->assertSame((float) $localPayable, $draft['total']);
            $this->assertSame($localCurrency, $draft['currency']);
            $this->assertSame('0000042', $draft['variable_symbol']);
            $this->assertSame($foreignCurrency === null, str_contains($draft['internal_note'], 'Supplier bank account:'));
            $this->assertSame($foreignCurrency !== null, $draft['payment_review_required']);
            $this->assertStringContainsString('Supplier: Synthetic supplier', $draft['internal_note']);
        } finally {
            @unlink($path);
        }
    }

    /** @return array<string, array{string, string|null, string, string|null}> */
    public static function expensePaymentCurrencyContexts(): array
    {
        return [
            'local EUR is not the USD payment instruction' => ['EUR', 'USD', '250.00', '10.00'],
            'local CZK is not the EUR payment instruction' => ['CZK', 'EUR', '6000.00', '250.00'],
            'no foreign currency retains ordinary payment metadata' => ['EUR', null, '250.00', null],
        ];
    }

    #[Test]
    #[DataProvider('expensePaymentPrecisionContexts')]
    public function supplier_payment_metadata_requires_exact_cent_precision(
        string $payable,
        string $paid,
        string $deposits,
        string $claimed,
        bool $hasAccount,
        float $displayedTotal,
    ): void {
        $path = tempnam(sys_get_temp_dir(), 'exp-isdoc-precision-');
        file_put_contents($path, $this->sampleIsdocXml());
        $service = new class extends BusinessExpenseIsdocImportService
        {
            /** @return array<string, mixed> */
            public function mapForPaymentTest(IsdocInvoiceSchema $invoice): array
            {
                return $this->mapInvoice($invoice);
            }
        };

        try {
            $invoice = Manager::create()->getReader()->file($path, IsdocInvoiceSchema::class, Manager::FORMAT_ISDOC);
            $invoice->setLocalCurrencyCode('EUR');
            $invoice->setForeignCurrencyCode(null);
            $monetary = $invoice->getLegalMonetaryTotal();
            $monetary->setPayableAmount($payable);
            $monetary->setTaxInclusiveAmount($payable);
            $monetary->setPaidDepositsAmount($deposits);
            $monetary->setAlreadyClaimedTaxInclusiveAmount($claimed);
            $payments = $invoice->getPaymentMeans();
            $this->assertNotNull($payments);
            $this->assertCount(1, $payments);
            $payment = iterator_to_array($payments)[0];
            $payment->setPaymentMeansCode(PaymentMeansCode::CreditTransfer);
            $payment->setPaidAmount($paid);
            $payment->setPartialPayment(false);
            $details = $payment->getDetails();
            $this->assertNotNull($details);
            $details->setIban('SK6807200002891987426353');
            $details->setVariableSymbol('0000042');
            $invoice->getAccountingSupplierParty()->getParty()->getPartyName()->setName('Synthetic supplier');

            $draft = $service->mapForPaymentTest($invoice);

            $this->assertSame($displayedTotal, $draft['total']);
            $this->assertSame('EUR', $draft['currency']);
            $this->assertSame('0000042', $draft['variable_symbol']);
            $this->assertSame($hasAccount, str_contains($draft['internal_note'], 'Supplier bank account:'));
            $this->assertSame(! $hasAccount, $draft['payment_review_required']);
            $this->assertStringContainsString('Supplier: Synthetic supplier', $draft['internal_note']);
        } finally {
            @unlink($path);
        }
    }

    /** @return array<string, array{string, string, string, string, bool, float}> */
    public static function expensePaymentPrecisionContexts(): array
    {
        return [
            'original-example' => ['19.509', '19.500', '0', '0', false, 19.51],
            'zero decimal places' => ['19', '19', '0', '0', true, 19.0],
            'one decimal place' => ['19.5', '19.5', '0.0', '0.0', true, 19.5],
            'two decimal places' => ['19.50', '19.50', '0.00', '0.00', true, 19.5],
            'equal mixed supported precision' => ['19.5', '19.50', '0', '0.00', true, 19.5],
            'smallest supported positive amount' => ['0.01', '0.01', '0', '0', true, 0.01],
            'supported decimal notation without integer digits' => ['.5', '0.50', '.0', '-.00', true, 0.5],
            'supported negative zero balances' => ['19.50', '19.50', '-0.00', '-0.0', true, 19.5],
            'payable has unsupported precision' => ['19.509', '19.50', '0', '0', false, 19.51],
            'paid instruction has unsupported precision' => ['19.50', '19.509', '0', '0', false, 19.5],
            'equal high precision amounts are not cent instructions' => ['19.509', '19.509', '0', '0', false, 19.51],
            'payable would round down' => ['19.504', '19.50', '0', '0', false, 19.5],
            'paid instruction would round down' => ['19.50', '19.504', '0', '0', false, 19.5],
            'payable trailing zero is still unsupported raw precision' => ['19.500', '19.50', '0', '0', false, 19.5],
            'paid trailing zero is still unsupported raw precision' => ['19.50', '19.500', '0', '0', false, 19.5],
            'subcent deposit is not zero' => ['19.50', '19.50', '0.001', '0', false, 19.5],
            'subcent claim is not zero' => ['19.50', '19.50', '0', '0.001', false, 19.5],
            'negative subcent deposit is not zero' => ['19.50', '19.50', '-0.001', '0', false, 19.5],
            'negative subcent claim is not zero' => ['19.50', '19.50', '0', '-0.001', false, 19.5],
            'deposit zero has unsupported raw precision' => ['19.50', '19.50', '0.000', '0', false, 19.5],
            'claim zero has unsupported raw precision' => ['19.50', '19.50', '0', '0.000', false, 19.5],
            'different exact cent instruction remains rejected' => ['19.50', '19.49', '0', '0', false, 19.5],
            'nonzero exact cent deposit remains rejected' => ['19.50', '19.50', '0.01', '0', false, 19.5],
            'nonzero exact cent claim remains rejected' => ['19.50', '19.50', '0', '0.01', false, 19.5],
        ];
    }

    #[Test]
    public function service_detects_isdoc_in_satflux_issued_pdf(): void
    {
        $doc = BusinessDocument::create([
            'company_id' => $this->company->id,
            'type' => 'invoice',
            'status' => BusinessDocumentStatus::Issued,
            'number' => 'FV20261234',
            'variable_symbol' => '20261234',
            'total' => 121.50,
            'subtotal' => 100,
            'tax_total' => 21.50,
            'currency' => 'EUR',
            'issue_date' => '2026-06-01',
            'due_date' => '2026-06-15',
            'payment_bank_enabled' => true,
        ]);

        BusinessDocumentLine::create([
            'business_document_id' => $doc->id,
            'sort_order' => 0,
            'name' => 'Služba',
            'quantity' => 1,
            'unit' => 'ks.',
            'unit_price' => 100,
            'line_total' => 100,
            'tax_rate' => 21,
        ]);

        $doc = $doc->fresh(['company', 'contact', 'lines']);
        $xml = app(BusinessDocumentIsdocService::class)->xml($doc);
        $this->assertStringContainsString('<Invoice', $xml);

        $binary = app(BusinessDocumentPdfService::class)->renderBinary($doc);
        $this->assertStringContainsString('invoice.isdoc', $binary);

        $path = tempnam(sys_get_temp_dir(), 'exp-satflux-pdf-');
        file_put_contents($path, $binary);

        $service = app(BusinessExpenseIsdocImportService::class);
        $this->assertTrue(
            $service->hasIsdocAtPath($path, 'pdf'),
            'Satflux PDF with embedded ISDOC should be detected. XML prefix: '.substr($xml, 0, 30),
        );

        $draft = $service->extractFromPath($path, 'pdf');
        @unlink($path);

        $this->assertSame('FV20261234', $draft['external_number']);
    }

    #[Test]
    public function detect_endpoint_finds_isdoc_without_consuming_quota(): void
    {
        $file = UploadedFile::fake()->createWithContent('invoice.isdoc', $this->sampleIsdocXml());

        $response = $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/expenses/detect-isdoc",
            ['file' => $file],
        );

        $response->assertOk();
        $response->assertJsonPath('data.has_isdoc', true);
        $response->assertJsonPath('data.quota.can_extract', true);

        $this->assertSame(0, AuditLog::query()
            ->where('user_id', $this->user->id)
            ->where('action', BusinessExpenseIsdocQuotaService::EXTRACT_ACTION)
            ->count());
    }

    #[Test]
    public function extract_endpoint_returns_draft_json_and_records_quota(): void
    {
        $file = UploadedFile::fake()->createWithContent('invoice.isdoc', $this->sampleIsdocXml());

        $response = $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/expenses/extract",
            ['file' => $file],
        );

        $response->assertOk();
        $response->assertJsonPath('data.source', 'isdoc');
        $response->assertJsonPath('data.external_number', 'FV20261234');
        $response->assertJsonPath('quota.used', 1);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->user->id,
            'action' => BusinessExpenseIsdocQuotaService::EXTRACT_ACTION,
        ]);
    }

    /**
     * An ISDOCX package: a ZIP with the ISDOC entry and its supporting files.
     *
     * @param  array<string, string>  $entries
     */
    private function isdocx(array $entries): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'isdocx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $package = (string) file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('invoice.isdocx', $package);
    }

    /** @return array<string, array{string}> */
    public static function extractionRoots(): array
    {
        return ['company' => ['company'], 'local-first' => ['ephemeral']];
    }

    #[Test]
    #[DataProvider('extractionRoots')]
    public function an_isdocx_package_is_detected_and_extracted_like_its_isdoc_entry(string $root): void
    {
        $root = $root === 'company' ? "/api/invoicing/companies/{$this->company->id}/expenses/" : '/api/invoicing/ephemeral/expenses/';
        $entries = ['invoice.isdoc' => $this->sampleIsdocXml(), 'delivery-note.pdf' => '%PDF-1.4 synthetic'];
        $this->actingAs($this->user)->postJson($root.'detect-isdoc', ['file' => $this->isdocx($entries)])
            ->assertOk()->assertJsonPath('data.has_isdoc', true)->assertJsonPath('data.extraction_source', 'isdoc')
            ->assertJsonPath('data.quota.used', 0);
        $this->postJson($root.'extract', ['file' => $this->isdocx($entries)])
            ->assertOk()->assertJsonPath('data.source', 'isdoc')
            ->assertJsonPath('data.external_number', 'FV20261234')->assertJsonPath('quota.used', 1);
    }

    /** @return array<string, array{string, string, string}> */
    public static function standaloneInvoices(): array
    {
        $files = [];
        foreach (self::extractionRoots() as $name => [$root]) {
            $files["{$name}, UBL"] = [$root, SyntheticUbl::xml(), 'UBL-2026-0007'];
            $files["{$name}, UBL credit note"] = [$root, SyntheticUbl::xml([], 'CreditNote'), 'UBL-2026-0007'];
            $files["{$name}, Cross Industry Invoice"] = [$root, SyntheticFacturX::xml(), 'FX-2026-0042'];
        }

        return $files;
    }

    #[Test]
    #[DataProvider('standaloneInvoices')]
    public function a_standalone_e_invoice_xml_is_detected_and_extracted_for_review(string $root, string $xml, string $number): void
    {
        $root = $root === 'company' ? "/api/invoicing/companies/{$this->company->id}/expenses/" : '/api/invoicing/ephemeral/expenses/';
        $file = fn (): UploadedFile => UploadedFile::fake()->createWithContent('invoice.xml', $xml);
        $this->actingAs($this->user)->postJson($root.'detect-isdoc', ['file' => $file()])
            ->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', 'einvoice')
            ->assertJsonPath('data.quota.used', 0);
        $this->postJson($root.'extract', ['file' => $file()])
            ->assertOk()->assertJsonPath('data.source', 'einvoice')->assertJsonPath('data.external_number', $number)
            ->assertJsonPath('data.payment_review_required', true)->assertJsonPath('quota.used', 1);
        $this->assertSame(0, BusinessExpense::count());
    }

    #[Test]
    public function an_e_invoice_xml_that_cannot_be_read_whole_offers_nothing(): void
    {
        $files = [
            'no number' => SyntheticUbl::xml(['number' => '']),
            'pro forma' => SyntheticUbl::xml(['type' => '<cbc:InvoiceTypeCode>325</cbc:InvoiceTypeCode>']),
            'order' => str_replace(['<Invoice ', '</Invoice>', 'xsd:Invoice-2'], ['<Order ', '</Order>', 'xsd:Order-2'], SyntheticUbl::xml()),
            'Cross Industry Invoice without a seller' => SyntheticFacturX::xml(['seller' => '']),
        ];
        $this->actingAs($this->user);
        foreach ($files as $name => $xml) {
            $root = "/api/invoicing/companies/{$this->company->id}/expenses/";
            $this->postJson($root.'detect-isdoc', ['file' => UploadedFile::fake()->createWithContent('invoice.xml', $xml)])
                ->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', null);
            $this->postJson($root.'extract', ['file' => UploadedFile::fake()->createWithContent('invoice.xml', $xml)])
                ->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $this->assertDatabaseCount('audit_logs', 0);
    }

    #[Test]
    public function only_an_xml_file_is_read_as_an_e_invoice_and_isdoc_xml_stays_isdoc(): void
    {
        $root = "/api/invoicing/companies/{$this->company->id}/expenses/";
        $this->actingAs($this->user)
            ->postJson($root.'detect-isdoc', ['file' => UploadedFile::fake()->createWithContent('invoice.isdoc', SyntheticUbl::xml())])
            ->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', null);
        $this->postJson($root.'detect-isdoc', ['file' => UploadedFile::fake()->createWithContent('invoice.xml', $this->sampleIsdocXml())])
            ->assertOk()->assertJsonPath('data.has_isdoc', true)->assertJsonPath('data.extraction_source', 'isdoc');
        // The legacy direct import reads ISDOC only.
        $this->postJson($root.'import', ['file' => UploadedFile::fake()->createWithContent('invoice.xml', SyntheticUbl::xml())])
            ->assertUnprocessable();
        $this->assertSame(0, BusinessExpense::count());
    }

    #[Test]
    public function an_isdocx_package_names_its_invoice_in_the_manifest_when_it_holds_several(): void
    {
        $manifest = '<?xml version="1.0" encoding="UTF-8"?><manifest xmlns="http://isdoc.cz/namespace/2013/manifest"><maindocument filename="main.isdoc"/></manifest>';
        $file = $this->isdocx(['manifest.xml' => $manifest, 'main.isdoc' => $this->sampleIsdocXml(), 'other.isdoc' => '<Invoice/>']);
        $this->actingAs($this->user)->postJson("/api/invoicing/companies/{$this->company->id}/expenses/extract", ['file' => $file])
            ->assertOk()->assertJsonPath('data.external_number', 'FV20261234');
    }

    #[Test]
    public function an_isdocx_package_without_one_readable_invoice_offers_nothing(): void
    {
        $xml = $this->sampleIsdocXml();
        $files = [
            'not a package' => UploadedFile::fake()->createWithContent('invoice.isdocx', 'synthetic text, not a ZIP'),
            'no invoice entry' => $this->isdocx(['readme.txt' => 'synthetic']),
            'two invoices without a manifest' => $this->isdocx(['a.isdoc' => $xml, 'b.isdoc' => $xml]),
            // The entry is refused by its declared size before a byte is inflated.
            'oversized invoice entry' => $this->isdocx(['invoice.isdoc' => $xml.'<!--'.str_repeat('x', 300000).'-->']),
        ];
        $root = "/api/invoicing/companies/{$this->company->id}/expenses/";
        $this->actingAs($this->user);
        foreach ($files as $case => $file) {
            $this->postJson($root.'detect-isdoc', ['file' => $file])
                ->assertOk()->assertJsonPath('data.has_isdoc', false)->assertJsonPath('data.extraction_source', null);
            $response = $this->postJson($root.'extract', ['file' => $file]);
            $this->assertSame(422, $response->status(), $case);
        }
        $this->assertSame(0, AuditLog::where('action', BusinessExpenseIsdocQuotaService::EXTRACT_ACTION)->count());
    }

    #[Test]
    public function an_isdocx_package_is_kept_as_a_download_only_attachment(): void
    {
        $entries = ['invoice.isdoc' => $this->sampleIsdocXml()];
        $response = $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/expenses/import",
            ['file' => $this->isdocx($entries)],
        );
        $response->assertCreated()->assertJsonPath('data.external_number', 'FV20261234');
        $expense = BusinessExpense::findOrFail($response->json('data.id'));
        $this->postJson("/api/invoicing/companies/{$this->company->id}/expenses/{$expense->id}/attachment",
            ['file' => $this->isdocx($entries)])->assertOk();
        foreach ($expense->refresh()->attachments as $attachment) {
            $this->assertSame('application/zip', $attachment->mime);
            $this->assertStringEndsWith('.isdocx', $attachment->original_filename);
        }
        $this->assertGreaterThanOrEqual(1, $expense->attachments->count());
        $this->get("/api/invoicing/companies/{$this->company->id}/expenses/{$expense->id}/attachment")
            ->assertOk()->assertHeader('Content-Disposition');
    }

    #[Test]
    public function extract_is_blocked_after_free_limit_without_pack(): void
    {
        config(['invoicing.expense_isdoc_extract_free_limit' => 1]);

        $file = UploadedFile::fake()->createWithContent('invoice.isdoc', $this->sampleIsdocXml());

        $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/expenses/extract",
            ['file' => $file],
        )->assertOk();

        $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/expenses/extract",
            ['file' => $file],
        )->assertStatus(422);
    }

    #[Test]
    public function extract_uses_purchased_credits_after_free_tier(): void
    {
        config(['invoicing.expense_isdoc_extract_free_limit' => 0]);
        ExpenseIsdocCreditBalance::create([
            'user_id' => $this->user->id,
            'balance' => 2,
        ]);

        $file = UploadedFile::fake()->createWithContent('invoice.isdoc', $this->sampleIsdocXml());

        $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/expenses/extract",
            ['file' => $file],
        )->assertOk();

        $this->assertSame(1, ExpenseIsdocCreditBalance::query()
            ->where('user_id', $this->user->id)
            ->value('balance'));
    }

    #[Test]
    public function import_endpoint_creates_expense_with_attachment(): void
    {
        $file = UploadedFile::fake()->createWithContent('invoice.isdoc', $this->sampleIsdocXml());

        $response = $this->actingAs($this->user)->postJson(
            "/api/invoicing/companies/{$this->company->id}/expenses/import",
            ['file' => $file],
        );

        $response->assertCreated();
        $response->assertJsonPath('data.external_number', 'FV20261234');
        $this->assertNotEmpty($response->json('data.attachment_path'));
        $this->assertNotEmpty($response->json('data.internal_number'));
    }

    #[Test]
    public function legacy_import_rechecks_quota_before_persisting_an_expense_or_file(): void
    {
        Storage::fake('local');
        config(['invoicing.expense_isdoc_extract_free_limit' => 1]);
        $this->mock(BusinessExpenseIsdocImportService::class, function (MockInterface $mock) {
            $mock->shouldReceive('extractFromUpload')->once()->andReturnUsing(function () {
                AuditLog::log(BusinessExpenseIsdocQuotaService::EXTRACT_ACTION, 'business_expense', null, ['billing' => 'free'], $this->user->id);

                return ['issue_date' => '2026-06-01', 'total' => 12.5, 'currency' => 'EUR'];
            });
        });
        $this->actingAs($this->user)->postJson("/api/invoicing/companies/{$this->company->id}/expenses/import", [
            'file' => UploadedFile::fake()->createWithContent('synthetic.pdf', "%PDF-1.4\n%%EOF\n"),
        ])->assertUnprocessable()->assertJsonValidationErrors('quota');
        $this->assertDatabaseCount('business_expenses', 0);
        $this->assertDatabaseCount('business_expense_attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    #[Test]
    public function legacy_import_failure_removes_only_its_new_directory_and_rolls_back_rows_and_usage(): void
    {
        Storage::fake('local');
        $sentinel = "companies/{$this->company->id}/expenses/".Str::uuid().'/sentinel.txt';
        Storage::disk('local')->put($sentinel, 'preserve');
        $this->mock(BusinessExpenseIsdocImportService::class, function (MockInterface $mock) {
            $mock->shouldReceive('extractFromUpload')->once()->andReturn(['issue_date' => '2026-06-01', 'total' => 12.5, 'currency' => 'EUR']);
        });
        AuditLog::creating(function (AuditLog $audit) {
            if ($audit->action === BusinessExpenseIsdocQuotaService::EXTRACT_ACTION) {
                throw new \RuntimeException('Synthetic audit failure.');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->user)->postJson("/api/invoicing/companies/{$this->company->id}/expenses/import", [
                'file' => UploadedFile::fake()->createWithContent('synthetic.pdf', "%PDF-1.4\n%%EOF\n"),
            ]);
            $this->fail('The synthetic persistence failure must propagate.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic audit failure.', $error->getMessage());
        }
        $this->assertDatabaseCount('business_expenses', 0);
        $this->assertDatabaseCount('business_expense_attachments', 0);
        $this->assertSame(0, AuditLog::where('action', BusinessExpenseIsdocQuotaService::EXTRACT_ACTION)->count());
        $this->assertSame([$sentinel], Storage::disk('local')->allFiles());
        $this->assertSame('preserve', Storage::disk('local')->get($sentinel));
    }

    #[Test]
    public function legacy_import_never_claims_or_deletes_an_existing_candidate_directory(): void
    {
        Storage::fake('local');
        $candidate = null;
        $service = app(BusinessExpenseService::class);
        $this->mock(BusinessExpenseIsdocImportService::class, function (MockInterface $mock) {
            $mock->shouldReceive('extractFromUpload')->once()->andReturn(['issue_date' => '2026-06-01', 'total' => 12.5, 'currency' => 'EUR']);
        });
        $this->mock(BusinessExpenseService::class, function (MockInterface $mock) use ($service, &$candidate) {
            $mock->shouldReceive('create')->once()->andReturnUsing(function (...$arguments) use ($service, &$candidate) {
                $expense = $service->create(...$arguments);
                $candidate = "companies/{$this->company->id}/expenses/{$expense->id}/preexisting.txt";
                Storage::disk('local')->put($candidate, 'preserve');

                return $expense;
            });
            $mock->shouldNotReceive('storeAttachment');
        });
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->user)->postJson("/api/invoicing/companies/{$this->company->id}/expenses/import", [
                'file' => UploadedFile::fake()->createWithContent('synthetic.pdf', "%PDF-1.4\n%%EOF\n"),
            ]);
            $this->fail('An existing candidate directory must be rejected.');
        } catch (\LogicException $error) {
            $this->assertSame('The new expense attachment directory already exists.', $error->getMessage());
        }
        $this->assertDatabaseCount('business_expenses', 0);
        $this->assertDatabaseCount('business_expense_attachments', 0);
        $this->assertSame('preserve', Storage::disk('local')->get($candidate));
        $this->assertSame(0, AuditLog::where('action', BusinessExpenseIsdocQuotaService::EXTRACT_ACTION)->count());
    }
}
