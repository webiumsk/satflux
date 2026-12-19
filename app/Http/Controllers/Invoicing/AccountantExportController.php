<?php

namespace App\Http\Controllers\Invoicing;

use App\Enums\BusinessDocumentStatus;
use App\Enums\BusinessExpenseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Invoicing\AccountantExportRequest;
use App\Http\Requests\Invoicing\EphemeralAccountantExportRequest;
use App\Models\AuditLog;
use App\Models\BusinessDocument;
use App\Models\BusinessExpense;
use App\Models\BusinessExpenseAttachment;
use App\Models\Company;
use App\Models\User;
use App\Services\Invoicing\Accounting\AccountantPackageBuilder;
use App\Services\Invoicing\Accounting\AccountantPackageOptions;
use App\Services\Invoicing\DocumentSequenceService;
use App\Services\Invoicing\EphemeralDocumentFactory;
use App\Support\Invoicing\Accounting\ReceivedExpenseAttachment;
use App\Support\Invoicing\Accounting\ReceivedExpenseItem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Balík pre účtovníka" download - server mode reads the company's documents
 * and expenses from the database, the ephemeral variants take the same data
 * as a transient payload from the local-first client. Neither persists
 * anything; only an audit row with counts is written.
 */
class AccountantExportController extends Controller
{
    public function __construct(
        protected AccountantPackageBuilder $builder,
        protected EphemeralDocumentFactory $factory,
        protected DocumentSequenceService $sequenceService,
    ) {}

    public function download(AccountantExportRequest $request, Company $company): Response
    {
        $options = $request->options();

        $documents = BusinessDocument::query()
            ->where('company_id', $company->id)
            ->where('status', '!=', BusinessDocumentStatus::Draft->value)
            ->whereNotNull('number')
            ->whereBetween('issue_date', [$options->from?->format('Y-m-d'), $options->to?->format('Y-m-d')])
            ->orderBy('issue_date')
            ->orderBy('number')
            ->with(['contact', 'lines'])
            ->limit(EphemeralAccountantExportRequest::maxRows() + 1)
            ->get();

        $expenseRows = BusinessExpense::query()
            ->where('company_id', $company->id)
            ->where('status', '!=', BusinessExpenseStatus::Cancelled->value)
            ->whereBetween('issue_date', [$options->from?->format('Y-m-d'), $options->to?->format('Y-m-d')])
            ->orderBy('issue_date')
            ->orderBy('internal_number')
            ->with('attachments')
            ->limit(EphemeralAccountantExportRequest::maxRows() + 1)
            ->get();

        $maxRows = EphemeralAccountantExportRequest::maxRows();
        if ($documents->count() > $maxRows || $expenseRows->count() > $maxRows) {
            abort(413, 'Too many documents for one package - narrow the period.');
        }

        $expenses = $expenseRows
            ->map(fn (BusinessExpense $expense) => ReceivedExpenseItem::fromModel(
                $expense,
                $options->includeExpenseAttachments ? $this->loadAttachments($expense) : [],
            ))
            ->all();

        $binary = $this->buildOrFail($company, $documents->all(), $expenses, $options);

        AuditLog::log('company.accountant_export', 'company', $company->id, [
            'from' => $options->from?->format('Y-m-d'),
            'to' => $options->to?->format('Y-m-d'),
            'documents' => $documents->count(),
            'expenses' => count($expenses),
            'formats' => $options->formats,
        ]);

        return $this->zipResponse($binary, $company, $options);
    }

    public function ephemeral(EphemeralAccountantExportRequest $request, Company $company): Response
    {
        $snapshotCompany = $this->factory->snapshotCompany($company, (array) ($request->validated()['company'] ?? []));

        return $this->respondEphemeral($request, $snapshotCompany, $company);
    }

    public function ephemeralWithoutCompany(EphemeralAccountantExportRequest $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $companyPayload = (array) ($request->validated()['company'] ?? []);
        $snapshotCompany = $this->factory->resolveCompany($user, $companyPayload);

        return $this->respondEphemeral(
            $request,
            $snapshotCompany,
            null,
            $this->companyOfPayloadIdentity($user, $companyPayload),
        );
    }

    /**
     * The company a package sent without a company is built for, found by the
     * identity in the payload the way the number allocator client finds the
     * company it reserves numbers in (matchCompanyByIdentity in
     * duplicateCompanies.ts): the company of the same legal name and
     * registration number, or failing that the only company of that name
     * where one of the two sides has no registration number (a company of
     * that name with another registration number is a different company and
     * does not count).
     *
     * The browser asks the route that names no company first, so without this
     * an item sent without its document id would never be checked by number.
     *
     * Null when the identity names no company or more than one - also when
     * several companies carry the very same name and registration number.
     * The client takes the oldest of those, but not always: for a shared
     * company it reserves in the company the share names, whichever that is.
     * The payload does not say which one the package is for, and a number
     * says nothing across companies, so then nothing is matched by number.
     *
     * @param  array<string, mixed>  $companyPayload
     */
    protected function companyOfPayloadIdentity(User $user, array $companyPayload): ?Company
    {
        $normalize = static fn (mixed $value): string => mb_strtolower(trim(is_string($value) ? $value : ''));
        $name = $normalize($companyPayload['legal_name'] ?? null);
        if ($name === '') {
            return null;
        }
        $registration = $normalize($companyPayload['registration_number'] ?? null);

        $sameName = Company::accessibleBy($user)
            ->get()
            ->filter(static fn (Company $company): bool => $normalize($company->legal_name) === $name)
            ->values();

        $exact = $sameName->filter(
            static fn (Company $company): bool => $normalize($company->registration_number) === $registration,
        );
        if ($exact->isNotEmpty()) {
            return $exact->count() === 1 ? $exact->first() : null;
        }

        $relaxed = $sameName->filter(
            static fn (Company $company): bool => $registration === '' || $normalize($company->registration_number) === '',
        );

        return $relaxed->count() === 1 ? $relaxed->first() : null;
    }

    /**
     * @param  Company|null  $auditCompany  the company of the route, null on the route that names none
     * @param  Company|null  $identityCompany  on that route, the company the payload identity names
     */
    protected function respondEphemeral(
        EphemeralAccountantExportRequest $request,
        Company $snapshotCompany,
        ?Company $auditCompany = null,
        ?Company $identityCompany = null,
    ): Response {
        $validated = $request->validated();
        $options = $request->options();

        $expensePayloads = array_values((array) ($validated['expenses'] ?? []));
        $this->assertAttachmentBudget($expensePayloads);

        // The client leaves Bitcoin-series documents out and sends only their
        // count, which goes to the audit row (the package itself does not
        // mention them - owner decision). A client that does not know the
        // rule yet (stale tab, older build) may still send them: drop those
        // by the server's own record of the number reservation.
        // An item carries its document id only together with a Bitcoin payment
        // link (PDFs on); without the id it is matched by its number.
        $items = array_values((array) ($validated['documents'] ?? []));
        $idOf = static fn (mixed $item): ?string => is_array($item) && is_string($item['evolu_document_id'] ?? null) && $item['evolu_document_id'] !== ''
            ? $item['evolu_document_id']
            : null;
        $numberOf = static fn (mixed $item): ?string => is_array($item) && is_array($item['document'] ?? null)
            && is_string($item['document']['number'] ?? null) && $item['document']['number'] !== ''
            ? $item['document']['number']
            : null;
        // A reservation is kept per company, document type and document id,
        // and a number is unique only within one company and one type - so
        // both are matched within the type of the item. The number is
        // matched on the company the package is built for: the company of
        // the route, or on the route that names none the company the payload
        // identity names (see companyOfPayloadIdentity) - and not at all
        // when that identity names no single company.
        $numberCompany = $auditCompany ?? $identityCompany;
        $typeOf = static fn (mixed $item): ?string => is_array($item) && is_array($item['document'] ?? null)
            && is_string($item['document']['type'] ?? null)
            ? $item['document']['type']
            : null;
        $idsByType = [];
        $numbersByType = [];
        foreach ($items as $item) {
            $type = $typeOf($item);
            if ($type === null) {
                continue;
            }
            if ($idOf($item) !== null) {
                $idsByType[$type][] = $idOf($item);
            } elseif ($numberCompany !== null && $numberOf($item) !== null) {
                $numbersByType[$type][] = $numberOf($item);
            }
        }
        $bitcoinIds = [];
        foreach ($idsByType as $type => $ids) {
            $bitcoinIds[$type] = $this->sequenceService->bitcoinClientSeriesIssueIds(
                $ids,
                $request->user()?->id,
                $auditCompany,
                (string) $type,
            );
        }
        $bitcoinIds = array_filter($bitcoinIds);
        $bitcoinNumbers = [];
        foreach ($numbersByType as $type => $numbers) {
            $bitcoinNumbers[$type] = $this->sequenceService->bitcoinClientSeriesNumbers($numbers, $numberCompany, (string) $type);
        }
        $bitcoinNumbers = array_filter($bitcoinNumbers);
        if ($bitcoinIds !== [] || $bitcoinNumbers !== []) {
            $kept = array_values(array_filter(
                $items,
                static fn (mixed $item): bool => $idOf($item) !== null
                    ? ! in_array($idOf($item), $bitcoinIds[$typeOf($item) ?? ''] ?? [], true)
                    : ! in_array($numberOf($item), $bitcoinNumbers[$typeOf($item) ?? ''] ?? [], true),
            ));
            $options = $options->withExcludedSeriesDocuments(
                $options->excludedSeriesDocuments + count($items) - count($kept),
            );
            $validated['documents'] = $kept;
        }

        $documents = $this->factory->documentsFromBulk($snapshotCompany, $validated)
            ->filter(fn (BusinessDocument $document) => $document->status !== BusinessDocumentStatus::Draft)
            ->values();
        $expenses = array_map(
            static fn (array $payload) => ReceivedExpenseItem::fromArray(
                $options->includeExpenseAttachments ? $payload : array_merge($payload, ['attachments' => []]),
            ),
            $expensePayloads,
        );

        $binary = $this->buildOrFail($snapshotCompany, $documents->all(), $expenses, $options);

        $companyId = $auditCompany->id ?? $snapshotCompany->id;
        [$auditType, $auditId] = Str::isUuid($companyId) ? ['company', $companyId] : [null, null];
        AuditLog::log('business_document.ephemeral_accountant_export', $auditType, $auditId, [
            'from' => $options->from?->format('Y-m-d'),
            'to' => $options->to?->format('Y-m-d'),
            'documents' => $documents->count(),
            'excluded_series_documents' => $options->excludedSeriesDocuments,
            'expenses' => count($expenses),
            'formats' => $options->formats,
            'company_less' => $auditCompany === null,
        ], $request->user()?->id);

        return $this->zipResponse($binary, $snapshotCompany, $options);
    }

    /**
     * @param  list<BusinessDocument>  $documents
     * @param  list<ReceivedExpenseItem>  $expenses
     */
    protected function buildOrFail(Company $company, array $documents, array $expenses, AccountantPackageOptions $options): string
    {
        try {
            return $this->builder->build($company, $documents, $expenses, $options);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['period' => [$exception->getMessage()]]);
        }
    }

    /**
     * @return list<ReceivedExpenseAttachment>
     */
    protected function loadAttachments(BusinessExpense $expense): array
    {
        $items = [];
        foreach ($expense->attachments as $attachment) {
            /** @var BusinessExpenseAttachment $attachment */
            $disk = Storage::disk($attachment->disk);
            if (! $disk->exists($attachment->path)) {
                continue; // stale row - the package must not fail on one missing file
            }
            $items[] = new ReceivedExpenseAttachment(
                filename: (string) ($attachment->original_filename ?: basename($attachment->path)),
                mime: (string) ($attachment->mime ?: 'application/octet-stream'),
                bytes: (string) $disk->get($attachment->path),
            );
        }

        return $items;
    }

    /**
     * Base64 inflates by ~4/3: reject early when the decoded attachments would
     * exceed the per-request budget instead of assembling a huge ZIP.
     *
     * @param  list<array<string, mixed>>  $expensePayloads
     */
    protected function assertAttachmentBudget(array $expensePayloads): void
    {
        $encoded = 0;
        foreach ($expensePayloads as $payload) {
            foreach ((array) ($payload['attachments'] ?? []) as $attachment) {
                $encoded += strlen((string) (is_array($attachment) ? ($attachment['content_base64'] ?? '') : ''));
            }
        }

        if ((int) floor($encoded * 3 / 4) > EphemeralAccountantExportRequest::maxTotalAttachmentBytes()) {
            abort(413, 'Attachments exceed the package size limit - narrow the period.');
        }
    }

    protected function zipResponse(string $binary, Company $company, AccountantPackageOptions $options): Response
    {
        $slug = Str::slug((string) ($company->trade_name ?: $company->legal_name ?: 'company')) ?: 'company';
        $period = ($options->from?->format('Y-m-d') ?? 'all').'_'.($options->to?->format('Y-m-d') ?? 'all');

        return response($binary, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => "attachment; filename=\"accountant-{$slug}-{$period}.zip\"",
            'Content-Length' => (string) strlen($binary),
        ]);
    }
}
