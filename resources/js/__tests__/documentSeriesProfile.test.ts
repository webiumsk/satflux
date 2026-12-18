import { describe, expect, it } from "vitest";
import {
    bitcoinDocumentError,
    isBitcoinSeries,
    resolveDocumentSeriesProfile,
} from "@/evolu/documentSeriesProfile";

const companyId = "cmp-1";

const invoiceDefault = { id: "s-inv", companyId, documentType: "invoice", isDefault: 1, purpose: null };
const invoiceBitcoin = { id: "s-inv-btc", companyId, documentType: "invoice", isDefault: 0, purpose: "bitcoin" };
const creditDefault = { id: "s-cn", companyId, documentType: "credit_note", isDefault: 1, purpose: null };
const creditBitcoin = { id: "s-cn-btc", companyId, documentType: "credit_note", isDefault: 0, purpose: "bitcoin" };
const allSeries = [invoiceDefault, invoiceBitcoin, creditDefault, creditBitcoin] as never[];

describe("resolveDocumentSeriesProfile", () => {
    it("numbers a document without an explicit series in the default one", () => {
        const profile = resolveDocumentSeriesProfile({ companyId, documentType: "invoice" }, allSeries);

        expect(profile.series).toBe(invoiceDefault);
        expect(profile).toMatchObject({
            seriesMissing: false,
            bitcoin: false,
            efakturaExcluded: false,
            efakturaExcludedBy: null,
        });
    });

    it("keeps a document of a Bitcoin series out of e-faktura", () => {
        const profile = resolveDocumentSeriesProfile(
            { companyId, documentType: "invoice", numberSeriesId: "s-inv-btc" },
            allSeries,
        );

        expect(profile.series).toBe(invoiceBitcoin);
        expect(profile).toMatchObject({ bitcoin: true, efakturaExcluded: true, efakturaExcludedBy: "series" });
    });

    it("reports a named series that is gone instead of silently using the default", () => {
        const profile = resolveDocumentSeriesProfile(
            { companyId, documentType: "invoice", numberSeriesId: "s-deleted" },
            allSeries,
        );

        expect(profile.seriesMissing).toBe(true);
        expect(profile.bitcoin).toBe(false);
        // It may have been a Bitcoin series: kept out of e-faktura until known.
        expect(profile).toMatchObject({ efakturaExcluded: true, efakturaExcludedBy: "series_unavailable" });
    });

    it("keeps a credit note out while the series of its invoice is not available", () => {
        const invoice = { id: "inv-1", companyId, documentType: "invoice", numberSeriesId: "s-not-synced" };
        const creditNote = { id: "cn-1", companyId, documentType: "credit_note", sourceDocumentId: "inv-1" };

        expect(resolveDocumentSeriesProfile(creditNote, allSeries, [invoice, creditNote])).toMatchObject({
            seriesMissing: false,
            bitcoin: false,
            efakturaExcluded: true,
            efakturaExcludedBy: "series_unavailable",
        });
    });

    it("ignores a series of another company or another document type", () => {
        expect(resolveDocumentSeriesProfile(
            { companyId: "cmp-other", documentType: "invoice", numberSeriesId: "s-inv-btc" },
            allSeries,
        )).toMatchObject({ series: null, seriesMissing: true, bitcoin: false });

        expect(resolveDocumentSeriesProfile(
            { companyId, documentType: "credit_note", numberSeriesId: "s-inv-btc" },
            allSeries,
        )).toMatchObject({ series: creditDefault, seriesMissing: true, bitcoin: false });
    });

    it("excludes the credit note of a Bitcoin invoice even without a Bitcoin credit-note series", () => {
        const invoice = { id: "inv-1", companyId, documentType: "invoice", numberSeriesId: "s-inv-btc" };
        const creditNote = { id: "cn-1", companyId, documentType: "credit_note", sourceDocumentId: "inv-1" };

        const profile = resolveDocumentSeriesProfile(creditNote, allSeries, [invoice, creditNote]);

        expect(profile.series).toBe(creditDefault);
        expect(profile).toMatchObject({
            bitcoin: false,
            efakturaExcluded: true,
            efakturaExcludedBy: "source_document",
        });
    });

    it("does not exclude the credit note of an ordinary invoice", () => {
        const invoice = { id: "inv-1", companyId, documentType: "invoice", numberSeriesId: null };
        const creditNote = { id: "cn-1", companyId, documentType: "credit_note", sourceDocumentId: "inv-1" };

        expect(resolveDocumentSeriesProfile(creditNote, allSeries, [invoice, creditNote]).efakturaExcluded)
            .toBe(false);
    });

    it("keeps a credit note out while its invoice is not on this device, in a company with a Bitcoin invoice series", () => {
        const creditNote = { id: "cn-1", companyId, documentType: "credit_note", sourceDocumentId: "inv-not-synced" };

        expect(resolveDocumentSeriesProfile(creditNote, allSeries, [creditNote])).toMatchObject({
            bitcoin: false,
            efakturaExcluded: true,
            efakturaExcludedBy: "series_unavailable",
        });
        // A company that issues no Bitcoin invoices has nothing to wait for.
        expect(
            resolveDocumentSeriesProfile(creditNote, [invoiceDefault, creditDefault] as never[], [creditNote]).efakturaExcluded,
        ).toBe(false);
    });

    it("recognises only the bitcoin purpose", () => {
        expect(isBitcoinSeries({ purpose: "bitcoin" })).toBe(true);
        expect(isBitcoinSeries({ purpose: null })).toBe(false);
        expect(isBitcoinSeries({ purpose: "cash" })).toBe(false);
        expect(isBitcoinSeries(null)).toBe(false);
    });
});

describe("bitcoinDocumentError", () => {
    const invoice = { documentType: "invoice", paymentBtcEnabled: true, storeId: "store-1" };

    it("accepts a Bitcoin invoice payable through the company's linked store", () => {
        expect(bitcoinDocumentError(invoice, true, "store-1")).toBeNull();
    });

    it("requires the linked store on the invoice", () => {
        expect(bitcoinDocumentError(invoice, true, null)).toBe("bitcoin_series_requires_store");
        expect(bitcoinDocumentError({ ...invoice, storeId: null }, true, "store-1"))
            .toBe("bitcoin_series_requires_store");
        expect(bitcoinDocumentError({ ...invoice, storeId: "store-2" }, true, "store-1"))
            .toBe("bitcoin_series_requires_store");
    });

    it("requires the Bitcoin payment to be on", () => {
        expect(bitcoinDocumentError({ ...invoice, paymentBtcEnabled: false }, true, "store-1"))
            .toBe("bitcoin_series_requires_btc_payment");
    });

    it("asks nothing of ordinary invoices and of credit notes", () => {
        expect(bitcoinDocumentError({ ...invoice, paymentBtcEnabled: false, storeId: null }, false, null)).toBeNull();
        expect(bitcoinDocumentError(
            { documentType: "credit_note", paymentBtcEnabled: false, storeId: null },
            true,
            null,
        )).toBeNull();
    });
});
