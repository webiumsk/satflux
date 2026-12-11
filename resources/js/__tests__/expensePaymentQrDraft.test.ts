import { describe, expect, it } from 'vitest';
import type { ExpenseImportDraft } from '@/composables/useExpenseIsdocAttachment';
import { withPaymentQr } from '@/utils/expensePaymentQrDraft';
import type { PaymentQr } from '@/utils/paymentQrPayload';

const IBAN = 'SK6807200002891987426353';
const OTHER_IBAN = 'SK3112000000198742637541';
const qr = (patch: Partial<PaymentQr> = {}): PaymentQr => ({
    format: 'bysquare', iban: IBAN, amount: 120.5, currency: 'EUR', variableSymbol: '2026000007',
    constantSymbol: '0308', specificSymbol: '42', dueDate: '2026-12-31', beneficiaryName: 'Synthetic supplier', ...patch,
});
const text = (patch: Partial<ExpenseImportDraft> = {}): ExpenseImportDraft => ({
    source: 'pdf_text', payment_review_required: true, document_type: 'invoice', external_number: 'INV-2026-7', issue_date: '2026-12-01', ...patch,
});

describe('payment QR code added to a text PDF draft', () => {
    it('fills what the text left empty', () => {
        expect(withPaymentQr(text(), qr())).toEqual({
            ...text(), payment_qr: 'bysquare', supplier_iban: IBAN, variable_symbol: '2026000007', constant_symbol: '0308',
            specific_symbol: '42', total: 120.5, currency: 'EUR',
        });
    });

    it('does not take the date of the code as the due date', () => {
        expect(withPaymentQr(text(), qr()).due_date).toBeUndefined();
        expect(withPaymentQr(text({ due_date: '2026-12-15' }), qr()).due_date).toBe('2026-12-15');
    });

    it('keeps what the text states and the code confirms', () => {
        const draft = text({ supplier_iban: 'sk68 0720 0002 8919 8742 6353', variable_symbol: '2026000007', constant_symbol: '0008',
            specific_symbol: '7', due_date: '2026-12-15', total: 200, currency: 'EUR' });
        expect(withPaymentQr(draft, qr())).toEqual({ ...draft, payment_qr: 'bysquare' });
    });

    it.each([
        ['account', { supplier_iban: OTHER_IBAN }, { supplier_iban: null, payment_qr_conflicts: ['supplier_iban'] }],
        ['variable symbol', { variable_symbol: '2026000008' }, { variable_symbol: null, payment_qr_conflicts: ['variable_symbol'] }],
    ])('proposes neither %s when the text and the code differ, and names the disputed field', (_name, printed, expected) => {
        expect(withPaymentQr(text(printed), qr())).toMatchObject({ ...expected, payment_qr: 'bysquare' });
    });

    it('names both fields when the text and the code differ in both', () => {
        expect(withPaymentQr(text({ supplier_iban: OTHER_IBAN, variable_symbol: '2026000008' }), qr()).payment_qr_conflicts)
            .toEqual(['supplier_iban', 'variable_symbol']);
    });

    it('names the currency of a total the code confirms and leaves a different total alone', () => {
        expect(withPaymentQr(text({ total: 120.5 }), qr())).toMatchObject({ total: 120.5, currency: 'EUR' });
        const other = withPaymentQr(text({ total: 200 }), qr());
        expect(other.total).toBe(200);
        expect(other.currency).toBeUndefined();
        expect(other.payment_qr_conflicts).toBeUndefined();
    });

    it('keeps a currency that the text names without a total', () => {
        const merged = withPaymentQr(text({ currency: 'USD' }), qr());
        expect(merged.currency).toBe('USD');
        expect(merged.total).toBeUndefined();
        expect(merged.supplier_iban).toBe(IBAN);
        expect(withPaymentQr(text({ currency: 'eur' }), qr())).toMatchObject({ total: 120.5, currency: 'EUR' });
    });

    it('takes neither amount nor currency when the text shows a currency that could not be told', () => {
        const merged = withPaymentQr(text({ currency_unresolved: true }), qr());
        expect(merged.total).toBeUndefined();
        expect(merged.currency).toBeUndefined();
        expect(merged).toMatchObject({ supplier_iban: IBAN, variable_symbol: '2026000007', payment_qr: 'bysquare' });
        expect(withPaymentQr(text({ total: 120.5, currency_unresolved: true }), qr()).currency).toBeUndefined();
    });

    it('leaves a total that the text states but could not settle to the reviewer', () => {
        const merged = withPaymentQr(text({ total_unresolved: true }), qr());
        expect(merged.total).toBeUndefined();
        expect(merged.currency).toBeUndefined();
        expect(merged).toMatchObject({ supplier_iban: IBAN, variable_symbol: '2026000007', payment_qr: 'bysquare' });
        expect(withPaymentQr(text({ total_unresolved: true, currency: 'EUR' }), qr())).toMatchObject({ currency: 'EUR' });
    });

    it('takes the amount as the total only of a document that the text identifies as an invoice', () => {
        for (const document_type of [undefined, null]) {
            const merged = withPaymentQr(text({ document_type }), qr());
            expect(merged.total).toBeUndefined();
            expect(merged.currency).toBeUndefined();
            expect(merged).toMatchObject({ supplier_iban: IBAN, variable_symbol: '2026000007', payment_qr: 'bysquare' });
        }
    });

    it('takes no amount from a code that states none', () => {
        const merged = withPaymentQr(text(), qr({ amount: null, currency: null }));
        expect(merged.total).toBeUndefined();
        expect(merged.currency).toBeUndefined();
        expect(merged.supplier_iban).toBe(IBAN);
    });

    it('keeps the account of the text when the code names none', () => {
        expect(withPaymentQr(text({ supplier_iban: OTHER_IBAN }), qr({ iban: null }))).toMatchObject({ supplier_iban: OTHER_IBAN });
    });

    it.each([
        ['no code was found', text(), null],
        ['the document is a credit note', text({ total: -120.5, currency: 'EUR' }), qr()],
        ['the text identifies a credit note without a total', text({ document_type: 'credit_note' }), qr()],
        ['the draft is not a text PDF draft', text({ source: 'facturx' }), qr()],
    ])('changes nothing when %s', (_name, draft, code) => {
        expect(withPaymentQr(draft, code)).toBe(draft);
    });

    it('never lifts the payment review', () => {
        expect(withPaymentQr(text(), qr()).payment_review_required).toBe(true);
    });
});
