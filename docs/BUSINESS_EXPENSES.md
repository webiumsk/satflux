# Business expenses (Náklady)

MVP 0.1 for recording supplier costs without line items or supplier master data.

## Data model

Table `business_expenses` (per company):

| Field | Purpose |
|-------|---------|
| `internal_number` | Satflux sequence (`expense`, default format `EXPYYYYNNNN`) |
| `external_number` | Supplier invoice / receipt number |
| `title` | Short label |
| `variable_symbol`, `constant_symbol`, `specific_symbol` | Payment symbols (SK bank) |
| `issue_date`, `delivery_date`, `due_date` | Dates |
| `total`, `currency` | Amount |
| `internal_note` | Private note |
| `status` | `recorded`, `paid`, `cancelled` |
| Attachments | One or more PDF/image/XML files in `business_expense_attachments` (stored under `companies/{id}/expenses/{id}/`). Legacy columns on `business_expenses` mirror the first file for backward compatibility. |

## API (auth + `business_invoicing` + company ownership)

- `GET/POST /api/invoicing/companies/{company}/expenses`
- `GET/PATCH/DELETE .../expenses/{expense}`
- `POST .../duplicate` - copies title, symbols, currency, note; new internal number; today dates; `total` = 0; no attachment
- `POST .../mark-paid`, `POST .../unmark-paid`
- `POST .../attachment` - add file (does not replace existing)
- `GET .../attachment` - download first attachment
- `GET/DELETE .../attachments/{attachment}` - download or remove a specific file
- `GET .../history` - audit log

Query params: `filter` (`paid`|`unpaid`|`overdue`), `year`, `issue_from`, `issue_to`.

## UI

Routes under `/invoicing/companies/:companyId/expenses` - list, new, show, edit.

Workflow: duplicate recurring expense, fill total and external number, upload attachment, mark paid.

**Delete:** UI cancel sets `status = cancelled` and `cancelled_at`. The expense disappears from the list; attachments stay until the retention job hard-deletes the row and files (see [DATA_RETENTION.md](DATA_RETENTION.md), `DATA_RETENTION_CANCELLED_EXPENSES_DAYS`, default 90 days).

## Spreadsheet import

Company **Tools > Import** now offers invoices and expenses. Expenses also retain
their list import action. XLSX, XLS and CSV use automatic mapping for the current
33-column SuperFaktura export, including internal document numbers, Excel serial
dates, supplier/payment metadata and item descriptions. Extra fields are retained
as labeled text in the private note; supplier contacts and item relations are not
created. See [the user guide](user/en/import-expenses.md) and
[implementation/review evidence](development/EXPENSE_IMPORT_IMPLEMENTATION.md).

Local-first import parses and stores data entirely in the browser; the existing
server importer keeps company ownership and authentication checks. Both preserve
historical payment dates, reject invalid/overlong rows, and skip existing explicit
internal numbers within the company. Generated numbers reserve explicit numbers
later in the same file. Reimporting rows without internal numbers creates new
expenses. Successful imports retain their result summary and offer an all-years
list, so historical expenses are visible.

When payment amount is supplied, only sufficient same-currency payment implies
paid status. Partial/cross-currency evidence remains in notes with recorded status;
exchange direction is not guessed. Legacy payment-date-only files retain their
paid behavior. Limits are 10 MB, 2,000 rows and 256 columns. Formula text is never
calculated or accepted as a core amount/date.

## ISDOC extraction

**Dependency:** embedded ISDOC in PDF requires `smalot/pdfparser` (declared in root `composer.json`). After deploy run `composer install` so PDF detection works; without it uploads succeed but `has_isdoc` is always false.

1. User uploads attachment (PDF / `.isdoc` / XML) on new or edit expense form (or detail).
2. `POST .../expenses/detect-isdoc` - checks for readable ISDOC (does not consume quota).
3. If found, UI asks whether to extract (modal).
4. On confirm, `POST .../expenses/extract` - fills draft fields; counts against free allowance.

**Quota:** `INVOICING_EXPENSE_ISDOC_FREE_LIMIT` (default **20**, or **500** while `FREE_PRO_ENABLED` is on) per user, in total. Enterprise: **unlimited** (`expense_isdoc_extract_unlimited`). After free tier: **purchased credits** from packs.

**Packs (EUR incl. VAT, SuperFaktúra-aligned)** in `config/invoicing.php`:

| Doklady | Cena |
|--------|------|
| 25 | 11,07 € |
| 50 | 18,45 € |
| 100 | 28,29 € |
| 500 | 92,25 € |

**Payment:** one-time **BTCPay invoice** on `SUBSCRIPTION_STORE_ID` (`POST .../expenses/isdoc-packs/purchase`). Webhook metadata `purpose=expense_isdoc_pack` credits balance on `InvoiceSettled`.

- `GET .../expenses/isdoc-extract-quota` - free + purchased + packs list
- `POST .../expenses/isdoc-packs/purchase` - `{ credits: 25|50|100|500 }` → `checkoutLink`

Parser: [`BusinessExpenseIsdocImportService`](../app/Services/Invoicing/BusinessExpenseIsdocImportService.php). Quota: [`BusinessExpenseIsdocQuotaService`](../app/Services/Invoicing/BusinessExpenseIsdocQuotaService.php). Packs: [`BusinessExpenseIsdocPackService`](../app/Services/Invoicing/BusinessExpenseIsdocPackService.php).

## Scanned cash register receipts (eKasa)

`/invoicing/companies/:companyId/expenses/scan` (local-first only) reads the QR codes of Slovak
receipts from a camera, photos or a handheld reader. The browser looks each receipt up at the public
verification service of the Financial Administration (`resources/js/utils/ekasaReceipt.ts`); no receipt
data passes through Satflux. The service is not documented: answers are
validated, requests run one at a time with two retries, and a receipt with an offline code can be completed by hand.

- The same receipt has the same stable expense id in a company, so it is saved once across tabs, devices and
  members (`resources/js/evolu/receiptExpenseImport.ts`). The id comes from the seller's code (OKP), which every
  offline code contains and the service returns with the UID, so it does not matter which code was scanned or
  whether the user changed the document number. When the expense was cancelled or deleted, the replacement gets the
  next id in a fixed order, not a random one.
  A UID alone does not tell the seller's code. A receipt entered by its UID is therefore not saved until the service
  answers with the code. The ordinary form does not know the relation of the two codes, so the page does not offer it
  as a substitute and the user guide asks to look for the date and amount first.
- A cancellation stays, even when a device that has not received it saves the same receipt later. That device writes
  the same row, but not its `cancelledAt` and `bankPaymentClaimJson`, and an expense with `cancelledAt` is read as
  cancelled whatever its `status` says (`expenseStatus` in `resources/js/evolu/client.ts`, `currentExpenseTarget`).
- The document number is the one the scanned code states, with or without an answer from the service. A lookup of an
  offline receipt may find nothing, or a receipt without a UID; the UID goes to the note only when the service returns it. Devices that save the same scan without seeing each other so write the same number
  and amount, and a link to a bank payment stays valid. When the reviewed amounts differ or one device scanned the
  offline code and the other entered the UID, the later values win and the link is kept but marked for review.
- A receipt is saved as paid on its date. Document types other than a purchase (`PD`) or an invoice
  payment (`UF`) are refused; an invoice payment is never selected in advance.
- VAT comes from `vatSummary`. The older `vatRateBasic` and `taxBase*` fields are empty or state a former rate.
- Tax numbers, VAT rows and items are kept in the note, because expenses have no fields for them.
- Saving a receipt with details from eKasa uses one unit of the extraction quota. Before the expense is
  written, the page sends an id to `POST /api/invoicing/ephemeral/expenses/receipt-scans`. The id is derived from
  the company and the seller's code with the key of the user (`receiptScanId`).
  Within a company, one receipt counts once across tabs, reloads and devices, by its offline code or its UID;
  saved in two companies, it counts once in each. The server cannot tell which receipt it is. The audit row
  that holds the id is kept when old audit rows are purged ([DATA_RETENTION.md](DATA_RETENTION.md)), so the receipt
  is not charged again later. Receipts filled in by hand are not counted.
- A photo is stored only when eKasa does not confirm the receipt or the user changed its date or amount; the
  note then states the values of eKasa. The photo is written after the expense. If that was interrupted, scanning
  the receipt again finds the expense without a complete attachment and offers to add the photo. The offer needs
  an answer from eKasa that does not confirm the expense; otherwise the photo can be added on the expense itself.
  A photo that waits for an expense cancelled in the meantime is not stored there: the page returns the receipt to
  review, or offers the photo for the expense that replaced it. This covers cancellations this device knows about;
  one made on another device and not synchronized yet does not stop the photo.
  An incomplete attachment stays on the expense until the user deletes it: another device may still be sending it.
- The camera policy belongs to the document response. A camera route needs `meta.camera` in the router and
  its path in the `$satflux_camera_allowlist` map of `docker/nginx/prod.conf` and `standalone.conf`.

### Scanning by phone

The computer shows a QR code with the address `/receipt-scan?lang=<locale>#<token>.<public key>.<company id>`.
The phone needs no session. `lang` applies only when the phone has no stored language.

- The fragment never reaches the server in a page request. The token is a bearer permission to add receipts, sent in
  the `X-Receipt-Scan-Token` header; the server stores only its hash. It cannot read or delete anything.
- The phone seals `{company, code, photo}` for the public key (`resources/js/services/sealedBox.ts`). The key pair
  is derived from the recovery phrase, the company and the id of the link, so every device of the account opens the
  receipts and a new QR code does not make waiting ones unreadable. The server records which link admitted a receipt;
  the receipt therefore opens only in the company that showed the QR code. The server sees the user, the link, the
  time and the size of a receipt.
- `receipt_scan_links`: one link per user, valid for 60 minutes, extended by each upload up to 12 hours.
  `receipt_scan_items`: at most 300 items and 60 MB per user, deleted by the hourly `model:prune` once they
  are 7 days old. Until it runs, they stay readable.
- The computer asks for new items every 4 seconds while a link of the account works, otherwise every 30 seconds, and
  looks the receipt up at eKasa itself; the phone's answer only informs the person scanning. The content is deleted from the server after the
  expense is written or before the receipt disappears from the list. An empty row keeps the id from the phone, so a
  repeated upload does not bring the receipt back. An item of another company stays for the scanning page of that company.
  A page cannot tell it from a damaged one, so it shows only their number and deletes them when the user asks.
- A phone never changes an expense by itself: its photo that arrives after the user selected **Add to expenses** waits
  for a click, even while the expense is still being written. Nothing checks that a photo belongs to its receipt, so the
  page shows the photo itself for review before it can be saved. Another photo of a receipt that already has one is
  not shown. If the receipt needs a photo, that copy outlives the saved expense and a later visit shows it, without
  offering to save it: the page cannot tell it from the saved one that could not be deleted. Otherwise it is deleted.
- **Stop scanning by phone** ends the link that the page shows. A working link whose QR code the page cannot show, for
  example after a reload, is announced and can be ended as well. Opening a link needs the plan;
  ending it, and reading and deleting received receipts, does not. Without the plan the page still shows the details
  of a verified receipt, but adding it needs the plan because it uses an extraction. A receipt that eKasa does not
  know, the only kind whose photo matters, can be added.
- A new link ends the previous one at once, so a page that is left before the answer arrives has ended it without
  showing a QR code. Sent receipts are safe; the user opens another link.
- `INVOICING_RECEIPT_SCAN_PHONE=false` refuses all links, existing and new, while received receipts stay readable.
  `INVOICING_LOCAL_FIRST` other than `true` does the same, because without local-first the scanning page is closed. See
  the rollback in [INVOICING_LOCAL_FIRST_ROLLOUT.md](INVOICING_LOCAL_FIRST_ROLLOUT.md#rollback).
- API: `resources/js/services/api.ts` (`receiptScanApi`), `ReceiptScanInboxController`.

## Later

- Bulk extract on list
- Bank debit matching (0.3)
- Unified accounting export

## Supplier payment QR codes

The desktop amount cell and mobile expense card expose a Payment QR action for
unpaid recorded EUR expenses with a positive bounded amount, an explicit supplier
name and supplier bank account in imported metadata, a checksum-valid IBAN and a
1-10 digit variable symbol. Leading zeros are preserved. Paid/cancelled records,
bank conflicts and partial/unresolved imported payments are ineligible. Supplier
metadata must be unique; the company account and arbitrary note IBANs are never
used as fallbacks.

The dialog creates PAY by square 1.2.0 or PayMe Payment Link Standard 2.0 QR images
locally using the existing QR renderer. The bounded PAY by square encoder uses
literal-only raw LZMA1, CRC32 and base32hex without new dependencies. The explicit
PayMe action opens a fixed-origin editable payment link with no referrer. Neither
displaying, scanning nor opening a code records settlement. A change of company,
row payment details, paid state or list membership closes the preview, and late
image results are discarded.

New eligible UBL and ISDOC imports retain explicit creditor-account metadata in
the private note. Old expenses without retained supplier details do not infer
accounts from attachments or company settings. See the user guides for the
conditional action and the development review for protocol evidence.
