import { x25519 } from "@noble/curves/ed25519.js";
import { deriveReceiptScanSecretKey } from "./accountSeed";
import { fromB64, toB64 } from "./passphraseCrypto";
import { openSealed, sealTo, type SealedBox } from "./sealedBox";

/**
 * Receipts from a phone to the computer, end-to-end encrypted.
 *
 * The QR code holds a link whose fragment, which a browser never sends to the server, carries the upload token,
 * the public key of the computer and the company. The phone seals each receipt to that key.
 */

const INFO = "satflux-receipt-scan-v1";

export type ReceiptScanTarget = { token: string; publicKey: Uint8Array; company: string };
export type SentReceipt = { company: string; code: string; photo: Uint8Array | null };

const toB64Url = (bytes: Uint8Array) => toB64(bytes).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");
const fromB64Url = (text: string) => fromB64(text.replace(/-/g, "+").replace(/_/g, "/"));

export function receiptScanUrl(origin: string, token: string, secretKey: Uint8Array, company: string, language: string): string {
    // A phone that was never on Satflux would otherwise show the page in English.
    return `${origin}/receipt-scan?lang=${encodeURIComponent(language)}#${token}.${toB64Url(x25519.getPublicKey(secretKey))}.${company}`;
}

/** null when the page was opened without the QR code or the link is incomplete. */
export function parseReceiptScanFragment(hash: string): ReceiptScanTarget | null {
    const match = /^#([A-Za-z0-9]{40})\.([A-Za-z0-9_-]{43})\.([A-Za-z0-9_-]{1,64})$/.exec(hash);
    if (!match) return null;
    return { token: match[1]!, publicKey: fromB64Url(match[2]!), company: match[3]! };
}

export function sealReceipt(target: ReceiptScanTarget, code: string, photo: Uint8Array | null): Promise<SealedBox> {
    const message = { company: target.company, code, photo: photo && toB64(photo) };
    return sealTo(target.publicKey, new TextEncoder().encode(JSON.stringify(message)), INFO);
}

/** null when the box is damaged or was sealed through a link of another company or for another recovery phrase. */
export async function openReceipt(secretKey: Uint8Array, sealed: SealedBox): Promise<SentReceipt | null> {
    const plain = await openSealed(secretKey, sealed, INFO);
    if (!plain) return null;
    try {
        const message = JSON.parse(new TextDecoder().decode(plain)) as Record<string, unknown>;
        if (typeof message.company !== "string" || typeof message.code !== "string") return null;
        return { company: message.company, code: message.code, photo: typeof message.photo === "string" ? fromB64(message.photo) : null };
    } catch {
        return null;
    }
}

export { deriveReceiptScanSecretKey };
