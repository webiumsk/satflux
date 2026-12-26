/**
 * Slovak cash register receipts (eKasa). The QR code of a receipt carries its identifier, and the public
 * "verify a receipt" service of the Financial Administration returns the registered receipt. The browser asks
 * that service directly: no receipt data passes through Satflux.
 *
 * The service is public but not documented, so every answer is checked field by field and an unexpected one
 * counts as "unavailable", never as receipt data.
 */

export const EKASA_LOOKUP_URL = "https://ekasa.financnasprava.sk/mdu/api/v1/opd/receipt/find";

const LOOKUP_TIMEOUT_MS = 10_000;
/** The service limits request rates, so a failed lookup waits before it is repeated. */
const RETRY_DELAYS_MS = [0, 1_000, 3_000];
const MAX_ITEMS = 500;

export type EkasaCode =
    | { kind: "online"; key: string; receiptId: string }
    | {
        kind: "offline"; key: string; okp: string; cashRegisterCode: string;
        /** `dd.MM.yyyy HH:mm:ss`, the form the service expects. */
        issuedAt: string; issueDate: string; receiptNumber: number; total: string;
    };

export type EkasaVatRow = { rate: string; base: string; vat: string };
/** `invoice_payment` settles an invoice that is usually already an expense; `unusable` is no purchase at all. */
export type EkasaReceiptKind = "purchase" | "invoice_payment" | "unusable";
export type EkasaReceipt = {
    receiptId: string | null;
    /** The seller's code (OKP), all that an offline receipt has until it is registered. A receipt found by its UID always has it. */
    sellerCode: string | null;
    kind: EkasaReceiptKind;
    issueDate: string;
    total: string;
    supplierName: string | null;
    registrationNumber: string | null;
    taxId: string | null;
    vatId: string | null;
    invoiceNumber: string | null;
    vat: EkasaVatRow[];
    items: { name: string; quantity: string; price: string }[];
};
export type EkasaLookup =
    | { status: "found"; receipt: EkasaReceipt }
    | { status: "not_found" }
    | { status: "unavailable" };

function validDate(year: number, month: number, day: number): string | null {
    const date = new Date(Date.UTC(year, month - 1, day));
    return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day
        ? date.toISOString().slice(0, 10) : null;
}

/** The seller's code (OKP). A UID has another form. */
export const isSellerCode = (value: string) => /^[0-9A-F]{8}(?:-[0-9A-F]{8}){4}$/i.test(value);

/** What the keys of an English layout produce on a Slovak or Czech one: the digit row, `-` and `:`. */
const READER_KEYS: Record<string, string> = {
    "+": "1", "ľ": "2", "ě": "2", "š": "3", "č": "4", "ť": "5", "ř": "5", "ž": "6", "ý": "7", "á": "8", "í": "9", "é": "0",
    "=": "-", "\"": ":",
};

/** The content of a receipt QR code, or null for any other code. Accepts an identifier typed by hand as well. */
export function parseEkasaCode(raw: string): EkasaCode | null {
    // A handheld reader types the code as if the keyboard were English.
    return readEkasaCode(raw.trim()) ?? readEkasaCode(raw.trim().toLowerCase().replace(/./gu, (key) => READER_KEYS[key] ?? key));
}

function readEkasaCode(text: string): EkasaCode | null {
    if (/^[A-Z]-[0-9A-F]{32}$/i.test(text)) {
        const receiptId = text.toUpperCase();
        return { kind: "online", key: receiptId, receiptId };
    }
    // A register without a connection prints: OKP:register:yyMMddHHmmss:number:total
    const offline = /^([0-9A-F]{8}(?:-[0-9A-F]{8}){4}):(\d{16,17}):(\d{12}):(\d{1,10}):(-?\d{1,10}(?:\.\d{1,2})?)$/i.exec(text);
    if (!offline) return null;
    const [, okp, cashRegisterCode, stamp, number, total] = offline as unknown as [string, string, string, string, string, string];
    const [yy, month, day, hour, minute, second] = stamp.match(/\d\d/g) as [string, string, string, string, string, string];
    const issueDate = validDate(2000 + Number(yy), Number(month), Number(day));
    if (!issueDate || Number(hour) > 23 || Number(minute) > 59 || Number(second) > 59) return null;
    return {
        kind: "offline", key: `${okp.toUpperCase()}:${cashRegisterCode}:${stamp}:${Number(number)}`,
        okp: okp.toUpperCase(), cashRegisterCode, issueDate,
        issuedAt: `${day}.${month}.20${yy} ${hour}:${minute}:${second}`,
        receiptNumber: Number(number), total: Number(total).toFixed(2),
    };
}

type Json = Record<string, unknown>;
const object = (value: unknown): Json | null => value && typeof value === "object" && !Array.isArray(value) ? value as Json : null;
const list = (value: unknown): Json[] => Array.isArray(value)
    ? value.slice(0, MAX_ITEMS).map(object).filter((entry): entry is Json => entry !== null) : [];
const amount = (value: unknown): string | null => typeof value === "number" && Number.isFinite(value) && Math.abs(value) < 1e10
    ? value.toFixed(2) : null;
const plain = (value: unknown): string => typeof value === "number" && Number.isFinite(value) ? String(value) : "";
function text(value: unknown, limit: number): string | null {
    if (typeof value !== "string") return null;
    const clean = value.replace(/[\p{Cc}\s]+/gu, " ").trim();
    return clean ? Array.from(clean).slice(0, limit).join("") : null;
}

/** The registered receipt in the shape used here, or null when a value an expense needs is missing. */
export function readEkasaReceipt(value: unknown): EkasaReceipt | null {
    const receipt = object(value);
    const date = /^(\d\d)\.(\d\d)\.(\d{4})(?: |$)/.exec(typeof receipt?.issueDate === "string" ? receipt.issueDate : "");
    const issueDate = date && validDate(Number(date[3]), Number(date[2]), Number(date[1]));
    const total = amount(receipt?.totalPrice);
    if (!receipt || !issueDate || total === null) return null;
    const organization = object(receipt.organization);
    const invoiceNumber = text(receipt.invoiceNumber, 64);
    // PD is a purchase and UF an invoice payment. The other types are invalid documents and cash deposits or withdrawals.
    const kind = receipt.type === "UF" || (receipt.type === "PD" && invoiceNumber) ? "invoice_payment"
        : receipt.type === "PD" ? "purchase" : "unusable";
    const sellerCode = text(receipt.okp, 64);
    return {
        sellerCode: sellerCode && isSellerCode(sellerCode) ? sellerCode.toUpperCase() : null,
        receiptId: text(receipt.receiptId, 64), kind, issueDate, total, invoiceNumber,
        supplierName: text(organization?.name, 255),
        registrationNumber: text(receipt.ico, 20) ?? text(organization?.ico, 20),
        taxId: text(receipt.dic, 20) ?? text(organization?.dic, 20),
        vatId: text(receipt.icDph, 20) ?? text(organization?.icDph, 20),
        // The older fields (vatRateBasic and others) are empty or carry a former rate; only the summary is reliable.
        vat: list(receipt.vatSummary).flatMap((row) => {
            const base = amount(row.vatBase);
            const vat = amount(row.vatAmount);
            const rate = plain(object(row.vat)?.vatRate);
            return base !== null && vat !== null && rate && (Number(base) || Number(vat)) ? [{ rate, base, vat }] : [];
        }),
        items: list(receipt.items).flatMap((item) => {
            const name = text(item.name, 120);
            const price = amount(item.price);
            return name && price !== null ? [{ name, quantity: plain(item.quantity) || "1", price }] : [];
        }),
    };
}

function wait(ms: number, signal?: AbortSignal): Promise<void> {
    return new Promise((resolve) => {
        if (!ms || signal?.aborted) return resolve();
        const timer = setTimeout(done, ms);
        function done() {
            clearTimeout(timer);
            signal?.removeEventListener("abort", done);
            resolve();
        }
        signal?.addEventListener("abort", done, { once: true });
    });
}

/** One attempt. Null means the service did not give a usable answer and the lookup may be repeated. */
async function requestReceipt(code: EkasaCode, signal?: AbortSignal): Promise<EkasaLookup | null> {
    const controller = new AbortController();
    const stop = () => controller.abort();
    signal?.addEventListener("abort", stop, { once: true });
    const timer = setTimeout(stop, LOOKUP_TIMEOUT_MS);
    try {
        const response = await fetch(EKASA_LOOKUP_URL, {
            method: "POST", credentials: "omit", referrerPolicy: "no-referrer", cache: "no-store", signal: controller.signal,
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(code.kind === "online" ? { receiptId: code.receiptId } : {
                okp: code.okp, cashRegisterCode: code.cashRegisterCode, issueDateFormatted: code.issuedAt,
                receiptNumber: code.receiptNumber, totalAmount: Number(code.total),
            }),
        });
        if (!response.ok) return null;
        const answer = object(await response.json());
        // An unknown receipt comes back as a success with an empty receipt.
        if (!answer || answer.returnValue !== 0 || !("receipt" in answer)) return null;
        if (answer.receipt === null) return { status: "not_found" };
        const receipt = readEkasaReceipt(answer.receipt);
        // The seller's code identifies a receipt whichever code was scanned, so an answer to the UID must state it.
        const matches = receipt && (code.kind === "online" ? receipt.receiptId === code.receiptId && receipt.sellerCode !== null
            : receipt.issueDate === code.issueDate && receipt.total === code.total);
        return matches ? { status: "found", receipt } : null;
    } catch {
        return null;
    } finally {
        clearTimeout(timer);
        signal?.removeEventListener("abort", stop);
    }
}

export async function lookupEkasaReceipt(code: EkasaCode, signal?: AbortSignal): Promise<EkasaLookup> {
    for (const delay of RETRY_DELAYS_MS) {
        await wait(delay, signal);
        if (signal?.aborted) break;
        const result = await requestReceipt(code, signal);
        if (result) return result;
    }
    return { status: "unavailable" };
}
