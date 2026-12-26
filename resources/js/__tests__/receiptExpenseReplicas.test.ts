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

import { allExpensesQuery, bankReconciliationExpensesQuery, expenseByIdIncludingDeletedQuery } from '@/evolu/client';
import { clearCompanyShares } from '@/evolu/companyShareRegistry';
import { cancelLocalExpense, markLocalExpensePaid, updateLocalExpense } from '@/evolu/expenseCrud';
import { clearRowOwnerIndex } from '@/evolu/ownerScope';
import { receiptExpenseId, saveReceiptExpense } from '@/evolu/receiptExpenseImport';
import { CompanyId, type InvoicingLocalSchema } from '@/evolu/schema';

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
});
