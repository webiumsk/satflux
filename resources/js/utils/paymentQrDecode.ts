import { parsePaymentQr, type PaymentQr } from './paymentQrPayload';

/** Finding QR codes on a grayscale drawing of a page, and the one payment they state. Runs in the browser only. */

const MAX_CODES_PER_AREA = 5;
const MIN_WINDOW = 120;

type QrResult = { getText(): string; getResultPoints(): { getX(): number; getY(): number }[] };
export type QrDecoder = {
    DecodeHintType: { TRY_HARDER: number };
    RGBLuminanceSource: new (luminance: Uint8ClampedArray, width: number, height: number) => object;
    HybridBinarizer: new (source: object) => object;
    BinaryBitmap: new (binarizer: object) => object;
    QRCodeReader: new () => { decode(bitmap: object, hints: Map<number, unknown>): QrResult };
};

/**
 * Every QR code on one grayscale drawing of a page. The decoder reports one code at a time and often none when the
 * drawing shows several, so each found code is blanked, and the drawing is then searched again in overlapping
 * windows of half its shorter side: a code up to a quarter of that side lies whole inside at least one window.
 */
export function decodeQrCodes(decoder: QrDecoder, luminance: Uint8ClampedArray, width: number, height: number): string[] {
    const hints = new Map<number, unknown>([[decoder.DecodeHintType.TRY_HARDER, true]]);
    const texts = new Set<string>();

    function search(left: number, top: number, areaWidth: number, areaHeight: number) {
        const whole = areaWidth === width && areaHeight === height;
        for (let attempt = 0; attempt < MAX_CODES_PER_AREA; attempt++) {
            let area = luminance;
            if (!whole) {
                area = new Uint8ClampedArray(areaWidth * areaHeight);
                for (let y = 0; y < areaHeight; y++) {
                    area.set(luminance.subarray((top + y) * width + left, (top + y) * width + left + areaWidth), y * areaWidth);
                }
            }
            let result: QrResult;
            try {
                const source = new decoder.RGBLuminanceSource(area, areaWidth, areaHeight);
                result = new decoder.QRCodeReader().decode(new decoder.BinaryBitmap(new decoder.HybridBinarizer(source)), hints);
            } catch {
                return;
            }
            texts.add(result.getText());
            const xs = result.getResultPoints().map(point => left + point.getX());
            const ys = result.getResultPoints().map(point => top + point.getY());
            if (!xs.length) return;
            const margin = 0.35 * Math.max(Math.max(...xs) - Math.min(...xs), Math.max(...ys) - Math.min(...ys)) + 8;
            const from = Math.max(0, Math.floor(Math.min(...xs) - margin));
            const to = Math.min(width, Math.ceil(Math.max(...xs) + margin));
            const bottom = Math.min(height, Math.ceil(Math.max(...ys) + margin));
            for (let y = Math.max(0, Math.floor(Math.min(...ys) - margin)); y < bottom; y++) luminance.fill(255, y * width + from, y * width + to);
        }
    }

    search(0, 0, width, height);
    const size = Math.round(Math.min(width, height) / 2);
    if (size >= MIN_WINDOW) {
        const starts = (length: number) => {
            const positions: number[] = [];
            for (let position = 0; position + size < length; position += size >> 1) positions.push(position);
            positions.push(length - size);
            return positions;
        };
        for (const top of starts(height)) for (const left of starts(width)) search(left, top, size, size);
    }
    return [...texts];
}

/**
 * The one payment the codes of a document state. Suppliers often print the same payment in two standards; such
 * codes agree and the most detailed one is used. Codes that state different accounts, amounts or symbols state
 * no single payment, and nothing is read. A value that a code leaves out contradicts nothing.
 */
export function choosePaymentQr(texts: readonly string[]): PaymentQr | null {
    const payments = texts.map(parsePaymentQr).filter((payment): payment is PaymentQr => payment !== null);
    if (!payments.length) return null;
    const same = (left: string | number | null, right: string | number | null) => left === null || right === null || left === right;
    const agree = (left: PaymentQr, right: PaymentQr) => left.iban === right.iban
        && same(left.amount, right.amount) && (left.amount === null || right.amount === null || left.currency === right.currency)
        && same(left.variableSymbol, right.variableSymbol) && same(left.constantSymbol, right.constantSymbol)
        && same(left.specificSymbol, right.specificSymbol);
    // Every pair is compared, so a code that leaves a value out cannot hide two others that differ in it.
    if (!payments.every((left, index) => payments.slice(index + 1).every(right => agree(left, right)))) return null;
    const detail = (payment: PaymentQr) => [payment.iban, payment.amount, payment.variableSymbol, payment.constantSymbol,
        payment.specificSymbol, payment.dueDate, payment.beneficiaryName].filter(value => value !== null).length;
    return payments.reduce((chosen, payment) => detail(payment) > detail(chosen) ? payment : chosen);
}
