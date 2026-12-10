import { choosePaymentQr, decodeQrCodes, type QrDecoder } from './paymentQrDecode';
import { parsePaymentQr, type PaymentQr } from './paymentQrPayload';

/**
 * Finds the payment QR code printed on a PDF: the pages are drawn in this browser and the drawing is searched
 * for QR codes. Nothing is sent anywhere. A document without a readable payment code yields null.
 */

const MAX_FILE_BYTES = 10 * 1024 * 1024;
const MAX_PAGES = 3;
const MAX_PIXELS = 12_000_000;
const SCAN_BUDGET_MS = 20_000;
// Drawing resolution in dots per inch. On a sample of supplier PDFs, drawing again at 220 and at 100 found one
// code in twenty more, and tripled the wait for the many documents that carry no code.
const RESOLUTION = 150;

function grayscale(rgba: Uint8ClampedArray, pixels: number): Uint8ClampedArray {
    const luminance = new Uint8ClampedArray(pixels);
    for (let pixel = 0, offset = 0; pixel < pixels; pixel++, offset += 4) {
        // Transparent areas of a page are paper.
        const alpha = rgba[offset + 3] / 255;
        const gray = (rgba[offset] * 299 + rgba[offset + 1] * 587 + rgba[offset + 2] * 114) / 1000;
        luminance[pixel] = gray * alpha + 255 * (1 - alpha);
    }
    return luminance;
}

export async function scanPdfForPaymentQr(file: Blob, signal?: AbortSignal): Promise<PaymentQr | null> {
    if (!file.size || file.size > MAX_FILE_BYTES) return null;
    try {
        const [{ readIsolatedPdf }, zxing, bytes] = await Promise.all([
            import('../evolu/migrationIsdocPdf'),
            import('html5-qrcode/third_party/zxing-js.umd'),
            file.arrayBuffer(),
        ]);
        const decoder = ((zxing as { default?: unknown }).default ?? zxing) as unknown as QrDecoder;
        return await readIsolatedPdf(new Uint8Array(bytes), async task => {
            const pdf = await task.promise;
            if (!Number.isInteger(pdf.numPages) || pdf.numPages < 1) return null;
            for (let number = 1; number <= Math.min(pdf.numPages, MAX_PAGES); number++) {
                if (task.destroyed || signal?.aborted) return null;
                const page = await pdf.getPage(number);
                const base = page.getViewport({ scale: 1 });
                if (![base.width, base.height].every(value => Number.isFinite(value) && value > 0 && value <= 20_000)) return null;
                const scale = Math.min(RESOLUTION / 72, Math.sqrt(MAX_PIXELS / (base.width * base.height)));
                const viewport = page.getViewport({ scale });
                const canvas = document.createElement('canvas');
                const width = canvas.width = Math.max(1, Math.floor(viewport.width));
                const height = canvas.height = Math.max(1, Math.floor(viewport.height));
                let texts: string[] = [];
                try {
                    await page.render({ canvas, viewport }).promise;
                    const drawn = canvas.getContext('2d')?.getImageData(0, 0, width, height);
                    if (drawn) texts = decodeQrCodes(decoder, grayscale(drawn.data, width * height), width, height);
                } finally {
                    canvas.width = canvas.height = 0;
                    page.cleanup();
                }
                // The first page that shows a payment code decides.
                if (texts.some(text => parsePaymentQr(text) !== null)) return choosePaymentQr(texts);
            }
            return null;
        }, signal, SCAN_BUDGET_MS);
    } catch {
        return null;
    }
}
