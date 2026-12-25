import { computed, onScopeDispose, ref } from "vue";
import { receiptScanApi } from "@/services/api";
import { sealReceipt, type ReceiptScanTarget } from "@/services/receiptScanLink";
import { compactReceiptPhoto } from "@/utils/receiptPhoto";

/** The phone's side of scanning by phone: seals receipts and sends them one by one, waiting out a lost connection. */

const RETRY_MS = 4_000;

type Upload = { id: string; key: string; code: string; photo: File | null; state: "waiting" | "sent" | "failed" };

export function useReceiptUpload(target: ReceiptScanTarget | null) {
    const uploads = ref<Upload[]>([]);
    /** Nothing more can be sent until the user acts on the computer. */
    const stopped = ref<"expired" | "full" | null>(null);
    const offline = ref(false);
    const unsent = computed(() => uploads.value.some((upload) => upload.state === "waiting"));
    let working = false;
    let disposed = false;
    onScopeDispose(() => { disposed = true; });

    function handle(error: unknown): boolean {
        const status = (error as { response?: { status?: number } })?.response?.status;
        if (status === 410 || status === 409) {
            stopped.value = status === 410 ? "expired" : "full";
            return true;
        }
        return false;
    }

    async function work() {
        if (working || !target) return;
        working = true;
        try {
            while (!disposed && !stopped.value) {
                const next = uploads.value.find((upload) => upload.state === "waiting");
                if (!next) break;
                try {
                    const photo = next.photo && new Uint8Array(await (await compactReceiptPhoto(next.photo, "receipt.jpg")).arrayBuffer());
                    await receiptScanApi.addItem(target.token, next.id, await sealReceipt(target, next.code, photo));
                    next.state = "sent";
                    next.photo = null;
                    offline.value = false;
                } catch (error) {
                    offline.value = false;
                    if (handle(error)) break;
                    const status = (error as { response?: { status?: number } })?.response?.status;
                    const temporary = (error as { isAxiosError?: boolean })?.isAxiosError && (!status || status === 429 || status >= 500);
                    if (!temporary) {
                        next.state = "failed";
                        continue;
                    }
                    offline.value = true;
                    await new Promise((resolve) => setTimeout(resolve, RETRY_MS));
                }
            }
        } finally {
            working = false;
        }
    }

    function send(key: string, code: string, photo: File | null = null) {
        uploads.value.push({ id: crypto.randomUUID(), key, code, photo, state: "waiting" });
        void work();
    }

    function resume() {
        stopped.value = null;
        void work();
    }

    async function check() {
        if (!target) return;
        try {
            await receiptScanApi.checkLink(target.token);
        } catch (error) {
            handle(error);
        }
    }

    /** The code and its photo travel separately; the receipt is sent when both are. */
    function stateOf(key: string): Upload["state"] {
        const own = uploads.value.filter((upload) => upload.key === key);
        return own.find((upload) => upload.state === "failed")?.state ?? own.find((upload) => upload.state === "waiting")?.state ?? "sent";
    }

    return { stopped, offline, unsent, send, resume, check, stateOf };
}
