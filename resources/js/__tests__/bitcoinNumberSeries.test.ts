import { describe, expect, it, vi } from "vitest";

vi.mock("@/services/api", () => ({ default: {}, invoicingApi: {} }));
// documentBulkLocal transitively imports the real Evolu client.
vi.mock("@/evolu/client", () => {
    const tokens = [
        "allBankImportBatchesQuery",
        "allBankTransactionMatchesQuery",
        "allBankTransactionsQuery",
        "allCompaniesDetailQuery",
        "allCompaniesQuery",
        "allCompanyStockBalancesQuery",
        "allCompanyStockItemsQuery",
        "allCompanyStockMovementsQuery",
        "allCompanyWarehousesQuery",
        "allContactsQuery",
        "allDocumentEventsQuery",
        "allDocumentLinesQuery",
        "allDocumentSnapshotsQuery",
        "allDocumentsQuery",
        "allExpensesQuery",
        "allExpenseAttachmentsQuery",
        "allMigrationSourcesBackupQuery",
        "allMigrationChunksQuery",
        "allNumberSeriesQuery",
        "allRecurringProfileLinesQuery",
        "allRecurringProfilesQuery",
    ];
    return Object.fromEntries(tokens.map((token) => [token, token]));
});

import {
    createNumberSeries,
    deleteNumberSeries,
    enableBitcoinSeries,
    localizedDefaultSeries,
    previewNextDocumentNumberFromSeries,
    resolveBitcoinSeries,
    resolveDefaultSeries,
    resolveSeriesForDocument,
    seriesFormatsCollide,
    syncNumberSeriesCounterFromDocuments,
    updateNumberSeries,
} from "@/evolu/numberSeriesCrud";
import { buildLocalDeletionPolicy, isLatestForCompanyType } from "@/evolu/documentBulkLocal";
import { dedupeNumberSeriesForCompany } from "@/evolu/companyMergeLocal";
import { buildNumberGapReport } from "@/evolu/numberGapReport";
import { evoluDocumentToListRow } from "@/evolu/documentMap";
import type { EvoluDocumentRow } from "@/evolu/documentMap";
import type { EvoluNumberSeriesRow } from "@/evolu/numberSeriesMap";
import type { CompanyId, DocumentId, NumberSeriesId } from "@/evolu/schema";
import type { NumberSeriesFormState } from "@/composables/useCompanyNumberSeries";

const companyId = "cmp-test" as CompanyId;
const year = new Date().getFullYear();

function makeSeries(overrides: Partial<Record<keyof EvoluNumberSeriesRow, unknown>> = {}): EvoluNumberSeriesRow {
    return {
        id: "series-default",
        companyId,
        documentType: "invoice",
        name: "Invoices",
        format: "INVYYYYNNNN",
        resetPeriod: "yearly",
        periodKey: String(year),
        lastNumber: "0",
        isDefault: 1,
        purpose: null,
        ...overrides,
    } as unknown as EvoluNumberSeriesRow;
}

const bitcoinSeries = () =>
    makeSeries({ id: "series-bitcoin", name: "Bitcoin invoices", format: "XBTYYYYNNNN", isDefault: 0, purpose: "bitcoin" });

function makeDocument(number: string | null, overrides: Partial<Record<string, unknown>> = {}): EvoluDocumentRow {
    return {
        id: `doc-${number ?? "draft"}` as DocumentId,
        companyId,
        documentType: "invoice",
        number,
        status: number ? "issued" : "draft",
        issueDate: `${year}-03-01`,
        numberSeriesId: null,
        isDeleted: 0,
        ...overrides,
    } as unknown as EvoluDocumentRow;
}

function fakeEvolu() {
    let next = 0;
    return {
        insert: vi.fn((_table: string, _row: Record<string, unknown>) => ({ ok: true as const, value: { id: `new-${++next}` } })),
        update: vi.fn((_table: string, row: Record<string, unknown>) => ({ ok: true as const, value: { id: row.id } })),
    };
}

const form = (overrides: Partial<NumberSeriesFormState> = {}): NumberSeriesFormState => ({
    name: "Bitcoin invoices",
    document_type: "invoice",
    format: "XBTYYYYNNNN",
    reset_period: "yearly",
    is_default: false,
    last_number: 0,
    purpose: "bitcoin",
    ...overrides,
});

describe("Bitcoin series formats", () => {
    it("detects formats whose numbers parse under each other", () => {
        expect(seriesFormatsCollide("YYYYNNNN", "YYYYNNNN")).toBe(true);
        expect(seriesFormatsCollide("YYYYNNNN", "RRRRCCCC")).toBe(true);
        expect(seriesFormatsCollide("INVYYYYNNNN", "XBTYYYYNNNN")).toBe(false);
        expect(seriesFormatsCollide("YYYYNNNN", "XBTYYYYNNNN")).toBe(false);
    });

    it("detects formats that meet only at some counters", () => {
        // XBT0015 is number 15 of the second format and number 1 of the first.
        expect(seriesFormatsCollide("XBTNN5", "XBTNNNN")).toBe(true);
        // A literal digit before the counter: X1001 is 1 here and 1001 there.
        expect(seriesFormatsCollide("X1NNN", "XNNNN")).toBe(true);
        // A different literal keeps two otherwise equal formats apart.
        expect(seriesFormatsCollide("XBTNNNN", "XBDNNNN")).toBe(false);
    });

    it("keeps the built-in Bitcoin formats apart from every seeded default", () => {
        const defaults = localizedDefaultSeries((key) => key);
        for (const def of defaults) {
            expect(seriesFormatsCollide(def.format, "XBTYYYYNNNN"), def.format).toBe(false);
            expect(seriesFormatsCollide(def.format, "XBTDYYYYNNNN"), def.format).toBe(false);
        }
        expect(seriesFormatsCollide("XBTYYYYNNNN", "XBTDYYYYNNNN")).toBe(false);
    });
});

describe("Bitcoin series rules", () => {
    it("creates a Bitcoin series next to the default one", () => {
        const evolu = fakeEvolu();
        const result = createNumberSeries(evolu as never, companyId, [makeSeries()], form(), { hasLinkedStore: true });

        expect(result.ok).toBe(true);
        expect(evolu.insert).toHaveBeenCalledWith("numberSeries", expect.objectContaining({
            format: "XBTYYYYNNNN",
            purpose: "bitcoin",
            isDefault: 0,
        }));
        // The default series stays the default.
        expect(evolu.update).not.toHaveBeenCalled();
    });

    it("requires a linked store", () => {
        const evolu = fakeEvolu();
        expect(createNumberSeries(evolu as never, companyId, [makeSeries()], form(), { hasLinkedStore: false }))
            .toEqual({ ok: false, error: "bitcoin_series_requires_store" });
        expect(evolu.insert).not.toHaveBeenCalled();
    });

    it("is never the default, exists once per type and only for invoices and credit notes", () => {
        const evolu = fakeEvolu();
        const context = { hasLinkedStore: true };

        expect(createNumberSeries(evolu as never, companyId, [makeSeries()], form({ is_default: true }), context))
            .toEqual({ ok: false, error: "bitcoin_series_default" });
        expect(createNumberSeries(evolu as never, companyId, [makeSeries(), bitcoinSeries()], form({ format: "XBYYYYNNNN" }), context))
            .toEqual({ ok: false, error: "bitcoin_series_exists" });
        expect(createNumberSeries(evolu as never, companyId, [], form({ document_type: "proforma" }), context))
            .toEqual({ ok: false, error: "bitcoin_series_type" });
        expect(evolu.insert).not.toHaveBeenCalled();
    });

    it("refuses a format that would share numbers with another series of the type", () => {
        const evolu = fakeEvolu();
        const plain = makeSeries({ format: "YYYYNNNN" });

        expect(createNumberSeries(evolu as never, companyId, [plain], form({ format: "RRRRNNNN" }), { hasLinkedStore: true }))
            .toEqual({ ok: false, error: "format_collision" });
        // An ordinary series is checked against the Bitcoin one as well.
        expect(createNumberSeries(
            evolu as never,
            companyId,
            [plain, bitcoinSeries()],
            form({ name: "Second", format: "XBTRRRRNNNN", purpose: null }),
        )).toEqual({ ok: false, error: "format_collision" });
    });

    it("leaves ordinary series that already share a format alone", () => {
        const evolu = fakeEvolu();
        const result = createNumberSeries(
            evolu as never,
            companyId,
            [makeSeries({ format: "YYYYNNNN" })],
            form({ name: "Second", format: "YYYYNNNN", purpose: null }),
        );

        expect(result.ok).toBe(true);
    });

    it("locks the purpose once a document is numbered in the series", () => {
        const evolu = fakeEvolu();
        const series = bitcoinSeries();
        const documents = [makeDocument(`XBT${year}0001`, { numberSeriesId: series.id })];

        expect(updateNumberSeries(
            evolu as never,
            series.id as NumberSeriesId,
            companyId,
            [makeSeries(), series],
            form({ purpose: null }),
            series,
            { hasLinkedStore: true, documents },
        )).toEqual({ ok: false, error: "purpose_locked" });

        // Renaming and a new start value stay possible - also after the
        // store was unlinked.
        const renamed = updateNumberSeries(
            evolu as never,
            series.id as NumberSeriesId,
            companyId,
            [makeSeries(), series],
            form({ name: "BTC", last_number: 5 }),
            series,
            { hasLinkedStore: false, documents },
        );
        expect(renamed.ok).toBe(true);
        expect(evolu.update).toHaveBeenCalledWith("numberSeries", expect.objectContaining({
            id: series.id,
            name: "BTC",
            lastNumber: "5",
            purpose: "bitcoin",
        }));
    });

    it("does not turn the default series into a Bitcoin series under its ordinary documents", () => {
        const evolu = fakeEvolu();
        const defaults = makeSeries();
        // Numbered in the default series without naming it.
        const documents = [makeDocument(`INV${year}0001`)];
        const toBitcoin = form({ name: "Invoices", format: "INVYYYYNNNN" });

        expect(updateNumberSeries(
            evolu as never, defaults.id as NumberSeriesId, companyId, [defaults], toBitcoin, defaults,
            { hasLinkedStore: true, documents },
        )).toEqual({ ok: false, error: "purpose_locked" });

        // A draft holds no number - it does not tie the series down.
        expect(updateNumberSeries(
            evolu as never, defaults.id as NumberSeriesId, companyId, [defaults], toBitcoin, defaults,
            { hasLinkedStore: true, documents: [makeDocument(null)] },
        ).ok).toBe(true);
    });

    it("does not turn a former default series into a Bitcoin series over the numbers it handed out", () => {
        const evolu = fakeEvolu();
        // "Old invoices" was the default once; its numbers stand on documents that name no series.
        const former = makeSeries({ id: "series-former", name: "Old invoices", format: "FVYYYYNNNN", isDefault: 0 });
        const defaults = makeSeries();
        const toBitcoin = form({ name: "Old invoices", format: "FVYYYYNNNN" });

        expect(updateNumberSeries(
            evolu as never, former.id as NumberSeriesId, companyId, [defaults, former], toBitcoin, former,
            { hasLinkedStore: true, documents: [makeDocument(`FV${year}0007`), makeDocument(`INV${year}0008`)] },
        )).toEqual({ ok: false, error: "purpose_locked" });
        // A new format in the same step does not take the history away.
        expect(updateNumberSeries(
            evolu as never, former.id as NumberSeriesId, companyId, [defaults, former], form({ name: "Old invoices" }), former,
            { hasLinkedStore: true, documents: [makeDocument(`FV${year}0007`)] },
        )).toEqual({ ok: false, error: "purpose_locked" });
        // Moved to another document type in the same step: that type's numbers count too.
        expect(updateNumberSeries(
            evolu as never, former.id as NumberSeriesId, companyId, [defaults, former],
            form({ name: "Old invoices", format: "FVYYYYNNNN", document_type: "credit_note" }), former,
            { hasLinkedStore: true, documents: [makeDocument(`FV${year}0007`, { documentType: "credit_note" })] },
        )).toEqual({ ok: false, error: "purpose_locked" });
        expect(evolu.update).not.toHaveBeenCalled();

        // A series nothing was ever numbered in may become the Bitcoin series.
        expect(updateNumberSeries(
            evolu as never, former.id as NumberSeriesId, companyId, [defaults, former], toBitcoin, former,
            { hasLinkedStore: true, documents: [makeDocument(`INV${year}0008`), makeDocument(null)] },
        ).ok).toBe(true);
    });

    it("does not switch the purpose when it cannot see the documents", () => {
        const evolu = fakeEvolu();
        const series = bitcoinSeries();
        const plain = makeSeries();

        // No documents in the context: unused cannot be shown, so no switch.
        expect(updateNumberSeries(
            evolu as never, series.id as NumberSeriesId, companyId, [plain, series],
            form({ purpose: null }), series, { hasLinkedStore: true },
        )).toEqual({ ok: false, error: "purpose_locked" });
        expect(updateNumberSeries(
            evolu as never, plain.id as NumberSeriesId, companyId, [plain],
            form({ name: "Invoices", format: "XBTYYYYNNNN", is_default: false }), plain, { hasLinkedStore: true },
        )).toEqual({ ok: false, error: "purpose_locked" });
        expect(updateNumberSeries(
            evolu as never, series.id as NumberSeriesId, companyId, [plain, series],
            form({ document_type: "credit_note" }), series, { hasLinkedStore: true },
        )).toEqual({ ok: false, error: "purpose_locked" });
        expect(evolu.update).not.toHaveBeenCalled();

        // With the documents, an unused series may be switched.
        expect(updateNumberSeries(
            evolu as never, series.id as NumberSeriesId, companyId, [plain, series],
            form({ purpose: null }), series, { hasLinkedStore: true, documents: [] },
        ).ok).toBe(true);
    });

    it("does not touch the purpose when the form does not carry it", () => {
        const evolu = fakeEvolu();
        const series = bitcoinSeries();
        const { purpose: _purpose, ...legacyForm } = form({ name: "Renamed" });

        const result = updateNumberSeries(
            evolu as never,
            series.id as NumberSeriesId,
            companyId,
            [makeSeries(), series],
            legacyForm,
            series,
        );

        expect(result.ok).toBe(true);
        expect(evolu.update.mock.calls[0][1]).not.toHaveProperty("purpose");
    });

    it("cannot delete a series that documents are numbered in", () => {
        const evolu = fakeEvolu();
        const series = bitcoinSeries();
        const all = [makeSeries(), series];

        expect(deleteNumberSeries(
            evolu as never,
            series.id as NumberSeriesId,
            companyId,
            all,
            [makeDocument(null, { numberSeriesId: series.id })],
        )).toEqual({ ok: false, error: "series_in_use" });
        expect(evolu.update).not.toHaveBeenCalled();

        expect(deleteNumberSeries(evolu as never, series.id as NumberSeriesId, companyId, all, []).ok).toBe(true);
    });

    it("never promotes the Bitcoin series when the default one is deleted", () => {
        const evolu = fakeEvolu();
        const defaultSeries = makeSeries();

        expect(deleteNumberSeries(
            evolu as never,
            defaultSeries.id as NumberSeriesId,
            companyId,
            [defaultSeries, bitcoinSeries()],
        )).toEqual({ ok: false, error: "only_series_for_type" });
        expect(evolu.update).not.toHaveBeenCalled();
    });
});

describe("enableBitcoinSeries", () => {
    const translate = (key: string) => key;

    it("creates the invoice and the credit-note series once", () => {
        const evolu = fakeEvolu();
        const defaults = [
            makeSeries(),
            makeSeries({ id: "series-cn", documentType: "credit_note", format: "CNYYYYNNNN" }),
        ];

        const first = enableBitcoinSeries(evolu as never, companyId, defaults, { hasLinkedStore: true }, translate);

        expect(first).toEqual({ created: ["invoice", "credit_note"], skipped: [] });
        expect(evolu.insert.mock.calls.map((call) => [call[1].documentType, call[1].format, call[1].purpose]))
            .toEqual([
                ["invoice", "XBTYYYYNNNN", "bitcoin"],
                ["credit_note", "XBTDYYYYNNNN", "bitcoin"],
            ]);

        const existing = [
            ...defaults,
            bitcoinSeries(),
            makeSeries({ id: "series-cn-btc", documentType: "credit_note", format: "XBTDYYYYNNNN", isDefault: 0, purpose: "bitcoin" }),
        ];
        evolu.insert.mockClear();
        expect(enableBitcoinSeries(evolu as never, companyId, existing, { hasLinkedStore: true }, translate))
            .toEqual({ created: [], skipped: [] });
        expect(evolu.insert).not.toHaveBeenCalled();
    });

    it("creates nothing without a linked store", () => {
        const evolu = fakeEvolu();
        const result = enableBitcoinSeries(evolu as never, companyId, [makeSeries()], { hasLinkedStore: false }, translate);

        expect(result.created).toEqual([]);
        expect(result.skipped.map((row) => row.error)).toEqual([
            "bitcoin_series_requires_store",
            "bitcoin_series_requires_store",
        ]);
        expect(evolu.insert).not.toHaveBeenCalled();
    });
});

describe("numbering in two series of one document type", () => {
    const all = () => [makeSeries({ lastNumber: "7" }), bitcoinSeries()];
    const documents = () => [
        makeDocument(`INV${year}0007`),
        makeDocument(`XBT${year}0001`, { numberSeriesId: "series-bitcoin" }),
        makeDocument(`XBT${year}0002`, { numberSeriesId: "series-bitcoin" }),
    ];

    it("resolves the series of a document", () => {
        const series = all();
        expect(resolveDefaultSeries(series, companyId, "invoice")?.id).toBe("series-default");
        expect(resolveBitcoinSeries(series, companyId, "invoice")?.id).toBe("series-bitcoin");
        expect(resolveBitcoinSeries(series, companyId, "credit_note")).toBeNull();
        expect(resolveSeriesForDocument(series, companyId, "invoice", null)?.id).toBe("series-default");
        expect(resolveSeriesForDocument(series, companyId, "invoice", "series-bitcoin")?.id).toBe("series-bitcoin");
    });

    it("previews the next number of each series independently", () => {
        expect(previewNextDocumentNumberFromSeries(all(), documents(), companyId, "invoice"))
            .toBe(`INV${year}0008`);
        expect(previewNextDocumentNumberFromSeries(all(), documents(), companyId, "invoice", "series-bitcoin"))
            .toBe(`XBT${year}0003`);
    });

    it("lowers only the counter of the series a deleted number belonged to", () => {
        const evolu = fakeEvolu();
        const series = [makeSeries({ lastNumber: "7" }), makeSeries({ ...bitcoinSeries(), lastNumber: "2" })];

        syncNumberSeriesCounterFromDocuments(
            evolu as never,
            companyId,
            "invoice",
            documents().filter((row) => row.number !== `XBT${year}0002`),
            series,
            { releasedNumbers: [`XBT${year}0002`], numberSeriesId: "series-bitcoin" },
        );

        expect(evolu.update).toHaveBeenCalledTimes(1);
        expect(evolu.update).toHaveBeenCalledWith("numberSeries", {
            id: "series-bitcoin",
            periodKey: String(year),
            lastNumber: "1",
        });
    });

    it("treats the top number per series, so neither series blocks deleting in the other", () => {
        const series = all();
        const [ordinary, bitcoinFirst, bitcoinLast] = documents();
        const docs = [ordinary, bitcoinFirst, bitcoinLast];

        expect(isLatestForCompanyType(ordinary, docs, series)).toBe(true);
        expect(isLatestForCompanyType(bitcoinLast, docs, series)).toBe(true);
        expect(isLatestForCompanyType(bitcoinFirst, docs, series)).toBe(false);
    });

    it("keeps documents of a series this device no longer has apart from the default series", () => {
        const [ordinary, bitcoinFirst, bitcoinLast] = documents();
        const docs = [ordinary, bitcoinFirst, bitcoinLast];
        // The Bitcoin series row is gone (not synced yet, or deleted elsewhere).
        const series = all().filter((row) => row.id !== bitcoinLast.numberSeriesId);

        // They neither block the top of the default series nor pass as it...
        expect(isLatestForCompanyType(ordinary, docs, series)).toBe(true);
        // ...and without the format their own top cannot be told: the delete waits.
        expect(isLatestForCompanyType(bitcoinLast, docs, series)).toBe(false);
        expect(isLatestForCompanyType(bitcoinFirst, docs, series)).toBe(false);
    });

    it("flags Bitcoin documents on list rows", () => {
        const series = all();
        const docs = documents();
        const policy = buildLocalDeletionPolicy([], series);

        expect(evoluDocumentToListRow(docs[1], null, docs, policy)).toMatchObject({
            number_series_id: "series-bitcoin",
            bitcoin_series: true,
            efaktura_excluded: true,
            efaktura_excluded_by: "series",
        });
        expect(evoluDocumentToListRow(docs[0], null, docs, policy)).toMatchObject({
            number_series_id: null,
            bitcoin_series: false,
            efaktura_excluded: false,
        });
    });
});

describe("Bitcoin series in maintenance paths", () => {
    it("reports gaps of a Bitcoin series with its own counter width", () => {
        const series = [
            makeSeries(),
            makeSeries({ ...bitcoinSeries(), format: "XBTYYYYNNNNNN" }),
        ];
        const documents = [
            makeDocument(`INV${year}0001`),
            makeDocument(`XBT${year}000001`, { numberSeriesId: "series-bitcoin" }),
            makeDocument(`XBT${year}000003`, { numberSeriesId: "series-bitcoin" }),
        ];

        const report = buildNumberGapReport(documents, series, companyId);
        const bitcoin = report.find((row) => row.prefix === `XBT${year}`);

        expect(bitcoin).toMatchObject({ minCounter: 1, maxCounter: 3, missing: [2], numberedCount: 2 });
        expect(report.find((row) => row.prefix === `INV${year}`)).toMatchObject({ missingTotal: 0 });
    });

    it("reads the counter of an explicit series with the series' whole format", () => {
        // The counter stands before the year.
        const leading = [makeSeries(), makeSeries({ ...bitcoinSeries(), format: "XBTNNNN-YYYY" })];
        const leadingReport = buildNumberGapReport([
            makeDocument(`XBT0001-${year}`, { numberSeriesId: "series-bitcoin" }),
            makeDocument(`XBT0003-${year}`, { numberSeriesId: "series-bitcoin" }),
        ], leading, companyId);
        expect(leadingReport).toHaveLength(1);
        expect(leadingReport[0]).toMatchObject({ prefix: `XBTNNNN-${year}`, minCounter: 1, maxCounter: 3, missing: [2] });

        // A counter equal to the year is still read at the counter's place,
        // and one that outgrew its width stays in the same group.
        const sameAsYear = buildNumberGapReport([
            makeDocument(`XBT${year}-${year}`, { numberSeriesId: "series-bitcoin" }),
            makeDocument(`XBT${year + 2}-${year}`, { numberSeriesId: "series-bitcoin" }),
            makeDocument(`XBT10001-${year}`, { numberSeriesId: "series-bitcoin" }),
        ], leading, companyId);
        expect(sameAsYear).toHaveLength(1);
        expect(sameAsYear[0]).toMatchObject({
            prefix: `XBTNNNN-${year}`, minCounter: year, maxCounter: 10001, numberedCount: 3,
        });
        expect(sameAsYear[0].missing[0]).toBe(year + 1);

        // A format that repeats the counter: every place is normalised.
        const repeated = buildNumberGapReport([
            makeDocument(`XBT0001/${year}/0001`, { numberSeriesId: "series-bitcoin" }),
            makeDocument(`XBT0003/${year}/0003`, { numberSeriesId: "series-bitcoin" }),
            makeDocument(`XBT10000/${year}/10000`, { numberSeriesId: "series-bitcoin" }),
        ], [makeSeries(), makeSeries({ ...bitcoinSeries(), format: "XBTNNNN/YYYY/NNNN" })], companyId);
        expect(repeated).toHaveLength(1);
        expect(repeated[0]).toMatchObject({ prefix: `XBTNNNN/${year}/NNNN`, minCounter: 1, maxCounter: 10000 });
        expect(repeated[0].missing[0]).toBe(2);

        // The counter outgrew its four digits.
        const overflow = buildNumberGapReport([
            makeDocument(`XBT${year}9999`, { numberSeriesId: "series-bitcoin" }),
            makeDocument(`XBT${year}10001`, { numberSeriesId: "series-bitcoin" }),
        ], [makeSeries(), bitcoinSeries()], companyId);
        expect(overflow).toHaveLength(1);
        expect(overflow[0]).toMatchObject({ prefix: `XBT${year}`, minCounter: 9999, maxCounter: 10001, missing: [10000] });
    });

    it("keeps the default and the Bitcoin series apart when merged companies are deduplicated", () => {
        const kept = makeSeries({ id: "default-a", lastNumber: "9" });
        const duplicateDefault = makeSeries({ id: "default-b", lastNumber: "2" });
        const bitcoinKept = makeSeries({ ...bitcoinSeries(), id: "bitcoin-a", lastNumber: "4" });
        const bitcoinDuplicate = makeSeries({ ...bitcoinSeries(), id: "bitcoin-b", lastNumber: "1" });
        const documents = [
            makeDocument(`XBT${year}0001`, { id: "doc-b", numberSeriesId: "bitcoin-b" }),
            makeDocument(`XBT${year}0004`, { id: "doc-a", numberSeriesId: "bitcoin-a" }),
        ];
        const updates: Array<{ table: string; row: Record<string, unknown> }> = [];
        const evolu = {
            getQueryRows: (query: string) =>
                query === "allNumberSeriesQuery"
                    ? [kept, duplicateDefault, bitcoinKept, bitcoinDuplicate]
                    : query === "allDocumentsQuery" ? documents : [],
            update: (table: string, row: Record<string, unknown>) => {
                updates.push({ table, row });
                return { ok: true as const, value: { id: row.id } };
            },
        };

        dedupeNumberSeriesForCompany(evolu as never, companyId);

        const deleted = updates.filter((u) => u.table === "numberSeries").map((u) => u.row.id);
        expect(deleted.sort()).toEqual(["bitcoin-b", "default-b"]);
        // The document of the removed Bitcoin series follows the surviving one.
        expect(updates.filter((u) => u.table === "document")).toEqual([
            { table: "document", row: { id: "doc-b", numberSeriesId: "bitcoin-a" } },
        ]);
    });
});
