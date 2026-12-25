import { onScopeDispose, ref, watch, type Ref } from "vue";
import { getStoredAccountMnemonic } from "@/services/accountSeed";
import { receiptScanApi } from "@/services/api";
import { deriveReceiptScanSecretKey, openReceipt, receiptScanUrl, type SentReceipt } from "@/services/receiptScanLink";

/** The computer's side of scanning by phone: shows a link for the QR code and takes the sent receipts over. */

const POLL_MS = 4_000;

export function useReceiptInbox(companyId: Ref<string>, receive: (receipt: SentReceipt, id: number) => void) {
    /** Address for the QR code. Known only to the page that opened it. */
    const url = ref<string | null>(null);
    const opening = ref(false);
    const failed = ref(false);
    /** Receipts that wait for the scanning page of another company. */
    const elsewhere = ref(0);

    let secretKey: Uint8Array | null = null;
    let after = 0;
    let run = 0;
    let disposed = false;
    let timer: ReturnType<typeof setTimeout> | undefined;

    function key(): Uint8Array {
        const mnemonic = getStoredAccountMnemonic();
        if (!mnemonic) throw new Error("recovery_phrase_unavailable");
        return secretKey ??= deriveReceiptScanSecretKey(mnemonic);
    }

    /** The link has ended, and a failed attempt to stop it with it. A failure to open one stays visible. */
    function hide(ended: string | null) {
        if (!ended || url.value !== ended) return;
        url.value = null;
        failed.value = false;
    }

    async function poll() {
        clearTimeout(timer);
        const current = ++run;
        let active = true;
        try {
            for (let more = true; more;) {
                const page = await receiptScanApi.items(after);
                if (current !== run) return;
                for (const item of page.data) {
                    const receipt = await openReceipt(key(), item.sealed);
                    if (current !== run) return;
                    after = item.id;
                    if (receipt?.company === companyId.value) receive(receipt, item.id);
                    else if (receipt) elsewhere.value++;
                }
                more = page.more;
                active = page.link_active;
            }
            if (!active) hide(url.value);
        } catch { /* Without a connection the next round tries again. */ }
        if (current === run && active) timer = setTimeout(poll, POLL_MS);
    }

    async function open() {
        if (opening.value) return;
        opening.value = true;
        failed.value = false;
        try {
            const company = companyId.value;
            const address = (token: string) => receiptScanUrl(window.location.origin, token, key(), company, document.documentElement.lang || "en");
            const { token } = await receiptScanApi.openLink();
            if (disposed || company !== companyId.value) return;
            url.value = address(token);
            void poll();
        } catch {
            failed.value = true;
        } finally {
            opening.value = false;
        }
    }

    /** The code stays shown until the server confirms, because a phone can send receipts until then. */
    async function close() {
        const closing = url.value;
        failed.value = false;
        try {
            await receiptScanApi.closeLink();
            hide(closing);
        } catch {
            if (url.value === closing) failed.value = true;
        }
    }

    // Start over for another company. The shown link still names the previous one.
    watch(companyId, () => {
        url.value = null;
        failed.value = false;
        elsewhere.value = 0;
        after = 0;
        void poll();
    });

    /** A copy that could not be deleted comes back on the next visit as a receipt that is already saved. */
    function discard(ids: number[]) {
        for (const id of ids) receiptScanApi.deleteItem(id).catch(() => {});
    }

    onScopeDispose(() => {
        disposed = true;
        run++;
        clearTimeout(timer);
        secretKey?.fill(0);
    });

    return { url, opening, failed, elsewhere, open, close, discard, poll };
}
