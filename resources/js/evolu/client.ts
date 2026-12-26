import { createEvolu, kysely, SimpleName, sqliteTrue } from "@evolu/common";
import { createUseEvolu } from "@evolu/vue";
import { registerEvoluRelayOwner } from "./relayPreferenceLifecycle";
import { withCompanyOwnerScoping } from "./ownerScope";
import { createEvoluWebDepsWithReloadGuard } from "./reloadGuard";
import { EVOLU_APP_NAME, InvoicingLocalSchema, type CompanyId, type ExpenseId, type ExpenseStatus, type MigrationSourceId } from "./schema";
import { EXPENSE_ORIGINAL_SOURCE_KINDS } from "./expenseOriginalReference";

const rawEvolu = createEvolu(createEvoluWebDepsWithReloadGuard())(InvoicingLocalSchema, {
    name: SimpleName.orThrow(EVOLU_APP_NAME),
    // SDK's implicit AppOwner cannot be released through public handles. All
    // relay connections belong to managed registrations below instead.
    transports: [],
});
void rawEvolu.appOwner.then(owner => registerEvoluRelayOwner(rawEvolu, owner)).catch(() => undefined);

/**
 * Every consumer (composables, CRUD modules, EvoluProvider) gets the
 * owner-scoping proxy: mutations on rows of a shared company are routed to
 * that company's SharedOwner automatically (docs/COMPANY_SHARING.md, C2).
 */
export const evolu = withCompanyOwnerScoping(rawEvolu);

export const useInvoicingEvolu = createUseEvolu(evolu);

const companyListColumns = ["id", "legalName", "tradeName", "registrationNumber", "logoDataUrl"] as const;

const companyDetailColumns = [
    "id",
    "legalName",
    "tradeName",
    "jurisdiction",
    "defaultCurrency",
    "registrationNumber",
    "taxId",
    "vatNumber",
    "commercialRegister",
    "registerCourt",
    "registerNumber",
    "managingDirectors",
    "supervisoryBoardChair",
    "street",
    "city",
    "postalCode",
    "country",
    "stateRegion",
    "iban",
    "bic",
    "bankName",
    "bankAccount",
    "bankCode",
    "vatPayer",
    "vatStatus",
    "vatRateDefault",
    "legalFooterNote",
    "issuerName",
    "issuerPhone",
    "issuerEmail",
    "website",
    "invoiceNumberPrefix",
    "linkedStoreId",
    "appSettingsJson",
    "emailSettingsJson",
    "logoDataUrl",
    "signatureDataUrl",
] as const;

const contactColumns = [
    "id",
    "companyId",
    "name",
    "registrationNumber",
    "peppolParticipantId",
    "email",
    "phone",
    "fax",
    "taxId",
    "vatId",
    "street",
    "city",
    "postalCode",
    "stateRegion",
    "country",
    "bankAccount",
    "bankCode",
    "iban",
    "swift",
    "deliveryStreet",
    "deliveryPostalCode",
    "deliveryCity",
    "deliveryCountry",
    "defaultPaymentTermsDays",
    "notes",
    "contactPersonsJson",
    "isActive",
    "prefersBitcoin",
] as const;

const documentColumns = [
    "id",
    "companyId",
    "contactId",
    "documentType",
    "status",
    "quoteStatus",
    "title",
    "number",
    "sourceDocumentId",
    "migrationSourceId",
    "migrationFingerprint",
    "migrationCompletedAt",
    "issueDate",
    "deliveryDate",
    "dueDate",
    "variableSymbol",
    "constantSymbol",
    "specificSymbol",
    "currency",
    "subtotal",
    "taxTotal",
    "discountPercent",
    "total",
    "noteAboveLines",
    "noteFooter",
    "internalNote",
    "pdfLocale",
    "pdfBankQr",
    "pdfShowSignature",
    "pdfShowPaymentInfo",
    "paymentBankEnabled",
    "paymentBtcEnabled",
    "storeId",
    "tagsJson",
    "paidAt",
    "paidPaymentMethod",
    "amountPaid",
    "emailSentAt",
    "numberSeriesId",
] as const;

const documentLineColumns = [
    "id",
    "documentId",
    "sortOrder",
    "name",
    "description",
    "quantity",
    "unit",
    "unitPrice",
    "lineDiscountPercent",
    "taxRate",
    "lineTotal",
    "companyStockItemId",
    "companyWarehouseId",
] as const;

const numberSeriesColumns = [
    "id",
    "companyId",
    "name",
    "documentType",
    "format",
    "resetPeriod",
    "isDefault",
    "periodKey",
    "lastNumber",
    "purpose",
] as const;

const documentEventColumns = [
    "id",
    "documentId",
    "action",
    "metadataJson",
    "createdAt",
] as const;

const documentSnapshotColumns = [
    "id",
    "documentId",
    "formatVersion",
    "payloadJson",
    "backfilled",
    "createdAt",
] as const;

export const allCompaniesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("company")
        .select(companyListColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("legalName", "is not", null)
        .$narrowType<{ legalName: kysely.NotNull }>()
        .orderBy("createdAt"),
);

export const allCompaniesDetailQuery = evolu.createQuery((db) =>
    db
        .selectFrom("company")
        .select(companyDetailColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("legalName", "is not", null)
        .$narrowType<{ legalName: kysely.NotNull }>()
        .orderBy("createdAt"),
);

export const allContactsQuery = evolu.createQuery((db) =>
    db
        .selectFrom("contact")
        .select(contactColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("name", "is not", null)
        .$narrowType<{ name: kysely.NotNull }>()
        .orderBy("createdAt"),
);

export const allDocumentsQuery = evolu.createQuery((db) =>
    db
        .selectFrom("document")
        .select(documentColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("title", "is not", null)
        .$narrowType<{ title: kysely.NotNull }>()
        .orderBy("createdAt"),
);

// Payment-link reconciliation reads live routing/payment state, including
// explicit tombstones. Invoice content and customer details are not needed.
export const paymentIntentDocumentsQuery = evolu.createQuery((db) =>
    db.selectFrom("document").select([
        "id", "companyId", "isDeleted", "documentType", "status",
        "paymentBtcEnabled", "storeId", "number", "total", "currency", "amountPaid",
    ]),
);

export const paymentIntentCompaniesQuery = evolu.createQuery((db) =>
    db.selectFrom("company").select(["id", "isDeleted"]),
);

export const allDocumentLinesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("documentLine")
        .select(documentLineColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("name", "is not", null)
        .$narrowType<{ name: kysely.NotNull }>()
        .orderBy("createdAt"),
);

export const allNumberSeriesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("numberSeries")
        .select(numberSeriesColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("name", "is not", null)
        .$narrowType<{ name: kysely.NotNull }>()
        .orderBy("createdAt"),
);

export const allDocumentEventsQuery = evolu.createQuery((db) =>
    db
        .selectFrom("documentEvent")
        .select(documentEventColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("action", "is not", null)
        .$narrowType<{ action: kysely.NotNull }>()
        .orderBy("createdAt"),
);

export const allDocumentSnapshotsQuery = evolu.createQuery((db) =>
    db
        .selectFrom("documentSnapshot")
        .select(documentSnapshotColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("payloadJson", "is not", null)
        .$narrowType<{ payloadJson: kysely.NotNull }>()
        .orderBy("createdAt"),
);

const expenseColumns = [
    "id",
    "companyContactId",
    "supplierName",
    "supplierIban",
    "paymentReviewRequired",
    "bankPaymentClaimJson",
    "companyId",
    "internalNumber",
    "externalNumber",
    "title",
    "variableSymbol",
    "constantSymbol",
    "specificSymbol",
    "issueDate",
    "deliveryDate",
    "dueDate",
    "paidAt",
    "cancelledAt",
    "total",
    "currency",
    "internalNote",
] as const;

/**
 * A cancellation is final. A device that had not seen it may later have written another status to the same expense,
 * so the date of the cancellation decides. `currentExpenseTarget` reads the status the same way.
 */
const expenseStatus = kysely.sql<ExpenseStatus | null>`case when "cancelledAt" is not null then 'cancelled' else "status" end`.as("status");

export const allExpensesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("expense")
        .select(expenseColumns).select(expenseStatus)
        .where("isDeleted", "is not", sqliteTrue)
        .where("internalNumber", "is not", null)
        .$narrowType<{ internalNumber: kysely.NotNull }>()
        .orderBy("createdAt"),
);

/** Check an exact write target, including tombstones hidden by the list query. */
export function expenseByIdIncludingDeletedQuery(id: ExpenseId) {
    return evolu.createQuery((db) => db
        .selectFrom("expense")
        .select([...expenseColumns, "isDeleted"]).select(expenseStatus)
        .where("id", "=", id));
}

const expenseAttachmentColumns = [
    "id",
    "expenseId",
    "originalFilename",
    "mimeType",
    "sizeBytes",
    "contentBase64",
] as const;

export const allExpenseAttachmentsQuery = evolu.createQuery((db) =>
    db
        .selectFrom("expenseAttachment")
        .select(expenseAttachmentColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .orderBy("createdAt"),
);

const recurringProfileColumns = [
    "id",
    "companyId",
    "contactId",
    "storeId",
    "documentType",
    "isActive",
    "recurrenceInterval",
    "firstIssueDate",
    "nextIssueDate",
    "endsAt",
    "repeatIndefinitely",
    "issueLastDayOfMonth",
    "title",
    "variableSymbol",
    "constantSymbol",
    "specificSymbol",
    "paymentTermsDays",
    "deliveryDateMode",
    "currency",
    "discountPercent",
    "subtotal",
    "taxTotal",
    "total",
    "noteAboveLines",
    "noteFooter",
    "internalNote",
    "pdfLocale",
    "pdfBankQr",
    "pdfShowSignature",
    "pdfShowPaymentInfo",
    "paymentBtcEnabled",
    "paymentBankEnabled",
    "sendEmailAfterIssue",
    "emailBcc",
    "tagsJson",
    "lastGeneratedDocumentId",
    "lastGeneratedAt",
] as const;

const recurringProfileLineColumns = [
    "id",
    "recurringProfileId",
    "sortOrder",
    "name",
    "description",
    "quantity",
    "unit",
    "unitPrice",
    "lineDiscountPercent",
    "taxRate",
    "lineTotal",
] as const;

export const allRecurringProfilesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("recurringProfile")
        .select(recurringProfileColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .orderBy("createdAt"),
);

export const allRecurringProfileLinesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("recurringProfileLine")
        .select(recurringProfileLineColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("name", "is not", null)
        .$narrowType<{ name: kysely.NotNull }>()
        .orderBy("createdAt"),
);

const companyWarehouseColumns = [
    "id",
    "companyId",
    "name",
    "type",
    "deductOnIssue",
    "isDefault",
    "isActive",
    "companyContactId",
    "street",
    "city",
    "postalCode",
    "country",
    "notes",
] as const;

const companyStockItemColumns = [
    "id",
    "companyId",
    "name",
    "sku",
    "description",
    "unit",
    "trackInventory",
    "purchaseUnitPrice",
    "purchaseCurrency",
    "saleUnitPrice",
    "internalNote",
    "excludeFromSuggester",
] as const;

const companyStockBalanceColumns = [
    "id",
    "companyId",
    "companyWarehouseId",
    "companyStockItemId",
    "quantityOnHand",
] as const;

const companyStockMovementColumns = [
    "id",
    "companyId",
    "companyStockItemId",
    "companyWarehouseId",
    "quantityAfter",
    "quantityDelta",
    "purchaseUnitPrice",
    "saleUnitPrice",
    "note",
    "source",
    "businessDocumentId",
    "documentNumber",
    "documentType",
    "movementAt",
] as const;

export const allCompanyWarehousesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("companyWarehouse")
        .select(companyWarehouseColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("name", "is not", null)
        .$narrowType<{ name: kysely.NotNull }>()
        .orderBy("createdAt"),
);

export const allCompanyStockItemsQuery = evolu.createQuery((db) =>
    db
        .selectFrom("companyStockItem")
        .select(companyStockItemColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("name", "is not", null)
        .$narrowType<{ name: kysely.NotNull }>()
        .orderBy("createdAt"),
);

export const allCompanyStockBalancesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("companyStockBalance")
        .select(companyStockBalanceColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .orderBy("createdAt"),
);

const invoiceTemplateColumns = ["id", "companyId", "name", "payloadJson"] as const;

export const allInvoiceTemplatesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("invoiceTemplate")
        .select(invoiceTemplateColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .where("name", "is not", null)
        .$narrowType<{ name: kysely.NotNull }>()
        .orderBy("createdAt"),
);

export const allCompanyStockMovementsQuery = evolu.createQuery((db) =>
    db
        .selectFrom("companyStockMovement")
        .select(companyStockMovementColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .orderBy("createdAt"),
);

const bankImportBatchColumns = [
    "id",
    "companyId",
    "source",
    "filename",
    "rowCount",
    "importedCount",
    "skippedDuplicates",
    "autoMatchedCount",
    "createdAt",
] as const;

const bankTransactionColumns = [
    "id",
    "companyId",
    "bankImportBatchId",
    "bookedAt",
    "amount",
    "currency",
    "direction",
    "recordedDirectionEvidence",
    "matchStatus",
    "businessExpenseId",
    "bankPaymentClaimJson",
    "variableSymbol",
    "constantSymbol",
    "specificSymbol",
    "counterpartyName",
    "counterpartyIban",
    "reference",
    "bankTransactionId",
    "dedupeHash",
    "source",
] as const;

const bankTransactionMatchColumns = [
    "id",
    "bankTransactionId",
    "businessDocumentId",
    "matchedAmount",
    "matchType",
    "matchedAt",
] as const;

export const allBankImportBatchesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("bankImportBatch")
        .select(bankImportBatchColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .orderBy("createdAt", "desc"),
);

export const allBankTransactionsQuery = evolu.createQuery((db) =>
    db
        .selectFrom("bankTransaction")
        .select(bankTransactionColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .orderBy("createdAt"),
);

export const allBankTransactionMatchesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("bankTransactionMatch")
        .select(bankTransactionMatchColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .orderBy("createdAt"),
);

// Reconciliation-only queries MUST stay unsubscribed. Each legitimate metadata
// mutation invalidates these five bounded cache keys. The following load then
// reaches the worker after that mutation handler has finished its transaction.
export const bankReconciliationBatchesQuery = evolu.createQuery((db) => db
    .selectFrom("bankImportBatch").select(bankImportBatchColumns)
    .where("isDeleted", "is not", sqliteTrue).where("id", "is not", null).orderBy("createdAt", "desc"));
export const bankReconciliationTransactionsQuery = evolu.createQuery((db) => db
    .selectFrom("bankTransaction").select(bankTransactionColumns)
    .where("isDeleted", "is not", sqliteTrue).where("id", "is not", null).orderBy("createdAt"));
export const bankReconciliationMatchesQuery = evolu.createQuery((db) => db
    .selectFrom("bankTransactionMatch").select(bankTransactionMatchColumns)
    .where("isDeleted", "is not", sqliteTrue).where("id", "is not", null).orderBy("createdAt"));
export const bankReconciliationDocumentsQuery = evolu.createQuery((db) => db
    .selectFrom("document").select(documentColumns)
    .where("isDeleted", "is not", sqliteTrue).where("id", "is not", null).orderBy("createdAt"));
export const bankReconciliationExpensesQuery = evolu.createQuery((db) => db
    .selectFrom("expense").select(expenseColumns).select(expenseStatus)
    .where("isDeleted", "is not", sqliteTrue).where("internalNumber", "is not", null)
    .$narrowType<{ internalNumber: kysely.NotNull }>()
    .where("id", "is not", null).orderBy("createdAt"));

export { EVOLU_RELAY_URL } from "./config";

const companyShareColumns = [
    "id",
    "ownerId",
    "companyId",
    "sharedOwnerId",
    "secretB64",
    "role",
    "status",
    "bridgeCompanyId",
    "migratingDeviceId",
] as const;

/** Shares the current user holds (their own AppOwner partition only). */
export const allCompanySharesQuery = evolu.createQuery((db) =>
    db
        .selectFrom("companyShare")
        .select(companyShareColumns)
        .where("isDeleted", "is not", sqliteTrue)
        .orderBy("createdAt"),
);

/** Metadata only: the wizard never subscribes to or renders original file bytes. */
export const allMigrationSourcesQuery = evolu.createQuery((db) => db.selectFrom("migrationSource")
    .select(["id", "companyId", "sourceKind", "relatedExportId", "originalFilename", "mimeType", "sizeBytes", "checksum", "chunkCount", "savedAt"])
    .where("isDeleted", "is not", sqliteTrue).where("sourceKind", "is not", EXPENSE_ORIGINAL_SOURCE_KINDS[0])
    .where("sourceKind", "is not", EXPENSE_ORIGINAL_SOURCE_KINDS[1])
    .where("savedAt", "is not", null).orderBy("createdAt"));

/** Expense archives are included even while incomplete; they are not migration wizard entries. */
export const allExpenseOriginalSourcesQuery = evolu.createQuery((db) => db.selectFrom("migrationSource")
    .selectAll().where("sourceKind", "in", EXPENSE_ORIGINAL_SOURCE_KINDS).where("isDeleted", "is not", sqliteTrue).orderBy("createdAt"));
export const allExpenseOriginalChunksQuery = evolu.createQuery((db) => db.selectFrom("migrationChunk")
    .selectAll("migrationChunk")
    // Keep one outer table so owner scoping can append its ownerId column.
    .where(({ exists, selectFrom }) => exists(selectFrom("migrationSource").select("migrationSource.id")
        .whereRef("migrationSource.id", "=", "migrationChunk.sourceId")
        .whereRef("migrationSource.ownerId", "=", "migrationChunk.ownerId")
        .whereRef("migrationSource.companyId", "=", "migrationChunk.companyId")
        .where("migrationSource.sourceKind", "in", EXPENSE_ORIGINAL_SOURCE_KINDS)
        .where("migrationSource.isDeleted", "is not", sqliteTrue)))
    .where("migrationChunk.isDeleted", "is not", sqliteTrue)
    .orderBy("migrationChunk.createdAt"));

/** Tombstones must remain visible to prevent retry from deliberately reviving a deleted original. */
export function expenseOriginalChunksProofQuery(companyId: CompanyId, sourceId: MigrationSourceId) {
    return evolu.createQuery((db) => db.selectFrom("migrationChunk").selectAll()
        .where("companyId", "=", companyId).where("sourceId", "=", sourceId));
}
export const expenseOriginalAttachmentProofQuery = evolu.createQuery((db) => db.selectFrom("expenseAttachment").selectAll()
    .where("id", "is not", null));

/** Private read-back queries: never subscribe these as UI caches. */
export const migrationSourceProofQuery = evolu.createQuery((db) => db.selectFrom("migrationSource")
    .selectAll().where("id", "is not", null));
export function migrationChunkProofQuery(companyId: CompanyId, sourceId: MigrationSourceId) {
    return evolu.createQuery((db) => db.selectFrom("migrationChunk").selectAll()
        .where("companyId", "=", companyId).where("sourceId", "=", sourceId)
        .where("isDeleted", "is not", sqliteTrue));
}

export const allMigrationSourcesBackupQuery = evolu.createQuery((db) => db.selectFrom("migrationSource")
    .select(["id", "companyId", "sourceKind", "relatedExportId", "originalFilename", "mimeType", "sizeBytes", "checksum", "chunkCount", "savedAt"])
    .where("isDeleted", "is not", sqliteTrue).orderBy("createdAt"));
export const allMigrationChunksQuery = evolu.createQuery((db) => db.selectFrom("migrationChunk")
    .select(["id", "companyId", "sourceId", "chunkIndex", "contentBase64"])
    .where("isDeleted", "is not", sqliteTrue).orderBy("createdAt"));
export const migrationDocumentTargetsQuery = evolu.createQuery((db) => db.selectFrom("document").selectAll().where("id", "is not", null));
