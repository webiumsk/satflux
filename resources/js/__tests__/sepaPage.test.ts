import { describe, expect, it, vi, beforeEach } from "vitest";
import { mount, flushPromises } from "@vue/test-utils";
import { ref } from "vue";

const apiMock = vi.hoisted(() => ({
    get: vi.fn(),
    put: vi.fn(),
    post: vi.fn(),
    delete: vi.fn(),
}));

vi.mock("../services/api", () => ({ default: apiMock }));
vi.mock("vue-i18n", () => ({
    useI18n: () => ({ t: (key: string) => key, locale: { value: "en" } }),
}));
vi.mock("../composables/useStorePageShell", () => ({
    useStorePageShell: () => ({
        storeId: ref("store-1"),
        store: ref({ id: "store-1", name: "Test store" }),
        error: ref(""),
        loadStore: vi.fn(),
        goSettings: vi.fn(),
        goSection: vi.fn(),
    }),
}));
vi.mock("../store/apps", () => ({ useAppsStore: () => ({ apps: [] }) }));
vi.mock("../store/flash", () => ({
    useFlashStore: () => ({ success: vi.fn(), error: vi.fn() }),
}));

const baseSettings = {
    configured: true,
    enabled: true,
    countryProfile: "SK",
    iban: "SK6807200002891987426353",
    beneficiary: "My Company s.r.o.",
    bic: null,
    message: null,
    confirmationBackend: "manual",
    skQrVariant: "bysquare",
    amountTolerance: 0,
    nopEnvironment: "INT",
    nopCertSet: true,
    fioTokenSet: false,
    checkoutConfirmEnabled: true,
    nopVatsk: "VATSK-1234567890",
    nopPokladnica: "88812345678900001",
};

let settings = { ...baseSettings };
let nopHistoryStatus: "found" | "not_found" | "invalid_id" | "unavailable" = "found";

function primeApi({
    available = true,
    overrides = {} as Record<string, unknown>,
    nopStatus = "found" as typeof nopHistoryStatus,
} = {}) {
    settings = { ...baseSettings, ...overrides };
    nopHistoryStatus = nopStatus;
    apiMock.get.mockImplementation((url: string) => {
        if (url.includes("/sepa/status")) {
            return Promise.resolve({ data: { data: { available } } });
        }
        if (url.includes("/sepa/settings")) {
            return Promise.resolve({ data: { data: settings } });
        }
        if (url.includes("/nop-history")) {
            return Promise.resolve({
                data: {
                    data: {
                        reference: "QR-ab29e346f1d841c8a95a63d857490818",
                        status: nopHistoryStatus,
                        environment: "PROD",
                        message: nopHistoryStatus === "unavailable" ? "NOP rate limit reached" : null,
                        createdAt: nopHistoryStatus === "found" ? "2026-09-16T08:00:00+00:00" : null,
                        indexedAt: nopHistoryStatus === "found" ? "2026-09-16T08:01:10+00:00" : null,
                        matchedAt: null,
                        publishedAt: null,
                        receivedAt: null,
                        organizationName: nopHistoryStatus === "found" ? "Kaviaren s.r.o." : null,
                        amount: nopHistoryStatus === "found" ? 12.5 : null,
                        currency: nopHistoryStatus === "found" ? "EUR" : null,
                    },
                },
            });
        }
        if (url.includes("/sepa/payment-requests")) {
            return Promise.resolve({
                data: {
                    data: [
                        {
                            reference: "QR-ab29e346f1d841c8a95a63d857490818",
                            invoiceId: "inv-1",
                            state: "PENDING",
                            amountDue: 12.5,
                            currency: "EUR",
                            createdAt: "2026-07-31T10:00:00+00:00",
                            reviewReason: null,
                        },
                    ],
                },
            });
        }
        return Promise.reject(new Error(`unexpected GET ${url}`));
    });
}

async function mountPage() {
    const { default: Sepa } = await import("../pages/stores/Sepa.vue");
    const wrapper = mount(Sepa, {
        global: {
            stubs: {
                RafflesPageLayout: { template: "<div><slot /></div>" },
                // The shared footer's optional /version fetch is outside SEPA request counts.
                AppFooter: { template: "<footer />" },
            },
        },
    });
    await flushPromises();
    return wrapper;
}

describe("Sepa store page", () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it("loads settings and maps them into the form", async () => {
        primeApi();
        const wrapper = await mountPage();

        const iban = wrapper.find<HTMLInputElement>("#sepa-iban");
        expect(iban.element.value).toBe("SK6807200002891987426353");
        const variant = wrapper.find<HTMLSelectElement>("#sepa-variant");
        expect(variant.element.value).toBe("bysquare");
        const checkoutToggle = wrapper.find<HTMLInputElement>("#sepa-checkout-confirm");
        expect(checkoutToggle.exists()).toBe(true);
        expect(checkoutToggle.element.checked).toBe(true);
        expect(wrapper.text()).toContain("sepa.checkout_confirm_label");
    });

    it("shows only the section of the selected backend", async () => {
        primeApi(); // manual backend fixture
        const manual = await mountPage();
        expect(manual.find("#sepa-fio-token").exists()).toBe(false);
        expect(manual.find("#sepa-pfx").exists()).toBe(false);
        expect(manual.text()).not.toContain("sepa.test_title");
        expect(manual.text()).toContain("sepa.backend_manual_short");

        primeApi({ overrides: { confirmationBackend: "fio", fioTokenSet: true } });
        const fio = await mountPage();
        expect(fio.find("#sepa-fio-token").exists()).toBe(true);
        expect(fio.find("#sepa-pfx").exists()).toBe(false);
        expect(fio.text()).toContain("sepa.fio_token_stored");
        expect(fio.text()).toContain("sepa.test_title");

        primeApi({ overrides: { confirmationBackend: "nop-mqtt" } });
        const nop = await mountPage();
        expect(nop.find("#sepa-pfx").exists()).toBe(true);
        expect(nop.find("#sepa-fio-token").exists()).toBe(false);
        expect(nop.text()).toContain("VATSK-1234567890");
        expect(nop.text()).toContain("POKLADNICA-88812345678900001");

        // Legacy 0.8.x plugin without supportedBackends hides Revolut option
        expect(nop.find('option[value="revolut"]').exists()).toBe(false);

        // Plugin 0.9.x advertising revolut in supportedBackends renders Revolut section
        primeApi({
            overrides: {
                confirmationBackend: "revolut",
                supportedBackends: ["manual", "fio", "revolut", "nop-mqtt", "nop-rest"],
                revolutEnvironment: "SANDBOX",
                revolutApiKeySet: true,
                revolutSigningKeySet: true,
                revolutPublicKeyPem: "-----BEGIN PUBLIC KEY-----\nTEST\n-----END PUBLIC KEY-----",
                revolutWebhookRegistered: true,
                revolutWebhookUrl: "https://satflux.org/plugins/sepa-instant-qr/webhooks/revolut/tok",
            },
        });
        const revolut = await mountPage();
        expect(revolut.find('option[value="revolut"]').exists()).toBe(true);
        expect(revolut.find("#sepa-revolut-api-key").exists()).toBe(true);
        expect(revolut.find("#sepa-revolut-public-key").exists()).toBe(true);
        expect(revolut.text()).toContain("sepa.revolut_api_key_stored");
        expect(revolut.text()).toContain("sepa.revolut_webhook_active");
        expect(revolut.text()).toContain("https://satflux.org/plugins/sepa-instant-qr/webhooks/revolut/tok");
    });

    it("renders pending payment requests with a confirm action", async () => {
        primeApi();
        const wrapper = await mountPage();

        expect(wrapper.text()).toContain("QR-ab29e346f1d841c8a95a63d857490818");
        expect(wrapper.text()).toContain("sepa.mark_paid");
    });

    it("opens the public NOP timeline for a QR- request", async () => {
        primeApi();
        const wrapper = await mountPage();
        expect(wrapper.find('[data-testid="sepa-nop-history"]').exists()).toBe(false);

        const button = wrapper.findAll("button").find((b) => b.text() === "sepa.nop_history_button");
        expect(button).toBeDefined();
        await button!.trigger("click");
        await flushPromises();

        const modal = wrapper.find('[data-testid="sepa-nop-history"]');
        expect(modal.exists()).toBe(true);
        expect(modal.text()).toContain("sepa.nop_history_found");
        expect(modal.text()).toContain("sepa.nop_history_step_indexed");
        expect(modal.text()).toContain("sepa.nop_history_disclaimer");
        expect(apiMock.get).toHaveBeenCalledWith(
            "/stores/store-1/sepa/payment-requests/QR-ab29e346f1d841c8a95a63d857490818/nop-history",
        );
    });

    it("explains an unknown id instead of showing a timeline", async () => {
        primeApi({ nopStatus: "not_found" });
        const wrapper = await mountPage();

        const button = wrapper.findAll("button").find((b) => b.text() === "sepa.nop_history_button");
        await button!.trigger("click");
        await flushPromises();

        const modal = wrapper.find('[data-testid="sepa-nop-history"]');
        expect(modal.text()).toContain("sepa.nop_history_not_found");
        expect(modal.text()).not.toContain("sepa.nop_history_step_created");
    });

    it("shows the plugin-unavailable notice when the probe fails", async () => {
        primeApi({ available: false });
        const wrapper = await mountPage();

        expect(wrapper.text()).toContain("sepa.plugin_unavailable");
        expect(apiMock.get).toHaveBeenCalledTimes(1);
    });

    it("keeps unsaved Revolut selection when generating Ed25519 key and maps api_key 422 errors", async () => {
        primeApi({
            overrides: {
                confirmationBackend: "manual",
                supportedBackends: ["manual", "fio", "revolut", "nop-mqtt", "nop-rest"],
                revolutApiKeySet: false,
            },
        });
        apiMock.post.mockImplementation((url: string) => {
            if (url.includes("/revolut/signing-key/generate")) {
                return Promise.resolve({
                    data: {
                        data: {
                            ...settings,
                            confirmationBackend: "manual",
                            revolutSigningKeySet: true,
                            revolutPublicKeyPem: "-----BEGIN PUBLIC KEY-----\nNEW\n-----END PUBLIC KEY-----",
                        },
                    },
                });
            }
            if (url.includes("/revolut/credentials")) {
                return Promise.reject({
                    response: { status: 422, data: { errors: { api_key: ["API key is too short."] } } },
                });
            }
            return Promise.reject(new Error(`unexpected POST ${url}`));
        });

        const wrapper = await mountPage();
        await wrapper.find("#sepa-backend").setValue("revolut");
        await flushPromises();

        const genBtn = wrapper.findAll("button").find((b) => b.text() === "sepa.revolut_signing_generate");
        expect(genBtn).toBeDefined();
        await genBtn!.trigger("click");
        await flushPromises();

        // Still on Revolut section (not clobbered back to manual) with generated public key visible
        expect(wrapper.find<HTMLSelectElement>("#sepa-backend").element.value).toBe("revolut");
        expect(wrapper.find("#sepa-revolut-public-key").exists()).toBe(true);

        // Submitting a rejected api_key maps errors.api_key inline
        await wrapper.find("#sepa-revolut-api-key").setValue("bad");
        await wrapper.find("form").trigger("submit.prevent");
        await flushPromises();
        expect(wrapper.text()).toContain("API key is too short.");
    });

    it("renders Wise section when supported and maps api_token 422 errors inline", async () => {
        primeApi({
            overrides: {
                confirmationBackend: "manual",
                supportedBackends: ["manual", "fio", "revolut", "wise", "nop-mqtt", "nop-rest"],
                wiseApiTokenSet: false,
            },
        });
        apiMock.post.mockImplementation((url: string) => {
            if (url.includes("/wise/sca-key/generate")) {
                return Promise.resolve({
                    data: {
                        data: {
                            ...settings,
                            confirmationBackend: "manual",
                            wiseScaKeySet: true,
                            wiseScaPublicKeyPem: "-----BEGIN PUBLIC KEY-----\nWISE\n-----END PUBLIC KEY-----",
                        },
                    },
                });
            }
            if (url.includes("/wise/credentials")) {
                return Promise.reject({
                    response: { status: 422, data: { errors: { api_token: ["API token is too short."] } } },
                });
            }
            return Promise.reject(new Error(`unexpected POST ${url}`));
        });

        const wrapper = await mountPage();
        expect(wrapper.find('option[value="wise"]').exists()).toBe(true);
        await wrapper.find("#sepa-backend").setValue("wise");
        await flushPromises();

        const genBtn = wrapper.findAll("button").find((b) => b.text() === "sepa.wise_sca_generate");
        expect(genBtn).toBeDefined();
        await genBtn!.trigger("click");
        await flushPromises();

        expect(wrapper.find<HTMLSelectElement>("#sepa-backend").element.value).toBe("wise");
        expect(wrapper.find("#sepa-wise-sca-public-key").exists()).toBe(true);

        await wrapper.find("#sepa-wise-api-token").setValue("bad");
        await wrapper.find("form").trigger("submit.prevent");
        await flushPromises();
        expect(wrapper.text()).toContain("API token is too short.");
    });

    it("explains the two kinds of Wise token, with the warning, only in the Wise section", async () => {
        primeApi({
            overrides: {
                confirmationBackend: "wise",
                supportedBackends: ["manual", "fio", "revolut", "wise", "nop-mqtt", "nop-rest"],
                wiseApiTokenSet: false,
            },
        });
        const wrapper = await mountPage();

        const notice = wrapper.find('[data-testid="sepa-wise-token-notice"]');
        expect(notice.exists()).toBe(true);
        expect(notice.text()).toContain("sepa.wise_token_notice_readonly");
        expect(notice.text()).toContain("sepa.wise_token_notice_full");
        expect(notice.text()).toContain("sepa.wise_token_notice_warning");

        primeApi({ overrides: { confirmationBackend: "manual" } });
        const other = await mountPage();
        expect(other.find('[data-testid="sepa-wise-token-notice"]').exists()).toBe(false);
    });

    it("preserves auto-detected wiseProfileId after webhook registration on subsequent Save", async () => {
        primeApi({
            overrides: {
                confirmationBackend: "wise",
                supportedBackends: ["manual", "fio", "revolut", "wise", "nop-mqtt", "nop-rest"],
                wiseApiTokenSet: true,
                wiseProfileId: null,
                wiseWebhookRegistered: false,
            },
        });
        const postPayloads: Array<{ url: string; body: unknown }> = [];
        apiMock.post.mockImplementation((url: string, body: unknown) => {
            postPayloads.push({ url, body });
            if (url.includes("/wise/webhook/register")) {
                return Promise.resolve({
                    data: {
                        data: {
                            ...settings,
                            confirmationBackend: "wise",
                            wiseApiTokenSet: true,
                            wiseProfileId: 222,
                            wiseWebhookRegistered: true,
                            wiseWebhookUrl: "https://satflux.org/plugins/sepa-instant-qr/webhooks/wise/wtok",
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: settings } });
        });
        apiMock.put.mockResolvedValue({
            data: {
                data: {
                    ...settings,
                    confirmationBackend: "wise",
                    wiseApiTokenSet: true,
                    wiseProfileId: 222,
                    wiseWebhookRegistered: true,
                },
            },
        });

        const wrapper = await mountPage();
        const regBtn = wrapper.findAll("button").find((b) => b.text() === "sepa.wise_webhook_register");
        expect(regBtn).toBeDefined();
        await regBtn!.trigger("click");
        await flushPromises();

        expect(wrapper.find<HTMLInputElement>("#sepa-wise-profile-id").element.value).toBe("222");

        // Saving settings next must NOT call POST /wise/credentials with clear_profile_id
        await wrapper.find("form").trigger("submit.prevent");
        await flushPromises();
        expect(postPayloads.some((p) => p.url.includes("/wise/credentials"))).toBe(false);
        // ...and the Save itself must have gone through, with Wise still selected.
        const settingsPuts = apiMock.put.mock.calls.filter(([url]) => String(url).endsWith("/sepa/settings"));
        expect(settingsPuts).toHaveLength(1);
        expect(settingsPuts[0][1]).toMatchObject({ confirmation_backend: "wise" });
        expect(wrapper.find<HTMLInputElement>("#sepa-wise-profile-id").element.value).toBe("222");
    });
});
