import { afterEach, describe, expect, it, vi } from "vitest";

type ApiMocks = {
    list: ReturnType<typeof vi.fn>;
    create: ReturnType<typeof vi.fn>;
    reserve: ReturnType<typeof vi.fn>;
    confirm: ReturnType<typeof vi.fn>;
    release: ReturnType<typeof vi.fn>;
};

async function loadBridge(mocks: Partial<ApiMocks> = {}) {
    vi.resetModules();
    const api: ApiMocks = {
        list: mocks.list ?? vi.fn().mockResolvedValue([]),
        create: mocks.create ?? vi.fn(),
        reserve: mocks.reserve ?? vi.fn(),
        confirm: mocks.confirm ?? vi.fn().mockResolvedValue({}),
        release: mocks.release ?? vi.fn().mockResolvedValue({ released: false }),
    };
    vi.doMock("@/services/api", () => ({
        invoicingApi: {
            companies: { list: api.list, create: api.create },
            numberAllocator: { reserve: api.reserve, confirm: api.confirm, release: api.release },
        },
        default: {},
    }));
    const bridge = await import("@/evolu/numberAllocatorBridge");
    return { bridge, api };
}

afterEach(() => {
    vi.doUnmock("@/services/api");
    vi.unstubAllGlobals();
});

const identity = { legal_name: "ACME s.r.o.", registration_number: "12345678" };

describe("reserveIssueNumber", () => {
    it("reserves via the identity-matched bridge company", async () => {
        const { bridge, api } = await loadBridge({
            list: vi.fn().mockResolvedValue([
                { id: "co-1", legal_name: "ACME s.r.o.", registration_number: "12345678" },
            ]),
            reserve: vi.fn().mockResolvedValue({ number: "20260071", counter: 71, status: "reserved" }),
        });

        const result = await bridge.reserveIssueNumber(
            identity,
            "invoice",
            "doc-request-0001",
            70,
            new Date(2027, 0, 1, 0, 30),
        );

        expect(result).toEqual({
            ok: true,
            value: {
                number: "20260071",
                counter: 71,
                status: "reserved",
                bridgeCompanyId: "co-1",
                periodKey: null,
                seriesRef: null,
            },
        });
        expect(api.create).not.toHaveBeenCalled();
        expect(api.reserve).toHaveBeenCalledWith("co-1", {
            document_type: "invoice",
            issue_request_id: "doc-request-0001",
            local_high_counter: 70,
            // The LOCAL calendar date decides the period (server runs UTC).
            period_date: "2027-01-01",
        });
    });

    it("reserves in a non-default series by its local series id", async () => {
        const { bridge, api } = await loadBridge({
            list: vi.fn().mockResolvedValue([
                { id: "co-1", legal_name: "ACME s.r.o.", registration_number: "12345678" },
            ]),
            reserve: vi.fn().mockResolvedValue({
                number: "XBT20270003",
                counter: 3,
                status: "reserved",
                series_ref: "series-bitcoin-1",
            }),
        });

        const result = await bridge.reserveIssueNumber(
            identity,
            "invoice",
            "doc-request-0101",
            2,
            new Date(2027, 0, 1, 0, 30),
            { ref: "series-bitcoin-1", format: "XBTYYYYNNNN", resetPeriod: "yearly", purpose: "bitcoin" },
        );

        expect(result.ok).toBe(true);
        if (result.ok) {
            expect(result.value.counter).toBe(3);
            expect(result.value.seriesRef).toBe("series-bitcoin-1");
        }
        expect(api.reserve).toHaveBeenCalledWith("co-1", {
            document_type: "invoice",
            issue_request_id: "doc-request-0101",
            local_high_counter: 2,
            period_date: "2027-01-01",
            series_ref: "series-bitcoin-1",
            series_format: "XBTYYYYNNNN",
            series_reset_period: "yearly",
            series_purpose: "bitcoin",
        });
    });

    it("refuses a counter that was reserved in another series", async () => {
        const list = vi.fn().mockResolvedValue([
            { id: "co-1", legal_name: "ACME s.r.o.", registration_number: "12345678" },
        ]);
        const bitcoin = { ref: "series-bitcoin-1", format: "XBTYYYYNNNN", resetPeriod: "yearly" as const };

        // Issue interrupted in the default series, then switched to Bitcoin:
        // the idempotent retry returns the default-series counter.
        const switched = await loadBridge({
            list,
            reserve: vi.fn().mockResolvedValue({ number: "20270071", counter: 71, series_ref: null }),
        });
        expect(await switched.bridge.reserveIssueNumber(identity, "invoice", "doc-request-0102", 0, undefined, bitcoin))
            .toEqual({ ok: false, error: "series_changed_after_reservation" });

        // A server that does not know series_ref yet answers without it.
        const oldServer = await loadBridge({
            list,
            reserve: vi.fn().mockResolvedValue({ number: "20270072", counter: 72 }),
        });
        expect(await oldServer.bridge.reserveIssueNumber(identity, "invoice", "doc-request-0103", 0, undefined, bitcoin))
            .toEqual({ ok: false, error: "series_changed_after_reservation" });

        // The other direction: reserved in the Bitcoin series, issued as ordinary.
        const switchedBack = await loadBridge({
            list,
            reserve: vi.fn().mockResolvedValue({ number: "XBT20270001", counter: 1, series_ref: "series-bitcoin-1" }),
        });
        expect(await switchedBack.bridge.reserveIssueNumber(identity, "invoice", "doc-request-0104"))
            .toEqual({ ok: false, error: "series_changed_after_reservation" });
    });

    it("never frees the first reservation to reserve in the other series, confirmed or not", async () => {
        const bitcoin = { ref: "series-bitcoin-1", format: "XBTYYYYNNNN", resetPeriod: "yearly" as const };
        const list = vi.fn().mockResolvedValue([{ id: "co-1", legal_name: "ACME s.r.o.", registration_number: "12345678" }]);

        // An unconfirmed reservation may already be a document on another
        // device (confirmation is best-effort) - its number is not reused.
        for (const status of ["reserved", "confirmed"]) {
            const { bridge, api } = await loadBridge({
                list,
                reserve: vi.fn().mockResolvedValue({ number: "20270071", counter: 71, status, series_ref: null }),
            });
            expect(await bridge.reserveIssueNumber(identity, "invoice", "doc-request-0201", 0, undefined, bitcoin))
                .toEqual({ ok: false, error: "series_changed_after_reservation" });
            expect(api.reserve).toHaveBeenCalledTimes(1);
            expect(api.release).not.toHaveBeenCalled();
        }
    });

    it("reports a series the server knows as Bitcoin when an ordinary number is asked from it", async () => {
        const conflict = Object.assign(new Error("422"), {
            response: { status: 422, data: { errors: { series_purpose: ["This number series holds Bitcoin documents."] } } },
        });
        const { bridge } = await loadBridge({
            list: vi.fn().mockResolvedValue([{ id: "co-1", legal_name: "ACME s.r.o.", registration_number: "12345678" }]),
            reserve: vi.fn().mockRejectedValue(conflict),
        });

        expect(await bridge.reserveIssueNumber(identity, "invoice", "doc-request-0204", 0, undefined, {
            ref: "series-once-bitcoin", format: "XBTYYYYNNNN", resetPeriod: "yearly",
        })).toEqual({ ok: false, error: "series_purpose_conflict" });
    });

    it("reports a draft the server refuses because its number is of another series", async () => {
        const refused = Object.assign(new Error("422"), {
            response: { status: 422, data: { errors: { series_changed: ["A number was already reserved in another series."] } } },
        });
        const { bridge, api } = await loadBridge({
            list: vi.fn().mockResolvedValue([{ id: "co-1", legal_name: "ACME s.r.o.", registration_number: "12345678" }]),
            reserve: vi.fn().mockRejectedValue(refused),
        });

        expect(await bridge.reserveIssueNumber(identity, "invoice", "doc-request-0205"))
            .toEqual({ ok: false, error: "series_changed_after_reservation" });
        expect(api.release).not.toHaveBeenCalled();
    });

    it("creates a minimal identity-only bridge company when none matches", async () => {
        const { bridge, api } = await loadBridge({
            list: vi.fn().mockResolvedValue([]),
            create: vi.fn().mockResolvedValue({ id: "co-new" }),
            reserve: vi.fn().mockResolvedValue({ number: "20260001", counter: 1 }),
        });

        const result = await bridge.reserveIssueNumber(
            { ...identity, jurisdiction: "eu_sk", country: "SK", default_currency: "EUR" },
            "invoice",
            "doc-request-0002",
        );

        expect(api.create).toHaveBeenCalledWith({
            legal_name: "ACME s.r.o.",
            registration_number: "12345678",
            jurisdiction: "eu_sk",
            country: "SK",
            default_currency: "EUR",
        });
        expect(result.ok).toBe(true);
        if (result.ok) expect(result.value.bridgeCompanyId).toBe("co-new");
    });

    it("converges on the canonical (oldest) bridge company after a concurrent create race", async () => {
        // First list: empty (we create). Re-list after create: a concurrent
        // client's row (older id) AND ours exist - both clients must settle
        // on the older row so all reservations share one sequence.
        const list = vi
            .fn()
            .mockResolvedValueOnce([])
            .mockResolvedValueOnce([
                { id: "co-b-ours", legal_name: "ACME s.r.o.", registration_number: "12345678" },
                { id: "co-a-racer", legal_name: "ACME s.r.o.", registration_number: "12345678" },
            ]);
        const { bridge, api } = await loadBridge({
            list,
            create: vi.fn().mockResolvedValue({ id: "co-b-ours" }),
            reserve: vi.fn().mockResolvedValue({ number: "20260001", counter: 1 }),
        });

        const result = await bridge.reserveIssueNumber(identity, "invoice", "doc-request-0009");

        expect(result.ok).toBe(true);
        if (result.ok) expect(result.value.bridgeCompanyId).toBe("co-a-racer");
        expect(api.reserve).toHaveBeenCalledWith("co-a-racer", expect.any(Object));
    });

    it("requires being online - no server call, no local fallback number", async () => {
        const { bridge, api } = await loadBridge();
        vi.stubGlobal("navigator", { onLine: false });

        const result = await bridge.reserveIssueNumber(identity, "invoice", "doc-request-0003");

        expect(result).toEqual({ ok: false, error: "issue_requires_online" });
        expect(api.list).not.toHaveBeenCalled();
        expect(api.reserve).not.toHaveBeenCalled();
    });

    it("maps a network failure to issue_requires_online and an HTTP error to reserve_failed", async () => {
        const networkError = Object.assign(new Error("Network Error"), {});
        const { bridge: offlineBridge } = await loadBridge({
            list: vi.fn().mockRejectedValue(networkError),
        });
        expect(await offlineBridge.reserveIssueNumber(identity, "invoice", "doc-request-0004")).toEqual({
            ok: false,
            error: "issue_requires_online",
        });

        const httpError = Object.assign(new Error("422"), { response: { status: 422 } });
        const { bridge: failBridge } = await loadBridge({
            list: vi.fn().mockResolvedValue([{ id: "co-1", legal_name: "ACME s.r.o.", registration_number: "12345678" }]),
            reserve: vi.fn().mockRejectedValue(httpError),
        });
        expect(await failBridge.reserveIssueNumber(identity, "invoice", "doc-request-0005")).toEqual({
            ok: false,
            error: "reserve_failed",
        });
    });

    it("maps the server company-limit 403 to company_limit (local-first over-limit backstop)", async () => {
        const limitError = Object.assign(new Error("403"), {
            response: { status: 403, data: { code: "company_limit", max_allowed: 2 } },
        });
        const { bridge } = await loadBridge({
            list: vi.fn().mockResolvedValue([]),
            create: vi.fn().mockRejectedValue(limitError),
        });
        expect(await bridge.reserveIssueNumber(identity, "invoice", "doc-request-0007")).toEqual({
            ok: false,
            error: "company_limit",
        });
    });

    it("fails without a legal name (no bridge identity to allocate under)", async () => {
        const { bridge, api } = await loadBridge();
        const result = await bridge.reserveIssueNumber({ legal_name: null }, "invoice", "doc-request-0006");
        expect(result).toEqual({ ok: false, error: "reserve_failed" });
        expect(api.reserve).not.toHaveBeenCalled();
    });
});

describe("reserveIssueNumber create defaults", () => {
    it("defaults the required jurisdiction when the local company has none", async () => {
        const { bridge, api } = await loadBridge({
            list: vi.fn().mockResolvedValue([]),
            create: vi.fn().mockResolvedValue({ id: "co-new" }),
            reserve: vi.fn().mockResolvedValue({ number: "20260001", counter: 1 }),
        });

        await bridge.reserveIssueNumber(identity, "invoice", "doc-request-0010");

        expect(api.create).toHaveBeenCalledWith({
            legal_name: "ACME s.r.o.",
            registration_number: "12345678",
            jurisdiction: "eu_other",
        });
    });
});

describe("sha256Hex", () => {
    it("computes the standard SHA-256 hex digest", async () => {
        const { bridge } = await loadBridge();
        expect(await bridge.sha256Hex("abc")).toBe(
            "ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad",
        );
    });
});

describe("confirmIssueNumber", () => {
    it("sends the snapshot hash and format version", async () => {
        const { bridge, api } = await loadBridge();

        await bridge.confirmIssueNumber("co-1", "invoice", "doc-request-0007", "abc", "1");

        expect(api.confirm).toHaveBeenCalledWith("co-1", {
            document_type: "invoice",
            issue_request_id: "doc-request-0007",
            snapshot_hash: "ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad",
            snapshot_format_version: "1",
        });
    });

    it("sends the number the document was saved under when given", async () => {
        const { bridge, api } = await loadBridge();

        await bridge.confirmIssueNumber("co-1", "invoice", "doc-request-0009", null, null, "XBT20260001");

        expect(api.confirm).toHaveBeenCalledWith("co-1", {
            document_type: "invoice",
            issue_request_id: "doc-request-0009",
            number: "XBT20260001",
        });
    });

    it("hands the reservation key of the answer back with the confirmation", async () => {
        const { bridge, api } = await loadBridge({
            list: vi.fn().mockResolvedValue([{ id: "co-1", legal_name: "ACME s.r.o.", registration_number: "12345678" }]),
            reserve: vi.fn().mockResolvedValue({ number: "20260001", counter: 1, reservation_key: "key-of-this-reservation" }),
        });

        const reserved = await bridge.reserveIssueNumber(identity, "invoice", "doc-request-0010");
        expect(reserved.ok && reserved.value.reservationKey).toBe("key-of-this-reservation");

        await bridge.confirmIssueNumber("co-1", "invoice", "doc-request-0010", null, null, null, "key-of-this-reservation");
        expect(api.confirm).toHaveBeenCalledWith("co-1", {
            document_type: "invoice",
            issue_request_id: "doc-request-0010",
            reservation_key: "key-of-this-reservation",
        });
    });

    it("swallows confirm failures (best-effort)", async () => {
        const { bridge } = await loadBridge({
            confirm: vi.fn().mockRejectedValue(new Error("boom")),
        });
        await expect(
            bridge.confirmIssueNumber("co-1", "invoice", "doc-request-0008"),
        ).resolves.toBeUndefined();
    });
});
