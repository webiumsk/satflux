// @vitest-environment node
import { describe, expect, it, vi } from 'vitest';
import { createExpenseSqliteProbe } from './expenseSqliteTestSupport';
import { payloadFromApiDocument, saveLocalDocument } from '@/evolu/documentCrud';
import type { CompanyId, DocumentLineId } from '@/evolu/schema';

vi.mock('@/services/api', () => ({ invoicingApi: {} }));
vi.mock('@/i18n', () => ({ default: { global: { t: (key: string) => key } } }));
vi.mock('@/evolu/client', async () => {
  const { createQuery } = await import('@evolu/common/local-first');
  return { allDocumentsQuery: createQuery(db => db.selectFrom('document').selectAll()) };
});

describe('invoice draft write with a real Evolu worker and SQLite', () => {
  it.each([false, true])('confirms the new line only after the entire batch committed (rollback=%s)', async rollback => {
    const probe = await createExpenseSqliteProbe();
    try {
      if (rollback) probe.failNextCommit();
      let onComplete!: (id: DocumentLineId) => void;
      const received = new Promise<DocumentLineId>(resolve => { onComplete = resolve; });
      const payload = payloadFromApiDocument({ title: 'Test invoice', lines: [
        { name: 'First line', quantity: 1, unit_price: 10 },
        { name: 'Second line', quantity: 1, unit_price: 20 },
      ] });
      const saved = saveLocalDocument(probe.evolu, probe.ids.company as CompanyId, payload, {
        defaultVat: 0, lineTaxApplies: () => false, lineTaxRate: () => 0, existingLines: [], onComplete,
      });
      if (!saved.ok) throw new Error('Synthetic draft unexpectedly rejected');
      const lineId = await received;
      const query = probe.evolu.createQuery(db => db.selectFrom('documentLine').select('id')
        .where('id', '=', lineId).where('documentId', '=', saved.value.id));
      const afterCommit = await probe.evolu.loadQuery(query);
      expect(afterCommit.some(row => row.id === lineId)).toBe(!rollback);
      expect(probe.mutations.at(-1)?.changes?.map(change => change.table)).toEqual(['document', 'documentLine', 'documentLine']);
    } finally { await probe.close(); }
  });
});
