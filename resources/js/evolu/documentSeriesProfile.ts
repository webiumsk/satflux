import type { EvoluNumberSeriesRow } from "./numberSeriesMap";
import type { CompanyId, DocumentType } from "./schema";

/**
 * One place that answers "which series is this document numbered in, and
 * what follows from it". The form, the detail, the list, the issue flow and
 * the e-faktura panel all read this profile instead of deriving their own
 * answer - a Bitcoin invoice must behave the same everywhere.
 *
 * Deliberately free of the Evolu client and i18n: imported by row mappers.
 */

export const BITCOIN_SERIES_PURPOSE = "bitcoin";

type SeriesRow = Pick<EvoluNumberSeriesRow, "id" | "companyId" | "documentType" | "isDefault" | "purpose">;

export type SeriesProfileDocument = {
    id?: string;
    companyId: CompanyId | string;
    documentType: DocumentType | string;
    numberSeriesId?: string | null;
    sourceDocumentId?: string | null;
};

export type DocumentSeriesProfile<Row extends SeriesRow = EvoluNumberSeriesRow> = {
    /** Series the document is numbered in (explicit, else the type's default). */
    series: Row | null;
    /** The document names a series that no longer exists for its company and type. */
    seriesMissing: boolean;
    /** Numbered in a Bitcoin series. */
    bitcoin: boolean;
    /** Kept out of e-faktura (Peppol). */
    efakturaExcluded: boolean;
    /**
     * "series_unavailable": the document (or the invoice a credit note
     * corrects) names a series this device does not have - not synced yet -
     * or the corrected invoice itself is not on this device while the company
     * has a Bitcoin invoice series. It may be a Bitcoin document, so it is
     * kept out until known.
     */
    efakturaExcludedBy: "series" | "source_document" | "series_unavailable" | null;
};

export function isBitcoinSeries(series: { purpose?: string | null } | null | undefined): boolean {
    return series?.purpose === BITCOIN_SERIES_PURPOSE;
}

function explicitSeries<Row extends SeriesRow>(
    doc: SeriesProfileDocument,
    allSeries: readonly Row[],
): Row | null {
    if (!doc.numberSeriesId) return null;
    return (
        allSeries.find(
            (row) =>
                row.id === doc.numberSeriesId
                && row.companyId === doc.companyId
                && row.documentType === doc.documentType,
        ) ?? null
    );
}

function defaultSeries<Row extends SeriesRow>(
    doc: SeriesProfileDocument,
    allSeries: readonly Row[],
): Row | null {
    return (
        allSeries.find(
            (row) =>
                row.companyId === doc.companyId
                && row.documentType === doc.documentType
                && row.isDefault !== 0,
        ) ?? null
    );
}

/**
 * `allDocuments` is only needed for credit notes: a credit note of a
 * Bitcoin invoice stays out of e-faktura even when the company has no
 * Bitcoin series for credit notes - the invoice it corrects never went there.
 */
export function resolveDocumentSeriesProfile<Row extends SeriesRow>(
    doc: SeriesProfileDocument,
    allSeries: readonly Row[],
    allDocuments: readonly SeriesProfileDocument[] = [],
): DocumentSeriesProfile<Row> {
    const explicit = explicitSeries(doc, allSeries);
    const series = explicit ?? defaultSeries(doc, allSeries);
    const seriesMissing = Boolean(doc.numberSeriesId) && explicit === null;
    const bitcoin = isBitcoinSeries(series);

    if (bitcoin) {
        return { series, seriesMissing, bitcoin, efakturaExcluded: true, efakturaExcludedBy: "series" };
    }

    const unavailable: DocumentSeriesProfile<Row> = {
        series,
        seriesMissing,
        bitcoin: false,
        efakturaExcluded: true,
        efakturaExcludedBy: "series_unavailable",
    };
    if (seriesMissing) return unavailable;

    if (doc.documentType === "credit_note" && doc.sourceDocumentId) {
        const source = allDocuments.find(
            (row) => row.id === doc.sourceDocumentId && row.companyId === doc.companyId,
        );
        if (source && source.documentType === "invoice") {
            const sourceSeries = explicitSeries(source, allSeries);
            if (isBitcoinSeries(sourceSeries)) {
                return {
                    series,
                    seriesMissing,
                    bitcoin: false,
                    efakturaExcluded: true,
                    efakturaExcludedBy: "source_document",
                };
            }
            if (source.numberSeriesId && !sourceSeries) return unavailable;
        }
        // The corrected invoice is not on this device (not synced yet): in a
        // company that issues Bitcoin invoices it may be one of them, so the
        // credit note is kept out until the invoice is known.
        if (!source && allSeries.some(
            (row) => row.companyId === doc.companyId && row.documentType === "invoice" && isBitcoinSeries(row),
        )) {
            return unavailable;
        }
    }

    return { series, seriesMissing, bitcoin: false, efakturaExcluded: false, efakturaExcludedBy: null };
}

export type BitcoinDocumentError =
    | "bitcoin_series_requires_store"
    | "bitcoin_series_requires_btc_payment";

/**
 * A Bitcoin invoice must be payable in Bitcoin: BTC payment on, through the
 * store linked to the company - the same two conditions under which the PDF
 * carries the Bitcoin payment QR. Credit notes ask for no payment.
 */
export function bitcoinDocumentError(
    doc: { documentType: string; paymentBtcEnabled: boolean; storeId: string | null | undefined },
    bitcoin: boolean,
    linkedStoreId: string | null | undefined,
): BitcoinDocumentError | null {
    if (!bitcoin || doc.documentType !== "invoice") return null;
    const linked = (linkedStoreId ?? "").trim();
    if (!linked || (doc.storeId ?? "").trim() !== linked) return "bitcoin_series_requires_store";
    if (!doc.paymentBtcEnabled) return "bitcoin_series_requires_btc_payment";
    return null;
}
