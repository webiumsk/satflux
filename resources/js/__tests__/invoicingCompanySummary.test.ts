import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick, reactive, type EffectScope } from 'vue';
import { flushPromises } from '@vue/test-utils';

const route = reactive({ params: { companyId: 'company-a' } });
const summary = vi.hoisted(() => vi.fn());
vi.mock('vue-router', () => ({ useRoute: () => route }));
vi.mock('@/services/api', () => ({ invoicingApi: { companies: { summary } } }));
vi.mock('@/evolu/flags', () => ({ isInvoicingLocalFirst: () => false }));
vi.mock('@/evolu/client', () => ({ allCompaniesDetailQuery: {}, useInvoicingEvolu: vi.fn() }));
vi.mock('@evolu/vue', () => ({ useQuery: vi.fn() }));
vi.mock('@/store/stores', () => ({ useStoresStore: vi.fn() }));
import { invalidateInvoicingCompanySummary, useInvoicingCompanySummary } from '@/composables/useInvoicingCompanySummary';

type Summary = { legal_name: string; trade_name?: string };
function deferred() {
  let resolve!: (value: Summary) => void;
  const promise = new Promise<Summary>(done => { resolve = done; });
  return { promise, resolve };
}
const scopes: EffectScope[] = [];
const use = () => { const scope = effectScope(); scopes.push(scope); return scope.run(() => useInvoicingCompanySummary())!; };
const settle = async () => { await nextTick(); await flushPromises(); };

describe('server company summary', () => {
  beforeEach(() => {
    summary.mockReset();
    route.params.companyId = 'company-a';
    for (const id of ['company-a', 'company-b']) invalidateInvoicingCompanySummary(id);
  });
  // A live instance of an earlier test would answer the next route change too.
  afterEach(() => { for (const scope of scopes.splice(0)) scope.stop(); });

  it('gives every instance its answer when several components load the same company', async () => {
    const first = deferred(); const second = deferred();
    summary.mockReturnValueOnce(first.promise).mockReturnValueOnce(second.promise);
    const page = use(); const header = use();
    first.resolve({ legal_name: 'Own Synthetic s.r.o.', trade_name: 'Own Shop' });
    second.resolve({ legal_name: 'Own Synthetic s.r.o.', trade_name: 'Own Shop' });
    await settle();
    for (const instance of [page, header]) {
      expect(instance.summaryLoaded.value).toBe(true);
      expect(instance.companyNames.value).toEqual(['Own Synthetic s.r.o.', 'Own Shop']);
    }
  });

  it('does not keep the previous company names while another company loads', async () => {
    summary.mockResolvedValueOnce({ legal_name: 'Company A s.r.o.' });
    const instance = use(); await settle();
    expect(instance.companyNames.value).toEqual(['Company A s.r.o.']);
    const next = deferred(); summary.mockReturnValueOnce(next.promise);
    route.params.companyId = 'company-b'; await nextTick();
    expect(instance.summaryLoaded.value).toBe(false);
    expect(instance.companyNames.value).toEqual([]);
    next.resolve({ legal_name: 'Company B a.s.' }); await settle();
    expect(instance.summaryLoaded.value).toBe(true);
    expect(instance.companyNames.value).toEqual(['Company B a.s.']);
    // A cached company is restored at once.
    route.params.companyId = 'company-a'; await settle();
    expect(instance.summaryLoaded.value).toBe(true);
    expect(instance.companyNames.value).toEqual(['Company A s.r.o.']);
    expect(summary).toHaveBeenCalledTimes(2);
  });

  it('ignores a late answer for a company that is no longer shown', async () => {
    const slow = deferred(); summary.mockReturnValueOnce(slow.promise).mockResolvedValueOnce({ legal_name: 'Company B a.s.' });
    const instance = use();
    route.params.companyId = 'company-b'; await settle();
    slow.resolve({ legal_name: 'Company A s.r.o.' }); await settle();
    expect(instance.companyNames.value).toEqual(['Company B a.s.']);
  });

  it('does not show or cache an answer that was requested before the company was saved', async () => {
    const beforeSave = deferred();
    summary.mockReturnValueOnce(beforeSave.promise).mockResolvedValueOnce({ legal_name: 'Renamed s.r.o.' });
    const instance = use(); await nextTick();
    invalidateInvoicingCompanySummary('company-a');
    beforeSave.resolve({ legal_name: 'Old Name s.r.o.' }); await settle();
    expect(instance.summaryLoaded.value).toBe(true);
    expect(instance.companyNames.value).toEqual(['Renamed s.r.o.']);
    // The cache holds the answer requested after the save.
    const later = use(); await settle();
    expect(later.companyNames.value).toEqual(['Renamed s.r.o.']);
    expect(summary).toHaveBeenCalledTimes(2);
  });
});
