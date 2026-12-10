import type { ExpenseImportDraft } from '../composables/useExpenseIsdocAttachment';
import type { PaymentQr } from './paymentQrPayload';

const compact = (value?: string | null) => (value ?? '').replace(/\s+/g, '').toUpperCase();

/**
 * Adds what the payment QR code of a text PDF states to the draft read from its text.
 *
 * The code fills only what the text left empty. Where both state an account or a variable symbol and they
 * differ, neither is proposed: a printed account that differs from the one in the code is a known sign of a
 * tampered invoice, and the reviewer has to decide. A credit note takes nothing from a payment code.
 * The draft stays a text PDF draft, so payment review remains required.
 */
export function withPaymentQr(draft: ExpenseImportDraft, qr: PaymentQr | null): ExpenseImportDraft {
  if (!qr || draft.source !== 'pdf_text' || (draft.total != null && Number(draft.total) < 0)) return draft;
  const merged: ExpenseImportDraft = { ...draft, payment_qr: qr.format };

  if (qr.iban) {
    const printed = compact(draft.supplier_iban);
    if (!printed) merged.supplier_iban = qr.iban;
    else if (printed !== qr.iban) {
      merged.supplier_iban = null;
      merged.payment_qr_conflict = true;
    }
  }
  if (qr.variableSymbol) {
    const printed = compact(draft.variable_symbol);
    if (!printed) merged.variable_symbol = qr.variableSymbol;
    else if (printed !== qr.variableSymbol) {
      merged.variable_symbol = null;
      merged.payment_qr_conflict = true;
    }
  }
  if (!compact(draft.constant_symbol) && qr.constantSymbol) merged.constant_symbol = qr.constantSymbol;
  if (!compact(draft.specific_symbol) && qr.specificSymbol) merged.specific_symbol = qr.specificSymbol;
  // The date of a code is not taken: generators commonly write the issue date there, and on a sample of
  // supplier PDFs it differed from the printed due date far more often than it matched.
  if (qr.amount !== null && qr.currency) {
    // The amount of the code is the amount to pay. It stands in for a total the text did not state, and names
    // the currency of a total it confirms.
    if (draft.total == null) {
      merged.total = qr.amount;
      merged.currency = qr.currency;
    } else if (!draft.currency?.trim() && Number(draft.total) === qr.amount) merged.currency = qr.currency;
  }
  return merged;
}
