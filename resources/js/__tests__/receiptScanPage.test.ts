import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import ReceiptScan from '@/pages/invoicing/ReceiptScan.vue';
import { receiptExpenseId } from '@/evolu/receiptExpenseImport';
import type { EkasaCode } from '@/utils/ekasaReceipt';

const mocks = vi.hoisted(() => ({ lookup: vi.fn(), count: vi.fn(), quota: vi.fn(), save: vi.fn(), photo: vi.fn(), update: vi.fn(), complete: vi.fn() }));
const rows = ref<Record<string, unknown>[]>([]);
vi.mock('vue-i18n', async (original) => ({ ...(await original<typeof import('vue-i18n')>()), useI18n: () => ({ t: (key: string, values?: { count?: number }) => key.replace('invoicing.', '') + (values?.count ?? '') }) }));
vi.mock('vue-router', () => ({ useRouter: () => ({ replace: vi.fn() }), onBeforeRouteLeave: vi.fn(), onBeforeRouteUpdate: mocks.update }));
vi.mock('@/components/invoicing/InvoicingAppHeader.vue', () => ({ default: { template: '<i />' } }));
vi.mock('@/components/invoicing/InvoicingPageShell.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('@/components/invoicing/QrCameraScanner.vue', () => ({ default: { template: '<i />' } }));
vi.mock('@/evolu/flags', () => ({ isInvoicingLocalFirst: () => true }));
vi.mock('@/composables/useInvoicingLayout', () => ({ useInvoicingLayout: () => ({ companyId: ref('company-a'), rememberCompany: vi.fn() }) }));
vi.mock('@/composables/useInvoicingExpenses', () => ({ useInvoicingExpenses: () => ({ evolu: {}, expenseRows: rows, refresh: vi.fn() }) }));
vi.mock('@/evolu/manualExpenseAttachment', () => ({ saveManualExpenseAttachmentArchive: mocks.photo, hasCompleteExpenseAttachment: mocks.complete }));
vi.mock('@/evolu/receiptExpenseImport', async (original) => ({
  ...(await original<typeof import('@/evolu/receiptExpenseImport')>()), saveReceiptExpense: mocks.save,
  receiptScanId: async (_evolu: unknown, company: string, number: string) => `scan ${company} ${number}`,
}));
vi.mock('@/evolu/client', async () => ({ ...(await import('./expenseReconciliationTestSupport')).expenseTestQueryExports(), allContactsQuery: 'ui:contact' }));
vi.mock('@/services/api', () => ({ invoicingApi: { expenses: { ephemeral: { countReceiptScan: mocks.count, isdocQuota: mocks.quota } } } }));
vi.mock('@/utils/receiptPhoto', () => ({ readPhotoCodes: vi.fn(), compactReceiptPhoto: async (file: File) => file }));
vi.mock('@/utils/ekasaReceipt', async (original) => ({ ...(await original<typeof import('@/utils/ekasaReceipt')>()), lookupEkasaReceipt: mocks.lookup }));

const id = (digit: number) => `O-${String(digit).repeat(32)}`;
/** The seller's code of the same receipt. */
const okp = (digit: number) => Array(5).fill(String(digit).repeat(8)).join('-');
const quota = (free_remaining: number) => ({ unlimited: false, free_remaining, purchased_credits: 0, can_extract: free_remaining > 0 });
const exhausted = { response: { status: 422, data: { errors: { quota: ['limit'] } } } };

/** Receipt 9 has an offline code that eKasa does not know yet; the others were bought on the day given by their digit. */
async function scan(...digits: number[]) {
  const page = mount(ReceiptScan, { global: { stubs: { RouterLink: true } } });
  for (const digit of digits) {
    await page.get('#receipt-code').setValue(digit === 9 ? `${okp(9)}:88812345678900001:261209101500:42:10.00` : id(digit));
    await page.get('form').trigger('submit');
    await flushPromises();
  }
  return page;
}
const save = async (page: Awaited<ReturnType<typeof scan>>) => { await page.get('.invoicing-btn-primary').trigger('click'); await flushPromises(); };
const attach = async (field: ReturnType<Awaited<ReturnType<typeof scan>>['get']>) => {
  Object.defineProperty(field.element, 'files', { value: [new File(['x'], 'receipt.jpg')] });
  await field.trigger('change');
};

beforeEach(() => {
  Object.values(mocks).forEach((mock) => mock.mockReset());
  rows.value = [];
  mocks.quota.mockResolvedValue(quota(5));
  mocks.count.mockResolvedValue(quota(4));
  mocks.save.mockImplementation(async (_evolu, _company, _payload, [number]: string[]) => ({ ok: true, expenseId: `expense-${number}` }));
  mocks.lookup.mockImplementation(async (code: EkasaCode) => code.kind === 'offline' ? { status: 'not_found' } : { status: 'found', receipt: {
    receiptId: code.key, sellerCode: okp(Number(code.key.at(-1))), kind: 'purchase', issueDate: `2026-12-0${code.key.at(-1)}`, total: '10.00', supplierName: 'Shop', registrationNumber: null,
    taxId: null, vatId: null, invoiceNumber: null, vat: [], items: [],
  } });
});

describe('receipt scanning page', () => {
  it('counts a verified receipt when it is saved and offers no photo for it', async () => {
    const page = await scan(1);
    expect(page.text()).toContain('receipt_scan_quota5');
    expect(mocks.count).not.toHaveBeenCalled();
    expect(page.find('article input[type=file]').exists()).toBe(false);
    await save(page);
    expect(mocks.count).toHaveBeenCalledTimes(1);
    expect(mocks.count.mock.calls[0]).toEqual([`scan company-a ${okp(1)}`]);
    expect(mocks.save).toHaveBeenCalledTimes(1);
    expect(page.text()).toContain('receipt_scan_quota4');
    expect(mocks.photo).not.toHaveBeenCalled();
  });

  it('saves the photo of a receipt whose amount was changed, and drops it when the amount is put back', async () => {
    const page = await scan(1, 2);
    for (const article of page.findAll('article')) {
      await article.get('input[type=number]').setValue('11');
      await attach(article.get('input[type=file]'));
    }
    await page.findAll('article')[0]!.get('input[type=number]').setValue('10');
    await save(page);
    expect(mocks.save).toHaveBeenCalledTimes(2);
    expect(mocks.photo).toHaveBeenCalledTimes(1);
    expect(mocks.photo.mock.calls[0]![1]).toMatchObject({ expenseId: `expense-${okp(1)}` });
  });

  it('at an exhausted limit saves a receipt filled in by hand and one that was already counted', async () => {
    const page = await scan(9, 1, 2);
    const manual = page.findAll('article')[2]!;
    await manual.get('input[type=date]').setValue('2026-12-20');
    await manual.get('input[type=number]').setValue('5');
    await manual.get('input[type=checkbox]').setValue(true);
    mocks.count.mockRejectedValueOnce(exhausted).mockResolvedValueOnce(quota(0));
    await save(page);
    expect(mocks.count).toHaveBeenCalledTimes(2);
    expect(mocks.save.mock.calls.map((call) => call[3][0])).toEqual([okp(2), okp(9)]);
    expect(page.text()).toContain('receipt_scan_quota_exceeded');
    expect(page.text()).toContain('receipt_scan_quota0');
  });

  it('keeps the batch as it is while it is being saved', async () => {
    const page = await scan(1, 2);
    let answer = (_value: unknown) => {};
    mocks.count.mockReturnValueOnce(new Promise((resolve) => { answer = resolve; }));
    await save(page);
    expect(page.text()).not.toContain('receipt_scan_remove');
    answer(quota(4));
    await flushPromises();
    expect(mocks.save).toHaveBeenCalledTimes(2);
    expect(page.text()).toContain('receipt_scan_remove');
  });

  it('offers another photo when the first one could not be saved', async () => {
    const page = await scan(1);
    await page.get('article input[type=number]').setValue('11');
    await attach(page.get('article input[type=file]'));
    mocks.photo.mockRejectedValueOnce(new Error('damaged'));
    await save(page);
    expect(page.text()).toContain('receipt_scan_status_photo_failed');
    expect(page.find('article input[type=file]').exists()).toBe(true);
    await page.findAll('button').find((button) => button.text() === 'common.retry')!.trigger('click');
    await flushPromises();
    expect(mocks.save).toHaveBeenCalledTimes(1);
    expect(mocks.photo).toHaveBeenCalledTimes(2);
    expect(page.text()).toContain('receipt_scan_status_saved');
  });

  it('offers to add the photo that an earlier visit did not finish saving', async () => {
    const saved = (digit: number, changes = {}) => ({ id: receiptExpenseId('company-a', okp(digit)), companyId: 'company-a',
      status: 'paid', cancelledAt: null, internalNumber: `N${digit}`, externalNumber: id(digit), supplierName: 'Shop', title: 'Shop',
      issueDate: `2026-12-0${digit}`, total: '10.00', currency: 'EUR', ...changes });
    // Confirmed by eKasa, edited by the user, and unknown to eKasa.
    rows.value = [saved(1), saved(2, { total: '11.00' }), saved(9)];
    mocks.complete.mockResolvedValue(false);
    const page = await scan(1, 2, 9);
    expect(mocks.complete.mock.calls.map((call) => call[2])).toEqual([rows.value[1]!.id, rows.value[2]!.id]);
    const [unknown, edited, confirmed] = page.findAll('article');
    expect(confirmed!.text()).toContain('receipt_scan_already_saved');
    for (const article of [unknown!, edited!]) {
      expect(article.text()).toContain('receipt_scan_status_photo_failed');
      expect(article.text()).not.toContain('common.retry');
      await attach(article.get('input[type=file]'));
      await flushPromises();
      expect(article.text()).toContain('receipt_scan_status_saved');
    }
    expect(mocks.photo.mock.calls.map((call) => call[1].expenseId)).toEqual([rows.value[2]!.id, rows.value[1]!.id]);
    expect(mocks.save).not.toHaveBeenCalled();
    expect(mocks.count).not.toHaveBeenCalled();
    page.unmount();
    mocks.complete.mockResolvedValue(true);
    expect((await scan(9)).text()).toContain('receipt_scan_already_saved');
  });

  it('knows an offline receipt entered by its registered number: its photo is still offered and it counts once', async () => {
    const offline = `${okp(1)}:88812345678900001:261201101500:42:10.00`;
    mocks.lookup.mockResolvedValue({ status: 'found', receipt: { receiptId: id(1), sellerCode: okp(1), kind: 'purchase', issueDate: '2026-12-01', total: '10.00',
      supplierName: 'Shop', registrationNumber: null, taxId: null, vatId: null, invoiceNumber: null, vat: [], items: [] } });
    const enter = async (text: string) => {
      const page = await scan();
      await page.get('#receipt-code').setValue(text);
      await page.get('form').trigger('submit');
      await flushPromises();
      return page;
    };
    const { receipt } = await mocks.lookup();
    // The answer to an offline code may lack either number.
    mocks.lookup.mockResolvedValueOnce({ status: 'found', receipt: { ...receipt, receiptId: null, sellerCode: null } });
    for (const text of [offline, offline, id(1)]) await save(await enter(text));
    expect(mocks.count.mock.calls).toEqual(Array(3).fill([`scan company-a ${okp(1)}`]));

    // Saved with another amount before the registration, without its photo.
    rows.value = [{ id: receiptExpenseId('company-a', okp(1)), companyId: 'company-a', status: 'paid', cancelledAt: null,
      internalNumber: 'N1', externalNumber: okp(1), supplierName: 'Shop', title: 'Shop', issueDate: '2026-12-01', total: '11.00', currency: 'EUR' }];
    mocks.complete.mockResolvedValue(false);
    const page = await enter(id(1));
    expect(page.get('article').text()).toContain('receipt_scan_status_photo_failed');
    await attach(page.get('article input[type=file]'));
    await flushPromises();
    expect(mocks.photo.mock.calls.map((call) => call[1].expenseId)).toEqual([rows.value[0]!.id]);
  });

  it.each(['not_found', 'unavailable'])('adds a receipt entered by its UID only after eKasa answers (%s)', async (status) => {
    mocks.lookup.mockResolvedValueOnce({ status });
    const page = await scan(1);
    expect(page.get('article').text()).toContain('receipt_scan_status_unidentified');
    for (const field of page.findAll('article input')) expect(field.attributes('disabled')).toBeDefined();
    await page.findAll('button').find((button) => button.text() === 'receipt_scan_verify_again')!.trigger('click');
    await flushPromises();
    expect(page.get('article').text()).toContain('receipt_scan_status_found');
    await save(page);
    expect(mocks.save.mock.calls.map((call) => call[3])).toEqual([[okp(1), id(1)]]);
  });

  it('moves a photo that waits for a cancelled expense to its replacement', async () => {
    const saved = (replaced: number, changes = {}) => ({ id: receiptExpenseId('company-a', okp(9), replaced), companyId: 'company-a',
      status: 'paid', cancelledAt: null, internalNumber: `N${replaced}`, externalNumber: okp(9), supplierName: 'Shop', title: 'Shop',
      issueDate: '2026-12-09', total: '10.00', currency: 'EUR', ...changes });
    rows.value = [saved(0)];
    mocks.complete.mockResolvedValue(false);
    mocks.photo.mockRejectedValueOnce(new Error('damaged'));
    const page = await scan(9);
    await attach(page.get('article input[type=file]'));
    await flushPromises();
    const [, { expenseId, assertCurrent }] = mocks.photo.mock.calls[0]!;
    expect(expenseId).toBe(saved(0).id);
    expect(() => assertCurrent(saved(0))).not.toThrow();
    const cancelled = saved(0, { status: 'cancelled', cancelledAt: '2026-12-14' });
    expect(() => assertCurrent(cancelled)).toThrow('expense_unavailable');

    // Cancelled in another tab: the receipt can be saved again.
    rows.value = [cancelled];
    await flushPromises();
    expect(page.get('article').text()).toContain('receipt_scan_status_not_found');
    expect(page.get('article input[type=checkbox]').attributes('disabled')).toBeUndefined();

    rows.value = [cancelled, saved(1)];
    await flushPromises();
    await page.findAll('button').find((button) => button.text() === 'common.retry')!.trigger('click');
    await flushPromises();
    expect(mocks.photo.mock.calls.map((call) => call[1].expenseId)).toEqual([saved(0).id, saved(1).id]);
    expect(page.text()).toContain('receipt_scan_status_saved');
  });

  it('never carries receipts over to another company', async () => {
    const page = await scan(1);
    const guard = mocks.update.mock.calls[0]![0] as (to: unknown, from: unknown) => boolean;
    const [from, to] = ['company-a', 'company-b'].map((companyId) => ({ params: { companyId } }));
    const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
    expect(guard(to, from)).toBe(false);
    expect(page.findAll('article')).toHaveLength(1);
    expect(guard(to, from)).toBe(true);
    await flushPromises();
    expect(page.findAll('article')).toHaveLength(0);
    confirm.mockRestore();
  });

  it('repeats a failed count under the same id', async () => {
    const page = await scan(1);
    mocks.count.mockRejectedValueOnce(new Error('Network Error'));
    await save(page);
    expect(page.text()).toContain('receipt_scan_count_failed');
    expect(mocks.save).not.toHaveBeenCalled();
    await save(page);
    expect(mocks.save).toHaveBeenCalledTimes(1);
    expect(mocks.count.mock.calls[0]).toEqual(mocks.count.mock.calls[1]);
  });
});
