import { describe, expect, it, vi } from "vitest";

// The mappers under test transitively import the real Evolu client.
vi.mock("@/evolu/client", () => ({
    allCompaniesDetailQuery: "companies", allContactsQuery: "contacts", allDocumentLinesQuery: "lines",
    allDocumentsQuery: "documents", allNumberSeriesQuery: "series", allDocumentSnapshotsQuery: "snapshots",
    allCompanyStockBalancesQuery: "balances", allCompanyStockItemsQuery: "items",
    allCompanyStockMovementsQuery: "movements", allCompanyWarehousesQuery: "warehouses",
}));

import { contactToForm, emptyContactForm } from "@/composables/useCompanyContact";
import { contactPayloadFromForm, evoluContactToApi, type EvoluContactRow } from "@/evolu/contactMap";
import { buildEphemeralSnapshot } from "@/evolu/ephemeralBridge";

describe("contact that pays in Bitcoin", () => {
    it("defaults to off and survives the form round trip", () => {
        expect(emptyContactForm().prefers_bitcoin).toBe(false);

        const form = { ...emptyContactForm(), name: "Satoshi s.r.o.", prefers_bitcoin: true };
        const payload = contactPayloadFromForm(form, false);
        expect(payload.prefersBitcoin).toBe(1);

        const api = evoluContactToApi({ ...payload, id: "contact-1", companyId: "cmp-1" } as EvoluContactRow);
        expect(api.prefers_bitcoin).toBe(true);
        expect(contactToForm(api).prefers_bitcoin).toBe(true);
    });

    it("leaves the stored preference alone when a caller does not know the field", () => {
        const { prefers_bitcoin: _unknown, ...legacyForm } = { ...emptyContactForm(), name: "Satoshi s.r.o." };

        expect(contactPayloadFromForm(legacyForm as never, false).prefersBitcoin).toBeUndefined();
        expect(contactPayloadFromForm({ ...legacyForm, prefers_bitcoin: false } as never, false).prefersBitcoin).toBe(0);
    });

    it("keeps the stored preference when a historical import updates the contact", async () => {
        const { resolveLocalContact } = await import("@/evolu/documentImportLocal");
        const update = vi.fn((_table: string, row: Record<string, unknown>) => ({ ok: true as const, value: { id: row.id } }));
        const existing = {
            id: "contact-1",
            companyId: "company-1",
            ...contactPayloadFromForm({ ...emptyContactForm(), name: "Satoshi s.r.o.", prefers_bitcoin: true }, false),
        } as unknown as EvoluContactRow;

        const result = resolveLocalContact(
            { update } as never,
            "company-1" as never,
            [existing],
            { name: "Satoshi s.r.o.", city: "Bratislava" } as never,
            false,
        );

        expect(result).toMatchObject({ contactId: "contact-1", linked: true });
        expect(update).toHaveBeenCalledWith("contact", expect.objectContaining({ id: "contact-1", prefersBitcoin: 1 }));
    });

    it("reads a contact saved before the flag existed as not paying in Bitcoin", () => {
        const legacy = { ...contactPayloadFromForm({ ...emptyContactForm(), name: "Old" }, false) } as Record<string, unknown>;
        delete legacy.prefersBitcoin;

        expect(evoluContactToApi({ ...legacy, id: "contact-2", companyId: "cmp-1" } as EvoluContactRow).prefers_bitcoin)
            .toBe(false);
    });
});

describe("e-faktura exclusion in the document sent to the server", () => {
    const company = { legal_name: "ACME s.r.o.", jurisdiction: "eu_sk", vat_status: "payer", vat_payer: true };
    const lines = [{
        name: "Work", description: null, quantity: 1, unit: "ks", unit_price: 100,
        line_discount_percent: 0, tax_rate: 20, company_stock_item_id: null, company_warehouse_id: null,
    }];

    it("marks a document of a Bitcoin series", () => {
        const snapshot = buildEphemeralSnapshot(company, null, { type: "invoice", efaktura_excluded: true }, lines);
        expect(snapshot.document.efaktura_excluded).toBe(true);
    });

    it("sends nothing extra for ordinary documents", () => {
        expect(buildEphemeralSnapshot(company, null, { type: "invoice" }, lines).document)
            .not.toHaveProperty("efaktura_excluded");
        expect(buildEphemeralSnapshot(company, null, { type: "invoice", efaktura_excluded: false }, lines).document)
            .not.toHaveProperty("efaktura_excluded");
    });
});
