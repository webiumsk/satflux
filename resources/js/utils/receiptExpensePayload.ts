import { receiptEdited, type ScannedReceipt } from "@/composables/useReceiptScan";
import type { ExpenseSavePayload } from "@/evolu/expenseCrud";

const NOTE_LIMIT = 4_000;
type Translate = (key: string, values?: Record<string, unknown>) => string;

/**
 * The number that the scanned code itself states. It does not depend on an answer from eKasa: devices that save the
 * same receipt must write the same document number, because the link to a bank payment is valid only for that one.
 */
export function receiptNumber({ code }: Pick<ScannedReceipt, "code">): string {
    return code.kind === "online" ? code.receiptId : code.okp;
}

/**
 * Every known number of the receipt. The first one identifies it: the seller's code, because an offline code always
 * contains it and eKasa returns it with the UID, while the answer to an offline code may lack the UID.
 * A UID alone, before eKasa answers, only finds an expense; no expense is saved under it.
 */
export function receiptNumbers({ code, receipt }: Pick<ScannedReceipt, "code" | "receipt">): [string, ...string[]] {
    if (code.kind === "offline") return receipt?.receiptId ? [code.okp, receipt.receiptId] : [code.okp];
    return receipt?.sellerCode ? [receipt.sellerCode, code.receiptId] : [code.receiptId];
}

/** An expense has no fields for tax numbers, VAT rates and items, so the note keeps them. */
function receiptNote(entry: ScannedReceipt, t: Translate): string {
    const receipt = entry.receipt;
    if (!receipt) return t("invoicing.receipt_scan_note_unverified");
    const lines = [t("invoicing.receipt_scan_note_source")];
    if (receiptEdited(entry)) lines.push(t("invoicing.receipt_scan_note_edited", { date: receipt.issueDate, total: receipt.total }));
    if (receipt.receiptId && receipt.receiptId !== receiptNumber(entry)) lines.push(`UID: ${receipt.receiptId}`);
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
