import { describe, expect, it } from "vitest";
import { isStaffAccountChange } from "@/utils/staffAccountChange";

describe("isStaffAccountChange", () => {
    it.each([
        ["free", "support"],
        ["pro", "admin"],
        ["support", "admin"],
    ])("requires re-authentication when granting %s -> %s", (from, to) => {
        expect(
            isStaffAccountChange(
                { email: "a@example.com", role: from },
                { email: "a@example.com", role: to },
            ),
        ).toBe(true);
    });

    it("requires re-authentication when a staff role is removed", () => {
        expect(
            isStaffAccountChange(
                { email: "a@example.com", role: "admin" },
                { email: "a@example.com", role: "free" },
            ),
        ).toBe(true);
    });

    it("requires re-authentication when a staff account's email changes", () => {
        expect(
            isStaffAccountChange(
                { email: "a@example.com", role: "support" },
                { email: "b@example.com", role: "support" },
            ),
        ).toBe(true);
    });

    it("does not ask for unchanged staff accounts or plan changes", () => {
        expect(
            isStaffAccountChange(
                { email: "a@example.com", role: "admin" },
                { email: "a@example.com", role: "admin" },
            ),
        ).toBe(false);
        expect(
            isStaffAccountChange(
                { email: "a@example.com", role: "free" },
                { email: "b@example.com", role: "pro" },
            ),
        ).toBe(false);
        expect(
            isStaffAccountChange(
                { email: "a@example.com", role: "" },
                { email: "a@example.com", role: "free" },
            ),
        ).toBe(false);
    });
});
