import type { ExpenseImportDraft } from '../composables/useExpenseIsdocAttachment';

/**
 * An inferred supplier that is the user's own company is the addressee of the document, not its seller.
 * A supplier named by an explicit label is kept as extracted.
 */
export function withoutOwnInferredSupplier(draft: ExpenseImportDraft, ownCompanyNames: readonly string[] = []): ExpenseImportDraft {
  const key = (value?: string | null) => (value ?? '').toLocaleLowerCase().replace(/[^\p{L}\p{N}]/gu, '');
  const own = ownCompanyNames.map(key).filter(Boolean);
  if (!draft.supplier_inferred || !own.includes(key(draft.supplier_name))) return draft;
  const kept = { ...draft };
  delete kept.supplier_name;
  delete kept.supplier_inferred;
  if (own.includes(key(kept.title))) delete kept.title;
  return kept;
}
