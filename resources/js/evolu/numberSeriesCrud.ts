import {
    booleanToSqliteBoolean,
    maxLength,
    NonEmptyString,
    sqliteTrue,
} from "@evolu/common";
import type { Evolu } from "@evolu/common/local-first";
import type { NumberSeriesFormState } from "@/composables/useCompanyNumberSeries";
import i18n from "@/i18n";
import type { EvoluDocumentRow } from "./documentMap";
import { previewNextDocumentNumber } from "./documentNumber";
import {
    counterInPeriod,
    currentPeriodKey,
    formatDocumentNumber,
    formatHasCounterToken,
    parseDocumentNumber,
    previewNextNumber,
} from "./numberSeriesFormat";
import type { EvoluNumberSeriesRow } from "./numberSeriesMap";
import { BITCOIN_SERIES_PURPOSE, isBitcoinSeries, resolveDocumentSeriesProfile } from "./documentSeriesProfile";
import type { CompanyId, DocumentType, InvoicingLocalSchema, NumberSeriesId, ResetPeriod, DocumentId } from "./schema";

export type LocalizedDefaultSeriesDef = {
    documentType: DocumentType;
    name: string;
    format: string;
    isDefault: boolean;
};

const DEFAULT_SERIES_DEFS: ReadonlyArray<{
    documentType: DocumentType;
    nameKey: string;
    format: string;
    isDefault: boolean;
}> = [
    { documentType: "invoice", nameKey: "invoicing.series_default_name_invoice", format: "INVYYYYNNNN", isDefault: true },
    { documentType: "credit_note", nameKey: "invoicing.series_default_name_credit_note", format: "CNYYYYNNNN", isDefault: true },
    { documentType: "proforma", nameKey: "invoicing.series_default_name_proforma", format: "PFYYYYNNNN", isDefault: true },
    { documentType: "delivery_note", nameKey: "invoicing.series_default_name_delivery_note", format: "DELYYYYNNNN", isDefault: true },
    { documentType: "quote", nameKey: "invoicing.series_default_name_quote", format: "QTYYYYNNNN", isDefault: true },
    { documentType: "order_received", nameKey: "invoicing.series_default_name_order_received", format: "POYYYYNNNN", isDefault: true },
];

export function localizedDefaultSeries(
    translate: (key: string) => string = (key) => String(i18n.global.t(key)),
): LocalizedDefaultSeriesDef[] {
    return DEFAULT_SERIES_DEFS.map((def) => ({
        documentType: def.documentType,
        name: translate(def.nameKey),
        format: def.format,
        isDefault: def.isDefault,
    }));
}

const NameType = maxLength(255)(NonEmptyString);
const FormatType = maxLength(64)(NonEmptyString);

/**
 * Bitcoin series: its documents are paid in Bitcoin through the company's
 * linked store and are kept out of e-faktura. One per document type, never
 * the default series of the type.
 */
export { BITCOIN_SERIES_PURPOSE, isBitcoinSeries };

/** Document types that may have a Bitcoin series. */
export const BITCOIN_SERIES_DOCUMENT_TYPES: readonly DocumentType[] = ["invoice", "credit_note"];

/**
 * Formats of the series created by enableBitcoinSeries. "XBT", not "BTC":
 * C is a legacy counter token of the number format.
 */
const BITCOIN_SERIES_DEFS: ReadonlyArray<{ documentType: DocumentType; nameKey: string; format: string }> = [
    { documentType: "invoice", nameKey: "invoicing.series_bitcoin_name_invoice", format: "XBTYYYYNNNN" },
    { documentType: "credit_note", nameKey: "invoicing.series_bitcoin_name_credit_note", format: "XBTDYYYYNNNN" },
];

export type NumberSeriesGuardError =
    | "format_missing_counter"
    | "format_collision"
    | "bitcoin_series_type"
    | "bitcoin_series_default"
    | "bitcoin_series_exists"
    | "bitcoin_series_requires_store"
    | "purpose_locked";

export type NumberSeriesGuardContext = {
    /** The company has a linked BTCPay store (required for a Bitcoin series). */
    hasLinkedStore?: boolean;
    /**
     * Local documents - a series with numbered documents keeps its purpose.
     * Required to switch a series between Bitcoin and ordinary at all.
     */
    documents?: readonly EvoluDocumentRow[];
};

/**
 * True when a number of one format also parses under the other - the series
 * counters are derived by parsing document numbers with the series format,
 * so two such series of one document type would move each other's counter.
 */
export function seriesFormatsCollide(formatA: string, formatB: string, date = new Date()): boolean {
    const a = formatA.trim().toUpperCase();
    const b = formatB.trim().toUpperCase();
    if (!a || !b) return false;
    if (a === b) return true;
    // Two formats may meet only at some counters (a literal digit next to
    // the counter, a counter outgrowing its width), so the first number
    // alone does not tell.
    return COLLISION_SAMPLE_COUNTERS.some(
        (counter) =>
            parseDocumentNumber(b, formatDocumentNumber(a, counter, date)) !== null
            || parseDocumentNumber(a, formatDocumentNumber(b, counter, date)) !== null,
    );
}

/** 1-200 (every last digit and two-digit ending) and the width boundaries. */
const COLLISION_SAMPLE_COUNTERS: readonly number[] = [
    ...Array.from({ length: 200 }, (_, index) => index + 1),
    ...[3, 4, 5, 6, 7, 8].flatMap((digits) => [10 ** digits - 1, 10 ** digits, 10 ** digits + 1]),
];

/** Any (also draft) document that explicitly points at the series. */
export function isSeriesReferencedByDocuments(
    seriesId: NumberSeriesId,
    documents: readonly EvoluDocumentRow[],
): boolean {
    return documents.some((doc) => doc.numberSeriesId === seriesId);
}

/**
 * Numbered documents that name no series are numbered in the default series
 * of their type - they belong to it as much as the explicit ones.
 */
function hasImplicitDefaultDocuments(
    series: EvoluNumberSeriesRow,
    documents: readonly EvoluDocumentRow[],
): boolean {
    return series.isDefault !== 0 && documents.some(
        (doc) =>
            !doc.numberSeriesId
            && doc.companyId === series.companyId
            && doc.documentType === series.documentType
            && doc.status !== "draft"
            && Boolean(doc.number),
    );
}

/** A numbered document of the series' company and one of the types reads in one of the formats. */
function hasNumbersInFormat(
    series: EvoluNumberSeriesRow,
    documentTypes: readonly string[],
    formats: readonly (string | null | undefined)[],
    documents: readonly EvoluDocumentRow[],
): boolean {
    const patterns = formats.map((value) => String(value ?? "").trim().toUpperCase()).filter(Boolean);
    return documents.some(
        (doc) =>
            doc.companyId === series.companyId
            && documentTypes.includes(String(doc.documentType))
            && doc.status !== "draft"
            && Boolean(doc.number)
            && patterns.some((pattern) => parseDocumentNumber(pattern, String(doc.number)) !== null),
    );
}

function purposeGuardError(
    allSeries: readonly EvoluNumberSeriesRow[],
    companyId: CompanyId,
    form: NumberSeriesFormState,
    format: string,
    context: NumberSeriesGuardContext,
    existing?: EvoluNumberSeriesRow,
): NumberSeriesGuardError | null {
    const wantsBitcoin = form.purpose === undefined
        ? isBitcoinSeries(existing)
        : form.purpose === BITCOIN_SERIES_PURPOSE;
    const documentType = form.document_type as DocumentType;
    const siblings = allSeries.filter(
        (row) => row.companyId === companyId && row.documentType === documentType && row.id !== existing?.id,
    );

    if (existing) {
        // Issued documents derive "paid in Bitcoin, not sent to e-faktura"
        // from their series - it must not change under them.
        const purposeChanges = wantsBitcoin !== isBitcoinSeries(existing);
        const typeChanges = documentType !== existing.documentType;
        if (context.documents) {
            if ((purposeChanges || typeChanges) && isSeriesReferencedByDocuments(existing.id, context.documents)) {
                return "purpose_locked";
            }
            // The default series turned into a Bitcoin series (and so no
            // longer the default) would leave its ordinary documents behind.
            if (purposeChanges && hasImplicitDefaultDocuments(existing, context.documents)) {
                return "purpose_locked";
            }
            // A series that was the default once has numbers in its format on
            // documents that name no series. As a Bitcoin series it gets a
            // counter of its own on the server, which starts from what the
            // issuing device knows - a device that has not received those
            // documents yet would be handed one of their numbers again. Asked
            // for the type the series had and the one it is moved to.
            if (wantsBitcoin && purposeChanges
                && hasNumbersInFormat(existing, [existing.documentType, documentType], [existing.format, format], context.documents)) {
                return "purpose_locked";
            }
        } else if (purposeChanges || (typeChanges && isBitcoinSeries(existing))) {
            // Without the documents it cannot be shown that the series is
            // unused - the Bitcoin status of a series then stays as it is.
            return "purpose_locked";
        }
    }

    if (wantsBitcoin) {
        if (!BITCOIN_SERIES_DOCUMENT_TYPES.includes(documentType)) return "bitcoin_series_type";
        if (form.is_default) return "bitcoin_series_default";
        if (siblings.some((row) => isBitcoinSeries(row))) return "bitcoin_series_exists";
        if (!isBitcoinSeries(existing) && context.hasLinkedStore === false) return "bitcoin_series_requires_store";
    }

    // Only between a Bitcoin series and the other series of the type - plain
    // series that already share a format keep working as before.
    const collides = siblings.some(
        (row) => (wantsBitcoin || isBitcoinSeries(row)) && seriesFormatsCollide(format, row.format),
    );
    return collides ? "format_collision" : null;
}

/**
 * Highest counter among numbered documents of the series' CURRENT period
 * (issued, paid and cancelled - a cancelled number stays used). Parsed with
 * the full format, so numbers of an earlier year, an earlier format or a
 * foreign import do not count - the trailing-digits parse carried last
 * year's count into the new year and misread a widened counter.
 */
export function highestIssuedDocumentCounter(
    companyId: CompanyId,
    documentType: DocumentType,
    format: string,
    documents: EvoluDocumentRow[],
    resetPeriod: ResetPeriod | string = "yearly",
    date = new Date(),
): number {
    let max = 0;

    for (const doc of documents) {
        if (doc.companyId !== companyId || doc.documentType !== documentType || !doc.number) {
            continue;
        }
        if (doc.status === "draft") {
            continue;
        }
        const counter = counterInPeriod(format, doc.number, resetPeriod, date, doc.issueDate);
        if (counter !== null && counter > max) {
            max = counter;
        }
    }

    return max;
}

function syncPeriodFields(series: EvoluNumberSeriesRow, date = new Date()) {
    const key = currentPeriodKey(series.resetPeriod, date);
    if (series.periodKey !== key) {
        return {
            ...series,
            periodKey: key,
            lastNumber: "0",
        };
    }
    return series;
}

/**
 * Series counter for the current period: the highest number used by
 * documents, never below the stored counter of the same period (the
 * "last number" a migrating user types into the series panel is a floor -
 * it used to be silently overwritten). `lowerTo` is the explicit lowering
 * path of a gapless delete (see syncNumberSeriesCounterFromDocuments).
 */
function ensureCounterSynced(
    series: EvoluNumberSeriesRow,
    documents: EvoluDocumentRow[],
    date = new Date(),
    lowerTo?: number,
): EvoluNumberSeriesRow {
    const synced = syncPeriodFields(series, date);
    const fromDocuments = highestIssuedDocumentCounter(
        synced.companyId,
        synced.documentType,
        synced.format,
        documents,
        synced.resetPeriod,
        date,
    );
    const stored = parseInt(synced.lastNumber || "0", 10) || 0;
    const floor = lowerTo !== undefined ? Math.min(stored, Math.max(0, lowerTo)) : stored;
    const next = Math.max(fromDocuments, floor);
    if (next !== stored) {
        return { ...synced, lastNumber: String(next) };
    }
    return synced;
}

/**
 * Counter the server allocator must not go below for this client: the
 * highest number of the current period among local documents and the
 * series' own counter (manual start value).
 */
export function localHighCounterForSeries(
    series: EvoluNumberSeriesRow | null,
    companyId: CompanyId,
    documentType: DocumentType,
    documents: EvoluDocumentRow[],
    date = new Date(),
): number {
    if (!series) {
        return highestIssuedDocumentCounter(companyId, documentType, "YYYYNNNN", documents, "yearly", date);
    }
    return parseInt(ensureCounterSynced(series, documents, date).lastNumber || "0", 10) || 0;
}

export function isIssuedNumberTaken(
    number: string,
    companyId: CompanyId,
    documentType: DocumentType,
    documents: EvoluDocumentRow[],
    excludeDocumentId?: DocumentId,
): boolean {
    return documents.some(
        (doc) =>
            doc.id !== excludeDocumentId
            && doc.companyId === companyId
            && doc.documentType === documentType
            && doc.status !== "draft"
            && doc.status !== "cancelled"
            && doc.number === number,
    );
}

export function resolveDefaultSeries(
    allSeries: EvoluNumberSeriesRow[],
    companyId: CompanyId,
    documentType: DocumentType,
): EvoluNumberSeriesRow | null {
    return (
        allSeries.find(
            (row) =>
                row.companyId === companyId
                && row.documentType === documentType
                && row.isDefault !== 0,
        ) ?? null
    );
}

/** The Bitcoin series of the document type, if the company has one. */
export function resolveBitcoinSeries(
    allSeries: readonly EvoluNumberSeriesRow[],
    companyId: CompanyId,
    documentType: DocumentType,
): EvoluNumberSeriesRow | null {
    return (
        allSeries.find(
            (row) =>
                row.companyId === companyId
                && row.documentType === documentType
                && isBitcoinSeries(row),
        ) ?? null
    );
}

/**
 * Series a document is numbered in: its explicit series when that still
 * exists for the company and type, otherwise the default series of the type.
 */
export function resolveSeriesForDocument(
    allSeries: EvoluNumberSeriesRow[],
    companyId: CompanyId,
    documentType: DocumentType,
    numberSeriesId?: string | null,
): EvoluNumberSeriesRow | null {
    return resolveDocumentSeriesProfile({ companyId, documentType, numberSeriesId }, allSeries).series;
}

export { previewNextNumber };

export function listNumberSeries(
    allSeries: EvoluNumberSeriesRow[],
    companyId: CompanyId,
): EvoluNumberSeriesRow[] {
    return allSeries.filter((row) => row.companyId === companyId);
}

export function seedDefaultNumberSeries(
    evolu: Evolu<InvoicingLocalSchema>,
    companyId: CompanyId,
    existingSeries: EvoluNumberSeriesRow[] = [],
    seriesDefs: LocalizedDefaultSeriesDef[] = localizedDefaultSeries(),
): EvoluNumberSeriesRow[] {
    const companyRows = existingSeries.filter((row) => row.companyId === companyId);
    const created: EvoluNumberSeriesRow[] = [];

    for (const def of seriesDefs) {
        const exists = companyRows.some(
            (row) => row.documentType === def.documentType && row.isDefault !== 0,
        );
        if (exists) continue;

        const name = NameType.from(def.name);
        if (!name.ok) continue;
        const format = FormatType.from(def.format);
        if (!format.ok) continue;

        const result = evolu.insert("numberSeries", {
            companyId,
            name: name.value,
            documentType: def.documentType,
            format: format.value,
            resetPeriod: "yearly",
            isDefault: booleanToSqliteBoolean(def.isDefault),
            periodKey: currentPeriodKey("yearly"),
            lastNumber: "0",
        });
        if (!result.ok) continue;

        created.push({
            id: result.value.id,
            companyId,
            name: def.name,
            documentType: def.documentType,
            format: def.format,
            resetPeriod: "yearly",
            isDefault: booleanToSqliteBoolean(def.isDefault),
            periodKey: currentPeriodKey("yearly"),
            lastNumber: "0",
        });
    }

    return created;
}

function clearDefaultForType(
    evolu: Evolu<InvoicingLocalSchema>,
    allSeries: EvoluNumberSeriesRow[],
    companyId: CompanyId,
    documentType: DocumentType,
    exceptId?: NumberSeriesId,
) {
    for (const row of allSeries) {
        if (row.companyId !== companyId || row.documentType !== documentType) continue;
        if (exceptId && row.id === exceptId) continue;
        if (row.isDefault === 0) continue;
        evolu.update("numberSeries", { id: row.id, isDefault: booleanToSqliteBoolean(false) });
    }
}

export function createNumberSeries(
    evolu: Evolu<InvoicingLocalSchema>,
    companyId: CompanyId,
    allSeries: EvoluNumberSeriesRow[],
    form: NumberSeriesFormState,
    context: NumberSeriesGuardContext = {},
) {
    const name = NameType.from(form.name.trim());
    if (!name.ok) return name;
    const format = FormatType.from(form.format.trim().toUpperCase());
    if (!format.ok) return format;
    if (!formatHasCounterToken(format.value)) {
        return { ok: false as const, error: "format_missing_counter" as const };
    }
    const guardError = purposeGuardError(allSeries, companyId, form, format.value, context);
    if (guardError) {
        return { ok: false as const, error: guardError };
    }

    if (form.is_default) {
        clearDefaultForType(evolu, allSeries, companyId, form.document_type as DocumentType);
    }

    return evolu.insert("numberSeries", {
        companyId,
        name: name.value,
        documentType: form.document_type as DocumentType,
        format: format.value,
        resetPeriod: form.reset_period as ResetPeriod,
        isDefault: booleanToSqliteBoolean(form.is_default),
        periodKey: currentPeriodKey(form.reset_period as ResetPeriod),
        lastNumber: String(Math.max(0, Number(form.last_number) || 0)),
        purpose: form.purpose === BITCOIN_SERIES_PURPOSE ? BITCOIN_SERIES_PURPOSE : null,
    });
}

export function updateNumberSeries(
    evolu: Evolu<InvoicingLocalSchema>,
    seriesId: NumberSeriesId,
    companyId: CompanyId,
    allSeries: EvoluNumberSeriesRow[],
    form: NumberSeriesFormState,
    existing: EvoluNumberSeriesRow,
    context: NumberSeriesGuardContext = {},
) {
    const name = NameType.from(form.name.trim());
    if (!name.ok) return name;
    const format = FormatType.from(form.format.trim().toUpperCase());
    if (!format.ok) return format;
    if (!formatHasCounterToken(format.value)) {
        return { ok: false as const, error: "format_missing_counter" as const };
    }
    const guardError = purposeGuardError(allSeries, companyId, form, format.value, context, existing);
    if (guardError) {
        return { ok: false as const, error: guardError };
    }

    const isDefault = form.is_default;

    if (isDefault) {
        clearDefaultForType(
            evolu,
            allSeries,
            companyId,
            form.document_type as DocumentType,
            seriesId,
        );
    }

    return evolu.update("numberSeries", {
        id: seriesId,
        name: name.value,
        documentType: form.document_type as DocumentType,
        format: format.value,
        resetPeriod: form.reset_period as ResetPeriod,
        isDefault: booleanToSqliteBoolean(isDefault),
        // The form edits the counter of the current period (the panel shows
        // the period-effective value), so the period is always re-stamped.
        lastNumber: String(Math.max(0, Number(form.last_number) || 0)),
        periodKey: currentPeriodKey(form.reset_period as ResetPeriod),
        // A form without the field (older callers) leaves the purpose alone.
        ...(form.purpose === undefined
            ? {}
            : { purpose: form.purpose === BITCOIN_SERIES_PURPOSE ? BITCOIN_SERIES_PURPOSE : null }),
    });
}

export function deleteNumberSeries(
    evolu: Evolu<InvoicingLocalSchema>,
    seriesId: NumberSeriesId,
    companyId: CompanyId,
    allSeries: EvoluNumberSeriesRow[],
    documents: readonly EvoluDocumentRow[] = [],
) {
    const series = allSeries.find((row) => row.id === seriesId);
    if (!series || series.companyId !== companyId) {
        return { ok: false as const, error: "not_found" as const };
    }
    // Documents of the series would silently fall back to the default
    // series - and a Bitcoin document would become sendable to e-faktura.
    if (isSeriesReferencedByDocuments(seriesId, documents)) {
        return { ok: false as const, error: "series_in_use" as const };
    }

    if (series.isDefault !== 0) {
        // A Bitcoin series is never the default of its type.
        const others = allSeries.filter(
            (row) =>
                row.companyId === companyId
                && row.documentType === series.documentType
                && row.id !== seriesId
                && !isBitcoinSeries(row),
        );
        if (others.length === 0) {
            return { ok: false as const, error: "only_series_for_type" as const };
        }
        evolu.update("numberSeries", { id: others[0].id, isDefault: booleanToSqliteBoolean(true) });
    }

    return evolu.update("numberSeries", { id: seriesId, isDeleted: sqliteTrue });
}

// The local max+1 allocator (allocateNextNumberForIssue / nextNumberForIssue)
// was removed: issuing reserves through the server allocator (audit F3).

export function previewNextDocumentNumberFromSeries(
    allSeries: EvoluNumberSeriesRow[],
    allDocuments: EvoluDocumentRow[],
    companyId: CompanyId,
    documentType: DocumentType,
    numberSeriesId?: string | null,
): string | null {
    const series = resolveSeriesForDocument(allSeries, companyId, documentType, numberSeriesId);
    if (!series) return null;
    const synced = ensureCounterSynced(series, allDocuments);
    return previewNextNumber(synced);
}

/** Preview next number, seeding default series when missing (matches issue flow). */
export function previewNextLocalDocumentNumber(
    evolu: Evolu<InvoicingLocalSchema>,
    companyId: CompanyId,
    documentType: DocumentType,
    allDocuments: EvoluDocumentRow[],
    allSeries: EvoluNumberSeriesRow[],
    numberSeriesId?: string | null,
): string {
    let workingSeries = allSeries;
    let series = resolveSeriesForDocument(workingSeries, companyId, documentType, numberSeriesId);
    if (!series) {
        const seeded = seedDefaultNumberSeries(evolu, companyId, workingSeries);
        workingSeries = [...workingSeries, ...seeded];
        series = resolveSeriesForDocument(workingSeries, companyId, documentType, numberSeriesId);
    }
    if (series) {
        const synced = ensureCounterSynced(series, allDocuments);
        return previewNextNumber(synced);
    }
    return previewNextDocumentNumber(
        allDocuments,
        companyId,
        documentType,
        null,
        workingSeries,
    );
}

/**
 * Bump a number series counter when historical imports use higher numbers.
 * The default series of the type, unless `numberSeriesId` names another.
 */
export function syncNumberSeriesCounterFromDocuments(
    evolu: Evolu<InvoicingLocalSchema>,
    companyId: CompanyId,
    documentType: DocumentType,
    allDocuments: EvoluDocumentRow[],
    allSeries: EvoluNumberSeriesRow[],
    options: { releasedNumbers?: string[]; numberSeriesId?: string | null } = {},
): void {
    let workingSeries = allSeries;
    let series = resolveSeriesForDocument(workingSeries, companyId, documentType, options.numberSeriesId);
    if (!series) {
        const seeded = seedDefaultNumberSeries(evolu, companyId, workingSeries);
        workingSeries = [...workingSeries, ...seeded];
        series = resolveSeriesForDocument(workingSeries, companyId, documentType, options.numberSeriesId);
    }
    if (!series) return;

    // Gapless delete: the released top numbers go back to the pool, so the
    // counter drops below the smallest released one (never below what the
    // remaining documents use). Without released counters it only rises.
    const released = (options.releasedNumbers ?? [])
        .map((number) => counterInPeriod(series.format, number, series.resetPeriod))
        .filter((counter): counter is number => counter !== null);
    const lowerTo = released.length > 0 ? Math.min(...released) - 1 : undefined;
    const synced = ensureCounterSynced(series, allDocuments, new Date(), lowerTo);
    const currentLast = parseInt(series.lastNumber || "0", 10) || 0;
    const syncedLast = parseInt(synced.lastNumber || "0", 10) || 0;
    if (synced.periodKey !== series.periodKey || syncedLast !== currentLast) {
        evolu.update("numberSeries", {
            id: series.id,
            periodKey: synced.periodKey,
            lastNumber: synced.lastNumber,
        });
    }
}

/** Align local Evolu counter with a server-reserved document number (Woo / store bridge). */
export function syncLocalSeriesCounterFromIssuedNumber(
    evolu: Evolu<InvoicingLocalSchema>,
    companyId: CompanyId,
    documentType: DocumentType,
    issuedNumber: string,
    allSeries: EvoluNumberSeriesRow[],
    numberSeriesId?: string | null,
): void {
    let workingSeries = allSeries;
    let series = resolveSeriesForDocument(workingSeries, companyId, documentType, numberSeriesId);
    if (!series) {
        const seeded = seedDefaultNumberSeries(evolu, companyId, workingSeries);
        workingSeries = [...workingSeries, ...seeded];
        series = resolveSeriesForDocument(workingSeries, companyId, documentType, numberSeriesId);
    }
    if (!series) return;

    const counter = counterInPeriod(series.format, issuedNumber, series.resetPeriod);
    if (counter === null) return;
    const synced = syncPeriodFields(series);
    const current = parseInt(synced.lastNumber || "0", 10) || 0;
    if (counter <= current) return;

    evolu.update("numberSeries", {
        id: series.id,
        periodKey: synced.periodKey,
        lastNumber: String(counter),
    });
}

/**
 * Creates the Bitcoin series of the supported document types that are still
 * missing ("Enable Bitcoin invoices"). Formats are fixed and distinct from
 * every seeded default, so they cannot collide with an untouched setup; a
 * collision with a hand-made series skips that type and is reported.
 */
export function enableBitcoinSeries(
    evolu: Evolu<InvoicingLocalSchema>,
    companyId: CompanyId,
    allSeries: EvoluNumberSeriesRow[],
    context: NumberSeriesGuardContext = {},
    translate: (key: string) => string = (key) => String(i18n.global.t(key)),
): { created: DocumentType[]; skipped: Array<{ documentType: DocumentType; error: string }> } {
    const created: DocumentType[] = [];
    const skipped: Array<{ documentType: DocumentType; error: string }> = [];
    let working = allSeries;

    for (const def of BITCOIN_SERIES_DEFS) {
        if (resolveBitcoinSeries(working, companyId, def.documentType)) continue;

        const result = createNumberSeries(evolu, companyId, working, {
            name: translate(def.nameKey),
            document_type: def.documentType,
            format: def.format,
            reset_period: "yearly",
            is_default: false,
            last_number: 0,
            purpose: BITCOIN_SERIES_PURPOSE,
        }, context);
        if (!result.ok) {
            skipped.push({ documentType: def.documentType, error: String(result.error ?? "invalid") });
            continue;
        }
        created.push(def.documentType);
        working = [...working, {
            id: result.value.id,
            companyId,
            name: translate(def.nameKey),
            documentType: def.documentType,
            format: def.format,
            resetPeriod: "yearly",
            isDefault: 0,
            periodKey: currentPeriodKey("yearly"),
            lastNumber: "0",
            purpose: BITCOIN_SERIES_PURPOSE,
        }];
    }

    return { created, skipped };
}
