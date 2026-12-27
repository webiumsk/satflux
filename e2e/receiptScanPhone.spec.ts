import { devices, expect, test, type Page } from '@playwright/test';
import zxing from 'html5-qrcode/third_party/zxing-js.umd.js';
import QRCode from 'qrcode';
import { dismissCookieConsent, hasBtcpayStub, hasLocalFirstBuild, hasSeededUser, loginWithEmail, receiptsUser } from './support';

/**
 * Receipts scanned by a phone reach the expenses on the computer: two separate browsers, the real server between
 * them, and a made-up answer of the public eKasa service. The phone is not signed in.
 */
const FAKE_PHRASE = Array(23).fill('abandon').concat('art').join(' ');
const KNOWN = `O-${'A1'.repeat(16)}`;
/** The seller's code, all that a register without a connection prints. */
const UNKNOWN = Array(5).fill('B2B2B2B2').join('-');
const UNKNOWN_CODE = `${UNKNOWN}:88812345678900001:261220111500:42:7.50`;

/** eKasa knows one receipt only. */
async function answerForEkasa(page: Page) {
    await page.context().route('https://ekasa.financnasprava.sk/**', route => route.fulfill({
        headers: { 'Access-Control-Allow-Origin': '*', 'Access-Control-Allow-Headers': '*' },
        json: { returnValue: 0, receipt: route.request().postDataJSON()?.receiptId === KNOWN ? {
            receiptId: KNOWN, okp: Array(5).fill('A1A1A1A1').join('-'), type: 'PD', issueDate: '20.12.2026 10:15:00', totalPrice: 12.3,
            organization: { name: 'E2E Bakery', ico: '12345678' }, items: [],
        } : null },
    }));
}

async function readQrCode(page: Page, name: RegExp): Promise<string> {
    const image = page.getByRole('img', { name });
    await expect(image).toBeVisible();
    // This decoder misses some flawless codes at one size, so several are tried.
    for (const side of [212, 265, 318, 371, 480]) {
        const gray = await image.evaluate(async (element: HTMLImageElement, side: number) => {
            await element.decode();
            const context = Object.assign(document.createElement('canvas'), { width: side, height: side }).getContext('2d')!;
            context.drawImage(element, 0, 0, side, side);
            return Array.from(context.getImageData(0, 0, side, side).data).filter((_, index) => index % 4 === 0);
        }, side);
        const source = new zxing.RGBLuminanceSource(new Uint8ClampedArray(gray), side, side);
        try {
            return new zxing.QRCodeReader().decode(new zxing.BinaryBitmap(new zxing.HybridBinarizer(source))).getText();
        } catch { /* the next size */ }
    }
    throw new Error('The QR code could not be read.');
}

const photo = async (code: string) => ({ name: 'receipt.png', mimeType: 'image/png', buffer: await QRCode.toBuffer(code, { width: 600 }) });

test('a phone sends receipts to the expenses on the computer', async ({ browser }) => {
    test.skip(!hasSeededUser || !hasBtcpayStub || !hasLocalFirstBuild, 'requires E2E_SEEDED_USER=1, E2E_BTCPAY=1 (its seeded user) and a local-first build');
    test.setTimeout(180_000);

    const storageState = { cookies: [], origins: [] };
    const computer = await browser.newPage({ storageState });
    const phone = await (await browser.newContext({ ...devices['Pixel 7'], storageState })).newPage();
    try {
        for (const page of [computer, phone]) {
            await dismissCookieConsent(page);
            await answerForEkasa(page);
        }
        await loginWithEmail(computer, receiptsUser.email, receiptsUser.password);
        await computer.goto('/invoicing');
        const phrase = computer.getByPlaceholder(/word1 word2/i);
        await expect(phrase).toBeVisible({ timeout: 15_000 });
        await phrase.fill(FAKE_PHRASE);
        await computer.getByRole('button', { name: /link invoicing/i }).click();
        await expect(phrase).toBeHidden({ timeout: 30_000 });

        await computer.goto('/invoicing/companies/new');
        const legalName = computer.getByRole('textbox').first();
        await expect(legalName).toBeVisible({ timeout: 30_000 });
        await legalName.fill('E2E Receipts Company');
        await computer.locator('button[type="submit"]').click();
        await computer.waitForURL(url => !url.pathname.includes('/companies/new'), { timeout: 30_000 });
        await computer.getByRole('button', { name: /E2E Receipts Company/ }).first().click();
        await computer.waitForURL(/\/companies\/[\w-]+/, { timeout: 30_000 });
        const company = /companies\/([\w-]+)/.exec(computer.url())![1]!;

        await computer.goto(`/invoicing/companies/${company}/expenses/scan`);
        await computer.getByRole('button', { name: 'Scan by phone' }).click();
        const link = await readQrCode(computer, /QR code for the phone/);
        expect(new URL(link).pathname).toBe('/receipt-scan');

        const uploads: string[] = [];
        phone.on('request', request => { if (request.method() === 'POST' && request.url().includes('/receipt-scan/items')) uploads.push(request.postData() ?? ''); });
        // A phone that was never on Satflux gets the language named in the link.
        expect(new URL(link).searchParams.get('lang')).toBe('en');
        const newPhone = await browser.newPage({ storageState });
        await newPhone.goto(link.replace('lang=en', 'lang=sk'));
        await expect(newPhone.getByRole('heading', { name: 'Skenovanie bločkov' })).toBeVisible();
        await newPhone.context().close();

        await phone.goto(link);
        for (const code of [KNOWN, UNKNOWN_CODE]) await phone.getByLabel('Take a photo of a receipt').setInputFiles(await photo(code));
        await expect(phone.getByText('E2E Bakery')).toBeVisible();
        await expect(phone.getByText('Sent to the computer')).toHaveCount(2);
        expect(uploads).toHaveLength(2);
        for (const body of uploads) expect(body).not.toMatch(new RegExp(`${KNOWN}|${UNKNOWN}|${company}`));

        const receipts = computer.getByRole('article');
        await expect(receipts).toHaveCount(2, { timeout: 15_000 });
        const unknown = receipts.filter({ hasText: UNKNOWN });
        await expect(unknown.getByText(/will be saved with the expense/)).toBeVisible();
        const preview = unknown.getByRole('img', { name: 'Photo of the receipt' });
        await expect.poll(() => preview.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);
        const copyDeleted = () => computer.waitForResponse(response => response.request().method() === 'DELETE' && response.url().includes('/receipt-scan/items/') && response.ok());
        const removed = copyDeleted();
        await unknown.getByRole('button', { name: 'Remove' }).click();
        await removed;
        await expect(receipts).toHaveCount(1);
        const added = copyDeleted();
        await computer.getByRole('button', { name: 'Add to expenses (1)' }).click();
        await expect(receipts.getByText('Added to expenses', { exact: true })).toBeVisible({ timeout: 15_000 });
        await added;
        // The new tab shows the expense without asking for the recovery phrase again.
        const opened = computer.waitForEvent('popup');
        await receipts.getByRole('link', { name: 'Open expense' }).click();
        const expense = await opened;
        await expect(expense.getByText('E2E Bakery').first()).toBeVisible({ timeout: 30_000 });
        expect(new URL(expense.url()).pathname).toMatch(/\/expenses\/[\w-]+$/);
        await expense.close();

        // Nothing is left on the server, so nothing comes back. Only a newly opened page asks from the beginning.
        const waiting = computer.waitForResponse(response => response.url().includes('/receipt-scan/items?after=0'));
        await computer.reload();
        expect((await (await waiting).json()).data).toEqual([]);

        await computer.getByRole('button', { name: 'Scan by phone' }).click();
        await expect(computer.getByRole('img', { name: /QR code for the phone/ })).toBeVisible();
        await phone.reload();
        await expect(phone.getByText(/no longer works/)).toBeVisible();

        await computer.goto(`/invoicing/companies/${company}/expenses`);
        await expect(computer.getByText('E2E Bakery').first()).toBeVisible({ timeout: 30_000 });
    } finally {
        await computer.context().close();
        await phone.context().close();
    }
});
