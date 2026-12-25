import { receiptEdited, type ScannedReceipt } from "@/composables/useReceiptScan";
import type { ExpenseSavePayload } from "@/evolu/expenseCrud";

const NOTE_LIMIT = 4_000;
type Translate = (key: string, values?: Record<string, unknown>) => string;

/** The receipt's own identifier; an offline receipt that is not registered yet has only the seller's code. */
export function receiptNumber(entry: Pick<ScannedReceipt, "code" | "receipt">): string {
    return entry.receipt?.receiptId ?? (entry.code.kind === "online" ? entry.code.receiptId : entry.code.okp);
}

/** Every number the receipt may have been saved under: its expense keeps the seller's code from before the registration. */
export function receiptNumbers(entry: Pick<ScannedReceipt, "code" | "receipt">): string[] {
    const sellerCode = entry.receipt?.sellerCode;
    return sellerCode ? [receiptNumber(entry), sellerCode] : [receiptNumber(entry)];
}

/**
 * The number a receipt is counted under. The seller's code comes first: an offline code always contains it and eKasa
 * returns it with the UID, while the answer to an offline code may lack the UID.
 */
export function receiptCountNumber(entry: Pick<ScannedReceipt, "code" | "receipt">): string {
    return entry.code.kind === "offline" ? entry.code.okp : entry.receipt?.sellerCode ?? entry.code.receiptId;
}

/** An expense has no fields for tax numbers, VAT rates and items, so the note keeps them. */
function receiptNote(entry: ScannedReceipt, t: Translate): string {
    const receipt = entry.receipt;
    if (!receipt) return t("invoicing.receipt_scan_note_unverified");
    const lines = [t("invoicing.receipt_scan_note_source")];
    if (receiptEdited(entry)) lines.push(t("invoicing.receipt_scan_note_edited", { date: receipt.issueDate, total: receipt.total }));
    const ids = [["receipt_scan_note_ico", receipt.registrationNumber], ["receipt_scan_note_dic", receipt.taxId],
        ["receipt_scan_note_vat_id", receipt.vatId]] as const;
    const known = ids.flatMap(([key, value]) => value ? [`${t(`invoicing.${key}`)}: ${value}`] : []);
    if (known.length) lines.push(known.join(", "));
    if (receipt.invoiceNumber) lines.push(t("invoicing.receipt_scan_note_invoice", { number: receipt.invoiceNumber }));
    for (const row of receipt.vat) lines.push(t("invoicing.receipt_scan_note_vat", row));
    let length = lines.join("\n").length;
    for (const item of receipt.items) {
        const line = `${item.quantity} x ${item.name}: ${item.price}`;
        // A complete item or none: a cut line would read as a different price.
        if ((length += line.length + 1) > NOTE_LIMIT - 5) { lines.push("..."); break; }
        lines.push(line);
    }
    return lines.join("\n");
}

/** A cash register receipt is proof of payment, so its expense is saved as paid on the day of the purchase. */
export function receiptExpensePayload(entry: ScannedReceipt, t: Translate): ExpenseSavePayload {
    const supplier = entry.supplierName.trim().slice(0, 255);
    return {
        supplier_name: supplier || null,
        title: supplier || t("invoicing.receipt_scan_default_title"),
        external_number: receiptNumber(entry),
        issue_date: entry.issueDate, delivery_date: entry.issueDate, due_date: entry.issueDate,
        total: Number(entry.total).toFixed(2), currency: "EUR",
        internal_note: receiptNote(entry, t),
        mark_paid: true, paid_at: entry.issueDate,
    };
}
