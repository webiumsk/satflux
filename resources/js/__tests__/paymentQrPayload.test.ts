import { describe, expect, it } from 'vitest';
import { encodePayBySquare } from '@/utils/payBySquarePayload';
import { parsePaymentQr } from '@/utils/paymentQrPayload';

// Synthetic PAY by square codes written by a standard LZMA encoder (with matches, without an end marker).
const SINGLE = '000BG0005GPP4OBG9C6NMGRE2B12VPE7B8H7NNPQR6JAIBE82G3TVS0QE316KSPLHF15RN4CA1C11984GOHL1EVNP38UKINV3Q0NGK64I7F10O5P2TJMS8P9T77CE146DVN1DKV5HB7M4QEQ9V38APU2R70EBUR4SB1LKJB0OFDMD51QSJML2N7JD8O5A6CLETUM5SH0D4RB6BTOUEJBDFUS63VSRBOG00';
const TWO_ACCOUNTS = '000D40005QNTFGK09C98Q7OFV2FG9DT2R5FLN4L73H4KQ1HMQ8LMD7BJDCV04FR5R2MEFD1F5SGTSFH0R7TPNI1IBC43OMNR4IAVODQK34L294COQB560P533F1JMALREKBBVSDC41AQO1ARKFQGU5BM3Q452B52TKG1BTKUJBGCU9UG8QGOU241HRJRM1J0LCTN3794KC2QC8D4BI0JRHSTJ28QHNBEQMKGOVB48STOCIH75V8UU57UV72VQ00';
const STANDING_ORDER = '000BG00056IK4OKG9LA5IP5PHRIEI40C2EO803CJGQI13UR11VCD5KBRNHV97JCQOG0EQFNMREPIIA1FKO7UET6SPGKQEDEJOVSCU58I95JH8HHI410UC4EQ44AOAH05NHSVJEQTMJDQR77GLAK4DP5V4A2CT3740HL9C2VFM3UI320SEBN4MIT4GEGOA8ORIFER3BEJ61NAH0VNCO158AU772KVV3RGK000';

const IBAN = 'SK6807200002891987426353';
const epc = (lines: string[]) => lines.join('\n');
const EPC = ['BCD', '002', '1', 'SCT', '', 'Synthetic supplier', IBAN, 'EUR120.50', '', '', '/VS2026000007', ''];

describe('payment QR payloads', () => {
    it('reads a PAY by square code with one payment order to one account', () => {
        expect(parsePaymentQr(SINGLE)).toEqual({
            format: 'bysquare', iban: IBAN, amount: 120.5, currency: 'EUR', variableSymbol: '2026000007',
            constantSymbol: '0308', specificSymbol: null, dueDate: '2026-12-31', beneficiaryName: 'Synthetic supplier s.r.o.',
        });
    });

    it('reads the code this app writes, which ends with an end marker', () => {
        const text = encodePayBySquare({ iban: IBAN, amount: '19.50', currency: 'EUR', variableSymbol: '0000123456', beneficiaryName: 'Synthetic supplier' });
        expect(parsePaymentQr(text)).toEqual({
            format: 'bysquare', iban: IBAN, amount: 19.5, currency: 'EUR', variableSymbol: '0000123456',
            constantSymbol: null, specificSymbol: null, dueDate: null, beneficiaryName: 'Synthetic supplier',
        });
    });

    it('names no account when a PAY by square code offers several', () => {
        expect(parsePaymentQr(TWO_ACCOUNTS)).toMatchObject({ format: 'bysquare', iban: null, amount: 120.5, variableSymbol: '2026000007' });
    });

    it.each([
        ['a standing order', STANDING_ORDER],
        ['another by square document type', `2${SINGLE.slice(1)}`],
        ['a damaged code', `${SINGLE.slice(0, 60)}0${SINGLE.slice(61)}`],
        ['a truncated code', SINGLE.slice(0, 120)],
        ['a short code', '0000'],
        ['an overlong code', '0'.repeat(4097)],
        ['a web address', 'https://example.test/pay?id=2026000007'],
    ])('does not read %s', (_name, text) => {
        expect(parsePaymentQr(text)).toBeNull();
    });

    it('reads an EPC credit transfer', () => {
        expect(parsePaymentQr(epc(EPC))).toEqual({
            format: 'epc', iban: IBAN, amount: 120.5, currency: 'EUR', variableSymbol: '2026000007',
            constantSymbol: null, specificSymbol: null, dueDate: null, beneficiaryName: 'Synthetic supplier',
        });
    });

    it.each([
        ['a plain numeric structured reference', { 9: '2026000007', 10: '' }, '2026000007'],
        ['a creditor reference that is not a variable symbol', { 9: 'RF18539007547034', 10: '' }, null],
        ['free text', { 10: 'Invoice 2026000007' }, null],
        ['a number longer than ten digits', { 10: '12345678901' }, null],
        ['a tagged symbol followed by other text', { 10: '/VS2026000007 Invoice' }, null],
    ])('takes the EPC variable symbol from %s only when it is one', (_name, patch, expected) => {
        const lines = [...EPC];
        for (const [index, value] of Object.entries(patch)) lines[Number(index)] = value as string;
        expect(parsePaymentQr(epc(lines))?.variableSymbol).toBe(expected);
    });

    it('reads the tagged symbols of an EPC code', () => {
        const lines = [...EPC];
        lines[10] = '/VS2026000007/SS42/KS0308';
        expect(parsePaymentQr(epc(lines))).toMatchObject({ variableSymbol: '2026000007', specificSymbol: '42', constantSymbol: '0308' });
        lines[10] = '/VS/SS42/KS';
        expect(parsePaymentQr(epc(lines))).toMatchObject({ variableSymbol: null, specificSymbol: '42', constantSymbol: null });
    });

    it('keeps an EPC code without an amount and refuses another currency or service', () => {
        const open = [...EPC];
        open[7] = '';
        expect(parsePaymentQr(epc(open))).toMatchObject({ iban: IBAN, amount: null, currency: null });
        const dollars = [...EPC];
        dollars[7] = 'USD120.50';
        expect(parsePaymentQr(epc(dollars))).toBeNull();
        const other = [...EPC];
        other[3] = 'INST';
        expect(parsePaymentQr(epc(other))).toBeNull();
    });

    it('reads a QR Platba code', () => {
        const text = 'SPD*1.0*ACC:CZ6508000000192000145399+GIBACZPX*AM:480.50*CC:CZK*DT:20261231*RN:Synthetic%20dodavatel*X-VS:2026000007*X-KS:0308*X-SS:42';
        expect(parsePaymentQr(text)).toEqual({
            format: 'spayd', iban: 'CZ6508000000192000145399', amount: 480.5, currency: 'CZK', variableSymbol: '2026000007',
            constantSymbol: '0308', specificSymbol: '42', dueDate: '2026-12-31', beneficiaryName: 'Synthetic dodavatel',
        });
    });

    it('uses the Czech koruna when a QR Platba code names no currency, and refuses ambiguous codes', () => {
        expect(parsePaymentQr('SPD*1.0*ACC:CZ6508000000192000145399*AM:10')).toMatchObject({ amount: 10, currency: 'CZK', variableSymbol: null });
        expect(parsePaymentQr('SPD*1.0*ACC:CZ6508000000192000145399*X-VS:1')).toMatchObject({ amount: null, currency: null, variableSymbol: '1' });
        expect(parsePaymentQr('SPD*1.0*ACC:CZ6508000000192000145399*ACC:SK6807200002891987426353*AM:10')).toBeNull();
        expect(parsePaymentQr('SPD*2.0*ACC:CZ6508000000192000145399*AM:10')).toBeNull();
        expect(parsePaymentQr('SPD*1.0*ACC:CZ6508000000192000145399*RN:%E0%A4%A*AM:10')).toBeNull();
    });

    it.each([
        ['an invalid IBAN', 'SPD*1.0*ACC:CZ6508000000192000145398*AM:10', { iban: null, amount: 10 }],
        ['a zero amount', 'SPD*1.0*ACC:CZ6508000000192000145399*AM:0.00', { amount: null, currency: null }],
        ['an impossible date', 'SPD*1.0*ACC:CZ6508000000192000145399*AM:10*DT:20260231', { dueDate: null }],
    ])('leaves out %s', (_name, text, expected) => {
        expect(parsePaymentQr(text)).toMatchObject(expected);
    });
});
