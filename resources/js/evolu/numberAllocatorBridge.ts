import { invoicingApi } from "@/services/api";
import { matchCompanyByIdentity } from "./duplicateCompanies";
import { sha256Hex } from "@/utils/sha256";
import { localIsoDate } from "./numberSeriesFormat";

/**
 * Client side of the server number allocator (audit F3).
 *
 * Issuing a document reserves its number atomically on the server, scoped to
 * the bridge company (matched by legal identity, created on demand) - NOT to
 * a BTCPay store link. The server sees only counters, an idempotency key, an
 * opaque snapshot hash and - for a non-default series - the number the
 * document was saved under; invoice content never leaves the client.
 *
 * Definitive issue requires being online: there is no local fallback number.
 */

export type AllocatorIdentity = {
    legal_name?: string | null;
    registration_number?: string | null;
    /**
     * Creation hints for a missing bridge company row - the server REQUIRES
     * jurisdiction on create; country and currency improve fidelity. Not
     * part of the identity match itself.
     */
    jurisdiction?: string | null;
    country?: string | null;
    default_currency?: string | null;
    /**
     * Shared company (docs/COMPANY_SHARING.md): every member must hit the
     * SAME bridge row so the counter is one sequence - the id recorded at
     * conversion time short-circuits the identity match.
     */
    bridge_company_id?: string | null;
};

/** Recomputed before each bridge request so one caller can enforce a shared deadline. */
export type BridgeCompanyRequestOptions = () => {
    signal?: AbortSignal;
    timeout?: number;
    skipErrorFlash?: boolean;
};

export type AllocatorReservation = {
    number: string;
    counter: number;
    status: string;
    bridgeCompanyId: string;
    /** Period the counter belongs to ("2026", "2026-12", "all"). */
    periodKey: string | null;
    /** Series the reservation was drawn from; null = the default sequence. */
    seriesRef: string | null;
    /**
     * The server's name of this very reservation; sent back with the
     * confirmation, so that a late one cannot land on a later reservation of
     * the same document id. Absent from an older server.
     */
    reservationKey?: string;
};

/**
 * A non-default series of the document (a Bitcoin series). It gets its own
 * counter on the server, keyed by the local series id; format and reset
 * period keep the server's period reset in step with the local series.
 */
export type AllocatorSeries = {
    ref: string;
    format: string;
    resetPeriod: string;
    /**
     * "bitcoin" for a Bitcoin series. The server keeps it with the counter
     * and refuses an e-faktura send of a document numbered there.
     */
    purpose?: string | null;
};

export type AllocatorReserveResult =
    | { ok: true; value: AllocatorReservation }
    | {
        ok: false;
        error: "issue_requires_online" | "reserve_failed" | "company_limit" | "series_changed_after_reservation"
            | "series_purpose_conflict";
    };

type BridgeCompanyRow = {
    id: string;
    legal_name: string;
    registration_number?: string | null;
};

export function isNetworkError(error: unknown): boolean {
    return typeof error === "object" && error !== null && !("response" in error && (error as { response?: unknown }).response);
}

/**
 * The server enforces the plan's company limit at bridge-company creation
 * (EnsureCompanyLimit, 403 code "company_limit") - in local-first mode the
 * client-side company count can exceed the server limit, so the first issue
 * for an over-limit company trips it here.
 */
export function isCompanyLimitError(error: unknown): boolean {
    if (typeof error !== "object" || error === null) return false;
    const response = (error as { response?: { status?: number; data?: { code?: string } } }).response;
    return response?.status === 403 && response?.data?.code === "company_limit";
}

/**
 * Deterministic identity match: rows are sorted by id (UUIDv7, so oldest
 * first) before matching, giving every client the SAME canonical row even
 * when a concurrent first issue produced duplicate bridge companies.
 */
function canonicalIdentityMatch(
    rows: BridgeCompanyRow[],
    identity: AllocatorIdentity,
): BridgeCompanyRow | null {
    const sorted = [...rows].sort((a, b) => (a.id < b.id ? -1 : a.id > b.id ? 1 : 0));
    return matchCompanyByIdentity(sorted, {
        legal_name: identity.legal_name ?? "",
        registration_number: identity.registration_number ?? null,
    });
}

/**
 * Resolves the server bridge company for this identity, creating a minimal
 * identity-only row when none exists yet. The bridge company carries no
 * document content - it anchors ownership, plan gating and number series.
 *
 * The server has no atomic resolve-or-create, so two concurrent first
 * issues can both create a row; the post-create re-list converges both
 * clients on the canonical (oldest) match, keeping all reservations in one
 * sequence. A losing duplicate stays behind empty and harmless. Optional caller
 * controls bound only bridge HTTP; number issuance keeps its existing defaults.
 */
export async function resolveOrCreateBridgeCompanyId(
    identity: AllocatorIdentity,
    requestOptions?: BridgeCompanyRequestOptions,
): Promise<string | null> {
    if (identity.bridge_company_id) {
        return identity.bridge_company_id;
    }
    if (!identity.legal_name) {
        return null;
    }
    /** Re-read the remaining caller budget for the initial list and post-create convergence. */
    const list = () => requestOptions
        ? invoicingApi.companies.list<BridgeCompanyRow>(requestOptions())
        : invoicingApi.companies.list<BridgeCompanyRow>();
    const rows = await list();
    const found = canonicalIdentityMatch(rows, identity);
    if (found) {
        return found.id;
    }
    const payload = {
        legal_name: identity.legal_name,
        registration_number: identity.registration_number ?? null,
        // Server-side validation requires a jurisdiction on create.
        jurisdiction: identity.jurisdiction || "eu_other",
        ...(identity.country ? { country: identity.country } : {}),
        ...(identity.default_currency ? { default_currency: identity.default_currency } : {}),
    };
    const created = requestOptions
        ? await invoicingApi.companies.create<BridgeCompanyRow>(payload, requestOptions())
        : await invoicingApi.companies.create<BridgeCompanyRow>(payload);
    const converged = canonicalIdentityMatch(
        await list(),
        identity,
    );
    return converged?.id ?? created?.id ?? null;
}

/**
 * Reserves the next document number for an issue attempt. Idempotent per
 * issueRequestId (the Evolu document id): a retried call - e.g. after an
 * interrupted issue - returns the SAME number instead of burning a new one.
 */
export async function reserveIssueNumber(
    identity: AllocatorIdentity,
    documentType: string,
    issueRequestId: string,
    localHighCounter?: number,
    periodDate: Date = new Date(),
    series?: AllocatorSeries | null,
): Promise<AllocatorReserveResult> {
    if (typeof navigator !== "undefined" && navigator.onLine === false) {
        return { ok: false, error: "issue_requires_online" };
    }

    try {
        const bridgeCompanyId = await resolveOrCreateBridgeCompanyId(identity);
        if (!bridgeCompanyId) {
            return { ok: false, error: "reserve_failed" };
        }

        const body: Record<string, string | number> = {
            document_type: documentType,
            issue_request_id: issueRequestId,
        };
        if (localHighCounter != null && localHighCounter > 0) {
            body.local_high_counter = localHighCounter;
        }
        // The client's calendar decides the period around midnight UTC -
        // the number is formatted with this date, so the counter must be
        // drawn from the same year / month (server accepts +-1 day).
        body.period_date = localIsoDate(periodDate);
        if (series) {
            body.series_ref = series.ref;
            body.series_format = series.format;
            body.series_reset_period = series.resetPeriod;
            if (series.purpose) body.series_purpose = series.purpose;
        }
        const data = await invoicingApi.numberAllocator.reserve<{
            number?: string;
            counter?: number;
            status?: string;
            period_key?: string | null;
            series_ref?: string | null;
            reservation_key?: string | null;
        }>(bridgeCompanyId, body);

        if (!data?.number || data.counter == null) {
            return { ok: false, error: "reserve_failed" };
        }
        // The reservation is idempotent per document: a draft whose issue was
        // interrupted and whose series was switched afterwards got its FIRST
        // reservation back from a server that did not refuse the request
        // itself yet - a counter of the other series. Formatting it
        // with this series would duplicate or skip a number there. A server
        // that does not know series_ref answers without the field: also a
        // counter of the default sequence, never to be used for this series.
        //
        // The first reservation is NOT released here to reserve afresh, even
        // while it is unconfirmed: confirmation is best-effort, so another
        // device may already have issued the document under that number, and
        // freeing it would hand the number out twice. A gap in the other
        // series (when the draft is abandoned) is the lesser harm.
        const reservedSeriesRef = data.series_ref ?? null;
        if (reservedSeriesRef !== (series?.ref ?? null)) {
            return { ok: false, error: "series_changed_after_reservation" };
        }
        return {
            ok: true,
            value: {
                number: data.number,
                counter: data.counter,
                status: data.status ?? "reserved",
                bridgeCompanyId,
                periodKey: data.period_key ?? null,
                seriesRef: reservedSeriesRef,
                ...(data.reservation_key ? { reservationKey: data.reservation_key } : {}),
            },
        };
    } catch (error: unknown) {
        if (isCompanyLimitError(error)) {
            return { ok: false, error: "company_limit" };
        }
        // The sequence of this series holds Bitcoin documents on the server
        // and the series is ordinary here: no number is handed out.
        const response = (error as { response?: { status?: number; data?: { errors?: Record<string, unknown> } } })?.response;
        if (response?.status === 422 && response.data?.errors?.series_purpose) {
            return { ok: false, error: "series_purpose_conflict" };
        }
        // The draft already holds a number of another series (its issue was
        // interrupted, the series switched afterwards). The server refuses
        // it itself; the check of the answer above stays for an older one.
        if (response?.status === 422 && response.data?.errors?.series_changed) {
            return { ok: false, error: "series_changed_after_reservation" };
        }
        return { ok: false, error: isNetworkError(error) ? "issue_requires_online" : "reserve_failed" };
    }
}

// Re-exported for existing importers; implementation moved to the shared util.
export { sha256Hex } from "@/utils/sha256";

/**
 * Confirms a reservation after the issued snapshot is persisted locally.
 * Best-effort: the document is already issued; an unconfirmed reservation
 * only stays "reserved" on the server and can be confirmed on a later retry.
 */
export async function confirmIssueNumber(
    bridgeCompanyId: string,
    documentType: string,
    issueRequestId: string,
    snapshotPayloadJson?: string | null,
    snapshotFormatVersion?: string | null,
    /**
     * The number the document was saved under. It is formatted here, with the
     * local series format, and can differ from the rendering the server
     * stored at the reservation. Sent for a non-default series only - the
     * server keeps it there and has no use for it elsewhere.
     */
    issuedNumber?: string | null,
    /** The reservation the document was issued with (reserve answer). */
    reservationKey?: string | null,
): Promise<void> {
    try {
        const hash = snapshotPayloadJson ? await sha256Hex(snapshotPayloadJson) : null;
        await invoicingApi.numberAllocator.confirm(bridgeCompanyId, {
            document_type: documentType,
            issue_request_id: issueRequestId,
            ...(hash ? { snapshot_hash: hash } : {}),
            ...(snapshotFormatVersion ? { snapshot_format_version: snapshotFormatVersion } : {}),
            ...(issuedNumber ? { number: issuedNumber } : {}),
            ...(reservationKey ? { reservation_key: reservationKey } : {}),
        });
    } catch (error) {
        if (import.meta.env.DEV) {
            console.warn(
                "[invoicing] number reservation confirm failed:",
                error instanceof Error ? error.message : error,
            );
        }
    }
}
