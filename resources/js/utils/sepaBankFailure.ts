/**
 * A webhook registration the bank of a store did not carry out. The server
 * answers it with a `code` and, when the bank said so, the bank's status and
 * short error code - never the bank's text. The page words the message here.
 */
export interface SepaBankFailure {
    key: string;
    params: { bank: string; reason: string };
}

const BANK_NAMES: Record<string, string> = {
    wise: 'Wise',
    revolut: 'Revolut',
};

// Words only, as the server passes it on: no digit, so no token or id.
const ERROR_CODE_SHAPE = /^[A-Za-z][A-Za-z_.-]{0,39}$/;

export function describeSepaBankFailure(err: unknown): SepaBankFailure | null {
    const data = (err as { response?: { data?: Record<string, unknown> } } | null)?.response?.data;
    if (!data || typeof data !== 'object') {
        return null;
    }

    const bankId = typeof data.bank === 'string' ? data.bank : '';
    const bank = BANK_NAMES[bankId];
    if (!bank) {
        return null;
    }

    let key: string;
    switch (data.code) {
        case 'sepa-bank-unauthorized':
            key = `sepa.webhook_bank_unauthorized_${bankId}`;
            break;
        case 'sepa-bank-refused':
            key = 'sepa.webhook_bank_refused';
            break;
        case 'sepa-bank-unavailable':
            key = 'sepa.webhook_bank_unavailable';
            break;
        default:
            return null;
    }

    // " (403 unauthorized)", " (403)" or nothing: what the bank answered.
    const parts: string[] = [];
    if (typeof data.bank_status === 'number' && Number.isInteger(data.bank_status)) {
        parts.push(String(data.bank_status));
    }
    if (typeof data.bank_error_code === 'string' && ERROR_CODE_SHAPE.test(data.bank_error_code)) {
        parts.push(data.bank_error_code);
    }

    return { key, params: { bank, reason: parts.length > 0 ? ` (${parts.join(' ')})` : '' } };
}
