import { createIdFromString } from "@evolu/common";
import { hkdf } from "@noble/hashes/hkdf.js";
import { sha256 } from "@noble/hashes/sha2.js";
import type { Evolu } from "@evolu/common/local-first";
import { normalizedExpenseNumber, expenseDuplicateReason } from "./expenseDuplicateSuggestions";
import { insertLocalExpenseInReconciliation, type ExpenseSavePayload } from "./expenseCrud";
import type { EvoluExpenseRow } from "./expenseMap";
import { assertExpenseCompanyOwner, currentExpenseTarget, withExpenseReconciliation } from "./expenseReconciliation";
import { ExpenseId, type CompanyId, type ExpenseAttachmentId, type InvoicingLocalSchema } from "./schema";
import { isSellerCode } from "@/utils/ekasaReceipt";

/** Saving scanned cash register receipts as local expenses. */

export type ReceiptSaveResult =
    | { ok: true; expenseId: ExpenseId }
    | { ok: false; error: "duplicate"; expenseId: string }
    | { ok: false; error: "invalid" };

/**
 * The same receipt gets the same expense id on every device and for every member of the company. A cancelled or
 * deleted expense keeps its id, so each replacement has its own, counted by how many expenses it replaces.
 * Takes the seller's code, the first of `receiptNumbers`.
 */
export function receiptExpenseId(companyId: string, receiptNumber: string, replaced = 0): ExpenseId {
    const identity = replaced ? [companyId, receiptNumber, replaced] : [companyId, receiptNumber];
    return ExpenseId.orThrow(createIdFromString(`satflux.ekasa-expense.v1.${JSON.stringify(identity)}`));
}

const photoIds = new WeakMap<File, string>();

/**
 * Trying to save the same photo again continues where it stopped. Another photo gets its own id, because an id
 * belongs to the content it was first used for, even when that was stored only in part or deleted.
 */
export function receiptAttachmentId(expenseId: string, photo: File): ExpenseAttachmentId {
    const photoId = photoIds.get(photo) ?? crypto.randomUUID();
    photoIds.set(photo, photoId);
    return createIdFromString(`satflux.ekasa-expense-photo.v1.${JSON.stringify([expenseId, photoId])}`) as unknown as ExpenseAttachmentId;
}

/**
 * Names a receipt for the extraction limit, so that it counts once in a company even after a reload or in another tab.
 * Takes the first of `receiptNumbers`, not the scanned code: an offline receipt can later be entered by its UID as well.
 * Derived with the user's own key: the server cannot tell which receipt it stands for.
 */
export async function receiptScanId(evolu: Evolu<InvoicingLocalSchema>, companyId: string, receiptNumber: string): Promise<string> {
    const { encryptionKey } = await evolu.appOwner;
    const info = new TextEncoder().encode(`satflux.ekasa-scan.v1.${JSON.stringify([companyId, receiptNumber])}`);
    const bytes = hkdf(sha256, encryptionKey, new Uint8Array(0), info, 16);
    bytes[6] = (bytes[6]! & 0x0f) | 0x80;
    bytes[8] = (bytes[8]! & 0x3f) | 0x80;
    return Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0")).join("").replace(/^(.{8})(.{4})(.{4})(.{4})/, "$1-$2-$3-$4-");
}

export const isLiveExpense = (row: EvoluExpenseRow, companyId: string) => row.companyId === companyId && row.status !== "cancelled"
    && !row.cancelledAt && Reflect.get(row, "isDeleted") !== 1;

/** The live expense saved under this number of the receipt, or the id for a new one. */
function receiptSlot(companyId: string, receiptNumber: string, find: (id: string) => EvoluExpenseRow | undefined) {
    for (let replaced = 0; ; replaced++) {
        const id = receiptExpenseId(companyId, receiptNumber, replaced);
        const row = find(id);
        if (!row || isLiveExpense(row, companyId)) return { id, row: row ?? null };
    }
}

/**
 * The expense this receipt was already saved as. The user can change its document number, so its id is checked first.
 * A cancelled expense does not block saving again.
 *
 * The rows of a page leave deleted expenses out. An expense is deleted only together with its whole company, so no
 * live replacement can follow a deleted one there. Saving looks the ids up among all rows.
 */
export function findReceiptExpense(
    rows: readonly EvoluExpenseRow[], companyId: string, receiptNumbers: readonly string[],
    find: (id: string) => EvoluExpenseRow | undefined = (id) => rows.find((row) => row.id === id),
): EvoluExpenseRow | null {
    for (const number of receiptNumbers) {
        const { row } = receiptSlot(companyId, number, find);
        if (row) return row;
    }
    const numbers = receiptNumbers.map(normalizedExpenseNumber);
    return rows.find((row) => isLiveExpense(row, companyId) && numbers.includes(normalizedExpenseNumber(row.externalNumber))) ?? null;
}

/** An expense entered another way with the same supplier title, date and amount. Advisory only. */
export function findSimilarExpense(rows: readonly EvoluExpenseRow[], companyId: string, payload: ExpenseSavePayload): EvoluExpenseRow | null {
    return rows.find((row) => isLiveExpense(row, companyId) && expenseDuplicateReason({
        title: payload.title, issue_date: payload.issue_date, total: payload.total, currency: payload.currency,
    }, row) !== null) ?? null;
}

/** The recorded expense of an invoice that this receipt pays. */
export function findPaidInvoiceExpense(rows: readonly EvoluExpenseRow[], companyId: string, invoiceNumber: string | null): EvoluExpenseRow | null {
    const number = normalizedExpenseNumber(invoiceNumber);
    if (!number) return null;
    return rows.find((row) => isLiveExpense(row, companyId)
        && [row.externalNumber, row.variableSymbol].some((value) => normalizedExpenseNumber(value) === number)) ?? null;
}

export async function saveReceiptExpense(
    evolu: Evolu<InvoicingLocalSchema>, companyId: CompanyId, payload: ExpenseSavePayload,
    receiptNumbers: readonly [string, ...string[]],
): Promise<ReceiptSaveResult> {
    // Under its UID the receipt would get another id than under the seller's code, so it could be saved twice.
    if (!isSellerCode(receiptNumbers[0])) return { ok: false, error: "invalid" };
    return withExpenseReconciliation<ReceiptSaveResult>(evolu, (scope) => {
        assertExpenseCompanyOwner(scope, companyId);
        // Decided on fresh rows: another tab or device may have saved the receipt since it was scanned.
        // Deleted expenses count too: their ids are taken.
        const find = (id: string) => currentExpenseTarget(scope, id);
        const existing = findReceiptExpense(scope.context.expenses, companyId, receiptNumbers, find);
        if (existing) return { ok: false, error: "duplicate", expenseId: existing.id };
        const { id } = receiptSlot(companyId, receiptNumbers[0], find);
        const result = insertLocalExpenseInReconciliation(scope, companyId, payload, { id });
        return result.ok ? { ok: true, expenseId: result.value.id } : { ok: false, error: "invalid" };
    });
}
