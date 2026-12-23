import { decodeQrCodes, type QrDecoder } from "./paymentQrDecode";
import { grayscale } from "./expensePaymentQrScan";

/** Photos of receipts: finding their QR codes and shrinking them for storage. Runs in the browser only. */

export const RECEIPT_PHOTO_MAX_BYTES = 25 * 1024 * 1024;
const MAX_SOURCE_PIXELS = 120_000_000;
// The code is a small part of a photo of a whole receipt, so a second pass looks at more detail.
const SEARCH_SIDES = [1_600, 2_800];
const STORED_SIDE = 1_600;
/** Synchronized storage is limited, so a stored photo stays readable but small. */
const STORED_BYTES = 200 * 1024;
const QUALITIES = [0.75, 0.6, 0.45, 0.3];

async function drawPhoto<T>(file: Blob, side: number, use: (canvas: HTMLCanvasElement, context: CanvasRenderingContext2D) => T | Promise<T>): Promise<T> {
    const bitmap = await createImageBitmap(file, { imageOrientation: "from-image" });
    const canvas = document.createElement("canvas");
    try {
        if (bitmap.width * bitmap.height > MAX_SOURCE_PIXELS) throw new Error("receipt_photo_too_large");
        const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height));
        canvas.width = Math.max(1, Math.round(bitmap.width * scale));
        canvas.height = Math.max(1, Math.round(bitmap.height * scale));
        const context = canvas.getContext("2d", { willReadFrequently: true });
        if (!context) throw new Error("receipt_photo_unreadable");
        context.fillStyle = "#fff";
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        return await use(canvas, context);
    } finally {
        bitmap.close();
        canvas.width = canvas.height = 0;
    }
}

/** Every QR code on the photo; `accept` decides whether a closer look is still needed. */
export async function readPhotoCodes(file: Blob, accept: (text: string) => boolean): Promise<string[]> {
    if (!file.size || file.size > RECEIPT_PHOTO_MAX_BYTES) throw new Error("receipt_photo_too_large");
    const zxing = await import("html5-qrcode/third_party/zxing-js.umd");
    const decoder = ((zxing as { default?: unknown }).default ?? zxing) as unknown as QrDecoder;
    for (const side of SEARCH_SIDES) {
        const codes = await drawPhoto(file, side, (canvas, context) => {
            const { width, height } = canvas;
            return decodeQrCodes(decoder, grayscale(context.getImageData(0, 0, width, height).data, width * height), width, height);
        });
        const accepted = codes.filter(accept);
        if (accepted.length) return accepted;
    }
    return [];
}

/** A JPEG copy without the metadata of the original, such as the place where the photo was taken. */
export async function compactReceiptPhoto(file: Blob, name: string): Promise<File> {
    return drawPhoto(file, STORED_SIDE, async (canvas) => {
        let smallest: Blob | null = null;
        for (const quality of QUALITIES) {
            const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, "image/jpeg", quality));
            if (blob && (!smallest || blob.size < smallest.size)) smallest = blob;
            if (smallest && smallest.size <= STORED_BYTES) break;
        }
        if (!smallest) throw new Error("receipt_photo_unreadable");
        return new File([smallest], name, { type: "image/jpeg" });
    });
}
