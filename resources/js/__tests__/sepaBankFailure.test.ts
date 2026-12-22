import { describe, expect, it } from "vitest";
import { describeSepaBankFailure } from "../utils/sepaBankFailure";

const refusal = (data: Record<string, unknown>) => ({ response: { status: 422, data } });

describe("describeSepaBankFailure", () => {
    it("words a refused token per bank, with the bank's answer", () => {
        expect(
            describeSepaBankFailure(
                refusal({ code: "sepa-bank-unauthorized", bank: "wise", bank_status: 403, bank_error_code: "unauthorized" }),
            ),
        ).toEqual({
            key: "sepa.webhook_bank_unauthorized_wise",
            params: { bank: "Wise", reason: " (403 unauthorized)" },
        });
        expect(
            describeSepaBankFailure(refusal({ code: "sepa-bank-unauthorized", bank: "revolut", bank_status: 401 })),
        ).toEqual({
            key: "sepa.webhook_bank_unauthorized_revolut",
            params: { bank: "Revolut", reason: " (401)" },
        });
    });

    it("tells a refused request from a bank that gave no answer", () => {
        expect(describeSepaBankFailure(refusal({ code: "sepa-bank-refused", bank: "wise", bank_status: 422 }))).toEqual({
            key: "sepa.webhook_bank_refused",
            params: { bank: "Wise", reason: " (422)" },
        });
        expect(describeSepaBankFailure(refusal({ code: "sepa-bank-unavailable", bank: "revolut" }))).toEqual({
            key: "sepa.webhook_bank_unavailable",
            params: { bank: "Revolut", reason: "" },
        });
    });

    it("puts nothing into the message that is not a status or a short code", () => {
        expect(
            describeSepaBankFailure(
                refusal({
                    code: "sepa-bank-refused",
                    bank: "wise",
                    bank_status: "403",
                    bank_error_code: "Invalid access token: secret",
                }),
            ),
        ).toEqual({ key: "sepa.webhook_bank_refused", params: { bank: "Wise", reason: "" } });
        // Shaped like a token, not like a word.
        expect(
            describeSepaBankFailure(
                refusal({
                    code: "sepa-bank-refused",
                    bank: "wise",
                    bank_status: 403,
                    bank_error_code: "3f2b8c1e-9a4d-4c7b-8e21-0d5f6a7b8c9d",
                }),
            ),
        ).toEqual({ key: "sepa.webhook_bank_refused", params: { bank: "Wise", reason: " (403)" } });
    });

    it("leaves every other error to the ordinary message", () => {
        expect(describeSepaBankFailure(refusal({ message: "The API token format is invalid." }))).toBeNull();
        expect(describeSepaBankFailure(refusal({ code: "sepa-bank-unauthorized", bank: "another-bank" }))).toBeNull();
        expect(describeSepaBankFailure(refusal({ code: "something-else", bank: "wise" }))).toBeNull();
        expect(describeSepaBankFailure(new Error("Network Error"))).toBeNull();
        expect(describeSepaBankFailure(null)).toBeNull();
    });
});
