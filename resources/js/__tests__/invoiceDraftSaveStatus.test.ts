import { enableAutoUnmount, flushPromises, shallowMount } from '@vue/test-utils';
import { ref } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import InvoiceForm from '@/pages/invoicing/InvoiceForm.vue';

const calls = vi.hoisted(() => ({
  refresh: vi.fn(), previewNumber: vi.fn(), readDocument: vi.fn(), save: vi.fn(), readCommit: vi.fn(), issue: vi.fn(), pdf: vi.fn(), resolveCompany: vi.fn(),
}));
const server = vi.hoisted(() => ({ localFirst: true, update: vi.fn(), issue: vi.fn() }));
const companyId = 'synthetic-company';
const docId = 'synthetic-draft';
const lineId = 'synthetic-new-line';
type StoredDocument = { id: string; companyId: string; status: string };
const documentRows = ref<StoredDocument[]>([]);
vi.mock('vue-i18n', async (load) => ({
  ...await load<typeof import('vue-i18n')>(),
  useI18n: () => ({ t: (key: string) => key, locale: ref('en') }),
}));
vi.mock('@/evolu/relaySyncWait', () => ({}));
vi.mock('@/evolu/flags', () => ({ isInvoicingLocalFirst: () => server.localFirst }));
vi.mock('@/services/api', async load => ({
  ...await load<typeof import('@/services/api')>(),
  invoicingApi: {
    companies: { get: async (id: string) => ({ id, legal_name: id }) },
    contacts: { list: async () => ({ data: [] }) },
    warehouses: { list: async () => [] },
    documents: {
      get: async (company: string, id: string) => ({ id, company_id: company, status: 'draft', number: 'INV1', internal_note: id }),
      update: server.update, action: server.issue,
    },
  },
}));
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
    companyRows: ref([{ id: companyId }, { id: 'company-B' }]), documentRows,
    companyApi: (id: string) => ({ id, legal_name: id }), contactsForCompany: () => [],
    documentApi: calls.readDocument, previewNumberAsync: calls.previewNumber, refreshAll: calls.refresh,
    saveOptions: () => ({}), issueLocalDocumentAsync: calls.issue,
    saveLocalDocument(evolu: unknown, ownerCompanyId: string, payload: unknown, options: { onComplete: (id: string) => void }) {
      const result = calls.save(evolu, ownerCompanyId, payload, {
        ...options,
        onComplete: (line: string) => {
          if (!documentRows.value.some(row => row.id === result.value.id)) {
            documentRows.value.push({ id: result.value.id, companyId: ownerCompanyId, status: 'draft' });
          }
          options.onComplete(line);
        },
      });
      return result;
    },
  }),
}));

function deferred<T>() {
  let resolve!: (value: T) => void;
  const promise = new Promise<T>(done => { resolve = done; });
  return { promise, resolve };
}

enableAutoUnmount(afterEach);
async function openForm(existingId?: string, persisted = true) {
  if (existingId && persisted) documentRows.value.push({ id: existingId, companyId, status: 'draft' });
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
    server.localFirst = true;
    documentRows.value = [
      { id: 'other-draft', companyId, status: 'draft' },
      { id: 'draft-B', companyId: 'company-B', status: 'draft' },
    ];
    calls.readDocument.mockImplementation((id: string) => {
      const row = documentRows.value.find(doc => doc.id === id);
      return row && { id, company_id: row.companyId, status: row.status, internal_note: id };
    });
    calls.save.mockImplementation((_evolu, _company, _payload, options) => {
      queueMicrotask(() => options.onComplete(lineId));
      return { ok: true, value: { id: options.documentId ?? docId } };
    });
    calls.previewNumber.mockResolvedValue('INV1');
    calls.readCommit.mockResolvedValue([{ id: lineId }]);
    calls.issue.mockResolvedValue({ ok: false, error: 'issue_requires_online' });
    calls.resolveCompany.mockResolvedValue('synthetic-bridge');
  });

  it('keeps the saved draft for repeated offline edits and exports once after a successful retry', async () => {
    calls.readDocument.mockReturnValue({ id: docId, company_id: companyId, status: 'draft', internal_note: 'Earlier local revision', lines: [] });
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

  it('abandons a queued template save after leaving and returning to the same company and document', async () => {
    const { form, router } = await openForm(docId);
    const preview = deferred<string>();
    calls.previewNumber.mockReturnValueOnce(preview.promise);
    await form.get('[aria-label="invoicing.template_load_placeholder"]').setValue('template-1');
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(calls.save).not.toHaveBeenCalled();
    await router.push({ name: 'invoicing-invoice-edit', params: { companyId: 'company-B', documentId: docId } });
    await router.push({ name: 'invoicing-invoice-edit', params: { companyId, documentId: docId } });
    preview.resolve('INV42');
    await flushPromises();
    expect(calls.save).not.toHaveBeenCalled();
    expect(form.find('[role=status]').exists()).toBe(false);
  });

  it.each(['refresh', 'commit'] as const)('does not continue the old save after switching documents during %s', async phase => {
    const { form, router } = await openForm(docId);
    const refresh = deferred<void>();
    const commit = deferred<{ id: string }[]>();
    if (phase === 'refresh') calls.refresh.mockReturnValueOnce(refresh.promise);
    else calls.readCommit.mockReturnValueOnce(commit.promise);
    await form.get('form').trigger('submit');
    await flushPromises();
    const writes = phase === 'commit' ? 1 : 0;
    expect(calls.save).toHaveBeenCalledTimes(writes);
    await router.push({ name: 'invoicing-invoice-edit', params: { companyId, documentId: 'other-draft' } });
    refresh.resolve();
    commit.resolve([{ id: lineId }]);
    await flushPromises();
    expect(calls.save).toHaveBeenCalledTimes(writes);
    expect(calls.issue).not.toHaveBeenCalled();
    expect(form.find('[role=alert]').exists()).toBe(false);
    expect(form.find('[role=status]').exists()).toBe(false);
  });

  it.each(['issue', 'issue refusal', 'bridge', 'download'] as const)('keeps the second editor when the first %s completes', async phase => {
    const { form, router } = await openForm(docId);
    const waitingOnIssue = phase === 'issue' || phase === 'issue refusal';
    const issue = deferred<{ ok: boolean; error?: string }>();
    const bridge = deferred<string>();
    const download = deferred<void>();
    calls.issue.mockReturnValueOnce(waitingOnIssue ? issue.promise : Promise.resolve({ ok: true }));
    if (phase === 'bridge') calls.resolveCompany.mockReturnValueOnce(bridge.promise);
    if (phase === 'download') calls.pdf.mockReturnValueOnce(download.promise);
    await form.findAll('button').find(button => button.text() === 'invoicing.save_and_pdf')!.trigger('click');
    await flushPromises();
    expect(calls.issue).toHaveBeenCalledOnce();
    expect(calls.resolveCompany).toHaveBeenCalledTimes(waitingOnIssue ? 0 : 1);
    expect(calls.pdf).toHaveBeenCalledTimes(phase === 'download' ? 1 : 0);
    const destination = { companyId: 'company-B', documentId: 'draft-B' };
    await router.push({ name: 'invoicing-invoice-edit', params: destination });
    await flushPromises();
    expect(form.get<HTMLTextAreaElement>('textarea[rows="2"]').element.value).toBe('draft-B');
    issue.resolve(phase === 'issue refusal' ? { ok: false, error: 'reserve_failed' } : { ok: true });
    bridge.resolve('bridge-A');
    download.resolve();
    await flushPromises();
    expect(router.currentRoute.value.name).toBe('invoicing-invoice-edit');
    expect(router.currentRoute.value.params).toEqual(destination);
    expect(form.get<HTMLTextAreaElement>('textarea[rows="2"]').element.value).toBe('draft-B');
    expect(form.find('[role=alert]').exists()).toBe(false);
    expect(form.find('[role=status]').exists()).toBe(false);
    expect(calls.pdf).toHaveBeenCalledTimes(phase === 'download' ? 1 : 0);
  });

  it.each([false, true])('finishes a server draft update only in the same editor (navigate away %s)', async navigateAway => {
    server.localFirst = false;
    const update = deferred<void>();
    server.update.mockReturnValueOnce(update.promise);
    server.issue.mockResolvedValueOnce({ id: docId, company_id: companyId, status: 'issued', number: 'INV1' });
    const { form, router } = await openForm(docId);
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(server.update).toHaveBeenCalledWith(companyId, docId, expect.objectContaining({ internal_note: docId }));
    const destination = { companyId: 'company-B', documentId: 'draft-B' };
    if (navigateAway) await router.push({ name: 'invoicing-invoice-edit', params: destination });
    update.resolve();
    await flushPromises();
    if (navigateAway) {
      expect(server.issue).not.toHaveBeenCalled();
      expect(router.currentRoute.value.name).toBe('invoicing-invoice-edit');
      expect(router.currentRoute.value.params).toEqual(destination);
      expect(form.get<HTMLTextAreaElement>('textarea[rows="2"]').element.value).toBe('draft-B');
    } else {
      expect(server.issue).toHaveBeenCalledWith(companyId, docId, 'issue');
      expect(router.currentRoute.value.name).toBe('invoicing-invoice-show');
      expect(router.currentRoute.value.params).toEqual({ companyId, documentId: docId });
    }
  });

  it('does not save the previous form while the second document is loading', async () => {
    const { form, router } = await openForm(docId);
    const loading = deferred<void>();
    calls.refresh.mockReturnValueOnce(loading.promise);
    await router.push({ name: 'invoicing-invoice-edit', params: { companyId: 'company-B', documentId: 'draft-B' } });
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(calls.save).not.toHaveBeenCalled();
    loading.resolve();
    await flushPromises();
    expect(calls.save).not.toHaveBeenCalled();
    expect(form.get<HTMLTextAreaElement>('textarea[rows="2"]').element.value).toBe('draft-B');
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(calls.save).toHaveBeenCalledOnce();
    expect(calls.save.mock.calls[0].slice(1)).toMatchObject([
      'company-B', { internal_note: 'draft-B' }, { documentId: 'draft-B' },
    ]);
  });

  it.each(['missing-draft', 'draft-B', 'unreadable-draft'])('clears the previous invoice when %s cannot be loaded', async id => {
    const { form, router } = await openForm('other-draft', false);
    const note = form.get<HTMLTextAreaElement>('textarea[rows="2"]');
    expect(note.element.value).toBe('other-draft');
    if (id === 'unreadable-draft') {
      documentRows.value.push({ id, companyId, status: 'draft' });
      calls.readDocument.mockReturnValueOnce(null);
    }
    await router.push({ name: 'invoicing-invoice-edit', params: { companyId, documentId: id } });
    await flushPromises();

    expect(note.element.value).toBe('');
    expect(form.get('[role=alert]').text()).toBe('errors.not_found');
    expect(form.get<HTMLButtonElement>('button[type=submit]').element.disabled).toBe(true);
    await form.get('form').trigger('submit');
    expect(calls.save).not.toHaveBeenCalled();
    expect(calls.issue).not.toHaveBeenCalled();

    await router.push({ name: 'invoicing-invoice-edit', params: { companyId, documentId: 'other-draft' } });
    await flushPromises();
    expect(note.element.value).toBe('other-draft');
    expect(form.find('[role=alert]').exists()).toBe(false);
    expect(form.get<HTMLButtonElement>('button[type=submit]').element.disabled).toBe(false);
  });

  it('ignores a missing document result after navigation to a valid invoice', async () => {
    const { form, router } = await openForm(docId);
    const refresh = deferred<void>();
    calls.refresh.mockReturnValueOnce(refresh.promise);
    await router.push({ name: 'invoicing-invoice-edit', params: { companyId, documentId: 'missing-draft' } });
    await flushPromises();
    await router.push({ name: 'invoicing-invoice-edit', params: { companyId, documentId: 'other-draft' } });
    await flushPromises();
    refresh.resolve();
    await flushPromises();

    expect(form.get<HTMLTextAreaElement>('textarea[rows="2"]').element.value).toBe('other-draft');
    expect(form.find('[role=alert]').exists()).toBe(false);
    expect(form.get<HTMLButtonElement>('button[type=submit]').element.disabled).toBe(false);
  });

  it('does not issue or allocate a second draft when the new-to-edit navigation is refused', async () => {
    const { form, router } = await openForm();
    const allowNavigation = router.beforeEach(to => to.name !== 'invoicing-invoice-edit');
    await form.get('form').trigger('submit');
    await flushPromises();
    expect(router.currentRoute.value.name).toBe('invoicing-invoice-new');
    expect(calls.save).toHaveBeenCalledOnce();
    expect(calls.issue).not.toHaveBeenCalled();
    expect(form.find('[role=status]').exists()).toBe(false);

    allowNavigation();
    await form.get('textarea[rows="2"]').setValue('Edited after navigation was refused');
    await form.get('form').trigger('submit');
    await flushPromises();
    const inserts = calls.save.mock.calls.filter(([, , , options]) => !options.documentId);
    expect(inserts).toHaveLength(1);
    expect(calls.save).toHaveBeenCalledTimes(2);
    expect(calls.save.mock.calls[1].slice(1)).toMatchObject([
      companyId, { internal_note: 'Edited after navigation was refused' }, { documentId: docId },
    ]);
    expect(calls.issue).toHaveBeenCalledOnce();
    expect(router.currentRoute.value.params.documentId).toBe(docId);
    expect(form.get('[role=status]').text()).toBe('invoicing.draft_saved_on_device');
  });

  it('does not download or navigate after the submitting editor unmounts', async () => {
    const { form, router } = await openForm(docId);
    const issue = deferred<{ ok: boolean }>();
    calls.issue.mockReturnValueOnce(issue.promise);
    await form.findAll('button').find(button => button.text() === 'invoicing.save_and_pdf')!.trigger('click');
    await flushPromises();
    expect(calls.issue).toHaveBeenCalledOnce();
    const navigate = vi.spyOn(router, 'push');
    form.unmount();
    issue.resolve({ ok: true });
    await flushPromises();
    expect(calls.resolveCompany).not.toHaveBeenCalled();
    expect(calls.pdf).not.toHaveBeenCalled();
    expect(navigate).not.toHaveBeenCalled();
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
