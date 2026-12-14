<?php

namespace App\Http\Controllers\Invoicing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Invoicing\StoreCompanyDocumentSequenceRequest;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyDocumentSequence;
use App\Models\DocumentNumberReservation;
use App\Services\Invoicing\DocumentNumberFormatter;
use App\Services\Invoicing\DocumentSequenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanyDocumentSequenceController extends Controller
{
    public function __construct(
        protected DocumentSequenceService $sequenceService,
        protected DocumentNumberFormatter $formatter,
    ) {}

    public function preview(Request $request, Company $company): JsonResponse
    {
        $type = $request->validate([
            'type' => ['sometimes', 'string', Rule::in([
                'invoice',
                'credit_note',
                'proforma',
                'delivery_note',
                'quote',
                'order_received',
                'order_issued',
                'expense',
            ])],
        ])['type'] ?? 'invoice';

        return response()->json([
            'data' => [
                'document_type' => $type,
                'next_number' => $this->sequenceService->previewNextNumber($company, $type),
            ],
        ]);
    }

    public function index(Company $company): JsonResponse
    {
        // Sequences of client series (Bitcoin series of a local-first
        // company) are managed by the number allocator from the client's
        // local database - they are not offered for editing here.
        $rows = $company->documentSequences()
            ->whereNull('client_series_ref')
            ->orderBy('document_type')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn (CompanyDocumentSequence $series) => $this->serializeSeries($series));

        return response()->json(['data' => $rows]);
    }

    public function store(StoreCompanyDocumentSequenceRequest $request, Company $company): JsonResponse
    {
        $validated = $request->validated();
        $this->formatter->validateFormat($validated['format']);

        if ($request->boolean('is_default', false)) {
            $this->clearDefaultForType($company, $validated['document_type']);
        }

        $series = $company->documentSequences()->create([
            'document_type' => $validated['document_type'],
            'name' => $validated['name'],
            'format' => $validated['format'],
            'reset_period' => $validated['reset_period'],
            'is_default' => $request->boolean('is_default', false),
            'period_key' => $this->sequenceService->currentPeriodKey($validated['reset_period']),
            'last_number' => (int) ($validated['last_number'] ?? 0),
        ]);

        AuditLog::log('company.number_series_created', 'company', $company->id, [
            'series_id' => $series->id,
        ]);

        return response()->json(['data' => $this->serializeSeries($series)], 201);
    }

    public function update(
        StoreCompanyDocumentSequenceRequest $request,
        Company $company,
        CompanyDocumentSequence $sequence,
    ): JsonResponse {
        $this->assertBelongsToCompany($sequence, $company);

        $validated = $request->validated();
        $this->formatter->validateFormat($validated['format']);

        // The sequence of a client series (a Bitcoin series) counts for
        // that series only: as the default it would also number ordinary
        // documents, and under another type its reservations would be lost.
        if ($sequence->client_series_ref !== null
            && ($request->boolean('is_default', false) || $validated['document_type'] !== $sequence->document_type)) {
            throw ValidationException::withMessages([
                'series' => ['This number series belongs to a client series and cannot become the default or change its document type.'],
            ]);
        }

        if ($request->boolean('is_default', $sequence->is_default)) {
            $this->clearDefaultForType($company, $validated['document_type'], $sequence->id);
        }

        $periodChanged = $sequence->reset_period !== $validated['reset_period'];
        $sequence->fill([
            'name' => $validated['name'],
            'document_type' => $validated['document_type'],
            'format' => $validated['format'],
            'reset_period' => $validated['reset_period'],
            'is_default' => $request->boolean('is_default', $sequence->is_default),
        ]);

        // The panel edits the counter of the CURRENT period (it is a floor
        // for the allocator), so saving it re-stamps the period - a stale
        // period would reset it to 0 on the next allocation.
        if (array_key_exists('last_number', $validated) || $periodChanged) {
            $sequence->period_key = $this->sequenceService->currentPeriodKey($validated['reset_period']);
        }

        if (array_key_exists('last_number', $validated)) {
            $sequence->last_number = (int) $validated['last_number'];
        }

        $sequence->save();

        AuditLog::log('company.number_series_updated', 'company', $company->id, [
            'series_id' => $sequence->id,
        ]);

        return response()->json(['data' => $this->serializeSeries($sequence->fresh())]);
    }

    public function destroy(Company $company, CompanyDocumentSequence $sequence): JsonResponse
    {
        $this->assertBelongsToCompany($sequence, $company);

        // Number reservations are the audit trail of allocated numbers and
        // reference the sequence with a restricting foreign key - refuse the
        // delete cleanly instead of failing at the database level.
        if (DocumentNumberReservation::query()
            ->where('company_document_sequence_id', $sequence->id)
            ->exists()) {
            throw ValidationException::withMessages([
                'series' => ['Cannot delete a number series with allocated number reservations.'],
            ]);
        }

        if ($sequence->is_default) {
            // A client series sequence never becomes the default one - the
            // default path would then draw from a Bitcoin series counter.
            $others = CompanyDocumentSequence::query()
                ->where('company_id', $company->id)
                ->where('document_type', $sequence->document_type)
                ->where('id', '!=', $sequence->id)
                ->whereNull('client_series_ref')
                ->count();

            if ($others === 0) {
                throw ValidationException::withMessages([
                    'series' => ['Cannot delete the only number series for this document type.'],
                ]);
            }

            CompanyDocumentSequence::query()
                ->where('company_id', $company->id)
                ->where('document_type', $sequence->document_type)
                ->where('id', '!=', $sequence->id)
                ->whereNull('client_series_ref')
                ->orderBy('id')
                ->limit(1)
                ->update(['is_default' => true]);
        }

        $sequence->delete();

        AuditLog::log('company.number_series_deleted', 'company', $company->id, [
            'series_id' => $sequence->id,
        ]);

        return response()->json(['message' => 'Number series deleted']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeSeries(CompanyDocumentSequence $series): array
    {
        return [
            'id' => $series->id,
            'company_id' => $series->company_id,
            'name' => $series->name,
            'document_type' => $series->document_type,
            'format' => $series->format,
            'reset_period' => $series->reset_period,
            'is_default' => $series->is_default,
            'period_key' => $series->period_key,
            // Counter of the current period - last year's count is not what
            // the next number continues from (the form posts it back).
            'last_number' => $series->period_key === $this->sequenceService->currentPeriodKey((string) $series->reset_period)
                ? (int) $series->last_number
                : 0,
            'next_number_preview' => $this->sequenceService->previewNext($series),
        ];
    }

    protected function clearDefaultForType(Company $company, string $documentType, ?int $exceptId = null): void
    {
        $query = CompanyDocumentSequence::query()
            ->where('company_id', $company->id)
            ->where('document_type', $documentType);

        if ($exceptId) {
            $query->where('id', '!=', $exceptId);
        }

        $query->update(['is_default' => false]);
    }

    protected function assertBelongsToCompany(CompanyDocumentSequence $sequence, Company $company): void
    {
        if ($sequence->company_id !== $company->id) {
            abort(404);
        }
    }
}
