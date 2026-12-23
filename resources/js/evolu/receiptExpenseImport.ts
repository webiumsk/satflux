import { createIdFromString } from "@evolu/common";
import type { Evolu } from "@evolu/common/local-first";
import type { EkasaCode } from "@/utils/ekasaReceipt";
import { normalizedExpenseNumber, expenseDuplicateReason } from "./expenseDuplicateSuggestions";
import { insertLocalExpenseInReconciliation, type ExpenseSavePayload } from "./expenseCrud";
import type { EvoluExpenseRow } from "./expenseMap";
import { assertExpenseCompanyOwner, currentExpenseTarget, withExpenseReconciliation } from "./expenseReconciliation";
import { ExpenseId, type CompanyId, type ExpenseAttachmentId, type InvoicingLocalSchema } from "./schema";

/** Saving scanned cash register receipts as local expenses. */

export type ReceiptSaveResult =
    | { ok: true; expenseId: ExpenseId }
    | { ok: false; error: "duplicate"; expenseId: string }
    | { ok: false; error: "invalid" };

/** The same receipt gets the same expense id on every device and for every member of the company. */
export function receiptExpenseId(companyId: string, code: EkasaCode): ExpenseId {
    return ExpenseId.orThrow(createIdFromString(`satflux.ekasa-expense.v1.${JSON.stringify([companyId, code.key])}`));
}

export function receiptAttachmentId(expenseId: string): ExpenseAttachmentId {
    return createIdFromString(`satflux.ekasa-expense-photo.v1.${expenseId}`) as unknown as ExpenseAttachmentId;
}

const live = (row: EvoluExpenseRow, companyId: string) => row.companyId === companyId && row.status !== "cancelled"
    && !row.cancelledAt && Reflect.get(row, "isDeleted") !== 1;

/** The expense this receipt was already saved as. A cancelled expense does not block saving the receipt again. */
export function findReceiptExpense(
    rows: readonly EvoluExpenseRow[], companyId: string, code: EkasaCode, externalNumber: string | null,
): EvoluExpenseRow | null {
    const id = receiptExpenseId(companyId, code);
    const number = normalizedExpenseNumber(externalNumber);
    return rows.find((row) => live(row, companyId)
        && (row.id === id || (number !== "" && normalizedExpenseNumber(row.externalNumber) === number))) ?? null;
}

/** An expense entered another way with the same supplier title, date and amount. Advisory only. */
export function findSimilarExpense(rows: readonly EvoluExpenseRow[], companyId: string, payload: ExpenseSavePayload): EvoluExpenseRow | null {
    return rows.find((row) => live(row, companyId) && expenseDuplicateReason({
        title: payload.title, issue_date: payload.issue_date, total: payload.total, currency: payload.currency,
    }, row) !== null) ?? null;
}

/** The recorded expense of an invoice that this receipt pays. */
export function findPaidInvoiceExpense(rows: readonly EvoluExpenseRow[], companyId: string, invoiceNumber: string | null): EvoluExpenseRow | null {
    const number = normalizedExpenseNumber(invoiceNumber);
    if (!number) return null;
    return rows.find((row) => live(row, companyId)
        && [row.externalNumber, row.variableSymbol].some((value) => normalizedExpenseNumber(value) === number)) ?? null;
}

export async function saveReceiptExpense(
    evolu: Evolu<InvoicingLocalSchema>, companyId: CompanyId, code: EkasaCode, payload: ExpenseSavePayload,
): Promise<ReceiptSaveResult> {
    return withExpenseReconciliation<ReceiptSaveResult>(evolu, (scope) => {
        assertExpenseCompanyOwner(scope, companyId);
        // Decided on fresh rows: another tab or device may have saved the receipt since it was scanned.
        const existing = findReceiptExpense(scope.context.expenses, companyId, code, payload.external_number ?? null);
        if (existing) return { ok: false, error: "duplicate", expenseId: existing.id };
        const id = receiptExpenseId(companyId, code);
        // A cancelled or deleted expense keeps its row, so the receipt then needs a new one.
        const result = insertLocalExpenseInReconciliation(scope, companyId, payload, currentExpenseTarget(scope, id) ? {} : { id });
        return result.ok ? { ok: true, expenseId: result.value.id } : { ok: false, error: "invalid" };
    });
}
