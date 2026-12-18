import { enableAutoUnmount, flushPromises, shallowMount } from '@vue/test-utils';
import { ref } from 'vue';
import { createMemoryHistory, createRouter, RouterLink } from 'vue-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import InvoiceForm from '@/pages/invoicing/InvoiceForm.vue';

/**
 * The "Bitcoin invoice" switch on the form stores one thing - the number
 * series of the document. These tests pin what follows from it on the form
 * and what reaches the save.
 */
const calls = vi.hoisted(() => ({ previewNumber: vi.fn(), save: vi.fn(), issue: vi.fn() }));
const state = vi.hoisted(() => ({ linkedStore: true as boolean }));
const companyId = 'synthetic-company';
const seriesRows = ref<Record<string, unknown>[]>([]);
const contacts = [
  { id: 'contact-bitcoin', name: 'Satoshi s.r.o.', prefers_bitcoin: true },
  { id: 'contact-bank', name: 'Bank a.s.', prefers_bitcoin: false },
];

vi.mock('vue-i18n', async (load) => ({
  ...await load<typeof import('vue-i18n')>(),
  useI18n: () => ({ t: (key: string) => key, locale: ref('en') }),
}));
vi.mock('@/evolu/relaySyncWait', () => ({}));
vi.mock('@/evolu/flags', () => ({ isInvoicingLocalFirst: () => true }));
vi.mock('@/evolu/client', () => ({ allDocumentSnapshotsQuery: {}, allCompaniesDetailQuery: {} }));
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ user: { id: 1 } }) }));
vi.mock('@/store/stores', () => ({ useStoresStore: () => ({ stores: [{ id: 'synthetic-store' }] }) }));
vi.mock('@/store/flash', () => ({ useFlashStore: () => ({ success: vi.fn() }) }));
vi.mock('@/composables/useInvoicingLayout', () => ({ useInvoicingLayout: () => ({ rememberCompany: vi.fn() }) }));
vi.mock('@/composables/useEfakturaFeature', () => ({ useEfakturaFeature: () => ({ enabled: ref(false), load: vi.fn() }) }));
vi.mock('@/composables/useInvoicingInvoiceTemplates', () => ({ useInvoicingInvoiceTemplates: () => ({ templates: ref([]) }) }));
vi.mock('@/evolu/ephemeralBridge', () => ({
  resolveEphemeralBridgeCompanyId: vi.fn(), downloadEphemeralPdf: vi.fn(), buildEphemeralSnapshot: () => ({}),
}));
vi.mock('@/composables/useLocalInvoiceDocument', () => ({
  useLocalInvoiceDocumentSupport: () => ({
    evolu: { createQuery: () => 'q', getQueryRows: () => [], loadQuery: () => Promise.resolve([{ id: 'line' }]) },
    companyRows: ref([{ id: companyId }]),
    documentRows: ref([]),
    seriesRows,
    companyApi: (id: string) => ({
      id,
      legal_name: id,
      stores: state.linkedStore ? [{ id: 'synthetic-store', name: 'Store' }] : [],
    }),
    contactsForCompany: () => contacts,
    documentApi: () => null,
    previewNumberAsync: calls.previewNumber,
    refreshAll: vi.fn(),
    saveOptions: () => ({}),
    issueLocalDocumentAsync: calls.issue,
    saveLocalDocument: calls.save,
  }),
}));

enableAutoUnmount(afterEach);

async function openForm() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { name: 'invoicing-invoice-new', path: '/:companyId/new', component: InvoiceForm },
      { name: 'invoicing-invoice-edit', path: '/:companyId/:documentId/edit', component: InvoiceForm },
      { name: 'invoicing-invoice-show', path: '/:companyId/:documentId', component: { template: '<div />' } },
    ],
  });
  await router.push({ name: 'invoicing-invoice-new', params: { companyId } });
  const form = shallowMount(InvoiceForm, {
    global: { plugins: [router], stubs: { InvoicingPageShell: { template: '<div><slot /></div>' } } },
  });
  await flushPromises();
  return form;
}

const switchInput = (form: Awaited<ReturnType<typeof openForm>>) =>
  form.get('[data-testid="bitcoin-document-switch"] input[type=checkbox]');

async function toggle(form: Awaited<ReturnType<typeof openForm>>, checked: boolean) {
  const input = switchInput(form);
  (input.element as HTMLInputElement).checked = checked;
  await input.trigger('change');
  await flushPromises();
}

async function pickContact(form: Awaited<ReturnType<typeof openForm>>, id: string) {
  const select = form.findAll('select').find((el) => el.findAll('option').some((o) => o.element.value === 'contact-bitcoin'))!;
  await select.setValue(id);
  await flushPromises();
}

async function savedPayload(form: Awaited<ReturnType<typeof openForm>>) {
  calls.save.mockClear();
  await form.get('form').trigger('submit');
  await flushPromises();
  return calls.save.mock.calls[0]?.[2] as Record<string, unknown> | undefined;
}

describe('Bitcoin invoice switch on the invoice form', () => {
  beforeEach(() => {
    vi.resetAllMocks();
    state.linkedStore = true;
    seriesRows.value = [
      { id: 'series-default', companyId, documentType: 'invoice', name: 'Invoices', format: 'INVYYYYNNNN', isDefault: 1, purpose: null },
      { id: 'series-bitcoin', companyId, documentType: 'invoice', name: 'Bitcoin invoices', format: 'XBTYYYYNNNN', isDefault: 0, purpose: 'bitcoin' },
    ];
    calls.previewNumber.mockImplementation(async (_company: string, _type: string, seriesId?: string | null) =>
      seriesId === 'series-bitcoin' ? 'XBT20270001' : 'INV20270008');
    calls.save.mockImplementation((_evolu, _company, _payload, options) => {
      queueMicrotask(() => options.onComplete?.('line'));
      return { ok: true, value: { id: 'saved-draft' } };
    });
    calls.issue.mockResolvedValue({ ok: false, error: 'issue_requires_online' });
  });

  it('is not offered without a Bitcoin series or without a linked store', async () => {
    seriesRows.value = seriesRows.value.filter((row) => row.purpose !== 'bitcoin');
    expect((await openForm()).find('[data-testid="bitcoin-document-switch"]').exists()).toBe(false);

    seriesRows.value = [...seriesRows.value, { id: 'series-bitcoin', companyId, documentType: 'invoice', name: 'Bitcoin invoices', format: 'XBTYYYYNNNN', isDefault: 0, purpose: 'bitcoin' }];
    state.linkedStore = false;
    expect((await openForm()).find('[data-testid="bitcoin-document-switch"]').exists()).toBe(false);
  });

  it('points to the setting that is still missing instead of showing nothing', async () => {
    seriesRows.value = seriesRows.value.filter((row) => row.purpose !== 'bitcoin');
    const withoutSeries = (await openForm()).get('[data-testid="bitcoin-document-setup"]');
    expect(withoutSeries.text()).toContain('invoicing.bitcoin_document_setup_series');
    expect(withoutSeries.findComponent(RouterLink).props('to')).toEqual({
      name: 'invoicing-company-app-series',
      params: { companyId },
    });

    state.linkedStore = false;
    const withoutStore = (await openForm()).get('[data-testid="bitcoin-document-setup"]');
    expect(withoutStore.text()).toContain('invoicing.bitcoin_document_setup_store');
    expect(withoutStore.findComponent(RouterLink).props('to')).toEqual({
      name: 'invoicing-company',
      params: { companyId },
    });
  });

  it('shows no setup pointer once the switch is offered', async () => {
    const form = await openForm();
    expect(form.find('[data-testid="bitcoin-document-switch"]').exists()).toBe(true);
    expect(form.find('[data-testid="bitcoin-document-setup"]').exists()).toBe(false);
  });

  it('saves an ordinary invoice without a series while the switch is off', async () => {
    const form = await openForm();

    expect((switchInput(form).element as HTMLInputElement).checked).toBe(false);
    expect((await savedPayload(form))?.number_series_id).toBeNull();
  });

  it('switches number, payment and store together and saves the Bitcoin series', async () => {
    const form = await openForm();

    await toggle(form, true);

    expect(calls.previewNumber).toHaveBeenLastCalledWith(companyId, 'invoice', 'series-bitcoin');
    expect(form.get('[data-testid="bitcoin-document-switch"]').text()).toContain('invoicing.bitcoin_document_hint');
    expect(await savedPayload(form)).toMatchObject({
      number_series_id: 'series-bitcoin',
      payment_btc_enabled: true,
      payment_bank_enabled: false,
      store_id: 'synthetic-store',
    });
  });

  it('ignores an older number preview that arrives after the switch was moved again', async () => {
    const form = await openForm();
    await toggle(form, true);

    // Off and on again, while the preview of the ordinary series is still on its way.
    let releaseOrdinary!: (number: string) => void;
    calls.previewNumber.mockImplementation((_company: string, _type: string, seriesId?: string | null) =>
      seriesId === 'series-bitcoin'
        ? Promise.resolve('XBT20270001')
        : new Promise<string>((resolve) => { releaseOrdinary = resolve; }));
    const input = switchInput(form);
    (input.element as HTMLInputElement).checked = false;
    await input.trigger('change');
    await flushPromises();
    (input.element as HTMLInputElement).checked = true;
    await input.trigger('change');
    await flushPromises();
    releaseOrdinary('INV20270008');
    await flushPromises();

    const payload = await savedPayload(form);
    expect(payload).toMatchObject({ number_series_id: 'series-bitcoin' });
    expect(String(payload?.title)).not.toContain('INV20270008');
    expect(String(payload?.variable_symbol)).not.toBe('20270008');
  });

  it('waits with the save until the switch has filled in the number of the new series', async () => {
    const form = await openForm();
    let releaseBitcoin!: (number: string) => void;
    calls.previewNumber.mockImplementation((_company: string, _type: string, seriesId?: string | null) =>
      seriesId === 'series-bitcoin'
        ? new Promise<string>((resolve) => { releaseBitcoin = resolve; })
        : Promise.resolve('INV20270008'));

    // Switched on and saved at once, before the Bitcoin preview arrived.
    const input = switchInput(form);
    (input.element as HTMLInputElement).checked = true;
    await input.trigger('change');
    await flushPromises();
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(calls.save).not.toHaveBeenCalled();

    releaseBitcoin('XBT20270001');
    await flushPromises();

    const payload = calls.save.mock.calls[0]?.[2] as Record<string, unknown>;
    expect(payload).toMatchObject({ number_series_id: 'series-bitcoin' });
    expect(String(payload.title)).toContain('XBT20270001');
    expect(String(payload.title)).not.toContain('INV20270008');
  });

  it('returns to the default series when switched off again', async () => {
    const form = await openForm();
    await toggle(form, true);

    await toggle(form, false);

    expect(calls.previewNumber).toHaveBeenLastCalledWith(companyId, 'invoice', null);
    expect((await savedPayload(form))?.number_series_id).toBeNull();
  });

  it('follows a contact that pays in Bitcoin, and back for a contact that does not', async () => {
    const form = await openForm();

    await pickContact(form, 'contact-bitcoin');
    expect((switchInput(form).element as HTMLInputElement).checked).toBe(true);
    expect(form.get('[data-testid="bitcoin-document-switch"]').text()).toContain('invoicing.bitcoin_document_from_contact');

    await pickContact(form, 'contact-bank');
    expect((switchInput(form).element as HTMLInputElement).checked).toBe(false);
  });

  it("keeps the user's own choice when another contact is picked", async () => {
    const form = await openForm();
    await toggle(form, true);

    await pickContact(form, 'contact-bank');

    expect((switchInput(form).element as HTMLInputElement).checked).toBe(true);
    expect((await savedPayload(form))?.number_series_id).toBe('series-bitcoin');
  });

  it('stays off after the user switched it off, even for a contact that pays in Bitcoin', async () => {
    const form = await openForm();
    await pickContact(form, 'contact-bitcoin');
    expect((switchInput(form).element as HTMLInputElement).checked).toBe(true);

    await toggle(form, false);
    await pickContact(form, 'contact-bank');
    await pickContact(form, 'contact-bitcoin');

    expect((switchInput(form).element as HTMLInputElement).checked).toBe(false);
    expect((await savedPayload(form))?.number_series_id).toBeNull();
  });
});
