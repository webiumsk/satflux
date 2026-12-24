import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Evolu } from '@evolu/common/local-first';
import type { ScannedReceipt } from '@/composables/useReceiptScan';
import { findPaidInvoiceExpense, findSimilarExpense, receiptExpenseId, saveReceiptExpense } from '@/evolu/receiptExpenseImport';
import type { EvoluExpenseRow } from '@/evolu/expenseMap';
import type { CompanyId, InvoicingLocalSchema } from '@/evolu/schema';
import { parseEkasaCode } from '@/utils/ekasaReceipt';
import { receiptExpensePayload } from '@/utils/receiptExpensePayload';
import en from '@/locales/en.json';
import { installBankLocks } from './bankReconciliationTestSupport';
import { createExpenseWriterTestAdapter } from './expenseReconciliationTestSupport';
vi.mock('@/evolu/client', async () => ({ ...(await import('./expenseReconciliationTestSupport')).expenseTestQueryExports(), allContactsQuery: 'ui:contact' }));

const companyId = 'company-a' as CompanyId;
const ID = 'O-0123456789ABCDEF0123456789ABCDEF';
const code = parseEkasaCode(ID)!;
const t = (key: string, values: Record<string, unknown> = {}) => (en.invoicing as unknown as Record<string, string>)[key.slice('invoicing.'.length)]!
  .replace(/\{(\w+)\}/g, (_match, name: string) => String(values[name]));
const entry = (changes: Partial<ScannedReceipt> = {}): ScannedReceipt => ({
  key: ID, code, lookup: 'found', supplierName: ' Synthetic Shop ', issueDate: '2026-12-13', total: '190.3', selected: true,
  photo: null, scanId: '00000000-0000-4000-8000-000000000001', sentIds: [], state: 'review', expenseId: null, errorKey: null,
  receipt: {
    receiptId: ID, kind: 'purchase', issueDate: '2026-12-13', total: '190.30', supplierName: 'Synthetic Shop', registrationNumber: '99999999',
    taxId: '9999999999', vatId: null, invoiceNumber: null, vat: [{ rate: '23', base: '77.48', vat: '17.82' }],
    items: [{ name: 'Lens', quantity: '2', price: '630.00' }],
  },
  ...changes,
});
function adapter() {
  const data = createExpenseWriterTestAdapter();
  return { ...data, evolu: data.evolu as unknown as Evolu<InvoicingLocalSchema>, rows: () => data.state.expense as unknown as EvoluExpenseRow[] };
}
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
    const payload = receiptExpensePayload(entry(), t);
    expect(await saveReceiptExpense(data.evolu, companyId, code, payload)).toEqual({ ok: true, expenseId: receiptExpenseId(companyId, code) });
    expect(data.rows()[0]).toMatchObject({ status: 'paid', paidAt: '2026-12-13', total: '190.30', externalNumber: ID });
    expect(await saveReceiptExpense(data.evolu, companyId, code, payload)).toMatchObject({ ok: false, error: 'duplicate' });
    expect(data.rows()).toHaveLength(1);
  });

  it('recognizes a receipt entered by hand under the same number', async () => {
    const data = adapter();
    await saveReceiptExpense(data.evolu, companyId, code, receiptExpensePayload(entry(), t));
    Object.assign(data.rows()[0]!, { id: 'typed-by-hand', externalNumber: ID.toLowerCase() });
    expect(await saveReceiptExpense(data.evolu, companyId, code, receiptExpensePayload(entry(), t)))
      .toEqual({ ok: false, error: 'duplicate', expenseId: 'typed-by-hand' });
  });

  it('saves a receipt again after its expense was cancelled', async () => {
    const data = adapter();
    await saveReceiptExpense(data.evolu, companyId, code, receiptExpensePayload(entry(), t));
    Object.assign(data.rows()[0]!, { status: 'cancelled', cancelledAt: '2026-12-14' });
    expect((await saveReceiptExpense(data.evolu, companyId, code, receiptExpensePayload(entry(), t))).ok).toBe(true);
    expect(data.rows().map((row) => row.status)).toEqual(['cancelled', 'paid']);
  });

  it('points at a similar expense and at the invoice a receipt pays, in this company only', async () => {
    const data = adapter();
    const payload = receiptExpensePayload(entry(), t);
    await saveReceiptExpense(data.evolu, companyId, code, payload);
    Object.assign(data.rows()[0]!, { externalNumber: '2026001' });
    expect(findSimilarExpense(data.rows(), companyId, payload)).toBe(data.rows()[0]);
    expect(findSimilarExpense(data.rows(), companyId, { ...payload, total: '1.00' })).toBeNull();
    expect(findPaidInvoiceExpense(data.rows(), companyId, '2026001')).toBe(data.rows()[0]);
    expect(findPaidInvoiceExpense(data.rows(), 'company-b', '2026001')).toBeNull();
    expect(findPaidInvoiceExpense(data.rows(), companyId, null)).toBeNull();
  });
});
