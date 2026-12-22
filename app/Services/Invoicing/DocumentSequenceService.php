<?php

namespace App\Services\Invoicing;

use App\Models\AuditLog;
use App\Models\BusinessDocument;
use App\Models\BusinessExpense;
use App\Models\Company;
use App\Models\CompanyDocumentSequence;
use App\Models\DocumentNumberReservation;
use App\Models\EphemeralEfakturaSubmission;
use App\Support\LandingCopy;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DocumentSequenceService
{
    /**
     * Client series (non-default sequences) a company may ever have per
     * document type. A lifetime bound: a sequence with reservations is the
     * audit trail of its numbers and is kept when the client deletes the
     * series, so it keeps counting here.
     */
    public const MAX_CLIENT_SERIES_PER_TYPE = 8;

    /** Purpose of a client series whose documents stay out of e-faktura. */
    public const CLIENT_SERIES_PURPOSE_BITCOIN = 'bitcoin';

    /** Format of a client-series sequence whose own format the server cannot store. */
    protected const CLIENT_SERIES_FALLBACK_FORMAT = 'XNNNNNNNN';

    public function __construct(
        protected DocumentNumberFormatter $formatter,
    ) {}

    public function nextNumber(Company $company, string $documentType, ?int $localHighCounter = null): string
    {
        return DB::transaction(function () use ($company, $documentType, $localHighCounter) {
            $series = $this->resolveSeriesForIssue($company, $documentType);

            // Company first, then the series: numbers are unique per company
            // across ALL types, so two series sharing a format must not both
            // see the same number as free. The row lock lives until the
            // caller's transaction commits - issue() saves the document under
            // it, so the next allocation already sees the number as taken.
            Company::query()->whereKey($company->getKey())->lockForUpdate()->first();
            $series = CompanyDocumentSequence::query()
                ->where('id', $series->id)
                ->lockForUpdate()
                ->firstOrFail();

            $date = now();
            // The reservation floor matters here too: a company that issues
            // through the local-first allocator has no server documents, so
            // without it this path handed out numbers already reserved.
            $this->alignCounter($series, $localHighCounter, $date);

            // business_documents is unique on (company, number) across ALL
            // types: two types sharing a format, or an imported number of
            // another type, used to fail the issue with a 500 until the
            // counters drifted apart. Skip numbers that are already taken.
            $attempts = 0;
            do {
                $series->last_number = (int) $series->last_number + 1;
                $number = $this->formatter->format($series->format, (int) $series->last_number, $date);
                if (! $this->numberTaken($series, $number)) {
                    $series->save();

                    return $number;
                }
            } while (++$attempts < 1000);

            // Never hand out a taken number - the series format clashes with
            // another document type over a whole range.
            throw ValidationException::withMessages([
                'number_series' => ['No free document number found in this series - check that its format does not clash with another document type.'],
            ]);
        });
    }

    protected function numberTaken(CompanyDocumentSequence $series, string $number): bool
    {
        return $series->document_type === 'expense'
            ? BusinessExpense::query()
                ->where('company_id', $series->company_id)
                ->where('internal_number', $number)
                ->exists()
            : BusinessDocument::query()
                ->where('company_id', $series->company_id)
                ->where('number', $number)
                ->exists();
    }

    /**
     * Atomically reserves the next number for an issue attempt (audit F3).
     *
     * Idempotent per (company, document type, issue_request_id): a retried
     * request returns the existing reservation - including its number - in
     * whatever status it currently has, so a client can recover an
     * interrupted issue without burning another number.
     *
     * $periodDate is the client's LOCAL calendar date: the server runs in
     * UTC, so in the first hours of a year the client already formats the
     * new year while the server period is still the old one. It is honoured
     * only within one day of the server date.
     */
    public function reserveNumberForIssue(
        Company $company,
        string $documentType,
        string $issueRequestId,
        ?int $localHighCounter = null,
        ?int $reservedByUserId = null,
        ?CarbonInterface $periodDate = null,
        ?string $clientSeriesRef = null,
        ?string $clientSeriesFormat = null,
        ?string $clientSeriesResetPeriod = null,
        ?string $clientSeriesPurpose = null,
    ): DocumentNumberReservation {
        $date = $this->resolvePeriodDate($periodDate);

        try {
            return DB::transaction(function () use ($company, $documentType, $issueRequestId, $localHighCounter, $reservedByUserId, $date, $clientSeriesRef, $clientSeriesFormat, $clientSeriesResetPeriod, $clientSeriesPurpose) {
                $existing = DocumentNumberReservation::query()
                    ->where('company_id', $company->id)
                    ->where('document_type', $documentType)
                    ->where('issue_request_id', $issueRequestId)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    $this->assertRetryKeepsClientSeries($existing, $clientSeriesRef, $clientSeriesPurpose);

                    return $existing;
                }

                $series = $clientSeriesRef !== null && $clientSeriesRef !== ''
                    ? $this->resolveClientSeriesForIssue($company, $documentType, $clientSeriesRef, $clientSeriesFormat, $clientSeriesResetPeriod, $clientSeriesPurpose, $date)
                    : $this->resolveSeriesForIssue($company, $documentType);
                $series = CompanyDocumentSequence::query()
                    ->where('id', $series->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Server documents, the client's local high counter and the
                // reservations of this period - never hand out a number at or
                // below an existing reservation (local-first clients create no
                // server documents). Voided reservations count too.
                $this->alignCounter($series, $localHighCounter, $date);

                $series->last_number = (int) $series->last_number + 1;
                $series->save();

                $counter = (int) $series->last_number;

                return DocumentNumberReservation::create([
                    'company_id' => $company->id,
                    'document_type' => $documentType,
                    'company_document_sequence_id' => $series->id,
                    'issue_request_id' => $issueRequestId,
                    'period_key' => $series->period_key,
                    'counter' => $counter,
                    'number' => $this->formatter->format($series->format, $counter, $date),
                    'status' => DocumentNumberReservation::STATUS_RESERVED,
                    'reserved_by_user_id' => $reservedByUserId,
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two first attempts of the SAME issue request raced: locking a
            // row that does not exist yet locks nothing, so both inserted.
            // The loser returns the winner's reservation (idempotency).
            $existing = $this->findReservation($company, $documentType, $issueRequestId);
            if ($existing) {
                $this->assertRetryKeepsClientSeries($existing, $clientSeriesRef, $clientSeriesPurpose);

                return $existing;
            }

            throw $e;
        }
    }

    /**
     * Marks a reservation confirmed once the client has persisted the issued
     * snapshot. Stores only an opaque hash + format version - never content.
     * Idempotent for already confirmed reservations; refuses voided ones.
     *
     * $issuedNumber is the number the client saved the document under. The
     * client formats it itself, from the counter and the format its series
     * has at that moment, so it can differ from the rendering stored at the
     * reservation: the format was edited before a retried issue, or it is
     * one the server cannot store. For a client series it replaces the stored
     * number - the lookup by number (accountant package items without a
     * document id) then finds the document under the number it carries. Only
     * a confirmation brings it, so an attempt that reserved and then gave up
     * changes nothing; a later confirmation follows a later save of the same
     * document, which is the write the document keeps. The hash and its
     * format version are then taken from that confirmation as well: they
     * describe the snapshot saved under the number, and the pair must not
     * come from two different saves.
     *
     * $reservationKey (see reservationInstanceKey) names the reservation the
     * client issued with. A reservation is addressed by the document id, and
     * a released number can be reserved again under the same id; a
     * confirmation of the earlier one that arrives late then finds its
     * successor. With a key of another reservation nothing is stored - the
     * successor keeps its own number and hash. A client that sends no key is
     * taken at its word, as before.
     */
    public function confirmReservation(
        Company $company,
        string $documentType,
        string $issueRequestId,
        ?string $snapshotHash = null,
        ?string $snapshotFormatVersion = null,
        ?string $issuedNumber = null,
        ?string $reservationKey = null,
    ): DocumentNumberReservation {
        return DB::transaction(function () use ($company, $documentType, $issueRequestId, $snapshotHash, $snapshotFormatVersion, $issuedNumber, $reservationKey) {
            $reservation = $this->lockedReservation($company, $documentType, $issueRequestId);

            if ($reservationKey !== null && $reservationKey !== ''
                && ! hash_equals($this->reservationInstanceKey($reservation), $reservationKey)) {
                return $reservation;
            }

            if ($reservation->status === DocumentNumberReservation::STATUS_VOIDED) {
                throw ValidationException::withMessages([
                    'issue_request_id' => ['Reservation was voided and cannot be confirmed.'],
                ]);
            }

            if ($reservation->status !== DocumentNumberReservation::STATUS_CONFIRMED) {
                $reservation->status = DocumentNumberReservation::STATUS_CONFIRMED;
                $reservation->confirmed_hash = $snapshotHash;
                $reservation->confirmed_format_version = $snapshotFormatVersion;
            }

            $issuedNumber = trim((string) $issuedNumber);
            if ($issuedNumber !== '' && $issuedNumber !== $reservation->number
                && CompanyDocumentSequence::query()
                    ->whereKey($reservation->company_document_sequence_id)
                    ->whereNotNull('client_series_ref')
                    ->exists()) {
                $reservation->number = $issuedNumber;
                $reservation->confirmed_hash = $snapshotHash;
                $reservation->confirmed_format_version = $snapshotFormatVersion;
            }

            if ($reservation->isDirty()) {
                $reservation->save();
            }

            return $reservation;
        });
    }

    /**
     * Opaque name of this very reservation row, handed to the client with
     * the reservation and echoed in its confirmation. Derived from the row
     * id, which is never given out again, and keyed so that it tells nothing
     * about how many reservations the server holds.
     */
    public function reservationInstanceKey(DocumentNumberReservation $reservation): string
    {
        return substr(hash_hmac('sha256', 'document-number-reservation|'.$reservation->getKey(), (string) config('app.key')), 0, 32);
    }

    /**
     * Voids an unconfirmed reservation (client abandoned the issue). The
     * number is NOT recycled - the sequence keeps its gap. Idempotent for
     * already voided reservations; refuses confirmed ones.
     */
    public function voidReservation(
        Company $company,
        string $documentType,
        string $issueRequestId,
    ): DocumentNumberReservation {
        return DB::transaction(function () use ($company, $documentType, $issueRequestId) {
            $reservation = $this->lockedReservation($company, $documentType, $issueRequestId);

            if ($reservation->status === DocumentNumberReservation::STATUS_CONFIRMED) {
                throw ValidationException::withMessages([
                    'issue_request_id' => ['Reservation was confirmed and cannot be voided.'],
                ]);
            }

            if ($reservation->status !== DocumentNumberReservation::STATUS_VOIDED) {
                $reservation->status = DocumentNumberReservation::STATUS_VOIDED;
                $reservation->save();
            }

            return $reservation;
        });
    }

    /**
     * Releases the reservation holding a deleted invoice's number so the
     * sequence stays GAPLESS (P3 numbering rework, user requirement: deleted
     * numbers must be reissued). Only the HIGHEST counter of the series
     * period can be released - deleting older invoices is refused upstream,
     * and this guard makes the rule race-safe. Chained deletes (newest
     * first) release one number at a time.
     *
     * The reservation is addressed by its issue_request_id (the local-first
     * document id) when given: the client renders the number with its LOCAL
     * series format, which may differ from the server series format stored
     * on the reservation, so a by-number lookup silently missed and the
     * reservation floor kept the deleted number burned. The number lookup
     * (current period of the default series) remains for documents whose
     * reservation key the client does not know (imported / auto-issued) -
     * and is skipped for a document of a client series ($clientSeriesRef):
     * its number was never the default series' to release, and a retry after
     * a lost answer would free an ordinary document with the same number.
     *
     * Returns released=false with reason "not_found" when no reservation
     * holds the number (pre-allocator documents) - a harmless no-op.
     *
     * @return array{released: bool, reason?: string}
     */
    public function releaseReservation(
        Company $company,
        string $documentType,
        ?string $issueRequestId,
        ?string $number,
        ?string $clientSeriesRef = null,
    ): array {
        return DB::transaction(function () use ($company, $documentType, $issueRequestId, $number, $clientSeriesRef) {
            // A local-first document sent to e-Faktura is on record at the
            // tax authority under this number - releasing it would hand the
            // same number to the next invoice. Mirrors the server-document
            // rule (BusinessDocument::hasBlockingRelations).
            //
            // The submission's bridge_company_id is not always this company
            // (the company-less send path uses the sender's first e-Faktura
            // company), and in a shared company another member may have sent
            // it - so it counts when it belongs to this company OR was sent
            // by its owner or any (also former) member.
            if ($issueRequestId !== null && $issueRequestId !== ''
                && EphemeralEfakturaSubmission::query()
                    ->where('evolu_document_id', $issueRequestId)
                    ->where(fn ($query) => $query
                        ->where('bridge_company_id', $company->id)
                        ->orWhereIn('user_id', $this->companyUserIds($company)))
                    ->exists()) {
                throw ValidationException::withMessages([
                    'efaktura' => ['This document was submitted to e-Faktura - its number cannot be released.'],
                ]);
            }

            $candidate = null;
            if ($issueRequestId !== null && $issueRequestId !== '') {
                $candidate = $this->findReservation($company, $documentType, $issueRequestId);
            }

            if (! $candidate && $number !== null && $number !== ''
                && ($clientSeriesRef === null || $clientSeriesRef === '')) {
                $default = $this->resolveSeriesForIssue($company, $documentType);
                $periodKey = $this->currentPeriodKey($default->reset_period);
                $candidate = DocumentNumberReservation::query()
                    ->where('company_document_sequence_id', $default->id)
                    ->where('period_key', $periodKey)
                    ->where('number', $number)
                    ->first();
            }

            if (! $candidate) {
                return ['released' => false, 'reason' => 'not_found'];
            }

            // Series first, then the reservation - the same lock order as
            // the reserve path.
            $series = CompanyDocumentSequence::query()
                ->where('id', $candidate->company_document_sequence_id)
                ->lockForUpdate()
                ->firstOrFail();
            $reservation = DocumentNumberReservation::query()
                ->whereKey($candidate->id)
                ->lockForUpdate()
                ->first();
            if (! $reservation) {
                return ['released' => false, 'reason' => 'not_found'];
            }

            $scoped = DocumentNumberReservation::query()
                ->where('company_document_sequence_id', $series->id)
                ->when(
                    $reservation->period_key === null,
                    fn ($query) => $query->whereNull('period_key'),
                    fn ($query) => $query->where('period_key', $reservation->period_key),
                );

            $maxCounter = (int) (clone $scoped)->max('counter');
            if ((int) $reservation->counter !== $maxCounter) {
                throw ValidationException::withMessages([
                    'number' => ['Only the most recent number of the series can be released.'],
                ]);
            }

            $reservation->delete();

            // Explicit lowering (the stored counter is otherwise a floor):
            // back to just below the released number - not to the remaining
            // reservations, which would also drop a manual start value.
            $lowered = max((int) (clone $scoped)->max('counter'), (int) $reservation->counter - 1);
            $floors = is_array($series->period_floors) ? $series->period_floors : [];
            if ($series->period_key === $reservation->period_key
                && (int) $series->last_number > $lowered) {
                $series->last_number = $lowered;
                $series->save();
            } elseif ($reservation->period_key !== null
                && (int) ($floors[$reservation->period_key] ?? 0) > $lowered) {
                // The row has moved on to another period - lower the floor
                // kept for the reservation's period instead.
                $floors[$reservation->period_key] = $lowered;
                $series->period_floors = $floors;
                $series->save();
            }
            if ($this->lowerCarriedCounter($series, $reservation)) {
                $series->save();
            }

            AuditLog::log('company.document_number_released', 'company', $company->id, [
                'document_type' => $documentType,
                'number' => $reservation->number,
                'counter' => (int) $reservation->counter,
            ]);

            return ['released' => true];
        });
    }

    /**
     * The other half of carryCounterIntoResetPeriod(): a counter carried over
     * a reset-policy change stands in another period than the reservation it
     * came from. When that reservation is released, the carried value has to
     * go down with it, or the freed number is never handed out again.
     *
     * Only a period of another kind (all / year / month) whose counter is
     * exactly the released one and which has no reservation of its own at or
     * above it is touched - a counter held up by its own reservations stays.
     */
    protected function lowerCarriedCounter(CompanyDocumentSequence $series, DocumentNumberReservation $released): bool
    {
        $counter = (int) $released->counter;
        if ($counter <= 0) {
            return false;
        }
        $kind = $this->periodKind($released->period_key);
        $carriedInto = fn (?string $key, int $value): bool => $key !== null
            && $this->periodKind($key) !== $kind
            && $value === $counter
            && (int) DocumentNumberReservation::query()
                ->where('company_document_sequence_id', $series->id)
                ->where('period_key', $key)
                ->max('counter') < $counter;

        $changed = false;
        if ($carriedInto($series->period_key, (int) $series->last_number)) {
            $series->last_number = $counter - 1;
            $changed = true;
        }

        $floors = is_array($series->period_floors) ? $series->period_floors : [];
        foreach ($floors as $key => $value) {
            if ($carriedInto((string) $key, (int) $value)) {
                $floors[$key] = $counter - 1;
                $changed = true;
            }
        }
        if ($changed) {
            $series->period_floors = $floors ?: null;
        }

        return $changed;
    }

    /** "all", "year" or "month" - which reset policy a period key belongs to. */
    protected function periodKind(?string $periodKey): string
    {
        return match (true) {
            $periodKey === null, $periodKey === 'all' => 'all',
            str_contains($periodKey, '-') => 'month',
            default => 'year',
        };
    }

    /**
     * Owner and every member (active or former) of the company.
     *
     * @return array<int, int>
     */
    protected function companyUserIds(Company $company): array
    {
        return array_values(array_unique(array_filter([
            (int) $company->user_id,
            ...$company->members()->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
        ])));
    }

    public function findReservation(
        Company $company,
        string $documentType,
        string $issueRequestId,
    ): ?DocumentNumberReservation {
        return DocumentNumberReservation::query()
            ->where('company_id', $company->id)
            ->where('document_type', $documentType)
            ->where('issue_request_id', $issueRequestId)
            ->first();
    }

    /**
     * Highest counter ever reserved for the series' current period. Safe
     * against races: every reservation for a series runs under the same
     * lockForUpdate on the series row.
     */
    protected function reservedCounterFloor(CompanyDocumentSequence $series): int
    {
        return (int) DocumentNumberReservation::query()
            ->where('company_document_sequence_id', $series->id)
            ->when(
                $series->period_key === null,
                fn ($query) => $query->whereNull('period_key'),
                fn ($query) => $query->where('period_key', $series->period_key),
            )
            ->max('counter');
    }

    protected function lockedReservation(
        Company $company,
        string $documentType,
        string $issueRequestId,
    ): DocumentNumberReservation {
        $reservation = DocumentNumberReservation::query()
            ->where('company_id', $company->id)
            ->where('document_type', $documentType)
            ->where('issue_request_id', $issueRequestId)
            ->lockForUpdate()
            ->first();

        if (! $reservation) {
            throw ValidationException::withMessages([
                'issue_request_id' => ['No reservation found for this issue request.'],
            ]);
        }

        return $reservation;
    }

    /**
     * Next counter WITHOUT allocating it. Read-only: previews used to save
     * a recomputed counter from an unlocked GET, racing the reserve path.
     */
    public function previewNextCounter(Company $company, string $documentType, ?int $localHighCounter = null): int
    {
        $series = $this->resolveSeriesForIssue($company, $documentType);
        $this->alignCounter($series, $localHighCounter, now());

        return (int) $series->last_number + 1;
    }

    public function previewNext(CompanyDocumentSequence $series, ?int $counterOverride = null): string
    {
        $date = now();
        if ($counterOverride === null) {
            $series = clone $series;
            $this->alignCounter($series, null, $date);
            $counterOverride = (int) $series->last_number + 1;
        }

        return $this->formatter->format($series->format, $counterOverride, $date);
    }

    public function previewNextNumber(Company $company, string $documentType, ?int $localHighCounter = null): string
    {
        return $this->formatter->format(
            $this->resolveSeriesForIssue($company, $documentType)->format,
            $this->previewNextCounter($company, $documentType, $localHighCounter),
        );
    }

    /**
     * Recalculate the default series counter after documents were deleted.
     * The deleted numbers are the explicit lowering path of a gapless
     * delete: the counter drops to just below the smallest of them (never
     * below what the remaining documents and reservations use). Without
     * them the counter only rises.
     *
     * @param  array<int, string>  $deletedNumbers
     */
    public function syncSeriesAfterDocumentChange(Company $company, string $documentType, array $deletedNumbers = []): void
    {
        DB::transaction(function () use ($company, $documentType, $deletedNumbers) {
            $series = CompanyDocumentSequence::query()
                ->where('company_id', $company->id)
                ->where('document_type', $documentType)
                ->where('is_default', true)
                ->lockForUpdate()
                ->first();

            if (! $series) {
                return;
            }

            $date = now();
            $released = [];
            foreach ($deletedNumbers as $number) {
                $counter = $this->formatter->counterInPeriod(
                    (string) $series->format,
                    $number,
                    (string) $series->reset_period,
                    $date,
                );
                if ($counter !== null) {
                    $released[] = $counter;
                }
            }

            $this->alignCounter($series, null, $date, $released !== [] ? min($released) - 1 : null);
            $series->save();
        });
    }

    /**
     * Brings the (in-memory) series counter to the highest number used in
     * the CURRENT period: server documents of that period, the local-first
     * client's high counter (only meaningful for the same period), every
     * reservation of the period and the stored counter itself - the "last
     * used" value a migrating user types into the series panel is a floor
     * (syncPeriod() resets it to 0 in a new period). It is lowered only
     * through $lowerTo, the explicit gapless-delete path. Callers that
     * allocate save it under the series row lock; previews never save.
     */
    protected function alignCounter(
        CompanyDocumentSequence $series,
        ?int $localHighCounter,
        CarbonInterface $date,
        ?int $lowerTo = null,
    ): void {
        $this->syncPeriod($series, $date);

        $stored = (int) $series->last_number;
        $floor = $lowerTo !== null ? min($stored, max(0, $lowerTo)) : $stored;

        $counter = $this->highestUsedCounterInPeriod($series, $date);
        if ($localHighCounter !== null && $localHighCounter > $counter) {
            $counter = $localHighCounter;
        }

        $series->last_number = max($counter, $floor, $this->reservedCounterFloor($series));
    }

    /**
     * Highest counter among server documents numbered in this series'
     * format AND period. Numbers of earlier years (yearly reset), other
     * formats or foreign imports do not count.
     */
    protected function highestUsedCounterInPeriod(CompanyDocumentSequence $series, CarbonInterface $date): int
    {
        $rows = $series->document_type === 'expense'
            ? BusinessExpense::query()
                ->where('company_id', $series->company_id)
                ->whereNotNull('internal_number')
                ->get(['internal_number as number', 'issue_date'])
            : BusinessDocument::query()
                ->where('company_id', $series->company_id)
                ->where('type', $series->document_type)
                ->whereNotNull('number')
                ->get(['number', 'issue_date']);

        $max = 0;
        foreach ($rows as $row) {
            $counter = $this->formatter->counterInPeriod(
                (string) $series->format,
                (string) $row->number,
                (string) $series->reset_period,
                $date,
                $row->issue_date ? Carbon::parse($row->issue_date) : null,
            );
            if ($counter !== null && $counter > $max) {
                $max = $counter;
            }
        }

        return $max;
    }

    /**
     * A local high counter observed at $observedAt (the synced auto-issue
     * profile) belongs to the period it was observed in. Applied in a later
     * period it carried last year's count into the new year.
     */
    public function localHighCounterForCurrentPeriod(
        Company $company,
        string $documentType,
        ?int $counter,
        ?CarbonInterface $observedAt,
    ): ?int {
        if ($counter === null || $observedAt === null) {
            return null;
        }

        $resetPeriod = (string) $this->resolveSeriesForIssue($company, $documentType)->reset_period;

        return $this->currentPeriodKey($resetPeriod, $observedAt) === $this->currentPeriodKey($resetPeriod)
            ? $counter
            : null;
    }

    /**
     * Memo of latestNumberedDocumentId() per company + type. The service is
     * bound "scoped" (one instance per request / queue job) and every
     * BusinessDocument save or delete clears it, so a bulk delete or a
     * batch of serialized documents (can_delete is appended) does not
     * re-scan the series each time.
     *
     * @var array<string, string|null>
     */
    protected array $latestNumberedCache = [];

    public function forgetLatestNumbered(): void
    {
        $this->latestNumberedCache = [];
    }

    /**
     * Id of the document holding the top number of its type - the only
     * numbered document that may be deleted (gapless numbering). Ordered by
     * the number parsed with the default series format (year, month,
     * counter) - not by created_at: drafts are issued in any order and the
     * issue date of an issued document can be edited, so the candidates
     * cannot be narrowed by date in SQL without breaking that rule. The
     * scan reads four plain columns (no model hydration) and is memoized.
     */
    public function latestNumberedDocumentId(string $companyId, string $documentType): ?string
    {
        $key = $companyId.'|'.$documentType;
        if (array_key_exists($key, $this->latestNumberedCache)) {
            return $this->latestNumberedCache[$key];
        }

        $series = CompanyDocumentSequence::query()
            ->where('company_id', $companyId)
            ->where('document_type', $documentType)
            ->where('is_default', true)
            ->orderBy('id')
            ->first(['format', 'reset_period']);
        $format = (string) $series?->format;
        $resetPeriod = (string) ($series->reset_period ?? 'yearly');

        $latestId = null;
        $latestKey = null;
        $rows = BusinessDocument::query()
            ->where('company_id', $companyId)
            ->where('type', $documentType)
            ->whereNotNull('number')
            ->toBase()
            ->get(['id', 'number', 'issue_date', 'created_at']);
        foreach ($rows as $row) {
            $sortKey = $this->sortKeyFor(
                $format,
                $resetPeriod,
                (string) $row->number,
                $row->issue_date !== null ? Carbon::parse($row->issue_date) : null,
                $row->created_at !== null ? Carbon::parse($row->created_at) : null,
            ).(string) $row->id;
            if ($latestKey === null || strcmp($sortKey, $latestKey) > 0) {
                $latestKey = $sortKey;
                $latestId = (string) $row->id;
            }
        }

        return $this->latestNumberedCache[$key] = $latestId;
    }

    /** Sortable "position in the sequence" of a numbered document. */
    public function numberSortKey(string $format, BusinessDocument $document, string $resetPeriod = 'yearly'): string
    {
        return $this->sortKeyFor(
            $format,
            $resetPeriod,
            (string) $document->number,
            $document->issue_date ? Carbon::parse($document->issue_date) : null,
            $document->created_at,
        );
    }

    protected function sortKeyFor(
        string $format,
        string $resetPeriod,
        string $number,
        ?CarbonInterface $issueDate,
        ?CarbonInterface $createdAt,
    ): string {
        $parsed = $format !== '' ? $this->formatter->parse($format, $number) : null;

        if ($resetPeriod === 'never') {
            // The counter never restarts, so it alone orders the sequence -
            // an (editable) issue date must not lift a lower number above a
            // higher one across years, e.g. in a counter-only FVNNNN series.
            $year = 0;
            $month = 0;
        } else {
            $year = $parsed['year'] ?? null;
            $year = $year !== null ? (strlen($year) <= 2 ? 2000 + (int) $year : (int) $year) : ($issueDate !== null ? $issueDate->year : 0);
            $month = $parsed['month'] ?? null;
            $month = $month !== null ? (int) $month : 0;
        }

        // A number outside the series format (imported, older format) falls
        // back to its trailing digits.
        $counter = $parsed['counter']
            ?? (preg_match('/(\d{1,12})$/', $number, $m) ? (int) $m[1] : 0);

        return sprintf(
            '%04d%02d%d%012d%s%012d',
            $year,
            $month,
            $parsed !== null ? 1 : 0,
            $counter,
            $issueDate?->format('Ymd') ?? '00000000',
            $createdAt?->getTimestamp() ?? 0,
        );
    }

    public function currentPeriodKey(string $resetPeriod, ?CarbonInterface $date = null): string
    {
        $date ??= now();

        return match ($resetPeriod) {
            'monthly' => $date->format('Y-m'),
            'never' => 'all',
            default => $date->format('Y'),
        };
    }

    /**
     * The client's local date is trusted for the period only within one day
     * of the server's (UTC) date - enough for every timezone, useless for
     * back- or forward-dating a number into another year.
     */
    protected function resolvePeriodDate(?CarbonInterface $periodDate): CarbonInterface
    {
        $now = now();
        if ($periodDate === null) {
            return $now;
        }

        $days = abs($now->copy()->startOfDay()->diffInDays($periodDate->copy()->startOfDay(), false));

        return $days <= 1 ? $periodDate->copy()->setTimeFrom($now) : $now;
    }

    /**
     * Default number series seeded for new companies.
     * Format tokens: Y = year, M = month, N = counter (run of 2+). Legacy R/C still work.
     * Single Y or N are literal characters. Literal prefix letters must not use token runs.
     *
     * @return array<int, array<string, mixed>>
     */
    public function defaultSeriesDefinitions(?string $locale = null): array
    {
        return array_map(function (array $def) use ($locale) {
            return [
                'document_type' => $def['document_type'],
                'name' => LandingCopy::get($def['name_key'], $locale),
                'format' => $def['format'],
                'is_default' => true,
            ];
        }, $this->defaultSeriesFormatDefinitions());
    }

    /**
     * @return array<int, array{document_type: string, name_key: string, format: string}>
     */
    protected function defaultSeriesFormatDefinitions(): array
    {
        return [
            ['document_type' => 'invoice', 'name_key' => 'invoicing.series_default_name_invoice', 'format' => 'INVYYYYNNNN'],
            ['document_type' => 'credit_note', 'name_key' => 'invoicing.series_default_name_credit_note', 'format' => 'CNYYYYNNNN'],
            ['document_type' => 'proforma', 'name_key' => 'invoicing.series_default_name_proforma', 'format' => 'PFYYYYNNNN'],
            ['document_type' => 'delivery_note', 'name_key' => 'invoicing.series_default_name_delivery_note', 'format' => 'DELYYYYNNNN'],
            ['document_type' => 'quote', 'name_key' => 'invoicing.series_default_name_quote', 'format' => 'QTYYYYNNNN'],
            ['document_type' => 'order_received', 'name_key' => 'invoicing.series_default_name_order_received', 'format' => 'POYYYYNNNN'],
            ['document_type' => 'order_issued', 'name_key' => 'invoicing.series_default_name_order_issued', 'format' => 'SOYYYYNNNN'],
            ['document_type' => 'expense', 'name_key' => 'invoicing.series_default_name_expense', 'format' => 'EXPYYYYNNNN'],
        ];
    }

    public function seedDefaultsForCompany(Company $company, ?string $locale = null): void
    {
        foreach ($this->defaultSeriesDefinitions($locale) as $def) {
            $exists = CompanyDocumentSequence::query()
                ->where('company_id', $company->id)
                ->where('document_type', $def['document_type'])
                ->where('is_default', true)
                ->exists();

            if ($exists) {
                continue;
            }

            CompanyDocumentSequence::create([
                'company_id' => $company->id,
                'document_type' => $def['document_type'],
                'name' => $def['name'],
                'format' => $def['format'],
                'reset_period' => 'yearly',
                'is_default' => $def['is_default'],
                'period_key' => $this->currentPeriodKey('yearly'),
                'last_number' => 0,
            ]);
        }
    }

    protected function resolveSeriesForIssue(Company $company, string $documentType): CompanyDocumentSequence
    {
        $series = CompanyDocumentSequence::query()
            ->where('company_id', $company->id)
            ->where('document_type', $documentType)
            ->where('is_default', true)
            ->first();

        if ($series) {
            return $series;
        }

        $this->seedDefaultsForCompany($company);

        $series = CompanyDocumentSequence::query()
            ->where('company_id', $company->id)
            ->where('document_type', $documentType)
            ->where('is_default', true)
            ->first();

        if (! $series) {
            throw ValidationException::withMessages([
                'number_series' => ['No default number series found for this document type.'],
            ]);
        }

        return $series;
    }

    /**
     * Sequence of a client series (a non-default series of a local-first
     * company, addressed by the series id of its local database). Created on
     * the first reservation. The company row lock serializes two first
     * reservations; the unique index is the backstop for the same race
     * across the idempotent retry in reserveNumberForIssue().
     *
     * The reset period follows the client's series so the counter restarts
     * with the client's period. The format only renders the informational
     * number stored on the reservation - the client formats the visible
     * number itself from the counter.
     */
    protected function resolveClientSeriesForIssue(
        Company $company,
        string $documentType,
        string $clientSeriesRef,
        ?string $clientSeriesFormat,
        ?string $clientSeriesResetPeriod,
        ?string $clientSeriesPurpose = null,
        ?CarbonInterface $date = null,
    ): CompanyDocumentSequence {
        Company::query()->whereKey($company->getKey())->lockForUpdate()->first();

        $purpose = $clientSeriesPurpose === self::CLIENT_SERIES_PURPOSE_BITCOIN ? $clientSeriesPurpose : null;

        $resetPeriod = in_array($clientSeriesResetPeriod, ['yearly', 'monthly', 'never'], true)
            ? $clientSeriesResetPeriod
            : null;
        $format = $this->storableClientSeriesFormat($clientSeriesFormat);

        // Locked before anything is read from its reservations: a change of
        // the reset policy carries the highest reserved counter into the new
        // period, and a release (which locks this row, not the company)
        // that deletes that reservation in between would leave the carried
        // floor above the number it has just freed.
        $series = CompanyDocumentSequence::query()
            ->where('company_id', $company->id)
            ->where('document_type', $documentType)
            ->where('client_series_ref', $clientSeriesRef)
            ->lockForUpdate()
            ->first();

        if ($series) {
            $dirty = false;
            if ($resetPeriod !== null && $series->reset_period !== $resetPeriod) {
                $this->carryCounterIntoResetPeriod($series, $resetPeriod, $date);
                $series->reset_period = $resetPeriod;
                $dirty = true;
            }
            if ($format !== null && $series->format !== $format) {
                $series->format = $format;
                $dirty = true;
            }
            // The purpose changes, in either direction, only while the
            // sequence holds no number. E-faktura and the accountant package
            // read it for every document numbered here: a request that knows
            // the series as another kind (it was changed on a device that
            // does not have those documents, or by another member) would
            // otherwise reclassify them, or issue a document that this very
            // sequence then treats as the other kind.
            //
            // A voided reservation counts as a number held: the client stores
            // the issued document before it confirms, so a void that arrives
            // in between leaves a real document behind it.
            if ($series->client_series_purpose !== $purpose) {
                $holdsNumbers = DocumentNumberReservation::query()
                    ->where('company_document_sequence_id', $series->id)
                    ->exists();
                if ($holdsNumbers) {
                    throw $this->clientSeriesPurposeConflict();
                }
                $series->client_series_purpose = $purpose;
                $dirty = true;
            }
            if ($dirty) {
                $series->save();
            }

            return $series;
        }

        $existing = CompanyDocumentSequence::query()
            ->where('company_id', $company->id)
            ->where('document_type', $documentType)
            ->whereNotNull('client_series_ref')
            ->count();
        if ($existing >= self::MAX_CLIENT_SERIES_PER_TYPE) {
            throw ValidationException::withMessages([
                'series_ref' => ['Too many number series for this document type.'],
            ]);
        }

        $resetPeriod ??= 'yearly';

        return CompanyDocumentSequence::create([
            'company_id' => $company->id,
            'document_type' => $documentType,
            'name' => 'Client series',
            'format' => $format ?? self::CLIENT_SERIES_FALLBACK_FORMAT,
            'reset_period' => $resetPeriod,
            'is_default' => false,
            'client_series_ref' => $clientSeriesRef,
            'client_series_purpose' => $purpose,
            'period_key' => $this->currentPeriodKey($resetPeriod),
            'last_number' => 0,
        ]);
    }

    /**
     * A retried issue request gets its reservation back without touching the
     * sequence, so what a fresh reservation would be asked is asked here.
     *
     * The series. A counter is only good for the series it was drawn from:
     * formatted in another one it repeats or skips a number there. The
     * current client refuses such an answer itself, but a build from before
     * client series does not know the field that tells it, and would issue
     * an ordinary document with the counter of a Bitcoin series - under a
     * document id this server keeps as Bitcoin. So the request is refused
     * here, whichever way the series differs.
     *
     * The purpose. The series may have been turned into the other kind
     * locally between the two attempts (its only number is this unissued
     * one, which the device does not count as a document). Returning the
     * reservation then would issue the document as one kind while the server
     * keeps it as the other.
     *
     * The reservation itself stays as it is in both cases: it may already be
     * a document on another device.
     */
    protected function assertRetryKeepsClientSeries(
        DocumentNumberReservation $reservation,
        ?string $clientSeriesRef,
        ?string $clientSeriesPurpose,
    ): void {
        $requestedRef = $clientSeriesRef !== null && $clientSeriesRef !== '' ? $clientSeriesRef : null;
        $series = CompanyDocumentSequence::query()->find($reservation->company_document_sequence_id);
        $reservedRef = $series?->client_series_ref;
        $reservedRef = $reservedRef !== null && $reservedRef !== '' ? $reservedRef : null;

        if ($reservedRef !== $requestedRef) {
            throw ValidationException::withMessages([
                'series_changed' => ['A number was already reserved for this document in another number series.'],
            ]);
        }

        if ($series === null || $requestedRef === null
            || $reservation->status === DocumentNumberReservation::STATUS_VOIDED) {
            return;
        }

        $purpose = $clientSeriesPurpose === self::CLIENT_SERIES_PURPOSE_BITCOIN ? $clientSeriesPurpose : null;
        if ($series->client_series_purpose !== $purpose) {
            throw $this->clientSeriesPurposeConflict();
        }
    }

    protected function clientSeriesPurposeConflict(): ValidationException
    {
        return ValidationException::withMessages([
            'series_purpose' => ['This number series already holds numbers of the other kind (Bitcoin or ordinary) and cannot change it.'],
        ]);
    }

    /**
     * True when the number of this local-first document was reserved in a
     * Bitcoin client series - see bitcoinClientSeriesValues() for whose. The
     * reservation is the server's own record of the series, independent of
     * what the sending client says about the document.
     */
    public function isIssuedInBitcoinClientSeries(
        string $issueRequestId,
        ?int $userId,
        ?Company $company = null,
        ?string $documentType = null,
    ): bool {
        return $this->bitcoinClientSeriesIssueIds([$issueRequestId], $userId, $company, $documentType) !== [];
    }

    /**
     * Those of the given local-first document ids whose number was reserved
     * in a Bitcoin client series - one query for a whole export batch.
     *
     * The allocator keys a reservation by company, document type and this
     * id, so the same id can be reserved again under another type. With
     * $documentType (the type of the document being sent or exported) only a
     * reservation of that type answers - one made under the id of an
     * ordinary document in a Bitcoin series of another type does not.
     *
     * @param  list<string>  $issueRequestIds
     * @return list<string>
     */
    public function bitcoinClientSeriesIssueIds(
        array $issueRequestIds,
        ?int $userId,
        ?Company $company = null,
        ?string $documentType = null,
    ): array {
        return $this->bitcoinClientSeriesValues('issue_request_id', $issueRequestIds, $userId, $company, $documentType);
    }

    /**
     * The same by document number, for an item that arrives without its
     * document id (the export sends the id only with a Bitcoin payment link).
     *
     * A number, unlike a document id, is unique only within one company and
     * one document type (formats are kept apart per type), so it is matched
     * on the company of the export and the type of the item. Best effort: the
     * reservation stores the number in the client's own format, except for a
     * format the server cannot store (see storableClientSeriesFormat) - such
     * a number is not recognised here and the client's own selection is the
     * only thing that leaves the document out. The stand-in the server keeps
     * for it until the confirmation brings the issued number is no document's
     * number and answers nothing (see holdsStandInNumber).
     *
     * @param  list<string>  $numbers
     * @return list<string>
     */
    public function bitcoinClientSeriesNumbers(array $numbers, Company $company, string $documentType): array
    {
        return $this->bitcoinClientSeriesValues('number', $numbers, null, $company, $documentType);
    }

    /**
     * Reservations of Bitcoin client series in reach of this request.
     *
     * A request that names its company is answered by that company's
     * reservations (whichever member made them) and by the user's own: a
     * reservation in another company the user merely has access to must not
     * decide about this company's document. Only a request that names no
     * company (the company-less routes) looks at every company the user owns
     * or shares - there a document of a shared company, reserved by whichever
     * member issued it, cannot be found any other way.
     *
     * A voided reservation answers too. The client stores the issued document
     * before its best-effort confirmation, so a void that reaches an
     * unconfirmed reservation does not mean that no document carries the
     * number. The number of a voided reservation is never handed out again
     * and its issue request is never given another one, so it cannot stand
     * for an ordinary document either.
     *
     * @param  list<string>  $values
     * @return list<string>
     */
    protected function bitcoinClientSeriesValues(
        string $column,
        array $values,
        ?int $userId,
        ?Company $company,
        ?string $documentType = null,
    ): array {
        $values = array_values(array_unique(array_filter(
            $values,
            static fn (string $value): bool => $value !== '',
        )));
        if ($values === [] || ($userId === null && $company === null)) {
            return [];
        }

        return DocumentNumberReservation::query()
            ->whereIn($column, $values)
            ->when($documentType !== null, fn ($query) => $query->where('document_type', $documentType))
            ->where(function ($query) use ($userId, $company) {
                if ($userId !== null) {
                    $query->orWhere('reserved_by_user_id', $userId);
                }
                if ($company !== null) {
                    $query->orWhere('company_id', $company->id);
                } elseif ($userId !== null) {
                    $query->orWhereIn('company_id', Company::query()
                        ->where('user_id', $userId)
                        ->orWhereHas('members', fn ($members) => $members->where('user_id', $userId))
                        ->select('id'));
                }
            })
            ->whereHas('sequence', fn ($query) => $query->where('client_series_purpose', self::CLIENT_SERIES_PURPOSE_BITCOIN))
            ->get([$column, 'number', 'counter', 'status'])
            ->reject(fn (DocumentNumberReservation $reservation): bool => $column === 'number'
                && $this->holdsStandInNumber($reservation))
            ->pluck($column)
            ->map(static fn (mixed $value): string => (string) $value)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * True while the number of the reservation is the server's stand-in for a
     * client format it cannot store (CLIENT_SERIES_FALLBACK_FORMAT) and no
     * confirmation has brought the number the document was issued with.
     *
     * The document itself carries the number in the client's format, so the
     * stand-in is the number of no Bitcoin document; matched by number it
     * could only drop an ordinary document that happens to be numbered so.
     * The document id of such a reservation answers as before. A series
     * whose own format is the fallback format is not told apart: its
     * unconfirmed numbers are not matched either, and the client's own
     * selection leaves those documents out.
     */
    protected function holdsStandInNumber(DocumentNumberReservation $reservation): bool
    {
        return $reservation->status !== DocumentNumberReservation::STATUS_CONFIRMED
            && $reservation->number === $this->formatter->format(
                self::CLIENT_SERIES_FALLBACK_FORMAT,
                (int) $reservation->counter,
            );
    }

    /**
     * A change of the reset policy moves the sequence to a period of another
     * kind ("all", a year, a month), whose reservation floor knows nothing of
     * the numbers already handed out. A device that does not have those
     * documents yet (its local high counter is too low) would then get a
     * counter again - with a format that does not show the period, the same
     * number. So the counters reserved since the start of the new policy's
     * current period become the floor of that period; a later period still
     * starts at 0.
     */
    protected function carryCounterIntoResetPeriod(
        CompanyDocumentSequence $series,
        string $resetPeriod,
        ?CarbonInterface $date,
    ): void {
        $date ??= now();
        $newKey = $this->currentPeriodKey($resetPeriod, $date);

        // One day of margin: the client's period date may differ from the
        // server's UTC date by a day (see resolvePeriodDate).
        $since = match ($resetPeriod) {
            'yearly' => $date->copy()->startOfYear()->subDay(),
            'monthly' => $date->copy()->startOfMonth()->subDay(),
            default => null,
        };

        $carried = (int) DocumentNumberReservation::query()
            ->where('company_document_sequence_id', $series->id)
            ->when($since !== null, fn ($query) => $query->where('created_at', '>=', $since))
            ->max('counter');
        if ($carried <= 0) {
            return;
        }

        $floors = is_array($series->period_floors) ? $series->period_floors : [];
        $floors[$newKey] = max((int) ($floors[$newKey] ?? 0), $carried);
        $series->period_floors = $floors;
    }

    /** The client's format when the sequence table can hold it, otherwise null. */
    protected function storableClientSeriesFormat(?string $format): ?string
    {
        $format = strtoupper(trim((string) $format));
        if ($format === '' || strlen($format) > 32) {
            return null;
        }

        try {
            $this->formatter->validateFormat($format);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $format;
    }

    /**
     * Switches the series row to the period of $date. The counter of the
     * period being left is kept in period_floors and restored when the row
     * comes back to it: around midnight UTC the client's period date (+-1
     * day) can flip the row between two periods, and a plain reset to 0
     * lost a manually entered floor. A period without a stored floor still
     * starts at 0. Only the two most recent periods are kept.
     */
    protected function syncPeriod(CompanyDocumentSequence $series, ?CarbonInterface $date = null): void
    {
        $key = $this->currentPeriodKey($series->reset_period, $date);
        if ($series->period_key === $key) {
            return;
        }

        $floors = is_array($series->period_floors) ? $series->period_floors : [];
        if ($series->period_key !== null && (int) $series->last_number > 0) {
            $floors[$series->period_key] = (int) $series->last_number;
        }

        $series->period_key = $key;
        $series->last_number = (int) ($floors[$key] ?? 0);

        unset($floors[$key]);
        krsort($floors, SORT_STRING);
        $series->period_floors = array_slice($floors, 0, 2, true) ?: null;
    }
}
