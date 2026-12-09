import { createBankExpenseClaim, effectiveExpensePayment } from '@/evolu/bankExpenseClaims';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Evolu } from '@evolu/common/local-first';
import type { BankPaymentContext } from '@/evolu/bankCrud';
import type { InvoicingLocalSchema } from '@/evolu/schema';
import { bankTestQueryTable, installBankLocks } from './bankReconciliationTestSupport';
import { clearRowOwnerIndex } from '@/evolu/ownerScope';
import { clearCompanyShares } from '@/evolu/companyShareRegistry';

vi.mock('@/evolu/client', () => ({
  allBankImportBatchesQuery: 'batches', allBankTransactionsQuery: 'transactions', allBankTransactionMatchesQuery: 'matches',
  allDocumentsQuery: 'documents', allExpensesQuery: 'expenses', bankReconciliationBatchesQuery: 'fresh:batches',
  bankReconciliationTransactionsQuery: 'fresh:transactions', bankReconciliationMatchesQuery: 'fresh:matches',
  bankReconciliationDocumentsQuery: 'fresh:documents', bankReconciliationExpensesQuery: 'fresh:expenses',
}));
vi.mock('@/evolu/documentCrud', () => ({ markLocalDocumentPaidWithAmount: vi.fn(), unmarkLocalDocumentPaid: vi.fn() }));
import { unmatchLocalBankTransaction } from '@/evolu/bankCrud';
import { bankExpenseMatchSuggestions, matchLocalBankTransactionToExpense } from '@/evolu/bankExpenseManualMatching';

/** Build owner-scoped mutable bank and expense snapshots with worker receipts for guarded matching tests. */
function fixture() {
  const transaction = { id: 'tx-a', companyId: 'company-a', ownerId: 'app-owner', bankImportBatchId: 'batch-a',
    bookedAt: '2026-11-05T12:00:00Z', amount: '19.00', currency: 'EUR', direction: 'debit', matchStatus: 'unmatched',
    businessExpenseId: null, variableSymbol: '00123', reference: 'INV-00123', source: 'csv' };
  const expense = { id: 'expense-a', companyId: 'company-a', ownerId: 'app-owner', status: 'recorded',
    internalNumber: 'EXP001', externalNumber: 'INV-00123', title: 'Synthetic expense', variableSymbol: '00123',
    total: '19.00', currency: 'EUR', paidAt: null, cancelledAt: null };
  const ctx = { batches: [], transactions: [transaction], expenses: [expense], matches: [], documents: [] } as unknown as BankPaymentContext;
  const tables = { bankImportBatch: ctx.batches, bankTransaction: ctx.transactions, expense: ctx.expenses,
    company: [{ id: 'company-a', legalName: 'Synthetic', ownerId: 'app-owner' }] } as unknown as Record<string, Record<string, unknown>[]>;
  const update = vi.fn((table: string, patch: Record<string, unknown>, options?: { onlyValidate?: boolean; onComplete?: () => void }) => {
    if (!options?.onlyValidate) {
      Object.assign(tables[table]?.find((row) => row.id === patch.id) ?? {}, patch);
      queueMicrotask(() => options?.onComplete?.());
    }
    return { ok: true, value: { id: patch.id } };
  });
  const evolu = {
    appOwner: Promise.resolve({ id: 'app-owner' }), update, subscribeError: () => () => {}, getError: () => null,
    upsert: (_table: string, patch: Record<string, unknown>, options?: { onComplete?: () => void }) => {
      queueMicrotask(() => options?.onComplete?.()); return { ok: true, value: { id: patch.id } };
    },
    loadQuery: async (query: string) => {
      const rows = ctx[query.replace('fresh:', '') as keyof BankPaymentContext] ?? tables[bankTestQueryTable(query) ?? ''] ?? [];
      return rows.map((row) => ({ ...row }));
    },
  } as unknown as Evolu<InvoicingLocalSchema>;
  return { transaction, expense, ctx, evolu, update };
}

beforeEach(() => { installBankLocks(); });
afterEach(() => { clearRowOwnerIndex(); clearCompanyShares(); vi.unstubAllGlobals(); });

describe('confirmed outgoing payment matching to an existing expense', () => {
  it('suggests without writes and marks paid only after explicit confirmation using the bank date', async () => {
    const { transaction, expense, ctx, evolu, update } = fixture();
    expect(bankExpenseMatchSuggestions(ctx.transactions[0]!, ctx, 'app-owner')).toHaveLength(1);
    expect(update).not.toHaveBeenCalled();
    await matchLocalBankTransactionToExpense(evolu, 'company-a', 'tx-a', 'expense-a');
    expect(transaction).toMatchObject({ businessExpenseId: 'expense-a', matchStatus: 'matched' });
    expect(expense).toMatchObject({ status: 'recorded', paidAt: null });
    expect(effectiveExpensePayment(ctx.expenses[0]!, ctx.transactions)).toMatchObject({ status: 'paid', paidAt: '2026-11-05' });
    const writes = update.mock.calls.filter((call) => !call[2]?.onlyValidate).length;
    await matchLocalBankTransactionToExpense(evolu, 'company-a', 'tx-a', 'expense-a');
    expect(update.mock.calls.filter((call) => !call[2]?.onlyValidate)).toHaveLength(writes);
  });
  it.each([
    { amount: '18.99' }, { amount: '19oops' }, { amount: '1.9e1' }, { amount: '19.001' },
    { currency: null }, { currency: 'USD' }, { direction: 'credit' }, { direction: 'unknown' },
    { reference: 'Stav na účte' },
    { matchStatus: 'ignored' }, { ownerId: 'other-owner' },
    { source: 'inbound_email', recordedDirectionEvidence: 'unverified' },
  ])('declines unsafe candidate %j and performs no financial mutation', async (patch) => {
    const { transaction, ctx, evolu, update } = fixture();
    Object.assign(transaction, patch);
    expect(bankExpenseMatchSuggestions(ctx.transactions[0]!, ctx, 'app-owner')).toEqual([]);
    await expect(matchLocalBankTransactionToExpense(evolu, 'company-a', 'tx-a', 'expense-a')).rejects.toThrow();
    expect(update.mock.calls.filter((call) => !call[2]?.onlyValidate)).toHaveLength(0);
  });
  it('returns ambiguous candidates for explicit selection instead of auto-paying either', async () => {
    const { ctx, expense, update } = fixture();
    ctx.expenses.push({ ...expense, id: 'expense-b', internalNumber: 'EXP002' } as unknown as BankPaymentContext['expenses'][number]);
    expect(bankExpenseMatchSuggestions(ctx.transactions[0]!, ctx, 'app-owner')).toHaveLength(2);
    expect(update).not.toHaveBeenCalled();
  });
  it('uses a full external reference only when the bank VS is absent', () => {
    const { transaction, ctx } = fixture();
    transaction.variableSymbol = '';
    expect(bankExpenseMatchSuggestions(ctx.transactions[0]!, ctx, 'app-owner')[0]?.reason).toBe('payment_reference');
    transaction.variableSymbol = '999';
    expect(bankExpenseMatchSuggestions(ctx.transactions[0]!, ctx, 'app-owner').map((row) => row.reason)).toEqual(['amount']);
  });
  it.each([
    { variableSymbol: '', reference: 'Card transaction of 19.00 EUR issued by Synthetic Cloud' },
    { variableSymbol: '123' }, { variableSymbol: 'invalid' },
  ])('offers an exact-amount expense without a reference hint %j for explicit confirmation only', async (patch) => {
    const { transaction, expense, ctx, evolu } = fixture();
    Object.assign(transaction, patch);
    expect(bankExpenseMatchSuggestions(ctx.transactions[0]!, ctx, 'app-owner')).toMatchObject([
      { reason: 'amount', expense: { id: 'expense-a', supplier_name: null } },
    ]);
    expect(() => createBankExpenseClaim(ctx.transactions[0]!, ctx.expenses[0]!, 'auto')).toThrow('bank_expense_match_ineligible');
    await matchLocalBankTransactionToExpense(evolu, 'company-a', 'tx-a', 'expense-a');
    expect(transaction).toMatchObject({ businessExpenseId: 'expense-a', matchStatus: 'matched' });
    expect(expense).toMatchObject({ status: 'recorded', paidAt: null });
    expect(effectiveExpensePayment(ctx.expenses[0]!, ctx.transactions)).toMatchObject({ status: 'paid', paidAt: '2026-11-05', bankMatchConflict: 0 });
  });
  it('links an expense already paid by hand, keeps its paid date and leaves it paid after unlinking', async () => {
    const { transaction, expense, ctx, evolu } = fixture();
    Object.assign(expense, { status: 'paid', paidAt: '2026-10-31' });
    expect(bankExpenseMatchSuggestions(ctx.transactions[0]!, ctx, 'app-owner')).toMatchObject([
      { reason: 'variable_symbol', expense: { id: 'expense-a', status: 'paid', paid_at: '2026-10-31' } },
    ]);
    await matchLocalBankTransactionToExpense(evolu, 'company-a', 'tx-a', 'expense-a');
    expect(transaction).toMatchObject({ businessExpenseId: 'expense-a', matchStatus: 'matched' });
    expect(expense).toMatchObject({ status: 'paid', paidAt: '2026-10-31' });
    const claim = Reflect.get(transaction, 'bankPaymentClaimJson') as string;
    expect(JSON.parse(claim)).toMatchObject({ mode: 'manual', state: 'linked', paidIntent: false, paidAt: null });
    expect(effectiveExpensePayment(ctx.expenses[0]!, ctx.transactions)).toMatchObject({ status: 'paid', paidAt: '2026-10-31', bankMatchConflict: 0 });
    // A link-only claim cannot make an expense paid: losing the independent payment is a reviewable conflict.
    const unmarked = { ...ctx.expenses[0]!, status: 'recorded', paidAt: null } as BankPaymentContext['expenses'][number];
    expect(effectiveExpensePayment(unmarked, ctx.transactions)).toMatchObject({ status: 'recorded', paidAt: null, bankMatchConflict: 1 });
    await unmatchLocalBankTransaction(evolu, transaction.id as never, ctx, { companyId: 'company-a', claim });
    expect(transaction).toMatchObject({ businessExpenseId: null, matchStatus: 'unmatched', bankPaymentClaimJson: null });
    expect(expense).toMatchObject({ status: 'paid', paidAt: '2026-10-31', bankPaymentClaimJson: null });
    expect(bankExpenseMatchSuggestions(ctx.transactions[0]!, ctx, 'app-owner')).toHaveLength(1);
  });
  it.each([
    { status: 'paid', paidAt: null }, { status: 'recorded', paidAt: '2026-10-31' }, { status: 'cancelled', paidAt: null },
    { status: 'paid', paidAt: '2026-10-31', cancelledAt: '2026-11-01' },
  ])('does not offer an expense with inconsistent or cancelled payment state %j', async (patch) => {
    const { expense, ctx, evolu, update } = fixture();
    Object.assign(expense, patch);
    expect(bankExpenseMatchSuggestions(ctx.transactions[0]!, ctx, 'app-owner')).toEqual([]);
    await expect(matchLocalBankTransactionToExpense(evolu, 'company-a', 'tx-a', 'expense-a')).rejects.toThrow('bank_expense_match_ineligible');
    expect(update.mock.calls.filter((call) => !call[2]?.onlyValidate)).toHaveLength(0);
  });
  it('lists reference-backed candidates first, then amount-only ones nearest to the booking date', () => {
    const { ctx, expense } = fixture();
    const other = (id: string, issueDate: string | null) => ({ ...expense, id, internalNumber: id, externalNumber: `OTHER-${id}`,
      variableSymbol: null, issueDate, supplierName: 'Synthetic Cloud' }) as unknown as BankPaymentContext['expenses'][number];
    ctx.expenses.unshift(other('far', '2026-09-01'), other('undated', null), other('near', '2026-11-03'));
    expect(bankExpenseMatchSuggestions(ctx.transactions[0]!, ctx, 'app-owner').map((row) => [row.expense.id, row.reason])).toEqual([
      ['expense-a', 'variable_symbol'], ['near', 'amount'], ['far', 'amount'], ['undated', 'amount'],
    ]);
  });
  it('revalidates a changed expense after displaying suggestions', async () => {
    const { expense, ctx, evolu } = fixture();
    expect(bankExpenseMatchSuggestions(ctx.transactions[0]!, ctx, 'app-owner')).toHaveLength(1);
    expense.total = '20.00';
    await expect(matchLocalBankTransactionToExpense(evolu, 'company-a', 'tx-a', 'expense-a')).rejects.toThrow('bank_expense_match_ineligible');
  });
  it('revalidates financial evidence even on a same-link retry', async () => {
    const { transaction, evolu } = fixture();
    await matchLocalBankTransactionToExpense(evolu, 'company-a', 'tx-a', 'expense-a');
    transaction.currency = 'USD';
    await expect(matchLocalBankTransactionToExpense(evolu, 'company-a', 'tx-a', 'expense-a')).rejects.toThrow('bank_expense_match_ineligible');
  });
});
