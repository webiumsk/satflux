import { computed, ref, watch } from "vue";
import { useQuery } from "@evolu/vue";
import { useRoute } from "vue-router";
import { invoicingApi } from "@/services/api";
import { allCompaniesDetailQuery, useInvoicingEvolu } from "@/evolu/client";
import {
    companyBankAccountLabel,
    companyHasBankAccount,
    type EvoluCompanyRow,
} from "@/evolu/companyMap";
import { isInvoicingLocalFirst } from "@/evolu/flags";
import { useStoresStore } from "@/store/stores";

type CompanySummaryCache = {
    name: string;
    names: string[];
    hasBankAccount: boolean;
    bankAccountLabel: string;
    defaultCurrency: string;
};

const summaryByCompany = new Map<string, CompanySummaryCache>();
// Counts the invalidations of a company, so that an answer requested before one is recognised.
const invalidationsByCompany = new Map<string, number>();

/** Call after a company is saved: its cached names decide whether an estimated supplier is the own company. */
export function invalidateInvoicingCompanySummary(companyId: string) {
    summaryByCompany.delete(companyId);
    invalidationsByCompany.set(companyId, (invalidationsByCompany.get(companyId) ?? 0) + 1);
}

function resetSummaryState(
    companyName: { value: string },
    hasBankAccount: { value: boolean },
    bankAccountLabel: { value: string },
    defaultCurrency: { value: string },
    summaryLoaded: { value: boolean },
) {
    companyName.value = "";
    hasBankAccount.value = false;
    bankAccountLabel.value = "";
    defaultCurrency.value = "EUR";
    summaryLoaded.value = false;
}

function useServerInvoicingCompanySummary() {
    const route = useRoute();
    const companyId = computed(() => (route.params.companyId as string) || "");
    const companyName = ref("");
    // Legal and trade name, for comparing with a company printed on a document.
    const companyNames = ref<string[]>([]);
    const hasBankAccount = ref(false);
    const bankAccountLabel = ref("");
    const defaultCurrency = ref("EUR");
    const summaryLoaded = ref(false);
    // Per instance: a request of another component must not discard the answer to this one.
    let summaryRequestSeq = 0;

    async function loadSummary(id?: string) {
        const cid = id || companyId.value;
        const requestId = ++summaryRequestSeq;

        if (!cid) {
            resetSummaryState(companyName, hasBankAccount, bankAccountLabel, defaultCurrency, summaryLoaded);
            companyNames.value = [];
            return;
        }

        const cached = summaryByCompany.get(cid);
        if (cached) {
            if (requestId !== summaryRequestSeq) return;
            companyName.value = cached.name;
            companyNames.value = cached.names;
            hasBankAccount.value = cached.hasBankAccount;
            bankAccountLabel.value = cached.bankAccountLabel;
            defaultCurrency.value = cached.defaultCurrency;
            summaryLoaded.value = true;
            return;
        }

        // Until the answer arrives, the names of the previous company must not stand in for this one.
        companyNames.value = [];
        summaryLoaded.value = false;
        const invalidations = invalidationsByCompany.get(cid) ?? 0;
        try {
            const summary = await invoicingApi.companies.summary(cid);
            if (requestId !== summaryRequestSeq) return;
            // Saved meanwhile: the answer may predate the save, so it is neither shown nor cached.
            if (invalidations !== (invalidationsByCompany.get(cid) ?? 0)) return loadSummary(cid);

            const name = summary.trade_name || summary.legal_name || "";
            const bank = !!summary.has_bank_account;
            const label = summary.bank_account_label || "";
            const currency = summary.default_currency || "EUR";
            const names = [summary.legal_name, summary.trade_name].filter((value): value is string => !!value);
            const entry = { name, names, hasBankAccount: bank, bankAccountLabel: label, defaultCurrency: currency };
            summaryByCompany.set(cid, entry);
            companyName.value = name;
            companyNames.value = names;
            hasBankAccount.value = bank;
            bankAccountLabel.value = label;
            defaultCurrency.value = currency;
            summaryLoaded.value = true;
        } catch {
            if (requestId !== summaryRequestSeq) return;
            resetSummaryState(companyName, hasBankAccount, bankAccountLabel, defaultCurrency, summaryLoaded);
            companyNames.value = [];
        }
    }

    function invalidateSummary(id?: string) {
        invalidateInvoicingCompanySummary(id || companyId.value);
    }

    watch(companyId, (id) => void loadSummary(id || undefined), { immediate: true });

    return {
        companyId,
        companyName,
        companyNames,
        hasBankAccount,
        bankAccountLabel,
        defaultCurrency,
        summaryLoaded,
        loadSummary,
        invalidateSummary,
    };
}

function useLocalInvoicingCompanySummary() {
    const route = useRoute();
    const evolu = useInvoicingEvolu();
    const storesStore = useStoresStore();
    const companyId = computed(() => (route.params.companyId as string) || "");

    const detailPromise = evolu.loadQuery(allCompaniesDetailQuery);
    const companyRows = useQuery(allCompaniesDetailQuery, { promise: detailPromise });

    const summaryLoaded = ref(false);
    void detailPromise.finally(() => {
        summaryLoaded.value = true;
    });

    const companyName = computed(() => {
        const row = companyRows.value.find((c) => c.id === companyId.value);
        if (!row) return "";
        return row.tradeName || row.legalName || "";
    });

    const companyNames = computed(() => {
        const row = companyRows.value.find((c) => c.id === companyId.value);
        return [row?.legalName, row?.tradeName].filter((value): value is NonNullable<typeof value> => !!value).map(String);
    });

    const hasBankAccount = computed(() => {
        const row = companyRows.value.find((c) => c.id === companyId.value);
        return row ? companyHasBankAccount(row as EvoluCompanyRow) : false;
    });

    const bankAccountLabel = computed(() => {
        const row = companyRows.value.find((c) => c.id === companyId.value);
        return row ? companyBankAccountLabel(row as EvoluCompanyRow) : "";
    });

    const defaultCurrency = computed(() => {
        const row = companyRows.value.find((c) => c.id === companyId.value);
        return row?.defaultCurrency || "EUR";
    });

    async function loadSummary(id?: string) {
        void id;
        await evolu.loadQuery(allCompaniesDetailQuery);
        summaryLoaded.value = true;
    }

    function invalidateSummary(id?: string) {
        void id;
        void evolu.loadQuery(allCompaniesDetailQuery);
    }

    watch(
        companyId,
        () => {
            if (!storesStore.stores.length) {
                void storesStore.fetchStores();
            }
        },
        { immediate: true },
    );

    return {
        companyId,
        companyName,
        companyNames,
        hasBankAccount,
        bankAccountLabel,
        defaultCurrency,
        summaryLoaded,
        loadSummary,
        invalidateSummary,
    };
}

export function useInvoicingCompanySummary() {
    if (isInvoicingLocalFirst()) {
        return useLocalInvoicingCompanySummary();
    }
    return useServerInvoicingCompanySummary();
}
