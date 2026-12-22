import { companyShareInfo, companyShareRoutingKey } from "./companyShareRegistry";
import {
    resolveDocumentSeriesProfile,
    type SeriesProfileDocument,
} from "./documentSeriesProfile";
import type { EvoluNumberSeriesRow } from "./numberSeriesMap";

/**
 * Owner decision 2026-12-18: a member with the "accountant" role of a shared
 * company is not shown the documents kept out by their number series (Bitcoin
 * series, credit notes of Bitcoin invoices, a series this device does not
 * know yet - the same rule as e-faktura and the accountant package).
 *
 * This is a DISPLAY RULE, NOT CONFIDENTIALITY. All data of a shared company
 * syncs to every member's device (SharedOwner), so these documents are still
 * in the accountant's local database. Never rely on it to protect data.
 *
 * Reads the share registry reactively: inside a computed it re-evaluates when
 * the company's share binding changes.
 */
export function hidesSeriesExcludedDocuments(companyId: string | null | undefined): boolean {
    if (!companyId) return false;
    void companyShareRoutingKey(String(companyId));
    return companyShareInfo(companyId)?.role === "accountant";
}

type SeriesRow = Pick<EvoluNumberSeriesRow, "id" | "companyId" | "documentType" | "isDefault" | "purpose">;

/** The rule itself, for callers that already know whether it applies. */
export function isSeriesExcludedDocument(
    doc: SeriesProfileDocument,
    series: readonly SeriesRow[],
    allDocuments: readonly SeriesProfileDocument[],
): boolean {
    return resolveDocumentSeriesProfile(doc, series, allDocuments).efakturaExcluded;
}

/**
 * Rows this device's user is shown. `rows` may span several companies - the
 * rule is decided per company. Guards that protect data (delete checks,
 * numbering) must keep using the unfiltered rows.
 */
export function withoutHiddenSeriesDocuments<Row extends SeriesProfileDocument>(
    rows: readonly Row[],
    series: readonly SeriesRow[],
): Row[] {
    const hiddenByCompany = new Map<string, boolean>();
    return rows.filter((row) => {
        const companyId = String(row.companyId);
        let hidden = hiddenByCompany.get(companyId);
        if (hidden === undefined) {
            hidden = hidesSeriesExcludedDocuments(companyId);
            hiddenByCompany.set(companyId, hidden);
        }
        return !hidden || !isSeriesExcludedDocument(row, series, rows);
    });
}
