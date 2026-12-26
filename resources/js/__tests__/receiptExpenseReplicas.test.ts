// @vitest-environment node
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Evolu } from '@evolu/common/local-first';
import { installBankLocks } from './bankReconciliationTestSupport';
import { createExpenseReplicaPair } from './expenseReplicaTestSupport';

// The real client with its queries; only its worker is replaced, because the replicas bring their own.
vi.mock('@/evolu/reloadGuard', () => ({ createEvoluWebDepsWithReloadGuard: () => ({
  console: { ...console, log: vi.fn() }, randomBytes: { create: (size: number) => crypto.getRandomValues(new Uint8Array(size)) },
  time: { now: () => Date.now(), nowIso: () => new Date().toISOString() },
  createDbWorker: () => ({ postMessage: vi.fn(), onMessage: vi.fn() }), reloadApp: vi.fn(),
}) }));
vi.mock('@/evolu/documentCrud', () => ({ markLocalDocumentPaidWithAmount: vi.fn(), unmarkLocalDocumentPaid: vi.fn() }));

import { allExpensesQuery, bankReconciliationExpensesQuery, expenseByIdIncludingDeletedQuery } from '@/evolu/client';
import { effectiveExpensePayment } from '@/evolu/bankExpenseClaims';
import { loadBankPaymentContext } from '@/evolu/bankCrud';
import { matchLocalBankTransactionToExpense } from '@/evolu/bankExpenseManualMatching';
import { clearCompanyShares } from '@/evolu/companyShareRegistry';
import { cancelLocalExpense, markLocalExpensePaid, updateLocalExpense } from '@/evolu/expenseCrud';
import { clearRowOwnerIndex } from '@/evolu/ownerScope';
import { receiptExpenseId, saveReceiptExpense } from '@/evolu/receiptExpenseImport';
import { CompanyId, type InvoicingLocalSchema } from '@/evolu/schema';
import type { ScannedReceipt } from '@/composables/useReceiptScan';
import { parseEkasaCode } from '@/utils/ekasaReceipt';
import { receiptExpensePayload, receiptNumbers } from '@/utils/receiptExpensePayload';

const OKP = '1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D';
const payload = { title: 'Synthetic Shop', external_number: OKP, issue_date: '2026-12-13', total: '190.30', mark_paid: true, paid_at: '2026-12-13' };

afterEach(() => { clearCompanyShares(); clearRowOwnerIndex(); vi.unstubAllGlobals(); });

describe('a receipt saved on two devices that do not see each other', () => {
  it.each([[0, 1], [1, 0]])('stays cancelled when the other device saves it later (delivery %j)', async (...order) => {
    const pair = await createExpenseReplicaPair();
    const [first, second] = pair.clients as unknown as Evolu<InvoicingLocalSchema>[];
    const companyId = CompanyId.orThrow(pair.newId());
    // Each device has its own lock manager.
    const save = (client: typeof first) => { installBankLocks(); return saveReceiptExpense(client!, companyId, payload, [OKP]); };
    try {
      await pair.mutate(0, 'company', { id: companyId, legalName: 'Synthetic company', jurisdiction: 'eu_sk', defaultCurrency: 'EUR', vatStatus: 'none' });
      await pair.synchronize();
      pair.disconnect();
      const id = receiptExpenseId(companyId, OKP);
      const replacement = receiptExpenseId(companyId, OKP, 1);
      expect(await save(first)).toEqual({ ok: true, expenseId: id });
      expect((await cancelLocalExpense(first!, id)).ok).toBe(true);
      expect(await save(first)).toEqual({ ok: true, expenseId: replacement });
      // Later, on a device that has not received even the first expense.
      await new Promise((resolve) => setTimeout(resolve, 5));
      expect(await save(second)).toEqual({ ok: true, expenseId: id });

      await pair.synchronize(order);
      for (const client of [first!, second!]) {
        for (const query of [allExpensesQuery, bankReconciliationExpensesQuery]) {
          const rows = await client.loadQuery(query);
          expect(Object.fromEntries(rows.map((row) => [row.id, row.status]))).toEqual({ [id]: 'cancelled', [replacement]: 'paid' });
        }
        expect((await client.loadQuery(expenseByIdIncludingDeletedQuery(id)))[0]?.status).toBe('cancelled');
        installBankLocks();
        expect((await updateLocalExpense(client, id, { ...payload, total: '1.00' })).ok).toBe(false);
        expect((await markLocalExpensePaid(client, id)).ok).toBe(false);
        expect(await save(client)).toEqual({ ok: false, error: 'duplicate', expenseId: replacement });
      }
    } finally { await pair.close(); }
  });

  /** An offline code, scanned once with and once without an answer from eKasa. */
  const scanned = (changes: Partial<ScannedReceipt> = {}): ScannedReceipt => ({
    key: OKP, code: parseEkasaCode(`${OKP}:88812345678900001:261213101500:42:190.30`)!, lookup: 'unavailable', receipt: null,
    supplierName: 'Synthetic Shop', issueDate: '2026-12-13', total: '190.30', selected: true, photo: null, sentIds: [], state: 'review',
    expenseId: null, errorKey: null, ...changes,
  });
  const answered = scanned({ lookup: 'found', receipt: { receiptId: `O-${'A1'.repeat(16)}`, sellerCode: OKP, kind: 'purchase',
    issueDate: '2026-12-13', total: '190.30', supplierName: 'Synthetic Shop', registrationNumber: null, taxId: null, vatId: null,
    invoiceNumber: null, vat: [], items: [] } });

  it.each([
    ['keeps its bank payment', scanned(), 0],
    ['asks for a review of its bank payment when the amounts differ', scanned({ total: '19.30' }), 1],
  ])('%s', async (_label, late, conflict) => {
    const pair = await createExpenseReplicaPair();
    const clients = pair.clients as unknown as Evolu<InvoicingLocalSchema>[];
    const companyId = CompanyId.orThrow(pair.newId());
    const transactionId = pair.newId();
    const save = (client: Evolu<InvoicingLocalSchema>, entry: ScannedReceipt) => {
      installBankLocks();
      return saveReceiptExpense(client, companyId, receiptExpensePayload(entry, (key) => key), receiptNumbers(entry));
    };
    try {
      await pair.mutate(0, 'company', { id: companyId, legalName: 'Synthetic company', jurisdiction: 'eu_sk', defaultCurrency: 'EUR', vatStatus: 'none' });
      await pair.mutate(0, 'bankTransaction', { id: transactionId, companyId, source: 'csv', direction: 'debit', amount: '190.30', currency: 'EUR',
        bookedAt: '2026-12-13T10:00:00Z', reference: 'platba kartou', matchStatus: 'unmatched', businessExpenseId: null });
      await pair.synchronize();
      pair.disconnect();
      const id = receiptExpenseId(companyId, OKP);
      expect(await save(clients[0]!, answered)).toEqual({ ok: true, expenseId: id });
      await matchLocalBankTransactionToExpense(clients[0]!, companyId, transactionId, id);
      await new Promise((resolve) => setTimeout(resolve, 5));
      expect(await save(clients[1]!, late)).toEqual({ ok: true, expenseId: id });

      await pair.synchronize();
      for (const client of clients) {
        const { expenses, transactions, matches } = await loadBankPaymentContext(client);
        expect(expenses.map((row) => effectiveExpensePayment(row, transactions, matches)))
          .toEqual([expect.objectContaining({ id, status: 'paid', bankMatchConflict: conflict })]);
        expect(transactions[0]).toMatchObject({ matchStatus: 'matched', businessExpenseId: id });
      }
    } finally { await pair.close(); }
  });
});
