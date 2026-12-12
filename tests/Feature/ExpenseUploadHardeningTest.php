<?php

namespace Tests\Feature;

use App\Enums\CompanyJurisdiction;
use App\Models\BusinessExpense;
use App\Models\BusinessExpenseAttachment;
use App\Models\Company;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Invoicing\BusinessExpenseIsdocImportService;
use App\Services\Invoicing\BusinessExpensePdfTextImportService;
use App\Services\Invoicing\BusinessExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ZipArchive;

/**
 * Uploads that the server stores or parses are bounded: attachment storage
 * has a ceiling, the direct import cannot skip the PDF limits, bulk import
 * stores only PDFs and tells the client nothing internal, and every upload
 * route has its own rate limit.
 */
class ExpenseUploadHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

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

    private function expense(string $internalNumber = 'N-2026-001'): BusinessExpense
    {
        return BusinessExpense::create([
            'company_id' => $this->company->id,
            'internal_number' => $internalNumber,
            'title' => 'Paper',
            'issue_date' => '2026-01-10',
            'total' => 10,
            'currency' => 'EUR',
        ]);
    }

    private function attachmentUrl(BusinessExpense $expense): string
    {
        return "/api/invoicing/companies/{$this->company->id}/expenses/{$expense->id}/attachment";
    }

    private function storedFiles(): int
    {
        return count(Storage::disk('local')->allFiles("companies/{$this->company->id}"));
    }

    /** @param  array<string, string>  $entries */
    private function zip(array $entries): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sf-hardening-zip-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return new UploadedFile($path, 'expenses.zip', 'application/zip', null, true);
    }

    /** @return list<string> */
    private function extractionTempDirs(): array
    {
        return glob(sys_get_temp_dir().'/sf-expense-pdf-*') ?: [];
    }

    #[Test]
    public function an_expense_holds_a_limited_number_of_attachments(): void
    {
        config(['invoicing.expense_attachments.max_per_expense' => 2]);
        $expense = $this->expense();

        foreach ([1, 2] as $i) {
            $this->actingAs($this->user)
                ->postJson($this->attachmentUrl($expense), ['file' => UploadedFile::fake()->create("a{$i}.pdf", 10, 'application/pdf')])
                ->assertOk();
        }
        $this->actingAs($this->user)
            ->postJson($this->attachmentUrl($expense), ['file' => UploadedFile::fake()->create('a3.pdf', 10, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertSame(2, $expense->attachments()->count());
        $this->assertSame(2, $this->storedFiles());
    }

    #[Test]
    public function a_company_has_an_attachment_storage_ceiling_shared_by_all_its_expenses(): void
    {
        config(['invoicing.expense_attachments.max_company_megabytes' => 1]);
        $first = $this->expense('N-1');
        $second = $this->expense('N-2');

        $this->actingAs($this->user)
            ->postJson($this->attachmentUrl($first), ['file' => UploadedFile::fake()->create('a.pdf', 600, 'application/pdf')])
            ->assertOk();
        $this->actingAs($this->user)
            ->postJson($this->attachmentUrl($second), ['file' => UploadedFile::fake()->create('b.pdf', 600, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertSame(1, $this->storedFiles());

        // Another company of the same user has its own ceiling.
        $other = Company::create([
            'user_id' => $this->user->id,
            'legal_name' => 'Other s.r.o.',
            'jurisdiction' => CompanyJurisdiction::EuSk,
            'default_currency' => 'EUR',
            'vat_payer' => false,
        ]);
        $otherExpense = BusinessExpense::create([
            'company_id' => $other->id, 'internal_number' => 'O-1', 'title' => 'Ink',
            'issue_date' => '2026-01-10', 'total' => 5, 'currency' => 'EUR',
        ]);
        $this->actingAs($this->user)
            ->postJson("/api/invoicing/companies/{$other->id}/expenses/{$otherExpense->id}/attachment", [
                'file' => UploadedFile::fake()->create('c.pdf', 600, 'application/pdf'),
            ])
            ->assertOk();
    }

    #[Test]
    public function nothing_is_stored_while_the_disk_is_nearly_full(): void
    {
        // More free space than any disk has.
        config(['invoicing.expense_attachments.min_free_disk_megabytes' => 1_000_000_000_000]);
        $expense = $this->expense();

        $response = $this->actingAs($this->user)
            ->postJson($this->attachmentUrl($expense), ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        // The client learns nothing about the server's disk.
        $this->assertStringNotContainsStringIgnoringCase('disk', (string) $response->getContent());
        $this->assertSame(0, $this->storedFiles());
    }

    #[Test]
    public function a_failed_attachment_record_leaves_no_file_behind(): void
    {
        $expense = $this->expense();
        BusinessExpenseAttachment::creating(function (): void {
            throw new \RuntimeException('insert failed');
        });

        try {
            app(BusinessExpenseService::class)->addAttachment(
                $expense,
                UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
            );
            $this->fail('The failure must surface.');
        } catch (\RuntimeException $e) {
            $this->assertSame('insert failed', $e->getMessage());
        } finally {
            BusinessExpenseAttachment::flushEventListeners();
        }

        $this->assertSame(0, $this->storedFiles());
    }

    #[Test]
    public function bulk_import_stores_only_real_pdfs_and_cleans_up(): void
    {
        $this->expense('N-2026-001');
        $this->expense('N-2026-002');
        $before = $this->extractionTempDirs();

        $response = $this->actingAs($this->user)->post(
            "/api/invoicing/companies/{$this->company->id}/expenses/import/attachments",
            ['file' => $this->zip([
                'N-2026-001.pdf' => "%PDF-1.4\nreal enough\n%%EOF\n",
                'N-2026-002.pdf' => '<html><script>alert(1)</script></html>',
            ])],
        );

        $response->assertOk()
            ->assertJsonPath('data.attached', 1)
            ->assertJsonPath('data.skipped', 1)
            ->assertJsonPath('data.errors.0.filename', 'N-2026-002.pdf')
            ->assertJsonPath('data.errors.0.message', 'This file is not a PDF.');
        $this->assertSame(1, $this->storedFiles());
        $this->assertSame($before, $this->extractionTempDirs());
    }

    #[Test]
    public function bulk_import_reports_storage_limits_but_never_internal_errors(): void
    {
        $this->expense('N-2026-001');
        $before = $this->extractionTempDirs();
        $url = "/api/invoicing/companies/{$this->company->id}/expenses/import/attachments";

        config(['invoicing.expense_attachments.max_per_expense' => 1]);
        $this->actingAs($this->user)->post($url, ['file' => $this->zip([
            'N-2026-001.pdf' => "%PDF-1.4\none\n",
            'copy-N-2026-001.pdf' => "%PDF-1.4\ntwo\n",
        ])])
            ->assertOk()
            ->assertJsonPath('data.attached', 1)
            ->assertJsonPath('data.errors.0.message', fn ($message) => str_contains((string) $message, 'at most 1 attachments'));

        config(['invoicing.expense_attachments.max_per_expense' => 25]);
        BusinessExpenseAttachment::creating(function (): void {
            throw new \RuntimeException('SQLSTATE[HY000] /var/www/storage/secret');
        });
        try {
            $response = $this->actingAs($this->user)->post($url, ['file' => $this->zip([
                'N-2026-001.pdf' => "%PDF-1.4\nthree\n",
            ])]);
        } finally {
            BusinessExpenseAttachment::flushEventListeners();
        }

        $response->assertOk()
            ->assertJsonPath('data.attached', 0)
            ->assertJsonPath('data.errors.0.message', 'Could not attach this file.');
        $this->assertStringNotContainsString('SQLSTATE', (string) $response->getContent());
        $this->assertStringNotContainsString('/var/www', (string) $response->getContent());
        $this->assertSame($before, $this->extractionTempDirs());
    }

    #[Test]
    public function direct_import_of_a_pdf_passes_the_bounded_inspection_first(): void
    {
        $this->mock(BusinessExpensePdfTextImportService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('inspectFromPath')->once()->andThrow(
                ValidationException::withMessages(['file' => ['Could not safely read this PDF.']]),
            );
        });
        // The ISDOC library parses PDFs without limits - it must not be reached.
        $this->mock(BusinessExpenseIsdocImportService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('extractFromUpload');
            $mock->shouldNotReceive('hasIsdocInUpload');
        });

        $this->actingAs($this->user)
            ->postJson("/api/invoicing/companies/{$this->company->id}/expenses/import", [
                'file' => UploadedFile::fake()->createWithContent('invoice.pdf', "%PDF-1.4\n%%EOF\n"),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('business_expenses', 0);
    }

    #[Test]
    public function direct_import_refuses_a_pdf_without_attachments(): void
    {
        $this->mock(BusinessExpensePdfTextImportService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('inspectFromPath')->once()->andReturn([
                'has_embedded_files' => false, 'text' => 'Invoice 1', 'embedded_files' => [],
            ]);
        });
        $this->mock(BusinessExpenseIsdocImportService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('extractFromUpload');
        });

        $this->actingAs($this->user)
            ->postJson("/api/invoicing/companies/{$this->company->id}/expenses/import", [
                'file' => UploadedFile::fake()->createWithContent('invoice.pdf', "%PDF-1.4\n%%EOF\n"),
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.file.0', fn ($message) => str_contains((string) $message, 'No ISDOC data found'));
    }

    #[Test]
    public function direct_import_refuses_a_pdf_whose_attachments_the_inspection_withheld(): void
    {
        // Too many attachments, one past the size limit, or one the
        // inspection could not list: it reports attachments but hands none over.
        $this->mock(BusinessExpensePdfTextImportService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('inspectFromPath')->once()->andReturn([
                'has_embedded_files' => true, 'text' => '', 'embedded_files' => [],
            ]);
        });
        $this->mock(BusinessExpenseIsdocImportService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('extractFromUpload');
            $mock->shouldNotReceive('hasIsdocInUpload');
        });

        $this->actingAs($this->user)
            ->postJson("/api/invoicing/companies/{$this->company->id}/expenses/import", [
                'file' => UploadedFile::fake()->createWithContent('invoice.pdf', "%PDF-1.4\n%%EOF\n"),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('business_expenses', 0);
    }

    #[Test]
    public function attachments_migrated_without_a_size_count_toward_the_company_ceiling(): void
    {
        config(['invoicing.expense_attachments.max_company_megabytes' => 1]);
        $legacy = $this->expense('N-1');
        $path = "companies/{$this->company->id}/expenses/{$legacy->id}/legacy.pdf";
        Storage::disk('local')->put($path, str_repeat('x', 700 * 1024));
        $migrated = $legacy->attachments()->create([
            'disk' => 'local', 'path' => $path, 'original_filename' => 'legacy.pdf',
            'mime' => 'application/pdf', 'size_bytes' => null,
        ]);
        $gone = $legacy->attachments()->create([
            'disk' => 'local', 'path' => 'companies/none/missing.pdf', 'original_filename' => 'missing.pdf',
            'mime' => 'application/pdf', 'size_bytes' => null,
        ]);

        $this->actingAs($this->user)
            ->postJson($this->attachmentUrl($this->expense('N-2')), ['file' => UploadedFile::fake()->create('b.pdf', 600, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertSame(700 * 1024, $migrated->fresh()->size_bytes);
        $this->assertSame(0, $gone->fresh()->size_bytes);

        $this->actingAs($this->user)
            ->postJson($this->attachmentUrl($this->expense('N-3')), ['file' => UploadedFile::fake()->create('c.pdf', 200, 'application/pdf')])
            ->assertOk();
    }

    #[Test]
    public function an_attachment_that_cannot_be_measured_stays_unknown_and_counts_at_the_maximum(): void
    {
        config(['invoicing.expense_attachments.max_company_megabytes' => 15]);
        $legacy = $this->expense('N-1');
        // A disk that is not configured: measuring throws, now and on every retry.
        $unmeasurable = $legacy->attachments()->create([
            'disk' => 'retired-disk', 'path' => 'old/legacy.pdf', 'original_filename' => 'legacy.pdf',
            'mime' => 'application/pdf', 'size_bytes' => null,
        ]);

        // 10 MB assumed for the unknown file + 6 MB would pass 15 MB; 4 MB fits.
        $this->actingAs($this->user)
            ->postJson($this->attachmentUrl($this->expense('N-2')), ['file' => UploadedFile::fake()->create('b.pdf', 6 * 1024, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
        $this->assertNull($unmeasurable->fresh()->size_bytes);

        $this->actingAs($this->user)
            ->postJson($this->attachmentUrl($this->expense('N-3')), ['file' => UploadedFile::fake()->create('c.pdf', 4 * 1024, 'application/pdf')])
            ->assertOk();
        $this->assertNull($unmeasurable->fresh()->size_bytes);

        // Once the file can be measured, the next upload records its real size.
        Storage::fake('retired-disk');
        Storage::disk('retired-disk')->put('old/legacy.pdf', str_repeat('x', 1024));
        $this->actingAs($this->user)
            ->postJson($this->attachmentUrl($this->expense('N-4')), ['file' => UploadedFile::fake()->create('d.pdf', 6 * 1024, 'application/pdf')])
            ->assertOk();
        $this->assertSame(1024, $unmeasurable->fresh()->size_bytes);
    }

    #[Test]
    public function every_upload_route_has_a_named_rate_limit(): void
    {
        $expected = [
            'POST api/invoicing/companies/{company}/expenses/detect-isdoc' => 'throttle:document-extract',
            'POST api/invoicing/companies/{company}/expenses/extract' => 'throttle:document-extract',
            'POST api/invoicing/companies/{company}/expenses/import' => 'throttle:document-extract',
            'POST api/invoicing/companies/{company}/expenses/{businessExpense}/attachment' => 'throttle:attachment-upload',
            'POST api/invoicing/companies/{company}/expenses/import/excel/preview' => 'throttle:bulk-import',
            'POST api/invoicing/companies/{company}/expenses/import/excel' => 'throttle:bulk-import',
            'POST api/invoicing/companies/{company}/expenses/import/attachments/preview' => 'throttle:bulk-import',
            'POST api/invoicing/companies/{company}/expenses/import/attachments' => 'throttle:bulk-import',
            'POST api/invoicing/companies/{company}/contacts/import/preview' => 'throttle:bulk-import',
            'POST api/invoicing/companies/{company}/contacts/import' => 'throttle:bulk-import',
            'POST api/invoicing/companies/{company}/stock-items/import/preview' => 'throttle:bulk-import',
            'POST api/invoicing/companies/{company}/stock-items/import' => 'throttle:bulk-import',
            'POST api/invoicing/companies/{company}/documents/import/preview' => 'throttle:bulk-import',
            'POST api/invoicing/companies/{company}/documents/import' => 'throttle:bulk-import',
            'POST api/invoicing/companies/{company}/bank-transactions/import' => 'throttle:bulk-import',
        ];

        $actual = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->methods() as $method) {
                $actual[$method.' '.$route->uri()] = $route->gatherMiddleware();
            }
        }

        foreach ($expected as $route => $limiter) {
            $this->assertArrayHasKey($route, $actual, $route);
            $this->assertContains($limiter, $actual[$route], $route);
        }
    }

    #[Test]
    public function bulk_import_rate_limit_is_enforced(): void
    {
        $url = "/api/invoicing/companies/{$this->company->id}/expenses/import/attachments/preview";

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($this->user)
                ->post($url, ['file' => $this->zip(['N-1.pdf' => "%PDF-1.4\n"])], ['Accept' => 'application/json'])
                ->assertOk();
        }
        $this->actingAs($this->user)
            ->post($url, ['file' => $this->zip(['N-1.pdf' => "%PDF-1.4\n"])], ['Accept' => 'application/json'])
            ->assertStatus(429);
    }
}
