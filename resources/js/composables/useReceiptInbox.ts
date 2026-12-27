import { computed, onScopeDispose, ref, watch, type Ref } from "vue";
import { getStoredAccountMnemonic } from "@/services/accountSeed";
import { receiptScanApi } from "@/services/api";
import { deriveReceiptScanSecretKey, openReceipt, receiptScanUrl, type SentReceipt } from "@/services/receiptScanLink";

/** The computer's side of scanning by phone: shows a link for the QR code and takes the sent receipts over. */

const POLL_MS = 4_000;
/** Without a link nothing is expected, but another device can open one at any time. */
const IDLE_POLL_MS = 30_000;

export function useReceiptInbox(companyId: Ref<string>, receive: (receipt: SentReceipt, id: number) => void) {
    /** The link opened by this page; only this page knows the address for its QR code. */
    const link = ref<{ id: string; url: string } | null>(null);
    /** The link of the account through which a phone can send now, whichever page opened it. */
    const active = ref<string | null>(null);
    const url = computed(() => link.value && link.value.id === active.value ? link.value.url : null);
    /** A phone can send through a QR code that this page cannot show. */
    const hidden = computed(() => active.value !== null && !url.value);
    const opening = ref(false);
    const failed = ref<"open" | "stop" | null>(null);
    /**
     * Items that this page cannot open: receipts of another company, or damaged ones. Only the company that showed the
     * QR code can tell which.
     */
    const elsewhere = ref<number[]>([]);

    /** By link, for the open company. */
    const keys = new Map<string, Uint8Array>();
    let after = 0;
    let run = 0;
    let disposed = false;
    let timer: ReturnType<typeof setTimeout> | undefined;

    function key(linkId: string): Uint8Array {
        const known = keys.get(linkId);
        if (known) return known;
        const mnemonic = getStoredAccountMnemonic();
        if (!mnemonic) throw new Error("recovery_phrase_unavailable");
        const derived = deriveReceiptScanSecretKey(mnemonic, companyId.value, linkId);
        keys.set(linkId, derived);
        return derived;
    }

    function forgetKeys() {
        keys.forEach((secret) => secret.fill(0));
        keys.clear();
    }

    /** A failed attempt to stop a link ends with it. A failure to open one stays visible. */
    function setActive(id: string | null) {
        if (active.value !== id && failed.value === "stop") failed.value = null;
        active.value = id;
    }

    async function poll() {
        if (disposed) return;
        clearTimeout(timer);
        const current = ++run;
        let wait = POLL_MS;
        let working: string | null = null;
        try {
            for (let more = true; more;) {
                const page = await receiptScanApi.items(after);
                if (current !== run) return;
                for (const item of page.data) {
                    const receipt = await openReceipt(key(item.link ?? ""), item.sealed);
                    if (current !== run) return;
                    after = item.id;
                    if (receipt?.company === companyId.value) receive(receipt, item.id);
                    else elsewhere.value.push(item.id);
                }
                more = page.more;
                working = page.link;
            }
            setActive(working);
            if (!working) wait = IDLE_POLL_MS;
        } catch { /* Without a connection the next round tries again. */ }
        if (current === run) timer = setTimeout(poll, wait);
    }

    async function open() {
        if (opening.value) return;
        opening.value = true;
        failed.value = null;
        try {
            // A new link ends the previous one, so do not ask for one whose QR code could not be shown.
            if (!getStoredAccountMnemonic()) throw new Error("recovery_phrase_unavailable");
            const company = companyId.value;
            const { id, token } = await receiptScanApi.openLink();
            if (disposed || company !== companyId.value) return;
            link.value = { id, url: receiptScanUrl(window.location.origin, token, key(id), company, document.documentElement.lang || "en") };
            setActive(id);
            void poll();
        } catch {
            failed.value = "open";
        } finally {
            opening.value = false;
        }
    }

    /** The link stays shown until the server confirms, because a phone can send receipts until then. */
    async function close() {
        const closing = active.value;
        if (!closing) return;
        failed.value = null;
        try {
            await receiptScanApi.closeLink(closing);
            if (active.value !== closing) return;
            setActive(null);
            // An answer that is on its way may still name the ended link.
            void poll();
        } catch {
            if (active.value === closing) failed.value = "stop";
        }
    }

    // Start over for another company. The shown code still names the previous one, but its link can be stopped here.
    watch(companyId, () => {
        link.value = null;
        failed.value = null;
        elsewhere.value = [];
        after = 0;
        forgetKeys();
        void poll();
    });

    /** Deletes the copies on the server and returns those that could not be deleted. */
    async function discard(ids: number[]): Promise<number[]> {
        const results = await Promise.allSettled(ids.map((id) => receiptScanApi.deleteItem(id)));
        return ids.filter((_, index) => results[index]!.status === "rejected");
    }

    /** Makes room for new receipts. Returns whether all of them were deleted. */
    async function discardElsewhere(): Promise<boolean> {
        const ids = elsewhere.value.slice();
        const failed = await discard(ids);
        elsewhere.value = elsewhere.value.filter((id) => !ids.includes(id) || failed.includes(id));
        return !failed.length;
    }

    onScopeDispose(() => {
        disposed = true;
        run++;
        clearTimeout(timer);
        forgetKeys();
    });

    return { url, hidden, opening, failed, elsewhere, open, close, discard, discardElsewhere, poll };
}
