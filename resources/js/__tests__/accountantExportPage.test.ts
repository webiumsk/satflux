import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { computed, ref } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import type { IssuePeriodState } from '../composables/useInvoicingIssuePeriod';
import { defaultAccountantExportOptions, type AccountantExportPlan } from '../evolu/accountantExportSelect';
import AccountantExport from '../pages/invoicing/AccountantExport.vue';

const mocks = vi.hoisted(() => ({ download: vi.fn(), cancel: vi.fn(), retry: vi.fn() }));
const state = {
  period: ref<IssuePeriodState>({ preset: 'last_month', customFrom: '', customTo: '' }),
  options: ref(defaultAccountantExportOptions()),
  range: ref({ from: '2026-01-01', to: '2026-12-31' }),
  plan: ref<AccountantExportPlan | null>(null),
  loading: ref(false), loadError: ref(false), downloading: ref(false),
  progress: ref<{ done: number; total: number } | null>(null), error: ref<string | null>(null),
};

vi.mock('vue-i18n', () => ({ useI18n: () => ({
  t: (key: string, params?: Record<string, unknown>) => params ? `${key}:${JSON.stringify(params)}` : key,
}) }));
vi.mock('../composables/useInvoicingCompany', () => ({ useInvoicingCompany: () => ({
  company: ref({ legal_name: 'Synthetic company' }),
}) }));
vi.mock('../composables/useAccountantExport', () => ({ useAccountantExport: () => ({
  ...state,
  nothingToExport: computed(() => state.plan.value !== null && state.plan.value.documents === 0 && state.plan.value.expenses === 0),
  wantsAnything: computed(() => state.options.value.formats.length > 0 || state.options.value.includePdf
    || state.options.value.includeIsdoc || state.options.value.includeUbl || state.options.value.includeExpenseAttachments),
  download: mocks.download, cancel: mocks.cancel, retry: mocks.retry,
}) }));
vi.mock('../components/invoicing/InvoicingAppHeader.vue', () => ({ default: { template: '<header />' } }));
vi.mock('../components/invoicing/InvoicingPageShell.vue', () => ({ default: {
  props: ['title', 'subtitle'],
  template: '<div><h1>{{ title }}</h1><p>{{ subtitle }}</p><slot name="header" /><slot /></div>',
} }));

function plan(parts: number, expenses = 2): AccountantExportPlan {
  return {
    documents: parts > 0 ? 10 : 0, seriesExcludedDocuments: 0, expenses, attachments: expenses > 0 ? 2 : 0, attachmentBytes: expenses > 0 ? 1024 : 0, skippedAttachments: 0,
    batches: Array.from({ length: parts }, () => ({ range: { from: '2026-01-01', to: '2026-12-31' },
      documentIds: [], expenseIds: [], attachmentBytes: 0 })),
  };
}

async function mountPage() {
  const router = createRouter({ history: createMemoryHistory(), routes: [
    { path: '/invoicing/companies/:companyId/accountant-export', name: 'invoicing-accountant-export', component: { template: '<div />' } },
    { path: '/invoicing/companies/:companyId/expenses', name: 'invoicing-expenses', component: { template: '<div />' } },
  ] });
  await router.push({ name: 'invoicing-accountant-export', params: { companyId: 'synthetic-company-a' } });
  await router.isReady();
  const wrapper = mount(AccountantExport, { global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

beforeEach(() => {
  vi.clearAllMocks();
  state.period.value = { preset: 'last_month', customFrom: '', customTo: '' };
  state.options.value = defaultAccountantExportOptions();
  state.plan.value = plan(1);
  state.loading.value = state.loadError.value = state.downloading.value = false;
  state.progress.value = null;
  state.error.value = null;
});

describe('accountant export presentation', () => {
  it.each([2, 4])('announces the actual %s ZIP parts in the download action and keeps all-parts guidance', async (parts) => {
    state.plan.value = plan(parts);
    const { wrapper } = await mountPage();
    expect(wrapper.get('[data-testid="accountant-download"]').text())
      .toBe(`invoicing.accountant_export_download_parts:{"count":${parts}}`);
    expect(wrapper.get('[data-testid="accountant-preview"]').text())
      .toContain(`invoicing.accountant_export_chunked:{"count":${parts}}`);
    expect(mocks.download).not.toHaveBeenCalled();
    await wrapper.get('[data-testid="accountant-download"]').trigger('click');
    expect(mocks.download).toHaveBeenCalledOnce();
    wrapper.unmount();
  });

  it.each([0, 1])('keeps the existing download label when the plan has %s parts', async (parts) => {
    state.plan.value = plan(parts, parts === 0 ? 0 : 2);
    const { wrapper } = await mountPage();
    expect(wrapper.get('[data-testid="accountant-download"]').text()).toBe('invoicing.accountant_export_download');
    expect(wrapper.text()).not.toContain('invoicing.accountant_export_chunked');
    if (parts === 0) expect(wrapper.get('[data-testid="accountant-download"]').attributes('disabled')).toBeDefined();
    wrapper.unmount();
  });

  it('says how many documents the number series kept out of the package, and nothing when none', async () => {
    const none = await mountPage();
    expect(none.wrapper.find('[data-testid="accountant-series-excluded"]').exists()).toBe(false);
    none.wrapper.unmount();

    state.plan.value = { ...plan(1), seriesExcludedDocuments: 3 };
    const { wrapper } = await mountPage();
    expect(wrapper.get('[data-testid="accountant-series-excluded"]').text())
      .toBe('invoicing.accountant_export_preview_series_excluded:{"count":3}');
    wrapper.unmount();
  });

  it('preserves server/no-preview behavior without inventing receipt counts', async () => {
    state.plan.value = null;
    const { wrapper } = await mountPage();
    expect(wrapper.find('[data-testid="accountant-preview"]').exists()).toBe(false);
    expect(wrapper.find('[data-testid="accountant-no-expenses"]').exists()).toBe(false);
    expect(wrapper.get('[data-testid="accountant-download"]').text()).toBe('invoicing.accountant_export_download');
    await wrapper.get('[data-testid="accountant-download"]').trigger('click');
    expect(mocks.download).toHaveBeenCalledOnce();
    wrapper.unmount();
  });

  it('keeps preparation and cancellation behavior while a multi-part export runs', async () => {
    state.plan.value = plan(3);
    state.downloading.value = true;
    state.progress.value = { done: 1, total: 3 };
    const { wrapper } = await mountPage();
    const download = wrapper.get('[data-testid="accountant-download"]');
    expect(download.text()).toBe('invoicing.accountant_export_downloading');
    expect(download.attributes('disabled')).toBeDefined();
    expect(wrapper.text()).toContain('invoicing.accountant_export_progress:{"done":1,"total":3}');
    await wrapper.findAll('button').find((button) => button.text() === 'common.cancel')!.trigger('click');
    expect(mocks.cancel).toHaveBeenCalledOnce();
    expect(mocks.download).not.toHaveBeenCalled();
    state.downloading.value = false; await flushPromises();
    expect(download.text()).toBe('invoicing.accountant_export_download_parts:{"count":3}');
    wrapper.unmount();
  });

  it('offers a neutral, reactive link to the selected company expenses when none match the period', async () => {
    state.plan.value = plan(1, 0);
    const { wrapper, router } = await mountPage();
    const hint = wrapper.get('[data-testid="accountant-no-expenses"]');
    expect(hint.text()).toContain('invoicing.accountant_export_no_expenses_hint');
    expect(hint.find('[role="alert"]').exists()).toBe(false);
    expect(hint.get('a').attributes('href')).toBe('/invoicing/companies/synthetic-company-a/expenses');
    await router.push({ name: 'invoicing-accountant-export', params: { companyId: 'synthetic-company-b' } });
    await flushPromises();
    expect(hint.get('a').attributes('href')).toBe('/invoicing/companies/synthetic-company-b/expenses');
    expect(mocks.download).not.toHaveBeenCalled();
    state.plan.value = plan(1, 1); await flushPromises();
    expect(wrapper.find('[data-testid="accountant-no-expenses"]').exists()).toBe(false);
    wrapper.unmount();
  });

  it('retains defaults, period controls, received attachment counts and privacy guidance', async () => {
    const { wrapper } = await mountPage();
    expect(wrapper.findAll('input[type="checkbox"]').map((input) => (input.element as HTMLInputElement).checked))
      .toEqual([true, true, true, true, false, true]);
    const periodControl = wrapper.get('[data-testid="accountant-period"]');
    expect(periodControl.attributes('aria-describedby')).toBe('accountant-period-help');
    expect(wrapper.get('#accountant-period-help').text()).toBe('invoicing.accountant_export_period_hint');
    await periodControl.setValue('custom');
    expect(state.period.value.preset).toBe('custom');
    expect(wrapper.findAll('input[type="date"]')).toHaveLength(2);
    const preview = wrapper.get('[data-testid="accountant-preview"]');
    expect(preview.text()).toContain('invoicing.accountant_export_preview_attachments');
    expect(preview.findAll('dd').map((item) => item.text())).toEqual(['10', '2', '2 (1 KB)']);
    expect(wrapper.text()).toContain('invoicing.accountant_export_howto_pohoda');
    expect(wrapper.text()).toContain('invoicing.accountant_export_privacy_note');
    wrapper.unmount();
  });

  it('keeps load and error guards outside the export form', async () => {
    state.loading.value = true;
    const { wrapper } = await mountPage();
    expect(wrapper.text()).toContain('common.loading');
    expect(wrapper.find('[data-testid="accountant-download"]').exists()).toBe(false);
    state.loading.value = false;
    state.loadError.value = true; await flushPromises();
    expect(wrapper.find('[data-testid="accountant-preview"]').exists()).toBe(false);
    await wrapper.findAll('button').find((button) => button.text() === 'invoicing.local_db_retry')!.trigger('click');
    expect(mocks.retry).toHaveBeenCalledOnce();
    expect(mocks.download).not.toHaveBeenCalled();
    wrapper.unmount();
  });
});
