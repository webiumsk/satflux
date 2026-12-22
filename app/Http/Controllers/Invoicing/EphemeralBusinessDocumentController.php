<?php

namespace App\Http\Controllers\Invoicing;

use App\Enums\BusinessDocumentStatus;
use App\Enums\BusinessDocumentType;
use App\Enums\CompanyJurisdiction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Invoicing\EphemeralBusinessDocumentBtcpayRequest;
use App\Http\Requests\Invoicing\EphemeralBusinessDocumentBulkPdfRenderRequest;
use App\Http\Requests\Invoicing\EphemeralBusinessDocumentEfakturaRequest;
use App\Http\Requests\Invoicing\EphemeralBusinessDocumentEmailRequest;
use App\Http\Requests\Invoicing\EphemeralBusinessDocumentPdfRenderRequest;
use App\Http\Requests\Invoicing\EphemeralBusinessDocumentPdfRequest;
use App\Http\Requests\Invoicing\EphemeralCompanyEmailSmtpTestRequest;
use App\Http\Requests\Invoicing\TestEfakturaConnectionRequest;
use App\Models\AuditLog;
use App\Models\BusinessDocument;
use App\Models\BusinessDocumentLine;
use App\Models\BusinessDocumentPaymentIntent;
use App\Models\Company;
use App\Models\EphemeralBtcpayCheckout;
use App\Models\Store;
use App\Models\User;
use App\Services\Invoicing\BusinessDocumentBtcPayService;
use App\Services\Invoicing\BusinessDocumentEmailService;
use App\Services\Invoicing\BusinessDocumentIsdocService;
use App\Services\Invoicing\BusinessDocumentPaymentIntentService;
use App\Services\Invoicing\BusinessDocumentPdfService;
use App\Services\Invoicing\BusinessDocumentUblService;
use App\Services\Invoicing\CanonicalInvoiceBuilder;
use App\Services\Invoicing\CompanyEmailSettingsService;
use App\Services\Invoicing\CompanyPdfFilenameBuilder;
use App\Services\Invoicing\DocumentSequenceService;
use App\Services\Invoicing\Efaktura\EfakturaConnectionTester;
use App\Services\Invoicing\Efaktura\EphemeralEfakturaSubmissionService;
use App\Services\Invoicing\EphemeralBtcpayCheckoutService;
use App\Services\Invoicing\EphemeralDocumentFactory;
use App\Support\Invoicing\CompanyAppSettings;
use App\Support\Invoicing\CompanyEfakturaSettings;
use App\Support\Invoicing\JurisdictionRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EphemeralBusinessDocumentController extends Controller
{
    private const MAX_PDF_AMOUNT = 999_999_999_999.99;

    private const MAX_PDF_QUANTITY = 9_999_999_999.9999;

    public function __construct(
        protected EphemeralDocumentFactory $factory,
        protected BusinessDocumentPdfService $pdfService,
        protected BusinessDocumentIsdocService $isdocService,
        protected BusinessDocumentUblService $ublService,
        protected BusinessDocumentBtcPayService $btcPayService,
        protected EphemeralBtcpayCheckoutService $ephemeralBtcpayCheckoutService,
        protected CompanyPdfFilenameBuilder $pdfFilenameBuilder,
        protected BusinessDocumentEmailService $emailService,
        protected EphemeralEfakturaSubmissionService $efakturaService,
        protected CompanyEmailSettingsService $emailSettingsService,
        protected CanonicalInvoiceBuilder $canonicalBuilder,
        protected DocumentSequenceService $sequenceService,
    ) {}

    public function pdf(EphemeralBusinessDocumentPdfRenderRequest $request, Company $company): Response
    {
        $snapshotCompany = $this->factory->snapshotCompany($company, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithPdf($request, $snapshotCompany, $company);
    }

    public function pdfWithoutCompany(EphemeralBusinessDocumentPdfRenderRequest $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $snapshotCompany = $this->factory->resolveCompany($user, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithPdf($request, $snapshotCompany);
    }

    public function emailPreview(EphemeralBusinessDocumentPdfRequest $request, Company $company): JsonResponse
    {
        $snapshotCompany = $this->factory->snapshotCompany($company, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithEmailPreview($request, $snapshotCompany, $company);
    }

    public function emailPreviewWithoutCompany(EphemeralBusinessDocumentPdfRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $snapshotCompany = $this->factory->resolveCompany($user, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithEmailPreview($request, $snapshotCompany);
    }

    public function sendEmail(EphemeralBusinessDocumentEmailRequest $request, Company $company): JsonResponse
    {
        $snapshotCompany = $this->factory->snapshotCompany($company, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithSendEmail($request, $snapshotCompany, $company);
    }

    public function sendEmailWithoutCompany(EphemeralBusinessDocumentEmailRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $snapshotCompany = $this->factory->resolveCompany($user, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithSendEmail($request, $snapshotCompany);
    }

    public function testEmailSettingsSmtp(EphemeralCompanyEmailSmtpTestRequest $request, Company $company): JsonResponse
    {
        $snapshotCompany = $this->factory->snapshotCompany($company, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithEmailSettingsSmtpTest($request, $snapshotCompany);
    }

    public function testEmailSettingsSmtpWithoutCompany(EphemeralCompanyEmailSmtpTestRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $snapshotCompany = $this->factory->resolveCompany($user, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithEmailSettingsSmtpTest($request, $snapshotCompany);
    }

    public function isdoc(EphemeralBusinessDocumentPdfRequest $request, Company $company): Response
    {
        $snapshotCompany = $this->factory->snapshotCompany($company, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithIsdoc($request, $snapshotCompany, $company);
    }

    public function isdocWithoutCompany(EphemeralBusinessDocumentPdfRequest $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $snapshotCompany = $this->factory->resolveCompany($user, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithIsdoc($request, $snapshotCompany);
    }

    public function ubl(EphemeralBusinessDocumentPdfRequest $request, Company $company): Response
    {
        $snapshotCompany = $this->factory->snapshotCompany($company, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithUbl($request, $snapshotCompany, $company);
    }

    public function ublWithoutCompany(EphemeralBusinessDocumentPdfRequest $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $snapshotCompany = $this->factory->resolveCompany($user, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithUbl($request, $snapshotCompany);
    }

    public function btcpayCheckout(EphemeralBusinessDocumentBtcpayRequest $request, Company $company): JsonResponse
    {
        $snapshotCompany = $this->factory->snapshotCompany($company, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithBtcpayCheckout($request, $snapshotCompany, $company);
    }

    public function btcpayCheckoutWithoutCompany(EphemeralBusinessDocumentBtcpayRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $snapshotCompany = $this->factory->resolveCompany($user, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithBtcpayCheckout($request, $snapshotCompany);
    }

    /**
     * Read-only lookup: the still-payable checkout of a document, or null.
     * Viewing an invoice calls THIS - a BTCPay invoice is only ever minted
     * by an explicit user action (production 2026-07-14: every view of an
     * unpaid invoice created another "New" BTCPay invoice).
     */
    public function btcpayCheckoutExistingWithoutCompany(EphemeralBusinessDocumentBtcpayRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $snapshotCompany = $this->factory->resolveCompany($user, (array) ($request->validated()['company'] ?? []));

        $store = Store::query()
            ->where('id', $request->validated('store_id'))
            ->where('user_id', $user->id)
            ->with('user')
            ->firstOrFail();

        if ($request->validated('document.type') !== BusinessDocumentType::Invoice->value) {
            throw ValidationException::withMessages(['document.type' => ['Bitcoin checkout is supported only for invoices.']]);
        }

        $document = $this->documentForPdf($snapshotCompany, $request->validated(), 'lines');

        return response()->json([
            'data' => $this->findReusableCheckout($user, $store, $document, $request->input('evolu_document_id')),
        ]);
    }

    /** Registered local-first payment capabilities, scoped only to the current owner. */
    public function paymentLinks(Request $request): JsonResponse
    {
        $service = app(BusinessDocumentPaymentIntentService::class);
        $rows = BusinessDocumentPaymentIntent::where('user_id', $request->user()->id)
            ->whereNotNull('evolu_document_id')->orderBy('id')->get();

        return response()->json(['data' => $rows->map(fn ($row) => $service->payload($row))]);
    }

    public function paymentLinkState(Request $request, string $intentId): JsonResponse
    {
        $validated = $request->validate(['expected_version' => ['required', 'integer', 'min:1'],
            'state' => ['required', 'in:paid,revoked']]);
        $service = app(BusinessDocumentPaymentIntentService::class);
        $row = $service->updateState($request->user(), $intentId, $validated['expected_version'], $validated['state']);

        return response()->json(['data' => $service->payload($row)]);
    }

    public function paymentLinkStatus(Request $request): JsonResponse
    {
        $validated = $request->validate(['evolu_document_id' => ['required', 'string', 'max:64']]);
        $row = BusinessDocumentPaymentIntent::where('user_id', $request->user()->id)
            ->where('evolu_document_id', $validated['evolu_document_id'])->first();
        $service = app(BusinessDocumentPaymentIntentService::class);

        return response()->json(['data' => $row ? $service->payload($service->status($row)) : null]);
    }

    public function efakturaBridge(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $bridgeCompany = $this->efakturaService->resolveBridgeCompany($user);

        return response()->json([
            'data' => [
                'configured' => $bridgeCompany !== null && config('efaktura.enabled'),
                'bridge_company_id' => $bridgeCompany?->id,
                'bridge_company_name' => $bridgeCompany?->legal_name ?: $bridgeCompany?->trade_name,
            ],
        ]);
    }

    public function efakturaStatus(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'evolu_document_id' => ['required', 'string', 'max:64'],
            'bridge_company_id' => ['sometimes', 'nullable', 'uuid'],
        ]);

        $row = $this->efakturaService->latestForDocument($user, $validated['evolu_document_id'], $validated['bridge_company_id'] ?? null);

        return response()->json([
            'data' => $row ? [$row->toApiRow()] : [],
        ]);
    }

    /** Latest submission per Evolu document id for the invoice-list badge. */
    public function efakturaStatusBulk(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'evolu_document_ids' => ['required', 'array', 'max:100'],
            'evolu_document_ids.*' => ['string', 'max:64'],
        ]);

        $rows = $this->efakturaService->latestForDocuments($user, $validated['evolu_document_ids']);

        return response()->json([
            'data' => array_map(fn ($row) => $row->toApiRow(), $rows),
        ]);
    }

    /**
     * One-shot SAPI-SK credential check for local-first companies - the
     * credentials live only in the client's Evolu database, so all three
     * fields must arrive in the body. Success is not persisted here; the
     * client stamps efaktura_connection_tested_at into its local settings.
     */
    public function efakturaTestConnection(
        TestEfakturaConnectionRequest $request,
        EfakturaConnectionTester $tester,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        if (! config('efaktura.enabled')) {
            throw ValidationException::withMessages([
                'efaktura' => ['E-faktura integration is disabled globally.'],
            ]);
        }

        $validated = $request->validated();
        $result = $tester->test(
            $validated['efaktura_sapi_base_url'] ?? null,
            $validated['efaktura_sapi_client_id'] ?? null,
            $validated['efaktura_sapi_client_secret'] ?? null,
        );

        return response()->json(['data' => array_merge($result, [
            'tested_at' => $result['ok'] ? Carbon::now()->toIso8601String() : null,
        ])]);
    }

    public function efakturaSend(EphemeralBusinessDocumentEfakturaRequest $request, Company $company): JsonResponse
    {
        if ($request->validated('bridge_company_id') !== null && $request->validated('bridge_company_id') !== $company->id) {
            throw ValidationException::withMessages(['bridge_company_id' => ['The connected company does not match the requested company.']]);
        }
        $this->efakturaService->assertCompanyConfigured($company);
        $snapshotCompany = $this->factory->snapshotCompany($company, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithEfakturaSend($request, $snapshotCompany, $company, $company);
    }

    public function efakturaSendWithoutCompany(EphemeralBusinessDocumentEfakturaRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $snapshotCompany = $this->factory->resolveCompany(
            $user,
            (array) ($request->validated()['company'] ?? []),
        );

        $bridgeCompany = $this->efakturaService->assertBridgeCompany($user, $snapshotCompany, $request->validated('bridge_company_id'));

        return $this->respondWithEfakturaSend($request, $snapshotCompany, $bridgeCompany);
    }

    public function efakturaRefresh(Request $request, Company $company): JsonResponse
    {
        if (! config('efaktura.enabled') || ! CompanyEfakturaSettings::fromCompany($company)->enterpriseConfigured()) {
            $this->efakturaService->assertCompanyConfigured($company);
        }

        return $this->respondWithEfakturaRefresh($request, $company->id);
    }

    public function efakturaRefreshWithoutCompany(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $validated = $request->validate([
            'evolu_document_id' => ['required', 'string', 'max:64'],
            'bridge_company_id' => ['sometimes', 'nullable', 'uuid'],
        ]);
        $row = $this->efakturaService->latestForDocument($user, $validated['evolu_document_id'], $validated['bridge_company_id'] ?? null);
        $bridge = $row?->bridgeCompany()->first();
        if (! config('efaktura.enabled') || ! $bridge instanceof Company || $bridge->user_id !== $user->id
            || ! CompanyEfakturaSettings::fromCompany($bridge)->enterpriseConfigured()) {
            $this->efakturaService->assertBridgeCompany($user);
        }

        return $this->respondWithEfakturaRefresh($request);
    }

    public function bulkPdfZipWithoutCompany(EphemeralBusinessDocumentBulkPdfRenderRequest $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $snapshotCompany = $this->factory->resolveCompany($user, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithBulkPdfZip($request, $snapshotCompany);
    }

    public function bulkPdfZip(EphemeralBusinessDocumentBulkPdfRenderRequest $request, Company $company): Response
    {
        $snapshotCompany = $this->factory->snapshotCompany($company, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithBulkPdfZip($request, $snapshotCompany, $company);
    }

    public function bulkPdfMergeWithoutCompany(EphemeralBusinessDocumentBulkPdfRenderRequest $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $snapshotCompany = $this->factory->resolveCompany($user, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithBulkPdfMerge($request, $snapshotCompany);
    }

    public function bulkPdfMerge(EphemeralBusinessDocumentBulkPdfRenderRequest $request, Company $company): Response
    {
        $snapshotCompany = $this->factory->snapshotCompany($company, (array) ($request->validated()['company'] ?? []));

        return $this->respondWithBulkPdfMerge($request, $snapshotCompany, $company);
    }

    public function btcpayStatus(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'evolu_document_id' => ['required', 'string', 'max:64'],
            'btcpay_invoice_id' => ['required', 'string', 'max:128'],
        ]);

        $checkout = $this->ephemeralBtcpayCheckoutService->findForUser(
            $user,
            $validated['evolu_document_id'],
            $validated['btcpay_invoice_id'],
        );

        if (! $checkout) {
            return response()->json(['message' => 'Checkout not found.'], 404);
        }

        return response()->json([
            'data' => $this->ephemeralBtcpayCheckoutService->statusPayload($checkout),
        ]);
    }

    protected function respondWithPdf(
        EphemeralBusinessDocumentPdfRenderRequest $request,
        Company $snapshotCompany,
        ?Company $auditCompany = null,
    ): Response {
        $document = $this->documentForPdf($snapshotCompany, $request->validated(), 'lines');
        $filename = $this->pdfFilenameBuilder->build($document);
        [$auditType, $auditId] = $this->auditTarget($request->user(), $auditCompany, $snapshotCompany);

        AuditLog::log('business_document.ephemeral_pdf_downloaded', $auditType, $auditId, [
            'document_type' => $document->type?->value,
            'line_count' => $document->lines->count(),
            'company_less' => $auditCompany === null,
        ], $request->user()?->id);

        return response($this->pdfService->renderBinary($document), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    protected function respondWithEmailPreview(
        EphemeralBusinessDocumentPdfRequest $request,
        Company $snapshotCompany,
        ?Company $auditCompany = null,
    ): JsonResponse {
        $document = $this->documentForPdf($snapshotCompany, $request->validated(), 'lines');

        return response()->json([
            'data' => $this->emailService->previewEphemeral($snapshotCompany, $document, $request->user()),
        ]);
    }

    protected function respondWithSendEmail(
        EphemeralBusinessDocumentEmailRequest $request,
        Company $snapshotCompany,
        ?Company $auditCompany = null,
    ): JsonResponse {
        $document = $this->documentForPdf($snapshotCompany, $request->validated(), 'lines');

        try {
            $result = $this->emailService->sendEphemeral(
                $snapshotCompany,
                $document,
                $request->user(),
                $request->input('to', []),
                $request->input('cc', []),
                $request->input('bcc', []),
                $request->input('subject'),
                $request->input('body'),
            );
        } catch (TransportExceptionInterface $e) {
            Log::warning('Ephemeral business document email failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Email could not be sent.'], 422);
        }

        return response()->json([
            'message' => 'Email sent.',
            'data' => $result,
        ]);
    }

    protected function respondWithEmailSettingsSmtpTest(
        EphemeralCompanyEmailSmtpTestRequest $request,
        Company $snapshotCompany,
    ): JsonResponse {
        try {
            $this->emailSettingsService->sendSmtpTest($snapshotCompany, $request->validated('to'));
        } catch (TransportExceptionInterface $e) {
            Log::warning('Ephemeral company SMTP test failed', [
                'user_id' => $request->user()?->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'SMTP connection failed: '.$e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Test email sent.']);
    }

    protected function respondWithIsdoc(
        EphemeralBusinessDocumentPdfRequest $request,
        Company $snapshotCompany,
        ?Company $auditCompany = null,
    ): Response {
        $document = $this->documentForPdf($snapshotCompany, $request->validated(), 'lines');
        $this->assertStructuredExportAllowed($document);

        $filename = ($document->number ?: 'document').'.isdoc';
        [$auditType, $auditId] = $this->auditTarget($request->user(), $auditCompany, $snapshotCompany);

        AuditLog::log('business_document.ephemeral_isdoc_downloaded', $auditType, $auditId, [
            'document_type' => $document->type?->value,
            'line_count' => $document->lines->count(),
            'company_less' => $auditCompany === null,
        ], $request->user()?->id);

        return response($this->isdocService->xml($document, auditDownload: false), 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    protected function respondWithUbl(
        EphemeralBusinessDocumentPdfRequest $request,
        Company $snapshotCompany,
        ?Company $auditCompany = null,
    ): Response {
        $document = $this->documentForPdf($snapshotCompany, $request->validated(), 'lines');
        $this->assertStructuredExportAllowed($document);

        $filename = ($document->number ?: 'document').'.xml';
        [$auditType, $auditId] = $this->auditTarget($request->user(), $auditCompany, $snapshotCompany);

        AuditLog::log('business_document.ephemeral_ubl_downloaded', $auditType, $auditId, [
            'document_type' => $document->type?->value,
            'line_count' => $document->lines->count(),
            'company_less' => $auditCompany === null,
        ], $request->user()?->id);

        return response($this->ublService->xml($document, auditDownload: false), 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Existing checkout of a document, shared by the read-only lookup and
     * the create flow's dedupe:
     *  - an already PAID checkout (row, or a pending row whose BTCPay
     *    invoice settled meanwhile) returns a paid payload - it must never
     *    be replaced by a fresh invoice (PR #144: creating one for an
     *    already-paid document duplicated invoices in BTCPay),
     *  - a still-payable checkout with matching amount and currency is
     *    reused,
     *  - an UNKNOWN BTCPay state fails safe: with $failClosed the caller
     *    must not mint a replacement blindly (the existing invoice could be
     *    paid) - a 422 asks the user to retry; without it (read-only view)
     *    null simply shows no link,
     *  - anything else returns null (caller may create a fresh one).
     *
     * @return array{checkout_link: string|null, btcpay_invoice_id: string, status?: string, paid_at?: string|null}|null
     */
    protected function findReusableCheckout(
        User $user,
        Store $store,
        BusinessDocument $document,
        mixed $evoluDocumentId,
        bool $failClosed = false,
    ): ?array {
        if (! is_string($evoluDocumentId) || $evoluDocumentId === '') {
            return null;
        }

        $intent = BusinessDocumentPaymentIntent::where('user_id', $user->id)
            ->where('evolu_document_id', $evoluDocumentId)->first();
        if ($intent) {
            $service = app(BusinessDocumentPaymentIntentService::class);
            $verified = $service->status($intent);
            if ($verified->state === 'paid' && $verified->payment_method === 'btcpay') {
                return ['checkout_link' => null, 'btcpay_invoice_id' => $verified->settled_invoice_id ?? $verified->btcpay_invoice_id,
                    'status' => 'paid', 'payment_method' => 'btcpay', 'paid_at' => $verified->paid_at?->toIso8601String()];
            }
            if ($verified->state !== 'active' || ! $verified->btcpay_invoice_id) {
                return null;
            }
            // Only actual mappings without intents use the historical "paid" shortcut below.
            $pending = $this->ephemeralBtcpayCheckoutService->findForUser($user, $evoluDocumentId, $verified->btcpay_invoice_id);
            if (! $pending) {
                return null;
            }
            $state = $this->btcPayService->ephemeralCheckoutState($store, $pending->btcpay_invoice_id);

            return $state['state'] === 'payable'
                && abs((float) $pending->amount - max(0, (float) $document->total - (float) $document->amount_paid)) < 0.005
                && strcasecmp((string) $pending->currency, (string) $document->currency) === 0
                ? ['checkout_link' => $state['checkout_link'], 'btcpay_invoice_id' => $pending->btcpay_invoice_id] : null;
        }

        $paid = $this->ephemeralBtcpayCheckoutService->findLatestPaid($user, $store, $evoluDocumentId);
        if ($paid) {
            return $this->paidEphemeralCheckoutPayload($paid);
        }

        $pending = $this->ephemeralBtcpayCheckoutService->findLatestPending($user, $store, $evoluDocumentId);
        if (! $pending) {
            return null;
        }

        $state = $this->btcPayService->ephemeralCheckoutState($store, $pending->btcpay_invoice_id);
        if ($state['state'] === 'unknown') {
            if ($failClosed) {
                throw ValidationException::withMessages([
                    'btcpay' => ['BTCPay did not confirm the state of the existing checkout. Try again in a moment.'],
                ]);
            }

            return null;
        }

        if ($state['state'] === 'paid') {
            return $this->paidEphemeralCheckoutPayload(
                $this->ephemeralBtcpayCheckoutService->markPaid($pending),
            );
        }

        if (
            $state['state'] === 'payable'
            && abs((float) $pending->amount - (float) $document->total) < 0.005
            && strcasecmp((string) $pending->currency, (string) $document->currency) === 0
        ) {
            return [
                'checkout_link' => $state['checkout_link'],
                'btcpay_invoice_id' => $state['btcpay_invoice_id'],
            ];
        }

        return null;
    }

    /**
     * @return array{checkout_link: null, btcpay_invoice_id: string, status: string, paid_at: string|null}
     */
    protected function paidEphemeralCheckoutPayload(EphemeralBtcpayCheckout $checkout): array
    {
        return [
            'checkout_link' => null,
            'btcpay_invoice_id' => $checkout->btcpay_invoice_id,
            'status' => EphemeralBtcpayCheckout::STATUS_PAID,
            'paid_at' => $checkout->paid_at?->toIso8601String(),
        ];
    }

    protected function respondWithBtcpayCheckout(
        EphemeralBusinessDocumentBtcpayRequest $request,
        Company $snapshotCompany,
        ?Company $auditCompany = null,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        // store_id is in the request body, not the route; EnsureStoreOwnership cannot be applied here.
        $store = Store::query()
            ->where('id', $request->validated('store_id'))
            ->where('user_id', $user->id)
            ->with('user')
            ->firstOrFail();

        if ($request->validated('document.type') !== BusinessDocumentType::Invoice->value) {
            throw ValidationException::withMessages(['document.type' => ['Bitcoin checkout is supported only for invoices.']]);
        }

        $document = $this->documentForPdf($snapshotCompany, $request->validated(), 'lines');
        if ($document->lines->contains(fn ($line): bool => ((float) $line->getAttribute('unit_price') < 0 || (float) $line->getAttribute('quantity') < 0))
            && ((float) $document->amount_paid > 0 || ! $document->hasStatus(BusinessDocumentStatus::Issued))) {
            throw ValidationException::withMessages(['lines' => ['A deduction invoice checkout requires an unpaid issued invoice.']]);
        }
        $document->payment_btc_enabled = (bool) ($request->input('document.payment_btc_enabled', true));
        $document->store_id = $store->id;

        if ($document->status === BusinessDocumentStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => ['Issue the document before creating a Bitcoin checkout.'],
            ]);
        }

        $evoluDocumentId = $request->input('evolu_document_id');

        $result = app(BusinessDocumentPaymentIntentService::class)->merchantCheckout(
            $document,
            $store,
            is_string($evoluDocumentId) ? $evoluDocumentId : null,
            $request->validated('reopen_version'),
        );
        if (! $result['checkout_link'] && ($result['status'] ?? '') !== 'paid') {
            throw ValidationException::withMessages(['btcpay' => ['This payment is unavailable. Contact the issuer.']]);
        }

        [$auditType, $auditId] = $this->auditTarget($user, $auditCompany, $snapshotCompany);

        AuditLog::log('business_document.ephemeral_btcpay_checkout', $auditType, $auditId, [
            'document_type' => $document->type?->value,
            'store_id' => $store->id,
            'btcpay_invoice_id' => $result['btcpay_invoice_id'],
            'company_less' => $auditCompany === null,
        ], $user->id);

        return response()->json(['data' => $result]);
    }

    protected function respondWithBulkPdfZip(
        EphemeralBusinessDocumentBulkPdfRenderRequest $request,
        Company $snapshotCompany,
        ?Company $auditCompany = null,
    ): Response {
        $documents = $this->documentsForBulkPdf($snapshotCompany, $request->validated());
        $issued = $documents->filter(fn (BusinessDocument $document) => $document->status !== BusinessDocumentStatus::Draft);

        if ($issued->isEmpty()) {
            throw ValidationException::withMessages([
                'documents' => ['No issued invoices selected for PDF export.'],
            ]);
        }

        $binary = $this->pdfService->renderZipBinary($issued);

        [$auditType, $auditId] = $this->auditTarget($request->user(), $auditCompany, $snapshotCompany);

        AuditLog::log('business_document.ephemeral_bulk_pdf_zip', $auditType, $auditId, [
            'count' => $issued->count(),
            'company_less' => $auditCompany === null,
        ], $request->user()?->id);

        return response($binary, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="invoices.zip"',
        ]);
    }

    protected function respondWithBulkPdfMerge(
        EphemeralBusinessDocumentBulkPdfRenderRequest $request,
        Company $snapshotCompany,
        ?Company $auditCompany = null,
    ): Response {
        $documents = $this->documentsForBulkPdf($snapshotCompany, $request->validated());
        $issued = $documents->filter(fn (BusinessDocument $document) => $document->status !== BusinessDocumentStatus::Draft);

        if ($issued->isEmpty()) {
            throw ValidationException::withMessages([
                'documents' => ['No issued invoices selected for PDF export.'],
            ]);
        }

        $pdf = $this->pdfService->renderMergedBinary($issued);

        [$auditType, $auditId] = $this->auditTarget($request->user(), $auditCompany, $snapshotCompany);

        AuditLog::log('business_document.ephemeral_bulk_pdf_merge', $auditType, $auditId, [
            'count' => $issued->count(),
            'company_less' => $auditCompany === null,
        ], $request->user()?->id);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoices-merged.pdf"',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return Collection<int, BusinessDocument>
     */
    private function documentsForBulkPdf(Company $company, array $payload): Collection
    {
        /** @var array<int, array<string, mixed>> $items */
        $items = array_values((array) $payload['documents']);

        return collect($items)->map(
            fn (array $snapshot, int $index): BusinessDocument => $this->documentForPdf(
                $company,
                Arr::only($snapshot, ['contact', 'document', 'lines', 'source_totals', 'store_id', 'evolu_document_id']),
                "documents.{$index}.lines",
            ),
        );
    }

    /** @param array<string, mixed> $payload */
    private function documentForPdf(Company $company, array $payload, string $linesPath): BusinessDocument
    {
        /** @var array<int, array<string, mixed>> $linePayloads */
        $linePayloads = (array) $payload['lines'];
        $lines = collect($linePayloads);
        if (! $lines->contains(fn (array $line): bool => ((float) $line['unit_price'] < 0 || (float) $line['quantity'] < 0))) {
            return $this->factory->document($company, $payload);
        }

        $snapshot = $payload['document'];
        // Keep structured DE hybrids and external US tax calculations outside
        // the signed-price contract. Visual invoice delivery uses verified totals.
        $jurisdiction = JurisdictionRules::normalizeValue($company->jurisdiction);
        if (! in_array($jurisdiction, [CompanyJurisdiction::EuSk->value, CompanyJurisdiction::EuCz->value, CompanyJurisdiction::Us->value], true)
            || ($jurisdiction === CompanyJurisdiction::Us->value
                && ! in_array(CompanyAppSettings::from($company->getAttribute('app_settings'))->get('us_sales_tax_provider', 'manual'), ['manual', 'none'], true))
            || ! in_array($snapshot['type'], [BusinessDocumentType::Invoice->value, BusinessDocumentType::CreditNote->value], true)
            || ($snapshot['type'] === BusinessDocumentType::CreditNote->value && $lines->contains(fn (array $line): bool => (float) $line['unit_price'] < 0))
            || ! in_array($snapshot['status'] ?? null, [BusinessDocumentStatus::Issued->value, BusinessDocumentStatus::Paid->value], true)
        ) {
            throw ValidationException::withMessages([
                $linesPath => ['Negative items require a supported issued or paid invoice or credit note; structured German invoices are not supported.'],
            ]);
        }

        $amountPaid = (float) ($snapshot['amount_paid'] ?? 0);
        if (! is_finite($amountPaid) || $amountPaid > self::MAX_PDF_AMOUNT
            || $lines->contains(function (array $line): bool {
                $quantity = (float) $line['quantity'];
                $price = (float) $line['unit_price'];

                return ! is_finite($quantity) || ! is_finite($price)
                    || $quantity === 0.0 || abs($quantity) > self::MAX_PDF_QUANTITY
                    || ($quantity < 0 && $price <= 0) || abs($price) > self::MAX_PDF_AMOUNT
                    || abs($quantity * $price) > self::MAX_PDF_AMOUNT;
            })
        ) {
            throw ValidationException::withMessages([$linesPath => ['Invoice amounts exceed the supported range.']]);
        }

        $document = $this->factory->document($company, $payload);
        $canonical = $this->canonicalBuilder->fromDocument($document);
        /** @var Collection<int, BusinessDocumentLine> $lineModels */
        $lineModels = $document->lines;
        $sourceTotals = (array) ($payload['source_totals'] ?? []);
        $sourceLineTotals = (array) ($sourceTotals['line_totals'] ?? []);

        // The renderer recalculates VAT from the decimal-cast line models.
        // Require agreement with the calculated amounts and the archived totals.
        if ($canonical->subtotal !== (string) $document->subtotal || $canonical->taxTotal !== (string) $document->tax_total
            || $canonical->total !== (string) $document->total
            || $canonical->subtotal !== ($sourceTotals['subtotal'] ?? null)
            || $canonical->taxTotal !== ($sourceTotals['tax_total'] ?? null)
            || $canonical->total !== ($sourceTotals['total'] ?? null)
            || count($canonical->lines) !== count($sourceLineTotals)
            || (float) $canonical->subtotal <= 0
            || (float) $canonical->taxTotal < 0 || (float) $canonical->total <= 0
            || (float) $canonical->total > self::MAX_PDF_AMOUNT || $amountPaid > (float) $canonical->total
            || collect($canonical->taxBreakdown)->contains(
                fn ($row): bool => (float) $row->taxableAmount < 0 || (float) $row->taxAmount < 0,
            )
            || collect($canonical->lines)->contains(
                fn ($line): bool => abs((float) $line->grossAmount) > self::MAX_PDF_AMOUNT
                    || $line->grossAmount !== (string) $lineModels[$line->sortOrder]->line_total
                    || $line->grossAmount !== ($sourceLineTotals[$line->sortOrder] ?? null),
            )
        ) {
            throw ValidationException::withMessages([$linesPath => ['Invoice amounts with negative items could not be verified for PDF.']]);
        }

        return $document;
    }

    protected function respondWithEfakturaSend(
        EphemeralBusinessDocumentEfakturaRequest $request,
        Company $snapshotCompany,
        Company $bridgeCompany,
        ?Company $auditCompany = null,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $evoluDocumentId = (string) $request->validated('evolu_document_id');

        // A document of a Bitcoin number series stays out of e-faktura. The
        // client does not offer the send for it and marks the document; the
        // number reservation is the server's own record of the series and
        // also stops a stale tab or an older client build that sends no mark.
        if ($request->boolean('document.efaktura_excluded')
            || $this->sequenceService->isIssuedInBitcoinClientSeries(
                $evoluDocumentId,
                $user->id,
                $auditCompany,
                (string) $request->validated('document.type'),
            )) {
            throw ValidationException::withMessages([
                'document' => ['This document belongs to a Bitcoin number series and is not sent to e-faktura.'],
            ]);
        }

        $document = $this->documentForPdf($snapshotCompany, $request->validated(), 'lines');

        $this->efakturaService->assertEphemeralDocumentEligible($document, $bridgeCompany);

        $result = $this->efakturaService->submit($user, $bridgeCompany, $document, $evoluDocumentId);
        $row = $this->efakturaService->latestForDocument($user, $evoluDocumentId);

        return response()->json([
            'data' => array_merge($row?->toApiRow() ?? [], [
                'status' => $result->status->value,
                'external_id' => $result->externalId,
                'message' => $result->message,
                'response_payload' => $result->responsePayload,
            ]),
        ]);
    }

    protected function respondWithEfakturaRefresh(Request $request, ?string $companyId = null): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'evolu_document_id' => ['required', 'string', 'max:64'],
            'bridge_company_id' => ['sometimes', 'nullable', 'uuid'],
        ]);

        if ($companyId !== null && isset($validated['bridge_company_id']) && $companyId !== $validated['bridge_company_id']) {
            throw ValidationException::withMessages(['bridge_company_id' => ['The connected company does not match the requested company.']]);
        }
        $row = $this->efakturaService->refresh($user, $validated['evolu_document_id'], $companyId ?? $validated['bridge_company_id'] ?? null);

        return response()->json([
            'data' => $row ? [$row->toApiRow()] : [],
        ]);
    }

    protected function assertStructuredExportAllowed(BusinessDocument $document): void
    {
        if ($document->status === BusinessDocumentStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => ['Issue the document before downloading structured export.'],
            ]);
        }

        if (! $this->isdocService->supports($document)) {
            throw ValidationException::withMessages([
                'document' => ['Structured export is not available for this document.'],
            ]);
        }
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    protected function auditTarget(?User $user, ?Company $auditCompany, Company $snapshotCompany): array
    {
        $companyId = $auditCompany?->id ?? $snapshotCompany->id;
        if (is_string($companyId) && Str::isUuid($companyId)) {
            return ['company', $companyId];
        }

        return [null, null];
    }
}
