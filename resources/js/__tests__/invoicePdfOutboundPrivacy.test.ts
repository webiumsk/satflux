import { beforeEach, describe, expect, it, vi } from "vitest";
import type { EphemeralAccountantExportBody, EphemeralSnapshotPayload } from "../evolu/ephemeralBridge";

const post = vi.hoisted(() => vi.fn());
vi.mock("@/services/api", () => ({ default: { post }, invoicingApi: {} }));
vi.mock("@/evolu/client", () => ({ allDocumentSnapshotsQuery: "synthetic-query" }));

import {
    downloadEphemeralPdf, downloadEphemeralPdfMerge, downloadEphemeralPdfZip, fetchEphemeralAccountantExport,
} from "../evolu/ephemeralBridge";

function invoice() {
    const publicLine = { name: "Work", description: null, quantity: 1, unit: "h", unit_price: 125, line_discount_percent: 0, tax_rate: 0 };
    const snapshot = {
        company: {
            legal_name: "Supplier", iban: "synthetic-iban", logo_url: "data:image/png;base64,cG5n",
            signature_stamp_url: "data:image/png;base64,c3RhbXA=", email_settings: { smtp: { password: "private-smtp" }, templates: { body: "private-template" } },
            app_settings: { show_pay_by_square: true, rounding_method: "per_line", us_sales_tax_provider: "manual",
                efaktura_sapi_client_secret: "private-sapi", future_setting: "private-setting" },
            future_profile_field: "private-profile",
        },
        contact: { name: "Buyer", future_contact_field: "private-buyer" },
        document: { type: "invoice", status: "issued", pdf_show_signature: true, payment_btc_enabled: true,
            internal_note: "private-accounting-note", note_footer: "Visible footer", future_document_field: "private-doc" },
        lines: [{ ...publicLine, company_stock_item_id: "private-stock", company_warehouse_id: "private-warehouse" }],
        source_totals: { subtotal: "125.00", tax_total: "0.00", total: "125.00", line_totals: ["125.00"], future_amount_field: "private-total" },
        store_id: "store-1", evolu_document_id: "doc-1", btcpay_checkout_link: "private-checkout",
    };
    const expected = {
        company: { legal_name: "Supplier", iban: "synthetic-iban", logo_url: snapshot.company.logo_url,
            signature_stamp_url: snapshot.company.signature_stamp_url,
            app_settings: { show_pay_by_square: true, rounding_method: "per_line", us_sales_tax_provider: "manual" } },
        contact: { name: "Buyer" },
        document: { type: "invoice", status: "issued", pdf_show_signature: true, payment_btc_enabled: true, note_footer: "Visible footer" },
        lines: [publicLine],
        source_totals: { subtotal: "125.00", tax_total: "0.00", total: "125.00", line_totals: ["125.00"] },
        store_id: "store-1", evolu_document_id: "doc-1",
    };
    return { snapshot, expected };
}

beforeEach(() => {
    post.mockReset();
    vi.spyOn(URL, "createObjectURL").mockReturnValue("blob:synthetic");
    vi.spyOn(URL, "revokeObjectURL").mockImplementation(() => {});
    vi.spyOn(HTMLAnchorElement.prototype, "click").mockImplementation(() => {});
});

describe("outgoing invoice PDF data", () => {
    it.each(["pdf", "bulk/pdf-zip", "bulk/pdf-merge"] as const)("projects %s before both POST attempts", async (path) => {
        const { snapshot, expected } = invoice();
        const { company, ...item } = snapshot;
        const { company: publicCompany, ...publicItem } = expected;
        const bulk = { company, documents: [item] };
        post.mockRejectedValueOnce({ response: { status: 405 } }).mockResolvedValue({ data: new Blob(["pdf"]) });
        if (path === "pdf") await downloadEphemeralPdf(snapshot, "invoice.pdf", "company-1");
        else if (path === "bulk/pdf-zip") await downloadEphemeralPdfZip(bulk, "company-1");
        else await downloadEphemeralPdfMerge(bulk, "company-1");

        const body = path === "pdf" ? expected : { company: publicCompany, documents: [publicItem] };
        expect(post.mock.calls.map(([url, sent]) => [url, sent])).toEqual([
            [`/invoicing/ephemeral/${path}`, body],
            [`/invoicing/companies/company-1/documents/ephemeral/${path}`, body],
        ]);
        expect(snapshot.document.internal_note).toBe("private-accounting-note");
    });

    it("omits payment identifiers when the invoice has no Bitcoin payment", async () => {
        const { snapshot } = invoice();
        snapshot.document.payment_btc_enabled = false;
        post.mockResolvedValue({ data: new Blob(["pdf"]) });
        await downloadEphemeralPdf(snapshot, "invoice.pdf");
        const [, sent] = post.mock.calls[0];
        expect(sent).not.toHaveProperty("store_id");
        expect(sent).not.toHaveProperty("evolu_document_id");
        expect(sent).not.toHaveProperty("btcpay_checkout_link");
    });

    it("keeps a disabled signature off both PDF routes and omits PDF assets for CSV", async () => {
        const { snapshot } = invoice();
        snapshot.document.pdf_show_signature = false;
        const { company, ...item } = snapshot;
        post.mockResolvedValue({ data: new Blob() });
        await downloadEphemeralPdf(snapshot, "invoice.pdf");
        await downloadEphemeralPdfMerge({ company, documents: [item] });
        expect(post.mock.calls[0][1].company).not.toHaveProperty("signature_stamp_url");
        expect(post.mock.calls[1][1].company).not.toHaveProperty("signature_stamp_url");

        snapshot.document.pdf_show_signature = true;
        const options: EphemeralAccountantExportBody["options"] = { from: "2026-01-01", to: "2026-01-31", formats: ["csv"],
            include_pdf: false, include_isdoc: false, include_ubl: false, include_expense_attachments: false };
        post.mockRejectedValueOnce({ response: { status: 404 } });
        await fetchEphemeralAccountantExport({ company, documents: [item], expenses: [], options }, "company-1");
        for (const [, body] of post.mock.calls.slice(2)) {
            expect(body.company).not.toHaveProperty("signature_stamp_url");
            expect(body.company).not.toHaveProperty("logo_url");
            expect(body.documents[0]).not.toHaveProperty("store_id");
            expect(body.documents[0]).not.toHaveProperty("evolu_document_id");
        }
        expect(post.mock.calls).toHaveLength(4);
    });

    it("does not send unexpected nested data in a scalar field", async () => {
        const snapshot: EphemeralSnapshotPayload = invoice().snapshot;
        snapshot.company.legal_name = { unexpected: "private-data" };
        await expect(downloadEphemeralPdf(snapshot, "invoice.pdf")).rejects.toThrow("Invalid invoice export field");
        expect(post).not.toHaveBeenCalled();
    });

    it.each([false, true])("retains accountant selections with POHODA selected = %s", async (pohoda) => {
        const { snapshot, expected } = invoice();
        const { company, ...document } = snapshot;
        const { company: publicCompany, ...publicItem } = expected;
        const expense = {
            internal_number: "E1", external_number: null, supplier_name: "Supplier", currency: "EUR", total: "1",
            variable_symbol: null, constant_symbol: null, issue_date: null, delivery_date: null, due_date: null,
            paid_at: null, status: "paid",
        };
        const attachment = { filename: "original.pdf", mime: "application/pdf", content_base64: "cGRm" };
        const body: EphemeralAccountantExportBody = {
            company, documents: [document],
            expenses: [{ ...expense, note: "private-expense-note", attachments: [attachment] }],
            options: { from: "2026-01-01", to: "2026-12-31", formats: pohoda ? ["pohoda"] : [],
                include_pdf: true, include_isdoc: false, include_ubl: false, include_expense_attachments: pohoda },
        };
        post.mockResolvedValue({ data: new Blob(["archive"]) });
        await fetchEphemeralAccountantExport(body, null);
        expect(post).toHaveBeenCalledWith("/invoicing/ephemeral/accountant-export", {
            ...body, company: publicCompany,
            expenses: [{ ...expense, ...(pohoda ? { note: "private-expense-note" } : {}), attachments: pohoda ? [attachment] : [] }],
            documents: [{ ...publicItem, document: {
                ...publicItem.document, ...(pohoda ? { internal_note: document.document.internal_note } : {}),
            } }],
        }, { responseType: "blob" });
    });
});
