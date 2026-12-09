import type { ExpenseImportDraft } from '../composables/useExpenseIsdocAttachment';

/**
 * An inferred supplier that is the user's own company is the addressee of the document, not its seller.
 * Without the own names (still loading or failed to load) that cannot be checked, so the estimate is not offered.
 * A supplier named by an explicit label is kept as extracted.
 */
export function withoutOwnInferredSupplier(draft: ExpenseImportDraft, ownCompanyNames?: readonly string[] | null): ExpenseImportDraft {
  if (!draft.supplier_inferred) return draft;
  const key = (value?: string | null) => (value ?? '').toLocaleLowerCase().replace(/[^\p{L}\p{N}]/gu, '');
  const own = (ownCompanyNames ?? []).map(key).filter(Boolean);
  const supplier = key(draft.supplier_name);
  if (own.length && !own.includes(supplier)) return draft;
  const kept = { ...draft };
  delete kept.supplier_name;
  delete kept.supplier_inferred;
  // The title of such a draft is the same estimate.
  if (key(kept.title) === supplier || own.includes(key(kept.title))) delete kept.title;
  return kept;
}
