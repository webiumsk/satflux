import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import QRCode from 'qrcode';
import * as zxing from 'html5-qrcode/third_party/zxing-js.umd';
import { encodePayBySquare } from '@/utils/payBySquarePayload';
import { scanPdfForPaymentQr } from '@/utils/expensePaymentQrScan';
import { choosePaymentQr, decodeQrCodes, type QrDecoder } from '@/utils/paymentQrDecode';

const reader = vi.hoisted(() => ({ readIsolatedPdf: vi.fn() }));
vi.mock('@/evolu/migrationIsdocPdf', () => reader);

const decoder = ((zxing as { default?: unknown }).default ?? zxing) as unknown as QrDecoder;
const IBAN = 'SK6807200002891987426353';
const OTHER_IBAN = 'SK3112000000198742637541';
const bySquare = (iban = IBAN, amount = '120.50') => encodePayBySquare({ iban, amount, currency: 'EUR', variableSymbol: '2026000007', beneficiaryName: 'Synthetic supplier' });
const epc = (iban = IBAN, amount = '120.50', reference = '') => ['BCD', '002', '1', 'SCT', '', 'Synthetic supplier', iban, amount && `EUR${amount}`, '', reference, '', ''].join('\n');

/** A white page of A4 proportions with the given QR codes drawn on it, as grayscale and as the RGBA a canvas returns. */
function page(texts: string[], scale = 3) {
    const width = 827;
    const height = 1169;
    const luminance = new Uint8ClampedArray(width * height).fill(255);
    const places = [[520, 80], [60, 860], [520, 860], [60, 80]];
    texts.forEach((text, index) => {
        const code = QRCode.create(text, { errorCorrectionLevel: 'M' }).modules;
        const [left, top] = places[index];
        for (let y = 0; y < code.size * scale; y++) {
            for (let x = 0; x < code.size * scale; x++) {
                if (code.data[Math.floor(y / scale) * code.size + Math.floor(x / scale)]) luminance[(top + y) * width + left + x] = 0;
            }
        }
    });
    // Lines of text-like marks, so the page is not an ideal blank sheet.
    for (let y = 420; y < 760; y += 24) for (let x = 60; x < 760; x += 3) if ((x * 7 + y) % 5 < 2) luminance.fill(60, y * width + x, y * width + x + 2);
    const rgba = new Uint8ClampedArray(width * height * 4);
    luminance.forEach((value, index) => rgba.set([value, value, value, 255], index * 4));
    return { luminance, rgba, width, height };
}

describe('payment QR codes on a drawn page', () => {
    it('finds every code on the page', () => {
        const drawn = page([bySquare(), 'https://example.test/invoice/2026000007', epc()]);
        expect(decodeQrCodes(decoder, drawn.luminance, drawn.width, drawn.height).sort()).toEqual([bySquare(), epc(), 'https://example.test/invoice/2026000007'].sort());
    });

    it('finds nothing on a blank page', () => {
        expect(decodeQrCodes(decoder, new Uint8ClampedArray(200 * 200).fill(255), 200, 200)).toEqual([]);
    });

    it('compares every pair, so a code that leaves a value out does not hide two others that differ', () => {
        const open = epc(IBAN, '');
        expect(choosePaymentQr([open, epc(IBAN, '120.50', '2026000007')])).toMatchObject({ iban: IBAN, amount: 120.5, variableSymbol: '2026000007' });
        expect(choosePaymentQr([open, epc(), epc(IBAN, '99.00')])).toBeNull();
        expect(choosePaymentQr([open, epc(IBAN, '120.50', '2026000007'), epc(IBAN, '120.50', '2026000008')])).toBeNull();
    });

    it.each([
        ['constant', '/VS2026000007/KS0308', '/VS2026000007/KS0558'],
        ['specific', '/VS2026000007/SS42', '/VS2026000007/SS43'],
    ])('reads nothing when two codes state different %s symbols', (_name, left, right) => {
        expect(choosePaymentQr([epc(IBAN, '120.50', left), epc(IBAN, '120.50', right)])).toBeNull();
        expect(choosePaymentQr([epc(IBAN, '120.50', left), epc()])).toMatchObject({ variableSymbol: '2026000007' });
    });

    it('uses the more detailed of two codes that state the same payment', () => {
        expect(choosePaymentQr(['https://example.test', epc(), bySquare()])).toMatchObject({ format: 'bysquare', iban: IBAN, amount: 120.5, variableSymbol: '2026000007' });
    });

    it.each([
        ['accounts', [bySquare(), epc(OTHER_IBAN)]],
        ['amounts', [bySquare(), epc(IBAN, '99.00')]],
    ])('reads nothing when two codes state different %s', (_name, texts) => {
        expect(choosePaymentQr(texts)).toBeNull();
    });

    it('reads nothing without a payment code', () => {
        expect(choosePaymentQr(['https://example.test', 'synthetic text'])).toBeNull();
    });
});

describe('payment QR scan of a PDF', () => {
    const file = (size = 2048) => new Blob([new Uint8Array(size)], { type: 'application/pdf' });
    let drawings: ReturnType<typeof page>[];
    let scales: number[];
    let pdf: { numPages: number; getPage: ReturnType<typeof vi.fn> };

    beforeEach(() => {
        drawings = [];
        scales = [];
        let current = drawings[0];
        pdf = { numPages: 1, getPage: vi.fn(async (number: number) => {
            current = drawings[Math.min(number, drawings.length) - 1];
            return {
                getViewport: ({ scale }: { scale: number }) => {
                    scales.push(scale);
                    return scale === 1 ? { width: 595, height: 842 } : { width: current.width, height: current.height };
                },
                render: () => ({ promise: Promise.resolve() }),
                cleanup: vi.fn(),
            };
        }) };
        reader.readIsolatedPdf.mockReset();
        reader.readIsolatedPdf.mockImplementation((_bytes: Uint8Array, read: (task: unknown) => Promise<unknown>) => read({ promise: Promise.resolve(pdf), destroyed: false }));
        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockImplementation((() => ({
            getImageData: () => ({ data: current.rgba, width: current.width, height: current.height }),
        })) as never);
    });

    afterEach(() => vi.restoreAllMocks());

    it('reads the payment code of a page drawn at 150 dots per inch, within a time budget', async () => {
        drawings = [page([bySquare()])];
        await expect(scanPdfForPaymentQr(file())).resolves.toMatchObject({ format: 'bysquare', iban: IBAN, amount: 120.5, variableSymbol: '2026000007' });
        expect(scales).toEqual([1, 150 / 72]);
        expect(reader.readIsolatedPdf.mock.calls[0][3]).toBe(20_000);
    });

    it('reads a code from a later page, and nothing when a later page contradicts an earlier one', async () => {
        drawings = [page(['https://example.test']), page([epc()]), page([bySquare()])];
        pdf.numPages = 3;
        await expect(scanPdfForPaymentQr(file())).resolves.toMatchObject({ iban: IBAN, variableSymbol: '2026000007' });
        expect(pdf.getPage.mock.calls.map(call => call[0])).toEqual([1, 2, 3]);
        drawings = [page([epc()]), page(['https://example.test']), page([bySquare(OTHER_IBAN)])];
        await expect(scanPdfForPaymentQr(file())).resolves.toBeNull();
    });

    it('reads at most the first three pages', async () => {
        drawings = [page(['https://example.test'])];
        pdf.numPages = 40;
        await expect(scanPdfForPaymentQr(file())).resolves.toBeNull();
        expect(pdf.getPage.mock.calls.map(call => call[0])).toEqual([1, 2, 3]);
    });

    it('reads nothing when the codes of a page disagree', async () => {
        drawings = [page([bySquare(), epc(OTHER_IBAN)])];
        await expect(scanPdfForPaymentQr(file())).resolves.toBeNull();
    });

    it('stops when the scan is no longer wanted', async () => {
        drawings = [page([bySquare()])];
        const stopped = new AbortController();
        stopped.abort();
        await expect(scanPdfForPaymentQr(file(), stopped.signal)).resolves.toBeNull();
        expect(pdf.getPage).not.toHaveBeenCalled();
    });

    it('gives up when reading the file or drawing outlasts the budget, and stops the work behind it', async () => {
        vi.useFakeTimers();
        try {
            const stuck = { size: 2048, arrayBuffer: () => new Promise<ArrayBuffer>(() => {}) } as unknown as Blob;
            const reading = scanPdfForPaymentQr(stuck);
            await vi.advanceTimersByTimeAsync(20_000);
            await expect(reading).resolves.toBeNull();
            expect(reader.readIsolatedPdf).not.toHaveBeenCalled();

            let inner: AbortSignal | undefined;
            reader.readIsolatedPdf.mockImplementation((_bytes: Uint8Array, _read: unknown, signal: AbortSignal) => {
                inner = signal;
                return new Promise(() => {});
            });
            const drawing = scanPdfForPaymentQr(file());
            await vi.advanceTimersByTimeAsync(19_999);
            expect(inner?.aborted).toBe(false);
            await vi.advanceTimersByTimeAsync(1);
            await expect(drawing).resolves.toBeNull();
            expect(inner?.aborted).toBe(true);
        } finally {
            vi.useRealTimers();
        }
    });

    it('releases the caller as soon as a scan that is still loading is no longer wanted', async () => {
        const stopped = new AbortController();
        const reading = scanPdfForPaymentQr({ size: 2048, arrayBuffer: () => new Promise<ArrayBuffer>(() => {}) } as unknown as Blob, stopped.signal);
        stopped.abort();
        await expect(reading).resolves.toBeNull();
        expect(reader.readIsolatedPdf).not.toHaveBeenCalled();
    });

    it('reads nothing from an empty, oversized or unreadable file', async () => {
        await expect(scanPdfForPaymentQr(file(0))).resolves.toBeNull();
        await expect(scanPdfForPaymentQr({ size: 10 * 1024 * 1024 + 1 } as Blob)).resolves.toBeNull();
        expect(reader.readIsolatedPdf).not.toHaveBeenCalled();
        reader.readIsolatedPdf.mockRejectedValue(new Error('synthetic'));
        await expect(scanPdfForPaymentQr(file())).resolves.toBeNull();
    });
});
