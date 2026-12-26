import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Evolu } from '@evolu/common/local-first';
import type { ScannedReceipt } from '@/composables/useReceiptScan';
import { findPaidInvoiceExpense, findSimilarExpense, receiptAttachmentId, receiptExpenseId, receiptScanId, saveReceiptExpense } from '@/evolu/receiptExpenseImport';
import type { EvoluExpenseRow } from '@/evolu/expenseMap';
import type { CompanyId, InvoicingLocalSchema } from '@/evolu/schema';
import { parseEkasaCode } from '@/utils/ekasaReceipt';
import { receiptExpensePayload, receiptNumbers } from '@/utils/receiptExpensePayload';
import en from '@/locales/en.json';
import { installBankLocks } from './bankReconciliationTestSupport';
import { createExpenseWriterTestAdapter } from './expenseReconciliationTestSupport';
vi.mock('@/evolu/client', async () => ({ ...(await import('./expenseReconciliationTestSupport')).expenseTestQueryExports(), allContactsQuery: 'ui:contact' }));

const companyId = 'company-a' as CompanyId;
const ID = 'O-0123456789ABCDEF0123456789ABCDEF';
const OKP = '1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D';
const code = parseEkasaCode(ID)!;
const t = (key: string, values: Record<string, unknown> = {}) => (en.invoicing as unknown as Record<string, string>)[key.slice('invoicing.'.length)]!
  .replace(/\{(\w+)\}/g, (_match, name: string) => String(values[name]));
const entry = (changes: Partial<ScannedReceipt> = {}): ScannedReceipt => ({
  key: ID, code, lookup: 'found', supplierName: ' Synthetic Shop ', issueDate: '2026-12-13', total: '190.3', selected: true,
  photo: null, sentIds: [], state: 'review', expenseId: null, errorKey: null,
  receipt: {
    receiptId: ID, sellerCode: OKP, kind: 'purchase', issueDate: '2026-12-13', total: '190.30', supplierName: 'Synthetic Shop', registrationNumber: '99999999',
    taxId: '9999999999', vatId: null, invoiceNumber: null, vat: [{ rate: '23', base: '77.48', vat: '17.82' }],
    items: [{ name: 'Lens', quantity: '2', price: '630.00' }],
  },
  ...changes,
});
function adapter() {
  const data = createExpenseWriterTestAdapter();
  return { ...data, evolu: data.evolu as unknown as Evolu<InvoicingLocalSchema>, rows: () => data.state.expense as unknown as EvoluExpenseRow[] };
}
/** Saves the way the page does. */
const store = (data: ReturnType<typeof adapter>, receipt: ScannedReceipt) =>
  saveReceiptExpense(data.evolu, companyId, receiptExpensePayload(receipt, t), receiptNumbers(receipt));
beforeEach(() => installBankLocks());
afterEach(() => vi.unstubAllGlobals());

describe('scanned receipt as an expense', () => {
  it('states a paid EUR expense and keeps tax details in the note', () => {
    expect(receiptExpensePayload(entry(), t)).toEqual({
      supplier_name: 'Synthetic Shop', title: 'Synthetic Shop', external_number: ID, total: '190.30', currency: 'EUR',
      issue_date: '2026-12-13', delivery_date: '2026-12-13', due_date: '2026-12-13', mark_paid: true, paid_at: '2026-12-13',
      internal_note: 'Cash register receipt verified in eKasa.\nCompany ID (IČO): 99999999, Tax ID (DIČ): 9999999999\n'
        + 'VAT 23 %: base 77.48, tax 17.82\n2 x Lens: 630.00',
    });
  });

  it('numbers a receipt by its scanned code whether or not eKasa answered, and keeps the UID in the note', () => {
    const offline = parseEkasaCode(`${OKP}:88812345678900001:261213101500:42:190.30`)!;
    expect(receiptExpensePayload(entry({ code: offline, receipt: null, lookup: 'unavailable' }), t).external_number).toBe(OKP);
    expect(receiptExpensePayload(entry({ code: offline }), t)).toMatchObject({ external_number: OKP, internal_note: expect.stringContaining(`\nUID: ${ID}\n`) });
  });

  it('keeps the note of a long receipt within its limit and its lines whole', () => {
    const receipt = { ...entry().receipt!, items: Array.from({ length: 500 }, () => ({ name: 'N'.repeat(120), quantity: '1', price: '1.00' })) };
    const note = receiptExpensePayload(entry({ receipt }), t).internal_note!;
    expect(note.length).toBeLessThanOrEqual(4000);
    expect(note.endsWith(': 1.00\n...')).toBe(true);
  });

  it('states the values of eKasa when the user changed them', () => {
    expect(receiptExpensePayload(entry({ total: '19' }), t)).toMatchObject({
      total: '19.00', internal_note: expect.stringContaining('Edited by hand. eKasa states: 2026-12-13, 190.30 EUR.'),
    });
  });

  it('says when the receipt was not verified', () => {
    const payload = receiptExpensePayload(entry({ receipt: null, lookup: 'not_found', supplierName: '' }), t);
    expect(payload).toMatchObject({ supplier_name: null, title: 'Receipt', external_number: ID });
    expect(payload.internal_note).toContain('not verified');
  });

  it('saves a receipt once', async () => {
    const data = adapter();
    expect(await store(data, entry())).toEqual({ ok: true, expenseId: receiptExpenseId(companyId, OKP) });
    expect(data.rows()[0]).toMatchObject({ status: 'paid', paidAt: '2026-12-13', total: '190.30', externalNumber: ID });
    expect(await store(data, entry())).toMatchObject({ ok: false, error: 'duplicate' });
    expect(data.rows()).toHaveLength(1);
  });

  it('recognizes a receipt entered by hand under the same number', async () => {
    const data = adapter();
    await store(data, entry());
    Object.assign(data.rows()[0]!, { id: 'typed-by-hand', externalNumber: ID.toLowerCase() });
    expect(await store(data, entry()))
      .toEqual({ ok: false, error: 'duplicate', expenseId: 'typed-by-hand' });
  });

  it('saves a receipt again after its expense was cancelled', async () => {
    const data = adapter();
    await store(data, entry());
    Object.assign(data.rows()[0]!, { status: 'cancelled', cancelledAt: '2026-12-14' });
    expect((await store(data, entry())).ok).toBe(true);
    expect(data.rows().map((row) => row.status)).toEqual(['cancelled', 'paid']);
    // Another device makes the same replacement, and the next one is again new.
    expect(data.rows()[1]!.id).toBe(receiptExpenseId(companyId, OKP, 1));
    expect(await store(data, entry())).toMatchObject({ ok: false, error: 'duplicate' });
    Object.assign(data.rows()[1]!, { isDeleted: 1 });
    expect(await store(data, entry()))
      .toEqual({ ok: true, expenseId: receiptExpenseId(companyId, OKP, 2) });
    expect(new Set(data.rows().map((row) => row.id)).size).toBe(3);
  });

  it('recognizes the replacement of an offline receipt after eKasa gave it another number', async () => {
    const data = adapter();
    const offline = parseEkasaCode('1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D:88812345678900001:261213101500:42:190.30')!;
    const unregistered = entry({ code: offline, receipt: null, lookup: 'unavailable' });
    await store(data, unregistered);
    Object.assign(data.rows()[0]!, { status: 'cancelled', cancelledAt: '2026-12-14' });
    const replacement = receiptExpenseId(companyId, receiptNumbers(unregistered)[0], 1);
    expect(await store(data, unregistered)).toEqual({ ok: true, expenseId: replacement });
    const registered = entry({ code: offline });
    expect(receiptNumbers(registered)).not.toEqual(receiptNumbers(unregistered));
    expect(await store(data, registered)).toEqual({ ok: false, error: 'duplicate', expenseId: replacement });
  });

  it('recognizes an offline receipt that is later entered by its registered number', async () => {
    const data = adapter();
    const offline = parseEkasaCode('1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D:88812345678900001:261213101500:42:190.30')!;
    await store(data, entry({ code: offline, receipt: null, lookup: 'unavailable' }));
    const registered = entry({ receipt: { ...entry().receipt!, sellerCode: '1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D' } });
    expect(registered.code.kind).toBe('online');
    expect(await store(data, registered)).toEqual({ ok: false, error: 'duplicate', expenseId: receiptExpenseId(companyId, '1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D') });
    expect(data.rows()).toHaveLength(1);
  });

  it('recognizes a receipt by its other code after the user changed the document number', async () => {
    const okp = OKP;
    const offline = parseEkasaCode(`${okp}:88812345678900001:261213101500:42:190.30`)!;
    const receipt = { ...entry().receipt!, sellerCode: okp };
    const byUid = entry({ receipt });
    const byOfflineCode = entry({ code: offline, receipt });
    // The last one was saved while eKasa did not answer.
    for (const [first, second] of [[byUid, byOfflineCode], [byOfflineCode, byUid],
      [entry({ code: offline, receipt: null, lookup: 'unavailable' }), byUid]] as const) {
      const data = adapter();
      const saved = await store(data, first);
      Object.assign(data.rows()[0]!, { externalNumber: 'changed' });
      expect(await store(data, second)).toEqual({ ok: false, error: 'duplicate', expenseId: data.rows()[0]!.id });
      expect(saved.ok).toBe(true);
    }
    // Devices that do not see each other's expense give it the same id.
    const [one, two] = await Promise.all([byUid, byOfflineCode].map((receipt) => store(adapter(), receipt)));
    expect(one).toEqual(two);
  });

  it('does not save a receipt under its UID, which would hide that it is already saved by its offline code', async () => {
    const data = adapter();
    await store(data, entry({ code: parseEkasaCode(`${OKP}:88812345678900001:261213101500:42:190.30`)!, receipt: null, lookup: 'unavailable' }));
    expect(await store(data, entry({ receipt: null, lookup: 'unavailable', total: '190.30' }))).toEqual({ ok: false, error: 'invalid' });
    expect(data.rows()).toHaveLength(1);
  });

  it('names a receipt for the limit the same way on each visit, but only with the key of the user', async () => {
    const client = (fill: number) => ({ appOwner: Promise.resolve({ encryptionKey: new Uint8Array(32).fill(fill) }) }) as unknown as Evolu<InvoicingLocalSchema>;
    const name = await receiptScanId(client(1), companyId, ID);
    expect(name).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-8[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
    expect(await receiptScanId(client(1), companyId, ID)).toBe(name);
    expect(await receiptScanId(client(2), companyId, ID)).not.toBe(name);
    expect(await receiptScanId(client(1), 'company-b', ID)).not.toBe(name);
  });

  it('gives each photo of an expense its own id, the same one when saving is repeated', () => {
    const [first, second] = [new File(['x'], 'receipt.jpg'), new File(['x'], 'receipt.jpg')];
    expect(receiptAttachmentId('expense', first)).toBe(receiptAttachmentId('expense', first));
    expect(receiptAttachmentId('expense', first)).not.toBe(receiptAttachmentId('expense', second));
    expect(receiptAttachmentId('expense', first)).not.toBe(receiptAttachmentId('other', first));
  });

  it('points at a similar expense and at the invoice a receipt pays, in this company only', async () => {
    const data = adapter();
    const payload = receiptExpensePayload(entry(), t);
    await store(data, entry());
    Object.assign(data.rows()[0]!, { externalNumber: '2026001' });
    expect(findSimilarExpense(data.rows(), companyId, payload)).toBe(data.rows()[0]);
    expect(findSimilarExpense(data.rows(), companyId, { ...payload, total: '1.00' })).toBeNull();
    expect(findPaidInvoiceExpense(data.rows(), companyId, '2026001')).toBe(data.rows()[0]);
    expect(findPaidInvoiceExpense(data.rows(), 'company-b', '2026001')).toBeNull();
    expect(findPaidInvoiceExpense(data.rows(), companyId, null)).toBeNull();
  });
});
