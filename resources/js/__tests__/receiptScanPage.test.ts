import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import ReceiptScan from '@/pages/invoicing/ReceiptScan.vue';
import { receiptExpenseId } from '@/evolu/receiptExpenseImport';
import type { EkasaCode } from '@/utils/ekasaReceipt';
import { deriveReceiptScanSecretKey, parseReceiptScanFragment, receiptScanUrl, sealReceipt } from '@/services/receiptScanLink';

const mocks = vi.hoisted(() => ({ lookup: vi.fn(), count: vi.fn(), quota: vi.fn(), save: vi.fn(), photo: vi.fn(), update: vi.fn(), complete: vi.fn(),
  phrase: vi.fn(), items: vi.fn(), openLink: vi.fn(), closeLink: vi.fn(), deleteItem: vi.fn() }));
const PHRASE = 'abandon '.repeat(11) + 'about';
const LINK = 'link-1';
const company = ref('company-a');
const rows = ref<Record<string, unknown>[]>([]);
vi.mock('vue-i18n', async (original) => ({ ...(await original<typeof import('vue-i18n')>()), useI18n: () => ({ t: (key: string, values?: { count?: number }) => key.replace('invoicing.', '') + (values?.count ?? '') }) }));
vi.mock('vue-router', () => ({ useRouter: () => ({ replace: vi.fn() }), onBeforeRouteLeave: vi.fn(), onBeforeRouteUpdate: mocks.update }));
vi.mock('@/components/invoicing/InvoicingAppHeader.vue', () => ({ default: { template: '<i />' } }));
vi.mock('@/components/invoicing/InvoicingPageShell.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('@/components/invoicing/QrCameraScanner.vue', () => ({ default: { template: '<i><slot /></i>' } }));
vi.mock('@/evolu/flags', () => ({ isInvoicingLocalFirst: () => true }));
vi.mock('@/composables/useInvoicingLayout', () => ({ useInvoicingLayout: () => ({ companyId: company, rememberCompany: vi.fn() }) }));
vi.mock('@/composables/useInvoicingExpenses', () => ({ useInvoicingExpenses: () => ({ evolu: {}, expenseRows: rows, refresh: vi.fn() }) }));
vi.mock('@/evolu/manualExpenseAttachment', () => ({ saveManualExpenseAttachmentArchive: mocks.photo, hasCompleteExpenseAttachment: mocks.complete }));
vi.mock('@/evolu/receiptExpenseImport', async (original) => ({
  ...(await original<typeof import('@/evolu/receiptExpenseImport')>()), saveReceiptExpense: mocks.save,
  receiptScanId: async (_evolu: unknown, company: string, number: string) => `scan ${company} ${number}`,
}));
vi.mock('@/evolu/client', async () => ({ ...(await import('./expenseReconciliationTestSupport')).expenseTestQueryExports(), allContactsQuery: 'ui:contact' }));
vi.mock('@/services/api', () => ({ invoicingApi: { expenses: { ephemeral: { countReceiptScan: mocks.count, isdocQuota: mocks.quota } } },
  receiptScanApi: { items: mocks.items, openLink: mocks.openLink, closeLink: mocks.closeLink, deleteItem: mocks.deleteItem } }));
vi.mock('@/services/accountSeed', async (original) => ({ ...(await original<typeof import('@/services/accountSeed')>()), getStoredAccountMnemonic: () => mocks.phrase() }));
vi.mock('@/utils/receiptPhoto', () => ({ readPhotoCodes: vi.fn(), compactReceiptPhoto: async (file: File) => file }));
vi.mock('@/utils/ekasaReceipt', async (original) => ({ ...(await original<typeof import('@/utils/ekasaReceipt')>()), lookupEkasaReceipt: mocks.lookup }));

const id = (digit: number) => `O-${String(digit).repeat(32)}`;
/** The seller's code of the same receipt. */
const okp = (digit: number) => Array(5).fill(String(digit).repeat(8)).join('-');
const quota = (free_remaining: number) => ({ unlimited: false, free_remaining, purchased_credits: 0, can_extract: free_remaining > 0 });
const exhausted = { response: { status: 422, data: { errors: { quota: ['limit'] } } } };

/** What the QR code of a receipt states. */
const code = (digit: number) => digit === 9 ? `${okp(9)}:88812345678900001:261209101500:42:10.00` : id(digit);

/** Receipt 9 has an offline code that eKasa does not know yet; the others were bought on the day given by their digit. */
async function scan(...digits: number[]) {
  const page = mount(ReceiptScan, { global: { stubs: { RouterLink: true } } });
  for (const digit of digits) {
    await page.get('#receipt-code').setValue(code(digit));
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

/** jsdom has no object URLs. The photo that the page shows for review. */
const shown = new Map<string, Blob>();
let urls = 0;
URL.createObjectURL = (blob) => { const url = `blob:${++urls}`; shown.set(url, blob as Blob); return url; };
URL.revokeObjectURL = (url) => { shown.delete(url); };
const preview = (page: Awaited<ReturnType<typeof scan>>) => {
  const image = page.find('article img');
  return image.exists() ? shown.get(image.attributes('src')!) : undefined;
};

const savePhoto = async (view: Pick<Awaited<ReturnType<typeof scan>>, 'findAll'>) => {
  await view.findAll('button').find((item) => item.text() === 'receipt_scan_save_photo')!.trigger('click');
  await flushPromises();
};

enableAutoUnmount(afterEach);
beforeEach(() => {
  Object.values(mocks).forEach((mock) => mock.mockReset());
  company.value = 'company-a';
  mocks.phrase.mockReturnValue(PHRASE);
  mocks.items.mockResolvedValue({ data: [], more: false, link: null });
  mocks.deleteItem.mockResolvedValue(undefined);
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
    // Without an opener the new tab would ask for the recovery phrase.
    expect(page.get('article router-link-stub').attributes()).toMatchObject({ target: '_blank', rel: 'opener' });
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
    await page.findAll('button').find((button) => button.text() === 'receipt_scan_save_photo')!.trigger('click');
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
      expect(article.text()).not.toContain('receipt_scan_save_photo');
      await attach(article.get('input[type=file]'));
      await savePhoto(article);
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
    // The user sees the photo before it is saved.
    expect(preview(page)).toBeInstanceOf(File);
    expect(mocks.photo).not.toHaveBeenCalled();
    await savePhoto(page);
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
    await savePhoto(page);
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
    await page.findAll('button').find((button) => button.text() === 'receipt_scan_save_photo')!.trigger('click');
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

  describe('with a phone', () => {
    const target = (companyId: string) => parseReceiptScanFragment(new URL(receiptScanUrl('https://app.test', 'a'.repeat(40),
      deriveReceiptScanSecretKey(PHRASE, companyId, LINK), companyId, 'sk')).hash)!;
    const sent = async (idOnServer: number, digit: number, options: { photo?: boolean; companyId?: string } = {}) => ({
      id: idOnServer, link: LINK, sealed: await sealReceipt(target(options.companyId ?? 'company-a'), code(digit), options.photo ? new Uint8Array([1, 2]) : null),
    });
    const inbox = (data: unknown[]) => mocks.items.mockResolvedValueOnce({ data, more: false, link: null });
    /** Opening the page asks for what the phone sent earlier. */
    const visit = async (count: number) => {
      const page = await scan();
      await vi.waitFor(() => { if (page.findAll('article').length !== count) throw new Error('not received yet'); }, 5_000);
      await flushPromises();
      return page;
    };

    it('takes a receipt over and deletes its copy only after it was saved', async () => {
      inbox([await sent(7, 1), await sent(8, 2)]);
      const page = await visit(2);
      expect(mocks.deleteItem).not.toHaveBeenCalled();
      await page.findAll('article')[0]!.findAll('button').find((button) => button.text() === 'receipt_scan_remove')!.trigger('click');
      expect(mocks.deleteItem.mock.calls).toEqual([[8]]);
      mocks.count.mockRejectedValueOnce(new Error('Network Error'));
      await save(page);
      expect(mocks.deleteItem).toHaveBeenCalledTimes(1);
      await save(page);
      expect(mocks.save).toHaveBeenCalledTimes(1);
      expect(mocks.deleteItem.mock.calls).toEqual([[8], [7]]);
    });

    it('joins a photo that follows its receipt and saves it with the expense', async () => {
      inbox([await sent(1, 9), await sent(2, 9, { photo: true })]);
      const page = await visit(1);
      await vi.waitFor(() => expect(page.text()).toContain('receipt_scan_photo_kept'));
      const article = page.get('article');
      // Whoever has the QR code can send any picture, so the user sees it before saving.
      const photo = preview(page);
      expect(photo).toBeInstanceOf(File);
      await article.get('input[type=date]').setValue('2026-12-20');
      await article.get('input[type=number]').setValue('5');
      await article.get('input[type=checkbox]').setValue(true);
      await save(page);
      expect(mocks.photo).toHaveBeenCalledTimes(1);
      expect(mocks.photo.mock.calls[0]![1].file).toBe(photo);
      expect(mocks.deleteItem.mock.calls).toEqual([[1], [2]]);
      expect(shown.size).toBe(0);
    });

    it('keeps another photo of the receipt on the server, because the user has not seen it', async () => {
      const data = [await sent(1, 9, { photo: true }), await sent(2, 9, { photo: true }), await sent(3, 1), await sent(4, 1, { photo: true }), await sent(5, 1, { photo: true })];
      mocks.items.mockResolvedValueOnce({ data, more: false, link: 'shown-elsewhere' });
      const page = await visit(2);
      // The link is announced once everything the phone sent was read.
      await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_hidden'));
      const article = page.findAll('article')[1]!;
      await article.get('input[type=date]').setValue('2026-12-20');
      await article.get('input[type=number]').setValue('5');
      await article.get('input[type=checkbox]').setValue(true);
      await save(page);
      expect(mocks.photo).toHaveBeenCalledTimes(1);
      // The photos of a receipt that eKasa confirms are not needed.
      expect(mocks.deleteItem.mock.calls.flat().sort()).toEqual([1, 3, 4, 5]);
      await article.findAll('button').find((item) => item.text() === 'receipt_scan_remove')!.trigger('click');
      await flushPromises();
      expect(mocks.deleteItem.mock.calls.flat().sort()).toEqual([1, 2, 3, 4, 5]);
    });

    it.each([false, true])('stores the photo when the visit that saved the expense ended before that, photo before the check %s', async (early) => {
      rows.value = [{ id: receiptExpenseId('company-a', okp(9)), companyId: 'company-a', status: 'paid', cancelledAt: null,
        internalNumber: 'N9', externalNumber: okp(9), supplierName: 'Shop', title: 'Shop', issueDate: '2026-12-20', total: '5.00', currency: 'EUR' }];
      mocks.complete.mockResolvedValue(false);
      let checked = (_complete: boolean) => {};
      if (early) mocks.complete.mockReturnValue(new Promise((resolve) => { checked = resolve; }));
      inbox([await sent(1, 9), await sent(2, 9, { photo: true })]);
      const page = await visit(1);
      if (early) {
        await vi.waitFor(() => expect(preview(page)).toBeInstanceOf(File));
        // Not promised before it is known whether the expense has a photo.
        expect(page.text()).not.toContain('receipt_scan_photo_kept');
        checked(false);
      }
      // Whoever has the QR code can send a photo, so it is not added to a saved expense by itself.
      await vi.waitFor(() => expect(page.text()).toContain('receipt_scan_save_photo'));
      expect(mocks.photo).not.toHaveBeenCalled();
      await page.findAll('button').find((item) => item.text() === 'receipt_scan_save_photo')!.trigger('click');
      await vi.waitFor(() => expect(page.text()).toContain('receipt_scan_status_saved'));
      expect(mocks.photo.mock.calls.map((call) => call[1].expenseId)).toEqual([rows.value[0]!.id]);
      expect(mocks.save).not.toHaveBeenCalled();
      expect(mocks.deleteItem.mock.calls).toEqual([[1], [2]]);
    });

    it('stores a photo that arrives while its receipt is being saved only when the user selects it', async () => {
      inbox([await sent(1, 9)]);
      const page = await visit(1);
      const article = page.get('article');
      await article.get('input[type=date]').setValue('2026-12-20');
      await article.get('input[type=number]').setValue('5');
      await article.get('input[type=checkbox]').setValue(true);
      let finish = (_value: unknown) => {};
      mocks.save.mockReturnValueOnce(new Promise((resolve) => { finish = resolve; }));
      await save(page);
      let arrive = (_value: unknown) => {};
      mocks.items.mockReturnValueOnce(new Promise((resolve) => { arrive = resolve; }));
      mocks.openLink.mockResolvedValue({ id: LINK, token: 'a'.repeat(40), expires_at: '' });
      await page.findAll('button').find((button) => button.text() === 'receipt_phone_start')!.trigger('click');
      await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_stop'));
      // The QR code goes away once everything the phone sent was read.
      arrive({ data: [await sent(2, 9, { photo: true })], more: false, link: null });
      await vi.waitFor(() => expect(page.text()).not.toContain('receipt_phone_stop'));
      finish({ ok: true, expenseId: 'expense' });
      await flushPromises();
      expect(mocks.photo).not.toHaveBeenCalled();
      expect(mocks.deleteItem).not.toHaveBeenCalled();
      expect(preview(page)).toBeInstanceOf(File);
      await button(page, 'receipt_scan_save_photo').trigger('click');
      await flushPromises();
      expect(mocks.photo.mock.calls.map((call) => call[1].expenseId)).toEqual(['expense']);
      expect(mocks.deleteItem.mock.calls).toEqual([[1], [2]]);
    });

    it('offers to store a photo that arrives while another receipt is being saved', async () => {
      rows.value = [{ id: receiptExpenseId('company-a', okp(9)), companyId: 'company-a', status: 'paid', cancelledAt: null,
        internalNumber: 'N9', externalNumber: okp(9), supplierName: 'Shop', title: 'Shop', issueDate: '2026-12-20', total: '5.00', currency: 'EUR' }];
      let checked = (_complete: boolean) => {};
      mocks.complete.mockReturnValue(new Promise((resolve) => { checked = resolve; }));
      inbox([await sent(1, 1), await sent(2, 9), await sent(3, 9, { photo: true })]);
      const page = await visit(2);
      await vi.waitFor(() => expect(preview(page)).toBeInstanceOf(File));
      let finish = (_value: unknown) => {};
      mocks.save.mockReturnValueOnce(new Promise((resolve) => { finish = resolve; }));
      await save(page);
      checked(false);
      await flushPromises();
      finish({ ok: true, expenseId: 'expense' });
      await flushPromises();
      expect(mocks.photo).not.toHaveBeenCalled();
      await page.findAll('button').find((item) => item.text() === 'receipt_scan_save_photo')!.trigger('click');
      await flushPromises();
      expect(mocks.photo).toHaveBeenCalledTimes(1);
      expect(mocks.deleteItem.mock.calls.flat().sort()).toEqual([1, 2, 3]);
    });

    it('asks for nothing after the page was left while the QR code was being created', async () => {
      const page = await scan();
      let answer = (_value: unknown) => {};
      mocks.openLink.mockReturnValueOnce(new Promise((resolve) => { answer = resolve; }));
      await page.findAll('button').find((button) => button.text() === 'receipt_phone_start')!.trigger('click');
      page.unmount();
      mocks.items.mockClear();
      answer({ id: LINK, token: 'a'.repeat(40), expires_at: '' });
      await flushPromises();
      expect(mocks.items).not.toHaveBeenCalled();
    });

    it('does not end a working link when the new QR code could not be shown', async () => {
      const page = await scan();
      mocks.phrase.mockReturnValueOnce(null);
      await button(page, 'receipt_phone_start').trigger('click');
      await flushPromises();
      expect(mocks.openLink).not.toHaveBeenCalled();
      expect(page.text()).toContain('receipt_phone_failed');
    });

    it('leaves the receipts of another company for its own page', async () => {
      inbox([await sent(3, 1, { companyId: 'company-b' }), await sent(4, 2)]);
      const page = await visit(1);
      expect(page.text()).toContain('receipt_phone_elsewhere1');
      expect(mocks.deleteItem).not.toHaveBeenCalled();
      const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValue(true);
      const deleteThem = () => page.findAll('button').find((item) => item.text() === 'receipt_phone_elsewhere_remove')!.trigger('click').then(flushPromises);
      await deleteThem();
      expect(mocks.deleteItem).not.toHaveBeenCalled();
      mocks.deleteItem.mockRejectedValueOnce(new Error('Network Error'));
      await deleteThem();
      expect(page.text()).toContain('receipt_phone_remove_failed');
      expect(page.text()).toContain('receipt_phone_elsewhere1');
      await deleteThem();
      expect(page.text()).not.toContain('receipt_phone_elsewhere');
      expect(mocks.deleteItem.mock.calls).toEqual([[3], [3]]);
      confirm.mockRestore();
      mocks.items.mockClear();
      inbox([await sent(3, 3, { companyId: 'company-b' })]);
      company.value = 'company-b';
      await vi.waitFor(() => expect(page.text()).toContain(id(3)));
      expect(mocks.items).toHaveBeenCalledWith(0);
      expect(page.text()).not.toContain('receipt_phone_elsewhere');
    });

    const button = (page: Awaited<ReturnType<typeof scan>>, name: string) => page.findAll('button').find((item) => item.text() === name)!;

    it('keeps a removed receipt listed until its copy is deleted', async () => {
      inbox([await sent(7, 1)]);
      const page = await visit(1);
      mocks.deleteItem.mockRejectedValueOnce(new Error('Network Error'));
      await button(page, 'receipt_scan_remove').trigger('click');
      expect(button(page, 'receipt_scan_save0').attributes('disabled')).toBeDefined();
      await flushPromises();
      expect(page.get('article').text()).toContain('receipt_phone_remove_failed');
      expect(button(page, 'receipt_scan_save1').attributes('disabled')).toBeUndefined();
      await button(page, 'receipt_scan_remove').trigger('click');
      await flushPromises();
      expect(page.find('article').exists()).toBe(false);
      expect(mocks.deleteItem.mock.calls).toEqual([[7], [7]]);
    });

    it('stores no photo for a receipt that is being removed', async () => {
      rows.value = [{ id: receiptExpenseId('company-a', okp(9)), companyId: 'company-a', status: 'paid', cancelledAt: null,
        internalNumber: 'N9', externalNumber: okp(9), supplierName: 'Shop', title: 'Shop', issueDate: '2026-12-20', total: '5.00', currency: 'EUR' }];
      mocks.complete.mockResolvedValue(false);
      inbox([await sent(1, 9)]);
      const page = await visit(1);
      await vi.waitFor(() => expect(page.find('article input[type=file]').exists()).toBe(true));
      const field = page.get('article input[type=file]');
      let refuse = (_error: Error) => {};
      mocks.deleteItem.mockReturnValueOnce(new Promise<void>((_resolve, reject) => { refuse = reject; }));
      await button(page, 'receipt_scan_remove').trigger('click');
      expect(page.find('article input[type=file]').exists()).toBe(false);
      // The file dialog may have been open already.
      await attach(field);
      await flushPromises();
      expect(mocks.photo).not.toHaveBeenCalled();
      refuse(new Error('Network Error'));
      await flushPromises();
      await button(page, 'receipt_scan_save_photo').trigger('click');
      await flushPromises();
      expect(mocks.photo).toHaveBeenCalledTimes(1);
    });

    it('keeps a removed receipt listed when a copy that arrives meanwhile cannot be deleted', async () => {
      inbox([await sent(7, 1)]);
      const page = await visit(1);
      let deleted = () => {};
      mocks.deleteItem.mockReturnValueOnce(new Promise<void>((resolve) => { deleted = resolve; })).mockRejectedValueOnce(new Error('Network Error'));
      await button(page, 'receipt_scan_remove').trigger('click');
      mocks.openLink.mockResolvedValue({ id: LINK, token: 'a'.repeat(40), expires_at: '' });
      inbox([await sent(8, 1, { photo: true })]);
      await button(page, 'receipt_phone_start').trigger('click');
      await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_stop'));
      // The QR code goes away once everything the phone sent was read.
      await vi.waitFor(() => expect(page.text()).not.toContain('receipt_phone_stop'));
      deleted();
      await flushPromises();
      expect(mocks.deleteItem.mock.calls).toEqual([[7], [8]]);
      expect(page.get('article').text()).toContain('receipt_phone_remove_failed');
    });

    it('offers a photo that arrives during a removal that fails, so that it is not deleted unseen', async () => {
      rows.value = [{ id: receiptExpenseId('company-a', okp(9)), companyId: 'company-a', status: 'paid', cancelledAt: null,
        internalNumber: 'N9', externalNumber: okp(9), supplierName: 'Shop', title: 'Shop', issueDate: '2026-12-20', total: '5.00', currency: 'EUR' }];
      mocks.complete.mockResolvedValue(false);
      inbox([await sent(7, 9)]);
      const page = await visit(1);
      await vi.waitFor(() => expect(page.find('article input[type=file]').exists()).toBe(true));
      let refuse = (_error: Error) => {};
      mocks.deleteItem.mockReturnValueOnce(new Promise<void>((_resolve, reject) => { refuse = reject; }));
      await button(page, 'receipt_scan_remove').trigger('click');
      mocks.openLink.mockResolvedValue({ id: LINK, token: 'a'.repeat(40), expires_at: '' });
      inbox([await sent(8, 9, { photo: true })]);
      await button(page, 'receipt_phone_start').trigger('click');
      await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_stop'));
      await vi.waitFor(() => expect(page.text()).not.toContain('receipt_phone_stop'));
      expect(preview(page)).toBeUndefined();
      refuse(new Error('Network Error'));
      await flushPromises();
      expect(preview(page)).toBeInstanceOf(File);
      await button(page, 'receipt_scan_save_photo').trigger('click');
      await flushPromises();
      expect(mocks.photo).toHaveBeenCalledTimes(1);
      expect(mocks.deleteItem.mock.calls).toEqual([[7], [7], [8]]);
    });

    it('warns before leaving only when something was changed on the computer', async () => {
      inbox([await sent(7, 1)]);
      const page = await visit(1);
      const warns = () => !window.dispatchEvent(new Event('beforeunload', { cancelable: true }));
      expect(warns()).toBe(false);
      await page.get('article input[type=text]').setValue('Corrected name');
      expect(warns()).toBe(true);
    });

    it('does not accept a receipt for a company whose link did not admit it', async () => {
      const forged = { id: 5, link: 'link-2', sealed: await sealReceipt(target('company-a'), code(1), null) };
      inbox([forged, await sent(6, 2)]);
      const page = await visit(1);
      expect(page.text()).not.toContain(id(1));
      expect(page.text()).toContain('receipt_phone_elsewhere1');
    });

    describe('while the page stays open', () => {
      beforeEach(() => { vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] }); });
      afterEach(() => { vi.useRealTimers(); });

      it('continues after a failure where it stopped, and asks less often without a link', async () => {
        inbox([]);
        mocks.items.mockReset();
        mocks.items.mockResolvedValueOnce({ data: [await sent(7, 1)], more: true, link: null }).mockRejectedValueOnce(new Error('Network Error'))
          .mockResolvedValue({ data: [], more: false, link: null });
        await scan();
        await vi.waitFor(() => expect(mocks.items).toHaveBeenCalledTimes(2));
        await flushPromises();
        await vi.advanceTimersByTimeAsync(4_000);
        expect(mocks.items.mock.calls).toEqual([[0], [7], [7]]);
        await vi.advanceTimersByTimeAsync(29_000);
        expect(mocks.items).toHaveBeenCalledTimes(3);
        // Another device may have opened a link meanwhile.
        await vi.advanceTimersByTimeAsync(1_000);
        expect(mocks.items).toHaveBeenCalledTimes(4);
      });
    });

    it('stops the shown link and hides the code of one that was replaced elsewhere', async () => {
      const page = await scan();
      mocks.openLink.mockResolvedValue({ id: LINK, token: 'a'.repeat(40), expires_at: '' });
      mocks.items.mockResolvedValueOnce({ data: [], more: false, link: LINK });
      await button(page, 'receipt_phone_start').trigger('click');
      await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_stop'));
      await button(page, 'receipt_phone_stop').trigger('click');
      await flushPromises();
      expect(mocks.closeLink.mock.calls).toEqual([[LINK]]);
      mocks.items.mockResolvedValue({ data: [], more: false, link: 'link-of-another-tab' });
      await button(page, 'receipt_phone_start').trigger('click');
      await flushPromises();
      expect(page.text()).toContain('receipt_phone_hidden');
      expect(page.text()).not.toContain('receipt_phone_qr_hint');
    });

    it('stops a link whose QR code it cannot show, also after switching the company', async () => {
      mocks.items.mockResolvedValue({ data: [], more: false, link: LINK });
      const page = await scan();
      await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_hidden'));
      let late = (_value: unknown) => {};
      mocks.items.mockReturnValueOnce(new Promise((resolve) => { late = resolve; }));
      company.value = 'company-b';
      await flushPromises();
      mocks.closeLink.mockRejectedValueOnce(new Error('Network Error'));
      await button(page, 'receipt_phone_stop').trigger('click');
      await flushPromises();
      expect(page.text()).toContain('receipt_phone_stop_failed');
      expect(page.text()).toContain('receipt_phone_hidden');
      mocks.items.mockResolvedValue({ data: [], more: false, link: null });
      await button(page, 'receipt_phone_stop').trigger('click');
      await flushPromises();
      // The answer to a question asked before the link ended must not bring it back.
      late({ data: [], more: false, link: LINK });
      await flushPromises();
      expect(mocks.closeLink.mock.calls).toEqual([[LINK], [LINK]]);
      expect(page.text()).not.toMatch(/receipt_phone_(stop|hidden)|failed/);
    });

    it('asks for nothing after the page was left while the link was being stopped', async () => {
      mocks.items.mockResolvedValue({ data: [], more: false, link: LINK });
      const page = await scan();
      await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_hidden'));
      let ended = () => {};
      mocks.closeLink.mockReturnValueOnce(new Promise<void>((resolve) => { ended = resolve; }));
      await button(page, 'receipt_phone_stop').trigger('click');
      page.unmount();
      mocks.items.mockClear();
      ended();
      await flushPromises();
      expect(mocks.items).not.toHaveBeenCalled();
    });

    it('shows the QR code until the phone may no longer send', async () => {
      const page = await scan();
      mocks.openLink.mockResolvedValue({ id: LINK, token: 'a'.repeat(40), expires_at: '' });
      mocks.items.mockResolvedValue({ data: [], more: false, link: LINK });
      const button = (name: string) => page.findAll('button').find((item) => item.text() === name);
      await button('receipt_phone_start')!.trigger('click');
      await vi.waitFor(() => expect(page.find('img').attributes('src')).toMatch(/^data:image/));
      mocks.closeLink.mockRejectedValueOnce(new Error('Network Error'));
      await button('receipt_phone_stop')!.trigger('click');
      await flushPromises();
      // The phone can still send, so the code and the button stay.
      expect(page.text()).toContain('receipt_phone_stop_failed');
      expect(page.find('img').exists()).toBe(true);
      mocks.items.mockResolvedValue({ data: [], more: false, link: null });
      await button('receipt_phone_stop')!.trigger('click');
      await flushPromises();
      expect(mocks.closeLink).toHaveBeenCalledTimes(2);
      expect(page.find('img').exists()).toBe(false);
      expect(page.text()).not.toContain('failed');
    });
  });
});
