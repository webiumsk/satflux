import { afterEach, describe, expect, it, vi } from 'vitest';
import { EKASA_LOOKUP_URL, lookupEkasaReceipt, parseEkasaCode, readEkasaReceipt } from '@/utils/ekasaReceipt';

const ID = 'O-0123456789ABCDEF0123456789ABCDEF';
const OKP = '01234567-89ABCDEF-01234567-89ABCDEF-01234567';
const OFFLINE = `${OKP}:99999999999990001:261213185128:97:190.30`;
/** The shape of a real answer with synthetic values, including its unreliable older VAT fields. */
const answer = (changes: Record<string, unknown> = {}) => ({
  receiptId: ID, okp: OKP, ico: '99999999', dic: '9999999999', icDph: 'SK9999999999', issueDate: '13.12.2026 18:51:28', type: 'PD',
  invoiceNumber: null, totalPrice: 190.3, vatRateBasic: 20, taxBaseBasic: 77.48,
  organization: { name: 'Synthetic  Optics, s. r. o.' },
  items: [{ name: '9015      Lens\r\nLens      ', quantity: 2, price: 630 }, { name: 'Discount', quantity: 1, price: -439.7 }],
  vatSummary: [{ vatBase: 90.48, vatAmount: 4.52, vat: { vatRate: 5 } }, { vatBase: 77.48, vatAmount: 17.82, vat: { vatRate: 23 } },
    { vatBase: 0, vatAmount: 0, vat: { vatRate: 0 } }],
  ...changes,
});
const respond = (body: unknown, status = 200) => ({ ok: status === 200, status, json: async () => body });

afterEach(() => { vi.unstubAllGlobals(); vi.useRealTimers(); });

describe('eKasa receipt codes', () => {
  it('reads online and offline codes', () => {
    expect(parseEkasaCode(` ${ID.toLowerCase()} `)).toEqual({ kind: 'online', key: ID, receiptId: ID });
    expect(parseEkasaCode(OFFLINE)).toMatchObject({
      kind: 'offline', okp: OKP, issuedAt: '13.12.2026 18:51:28', issueDate: '2026-12-13', receiptNumber: 97, total: '190.30',
    });
  });

  it('reads a code typed by a handheld reader on a Slovak or Czech keyboard', () => {
    const typed = (keys: Record<string, string>) => (text: string) => text.replace(/./g, (key) => keys[key] ?? key);
    const slovak = typed({ 1: '+', 2: 'ľ', 3: 'š', 4: 'č', 5: 'ť', 6: 'ž', 7: 'ý', 8: 'á', 9: 'í', 0: 'é', '-': '=', ':': '"' });
    const czech = typed({ 1: '+', 2: 'ě', 3: 'š', 4: 'č', 5: 'ř', 6: 'ž', 7: 'ý', 8: 'á', 9: 'í', 0: 'é', '-': '=', ':': '"' });
    for (const layout of [slovak, czech]) {
      expect(parseEkasaCode(layout(ID))).toEqual(parseEkasaCode(ID));
      expect(parseEkasaCode(layout(OFFLINE))).toEqual(parseEkasaCode(OFFLINE));
    }
  });

  it.each(['', 'https://example.com', 'O-123', `${ID}0`, 'SPD*1.0*ACC:SK00',
    OFFLINE.replace('261213', '261313'), OFFLINE.replace('185128', '255128'), OFFLINE.replace('190.30', 'x')])('rejects %s', (text) => {
    expect(parseEkasaCode(text)).toBeNull();
  });
});

describe('eKasa receipt data', () => {
  it('takes the registered values and the VAT summary', () => {
    expect(readEkasaReceipt(answer())).toEqual({
      receiptId: ID, sellerCode: OKP, kind: 'purchase', issueDate: '2026-12-13', total: '190.30', invoiceNumber: null,
      supplierName: 'Synthetic Optics, s. r. o.', registrationNumber: '99999999', taxId: '9999999999', vatId: 'SK9999999999',
      vat: [{ rate: '5', base: '90.48', vat: '4.52' }, { rate: '23', base: '77.48', vat: '17.82' }],
      items: [{ name: '9015 Lens Lens', quantity: '2', price: '630.00' }, { name: 'Discount', quantity: '1', price: '-439.70' }],
    });
  });

  it.each([null, 'unknown', 97])('accepts a receipt without a usable seller code', (okp) => {
    expect(readEkasaReceipt(answer({ okp }))).toMatchObject({ receiptId: ID, sellerCode: null });
  });

  it('tells purchases from invoice payments and other documents', () => {
    expect(readEkasaReceipt(answer({ type: 'UF', invoiceNumber: '2026001' }))).toMatchObject({ kind: 'invoice_payment', invoiceNumber: '2026001' });
    expect(readEkasaReceipt(answer({ invoiceNumber: '2026001' }))?.kind).toBe('invoice_payment');
    for (const type of ['ND', 'VK', 'VY', undefined]) expect(readEkasaReceipt(answer({ type }))?.kind).toBe('unusable');
  });

  it.each([null, [], 'x', answer({ issueDate: '31.02.2026 10:00:00' }), answer({ issueDate: null }), answer({ totalPrice: '190.30' })])(
    'does not guess from an incomplete receipt', (value) => { expect(readEkasaReceipt(value)).toBeNull(); });
});

describe('eKasa lookup', () => {
  it('asks the public service without credentials or a referrer', async () => {
    const fetch = vi.fn().mockResolvedValue(respond({ returnValue: 0, receipt: answer() }));
    vi.stubGlobal('fetch', fetch);
    expect(await lookupEkasaReceipt(parseEkasaCode(ID)!)).toMatchObject({ status: 'found', receipt: { total: '190.30' } });
    expect(fetch).toHaveBeenCalledTimes(1);
    expect(fetch.mock.calls[0]![0]).toBe(EKASA_LOOKUP_URL);
    expect(fetch.mock.calls[0]![1]).toMatchObject({ method: 'POST', credentials: 'omit', referrerPolicy: 'no-referrer', body: JSON.stringify({ receiptId: ID }) });
  });

  it('sends the five values of an offline code', async () => {
    const fetch = vi.fn().mockResolvedValue(respond({ returnValue: 0, receipt: answer() }));
    vi.stubGlobal('fetch', fetch);
    expect((await lookupEkasaReceipt(parseEkasaCode(OFFLINE)!)).status).toBe('found');
    expect(JSON.parse(fetch.mock.calls[0]![1].body)).toEqual({
      okp: OKP, cashRegisterCode: '99999999999990001', issueDateFormatted: '13.12.2026 18:51:28', receiptNumber: 97, totalAmount: 190.3,
    });
  });

  it('accepts an unknown receipt at once', async () => {
    const fetch = vi.fn().mockResolvedValue(respond({ returnValue: 0, receipt: null }));
    vi.stubGlobal('fetch', fetch);
    expect(await lookupEkasaReceipt(parseEkasaCode(ID)!)).toEqual({ status: 'not_found' });
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  it.each([
    ['a refusal', () => respond({}, 429)],
    ['a page instead of data', () => ({ ok: true, json: async () => { throw new SyntaxError(); } })],
    ['another receipt', () => respond({ returnValue: 0, receipt: answer({ receiptId: ID.replace('0', '1') }) })],
    ['a receipt without its seller code', () => respond({ returnValue: 0, receipt: answer({ okp: null }) })],
    ['an answer without a receipt', () => respond({ returnValue: 1 })],
  ])('repeats after %s and then reports the service as unavailable', async (_label, response) => {
    vi.useFakeTimers();
    const fetch = vi.fn().mockImplementation(async () => response());
    vi.stubGlobal('fetch', fetch);
    const result = lookupEkasaReceipt(parseEkasaCode(ID)!);
    await vi.runAllTimersAsync();
    expect(await result).toEqual({ status: 'unavailable' });
    expect(fetch).toHaveBeenCalledTimes(3);
  });

  it('stops when the page is left', async () => {
    const fetch = vi.fn();
    vi.stubGlobal('fetch', fetch);
    expect(await lookupEkasaReceipt(parseEkasaCode(ID)!, AbortSignal.abort())).toEqual({ status: 'unavailable' });
    expect(fetch).not.toHaveBeenCalled();
  });
});
