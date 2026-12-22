import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import type { EvoluCompanyRow } from "@/evolu/companyMap";
import type { EvoluDocumentLineRow, EvoluDocumentRow } from "@/evolu/documentMap";
import type { EvoluNumberSeriesRow } from "@/evolu/numberSeriesMap";
import type { CompanyId, DocumentId, DocumentLineId } from "@/evolu/schema";

// documentCrud transitively imports the real Evolu client (WASM sqlite).
vi.mock("@/evolu/client", () => ({
    allCompaniesDetailQuery: "allCompaniesDetailQuery",
    allContactsQuery: "allContactsQuery",
    allDocumentLinesQuery: "allDocumentLinesQuery",
    allDocumentsQuery: "allDocumentsQuery",
    allNumberSeriesQuery: "allNumberSeriesQuery",
    allDocumentSnapshotsQuery: "allDocumentSnapshotsQuery",
    allCompanyStockBalancesQuery: "allCompanyStockBalancesQuery",
    allCompanyStockItemsQuery: "allCompanyStockItemsQuery",
    allCompanyStockMovementsQuery: "allCompanyStockMovementsQuery",
    allCompanyWarehousesQuery: "allCompanyWarehousesQuery",
}));

const reserveMock = vi.hoisted(() => vi.fn());
vi.mock("@/evolu/numberAllocatorBridge", () => ({
    reserveIssueNumber: reserveMock,
    confirmIssueNumber: vi.fn(),
}));

const companyId = "cmp-1" as CompanyId;
const company = {
    id: companyId,
    legalName: "ACME s.r.o.",
    vatRateDefault: "20",
    linkedStoreId: "store-1",
} as unknown as EvoluCompanyRow;

const defaultSeries = {
    id: "series-default",
    companyId,
    documentType: "invoice",
    format: "INVYYYYNNNN",
    isDefault: 1,
    name: "Invoices",
    resetPeriod: "yearly",
    periodKey: null,
    lastNumber: "0",
    purpose: null,
};
const bitcoinSeries = {
    ...defaultSeries,
    id: "series-bitcoin",
    format: "XBTYYYYNNNN",
    isDefault: 0,
    name: "Bitcoin invoices",
    purpose: "bitcoin",
};
const bitcoinCreditSeries = {
    ...bitcoinSeries,
    id: "series-bitcoin-cn",
    documentType: "credit_note",
    format: "XBTDYYYYNNNN",
    name: "Bitcoin credit notes",
};
const allSeries = [defaultSeries, bitcoinSeries, bitcoinCreditSeries] as unknown as EvoluNumberSeriesRow[];

function doc(overrides: Partial<Record<string, unknown>> = {}): EvoluDocumentRow {
    return {
        id: "doc-1",
        companyId,
        documentType: "invoice",
        status: "draft",
        title: "Document",
        number: null,
        variableSymbol: null,
        quoteStatus: null,
        sourceDocumentId: null,
        currency: "EUR",
        subtotal: "100.00",
        taxTotal: "20.00",
        discountPercent: "0.00",
        total: "120.00",
        issueDate: "2027-01-02",
        numberSeriesId: "series-bitcoin",
        paymentBtcEnabled: 1,
        paymentBankEnabled: 0,
        storeId: "store-1",
        ...overrides,
    } as unknown as EvoluDocumentRow;
}

const line = {
    id: "line-1" as DocumentLineId,
    documentId: "doc-1",
    sortOrder: "0",
    name: "Work",
    quantity: "1.0000",
    unit: "ks",
    unitPrice: "100.0000",
    lineDiscountPercent: "0.00",
    taxRate: "20.00",
    lineTotal: "120.00",
} as unknown as EvoluDocumentLineRow;

type Call = { table: string; row: Record<string, unknown> };

function fakeEvolu(documents: EvoluDocumentRow[], series = allSeries) {
    const calls: Call[] = [];
    const rowsFor: Record<string, unknown[]> = {
        allDocumentsQuery: documents,
        allNumberSeriesQuery: series,
        allDocumentLinesQuery: [line],
        allContactsQuery: [],
    };
    const write = (table: string, row: Record<string, unknown>) => {
        calls.push({ table, row });
        return { ok: true as const, value: { id: (row.id as string) ?? `${table}-id` } };
    };
    return {
        calls,
        getQueryRows: vi.fn((query: string) => rowsFor[query] ?? []),
        loadQuery: vi.fn(async (query: string) => rowsFor[query] ?? []),
        insert: vi.fn(write),
        update: vi.fn(write),
        upsert: vi.fn(write),
    };
}

function reservation(overrides: Record<string, unknown> = {}) {
    return {
        ok: true,
        value: {
            number: "x",
            counter: 3,
            status: "reserved",
            bridgeCompanyId: "bridge-1",
            periodKey: "2027",
            seriesRef: "series-bitcoin",
            ...overrides,
        },
    };
}

beforeEach(() => {
    vi.resetModules();
    reserveMock.mockReset();
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2027, 0, 2, 10, 0));
});

afterEach(() => {
    vi.useRealTimers();
});

describe("issuing a Bitcoin invoice", () => {
    it("numbers it in the Bitcoin series with that series' own server counter", async () => {
        const { issueLocalDocumentAsync } = await import("@/evolu/documentCrud");
        const evolu = fakeEvolu([doc()]);
        reserveMock.mockResolvedValue(reservation());

        const result = await issueLocalDocumentAsync(evolu as never, "doc-1" as DocumentId, company);

        expect(result.ok).toBe(true);
        expect(reserveMock.mock.calls[0][5]).toEqual({
            ref: "series-bitcoin",
            format: "XBTYYYYNNNN",
            resetPeriod: "yearly",
            purpose: "bitcoin",
        });
        const issued = evolu.calls.find((c) => c.table === "document" && c.row.status === "issued");
        expect(issued?.row.number).toBe("XBT20270003");
        // Only the Bitcoin series counter moves.
        const counterUpdates = evolu.calls.filter((c) => c.table === "numberSeries");
        expect(counterUpdates.map((c) => c.row.id)).toEqual(["series-bitcoin"]);
    });

    it("records in the document history that e-faktura was skipped", async () => {
        const { issueLocalDocumentAsync } = await import("@/evolu/documentCrud");
        const evolu = fakeEvolu([doc()]);
        reserveMock.mockResolvedValue(reservation());

        await issueLocalDocumentAsync(evolu as never, "doc-1" as DocumentId, company);

        const event = evolu.calls.find((c) => c.row.action === "business_document.efaktura_skipped");
        expect(event).toBeDefined();
        expect(JSON.parse(String(event?.row.metadataJson))).toMatchObject({
            reason: "bitcoin_series",
            series: "Bitcoin invoices",
        });
    });

    it("keeps an ordinary invoice on the default sequence and logs no skip", async () => {
        const { issueLocalDocumentAsync } = await import("@/evolu/documentCrud");
        const evolu = fakeEvolu([doc({ numberSeriesId: null, paymentBtcEnabled: 0, storeId: null })]);
        reserveMock.mockResolvedValue(reservation({ counter: 57, seriesRef: null }));

        const result = await issueLocalDocumentAsync(evolu as never, "doc-1" as DocumentId, company);

        expect(result.ok).toBe(true);
        expect(reserveMock.mock.calls[0][5]).toBeNull();
        const issued = evolu.calls.find((c) => c.table === "document" && c.row.status === "issued");
        expect(issued?.row.number).toBe("INV20270057");
        expect(evolu.calls.some((c) => c.row.action === "business_document.efaktura_skipped")).toBe(false);
    });

    it("requires the company's linked store and the Bitcoin payment before reserving", async () => {
        const { issueLocalDocumentAsync } = await import("@/evolu/documentCrud");

        const noStore = fakeEvolu([doc({ storeId: null })]);
        expect(await issueLocalDocumentAsync(noStore as never, "doc-1" as DocumentId, company))
            .toEqual({ ok: false, error: "bitcoin_series_requires_store" });

        const unlinked = fakeEvolu([doc()]);
        expect(await issueLocalDocumentAsync(
            unlinked as never,
            "doc-1" as DocumentId,
            { ...company, linkedStoreId: null } as EvoluCompanyRow,
        )).toEqual({ ok: false, error: "bitcoin_series_requires_store" });

        const noPayment = fakeEvolu([doc({ paymentBtcEnabled: 0 })]);
        expect(await issueLocalDocumentAsync(noPayment as never, "doc-1" as DocumentId, company))
            .toEqual({ ok: false, error: "bitcoin_series_requires_btc_payment" });

        expect(reserveMock).not.toHaveBeenCalled();
        expect([...noStore.calls, ...unlinked.calls, ...noPayment.calls]).toEqual([]);
    });

    it("does not fall back to the default series when the named series is gone", async () => {
        const { issueLocalDocumentAsync } = await import("@/evolu/documentCrud");
        const evolu = fakeEvolu([doc()], [defaultSeries] as unknown as EvoluNumberSeriesRow[]);

        expect(await issueLocalDocumentAsync(evolu as never, "doc-1" as DocumentId, company))
            .toEqual({ ok: false, error: "number_series_missing" });
        expect(reserveMock).not.toHaveBeenCalled();
    });

    it("passes on a reservation that belongs to another series", async () => {
        const { issueLocalDocumentAsync } = await import("@/evolu/documentCrud");
        const evolu = fakeEvolu([doc()]);
        reserveMock.mockResolvedValue({ ok: false, error: "series_changed_after_reservation" });

        expect(await issueLocalDocumentAsync(evolu as never, "doc-1" as DocumentId, company))
            .toEqual({ ok: false, error: "series_changed_after_reservation" });
        expect(evolu.calls).toEqual([]);
    });
});

describe("credit note of a Bitcoin invoice", () => {
    const saveOptions = { defaultVat: 20, lineTaxApplies: () => true, lineTaxRate: () => 20, existingLines: [] };

    it("goes to the Bitcoin credit-note series", async () => {
        const { createLocalCreditNoteFromInvoice } = await import("@/evolu/documentCrud");
        const invoice = doc({ status: "issued", number: "XBT20270003" });
        const evolu = fakeEvolu([invoice]);

        const result = createLocalCreditNoteFromInvoice(
            evolu as never, "doc-1" as DocumentId, [invoice], [line], saveOptions as never, undefined, allSeries,
        );

        expect(result.ok).toBe(true);
        const inserted = evolu.calls.find((c) => c.table === "document" && c.row.documentType === "credit_note")?.row;
        expect(inserted?.numberSeriesId).toBe("series-bitcoin-cn");
        expect(inserted?.paymentBtcEnabled).toBe(0);
    });

    it("can be issued without a Bitcoin payment of its own", async () => {
        const { issueLocalDocumentAsync } = await import("@/evolu/documentCrud");
        const invoice = doc({ id: "inv-1", status: "issued", number: "XBT20270003" });
        const creditNote = doc({
            documentType: "credit_note",
            numberSeriesId: "series-bitcoin-cn",
            sourceDocumentId: "inv-1",
            paymentBtcEnabled: 0,
            storeId: null,
        });
        const evolu = fakeEvolu([creditNote, invoice]);
        reserveMock.mockResolvedValue(reservation({ counter: 1, seriesRef: "series-bitcoin-cn" }));

        const result = await issueLocalDocumentAsync(evolu as never, "doc-1" as DocumentId, company);

        expect(result.ok).toBe(true);
        expect(reserveMock.mock.calls[0][5]).toMatchObject({ ref: "series-bitcoin-cn", purpose: "bitcoin" });
        const issued = evolu.calls.find((c) => c.table === "document" && c.row.status === "issued");
        expect(issued?.row.number).toBe("XBTD20270001");
    });

    it("is not created while the company has no Bitcoin credit-note series", async () => {
        const { createLocalCreditNoteFromInvoice } = await import("@/evolu/documentCrud");
        const invoice = doc({ status: "issued", number: "XBT20270003" });
        const evolu = fakeEvolu([invoice]);
        const withoutCreditSeries = [defaultSeries, bitcoinSeries] as unknown as EvoluNumberSeriesRow[];

        const result = createLocalCreditNoteFromInvoice(
            evolu as never, "doc-1" as DocumentId, [invoice], [line], saveOptions as never, undefined, withoutCreditSeries,
        );

        expect(result).toEqual({ ok: false, error: "bitcoin_credit_note_requires_series" });
        expect(evolu.calls.some((c) => c.table === "document")).toBe(false);
    });

    it("is not issued in an ordinary series", async () => {
        const { issueLocalDocumentAsync } = await import("@/evolu/documentCrud");
        const invoice = doc({ id: "inv-1", status: "issued", number: "XBT20270003" });
        // The Bitcoin switch was turned off on the credit note draft.
        const creditNote = doc({
            documentType: "credit_note",
            numberSeriesId: null,
            sourceDocumentId: "inv-1",
            paymentBtcEnabled: 0,
            storeId: null,
        });
        const evolu = fakeEvolu([creditNote, invoice]);

        const result = await issueLocalDocumentAsync(evolu as never, "doc-1" as DocumentId, company);

        expect(result).toEqual({ ok: false, error: "bitcoin_credit_note_requires_series" });
        expect(reserveMock).not.toHaveBeenCalled();
    });

    it("waits for the corrected invoice when it is not on this device yet", async () => {
        const { issueLocalDocumentAsync } = await import("@/evolu/documentCrud");
        const creditNote = doc({
            documentType: "credit_note",
            numberSeriesId: null,
            sourceDocumentId: "inv-not-synced",
            paymentBtcEnabled: 0,
            storeId: null,
        });
        const evolu = fakeEvolu([creditNote]);

        const result = await issueLocalDocumentAsync(evolu as never, "doc-1" as DocumentId, company);

        expect(result).toEqual({ ok: false, error: "credit_note_source_unavailable" });
        expect(reserveMock).not.toHaveBeenCalled();
    });

    it("is not issued when the corrected invoice turns out to be a Bitcoin one during the reservation", async () => {
        const { issueLocalDocumentAsync } = await import("@/evolu/documentCrud");
        const creditNote = doc({
            documentType: "credit_note",
            numberSeriesId: null,
            sourceDocumentId: "inv-1",
            paymentBtcEnabled: 0,
            storeId: null,
        });
        const invoice = doc({ id: "inv-1", status: "issued", number: "INV20270001", numberSeriesId: null });
        const documents = [creditNote, invoice];
        const evolu = fakeEvolu(documents);
        // Another device's edit of the invoice arrives while the number is on its way.
        reserveMock.mockImplementation(async () => {
            documents[1] = doc({ id: "inv-1", status: "issued", number: "XBT20270001" });
            return reservation({ seriesRef: null });
        });

        const result = await issueLocalDocumentAsync(evolu as never, "doc-1" as DocumentId, company);

        expect(result).toEqual({ ok: false, error: "number_series_missing" });
        expect(evolu.calls.some((c) => c.table === "document" && c.row.status === "issued")).toBe(false);
    });

    it("leaves the credit note of an ordinary invoice in the default series", async () => {
        const { createLocalCreditNoteFromInvoice } = await import("@/evolu/documentCrud");
        const invoice = doc({ status: "issued", number: "INV20270001", numberSeriesId: null });
        const evolu = fakeEvolu([invoice]);

        createLocalCreditNoteFromInvoice(
            evolu as never, "doc-1" as DocumentId, [invoice], [line], saveOptions as never, undefined, allSeries,
        );

        const inserted = evolu.calls.find((c) => c.table === "document" && c.row.documentType === "credit_note")?.row;
        expect(inserted?.numberSeriesId).toBeNull();
    });
});

describe("saving a document with a number series", () => {
    const saveOptions = { defaultVat: 20, lineTaxApplies: () => true, lineTaxRate: () => 20, existingLines: [] };
    const payload = (overrides: Record<string, unknown> = {}) => ({
        type: "invoice", company_contact_id: "", store_id: "store-1", title: "Invoice",
        issue_date: "2027-01-02", delivery_date: "", due_date: "2027-01-16", variable_symbol: "",
        constant_symbol: "", specific_symbol: "", currency: "EUR", discount_percent: 0,
        note_above_lines: "", note_footer: "", internal_note: "", pdf_locale: "sk",
        pdf_show_signature: true, pdf_show_payment_info: true, payment_bank_enabled: false,
        payment_btc_enabled: true, tags: [],
        lines: [{ name: "Work", description: null, quantity: 1, unit: "ks", unit_price: 100, line_discount_percent: 0, tax_rate: 20, company_stock_item_id: null, company_warehouse_id: null }],
        ...overrides,
    });

    it("stores the series chosen on a draft and lets the draft change it", async () => {
        const { saveLocalDocument } = await import("@/evolu/documentCrud");

        const created = fakeEvolu([]);
        saveLocalDocument(created as never, companyId, payload({ number_series_id: "series-bitcoin" }) as never, saveOptions as never);
        expect(created.calls.find((c) => c.table === "document")?.row.numberSeriesId).toBe("series-bitcoin");

        const draft = doc();
        const switched = fakeEvolu([draft]);
        saveLocalDocument(
            switched as never, companyId, payload({ number_series_id: null }) as never,
            { ...saveOptions, documentId: "doc-1" as DocumentId } as never,
        );
        expect(switched.calls.find((c) => c.table === "document")?.row.numberSeriesId).toBeNull();
    });

    it("keeps the series of a draft when the payload does not carry the field", async () => {
        const { saveLocalDocument } = await import("@/evolu/documentCrud");
        const evolu = fakeEvolu([doc()]);

        saveLocalDocument(
            evolu as never, companyId, payload() as never,
            { ...saveOptions, documentId: "doc-1" as DocumentId } as never,
        );

        expect(evolu.calls.find((c) => c.table === "document")?.row.numberSeriesId).toBe("series-bitcoin");
    });

    it("never moves an issued document to another series", async () => {
        const { saveLocalDocument } = await import("@/evolu/documentCrud");
        const evolu = fakeEvolu([doc({ status: "issued", number: "XBT20270003" })]);

        const result = saveLocalDocument(
            evolu as never, companyId, payload({ number_series_id: null }) as never,
            { ...saveOptions, documentId: "doc-1" as DocumentId } as never,
        );

        expect(result.ok).toBe(true);
        expect(evolu.calls.find((c) => c.table === "document")?.row.numberSeriesId).toBe("series-bitcoin");
    });

    it("locks the Bitcoin payment of an issued Bitcoin invoice", async () => {
        const { saveLocalDocument } = await import("@/evolu/documentCrud");
        const issued = doc({ status: "issued", number: "XBT20270003" });

        const noPayment = fakeEvolu([issued]);
        expect(saveLocalDocument(
            noPayment as never, companyId, payload({ payment_btc_enabled: false }) as never,
            { ...saveOptions, documentId: "doc-1" as DocumentId } as never,
        )).toEqual({ ok: false, error: "bitcoin_series_payment_locked" });

        const otherStore = fakeEvolu([issued]);
        expect(saveLocalDocument(
            otherStore as never, companyId, payload({ store_id: "store-2" }) as never,
            { ...saveOptions, documentId: "doc-1" as DocumentId } as never,
        )).toEqual({ ok: false, error: "bitcoin_series_payment_locked" });

        expect([...noPayment.calls, ...otherStore.calls]).toEqual([]);
    });
});
