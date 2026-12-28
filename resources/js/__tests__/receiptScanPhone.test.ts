import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { readPhotoCodes } from '@/utils/receiptPhoto';
import ReceiptScanPhone from '@/pages/ReceiptScanPhone.vue';
import { deriveReceiptScanSecretKey, openReceipt, parseReceiptScanFragment, receiptScanUrl } from '@/services/receiptScanLink';

const mocks = vi.hoisted(() => ({ lookup: vi.fn(), check: vi.fn(), addItem: vi.fn() }));
vi.mock('vue-i18n', async (original) => ({ ...(await original<typeof import('vue-i18n')>()), useI18n: () => ({ t: (key: string) => key.replace('invoicing.', '') }) }));
vi.mock('@/components/invoicing/QrCameraScanner.vue', () => ({ default: { name: 'QrCameraScanner', emits: ['decoded'], template: '<i><slot /></i>' } }));
vi.mock('@/services/api', () => ({ receiptScanApi: { checkLink: mocks.check, addItem: mocks.addItem } }));
vi.mock('@/utils/receiptPhoto', () => ({ readPhotoCodes: vi.fn(), compactReceiptPhoto: async (file: File) => file }));
vi.mock('@/utils/ekasaReceipt', async (original) => ({ ...(await original<typeof import('@/utils/ekasaReceipt')>()), lookupEkasaReceipt: mocks.lookup }));

const secret = deriveReceiptScanSecretKey('abandon '.repeat(11) + 'about', 'company-a', 'link-1');
const token = 'T'.repeat(40);
const CODE = `O-${'1'.repeat(32)}`;
const OFFLINE = '1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D-1A2B3C4D:88812345678900001:261220101500:42:12.50';
const refused = (status: number) => Object.assign(new Error('refused'), { isAxiosError: true, response: { status } });

const open = (hash = new URL(receiptScanUrl('https://app.test', token, secret, 'company-a', 'sk')).hash) => {
  window.location.hash = hash;
  return mount(ReceiptScanPhone);
};
const scan = async (page: ReturnType<typeof open>, code: string) => {
  page.getComponent({ name: 'QrCameraScanner' }).vm.$emit('decoded', code);
  await flushPromises();
};
const received = () => Promise.all(mocks.addItem.mock.calls.map((call) => openReceipt(secret, call[2])));

beforeEach(() => {
  Object.values(mocks).forEach((mock) => mock.mockReset());
  mocks.check.mockResolvedValue(undefined);
  mocks.addItem.mockResolvedValue(undefined);
  mocks.lookup.mockResolvedValue({ status: 'not_found' });
});
afterEach(() => { vi.useRealTimers(); window.location.hash = ''; });

describe('receipt link', () => {
  it('carries everything the phone needs, and only a complete one is accepted', () => {
    const { hash, search } = new URL(receiptScanUrl('https://app.test', token, secret, '-comp_any-1', 'sk'));
    expect(parseReceiptScanFragment(hash)).toMatchObject({ token, company: '-comp_any-1' });
    expect(search).toBe('?lang=sk');
    for (const broken of ['', '#', hash.slice(0, -12), hash.replace('T', ''), hash + '/x']) expect(parseReceiptScanFragment(broken)).toBeNull();
  });
});

describe('scanning page on the phone', () => {
  it('sends each receipt once, readable only with the key of the computer', async () => {
    const page = open();
    await scan(page, CODE);
    await scan(page, CODE);
    await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_sent'));
    expect(mocks.addItem).toHaveBeenCalledTimes(1);
    expect(mocks.addItem.mock.calls[0]![0]).toBe(token);
    expect(JSON.stringify(mocks.addItem.mock.calls[0])).not.toContain(CODE);
    expect(await received()).toEqual([{ company: 'company-a', code: CODE, photo: null }]);
    expect(await openReceipt(deriveReceiptScanSecretKey('zoo '.repeat(11) + 'wrong', 'company-a', 'link-1'), mocks.addItem.mock.calls[0]![2])).toBeNull();
    await scan(page, 'https://example.com');
    expect(page.text()).toContain('receipt_scan_not_receipt');
  });

  it('asks for a photo of a receipt that eKasa does not confirm and sends it with the same code', async () => {
    const page = open();
    await scan(page, OFFLINE);
    const field = page.get('li input[type=file]');
    Object.defineProperty(field.element, 'files', { value: [new File([new Uint8Array([1, 2, 3])], 'photo.jpg')] });
    await field.trigger('change');
    await vi.waitFor(() => expect(mocks.addItem).toHaveBeenCalledTimes(2));
    expect((await received())[1]).toEqual({ company: 'company-a', code: OFFLINE, photo: new Uint8Array([1, 2, 3]) });
    expect(page.find('li input[type=file]').exists()).toBe(false);
  });

  it('sends the first photo of a receipt that was scanned by camera before', async () => {
    const page = open();
    await scan(page, OFFLINE);
    const upload = async () => {
      vi.mocked(readPhotoCodes).mockResolvedValueOnce([OFFLINE]);
      const field = page.get('section input[type=file]');
      Object.defineProperty(field.element, 'files', { configurable: true, value: [new File([new Uint8Array([1, 2, 3])], 'photo.jpg')] });
      await field.trigger('change');
      await flushPromises();
    };
    await upload();
    await vi.waitFor(() => expect(mocks.addItem).toHaveBeenCalledTimes(2));
    expect((await received())[1]).toEqual({ company: 'company-a', code: OFFLINE, photo: new Uint8Array([1, 2, 3]) });
    expect(mocks.addItem.mock.calls[0]![1]).not.toBe(mocks.addItem.mock.calls[1]![1]);
    await upload();
    expect(page.text()).toContain('receipt_scan_repeated');
    expect(mocks.addItem).toHaveBeenCalledTimes(2);
  });

  it('opens the camera for a new photo and the gallery for photos taken before', () => {
    const fields = open().findAll('section input[type=file]').map((field) => field.attributes());
    expect(fields).toHaveLength(2);
    expect(fields[0]).toMatchObject({ capture: 'environment' });
    expect(fields[1]).toHaveProperty('multiple');
    expect(fields[1]).not.toHaveProperty('capture');
  });

  it('keeps trying without a connection under the same id', async () => {
    mocks.addItem.mockRejectedValueOnce(Object.assign(new Error('Network Error'), { isAxiosError: true }));
    const page = open();
    await scan(page, CODE);
    await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_offline'));
    await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_sent'), 8_000);
    expect(mocks.addItem.mock.calls[0]![1]).toBe(mocks.addItem.mock.calls[1]![1]);
    expect(page.text()).not.toContain('receipt_phone_offline');
  });

  it('no longer reports a lost connection once the server refused a receipt', async () => {
    mocks.addItem.mockRejectedValueOnce(Object.assign(new Error('Network Error'), { isAxiosError: true })).mockRejectedValueOnce(refused(400));
    const page = open();
    await scan(page, CODE);
    await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_offline'));
    await vi.waitFor(() => expect(page.text()).not.toContain('receipt_phone_offline'), 8_000);
    expect(mocks.addItem).toHaveBeenCalledTimes(2);
  });

  it('says when the code expired or the computer has to act first', async () => {
    mocks.addItem.mockRejectedValueOnce(refused(409));
    const page = open();
    await scan(page, CODE);
    await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_full'));
    mocks.addItem.mockRejectedValueOnce(refused(410));
    await page.findAll('button').find((button) => button.text() === 'common.retry')!.trigger('click');
    await vi.waitFor(() => expect(page.text()).toContain('receipt_phone_expired'));
    expect(page.findComponent({ name: 'QrCameraScanner' }).exists()).toBe(false);
    expect(open('#nothing').text()).toContain('receipt_phone_no_code');
  });
});
