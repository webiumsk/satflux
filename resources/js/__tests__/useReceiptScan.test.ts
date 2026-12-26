import { effectScope } from 'vue';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { receiptEdited, receiptNeedsPhoto, receiptReady, useReceiptScan } from '@/composables/useReceiptScan';
import type { EkasaLookup, EkasaReceipt } from '@/utils/ekasaReceipt';

const lookup = vi.hoisted(() => vi.fn());
vi.mock('@/utils/ekasaReceipt', async (original) => ({ ...(await original<typeof import('@/utils/ekasaReceipt')>()), lookupEkasaReceipt: lookup }));

const id = (digit: number) => `O-${String(digit).repeat(32)}`;
const found = (changes: Partial<EkasaReceipt> = {}): EkasaLookup => ({ status: 'found', receipt: {
  receiptId: id(1), sellerCode: '1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D', kind: 'purchase', issueDate: '2026-12-13', total: '190.30', supplierName: 'Synthetic Shop', registrationNumber: null,
  taxId: null, vatId: null, invoiceNumber: null, vat: [], items: [], ...changes,
} });
const photo = new File(['x'], 'receipt.jpg');
const settle = () => new Promise((resolve) => setTimeout(resolve));

beforeEach(() => { lookup.mockReset(); });

describe('scanned receipts', () => {
  it('fills in a verified purchase and selects it', async () => {
    lookup.mockResolvedValue(found());
    const scan = effectScope().run(useReceiptScan)!;
    expect(scan.add(id(1), photo).status).toBe('added');
    expect(receiptReady(scan.entries.value[0]!)).toBe(false);
    await settle();
    expect(scan.entries.value[0]).toMatchObject({ supplierName: 'Synthetic Shop', issueDate: '2026-12-13', total: '190.30', selected: true });
    expect(receiptNeedsPhoto(scan.entries.value[0]!)).toBe(false);
    expect(receiptReady(scan.entries.value[0]!)).toBe(true);
  });

  it('lists a receipt once and refuses other codes', async () => {
    lookup.mockResolvedValue(found());
    const scan = effectScope().run(useReceiptScan)!;
    scan.add(id(1));
    expect(scan.add(id(1).toLowerCase(), photo).status).toBe('repeated');
    expect(scan.add('https://example.com').status).toBe('unknown');
    await settle();
    expect(scan.entries.value).toHaveLength(1);
    expect(scan.entries.value[0]!.photo?.name).toBe('receipt.jpg');
    expect(lookup).toHaveBeenCalledTimes(1);
  });

  it('asks for one receipt at a time', async () => {
    const answers: ((value: EkasaLookup) => void)[] = [];
    lookup.mockImplementation(() => new Promise((resolve) => answers.push(resolve)));
    const scan = effectScope().run(useReceiptScan)!;
    scan.add(id(1));
    scan.add(id(2));
    await settle();
    expect(answers).toHaveLength(1);
    answers[0]!(found());
    await settle();
    expect(answers).toHaveLength(2);
  });

  it('leaves invoice payments and unknown receipts to the user, asking for the photo of an unknown one', async () => {
    lookup.mockResolvedValueOnce(found({ kind: 'invoice_payment', invoiceNumber: '2026001' })).mockResolvedValueOnce({ status: 'not_found' });
    const scan = effectScope().run(useReceiptScan)!;
    scan.add(id(1));
    scan.add(id(2), photo);
    await settle();
    const [unknown, payment] = scan.entries.value;
    expect(payment!.selected).toBe(false);
    expect(receiptReady(payment!)).toBe(true);
    expect(receiptNeedsPhoto(payment!)).toBe(false);
    expect(unknown).toMatchObject({ selected: false, issueDate: '' });
    expect(receiptNeedsPhoto(unknown!)).toBe(true);
    expect(receiptReady(unknown!)).toBe(false);
  });

  it('needs a photo once the date or the amount differs from eKasa', async () => {
    lookup.mockResolvedValue(found());
    const scan = effectScope().run(useReceiptScan)!;
    scan.add(id(1));
    await settle();
    const entry = scan.entries.value[0]!;
    entry.supplierName = 'Renamed';
    entry.total = '190.3';
    expect(receiptEdited(entry)).toBe(false);
    entry.total = '19.03';
    expect(receiptNeedsPhoto(entry)).toBe(true);
    entry.total = '190.30';
    entry.issueDate = '2026-12-14';
    expect(receiptNeedsPhoto(entry)).toBe(true);
  });

  it('never offers a document that is no purchase', async () => {
    lookup.mockResolvedValue(found({ kind: 'unusable' }));
    const scan = effectScope().run(useReceiptScan)!;
    scan.add(id(1));
    await settle();
    expect(receiptReady(scan.entries.value[0]!)).toBe(false);
    expect(scan.unsaved.value).toHaveLength(0);
  });

  it('stops looking up when the page is left', async () => {
    let signal: AbortSignal | undefined;
    lookup.mockImplementation((_code, given: AbortSignal) => { signal = given; return new Promise(() => {}); });
    const scope = effectScope();
    scope.run(useReceiptScan)!.add(id(1));
    await settle();
    scope.stop();
    expect(signal?.aborted).toBe(true);
  });
});
