import type { Evolu } from "@evolu/common/local-first";
import { sqliteTrue } from "@evolu/common";
import { allExpenseAttachmentsQuery } from "./client";
import type { EvoluExpenseAttachmentRow } from "./expenseAttachmentCrud";
import { retainExpenseOriginalArchive, readVerifiedExpenseAttachment } from "./expenseOriginalArchive";
import { encodeExpenseOriginalReference, EXPENSE_ORIGINAL_MAX_BYTES } from "./expenseOriginalReference";
import { assertExpenseCompanyOwner, currentExpenseTarget, withExpenseReconciliation } from "./expenseReconciliation";
import { toAppRows } from "./queryLoad";
import type { EvoluExpenseRow } from "./expenseMap";
import type { ExpenseAttachmentId, ExpenseId, InvoicingLocalSchema } from "./schema";

/** Preserve the caller's stable pending-file identity through known failures and retries. */
export async function saveManualExpenseAttachmentArchive(evolu: Evolu<InvoicingLocalSchema>, input: {
    companyId: string; expenseId: ExpenseId; attachmentId: ExpenseAttachmentId; file: File;
    /** Also gets the expense as it is stored now, for callers that chose it earlier. */
    assertCurrent: (expense?: EvoluExpenseRow) => void;
}): Promise<void> {
    if (input.file.size > EXPENSE_ORIGINAL_MAX_BYTES) throw new Error("file_too_large");
    const bytes = new Uint8Array(await input.file.arrayBuffer());
    input.assertCurrent();
    if (bytes.length !== input.file.size) throw new Error("original_unverified");
    await withExpenseReconciliation(evolu, async scope => {
        const target = currentExpenseTarget(scope, input.expenseId);
        const ownerId = target && Reflect.get(target, "ownerId");
        if (!target || target.companyId !== input.companyId || target.isDeleted === sqliteTrue || typeof ownerId !== "string") {
            throw new Error("expense_unavailable");
        }
        const assertCurrent = () => {
            assertExpenseCompanyOwner(scope, input.companyId, ownerId);
            const current = currentExpenseTarget(scope, input.expenseId);
            if (!current || current.companyId !== input.companyId || current.isDeleted === sqliteTrue
                || Reflect.get(current, "ownerId") !== ownerId) throw new Error("expense_unavailable");
            input.assertCurrent(current);
        };
        const ref = await retainExpenseOriginalArchive(scope, {
            companyId: input.companyId, ownerId, expenseId: input.expenseId, attachmentId: input.attachmentId,
            filename: input.file.name, mimeType: input.file.type || "application/octet-stream", bytes, assertCurrent,
        });
        assertCurrent();
        // Prove both the durable attachment link and complete archive before the
        // page drops its pending File or announces a successful save.
        await readVerifiedExpenseAttachment(scope.evolu, input.companyId, {
            id: input.attachmentId, expenseId: input.expenseId, originalFilename: input.file.name,
            mimeType: input.file.type || "application/octet-stream", sizeBytes: String(bytes.length),
            contentBase64: encodeExpenseOriginalReference(ref),
        }, { expectedOwnerId: ownerId });
        assertCurrent();
    }, undefined, ["allExpenseAttachmentsQuery"]);
}

/** Whether the expense has at least one attachment whose complete content is stored here. */
export async function hasCompleteExpenseAttachment(evolu: Evolu<InvoicingLocalSchema>, companyId: string, expenseId: string): Promise<boolean> {
    return withExpenseReconciliation(evolu, async scope => {
        const rows = toAppRows<EvoluExpenseAttachmentRow>(await scope.evolu.loadQuery(allExpenseAttachmentsQuery));
        for (const row of rows.filter(row => row.expenseId === expenseId)) {
            try {
                await readVerifiedExpenseAttachment(scope.evolu, companyId, row);
                return true;
            } catch (error) {
                if (!(error instanceof Error && error.message === "original_unverified")) throw error;
            }
        }
        return false;
    }, undefined, ["allExpenseAttachmentsQuery"]);
}
