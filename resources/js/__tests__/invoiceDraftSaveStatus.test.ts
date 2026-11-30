import { enableAutoUnmount, flushPromises, shallowMount } from '@vue/test-utils';
import { ref } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import InvoiceForm from '@/pages/invoicing/InvoiceForm.vue';

const calls = vi.hoisted(() => ({
  previewNumber: vi.fn(), readDocument: vi.fn(), save: vi.fn(), readCommit: vi.fn(), issue: vi.fn(), pdf: vi.fn(), resolveCompany: vi.fn(),
}));
const companyId = 'synthetic-company';
const docId = 'synthetic-draft';
const lineId = 'synthetic-new-line';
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
vi.mock('@/composables/useInvoicingInvoiceTemplates', () => ({ useInvoicingInvoiceTemplates: () => ({ templates: ref([{ id: 'template-1', name: 'Test template', payloadJson: JSON.stringify({ document: { internal_note: 'Template note' } }) }]) }) }));
vi.mock('@/evolu/ephemeralBridge', () => ({
  resolveEphemeralBridgeCompanyId: calls.resolveCompany, downloadEphemeralPdf: calls.pdf,
  buildEphemeralSnapshot: () => ({}),
}));
vi.mock('@/composables/useLocalInvoiceDocument', () => ({
  useLocalInvoiceDocumentSupport: () => ({
    evolu: {
      createQuery: () => 'pending-line', getQueryRows: () => [],
      loadQuery: (query: unknown) => query === 'pending-line' ? calls.readCommit() : Promise.resolve([]),
    },
    companyRows: ref([{ id: companyId }]), documentRows: ref([]),
    companyApi: () => ({ id: companyId, legal_name: 'Test' }), contactsForCompany: () => [],
    documentApi: calls.readDocument, previewNumberAsync: calls.previewNumber, refreshAll: async () => {},
    saveOptions: () => ({}), saveLocalDocument: calls.save, issueLocalDocumentAsync: calls.issue,
  }),
}));

enableAutoUnmount(afterEach);
async function openForm(existingId?: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { name: 'invoicing-invoice-new', path: '/:companyId/new', component: InvoiceForm },
      { name: 'invoicing-invoice-edit', path: '/:companyId/:documentId/edit', component: InvoiceForm },
      { name: 'invoicing-invoice-show', path: '/:companyId/:documentId', component: { template: '<div />' } },
    ],
  });
  await router.push(existingId
    ? { name: 'invoicing-invoice-edit', params: { companyId, documentId: existingId } }
    : { name: 'invoicing-invoice-new', params: { companyId } });
  const form = shallowMount(InvoiceForm, { global: {
    plugins: [router], stubs: { InvoicingPageShell: { template: '<div><slot /></div>' } },
  } });
  await flushPromises();
  return { form, router };
}

describe('invoice form local draft status', () => {
  beforeEach(() => {
    vi.resetAllMocks();
    calls.save.mockImplementation((_evolu, _company, _payload, options) => {
      queueMicrotask(() => options.onComplete(lineId));
      return { ok: true, value: { id: docId } };
    });
    calls.previewNumber.mockResolvedValue('INV1');
    calls.readCommit.mockResolvedValue([{ id: lineId }]);
    calls.issue.mockResolvedValue({ ok: false, error: 'issue_requires_online' });
    calls.resolveCompany.mockResolvedValue('synthetic-bridge');
  });

  it('keeps the saved draft for repeated offline edits and exports once after a successful retry', async () => {
    calls.readDocument.mockResolvedValue({ id: docId, status: 'draft', internal_note: 'Earlier local revision', lines: [] });
    const { form, router } = await openForm();
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(calls.readDocument).not.toHaveBeenCalled();
    expect(router.currentRoute.value.params.documentId).toBe(docId);
    expect(form.get('[role=status]').text()).toBe('invoicing.draft_saved_on_device');
    expect(form.get('textarea[rows="2"]').element.matches(':disabled')).toBe(false);
    expect(form.find('[role=alert]').exists()).toBe(false);

    await form.get('textarea[rows="2"]').setValue('Updated');
    expect(form.find('[role=status]').exists()).toBe(false);
    const pdfButton = form.findAll('button').find(button => button.text() === 'invoicing.save_and_pdf')!;
    await pdfButton.trigger('click');
    await flushPromises();
    expect(form.get('[role=status]').text()).toBe('invoicing.draft_saved_on_device');
    expect(calls.save.mock.calls[1][3].documentId).toBe(docId);
    expect(calls.resolveCompany).not.toHaveBeenCalled();
    expect(calls.pdf).not.toHaveBeenCalled();

    calls.issue.mockResolvedValueOnce({ ok: true });
    await pdfButton.trigger('click');
    await flushPromises();
    expect(calls.save.mock.calls[2][3].documentId).toBe(docId);
    expect(calls.pdf).toHaveBeenCalledOnce();
    expect(router.currentRoute.value.name).toBe('invoicing-invoice-show');
    expect(form.find('[role=status]').exists()).toBe(false);
  });

  it.each([undefined, docId])('locks the draft from capture through issuance and navigation (existing ID %s)', async existingId => {
    calls.readDocument.mockReturnValue({ id: docId, status: 'draft' });
    const { form, router } = await openForm(existingId);
    const note = form.get('textarea[rows="2"]');
    await note.setValue('Submitted revision');
    let commit!: (id: string) => void;
    calls.save.mockImplementationOnce((_evolu, _company, _payload, options) => {
      commit = options.onComplete;
      return { ok: true, value: { id: docId } };
    });
    let finishIssue!: (result: { ok: true }) => void;
    calls.issue.mockImplementationOnce(() => new Promise(resolve => { finishIssue = resolve; }));
    calls.readDocument.mockReturnValue({ id: docId, status: 'issued', number: 'INV1', internal_note: 'Submitted revision' });
    let finishNavigation!: () => void;
    router.beforeEach(to => to.name === 'invoicing-invoice-show'
      ? new Promise<void>(resolve => { finishNavigation = resolve; })
      : true);

    await form.get('form').trigger('submit');
    await flushPromises();
    expect(calls.save.mock.calls[0][2].internal_note).toBe('Submitted revision');
    expect(note.element.matches(':disabled')).toBe(true);
    expect(form.get('[aria-label="invoicing.template_load_placeholder"]').element.matches(':disabled')).toBe(true);
    expect(form.getComponent({ name: 'StockLineSuggestField' }).props('enabled')).toBe(false);
    commit(lineId);
    await flushPromises();
    expect(calls.issue).toHaveBeenCalledOnce();
    expect(note.element.matches(':disabled')).toBe(true);
    finishIssue({ ok: true });
    await flushPromises();
    expect(calls.readDocument).toHaveBeenCalledWith(docId);
    expect(note.element.matches(':disabled')).toBe(true);
    finishNavigation();
    await flushPromises();
    expect(router.currentRoute.value.name).toBe('invoicing-invoice-show');
  });

  it('finishes applying a selected template before capturing the draft', async () => {
    const { form } = await openForm();
    let finishPreview!: (number: string) => void;
    calls.previewNumber.mockImplementationOnce(() => new Promise(resolve => { finishPreview = resolve; }));
    await form.get('[aria-label="invoicing.template_load_placeholder"]').setValue('template-1');
    await flushPromises();
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(calls.save).not.toHaveBeenCalled();
    finishPreview('INV42');
    await flushPromises();
    expect(calls.save.mock.calls[0][2]).toMatchObject({ title: 'invoicing.invoice_title_prefix INV42', internal_note: 'Template note' });
    expect(form.get('[role=status]').text()).toBe('invoicing.draft_saved_on_device');
  });

  it('keeps the fields editable when saving changes to an already issued invoice', async () => {
    calls.readDocument.mockReturnValue({ id: docId, status: 'issued', number: 'INV1' });
    const { form, router } = await openForm(docId);
    let commit!: (id: string) => void;
    calls.save.mockImplementationOnce((_evolu, _company, _payload, options) => {
      commit = options.onComplete;
      return { ok: true, value: { id: docId } };
    });
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(form.get('textarea[rows="2"]').element.matches(':disabled')).toBe(false);
    commit(lineId);
    await flushPromises();
    expect(calls.issue).not.toHaveBeenCalled();
    expect(router.currentRoute.value.name).toBe('invoicing-invoice-show');
  });

  it('waits for the full local commit before trying issuance and retains the ID when confirmation times out', async () => {
    const { form, router } = await openForm();
    let committed!: (id: string) => void;
    calls.save.mockImplementationOnce((_evolu, _company, _payload, options) => {
      committed = options.onComplete;
      return { ok: true, value: { id: docId } };
    });
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    try {
      await form.get('form').trigger('submit');
      await flushPromises();
      expect(router.currentRoute.value.params.documentId).toBe(docId);
      expect(calls.issue).not.toHaveBeenCalled();
      expect(form.find('[role=status]').exists()).toBe(false);

      await vi.advanceTimersByTimeAsync(10_000);
      expect(form.get('[role=alert]').text()).toBe('invoicing.document_save_unconfirmed');
      await form.get('form').trigger('submit');
      await flushPromises();
      expect(calls.save).toHaveBeenCalledOnce();

      committed(lineId);
      await flushPromises();
      expect(calls.save.mock.calls[1][3].documentId).toBe(docId);
      expect(calls.issue).toHaveBeenCalledOnce();
      expect(form.get('[role=status]').text()).toBe('invoicing.draft_saved_on_device');
    } finally {
      vi.useRealTimers();
    }
  });

  it('never issues or announces a saved draft when SQLite rolls back after the receipt', async () => {
    const { form, router } = await openForm();
    calls.readCommit.mockResolvedValue([]);
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(router.currentRoute.value.params.documentId).toBe(docId);
    expect(form.get('[role=alert]').text()).toBe('invoicing.document_save_missing');
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(calls.save).toHaveBeenCalledOnce();
    expect(form.find('[role=status]').exists()).toBe(false);
    expect(calls.issue).not.toHaveBeenCalled();
  });

  it('shows errors for failed local writes and other issuance failures', async () => {
    const { form } = await openForm();
    calls.save.mockReturnValueOnce({ ok: false, error: 'validation' });
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(form.get('[role=alert]').text()).toBe('invoicing.company_save_validation_error');
    expect(form.find('[role=status]').exists()).toBe(false);
    expect(calls.issue).not.toHaveBeenCalled();

    calls.issue.mockResolvedValueOnce({ ok: false, error: 'reserve_failed' });
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(form.get('[role=alert]').text()).toBe('invoicing.issue_error');
    expect(form.find('[role=status]').exists()).toBe(false);
  });
});
