import type { SupportedLocale } from "@/i18n";
import type { EmailTemplate } from "@/composables/useCompanyEmailSettings";
import api, { invoicingApi } from "@/services/api";
import { matchCompanyByIdentity, normalizeCompanyIdentityKey } from "@/evolu/duplicateCompanies";
import { clearCompanyUnbridged } from "@/evolu/bridgeCompanyCache";
import { allDocumentSnapshotsQuery } from "./client";
import {
    buildIssuedSnapshotContentV1,
    insertIssuedDocumentSnapshot,
    latestSnapshotRowForDocument,
    parseIssuedSnapshotRow,
    type EvoluDocumentSnapshotRow,
    type IssuedDocumentSnapshotV1,
} from "./documentSnapshotCrud";
import { normalizeIsoCountryCode } from "@/utils/isoCountryCode";
import { isAbortError } from "@/utils/abortError";
import type { DocumentSavePayload } from "./documentCrud";
import type { CompanyId, DocumentId } from "./schema";
import { resolveLocalEmailSettingsForBridge } from "./companySettingsCrud";
import type { useLocalInvoiceDocumentSupport } from "@/composables/useLocalInvoiceDocument";
import type {
    AccountantExportExpensePayload,
    AccountantExportFormat,
    AccountantExportOptions,
    ExportDateRange,
} from "./accountantExportSelect";
import type { AxiosResponse } from "axios";
import { toAppRows } from "./queryLoad";
import { isSignedInvoiceLine, signedInvoiceError } from "./signedInvoiceLines";

export type EphemeralSnapshotPayload = {
    company: Record<string, unknown>;
    contact: Record<string, unknown> | null;
    document: Record<string, unknown>;
    lines: DocumentSavePayload["lines"];
    store_id?: string;
    evolu_document_id?: string;
    btcpay_checkout_link?: string;
    source_totals?: {
        subtotal: string;
        tax_total: string;
        total: string;
        line_totals: string[];
    };
};

export type EphemeralSnapshotOptions = {
    storeId?: string | null;
    evoluDocumentId?: string | null;
    btcpayCheckoutLink?: string | null;
};

const EPHEMERAL_PDF_PATH = "/invoicing/ephemeral/pdf";
const EPHEMERAL_EMAIL_PREVIEW_PATH = "/invoicing/ephemeral/email-preview";
const EPHEMERAL_SEND_EMAIL_PATH = "/invoicing/ephemeral/send-email";
const EPHEMERAL_EMAIL_SETTINGS_TEST_SMTP_PATH = "/invoicing/ephemeral/email-settings/test-smtp";
const EPHEMERAL_ISDOC_PATH = "/invoicing/ephemeral/isdoc";
const EPHEMERAL_UBL_PATH = "/invoicing/ephemeral/ubl";
const EPHEMERAL_BTCPAY_CHECKOUT_PATH = "/invoicing/ephemeral/btcpay-checkout";
const EPHEMERAL_EFAKTURA_BRIDGE_PATH = "/invoicing/ephemeral/efaktura/bridge";
const EPHEMERAL_EFAKTURA_STATUS_PATH = "/invoicing/ephemeral/efaktura/status";
const EPHEMERAL_EFAKTURA_SEND_PATH = "/invoicing/ephemeral/efaktura/send";
const EPHEMERAL_EFAKTURA_REFRESH_PATH = "/invoicing/ephemeral/efaktura/refresh";
const EPHEMERAL_BULK_PDF_ZIP_PATH = "/invoicing/ephemeral/bulk/pdf-zip";
const EPHEMERAL_BULK_PDF_MERGE_PATH = "/invoicing/ephemeral/bulk/pdf-merge";
const EPHEMERAL_ACCOUNTANT_EXPORT_PATH = "/invoicing/ephemeral/accountant-export";

function companyScopedEphemeralPdfPath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/documents/ephemeral/pdf`;
}

function companyScopedEphemeralEmailPreviewPath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/documents/ephemeral/email-preview`;
}

function companyScopedEphemeralSendEmailPath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/documents/ephemeral/send-email`;
}

function companyScopedEphemeralEmailSettingsTestSmtpPath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/email-settings/ephemeral/test-smtp`;
}

function companyScopedEphemeralIsdocPath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/documents/ephemeral/isdoc`;
}

function companyScopedEphemeralUblPath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/documents/ephemeral/ubl`;
}

function companyScopedEphemeralBtcpayCheckoutPath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/documents/ephemeral/btcpay-checkout`;
}

function companyScopedEphemeralEfakturaSendPath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/documents/ephemeral/efaktura/send`;
}

function companyScopedEphemeralEfakturaRefreshPath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/documents/ephemeral/efaktura/refresh`;
}

function companyScopedEphemeralBulkPdfZipPath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/documents/ephemeral/bulk/pdf-zip`;
}

function companyScopedEphemeralBulkPdfMergePath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/documents/ephemeral/bulk/pdf-merge`;
}

function companyScopedEphemeralAccountantExportPath(bridgeCompanyId: string): string {
    return `/invoicing/companies/${bridgeCompanyId}/documents/ephemeral/accountant-export`;
}

function shouldFallbackEphemeralRoute(error: unknown): boolean {
    const status = (error as { response?: { status?: number } })?.response?.status;
    return status === 404 || status === 405;
}

export async function parseAxiosBlobError(error: unknown): Promise<string | null> {
    const response = (error as { response?: { data?: unknown } })?.response;
    if (!response?.data) return null;

    if (response.data instanceof Blob) {
        try {
            const text = await response.data.text();
            const parsed = JSON.parse(text) as {
                message?: string;
                errors?: Record<string, string[]>;
            };
            const firstFieldError = parsed.errors
                ? Object.values(parsed.errors).flat().find(Boolean)
                : undefined;
            return parsed.message || firstFieldError || null;
        } catch {
            return null;
        }
    }

    const data = response.data as { message?: string; errors?: Record<string, string[]> } | undefined;
    if (!data) return null;
    const firstFieldError = data.errors
        ? Object.values(data.errors).flat().find(Boolean)
        : undefined;
    return data.message || firstFieldError || null;
}

/** Enterprise credentials are for settings synchronization only, never document transport. */
function withoutEpostmanCredentials(value: unknown): unknown {
    if (Array.isArray(value)) return value.map(withoutEpostmanCredentials);
    if (!value || typeof value !== "object") return value;
    return Object.fromEntries(Object.entries(value)
        .filter(([key]) => !key.startsWith("efaktura_epostman_"))
        .map(([key, nested]) => [key, withoutEpostmanCredentials(nested)]));
}

async function postWithCompanyScopedFallback<T>(
    companyLessPath: string,
    companyScopedPath: string | null,
    body: unknown,
    config?: { responseType?: "blob"; signal?: AbortSignal },
): Promise<AxiosResponse<T>> {
    body = withoutEpostmanCredentials(body);
    try {
        return await api.post<T>(companyLessPath, body, config);
    } catch (error: unknown) {
        // A user-initiated abort must not fall back to the second route.
        if (isAbortError(error)) {
            throw error;
        }
        if (companyScopedPath && shouldFallbackEphemeralRoute(error)) {
            try {
                return await api.post<T>(companyScopedPath, body, config);
            } catch (scopedError: unknown) {
                const message = await parseAxiosBlobError(scopedError);
                if (message) {
                    throw new Error(message);
                }
                throw scopedError;
            }
        }
        const message = await parseAxiosBlobError(error);
        if (message) {
            throw new Error(message);
        }
        throw error;
    }
}

/** Resolve a server-owned company id for legacy company-scoped ephemeral bridge routes. */
export async function resolveEphemeralBridgeCompanyId(match?: {
    legal_name?: string | null;
    registration_number?: string | null;
}): Promise<string | null> {
    try {
        const rows = await invoicingApi.companies.list<{
            id: string;
            legal_name: string;
            registration_number?: string | null;
        }>();

        if (match?.legal_name) {
            const found = matchCompanyByIdentity(rows, {
                legal_name: match.legal_name,
                registration_number: match.registration_number ?? null,
            });
            if (found) {
                return found.id;
            }
        }

        return rows[0]?.id ?? null;
    } catch {
        return null;
    }
}

export type StoreLinkSyncResult = "synced" | "no_bridge_company" | "failed";

/**
 * Mirror the Evolu company's linkedStoreId to the server bridge company
 * (stores.company_id). Server-side features - number-series preview/reserve,
 * WooCommerce invoicing - resolve the link through $store->company, so a
 * local-only link leaves them answering 422 store_not_linked.
 *
 * Matches the bridge company by identity ONLY (legal name + registration
 * number, with a name-only fallback when one side is missing the registration
 * number and the name is unambiguous - see matchCompanyByIdentity). No
 * first-row fallback here: linking a store to the wrong server company would
 * cross-wire document sequences.
 */
export async function syncLinkedStoreToServerBridge(
    match: { legal_name?: string | null; registration_number?: string | null },
    storeId: string | null,
): Promise<StoreLinkSyncResult> {
    if (!match.legal_name) {
        return "no_bridge_company";
    }
    try {
        const rows = await invoicingApi.companies.list<{
            id: string;
            legal_name: string;
            registration_number?: string | null;
        }>();
        const found = matchCompanyByIdentity(rows, {
            legal_name: match.legal_name,
            registration_number: match.registration_number ?? null,
        });
        if (!found) {
            return "no_bridge_company";
        }
        await invoicingApi.companies.updateStores(found.id, storeId ? [storeId] : []);
        // The bridge company exists after all: re-enable server number-series
        // calls that a previous no_bridge_company answer suppressed.
        clearCompanyUnbridged(
            normalizeCompanyIdentityKey(match.legal_name, match.registration_number ?? null),
        );
        return "synced";
    } catch (error) {
        if (import.meta.env.DEV) {
            console.warn(
                "[invoicing] store link sync to server bridge failed:",
                error instanceof Error ? error.message : error,
            );
        }
        return "failed";
    }
}

export function emailSettingsForEphemeralSnapshot(
    company: Record<string, unknown> | null,
): Record<string, unknown> | undefined {
    const raw = company?.email_settings;
    if (!raw || typeof raw !== "object" || Array.isArray(raw)) {
        return undefined;
    }

    const settings = raw as Record<string, unknown>;
    const out: Record<string, unknown> = {};

    if (typeof settings.delivery_method === "string") {
        out.delivery_method = settings.delivery_method;
    }
    if (settings.templates && typeof settings.templates === "object") {
        out.templates = settings.templates;
    }
    if (settings.smtp && typeof settings.smtp === "object") {
        const smtp = settings.smtp as Record<string, unknown>;
        out.smtp = {
            username: smtp.username,
            host: smtp.host,
            port: smtp.port,
            from_name: smtp.from_name,
            encryption: smtp.encryption,
            use_smtp_email_as_from: smtp.use_smtp_email_as_from,
            ...(typeof smtp.password === "string" && smtp.password ? { password: smtp.password } : {}),
        };
    }

    return Object.keys(out).length > 0 ? out : undefined;
}

export function resolveEphemeralAmountPaid(value: unknown): number | undefined {
    if (value == null || value === "") {
        return undefined;
    }
    const amount = typeof value === "number" ? value : parseFloat(String(value));
    if (!Number.isFinite(amount)) {
        return undefined;
    }
    return amount;
}

export function buildEphemeralSnapshot(
    company: Record<string, unknown> | null,
    contact: Record<string, unknown> | null,
    document: Record<string, unknown>,
    lines: DocumentSavePayload["lines"],
    options: EphemeralSnapshotOptions = {},
): EphemeralSnapshotPayload {
    // Validate signed source links before the privacy projection
    // deliberately strips stock routing fields from the outgoing snapshot.
    if (lines.some(line => isSignedInvoiceLine(line.quantity, line.unit_price))) {
        const error = signedInvoiceError(String(document.type ?? "invoice"), lines.map(line => ({
            quantity: line.quantity, unitPrice: line.unit_price, discount: line.line_discount_percent || 0,
            taxRate: line.tax_rate || 0, stockItemId: line.company_stock_item_id, warehouseId: line.company_warehouse_id,
        })), company, undefined, Number(document.discount_percent ?? 0));
        if (error) throw new Error(error);
    }
    const rawAppSettings = (company?.app_settings ?? {}) as Record<string, unknown>;
    const appSettings: Record<string, unknown> = {
        show_pay_by_square: rawAppSettings.show_pay_by_square ?? true,
        ...(lines.some(line => isSignedInvoiceLine(line.quantity, line.unit_price)) ? {
            rounding_method: rawAppSettings.rounding_method ?? "per_line",
            us_sales_tax_provider: rawAppSettings.us_sales_tax_provider ?? "manual",
        } : {}),
        efaktura_enabled: rawAppSettings.efaktura_enabled,
        efaktura_auto_send: rawAppSettings.efaktura_auto_send,
        efaktura_sapi_base_url: rawAppSettings.efaktura_sapi_base_url,
        efaktura_peppol_participant_id: rawAppSettings.efaktura_peppol_participant_id,
        efaktura_sapi_client_id: rawAppSettings.efaktura_sapi_client_id,
    };
    const secret = rawAppSettings.efaktura_sapi_client_secret;
    if (typeof secret === "string" && secret !== "") {
        appSettings.efaktura_sapi_client_secret = secret;
    }

    const amountPaid = resolveEphemeralAmountPaid(document.amount_paid);
    const emailSettings = emailSettingsForEphemeralSnapshot(company);
    const { subtotal, tax_total, total } = document;
    let sourceTotals: EphemeralSnapshotPayload["source_totals"];
    if (lines.some(line => isSignedInvoiceLine(line.quantity, line.unit_price))
        && typeof subtotal === "string" && typeof tax_total === "string" && typeof total === "string"
        && Array.isArray(document.lines)
    ) {
        const lineTotals: unknown[] = document.lines.map(line => line?.line_total);
        if (lineTotals.length === lines.length && lineTotals.every(value => typeof value === "string")) {
            sourceTotals = { subtotal, tax_total, total, line_totals: lineTotals };
        }
    }

    return {
        company: {
            legal_name: company?.legal_name,
            trade_name: company?.trade_name,
            registration_number: company?.registration_number,
            tax_id: company?.tax_id,
            vat_number: company?.vat_number,
            street: company?.street,
            city: company?.city,
            postal_code: company?.postal_code,
            country: normalizeIsoCountryCode(company?.country as string | null | undefined),
            state_region: company?.state_region,
            iban: company?.iban,
            bic: company?.bic,
            bank_name: company?.bank_name,
            bank_account: company?.bank_account,
            bank_code: company?.bank_code,
            default_currency: company?.default_currency,
            jurisdiction: company?.jurisdiction,
            vat_payer: company?.vat_payer,
            // vat_status was silently missing - the server PDF fell back to
            // vat_payer and mislabeled §7a companies as full payers.
            vat_status: company?.vat_status,
            vat_rate_default: company?.vat_rate_default,
            register_court: company?.register_court,
            register_number: company?.register_number,
            managing_directors: company?.managing_directors,
            supervisory_board_chair: company?.supervisory_board_chair,
            legal_footer_note: company?.legal_footer_note,
            issuer_name: company?.issuer_name,
            issuer_phone: company?.issuer_phone,
            issuer_email: company?.issuer_email,
            website: company?.website,
            app_settings: appSettings,
            ...(emailSettings ? { email_settings: emailSettings } : {}),
            ...(company?.logo_url ? { logo_url: company.logo_url } : {}),
            ...(company?.signature_stamp_url ? { signature_stamp_url: company.signature_stamp_url } : {}),
        },
        contact: contact
            ? {
                  name: contact.name,
                  email: contact.email,
                  registration_number: contact.registration_number,
                  tax_id: contact.tax_id,
                  vat_id: contact.vat_id,
                  street: contact.street,
                  city: contact.city,
                  postal_code: contact.postal_code,
                  state_region: contact.state_region,
                  country: normalizeIsoCountryCode(contact.country as string | null | undefined),
              }
            : null,
        document: {
            type: document.type,
            status: document.status,
            title: document.title,
            number: document.number,
            variable_symbol: document.variable_symbol,
            constant_symbol: document.constant_symbol,
            specific_symbol: document.specific_symbol,
            issue_date: document.issue_date,
            delivery_date: document.delivery_date,
            due_date: document.due_date,
            currency: document.currency,
            note_above_lines: document.note_above_lines,
            note_footer: document.note_footer,
            internal_note: document.internal_note,
            pdf_locale: document.pdf_locale,
            pdf_bank_qr: document.pdf_bank_qr ?? null,
            pdf_show_signature: document.pdf_show_signature,
            pdf_show_payment_info: document.pdf_show_payment_info,
            payment_bank_enabled: document.payment_bank_enabled,
            payment_btc_enabled: document.payment_btc_enabled,
            discount_percent: document.discount_percent,
            ...(amountPaid !== undefined ? { amount_paid: amountPaid } : {}),
            // Bitcoin series: the server refuses an e-faktura send of this
            // document even when a stale tab still offers the button.
            ...(document.efaktura_excluded === true ? { efaktura_excluded: true } : {}),
        },
        lines: lines.map((line) => ({
            name: line.name,
            description: line.description,
            quantity: line.quantity,
            unit: line.unit,
            unit_price: line.unit_price,
            line_discount_percent: line.line_discount_percent,
            tax_rate: line.tax_rate,
        })),
        ...(sourceTotals ? { source_totals: sourceTotals } : {}),
        ...(options.storeId ? { store_id: options.storeId } : {}),
        ...(options.evoluDocumentId ? { evolu_document_id: options.evoluDocumentId } : {}),
        ...(options.btcpayCheckoutLink ? { btcpay_checkout_link: options.btcpayCheckoutLink } : {}),
    };
}

/** Copy only scalar fields consumed by the renderer. Local snapshots also serve mail and e-invoicing. */
function renderScalars(record: Record<string, unknown>, keys: readonly string[]): Record<string, unknown> {
    const result: Record<string, unknown> = {};
    for (const key of keys) {
        const value = record[key];
        if (value === undefined) continue;
        if (value !== null && !["string", "number", "boolean"].includes(typeof value)) {
            throw new Error(`Invalid invoice export field: ${key}`);
        }
        result[key] = value;
    }
    return result;
}

function renderCompanyFields(company: EphemeralSnapshotPayload["company"], includeLogo: boolean, includeSignature: boolean): Record<string, unknown> {
    const fields = renderScalars(company, [
        "legal_name", "trade_name", "registration_number", "tax_id", "vat_number", "street", "city",
        "postal_code", "country", "state_region", "iban", "bic", "bank_name", "bank_account", "bank_code",
        "default_currency", "jurisdiction", "vat_payer", "vat_status", "vat_rate_default", "register_court",
        "register_number", "managing_directors", "supervisory_board_chair", "legal_footer_note",
        "issuer_name", "issuer_phone", "issuer_email", "website",
        ...(includeLogo ? ["logo_url"] : []), ...(includeSignature ? ["signature_stamp_url"] : []),
    ]);
    if (company.app_settings && typeof company.app_settings === "object") {
        fields.app_settings = renderScalars(company.app_settings as Record<string, unknown>, [
            "show_pay_by_square", "rounding_method", "us_sales_tax_provider",
        ]);
    }
    return fields;
}

function renderDocumentFields(item: EphemeralBulkDocumentItem, includePohodaNote = false, includePdf = true) {
    const doc = renderScalars(item.document, [
        "type", "status", "title", "number", "variable_symbol", "constant_symbol", "specific_symbol",
        "issue_date", "delivery_date", "due_date", "currency", "note_above_lines", "note_footer",
        "pdf_locale", "pdf_bank_qr", "pdf_show_signature", "pdf_show_payment_info", "payment_bank_enabled",
        "payment_btc_enabled", "discount_percent", "amount_paid",
        ...(includePohodaNote ? ["internal_note"] : []),
    ]);
    const contact = item.contact && renderScalars(item.contact, [
        "name", "email", "registration_number", "tax_id", "vat_id", "street", "city", "postal_code",
        "state_region", "country",
    ]);
    const lines = item.lines.map(line => renderScalars(line, [
        "name", "description", "quantity", "unit", "unit_price", "line_discount_percent", "tax_rate",
    ]));
    const totals = item.source_totals;
    if (totals && (!Array.isArray(totals.line_totals) || !totals.line_totals.every(value => typeof value === "string"))) {
        throw new Error("Invalid invoice export line totals");
    }
    return {
        document: doc,
        contact,
        lines,
        ...(totals ? { source_totals: { ...renderScalars(totals, ["subtotal", "tax_total", "total"]), line_totals: totals.line_totals } } : {}),
        // The server derives its own payable link from the store and local document identifiers.
        ...(includePdf && doc.payment_btc_enabled && item.store_id
            ? renderScalars(item, ["store_id", "evolu_document_id"])
            : {}),
    };
}

function renderBulkFields(body: EphemeralBulkRequestBody, includePohodaNote = false, includePdf = true) {
    const showSignature = includePdf && body.documents.some(item => item.document.pdf_show_signature !== false);
    return {
        company: renderCompanyFields(body.company, includePdf && body.documents.length > 0, showSignature),
        documents: body.documents.map(item => renderDocumentFields(item, includePohodaNote, includePdf)),
    };
}

export async function downloadEphemeralPdf(
    snapshot: EphemeralSnapshotPayload,
    filename: string,
    bridgeCompanyId?: string | null,
): Promise<void> {
    await downloadEphemeralBlob(
        EPHEMERAL_PDF_PATH,
        bridgeCompanyId ? companyScopedEphemeralPdfPath(bridgeCompanyId) : null,
        { company: renderCompanyFields(snapshot.company, true, snapshot.document.pdf_show_signature !== false), ...renderDocumentFields(snapshot) },
        filename,
    );
}

async function downloadEphemeralBlob(
    companyLessPath: string,
    companyScopedPath: string | null,
    snapshot: object,
    filename: string,
): Promise<void> {
    const res = await postWithCompanyScopedFallback<Blob>(
        companyLessPath,
        companyScopedPath,
        snapshot,
        { responseType: "blob" },
    );
    const blob = res.data as Blob;
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = filename;
    a.click();
    URL.revokeObjectURL(url);
}

export async function downloadEphemeralIsdoc(
    snapshot: EphemeralSnapshotPayload,
    filename: string,
    bridgeCompanyId?: string | null,
): Promise<void> {
    await downloadEphemeralBlob(
        EPHEMERAL_ISDOC_PATH,
        bridgeCompanyId ? companyScopedEphemeralIsdocPath(bridgeCompanyId) : null,
        snapshot,
        filename,
    );
}

export async function downloadEphemeralUbl(
    snapshot: EphemeralSnapshotPayload,
    filename: string,
    bridgeCompanyId?: string | null,
): Promise<void> {
    await downloadEphemeralBlob(
        EPHEMERAL_UBL_PATH,
        bridgeCompanyId ? companyScopedEphemeralUblPath(bridgeCompanyId) : null,
        snapshot,
        filename,
    );
}

export type EphemeralBtcpayCheckoutResult = {
    checkout_link: string | null;
    btcpay_invoice_id: string | null;
    status?: string;
    paid_at?: string | null;
    payment_method?: "btcpay" | "external" | null;
};

export type EphemeralPaymentLink = {
    id: string;
    evolu_document_id: string;
    version: number;
    state: "active" | "creating" | "unknown" | "paid" | "revoked";
    store_id: string | null;
    number: string | null;
    amount: string;
    currency: string;
    btcpay_invoice_id: string | null;
    payment_method: "btcpay" | "external" | null;
    payment_link: string | null;
};

export async function fetchEphemeralPaymentLinks(signal?: AbortSignal): Promise<EphemeralPaymentLink[]> {
    const res = await api.get<{ data: EphemeralPaymentLink[] }>(
        "/invoicing/ephemeral/btcpay-payment-links", { signal, skipErrorFlash: true },
    );
    return res.data.data;
}

export async function updateEphemeralPaymentLinkState(
    id: string,
    expectedVersion: number,
    state: "paid" | "revoked",
    signal?: AbortSignal,
): Promise<EphemeralPaymentLink> {
    const res = await api.post<{ data: EphemeralPaymentLink }>(
        `/invoicing/ephemeral/btcpay-payment-links/${encodeURIComponent(id)}/state`,
        { expected_version: expectedVersion, state },
        { signal, skipErrorFlash: true },
    );
    return res.data.data;
}

export async function fetchEphemeralPaymentLinkStatus(
    evoluDocumentId: string,
    signal?: AbortSignal,
): Promise<EphemeralPaymentLink | null> {
    const res = await api.get<{ data: EphemeralPaymentLink | null }>(
        "/invoicing/ephemeral/btcpay-payment-link-status",
        { params: { evolu_document_id: evoluDocumentId }, signal, skipErrorFlash: true },
    );
    return res.data.data;
}

/**
 * Read-only lookup of an existing still-payable checkout - viewing an
 * invoice must never mint a BTCPay invoice (that is an explicit action via
 * fetchEphemeralBtcpayCheckout). Null when none exists; also null on 404
 * from a backend that predates the endpoint.
 */
export async function fetchExistingEphemeralBtcpayCheckout(
    snapshot: EphemeralSnapshotPayload,
    storeId: string,
    evoluDocumentId?: string | null,
): Promise<EphemeralBtcpayCheckoutResult | null> {
    const body = {
        ...snapshot,
        store_id: storeId,
        evolu_document_id: evoluDocumentId || undefined,
        document: {
            ...snapshot.document,
            payment_btc_enabled: true,
        },
    };

    try {
        const res = await api.post<{ data: EphemeralBtcpayCheckoutResult | null }>(
            `${EPHEMERAL_BTCPAY_CHECKOUT_PATH}/existing`,
            withoutEpostmanCredentials(body),
        );
        return res.data.data ?? null;
    } catch (error: unknown) {
        const status = (error as { response?: { status?: number } })?.response?.status;
        if (status === 404) {
            return null;
        }
        throw error;
    }
}

export async function fetchEphemeralBtcpayCheckout(
    snapshot: EphemeralSnapshotPayload,
    storeId: string,
    evoluDocumentId?: string | null,
    bridgeCompanyId?: string | null,
    reopenVersion?: number,
): Promise<EphemeralBtcpayCheckoutResult> {
    const body = {
        ...snapshot,
        store_id: storeId,
        evolu_document_id: evoluDocumentId || undefined,
        ...(reopenVersion !== undefined ? { reopen_version: reopenVersion } : {}),
        document: {
            ...snapshot.document,
            payment_btc_enabled: true,
        },
    };

    try {
        const res = await postWithCompanyScopedFallback<{ data: EphemeralBtcpayCheckoutResult }>(
            EPHEMERAL_BTCPAY_CHECKOUT_PATH,
            bridgeCompanyId ? companyScopedEphemeralBtcpayCheckoutPath(bridgeCompanyId) : null,
            body,
        );

        return res.data.data;
    } catch (error: unknown) {
        const message = await parseAxiosBlobError(error);
        if (message) {
            throw new Error(message);
        }
        throw error;
    }
}

export type DocumentEmailPreview = {
    to: string | null;
    subject: string;
    body: string;
    attachment_filename: string;
    locale?: SupportedLocale;
    variants?: Record<SupportedLocale, EmailTemplate>;
};

export async function previewEphemeralEmail(
    snapshot: EphemeralSnapshotPayload,
    bridgeCompanyId?: string | null,
): Promise<DocumentEmailPreview> {
    const res = await postWithCompanyScopedFallback<{ data: DocumentEmailPreview }>(
        EPHEMERAL_EMAIL_PREVIEW_PATH,
        bridgeCompanyId ? companyScopedEphemeralEmailPreviewPath(bridgeCompanyId) : null,
        snapshot,
    );
    return res.data.data;
}

export async function sendEphemeralEmail(
    snapshot: EphemeralSnapshotPayload,
    fields: {
        to: string;
        cc?: string;
        bcc?: string;
        subject: string;
        body: string;
    },
    bridgeCompanyId?: string | null,
): Promise<{ email_sent_at?: string }> {
    const res = await postWithCompanyScopedFallback<{ data?: { email_sent_at?: string } }>(
        EPHEMERAL_SEND_EMAIL_PATH,
        bridgeCompanyId ? companyScopedEphemeralSendEmailPath(bridgeCompanyId) : null,
        {
            ...snapshot,
            to: fields.to,
            cc: fields.cc || undefined,
            bcc: fields.bcc || undefined,
            subject: fields.subject,
            body: fields.body,
        },
    );
    return res.data.data ?? {};
}

export async function testEphemeralEmailSmtp(
    company: Record<string, unknown>,
    emailSettings: Record<string, unknown>,
    to: string,
    bridgeCompanyId?: string | null,
): Promise<{ message: string }> {
    const res = await postWithCompanyScopedFallback<{ message: string }>(
        EPHEMERAL_EMAIL_SETTINGS_TEST_SMTP_PATH,
        bridgeCompanyId ? companyScopedEphemeralEmailSettingsTestSmtpPath(bridgeCompanyId) : null,
        {
            to,
            company: {
                ...company,
                email_settings: emailSettings,
            },
        },
    );

    return { message: res.data.message ?? "Test email sent." };
}

export async function fetchEphemeralBtcpayStatus(
    evoluDocumentId: string,
    btcpayInvoiceId: string,
): Promise<{ status: string; paid_at: string | null; evolu_document_id: string }> {
    const res = await api.get("/invoicing/ephemeral/btcpay-status", {
        params: {
            evolu_document_id: evoluDocumentId,
            btcpay_invoice_id: btcpayInvoiceId,
        },
    });
    return res.data.data;
}

export type EphemeralEfakturaBridgeInfo = {
    configured: boolean;
    bridge_company_id: string | null;
    bridge_company_name: string | null;
};

export type EphemeralEfakturaComplianceRow = {
    id: string;
    provider: string;
    status: string;
    external_id: string | null;
    submitted_at: string | null;
    resolved_at?: string | null;
    response_payload?: Record<string, unknown> | null;
    message?: string | null;
};

function isEfakturaComplianceRow(value: unknown): value is EphemeralEfakturaComplianceRow {
    if (value === null || typeof value !== "object" || Array.isArray(value)) return false;
    const row = value as Record<string, unknown>;
    return ["id", "provider", "status"].every((key) => typeof row[key] === "string" && row[key] !== "")
        && (row.external_id === null || typeof row.external_id === "string")
        && (row.submitted_at === null || typeof row.submitted_at === "string");
}

export async function fetchEphemeralEfakturaBridge(): Promise<EphemeralEfakturaBridgeInfo> {
    const res = await api.get(EPHEMERAL_EFAKTURA_BRIDGE_PATH);
    return res.data.data;
}

export async function fetchEphemeralEfakturaStatus(
    evoluDocumentId: string,
    bridgeCompanyId?: string | null,
): Promise<EphemeralEfakturaComplianceRow[]> {
    const res = await api.get(EPHEMERAL_EFAKTURA_STATUS_PATH, {
        params: { evolu_document_id: evoluDocumentId, ...(bridgeCompanyId ? { bridge_company_id: bridgeCompanyId } : {}) },
    });
    if (bridgeCompanyId && (!Array.isArray(res.data?.data) || !res.data.data.every(isEfakturaComplianceRow))) {
        throw new Error("Invalid e-invoice submission history response.");
    }
    return Array.isArray(res.data?.data) ? res.data.data : [];
}

/** Latest submission per Evolu document id for the invoice-list badge. */
export async function fetchEphemeralEfakturaStatusBulk(
    evoluDocumentIds: string[],
): Promise<Record<string, EphemeralEfakturaComplianceRow>> {
    if (evoluDocumentIds.length === 0) {
        return {};
    }
    const res = await api.post(`${EPHEMERAL_EFAKTURA_STATUS_PATH}-bulk`, {
        evolu_document_ids: evoluDocumentIds,
    });
    const data = res.data?.data;
    return data && typeof data === "object" ? (data as Record<string, EphemeralEfakturaComplianceRow>) : {};
}

export async function sendEphemeralEfaktura(
    snapshot: EphemeralSnapshotPayload,
    evoluDocumentId: string,
    bridgeCompanyId?: string | null,
    options: { requireBridge?: boolean } = {},
): Promise<EphemeralEfakturaComplianceRow> {
    if (options.requireBridge && !bridgeCompanyId) throw new Error("Missing company bridge for e-invoice submission.");
    const body = {
        ...snapshot,
        evolu_document_id: evoluDocumentId,
        ...(bridgeCompanyId ? { bridge_company_id: bridgeCompanyId } : {}),
    };

    // ePostman always targets the verified issuer bridge. Never fall back to
    // an account-default company after an ambiguous submission response.
    if (options.requireBridge && bridgeCompanyId) {
        const res = await api.post<{ data: EphemeralEfakturaComplianceRow }>(companyScopedEphemeralEfakturaSendPath(bridgeCompanyId), withoutEpostmanCredentials(body));
        if (!isEfakturaComplianceRow(res.data?.data)) {
            throw new Error("Invalid e-invoice submission response. Check submission history before retrying.");
        }
        return res.data.data;
    }

    const res = await postWithCompanyScopedFallback<{ data: EphemeralEfakturaComplianceRow }>(
        EPHEMERAL_EFAKTURA_SEND_PATH,
        bridgeCompanyId ? companyScopedEphemeralEfakturaSendPath(bridgeCompanyId) : null,
        body,
    );

    return res.data.data;
}

export async function refreshEphemeralEfakturaStatus(
    evoluDocumentId: string,
    bridgeCompanyId?: string | null,
): Promise<EphemeralEfakturaComplianceRow[]> {
    const body = { evolu_document_id: evoluDocumentId, ...(bridgeCompanyId ? { bridge_company_id: bridgeCompanyId } : {}) };

    const res = await postWithCompanyScopedFallback<{ data: EphemeralEfakturaComplianceRow[] }>(
        EPHEMERAL_EFAKTURA_REFRESH_PATH,
        bridgeCompanyId ? companyScopedEphemeralEfakturaRefreshPath(bridgeCompanyId) : null,
        body,
    );

    return Array.isArray(res.data?.data) ? res.data.data : [];
}

export type EphemeralBulkDocumentItem = Omit<EphemeralSnapshotPayload, "company">;

export type EphemeralBulkRequestBody = {
    company: EphemeralSnapshotPayload["company"];
    documents: EphemeralBulkDocumentItem[];
};

export function downloadResponseBlob(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = filename;
    a.click();
    URL.revokeObjectURL(url);
}

export async function downloadEphemeralPdfZip(
    body: EphemeralBulkRequestBody,
    bridgeCompanyId?: string | null,
    options?: { signal?: AbortSignal },
): Promise<void> {
    const res = await postWithCompanyScopedFallback<Blob>(
        EPHEMERAL_BULK_PDF_ZIP_PATH,
        bridgeCompanyId ? companyScopedEphemeralBulkPdfZipPath(bridgeCompanyId) : null,
        renderBulkFields(body),
        { responseType: "blob", signal: options?.signal },
    );
    downloadResponseBlob(res.data as Blob, "invoices.zip");
}

export async function downloadEphemeralPdfMerge(
    body: EphemeralBulkRequestBody,
    bridgeCompanyId?: string | null,
    options?: { signal?: AbortSignal },
): Promise<void> {
    const res = await postWithCompanyScopedFallback<Blob>(
        EPHEMERAL_BULK_PDF_MERGE_PATH,
        bridgeCompanyId ? companyScopedEphemeralBulkPdfMergePath(bridgeCompanyId) : null,
        renderBulkFields(body),
        { responseType: "blob", signal: options?.signal },
    );
    downloadResponseBlob(res.data as Blob, "invoices-merged.pdf");
}

export type EphemeralAccountantExportBody = {
    company: EphemeralSnapshotPayload["company"];
    documents: EphemeralBulkDocumentItem[];
    expenses: AccountantExportExpensePayload[];
    options: {
        from: string;
        to: string;
        formats: AccountantExportFormat[];
        include_pdf: boolean;
        include_isdoc: boolean;
        include_ubl: boolean;
        include_expense_attachments: boolean;
        /** Issued documents left out by their number series - recorded in the audit log. */
        excluded_series_documents?: number;
    };
};

/**
 * "Balík pre účtovníka" for one period: issued documents go through the same
 * snapshot path as the bulk PDF ZIP, received expenses travel as a transient
 * payload with their base64 attachments. Works for an expenses-only period
 * (the company payload is then built from the company profile alone).
 */
export async function buildAccountantExportEphemeralRequest(
    localDoc: ReturnType<typeof useLocalInvoiceDocumentSupport>,
    companyId: string,
    input: {
        documentIds: string[];
        expenses: AccountantExportExpensePayload[];
        range: ExportDateRange;
        options: AccountantExportOptions;
        seriesExcludedDocuments?: number;
    },
): Promise<{ body: EphemeralAccountantExportBody; bridgeCompanyId: string | null } | null> {
    const bulk = input.documentIds.length > 0
        ? await buildBulkEphemeralRequest(localDoc, companyId, input.documentIds)
        : null;

    let companyPayload = bulk?.body.company ?? null;
    let bridgeCompanyId = bulk?.bridgeCompanyId ?? null;
    if (!companyPayload) {
        await localDoc.refreshAll();
        const company = localDoc.companyApi(companyId);
        if (!company) return null;
        companyPayload = buildEphemeralSnapshot(company, null, { type: "invoice", status: "issued" }, []).company;
        bridgeCompanyId = await resolveEphemeralBridgeCompanyId({
            legal_name: String(company.legal_name ?? ""),
            registration_number: (company.registration_number as string | null | undefined) ?? null,
        });
    }

    if ((bulk?.body.documents.length ?? 0) === 0 && input.expenses.length === 0) return null;

    return {
        bridgeCompanyId,
        body: {
            company: companyPayload,
            documents: bulk?.body.documents ?? [],
            expenses: input.expenses,
            options: {
                from: input.range.from,
                to: input.range.to,
                formats: input.options.formats,
                include_pdf: input.options.includePdf,
                include_isdoc: input.options.includeIsdoc,
                include_ubl: input.options.includeUbl,
                include_expense_attachments: input.options.includeExpenseAttachments,
                ...((input.seriesExcludedDocuments ?? 0) > 0
                    ? { excluded_series_documents: input.seriesExcludedDocuments }
                    : {}),
            },
        },
    };
}

export async function downloadEphemeralAccountantExport(
    body: EphemeralAccountantExportBody,
    bridgeCompanyId: string | null | undefined,
    filename: string,
    options?: { signal?: AbortSignal },
): Promise<void> {
    const blob = await fetchEphemeralAccountantExport(body, bridgeCompanyId, options);
    downloadResponseBlob(blob, filename);
}

export async function fetchEphemeralAccountantExport(
    body: EphemeralAccountantExportBody,
    bridgeCompanyId: string | null | undefined,
    options?: { signal?: AbortSignal },
): Promise<Blob> {
    // POHODA writes internal notes to its intNote XML element for both invoices and expenses.
    const includePohodaNote = body.options.formats.includes("pohoda");
    const expenses = body.expenses.map(expense => ({
        ...renderScalars(expense, [
            "internal_number", "external_number", "supplier_name", "supplier_registration_number", "supplier_tax_id",
            "supplier_vat_id", "variable_symbol", "constant_symbol", "issue_date", "delivery_date", "due_date",
            "paid_at", "total", "currency", "status", ...(includePohodaNote ? ["note"] : []),
        ]),
        attachments: body.options.include_expense_attachments
            ? expense.attachments.map(file => renderScalars(file, ["filename", "mime", "content_base64"]))
            : [],
    }));
    const res = await postWithCompanyScopedFallback<Blob>(
        EPHEMERAL_ACCOUNTANT_EXPORT_PATH,
        bridgeCompanyId ? companyScopedEphemeralAccountantExportPath(bridgeCompanyId) : null,
        {
            ...renderBulkFields(body, includePohodaNote, body.options.include_pdf),
            expenses,
            options: body.options,
        },
        { responseType: "blob", signal: options?.signal },
    );
    return res.data as Blob;
}

export async function buildBulkEphemeralRequest(
    localDoc: ReturnType<typeof useLocalInvoiceDocumentSupport>,
    companyId: string,
    documentIds: string[],
): Promise<{ body: EphemeralBulkRequestBody; bridgeCompanyId: string | null } | null> {
    await localDoc.refreshAll();

    const company = localDoc.companyApi(companyId);
    if (!company) return null;

    const emailSettings = resolveLocalEmailSettingsForBridge(
        localDoc.evolu,
        companyId as CompanyId,
        {},
    );

    const documents: EphemeralBulkDocumentItem[] = [];
    let companyPayload: EphemeralBulkRequestBody["company"] | null = null;

    for (const documentId of documentIds) {
        const doc = localDoc.documentApi(documentId as DocumentId);
        if (!doc) continue;

        const contactId = String(doc.company_contact_id || "");
        const contact = contactId
            ? localDoc.contactsForCompany(companyId).find((c) => c.id === contactId) ?? null
            : null;
        const payload = localDoc.payloadFromApiDocument(doc);
        const snapshot = buildEphemeralSnapshotFromApiDocument(
            company,
            contact,
            doc,
            payload.lines,
            emailSettings,
            documentId,
        );
        if (!companyPayload) {
            companyPayload = snapshot.company;
        }
        documents.push({
            contact: snapshot.contact,
            document: snapshot.document,
            lines: snapshot.lines,
            ...(snapshot.store_id ? { store_id: snapshot.store_id } : {}),
            ...(snapshot.evolu_document_id ? { evolu_document_id: snapshot.evolu_document_id } : {}),
            ...(snapshot.source_totals ? { source_totals: snapshot.source_totals } : {}),
        });
    }

    if (documents.length === 0 || !companyPayload) return null;

    const bridgeCompanyId = await resolveEphemeralBridgeCompanyId({
        legal_name: String(company.legal_name ?? ""),
        registration_number: (company.registration_number as string | null | undefined) ?? null,
    });

    return {
        bridgeCompanyId,
        body: {
            company: companyPayload,
            documents,
        },
    };
}

export function buildEphemeralSnapshotFromApiDocument(
    company: Record<string, unknown> | null,
    contact: Record<string, unknown> | null,
    doc: Record<string, unknown>,
    lines: DocumentSavePayload["lines"],
    emailSettingsOverride?: Record<string, unknown>,
    evoluDocumentId?: string | null,
): EphemeralSnapshotPayload {
    const companyForSnapshot = emailSettingsOverride && company
        ? { ...company, email_settings: emailSettingsOverride }
        : company;

    return buildEphemeralSnapshot(companyForSnapshot, contact, {
        type: doc.type,
        status: doc.status,
        title: doc.title,
        number: doc.number,
        variable_symbol: doc.variable_symbol,
        constant_symbol: doc.constant_symbol,
        specific_symbol: doc.specific_symbol,
        issue_date: doc.issue_date,
        delivery_date: doc.delivery_date,
        due_date: doc.due_date,
        currency: doc.currency,
        note_above_lines: doc.note_above_lines,
        note_footer: doc.note_footer,
        internal_note: doc.internal_note,
        pdf_locale: doc.pdf_locale,
        pdf_bank_qr: doc.pdf_bank_qr ?? null,
        pdf_show_signature: doc.pdf_show_signature,
        pdf_show_payment_info: doc.pdf_show_payment_info,
        payment_bank_enabled: doc.payment_bank_enabled,
        payment_btc_enabled: doc.payment_btc_enabled,
        discount_percent: doc.discount_percent,
        amount_paid: doc.amount_paid,
        subtotal: doc.subtotal,
        tax_total: doc.tax_total,
        total: doc.total,
        lines: doc.lines,
    }, lines, {
        storeId: typeof doc.store_id === 'string' ? doc.store_id : null,
        // Without the evolu id the server cannot find the document's
        // registered BTCPay checkout (and the keyless render never mints),
        // so list/bulk PDFs silently lost the BTC QR the detail PDF had.
        evoluDocumentId: evoluDocumentId ?? null,
    });
}

type LocalDocSupport = ReturnType<typeof useLocalInvoiceDocumentSupport>;

/**
 * Resolves the frozen issued snapshot for a non-draft document, backfilling
 * one (marked backfilled) for documents issued before F2. Returns null for
 * drafts and when snapshot data is unavailable. A known invalid frozen
 * version fails closed instead of silently replacing it with live content.
 */
async function resolveFrozenIssuedContent(
    localDoc: LocalDocSupport,
    doc: Record<string, unknown>,
    company: Record<string, unknown> | null,
    contact: Record<string, unknown> | null,
    documentId: string,
): Promise<IssuedDocumentSnapshotV1 | null> {
    if (doc.status === "draft") return null;

    let rows: EvoluDocumentSnapshotRow[];
    try {
        rows = toAppRows<EvoluDocumentSnapshotRow>(
            await localDoc.evolu.loadQuery(allDocumentSnapshotsQuery),
        );
    } catch {
        // Query failure: fall back to live render. No backfill either - we
        // cannot tell whether a snapshot already exists.
        return null;
    }
    const latest = latestSnapshotRowForDocument(rows, documentId);
    if (latest) {
        const parsed = parseIssuedSnapshotRow(latest);
        if (!parsed.ok) throw new Error(parsed.error);
        return parsed.value;
    }

    // Legacy issued document (pre-F2): freeze the current live state once,
    // honestly marked as backfilled - it may not equal the issue-time state.
    if (!company) return null;
    const content = buildIssuedSnapshotContentV1({
        company,
        contact,
        document: doc,
        lines: (doc.lines as Record<string, unknown>[]) ?? [],
    });
    if (!content.ok) return null;
    insertIssuedDocumentSnapshot(localDoc.evolu, documentId as DocumentId, content.value, {
        backfilled: true,
    });
    return content.value;
}

/** Frozen snapshot content merged with live operational fields into render inputs. */
function renderInputsFromFrozen(
    frozen: IssuedDocumentSnapshotV1,
    liveCompany: Record<string, unknown> | null,
    liveDoc: Record<string, unknown>,
): {
    company: Record<string, unknown>;
    contact: Record<string, unknown> | null;
    document: Record<string, unknown>;
    lines: DocumentSavePayload["lines"];
} {
    return {
        company: {
            ...frozen.company,
            vat_rate_default: Number(frozen.company.vat_rate_default ?? 0) || 0,
            // Operational, not part of the frozen document content:
            app_settings: liveCompany?.app_settings,
            email_settings: liveCompany?.email_settings,
            logo_url: liveCompany?.logo_url,
            signature_stamp_url: liveCompany?.signature_stamp_url,
        },
        contact: frozen.contact ? { ...frozen.contact } : null,
        document: {
            ...frozen.document,
            lines: frozen.lines,
            status: liveDoc.status,
            amount_paid: liveDoc.amount_paid,
            // Operational payment routing, deliberately NOT frozen content:
            // which BTCPay store serves the checkout (without it the server
            // renders no BTC QR at all) and the bank-QR standard choice.
            store_id: liveDoc.store_id,
            payment_btc_enabled: liveDoc.payment_btc_enabled,
            pdf_bank_qr: liveDoc.pdf_bank_qr ?? null,
        },
        lines: frozen.lines.map((line) => ({
            name: line.name,
            description: line.description,
            quantity: Number(line.quantity) || 0,
            unit: line.unit ?? "ks",
            unit_price: Number(line.unit_price) || 0,
            line_discount_percent: Number(line.line_discount_percent) || 0,
            tax_rate: Number(line.tax_rate) || 0,
            company_stock_item_id: null,
            company_warehouse_id: null,
        })),
    };
}

export async function buildLocalDocumentEphemeralSnapshot(
    localDoc: LocalDocSupport,
    companyId: string,
    documentId: string,
): Promise<{ snapshot: EphemeralSnapshotPayload; bridgeCompanyId: string | null } | null> {
    await localDoc.refreshAll();

    const doc = localDoc.documentApi(documentId as DocumentId);
    if (!doc) return null;

    const company = localDoc.companyApi(companyId);
    const contactId = String(doc.company_contact_id || "");
    const contact = contactId
        ? localDoc.contactsForCompany(companyId).find((c) => c.id === contactId) ?? null
        : null;
    const emailSettings = resolveLocalEmailSettingsForBridge(
        localDoc.evolu,
        companyId as CompanyId,
        {},
    );
    const bridgeCompanyId = await resolveEphemeralBridgeCompanyId(
        company
            ? {
                legal_name: String(company.legal_name ?? ""),
                registration_number: (company.registration_number as string | null | undefined) ?? null,
            }
            : undefined,
    );

    // Issued documents render from their frozen snapshot (audit F2) so later
    // contact/company edits cannot rewrite them; drafts render live.
    const frozen = await resolveFrozenIssuedContent(localDoc, doc, company, contact, documentId);
    if (frozen) {
        const inputs = renderInputsFromFrozen(frozen, company, doc);
        return {
            bridgeCompanyId,
            snapshot: buildEphemeralSnapshotFromApiDocument(
                inputs.company,
                inputs.contact,
                inputs.document,
                inputs.lines,
                emailSettings,
                documentId,
            ),
        };
    }

    const payload = localDoc.payloadFromApiDocument(doc);
    return {
        bridgeCompanyId,
        snapshot: buildEphemeralSnapshotFromApiDocument(
            company,
            contact,
            doc,
            payload.lines,
            emailSettings,
            documentId,
        ),
    };
}
