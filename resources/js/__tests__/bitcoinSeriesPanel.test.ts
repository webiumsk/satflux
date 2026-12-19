import { enableAutoUnmount, flushPromises, shallowMount } from '@vue/test-utils';
import { ref } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/** "Enable Bitcoin invoices" in App settings - Numbering. */
const companyId = 'synthetic-company';
const tables = vi.hoisted(() => ({
  series: null as unknown as { value: Record<string, unknown>[] },
  companies: null as unknown as { value: Record<string, unknown>[] },
  documents: null as unknown as { value: Record<string, unknown>[] },
}));
const notifySaved = vi.hoisted(() => vi.fn());

vi.mock('vue-i18n', async (load) => ({
  ...await load<typeof import('vue-i18n')>(),
  useI18n: () => ({ t: (key: string) => key, locale: ref('en') }),
}));
vi.mock('@/evolu/flags', () => ({ isInvoicingLocalFirst: () => true }));
vi.mock('@/services/api', () => ({ default: {}, invoicingApi: {} }));
vi.mock('@/composables/useInvoicingSaveFeedback', () => ({ useInvoicingSaveFeedback: () => ({ notifySaved }) }));
vi.mock('@evolu/vue', () => ({
  useQuery: (query: string) => ({ series: tables.series, companies: tables.companies, documents: tables.documents })[query],
}));
vi.mock('@/evolu/client', () => {
  let next = 0;
  const write = (table: string, row: Record<string, unknown>) => {
    if (table !== 'numberSeries') return { ok: true as const, value: { id: row.id } };
    const existing = tables.series.value.find((item) => item.id === row.id);
    if (existing) {
      Object.assign(existing, row);
      tables.series.value = [...tables.series.value];
      return { ok: true as const, value: { id: row.id } };
    }
    const id = `series-new-${++next}`;
    tables.series.value = [...tables.series.value, { ...row, id }];
    return { ok: true as const, value: { id } };
  };
  return {
    allNumberSeriesQuery: 'series',
    allCompaniesDetailQuery: 'companies',
    allDocumentsQuery: 'documents',
    useInvoicingEvolu: () => ({ insert: write, update: write, loadQuery: async () => [] }),
  };
});

import CompanyNumberSeriesPanel from '@/components/invoicing/CompanyNumberSeriesPanel.vue';

enableAutoUnmount(afterEach);

async function openPanel() {
  const panel = shallowMount(CompanyNumberSeriesPanel, { props: { companyId } });
  await flushPromises();
  return panel;
}

const defaultSeries = () => ({
  id: 'series-default', companyId, documentType: 'invoice', name: 'Invoices', format: 'INVYYYYNNNN',
  resetPeriod: 'yearly', periodKey: String(new Date().getFullYear()), lastNumber: '4', isDefault: 1, purpose: null,
});

describe('enabling Bitcoin invoices in the number series panel', () => {
  beforeEach(() => {
    notifySaved.mockReset();
    tables.series = ref([defaultSeries()]);
    tables.companies = ref([{ id: companyId, linkedStoreId: 'store-1' }]);
    tables.documents = ref([]);
  });

  it('creates the two Bitcoin series and then no longer offers the action', async () => {
    const panel = await openPanel();

    await panel.get('[data-testid="bitcoin-series-enable"] button').trigger('click');
    await flushPromises();

    const bitcoin = tables.series.value.filter((row) => row.purpose === 'bitcoin');
    expect(bitcoin.map((row) => [row.documentType, row.format, row.isDefault])).toEqual([
      ['invoice', 'XBTYYYYNNNN', 0],
      ['credit_note', 'XBTDYYYYNNNN', 0],
    ]);
    // The default series is untouched.
    expect(tables.series.value.find((row) => row.id === 'series-default')).toMatchObject({ isDefault: 1, lastNumber: '4' });
    expect(notifySaved).toHaveBeenCalledWith('invoicing.series_bitcoin_enabled');
    expect(panel.find('[data-testid="bitcoin-series-enable"]').exists()).toBe(false);
    expect(panel.text()).toContain('invoicing.series_bitcoin_badge');
  });

  it('cannot be enabled before a store is linked to the company', async () => {
    tables.companies.value = [{ id: companyId, linkedStoreId: null }];
    const panel = await openPanel();

    const button = panel.get('[data-testid="bitcoin-series-enable"] button');
    expect(button.element.matches(':disabled')).toBe(true);
    expect(panel.get('[data-testid="bitcoin-series-enable"]').text()).toContain('invoicing.series_bitcoin_requires_store');

    await button.trigger('click');
    await flushPromises();
    expect(tables.series.value).toHaveLength(1);
  });

  it('offers the Bitcoin setting for a new series only', async () => {
    const panel = await openPanel();
    const checkbox = () => panel.get('[data-testid="series-bitcoin-field"] input[type="checkbox"]');

    // An existing series keeps what it is: the field is shown, not editable.
    const row = panel.findAll('tbody tr').find((tr) => tr.text().includes('Invoices'))!;
    await row.findAll('button').at(0)!.trigger('click');
    await flushPromises();
    expect(checkbox().element.matches(':disabled')).toBe(true);
    expect(panel.find('[data-testid="series-bitcoin-locked"]').exists()).toBe(true);

    await panel.findAll('button').find((button) => button.text() === '×')!.trigger('click');
    await panel.findAll('button').find((button) => button.text().includes('invoicing.series_add'))!.trigger('click');
    await flushPromises();
    expect(checkbox().element.matches(':disabled')).toBe(false);
    expect(panel.find('[data-testid="series-bitcoin-locked"]').exists()).toBe(false);
  });

  it('explains why a Bitcoin series with documents cannot be deleted', async () => {
    tables.series.value = [
      defaultSeries(),
      { ...defaultSeries(), id: 'series-bitcoin', name: 'Bitcoin invoices', format: 'XBTYYYYNNNN', isDefault: 0, purpose: 'bitcoin', lastNumber: '1' },
      { ...defaultSeries(), id: 'series-bitcoin-cn', documentType: 'credit_note', name: 'Bitcoin credit notes', format: 'XBTDYYYYNNNN', isDefault: 0, purpose: 'bitcoin', lastNumber: '0' },
    ];
    tables.documents.value = [{ id: 'doc-1', companyId, documentType: 'invoice', numberSeriesId: 'series-bitcoin', status: 'issued', number: 'XBT20260001' }];
    vi.stubGlobal('confirm', () => true);
    const panel = await openPanel();

    const row = panel.findAll('tbody tr').find((tr) => tr.text().includes('Bitcoin invoices'))!;
    const deleteButton = row.findAll('button').at(-1)!;
    await deleteButton.trigger('click');
    await flushPromises();

    expect(panel.text()).toContain('invoicing.series_error_series_in_use');
    expect(tables.series.value.find((item) => item.id === 'series-bitcoin')?.isDeleted).toBeUndefined();
    vi.unstubAllGlobals();
  });
});
