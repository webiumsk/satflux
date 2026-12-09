import { describe, expect, it } from 'vitest';
import { withoutOwnInferredSupplier } from '@/utils/expenseInferredSupplier';

describe('inferred supplier of an extracted expense draft', () => {
  const own = ['Synthetic Buyer s.r.o.', 'Buyer Shop'];

  it('drops an inferred supplier and title that name the own company in any spelling', () => {
    const draft = { source: 'pdf_text' as const, supplier_name: 'SYNTHETIC BUYER, s. r. o.', title: 'Synthetic Buyer s.r.o.', supplier_inferred: true, total: 12 };
    expect(withoutOwnInferredSupplier(draft, own)).toEqual({ source: 'pdf_text', total: 12 });
    expect(withoutOwnInferredSupplier({ ...draft, supplier_name: 'buyer shop', title: 'Hosting' }, own)).toEqual({ source: 'pdf_text', title: 'Hosting', total: 12 });
    expect(draft.supplier_name).toBe('SYNTHETIC BUYER, s. r. o.');
  });

  it('keeps another inferred supplier, a labelled supplier and drafts without known own names', () => {
    const other = { supplier_name: 'Synthetic Hosting LLC', title: 'Synthetic Hosting LLC', supplier_inferred: true };
    expect(withoutOwnInferredSupplier(other, own)).toBe(other);
    const labelled = { supplier_name: 'Synthetic Buyer s.r.o.', title: 'Synthetic Buyer s.r.o.' };
    expect(withoutOwnInferredSupplier(labelled, own)).toBe(labelled);
    const unknown = { supplier_name: 'Synthetic Buyer s.r.o.', supplier_inferred: true };
    expect(withoutOwnInferredSupplier(unknown)).toBe(unknown);
    expect(withoutOwnInferredSupplier(unknown, ['', ' - '])).toBe(unknown);
  });
});
