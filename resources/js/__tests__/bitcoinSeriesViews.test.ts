import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { computed, reactive, ref } from 'vue';

const mocks = vi.hoisted(() => ({ rows: new Map<string, { value: unknown[] }>() }));

vi.mock('@evolu/vue', () => ({
    useQuery: (query: string) => mocks.rows.get(query) ?? { value: [] },
}));
vi.mock('@/evolu/client', () => ({
    allDocumentsQuery: 'documents',
    allDocumentLinesQuery: 'lines',
    allNumberSeriesQuery: 'series',
    allContactsQuery: 'contacts',
    useInvoicingEvolu: () => ({ loadQuery: () => Promise.resolve([]) }),
}));
vi.mock('@/evolu/flags', () => ({ isInvoicingLocalFirst: () => true }));
vi.mock('vue-i18n', async (load) => ({
    ...await load<typeof import('vue-i18n')>(),
    useI18n: () => ({ t: (key: string) => key }),
}));

import InvoicingDocumentFilterBar from '@/components/invoicing/InvoicingDocumentFilterBar.vue';
import { defaultAdvancedFilters } from '@/composables/useInvoicingDocumentListFilters';
import { defaultIssuePeriodState } from '@/composables/useInvoicingIssuePeriod';
import { useVatReport, type VatReportSeriesScope } from '@/composables/useVatReport';
import { useInvoicingContact } from '@/composables/useInvoicingContacts';
import { nextTick } from 'vue';
import { clearCompanyShares, setCompanyShare, type CompanyShareRole } from '@/evolu/companyShareRegistry';
import { hidesSeriesExcludedDocuments, withoutHiddenSeriesDocuments } from '@/evolu/seriesDocumentVisibility';
import type { EvoluDocumentRow } from '@/evolu/documentMap';
import { filterLocalDocumentRows } from '@/evolu/documentListFilters';
import { explicitSeriesRef, resolveBulkTargets } from '@/evolu/documentBulkLocal';

const COMPANY = 'company-1';

const series = [
    { id: 's-inv', companyId: COMPANY, documentType: 'invoice', isDefault: 1, purpose: null },
    { id: 's-btc', companyId: COMPANY, documentType: 'invoice', isDefault: 0, purpose: 'bitcoin' },
    { id: 's-cn', companyId: COMPANY, documentType: 'credit_note', isDefault: 1, purpose: null },
];

function doc(id: string, extra: Record<string, unknown> = {}): EvoluDocumentRow {
    return {
        id, companyId: COMPANY, documentType: 'invoice', status: 'issued', number: id, issueDate: '2026-03-10',
        currency: 'EUR', subtotal: '100', taxTotal: '23', total: '123', contactId: null, ...extra,
    } as unknown as EvoluDocumentRow;
}

const documents = [
    doc('INV1'),
    doc('XBT1', { numberSeriesId: 's-btc', subtotal: '200', taxTotal: '46', total: '246' }),
    // Credit note of the Bitcoin invoice, numbered in the ordinary credit-note series.
    doc('CN1', { documentType: 'credit_note', sourceDocumentId: 'XBT1', subtotal: '10', taxTotal: '2.30', total: '12.30' }),
];

describe('document list filter by number series', () => {
    const filter = (value: 'all' | 'bitcoin' | 'ordinary') =>
        filterLocalDocumentRows([...documents], { advanced: { ...defaultAdvancedFilters(), series: value }, series: series as never })
            .map((row) => row.id)
            .sort();

    it('shows only documents numbered in a Bitcoin series, or everything else', () => {
        expect(filter('all')).toEqual(['CN1', 'INV1', 'XBT1']);
        expect(filter('bitcoin')).toEqual(['XBT1']);
        expect(filter('ordinary')).toEqual(['CN1', 'INV1']);
    });

    it('combines with the other filters', () => {
        const rows = filterLocalDocumentRows([...documents, doc('XBT2', { numberSeriesId: 's-btc', status: 'paid' })], {
            statusFilter: 'paid',
            advanced: { ...defaultAdvancedFilters(), series: 'bitcoin' },
            series: series as never,
        });
        expect(rows.map((row) => row.id)).toEqual(['XBT2']);
    });
});

describe('Bitcoin chip in the document filter bar', () => {
    function mountBar(seriesFilter: 'all' | 'bitcoin', showSeriesFilter = true) {
        const advancedDraft = reactive({ ...defaultAdvancedFilters(), search: 'unsaved draft' });
        const wrapper = mount(InvoicingDocumentFilterBar, {
            props: {
                containerClass: '', statusFilters: [{ id: 'all', label: 'All' }], activeFilter: 'all',
                issuePeriod: reactive(defaultIssuePeriodState()), advancedDraft, hasActiveAdvanced: false,
                showSeriesFilter, seriesFilter,
            },
        });
        return { wrapper, advancedDraft };
    }

    it('is offered only when the company has a Bitcoin series', () => {
        expect(mountBar('all', false).wrapper.find('[data-testid="filter-bitcoin"]').exists()).toBe(false);
        expect(mountBar('all').wrapper.find('[data-testid="filter-bitcoin"]').exists()).toBe(true);
    });

    it('switches the Bitcoin filter on and off from the applied state', async () => {
        const off = mountBar('all');
        await off.wrapper.get('[data-testid="filter-bitcoin"]').trigger('click');
        expect(off.advancedDraft.series).toBe('bitcoin');
        // The draft is reset from the applied filters first, then applied.
        expect(Object.keys(off.wrapper.emitted())).toEqual(expect.arrayContaining(['advanced-open', 'advanced-apply']));

        const on = mountBar('bitcoin');
        expect(on.wrapper.get('[data-testid="filter-bitcoin"]').classes()).toContain('invoicing-filter--active');
        await on.wrapper.get('[data-testid="filter-bitcoin"]').trigger('click');
        expect(on.advancedDraft.series).toBe('all');
    });
});

describe('VAT report by number series', () => {
    function report(scope?: VatReportSeriesScope) {
        mocks.rows.set('documents', { value: documents });
        mocks.rows.set('lines', { value: [] });
        mocks.rows.set('series', { value: series });
        const state = useVatReport(ref(COMPANY), scope ? { seriesScope: ref(scope) } : {});
        state.period.value = { preset: 'custom', customFrom: '2026-01-01', customTo: '2026-12-31' };
        return state;
    }

    it('counts every document by default - the VAT registration limit measures all turnover', () => {
        const { summary } = report();
        // 123 + 246 - 12.30
        expect(summary.value.byCurrency[0]).toMatchObject({ documentCount: 3, turnover: 356.7 });
        expect(summary.value.leftOutDocuments).toBe(0);
    });

    it('leaves the Bitcoin invoice and its credit note out and says how many', () => {
        const { summary, hasBitcoinSeries } = report('ordinary');
        expect(hasBitcoinSeries.value).toBe(true);
        expect(summary.value.byCurrency[0]).toMatchObject({ documentCount: 1, turnover: 123, vat: 23 });
        expect(summary.value.leftOutDocuments).toBe(2);
    });

    it('shows only the Bitcoin series on request', () => {
        const { summary } = report('bitcoin');
        expect(summary.value.byCurrency[0]).toMatchObject({ documentCount: 2, turnover: 233.7, vat: 43.7 });
    });
});

describe('accountant of a shared company is not shown series-excluded documents', () => {
    afterEach(() => clearCompanyShares());

    function share(role: CompanyShareRole, companyId = COMPANY) {
        setCompanyShare({ companyId, ownerId: `owner-${companyId}` as never, role, status: 'active', bridgeCompanyId: null });
    }

    it('applies to the accountant role only', () => {
        expect(hidesSeriesExcludedDocuments(COMPANY)).toBe(false); // private company
        share('owner');
        expect(hidesSeriesExcludedDocuments(COMPANY)).toBe(false);
        share('member');
        expect(hidesSeriesExcludedDocuments(COMPANY)).toBe(false);
        share('accountant');
        expect(hidesSeriesExcludedDocuments(COMPANY)).toBe(true);
    });

    it('follows a change of the share binding reactively', () => {
        const hidden = computed(() => hidesSeriesExcludedDocuments(COMPANY));
        expect(hidden.value).toBe(false);
        share('accountant');
        expect(hidden.value).toBe(true);
    });

    it('hides the Bitcoin invoice and its credit note, per company', () => {
        share('accountant');
        const other = doc('OTHER-XBT', { companyId: 'company-2', numberSeriesId: 's-btc-2' });
        const allSeries = [...series, { id: 's-btc-2', companyId: 'company-2', documentType: 'invoice', isDefault: 0, purpose: 'bitcoin' }];

        const shown = withoutHiddenSeriesDocuments([...documents, other], allSeries as never).map((row) => row.id);
        // company-2 is not shared with this user as an accountant - nothing is hidden there.
        expect(shown).toEqual(['INV1', 'OTHER-XBT']);
    });

    it('hides them in the list and in "select all" bulk targets, whatever the series filter says', () => {
        const rows = filterLocalDocumentRows([...documents], {
            advanced: { ...defaultAdvancedFilters(), series: 'bitcoin' },
            series: series as never,
            hideSeriesExcluded: true,
        });
        expect(rows).toEqual([]);
        expect(
            filterLocalDocumentRows([...documents], { series: series as never, hideSeriesExcluded: true }).map((row) => row.id),
        ).toEqual(['INV1']);
    });

    it('names the explicit series of a document for the release of its number', () => {
        expect(explicitSeriesRef(doc('XBT1', { numberSeriesId: 's-btc' }), series as never)).toBe('s-btc');
        // The default series, named or not.
        expect(explicitSeriesRef(doc('INV1', { numberSeriesId: 's-inv' }), series as never)).toBeNull();
        expect(explicitSeriesRef(doc('INV2'), series as never)).toBeNull();
        // A series this device no longer has is not taken for the default one.
        expect(explicitSeriesRef(doc('XBT2', { numberSeriesId: 's-gone' }), series as never)).toBe('s-gone');
    });

    it('drops them from an explicit bulk selection too', () => {
        const options = {
            companyId: COMPANY as never,
            selectAll: false,
            selectedIds: ['INV1', 'XBT1', 'CN1'],
            allDocuments: [...documents],
            series: series as never,
        };
        expect(resolveBulkTargets({ ...options, hideSeriesExcluded: true }).map((row) => row.id)).toEqual(['INV1']);
        expect(resolveBulkTargets(options).map((row) => row.id)).toEqual(['INV1', 'XBT1', 'CN1']);
    });

    it('recounts contact statistics when the role changes, without handing out a new contact', async () => {
        const forContact = documents.map((row) => ({ ...row, contactId: 'contact-1' }));
        mocks.rows.set('documents', { value: forContact });
        mocks.rows.set('series', { value: series });
        mocks.rows.set('contacts', { value: [{ id: 'contact-1', companyId: COMPANY, name: 'Satoshi s.r.o.', isActive: 1 }] });

        const { contact } = useInvoicingContact(ref(COMPANY), ref('contact-1'));
        const first = contact.value;
        // The ordinary and the Bitcoin invoice (a credit note is not an invoice).
        expect(first?.stats?.invoiced_count).toBe(2);

        // The edit form watches the contact object: it must stay the same one.
        share('accountant');
        await nextTick();
        expect(contact.value).toBe(first);
        expect(contact.value?.stats?.invoiced_count).toBe(1);
    });

    it('narrows the VAT report without offering the series view or the count', () => {
        share('accountant');
        mocks.rows.set('documents', { value: documents });
        mocks.rows.set('lines', { value: [] });
        mocks.rows.set('series', { value: series });
        const { summary, hasBitcoinSeries, period } = useVatReport(ref(COMPANY), { seriesScope: ref('all') });
        period.value = { preset: 'custom', customFrom: '2026-01-01', customTo: '2026-12-31' };

        expect(summary.value.byCurrency[0]).toMatchObject({ documentCount: 1, turnover: 123 });
        expect(summary.value.leftOutDocuments).toBe(0);
        expect(hasBitcoinSeries.value).toBe(false);
    });
});
