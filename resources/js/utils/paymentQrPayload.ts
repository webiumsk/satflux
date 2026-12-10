import { normalizePaymentIban } from './paymentIban';

/**
 * What a payment QR code printed on a supplier's document states: PAY by square (SK), EPC / SEPA (EU) or
 * QR Platba / SPAYD (CZ). Read in the browser only; nothing here performs a request.
 */
export type PaymentQr = {
    format: 'bysquare' | 'epc' | 'spayd';
    /** A checksum-valid IBAN, and only when the code names exactly one account. */
    iban: string | null;
    amount: number | null;
    currency: string | null;
    variableSymbol: string | null;
    constantSymbol: string | null;
    specificSymbol: string | null;
    /** YYYY-MM-DD */
    dueDate: string | null;
    beneficiaryName: string | null;
};

const MAX_TEXT = 4096;

export function parsePaymentQr(text: string): PaymentQr | null {
    if (text.length < 12 || text.length > MAX_TEXT) return null;
    if (text.startsWith('SPD*')) return spayd(text);
    if (text.startsWith('BCD')) return epc(text);
    return /^[0-9A-V]+$/.test(text) ? payBySquare(text) : null;
}

function digits(value: string | undefined, max: number): string | null {
    const symbol = (value ?? '').trim();
    return new RegExp(`^\\d{1,${max}}$`).test(symbol) ? symbol : null;
}

function amountOf(value: string | undefined): number | null {
    const amount = (value ?? '').trim();
    if (!/^\d{1,12}(\.\d{1,2})?$/.test(amount)) return null;
    return Number(amount) > 0 ? Number(amount) : null;
}

function currencyOf(value: string | undefined): string | null {
    const currency = (value ?? '').trim().toUpperCase();
    return /^[A-Z]{3}$/.test(currency) ? currency : null;
}

function dateOf(value: string | undefined): string | null {
    const match = /^(\d{4})(\d{2})(\d{2})$/.exec((value ?? '').trim());
    if (!match) return null;
    const [year, month, day] = [Number(match[1]), Number(match[2]), Number(match[3])];
    const date = new Date(Date.UTC(year, month - 1, day));
    return year >= 2000 && date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day
        ? `${match[1]}-${match[2]}-${match[3]}` : null;
}

function nameOf(value: string | undefined): string | null {
    const name = (value ?? '').replace(/\s+/g, ' ').trim();
    return name && Array.from(name).length <= 140 ? name : null;
}

/**
 * PAY by square 1.0 / 1.1: one payment order to one account. Standing orders, direct debits and codes with
 * several payments are not a single transfer and are not read.
 */
function payBySquare(text: string): PaymentQr | null {
    const framed = base32hex(text);
    // Header nibbles: type (0 = PAY), version, document type, reserved. Then the decoded length.
    if (!framed || framed.length < 10 || framed[0] >> 4 !== 0) return null;
    const size = framed[2] | (framed[3] << 8);
    if (size < 5) return null;
    const body = lzmaDecode(framed.subarray(4), size);
    if (!body || new DataView(body.buffer, body.byteOffset).getUint32(0, true) !== crc32(body.subarray(4))) return null;
    let fields: string[];
    try {
        fields = new TextDecoder('utf-8', { fatal: true }).decode(body.subarray(4)).split('\t');
    } catch {
        return null;
    }
    // [0] invoice id, [1] payments, [2] options, [3] amount, [4] currency, [5] due date, [6] VS, [7] KS, [8] SS,
    // [9] reference, [10] note, [11] accounts, then IBAN and BIC per account, the two extension flags, and from 1.1
    // the beneficiary name and address.
    if (fields[1] !== '1' || fields.length < 14) return null;
    const options = Number(fields[2]);
    const accounts = Number(fields[11]);
    if (!Number.isInteger(options) || (options & 1) !== 1 || (options & 6) !== 0) return null;
    if (!Number.isInteger(accounts) || accounts < 1 || accounts > 5) return null;
    const after = 12 + accounts * 2;
    if (fields[after] !== '0' || fields[after + 1] !== '0') return null;
    return {
        format: 'bysquare',
        iban: accounts === 1 ? normalizePaymentIban(fields[12].trim()) : null,
        amount: amountOf(fields[3]),
        currency: currencyOf(fields[4]),
        variableSymbol: digits(fields[6], 10),
        constantSymbol: digits(fields[7], 4),
        specificSymbol: digits(fields[8], 10),
        dueDate: dateOf(fields[5]),
        beneficiaryName: nameOf(fields[after + 2]),
    };
}

/** EPC069-12 SEPA credit transfer: a fixed sequence of lines, always in EUR. */
function epc(text: string): PaymentQr | null {
    const lines = text.split(/\r?\n/);
    if (lines[0] !== 'BCD' || !/^00[12]$/.test(lines[1] ?? '') || lines[3] !== 'SCT') return null;
    const money = /^([A-Z]{3})(\d{1,12}(?:\.\d{1,2})?)$/.exec((lines[7] ?? '').trim());
    if (money && money[1] !== 'EUR') return null;
    // The symbols are in the structured reference, otherwise in the free text: a plain number is the variable
    // symbol, and Slovak and Czech banks also write `/VS…/SS…/KS…`. Anything else is not a symbol.
    const reference = (lines[9] ?? '').trim() || (lines[10] ?? '').trim();
    const tagged = /^(\/(VS|SS|KS)\d*)+$/i.test(reference);
    const symbol = (tag: string, max: number) => tagged ? digits(new RegExp(`/${tag}(\\d*)`, 'i').exec(reference)?.[1], max) : null;
    return {
        format: 'epc',
        iban: normalizePaymentIban((lines[6] ?? '').trim()),
        amount: money ? amountOf(money[2]) : null,
        currency: money ? 'EUR' : null,
        variableSymbol: tagged ? symbol('VS', 10) : digits(reference, 10),
        constantSymbol: symbol('KS', 4),
        specificSymbol: symbol('SS', 10),
        dueDate: null,
        beneficiaryName: nameOf(lines[5]),
    };
}

/** QR Platba (Short Payment Descriptor 1.0): `SPD*1.0*KEY:value*...`, values percent-encoded. */
function spayd(text: string): PaymentQr | null {
    const parts = text.split('*');
    if (parts[1] !== '1.0') return null;
    const values = new Map<string, string>();
    for (const part of parts.slice(2)) {
        const colon = part.indexOf(':');
        if (colon < 1) continue;
        const key = part.slice(0, colon).toUpperCase();
        // A repeated key makes the code ambiguous.
        if (values.has(key)) return null;
        try {
            values.set(key, decodeURIComponent(part.slice(colon + 1)));
        } catch {
            return null;
        }
    }
    const amount = amountOf(values.get('AM'));
    return {
        format: 'spayd',
        iban: normalizePaymentIban((values.get('ACC') ?? '').split('+')[0].trim()),
        amount,
        // The standard's default currency is the Czech koruna.
        currency: amount === null ? null : values.has('CC') ? currencyOf(values.get('CC')) : 'CZK',
        variableSymbol: digits(values.get('X-VS'), 10),
        constantSymbol: digits(values.get('X-KS'), 4),
        specificSymbol: digits(values.get('X-SS'), 10),
        dueDate: dateOf(values.get('DT')),
        beneficiaryName: nameOf(values.get('RN')),
    };
}

function base32hex(text: string): Uint8Array | null {
    const alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUV';
    const output = new Uint8Array(Math.floor(text.length * 5 / 8));
    let bits = 0;
    let value = 0;
    let length = 0;
    for (const character of text) {
        const index = alphabet.indexOf(character);
        if (index < 0) return null;
        value = ((value << 5) | index) & 0xfff;
        bits += 5;
        if (bits >= 8) {
            bits -= 8;
            output[length++] = (value >>> bits) & 255;
        }
    }
    return output.subarray(0, length);
}

function crc32(data: Uint8Array): number {
    let crc = 0xffffffff;
    for (const byte of data) {
        crc ^= byte;
        for (let bit = 0; bit < 8; bit++) crc = (crc >>> 1) ^ ((crc & 1) ? 0xedb88320 : 0);
    }
    return (crc ^ 0xffffffff) >>> 0;
}

/**
 * Raw LZMA1 with the settings PAY by square fixes (lc=3, lp=0, pb=2), with or without an end marker.
 * Returns exactly `size` bytes or null; the output can never grow past `size`.
 */
function lzmaDecode(input: Uint8Array, size: number): Uint8Array | null {
    const output = new Uint8Array(size);
    const probabilities = (length: number) => new Uint16Array(length).fill(1024);
    const isMatch = probabilities(12 << 4);
    const isRep = probabilities(12);
    const isRepG0 = probabilities(12);
    const isRepG1 = probabilities(12);
    const isRepG2 = probabilities(12);
    const isRep0Long = probabilities(12 << 4);
    const literals = probabilities(0x300 << 3);
    const slots = probabilities(4 << 6);
    const distances = probabilities(115);
    const alignment = probabilities(16);
    const lengths = { choice: probabilities(2), low: probabilities(4 << 3), mid: probabilities(4 << 3), high: probabilities(256) };
    const repeats = { choice: probabilities(2), low: probabilities(4 << 3), mid: probabilities(4 << 3), high: probabilities(256) };

    if (input.length < 5 || input[0] !== 0) return null;
    let cursor = 5;
    let range = 0xffffffff;
    let code = ((input[1] << 24) | (input[2] << 16) | (input[3] << 8) | input[4]) >>> 0;

    // Reading past the input yields zeros; a truncated stream then fails the caller's checksum.
    function normalize() {
        if (range < 0x1000000) {
            range = (range << 8) >>> 0;
            code = ((code << 8) | (input[cursor++] ?? 0)) >>> 0;
        }
    }
    function bit(model: Uint16Array, index: number): number {
        const probability = model[index];
        const bound = (range >>> 11) * probability;
        let value: number;
        if (code < bound) {
            range = bound;
            model[index] = probability + ((2048 - probability) >>> 5);
            value = 0;
        } else {
            code = (code - bound) >>> 0;
            range = (range - bound) >>> 0;
            model[index] = probability - (probability >>> 5);
            value = 1;
        }
        normalize();
        return value;
    }
    function direct(count: number): number {
        let value = 0;
        for (let i = 0; i < count; i++) {
            range >>>= 1;
            const one = code >= range ? 1 : 0;
            if (one) code = (code - range) >>> 0;
            normalize();
            value = ((value << 1) | one) >>> 0;
        }
        return value;
    }
    function tree(model: Uint16Array, offset: number, width: number): number {
        let index = 1;
        for (let i = 0; i < width; i++) index = (index << 1) | bit(model, offset + index);
        return index - (1 << width);
    }
    function reverse(model: Uint16Array, offset: number, width: number): number {
        let index = 1;
        let value = 0;
        for (let i = 0; i < width; i++) {
            const one = bit(model, offset + index);
            index = (index << 1) | one;
            value |= one << i;
        }
        return value;
    }
    function length(model: typeof lengths, positionState: number): number {
        if (bit(model.choice, 0) === 0) return tree(model.low, positionState << 3, 3);
        if (bit(model.choice, 1) === 0) return 8 + tree(model.mid, positionState << 3, 3);
        return 16 + tree(model.high, 0, 8);
    }

    let state = 0;
    let rep0 = 0;
    let rep1 = 0;
    let rep2 = 0;
    let rep3 = 0;
    let position = 0;
    while (position < size) {
        const positionState = position & 3;
        if (bit(isMatch, (state << 4) + positionState) === 0) {
            const offset = 0x300 * ((position ? output[position - 1] : 0) >>> 5);
            let symbol = 1;
            if (state >= 7) {
                let matched = output[position - rep0 - 1];
                do {
                    const matchBit = (matched >>> 7) & 1;
                    matched <<= 1;
                    const one = bit(literals, offset + ((1 + matchBit) << 8) + symbol);
                    symbol = (symbol << 1) | one;
                    if (matchBit !== one) break;
                } while (symbol < 0x100);
            }
            while (symbol < 0x100) symbol = (symbol << 1) | bit(literals, offset + symbol);
            output[position++] = symbol & 255;
            state = state < 4 ? 0 : state < 10 ? state - 3 : state - 6;
            continue;
        }
        let count: number;
        if (bit(isRep, state) !== 0) {
            if (position === 0) return null;
            if (bit(isRepG0, state) === 0) {
                if (bit(isRep0Long, (state << 4) + positionState) === 0) {
                    if (rep0 >= position) return null;
                    state = state < 7 ? 9 : 11;
                    output[position] = output[position - rep0 - 1];
                    position++;
                    continue;
                }
            } else {
                let distance: number;
                if (bit(isRepG1, state) === 0) distance = rep1;
                else {
                    if (bit(isRepG2, state) === 0) distance = rep2;
                    else {
                        distance = rep3;
                        rep3 = rep2;
                    }
                    rep2 = rep1;
                }
                rep1 = rep0;
                rep0 = distance;
            }
            count = length(repeats, positionState);
            state = state < 7 ? 8 : 11;
        } else {
            rep3 = rep2;
            rep2 = rep1;
            rep1 = rep0;
            count = length(lengths, positionState);
            state = state < 7 ? 7 : 10;
            const slot = tree(slots, Math.min(count, 3) << 6, 6);
            if (slot < 4) rep0 = slot;
            else {
                const directBits = (slot >>> 1) - 1;
                rep0 = ((2 | (slot & 1)) << directBits) >>> 0;
                if (slot < 14) rep0 = (rep0 + reverse(distances, rep0 - slot, directBits)) >>> 0;
                else rep0 = (rep0 + ((direct(directBits - 4) << 4) >>> 0) + reverse(alignment, 0, 4)) >>> 0;
            }
            // The end marker closes a stream written without a known length.
            if (rep0 === 0xffffffff) break;
        }
        count += 2;
        if (rep0 >= position || position + count > size) return null;
        for (let i = 0; i < count; i++, position++) output[position] = output[position - rep0 - 1];
    }
    return position === size ? output : null;
}
