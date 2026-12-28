import { computed, onScopeDispose, ref } from "vue";
import { lookupEkasaReceipt, parseEkasaCode, type EkasaCode, type EkasaReceipt } from "@/utils/ekasaReceipt";

/** Receipts scanned in this visit, waiting for review. They exist only on the page until they are saved. */

export type ScannedReceipt = {
    key: string;
    code: EkasaCode;
    lookup: "waiting" | "found" | "not_found" | "unavailable";
    receipt: EkasaReceipt | null;
    supplierName: string;
    issueDate: string;
    total: string;
    selected: boolean;
    photo: File | null;
    /** Copies waiting on the server when a phone sent the receipt; deleted once it is saved or removed. */
    sentIds: number[];
    state: "review" | "saving" | "saved" | "photo_failed" | "failed";
    expenseId: string | null;
    errorKey: string | null;
};

export type ScanOutcome = { status: "added" | "repeated"; entry: ScannedReceipt } | { status: "unknown" };

export function useReceiptScan() {
    const entries = ref<ScannedReceipt[]>([]);
    const controller = new AbortController();
    onScopeDispose(() => controller.abort());
    const unsaved = computed(() => entries.value.filter((entry) => entry.state !== "saved" && entry.receipt?.kind !== "unusable"));

    // One lookup at a time: the public service limits how often it answers.
    let queue = Promise.resolve();

    function lookUp(entry: ScannedReceipt): Promise<void> {
        entry.lookup = "waiting";
        queue = queue.then(async () => {
            if (controller.signal.aborted || !entries.value.includes(entry)) return;
            const result = await lookupEkasaReceipt(entry.code, controller.signal);
            if (controller.signal.aborted) return;
            entry.lookup = result.status;
            if (result.status !== "found") {
                // An offline code states the date and the amount itself; the rest is up to the user.
                entry.selected = false;
                return;
            }
            entry.receipt = result.receipt;
            entry.issueDate = result.receipt.issueDate;
            entry.total = result.receipt.total;
            entry.supplierName ||= result.receipt.supplierName ?? "";
            // Paying an invoice is usually already an expense, so it is added only on purpose.
            entry.selected = result.receipt.kind === "purchase";
        });
        return queue;
    }

    function add(text: string, photo: File | null = null): ScanOutcome {
        const code = parseEkasaCode(text);
        if (!code) return { status: "unknown" };
        const known = entries.value.find((entry) => entry.key === code.key);
        if (known) {
            // Until the expense exists, its photo can still be saved together with it.
            if (photo && !known.photo && !known.expenseId) known.photo = photo;
            return { status: "repeated", entry: known };
        }
        entries.value.unshift({
            key: code.key, code, lookup: "waiting", receipt: null, supplierName: "",
            issueDate: code.kind === "offline" ? code.issueDate : "", total: code.kind === "offline" ? code.total : "",
            selected: false, photo, sentIds: [], state: "review", expenseId: null, errorKey: null,
        });
        const entry = entries.value[0]!;
        void lookUp(entry);
        return { status: "added", entry };
    }

    function remove(entry: ScannedReceipt) {
        entries.value = entries.value.filter((other) => other !== entry);
    }

    return { entries, unsaved, add, remove, lookUp };
}

/** Whether the user changed the date or the amount that eKasa states. */
export function receiptEdited(entry: ScannedReceipt): boolean {
    return entry.receipt !== null && (entry.issueDate !== entry.receipt.issueDate || Number(entry.total) !== Number(entry.receipt.total));
}

/** Only a receipt that eKasa does not confirm as entered needs its photo as evidence. */
export function receiptNeedsPhoto(entry: ScannedReceipt): boolean {
    return entry.lookup === "not_found" || entry.lookup === "unavailable" || receiptEdited(entry);
}

/**
 * Whether the seller's code of the receipt is known. An offline code contains it; for a UID only eKasa knows it.
 * Without it the same receipt could be saved a second time under its other code.
 */
export function receiptIdentified(entry: ScannedReceipt): boolean {
    return entry.code.kind === "offline" || Boolean(entry.receipt?.sellerCode);
}

/** Whether the reviewed values are enough for an expense. */
export function receiptReady(entry: ScannedReceipt): boolean {
    return entry.lookup !== "waiting" && receiptIdentified(entry) && entry.receipt?.kind !== "unusable" && /^\d{4}-\d\d-\d\d$/.test(entry.issueDate)
        && String(entry.total).trim() !== "" && Number.isFinite(Number(entry.total));
}
