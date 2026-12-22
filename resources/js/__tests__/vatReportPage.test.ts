import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import type { VatSummary } from '../evolu/vatReport';

const state = vi.hoisted(() => ({
    loading: false,
    summary: null as VatSummary | null,
    hasBitcoinSeries: false,
    scopes: [] as unknown[],
}));

vi.mock('vue-router', () => ({
    useRoute: () => ({ params: { companyId: 'company-1' } }),
}));

vi.mock('vue-i18n', () => ({
    useI18n: () => ({ t: (key: string) => key, locale: { value: 'en' } }),
}));

// Avoid pulling in evolu/client (real Evolu instance) via the CSV helper
// and the heavy invoicing shell/header components.
vi.mock('../evolu/documentBulkLocal', () => ({
    downloadCsvBlob: vi.fn(),
}));
vi.mock('../components/invoicing/InvoicingPageShell.vue', () => ({
    default: { name: 'InvoicingPageShell', template: '<div><slot name="actions" /><slot /></div>' },
}));
vi.mock('../components/invoicing/InvoicingAppHeader.vue', () => ({
    default: { name: 'InvoicingAppHeader', template: '<div />' },
}));

vi.mock('../composables/useVatReport', () => ({
    useVatReport: (_companyId: unknown, options?: { seriesScope?: { value: string } }) => {
        state.scopes.push(options?.seriesScope);
        return {
            loading: ref(state.loading),
            loadError: ref(false),
            period: ref({ preset: 'this_year', customFrom: '', customTo: '' }),
            summary: ref(state.summary),
            hasBitcoinSeries: ref(state.hasBitcoinSeries),
        };
    },
}));

// The report page pulls the period preset labels only; keep the real module.
async function mountPage() {
    const { default: VatReport } = await import('../pages/invoicing/VatReport.vue');
    return mount(VatReport, {
        global: {
            stubs: {
                InvoicingPageShell: { template: '<div><slot name="actions" /><slot /></div>' },
                InvoicingAppHeader: true,
            },
        },
    });
}

const summaryFixture: VatSummary = {
    from: '2026-01-01',
    to: '2026-12-31',
    leftOutDocuments: 0,
    byCurrency: [
        {
            currency: 'EUR',
            documentCount: 3,
            turnover: 346,
            base: 300,
            vat: 46,
            byRate: [
                { rate: 0, base: 100, vat: 0, gross: 100 },
                { rate: 23, base: 200, vat: 46, gross: 246 },
            ],
        },
    ],
};

describe('VatReport page', () => {
    beforeEach(() => {
        state.loading = false;
        state.summary = summaryFixture;
        state.hasBitcoinSeries = false;
        state.scopes.length = 0;
    });

    it('renders per-rate rows and per-currency totals', async () => {
        const wrapper = await mountPage();
        const text = wrapper.text();

        expect(text).toContain('EUR');
        expect(text).toContain('23%');
        expect(text).toContain('246.00'); // 23% gross
        expect(text).toContain('300.00'); // net base total
        expect(text).toContain('46.00'); // vat total
        expect(wrapper.find('table').exists()).toBe(true);
    });

    it('shows the empty state when no documents fall in the period', async () => {
        state.summary = { from: '2026-01-01', to: '2026-12-31', byCurrency: [], leftOutDocuments: 0 };
        const wrapper = await mountPage();

        expect(wrapper.text()).toContain('invoicing.vat_report_empty');
        expect(wrapper.find('table').exists()).toBe(false);
    });

    it('offers no series view to a company without a Bitcoin series', async () => {
        const wrapper = await mountPage();

        expect(wrapper.find('[data-testid="vat-report-series"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="vat-report-left-out"]').exists()).toBe(false);
    });

    it('starts without the Bitcoin series, says how many documents that leaves out and lets the user widen it', async () => {
        state.hasBitcoinSeries = true;
        state.summary = { ...summaryFixture, leftOutDocuments: 2 };
        const wrapper = await mountPage();

        const scope = state.scopes.at(-1) as { value: string };
        expect(scope.value).toBe('ordinary');
        const select = wrapper.get('[data-testid="vat-report-series"]');
        expect((select.element as HTMLSelectElement).value).toBe('ordinary');
        expect(wrapper.get('[data-testid="vat-report-left-out"]').text()).toBe('invoicing.vat_report_series_left_out');

        await select.setValue('all');
        expect(scope.value).toBe('all');
        expect(wrapper.find('[data-testid="vat-report-left-out"]').exists()).toBe(false);
    });

    it('keeps the note also when the narrowed period is empty', async () => {
        state.hasBitcoinSeries = true;
        state.summary = { from: '2026-01-01', to: '2026-12-31', byCurrency: [], leftOutDocuments: 1 };
        const wrapper = await mountPage();

        expect(wrapper.text()).toContain('invoicing.vat_report_empty');
        expect(wrapper.find('[data-testid="vat-report-left-out"]').exists()).toBe(true);
    });
});
