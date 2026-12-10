import type { ExpenseImportDraft } from '../composables/useExpenseIsdocAttachment';
import type { PaymentQr } from './paymentQrPayload';

const compact = (value?: string | null) => (value ?? '').replace(/\s+/g, '').toUpperCase();

/**
 * Adds what the payment QR code of a text PDF states to the draft read from its text.
 *
 * The code fills only what the text left empty. Where both state an account or a variable symbol and they
 * differ, neither is proposed: a printed account that differs from the one in the code is a known sign of a
 * tampered invoice, and the reviewer has to decide. A document that the text identifies as a credit note, or
 * whose total is negative, takes nothing from a payment code. The amount of a code becomes the total only of a
 * document that the text identifies as an invoice and that states no total of its own.
 * The draft stays a text PDF draft, so payment review remains required.
 */
export function withPaymentQr(draft: ExpenseImportDraft, qr: PaymentQr | null): ExpenseImportDraft {
  if (!qr || draft.source !== 'pdf_text' || draft.document_type === 'credit_note'
    || (draft.total != null && Number(draft.total) < 0)) return draft;
  const merged: ExpenseImportDraft = { ...draft, payment_qr: qr.format };
  const conflicts: NonNullable<ExpenseImportDraft['payment_qr_conflicts']> = [];

  if (qr.iban) {
    const printed = compact(draft.supplier_iban);
    if (!printed) merged.supplier_iban = qr.iban;
    else if (printed !== qr.iban) {
      merged.supplier_iban = null;
      conflicts.push('supplier_iban');
    }
  }
  if (qr.variableSymbol) {
    const printed = compact(draft.variable_symbol);
    if (!printed) merged.variable_symbol = qr.variableSymbol;
    else if (printed !== qr.variableSymbol) {
      merged.variable_symbol = null;
      conflicts.push('variable_symbol');
    }
  }
  if (!compact(draft.constant_symbol) && qr.constantSymbol) merged.constant_symbol = qr.constantSymbol;
  if (!compact(draft.specific_symbol) && qr.specificSymbol) merged.specific_symbol = qr.specificSymbol;
  // The date of a code is not taken: generators commonly write the issue date there, and on a sample of
  // supplier PDFs it differed from the printed due date far more often than it matched.
  // A currency that the text shows but could not tell may differ from the one of the code, so the code then
  // brings neither amount nor currency.
  if (qr.amount !== null && qr.currency && !draft.currency_unresolved) {
    // The amount of the code is the amount to pay. It stands in for a total the text did not state, and names
    // the currency of a total it confirms. A missing total does not say what the document is: without an
    // identified invoice the sign of the amount is unknown. A currency that the text names is never replaced.
    const printed = compact(draft.currency);
    if (draft.total == null) {
      // A total that the text states but could not settle stays for the reviewer; the code does not decide it.
      if (draft.document_type === 'invoice' && !draft.total_unresolved && (!printed || printed === qr.currency)) {
        merged.total = qr.amount;
        merged.currency = qr.currency;
      }
    } else if (!printed && Number(draft.total) === qr.amount) merged.currency = qr.currency;
  }
  if (conflicts.length) merged.payment_qr_conflicts = conflicts;
  return merged;
}
