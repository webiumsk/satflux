import { invoicingApi } from "@/services/api";
import { normalizeCompanyIdentityKey } from "./duplicateCompanies";
import {
    isCompanyKnownUnbridged,
    markCompanyUnbridged,
} from "./bridgeCompanyCache";
import type { EvoluDocumentRow } from "./documentMap";
import {
    localHighCounterForSeries,
    resolveSeriesForDocument,
} from "./numberSeriesCrud";
import type { EvoluNumberSeriesRow } from "./numberSeriesMap";
import type { CompanyId, DocumentType } from "./schema";
import { isKnownStoreId } from "./storeIdUtils";
import { formatDocumentNumber } from "./numberSeriesFormat";

export type CompanyBridgeIdentity = {
    legal_name?: string | null;
    registration_number?: string | null;
};

function isStoreNotLinkedError(error: unknown): boolean {
    const response = (error as { response?: { status?: number; data?: { error?: string } } })?.response;
    return response?.status === 422 && response?.data?.error === "store_not_linked";
}

function identityKeyOf(identity: CompanyBridgeIdentity | undefined): string | null {
    return identity?.legal_name
        ? normalizeCompanyIdentityKey(identity.legal_name, identity.registration_number ?? null)
        : null;
}

/** Skip the server round trip for companies known (this session) to have no bridge company. */
function isKnownUnbridged(identity: CompanyBridgeIdentity | undefined): boolean {
    const key = identityKeyOf(identity);
    return key != null && isCompanyKnownUnbridged(key);
}

/**
 * Self-heal for the local-first split-brain: the Evolu company says it is
 * linked to the store, but the server-side stores.company_id is missing
 * (422 store_not_linked). Mirror the link to the bridge company once and
 * let the caller retry. A definitive "no bridge company exists" answer is
 * remembered for the session so later previews skip the doomed server call.
 */
async function healStoreLink(
    identity: CompanyBridgeIdentity | undefined,
    linkedStoreId: string,
): Promise<boolean> {
    if (!identity?.legal_name) {
        return false;
    }
    try {
        // Dynamic import: ephemeralBridge transitively pulls the Evolu client,
        // which this module must not load eagerly (tests, bundle weight).
        const { syncLinkedStoreToServerBridge } = await import("./ephemeralBridge");
        const result = await syncLinkedStoreToServerBridge(identity, linkedStoreId);
        if (result === "no_bridge_company") {
            const key = identityKeyOf(identity);
            if (key) {
                markCompanyUnbridged(key);
            }
        }
        return result === "synced";
    } catch {
        // Chunk load failure - healing is best-effort, the caller falls back.
        return false;
    }
}

export function localHighCounterForStoreBridge(
    companyId: CompanyId,
    documentType: DocumentType,
    documents: EvoluDocumentRow[],
    allSeries: EvoluNumberSeriesRow[],
    numberSeriesId?: string | null,
): number {
    // Current period only - sending the all-time maximum carried last
    // year's count into the new year on the server too.
    return localHighCounterForSeries(
        resolveSeriesForDocument(allSeries, companyId, documentType, numberSeriesId),
        companyId,
        documentType,
        documents,
    );
}

export function formatNumberFromStoreCounter(
    companyId: CompanyId,
    documentType: DocumentType,
    counter: number,
    allSeries: EvoluNumberSeriesRow[],
    date = new Date(),
    numberSeriesId?: string | null,
): string {
    const series = resolveSeriesForDocument(allSeries, companyId, documentType, numberSeriesId);
    const format = series?.format ?? "YYYYNNNN";
    return formatDocumentNumber(format, counter, date);
}

export async function previewNextDocumentNumberFromStore(
    linkedStoreId: string,
    documentType: string,
    validStoreIds?: ReadonlySet<string>,
    localHighCounter?: number,
    allSeries?: EvoluNumberSeriesRow[],
    companyId?: CompanyId,
    companyIdentity?: CompanyBridgeIdentity,
    isRetryAfterHeal = false,
): Promise<string | null> {
    if (validStoreIds && !isKnownStoreId(linkedStoreId, validStoreIds)) {
        return null;
    }
    if (isKnownUnbridged(companyIdentity)) {
        return null;
    }

    try {
        const params: Record<string, string | number> = { type: documentType };
        if (localHighCounter != null && localHighCounter > 0) {
            params.local_high_counter = localHighCounter;
        }
        const data = await invoicingApi.storeNumberSeries.preview(linkedStoreId, params);
        if (data?.error === "store_not_linked") {
            return null;
        }
        if (!data?.data) {
            throw new Error("number_series_preview_invalid_response");
        }
        const nextCounter = data.data?.next_counter as number | undefined;
        if (
            nextCounter != null
            && allSeries
            && companyId
            && Number.isFinite(nextCounter)
        ) {
            return formatNumberFromStoreCounter(
                companyId,
                documentType as DocumentType,
                nextCounter,
                allSeries,
            );
        }
        return (data.data?.next_number as string | undefined) ?? null;
    } catch (error: unknown) {
        if (!isRetryAfterHeal && isStoreNotLinkedError(error) && await healStoreLink(companyIdentity, linkedStoreId)) {
            return previewNextDocumentNumberFromStore(
                linkedStoreId,
                documentType,
                validStoreIds,
                localHighCounter,
                allSeries,
                companyId,
                companyIdentity,
                true,
            );
        }
        const status = (error as { response?: { status?: number } })?.response?.status;
        if (status === 404 || status === 422) {
            return null;
        }
        throw error;
    }
}

// NOTE: reserveNextDocumentNumberFromStore was removed with audit F3 -
// issuing reserves numbers via the company-scoped server allocator
// (numberAllocatorBridge). The store-scoped PREVIEW above remains for the
// form's next-number hint.
