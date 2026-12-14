import { sqliteTrue } from "@evolu/common";
import { withExpenseMaintenance, commitExpenseMutation, assertExpenseCompanyOwner } from "./expenseReconciliation";
import type { Evolu } from "@evolu/common/local-first";
import {
    allBankImportBatchesQuery,
    allBankTransactionsQuery,
    allCompanyStockBalancesQuery,
    allCompanyStockItemsQuery,
    allCompanyStockMovementsQuery,
    allCompanyWarehousesQuery,
    allContactsQuery,
    allDocumentsQuery,
    allExpensesQuery,
    allNumberSeriesQuery,
    allRecurringProfilesQuery,
} from "./client";
import { allCompaniesQuery } from "./client";
import { isBitcoinSeries } from "./documentSeriesProfile";
import { findDuplicateCompanyGroups } from "./duplicateCompanies";
import {
    countCompanyInvoicesForList,
    countIssuedDocumentsForCompany,
} from "./companyInvoiceCount";
import type {
    BankImportBatchId,
    BankTransactionId,
    CompanyId,
    ContactId,
    DocumentId,
    ExpenseId,
    InvoicingLocalSchema,
    NumberSeriesId,
    RecurringProfileId,
    StockBalanceId,
    StockItemId,
    StockMovementId,
    WarehouseId,
} from "./schema";

export type CompanyMergeListRow = {
    id: string;
    legal_name: string;
    registration_number?: string | null;
    documents_count?: number;
};

/** update() resolves onComplete when the worker APPLIED the mutation - a
 * timeout means it was accepted but never materialized. */
async function deleteCompanyAwait(
    evolu: Evolu<InvoicingLocalSchema>,
    id: CompanyId,
): Promise<"applied" | "rejected" | "timeout"> {
    const result = await commitExpenseMutation(evolu, (onComplete) => evolu.update("company", { id, isDeleted: sqliteTrue }, { onComplete }));
    return result.ok ? "applied" : "rejected";
}

export type MergeDuplicateCompaniesResult = {
    mergedGroups: number;
    removedCompanies: number;
    /** Rows whose delete mutation was rejected - surfaced instead of silently ignored. */
    failedRemovals: number;
};

function pickCanonicalCompanyId<T extends { id: string }>(
    group: readonly T[],
    documents: ReadonlyArray<{ companyId: CompanyId; documentType: string; status: string }>,
): string {
    return [...group].sort((a, b) => {
        const invoiceDiff =
            countCompanyInvoicesForList(documents, b.id as CompanyId)
            - countCompanyInvoicesForList(documents, a.id as CompanyId);
        if (invoiceDiff !== 0) return invoiceDiff;
        const issuedDiff =
            countIssuedDocumentsForCompany(documents, b.id as CompanyId)
            - countIssuedDocumentsForCompany(documents, a.id as CompanyId);
        if (issuedDiff !== 0) return issuedDiff;
        return (
            documents.filter((doc) => doc.companyId === b.id).length
            - documents.filter((doc) => doc.companyId === a.id).length
        );
    })[0]?.id ?? group[0]?.id ?? "";
}

function reassignCompanyForeignKeys(
    evolu: Evolu<InvoicingLocalSchema>,
    fromId: CompanyId,
    toId: CompanyId,
): void {
    for (const row of evolu.getQueryRows(allDocumentsQuery)) {
        if (row.companyId !== fromId) continue;
        evolu.update("document", { id: row.id as DocumentId, companyId: toId });
    }

    for (const row of evolu.getQueryRows(allContactsQuery)) {
        if (row.companyId !== fromId) continue;
        evolu.update("contact", { id: row.id as ContactId, companyId: toId });
    }

    for (const row of evolu.getQueryRows(allExpensesQuery)) {
        if (row.companyId !== fromId) continue;
        evolu.update("expense", { id: row.id as ExpenseId, companyId: toId });
    }

    for (const row of evolu.getQueryRows(allRecurringProfilesQuery)) {
        if (row.companyId !== fromId) continue;
        evolu.update("recurringProfile", {
            id: row.id as RecurringProfileId,
            companyId: toId,
        });
    }

    for (const row of evolu.getQueryRows(allCompanyWarehousesQuery)) {
        if (row.companyId !== fromId) continue;
        evolu.update("companyWarehouse", { id: row.id as WarehouseId, companyId: toId });
    }

    for (const row of evolu.getQueryRows(allCompanyStockItemsQuery)) {
        if (row.companyId !== fromId) continue;
        evolu.update("companyStockItem", { id: row.id as StockItemId, companyId: toId });
    }

    for (const row of evolu.getQueryRows(allCompanyStockBalancesQuery)) {
        if (row.companyId !== fromId) continue;
        evolu.update("companyStockBalance", { id: row.id as StockBalanceId, companyId: toId });
    }

    for (const row of evolu.getQueryRows(allCompanyStockMovementsQuery)) {
        if (row.companyId !== fromId) continue;
        evolu.update("companyStockMovement", {
            id: row.id as StockMovementId,
            companyId: toId,
        });
    }

    for (const row of evolu.getQueryRows(allBankImportBatchesQuery)) {
        if (row.companyId !== fromId) continue;
        evolu.update("bankImportBatch", {
            id: row.id as BankImportBatchId,
            companyId: toId,
        });
    }

    for (const row of evolu.getQueryRows(allBankTransactionsQuery)) {
        if (row.companyId !== fromId) continue;
        evolu.update("bankTransaction", {
            id: row.id as BankTransactionId,
            companyId: toId,
        });
    }

    for (const row of evolu.getQueryRows(allNumberSeriesQuery)) {
        if (row.companyId !== fromId) continue;
        evolu.update("numberSeries", { id: row.id as NumberSeriesId, companyId: toId });
    }
}

export function dedupeNumberSeriesForCompany(
    evolu: Evolu<InvoicingLocalSchema>,
    companyId: CompanyId,
): void {
    const rows = evolu
        .getQueryRows(allNumberSeriesQuery)
        .filter((row) => row.companyId === companyId);
    const byType = new Map<string, typeof rows>();

    for (const row of rows) {
        // A Bitcoin series is a second series of its type on purpose: it is
        // deduplicated only against another Bitcoin series, never against
        // the ordinary one (the survivor would otherwise number both).
        const key = `${row.documentType ?? ""}:${isBitcoinSeries(row) ? "bitcoin" : ""}`;
        const bucket = byType.get(key) ?? [];
        bucket.push(row);
        byType.set(key, bucket);
    }

    const documents = evolu.getQueryRows(allDocumentsQuery);

    for (const group of byType.values()) {
        if (group.length <= 1) continue;
        const sorted = [...group].sort((a, b) => {
            const aNum = parseInt(a.lastNumber || "0", 10) || 0;
            const bNum = parseInt(b.lastNumber || "0", 10) || 0;
            return bNum - aNum;
        });
        const survivor = sorted[0];
        for (const row of sorted.slice(1)) {
            // Documents numbered in the removed series follow the survivor -
            // a document naming a series that is gone cannot be issued and
            // would lose its Bitcoin status.
            for (const doc of documents) {
                if (doc.numberSeriesId !== row.id) continue;
                evolu.update("document", {
                    id: doc.id as DocumentId,
                    numberSeriesId: survivor.id as NumberSeriesId,
                });
            }
            evolu.update("numberSeries", {
                id: row.id as NumberSeriesId,
                isDeleted: sqliteTrue,
            });
        }
    }
}

/** Merge duplicate company profiles (same legal name + registration number) into the row with the most documents. */
export async function mergeDuplicateCompaniesLocal(
    evolu: Evolu<InvoicingLocalSchema>,
    companies: readonly CompanyMergeListRow[],
): Promise<MergeDuplicateCompaniesResult> {
    return withExpenseMaintenance(evolu, async (scope) => {
    evolu = scope.evolu;
    const live = evolu.getQueryRows(allCompaniesQuery);
    companies = companies.filter((company) => live.some((row) => row.id === company.id)).map((company) => {
        const row = live.find((row) => row.id === company.id)!;
        return { ...company, legal_name: row.legalName, registration_number: row.registrationNumber };
    });
    await Promise.all([
        evolu.loadQuery(allDocumentsQuery),
        evolu.loadQuery(allContactsQuery),
        evolu.loadQuery(allNumberSeriesQuery),
        evolu.loadQuery(allExpensesQuery),
        evolu.loadQuery(allRecurringProfilesQuery),
        evolu.loadQuery(allCompanyWarehousesQuery),
        evolu.loadQuery(allCompanyStockItemsQuery),
        evolu.loadQuery(allCompanyStockBalancesQuery),
        evolu.loadQuery(allCompanyStockMovementsQuery),
        evolu.loadQuery(allBankImportBatchesQuery),
        evolu.loadQuery(allBankTransactionsQuery),
    ]);

    const documents = evolu.getQueryRows(allDocumentsQuery);
    const groups = findDuplicateCompanyGroups(companies);
    // Check every group before any reassignment: a late expense-only check
    // would leave earlier documents/contacts moved across owner partitions.
    for (const group of groups) {
        const owners = new Set(group.map((company) => {
            assertExpenseCompanyOwner(scope, company.id);
            const row = live.find((row) => row.id === company.id);
            return row && Reflect.get(row, "ownerId");
        }));
        if (owners.size !== 1 || owners.has(undefined)) throw new Error("expense_reconciliation_owner_unavailable");
    }
    let removedCompanies = 0;
    let failedRemovals = 0;

    for (const group of groups) {
        const keepId = pickCanonicalCompanyId(group, documents) as CompanyId;
        if (!keepId) continue;

        const removedIds: CompanyId[] = [];
        for (const row of group) {
            if (row.id === keepId) continue;
            reassignCompanyForeignKeys(evolu, row.id as CompanyId, keepId);
            const outcome = await deleteCompanyAwait(evolu, row.id as CompanyId);
            if (outcome === "applied") {
                removedCompanies += 1;
                removedIds.push(row.id as CompanyId);
            } else {
                failedRemovals += 1;
                if (outcome === "timeout") {
                    console.error(
                        "[invoicing] duplicate company delete accepted but never applied (worker timeout):",
                        row.id,
                    );
                }
            }
        }

        dedupeNumberSeriesForCompany(evolu, keepId);

        // Post-verify: the deleted ids must be gone from the live query.
        const companiesAfter = await evolu.loadQuery(allCompaniesQuery);
        for (const removedId of removedIds) {
            if (companiesAfter.some((row) => row.id === removedId)) {
                failedRemovals += 1;
                removedCompanies -= 1;
                console.error(
                    "[invoicing] duplicate company delete applied but row still present:",
                    removedId,
                    "evolu error:",
                    JSON.stringify(evolu.getError() ?? null)?.slice(0, 300),
                );
            }
        }
    }

    return {
        mergedGroups: groups.length,
        removedCompanies,
        failedRemovals,
    };
    });
}
