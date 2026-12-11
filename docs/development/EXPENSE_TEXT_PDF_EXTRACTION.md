# Text PDF expense extraction

## Layout normalization and wider vocabulary - 2026-12-09

The owner reports another invoice that yields almost no fields and asks for a general
fix instead of one more per-document correction. The reported hosting invoice prints
its number in the heading (`Invoice #...`), marks amounts with `$` and labels the
amount only as `Total`. The previous mapper read two dates from it.

Measured before the change on 335 readable text PDFs from the owner's local folder
(counts and equality only, no contents retained): 790 fields in 167 recognized
documents. The document number was read in 40 and the total in 16.

The mapper keeps its strict rule: a field is filled only from a recognized label
and only when all candidates agree. What changes is how a row reaches that rule:

- `ExpensePdfTextLayout` rewrites four text-extraction layouts into `label: value`
  rows before mapping: an identifier glued to its number label, an invoice heading
  that carries the number, a currency code between an amount label and its colon,
  and a column of bare labels followed by a column of values. A column is paired
  only when every typed label (date, currency, symbol) receives a valid value.
  When typed labels cannot be paired, the value below the column is detached from
  the last label. That previously produced a wrong date.
- A bare `Total` row supplies the amount only when no payable or gross total is
  printed, all such rows agree, and no `Total <qualifier>` row prints a larger or
  unreadable amount.
- A zero balance no longer hides the printed total when a paid amount equal to
  that total is printed. Partial payments still leave the total empty.
- `$` and `£` are currency markers. `$` means USD unless the document names another
  dollar currency or country. Then the amount is kept and the currency stays empty.
- Labels are added for German, Polish and Spanish invoices and for further Slovak
  and Czech wordings. Headings of credit documents without supported credit-note
  labels leave the sign, and so the total, unresolved.
- A due date before the issue date discards both.

Unchanged by design: payment review stays mandatory, nothing is marked paid, and
no raw text is stored. All 196 earlier parser and API tests pass without modification.

### Estimated supplier - owner decision 2026-12-09

After seeing the measured gap, the owner approves estimating a supplier that has
no role label, and declines an external AI step for now. Until then the rule was
an explicit seller label only (PR457). That rule still decides whenever a seller
label is present, including one whose value cannot be read.

The estimate needs all of the following on the invoice header page:

- a buyer label followed by a name, which bounds the seller block;
- exactly one company row (a name ending in a legal form) before that label with
  a tax or company registration and its number within the next eight rows, read
  only up to the next company row;
- a name that differs from the labelled buyer and is not a bank.

The draft then carries `supplier_inferred: true` with the name and title. It
never carries `supplier_iban`: an account stays tied to a labelled seller. The
browser drops an estimate that equals the legal or trade name of the user's own
company, because a postal addressee with its registration can precede the buyer
label. It also drops every estimate while those names are not loaded, and the
names are reloaded after the company is saved. That check runs in the browser so
the ephemeral endpoint still receives no identity. A differently spelled own name
is not recognized. The form marks the estimate while its supplier field or title
still holds it. The detail page keeps its saved supplier as before, proposes the
estimated name only as the title and marks that row.

A row with a percentage, or a decimal amount after the tax word, is a tax row and
not registration evidence.

Known residual risk: a third company with a registration before the buyer label,
such as a delivery recipient, is estimated as the supplier. The mark, the
mandatory payment review and the missing account limit the effect.

### Result

The same 335 documents now yield 1239 fields in 191 recognized documents
(number 183, total 164, supplier 150 of which 18 estimated). No field that the
previous mapper filled has changed or disappeared. Values were compared by hand
with the original for the reported invoice, for one document of each of 16 layout
families, and for each of the four distinct estimated suppliers.

Remaining limits: a supplier printed only as a logo image or far from any buyer
label, and tables whose labels and values are extracted far apart. Image-only
scans still require OCR. An external AI extraction step is not planned now.

### Attached Factur-X / ZUGFeRD data - 2026-12-09

A hosting invoice reported the same day yielded nothing: it carries a `factur-x.xml`
attachment, any attachment keeps a PDF off the text path, and the structured path
read ISDOC only. `BusinessExpenseFacturXImportService` now reads the Cross Industry
Invoice XML as a second structured source. ISDOC keeps its priority, and an
unreadable attachment still never downgrades to the visible text.

- The bounded PDF inspection hands over the contents of typed attachments, so the
  PDF is not parsed again. With more than 8 attachments, one over 2 MiB, or an
  attachment whose stream omits the optional type, it hands over none, because a
  partial list could hide a second invoice. The XML is loaded with
  `LIBXML_NONET`, and a document type declaration is refused.
- Only header fields are read by XPath, which covers every profile from MINIMUM to
  EXTENDED and XRechnung without a profile-specific model: number, type, issue
  date, seller name, currency, grand total and amount due. A document that lacks
  one of the mandatory fields is not read in part. Two invoices in one PDF are
  ambiguous and read as none.
- Types 326, 380, 384, 386 and 751 are invoices and 381 is a credit note with a
  negated total. Other types, including self-billing, are not read.
- The total is the amount due, or the grand total when nothing is due; a credit
  note negates the result. The delivery date is the delivery event, then the end of the
  header billing period, then the issue date.
- The IBAN is offered only for a single transfer payment means (30, 42, 58) with
  no separate payee and nothing prepaid: the prepaid amount is absent or one
  readable zero. A payment reference becomes the variable
  symbol only when it is a number of at most 10 digits.
- `payment_review_required` is always true for this source. The printed pages are
  what the buyer sees, so the attached data is confirmed against them. Relaxing
  this to the ISDOC rules is an owner decision.
- Detection reports `extraction_source=facturx` with `has_isdoc=false`. The
  legacy direct import endpoint stays ISDOC-only. Quota, routes and schema are unchanged.

On 441 local PDFs, 57 carry attachments: 49 are read as ISDOC as before, 2 are now
read as Factur-X, and 6 stay unread. Four of the six are ISDOC documents that the
ISDOC reader rejects, which is a separate, earlier limit. A standalone CII or UBL
XML upload and a text fallback for PDFs whose attachments are not invoice data
are not part of this change.

### ISDOCX packages and ISDOC behind a byte order mark - 2026-12-09

Two limits of the ISDOC path, found while measuring the Factur-X change.

- The four local ISDOC PDFs that the reader rejected carry XML that starts with a
  UTF-8 byte order mark. The library's PDF reader requires the XML declaration at
  the first byte and reports no ISDOC. `BusinessExpenseIsdocImportService` now
  reads such an attachment itself from the contents that the bounded inspection
  hands over: only attachments with a mark or leading whitespace, under the
  library's 256 KiB bound, and only when exactly one qualifies. An invoice-shaped
  attachment over that bound refuses the fallback, and malformed XML is refused
  as it is on the library's own path. Attachments that
  the library reads stay with the library, which keeps its priority. The mapper
  is the same, so the payment rules do not change.
- `.isdocx` was known to the reader but refused by upload validation. It is now
  accepted for detection, extraction, the legacy direct import and as an
  attachment. The library checks the declared size of the manifest and of the
  ISDOC entry (256 KiB each) before inflating them and never extracts the
  supporting files. A package is stored as `application/zip` and is never served inline.

Of the 57 local PDFs with attachments, 49 are read by the library as before, 4 are
newly read through the fallback, 2 are Factur-X and 2 have untyped attachments.
The legacy direct import endpoint does not use the fallback.

### Standalone e-invoice XML (UBL and Cross Industry Invoice) - 2026-12-10

A standalone `.xml` upload was read as ISDOC only, so a Peppol or XRechnung file
offered nothing. `BusinessExpenseXmlInvoiceImportService` now reads the two
EN 16931 syntaxes as the source `einvoice`.

- The rules that turn an invoice header into a draft moved out of the Factur-X
  reader into `App\Support\Invoicing\ExpenseInvoiceXml`: document type, mandatory
  fields, total, credit-note sign, variable symbol and the conditions for the
  account. A syntax contributes only the places of its values. The Factur-X
  reader keeps its behaviour and its tests; UBL is a second table of places, and
  a standalone Cross Industry Invoice reuses the Factur-X one.
- The root element and its namespace decide the reader before ISDOC is tried, so
  detection and extraction name the same source and an ISDOC file never reaches
  the e-invoice reader. Only the `.xml` extension is read this way.
- UBL specifics: `Invoice` and `CreditNote` roots; an invoice without a type code
  is an invoice, a present code must be a known one; the supplier is the
  registration name, else the party name; the delivery date is the tax point
  date, else the actual delivery date, else the end of the invoice period; the
  due date falls back to the payment means only when there is exactly one; an amount stated in another
  currency than the document's is not read; a `/VS` prefix of the payment
  reference is dropped. Paths start at the root, so lines and the buyer are never read.
- Payment review is always required, as with Factur-X; the browser enforces it
  again. A file with a document type declaration is refused, nothing is fetched,
  and a file over the 10 MiB upload limit is not parsed.
- Paths use only the prefixes that the reader registers. A document's own
  prefix declarations are not registered, so a document that binds `cbc` or
  `ram` to another namespace is read the same; this also holds for Factur-X.
- Two limits that the user documentation states: the account name in the file
  is not compared with the supplier (a separate payee withholds the account, a
  differing account name does not; the other conditions - not a credit note, a
  single bank transfer, nothing prepaid - are unchanged), and a credit note's
  total is negated, so one that already states a negative total comes out
  positive. Both hold for Factur-X as well.
- An XML file without the mandatory header fields, or an unknown one, stays what it was: no extraction is offered
  and the file can be kept as an attachment. Quota, routes and schema are
  unchanged, and the legacy direct import endpoint stays ISDOC-only.

The inbound Peppol path keeps its own `UblExpenseDraftParser`, which trusts the
delivery channel and is not used for uploads. UBL or CII attached to a PDF other
than Factur-X / ZUGFeRD, and payment QR codes, are not part of this change.

Of 14 local XML files, 2 are UBL invoices and both are read with every header
field; one of them also yields the account and the variable symbol. None is a
Cross Industry Invoice, so that syntax is verified as a standalone file on
synthetic documents only. The other 12 files are not invoices and stay unread.

### Payment QR code on a text PDF - 2026-12-10

Suppliers print the payment as a QR code: PAY by square in Slovakia, QR Platba
(SPAYD) in Czechia, an EPC code across SEPA. The text reader fills the account
only when the text ties it to the seller, and often finds no variable symbol;
the code states both exactly. The code is now read after a text PDF extraction
and added to its draft.

- Everything runs in the browser. `scanPdfForPaymentQr` draws the first three
  pages with the pinned PDF.js in the owned worker that the migration import
  already uses (`readIsolatedPdf`, now exported with an adjustable time budget),
  converts the drawing to grayscale and searches it with the ZXing build that
  `html5-qrcode` ships. No dependency, route, schema or quota change is made. The
  server holds the PDF, with its printed code, from the text extraction request,
  but does not decode the code, and neither the drawing nor the decoded values
  are sent for the scan. The decoder is a lazily loaded chunk. One budget of 20
  seconds covers loading the readers, reading the file and drawing: when it ends
  or the caller cancels, the caller's result settles without a code, even if a
  step never settles. That releases the caller; it does not stop all work behind
  it. The PDF reader and its worker are aborted and no further page is drawn. A
  pending `file.arrayBuffer()` read cannot be cancelled and is only ignored.
  Searching one drawn page for codes is synchronous, so the timer and a
  cancellation take effect only when that search returns, and the caller can
  wait past the budget by the length of one page search.
- The decoder reports one code per image and usually none when a page shows
  several, which is common (a payment code beside a link or a second standard).
  `decodeQrCodes` therefore blanks each found code and then searches overlapping
  windows of half the page's shorter side.
- `parsePaymentQr` reads the three standards. PAY by square is base32hex, a
  four-byte frame, raw LZMA1 (lc=3, lp=0, pb=2) and a CRC32; the decoder is
  written here, bounded by the length the frame states, and reads streams with
  and without an end marker. Only one payment order to one account is read:
  standing orders, direct debits and several payments are refused, and a code
  with several accounts yields no account. EPC is read for `SCT` in EUR; the
  variable symbol is a plain number or the `/VS…/SS…/KS…` convention.
- `choosePaymentQr` (`paymentQrDecode.ts`) compares every pair of the codes that
  `parsePaymentQr` (`paymentQrPayload.ts`) reads. The account must be exactly
  equal, also in being absent: a code that yields no account, because it offers
  several, disagrees with a code that names one. The amount with its currency and
  the variable, constant and specific symbol disagree only when both codes state
  them; one of these that a code leaves out contradicts nothing. Codes that
  agree are not combined: the most detailed one supplies all values. A code that
  the parser refuses - a standing order, a direct debit, an EPC code outside EUR,
  another by square document type, an unreadable code - takes no part, like any
  other QR code on the page. The codes of all three drawn pages decide together,
  so a later page can contradict the first; pages after the third are not drawn.
- `withPaymentQr` adds the code to a `pdf_text` draft only. It fills what the
  text left empty: account and the three symbols. The amount of the code becomes
  the total only when the text identifies an invoice, states no total and names
  no other currency; the code also names the currency of a total that it
  confirms. A currency that the text names is never replaced. A QR Platba code
  without `CC` that states an amount is in CZK, as its standard defines. The
  text reader marks a draft without a currency as `currency_unresolved` when the
  text shows a currency token or a currency label that it could not resolve
  (several currencies, an unknown one, an ambiguous dollar, one outside the rows
  read), or when an amount stands beside one of the other ISO 4217 codes
  or `BTC`, which the reader lists but does not resolve: before or after it,
  joined, across spaces or one cell boundary, also with a sign, such as
  `48.00 JPY`, `JPY4800` or `JPY -4800`. A document number that the reader
  would accept after its label is left out, and so is a code or number that
  continues an identifier, such as `INV-TOP2026`, `PHP2026-001` or
  `PHP2026/001`; a slash before a word, as in `CAD 10/month`, is a price per
  unit and stays evidence. If the scan itself fails, the draft is marked as
  well. Such a draft takes neither amount nor currency from a code, so the
  amount is taken only where the text is known to name no currency or names the
  one of the code. In the same way the reader marks a draft without a total as
  `total_unresolved` when any page that is not an annex prints a total row that
  the reader knows: a payable or gross label, a bare `Total` before an amount,
  or a bare or qualified `Total` with a colon, whatever its value. The one
  exception is a row such as `Total items: 2`: its label ends in `item(s)`,
  `line(s)`, `position(s)`, `quantity`, `qty`, `unit(s)`, `piece(s)`, `pcs`,
  `package(s)`, `hour(s)`, `day(s)`, `page(s)` or `weight`, and its value is a
  whole number of at most nine digits, alone or followed by one of these words,
  `h`, `hr(s)` or `kg`. A longer number, such as `1000000000`, sets the mark.
  No other word is recognized, and a decimal, a currency or an unreadable value
  under such a label sets the mark
  (totals that disagree, also across pages whose payment summary was therefore
  not selected, an unreadable value, or a type that does not tell the sign); such a draft
  takes no total from a code, so the amount stands in only for a total that the
  text is known not to state. The date of a code is not taken, see the measurement below. A different account or variable
  symbol in text and code clears that field of the draft and lists it in
  `payment_qr_conflicts`: a printed account that differs from the encoded one is
  a known sign of a tampered invoice. The beneficiary name of the code is not
  used and not compared with the supplier.
- The text reader now states `document_type` (`invoice` or `credit_note`) in its
  draft when the headers are unambiguous, with or without a readable total. A
  draft of a credit note, or one with a negative total, takes nothing from a
  code. A draft of unknown type takes account and symbols but no amount, because
  a missing total does not say which way the money goes.
- The draft stays `pdf_text`, so payment review is always required. In the form
  a disputed account is cleared when an extraction put it there, also under a
  contact selected since that has no account of its own, and a disputed symbol
  when it was derived from the document number and nothing has replaced it,
  also after an extraction that brought no symbol or a change of company that
  keeps the new form's symbol; a selected contact's own
  account, typed values and saved values stay. The expense detail
  keeps the saved supplier, account and a disputed saved symbol. Where a
  disputed field keeps an earlier value, the notice says so
  (`expense_payment_qr_conflict_kept`). `payment_qr` and `payment_qr_conflicts`
  exist in the browser only; values of these names in a server answer are
  dropped.
- Structured sources (ISDOC, Factur-X, e-invoice XML) are not scanned. A PDF
  without readable text is not scanned either: the scan follows a counted text
  extraction, and a draft made from a code alone would need a decision on the
  extraction allowance.

Measured on 455 local PDFs, counts only. An offline search of pages drawn at
100, 150 and 220 dots per inch finds a payment code on 92 of them, always on the
first page; 47 of those pages show two codes, which the decoder alone does not
read. The shipped scan draws at 150 only: the two other resolutions add 5 of the
92 and triple the wait on the many documents without a code. In headless Chrome
the shipped scan reads 88 of the 92 (75 PAY by square, 13 EPC) in about 1.3
seconds each, 1.9 at most. The PAY by square decoder reads every local code
that a reference LZMA decoder reads, with the same values.

Of the 88, 70 have a text draft, 14 carry ISDOC or Factur-X and 4 have no usable
text. In 18 of the 70 the code adds something: the account in 6, the variable
symbol in 15, the total in 4. Text and code never state a different account,
variable symbol or amount. The date of the code differs from the printed due
date in 51 of the 56 documents that state both, so it is not used. The
beneficiary name equals the supplier of the text in all 49 documents that state
both, and 21 text drafts without a supplier have a code that names one; using
that name is left to the owner, because an estimated supplier must not bring an
account with it. No local document carries QR Platba, which is verified on
synthetic codes only.

The review round of 2026-12-10 came after these measurements and they were not
repeated: the amount is now taken only for an identified invoice without
another currency and without unresolved currency evidence, so the 4 totals
above are an upper bound, and all three pages
are always drawn, so a document of several pages waits longer than the 1.3
seconds measured when the scan stopped at the first page with a code.

**Supplier validation correction (2026-11-18).** The earlier nine-field probe accepted any company name found before the buyer heading. The postal window in the supplied invoice contains the buyer. The supplier and title checks below are historical presence checks. Comparing the actual parties reproduces the wrong attribution on PR456. A fresh draft now leaves both names empty for this invoice and retains the eight other fields.

## Authorization and acceptance contract - 2026-11-17

The owner authorizes text-PDF draft extraction after the read-only SPS diagnosis.
This applies to owned Satflux only, feature branch feat/expense-text-pdf-extraction,
based on verified master2ffd3465. Existing unrelated primary work is preserved.
No OCR/image recognition, external AI provider, dependency installation, pricing,
subscription or entitlement changes are included. The existing extraction allowance
and credit accounting apply once per successful extraction; detection remains free.
ISDOC keeps priority and its existing interpretation.

Detection is additive: retain has_isdoc as the literal ISDOC boolean and add
extraction_source with isdoc, pdf_text or null. No extracted fields/raw PDF text are
returned by detection. Existing file validation, authentication, owner/company
binding, ephemeral identity prohibitions and explicit local-file processing consent
remain intact. New frontend works with old has_isdoc-only responses as before.

The extraction response remains the existing draft shape and adds source=pdf_text
for text drafts. A new orchestration service performs bounded Smalot inspection first. Any embedded
file goes exclusively to the existing ISDOC service; no failure in that branch may
downgrade to text. PDFs with zero embedded files use the same parsed text for a
review-only draft. Structured ISDOC keeps source priority and its exact mapper. Switch detection/extract endpoints in
both controllers; retain the legacy direct import endpoint's ISDOC-only behavior so
text PDF cannot bypass draft review. No new routes or persisted schema are needed.

Map only unambiguous recognized labels/candidates for supplier, valid IBAN, external
number, explicitly labeled numeric VS (preserve leading zeroes), dates, total and
currency. Missing/conflicting fields stay absent rather than guessing or clearing
manual edits. Do not substitute tax subtotals, reference dates or document numbers
for missing payment fields. Reject or leave ambiguous credit/payment state unresolved.
Text drafts always require payment review; never mark paid or automatically enable
QR. Explicit concrete payment/deposit evidence must remain a veto under existing
review rules. Do not copy raw document text into notes/logs/errors/audit metadata.

Read only local uploaded bytes with bounded size/pages/text and parser memory where
supported. No network or external process is needed. Empty/image-only PDFs remain
unsupported with an accurate message; malformed/oversized input produces a sanitized
validation error. Real private PDF is not committed or used as a fixture. Main alone
may validate it read-only with redacted field-availability/comparison booleans.

The UI keeps per-file consent, queue identity, selection/retry/removal, quota approval,
processing-persistence gates and stale-context checks. Distinguish text-PDF discovery
from embedded ISDOC, explain draft review and keep detection/extraction before Save.
Update EN/SK/CS/DE/ES copy and guides together.

| Task | Owner | Exact write responsibility | Review |
| --- | --- | --- | --- |
| Backend | Backend specialist | New extraction facade/text mapper, two expense controllers, scoped PHP tests | Main + independent security/QA |
| Frontend | Frontend specialist | Attachment hook/panel/extract modal, two expense pages, scoped JS tests | Main + independent security/QA |
| Integration/docs | Main | Contract, five locales/guides, state, test orchestration and Git publication | Independent reviewers |
| Security | Independent security | Read-only design/source/test review | No author self-approval |
| QA | Independent QA | Read-only acceptance/regression checks | Exact frozen source evidence |

Required verification: synthetic parser tests with explicit/ambiguous/negative/paid
fields; real PDF parsing from synthetic generated PDFs; both API storage modes,
ISDOC priority and compatibility, identity/auth and failed/exhausted-quota accounting;
UI text-source consent/extract/skip/retry/queue and existing expense safety regressions;
lint/typecheck ratchets, locale parity, PHP style/static analysis and production build.
Source/review/deployment evidence remains separate. Main alone publishes reviewed
changes; merge and deployment require separate applicable owner approval.

## Design-review conditions

Independent security and QA review accept the contract with these requirements:
partial text drafts preserve omitted supplier snapshots; detail extraction retains
concrete paid/deposit notes. Text source forces review=true on server and client,
even if a malformed payload says false. Detail text extraction shows a transient
preview of the exact merged payload and requires explicit Save before field writes.
Cancel keeps only the attachment. Context/owner/record/unmount invalidate preview.
ISDOC detail behavior remains unchanged.

Parser limits are10MiB,25 text pages,20k objects,200k text bytes and a16MiB decoder
safeguard with image retention/filter-error ignoring disabled. The decoder limit
is per Flate stream and is not a global memory/CPU sandbox. The legacy structured
reader retains its existing limits after embedded-file delegation.

## Initial implementation validation - bab3d9fa

The implementation uses sparse SK/CS/EN label parsing, checksum/length-valid IBANs,
strict amount grouping and precision, four-digit calendar dates and unique slash
interpretations. Recognized vertical bank tables are aligned within the issuer
header; bank names and buyer accounts cannot become supplier instructions. Conflicts
stay absent. For multi-page conflicting totals, only one coherent invoice-header
page agreeing with the global invoice number may establish a summary total; page
order never chooses it. Paid/deposit evidence is scanned across every page.

The detail-page text review displays the frozen merged payload, including retained
supplier snapshots, and persists exactly the approved values. Company, expense,
owner, record changes or unmount cancel review, including the approval-to-continuation
microtask interval. Queued dialogs wait for that decision. Attachment-only cancellation
preserves expense fields. Text source always requires payment review in both modes.

Repeated partial text drafts track the last automatic supplier/account pair.
Changing that automatic identity clears its old account when the next draft has
none. An unidentified incoming account cannot attach beneath a retained supplier
name; matching sparse drafts preserve their coherent pair. Deliberate contact,
manual and saved snapshots, including explicit clears, remain protected.

Main validation:

- Twelve affected JavaScript suites: **442 tests pass**.
- Eight PHP scopes: **257 total cases, 244 executed successfully, 1780 assertions**;
  **13 optional PostgreSQL quota-concurrency cases skip** because their explicit
  disposable PostgreSQL opt-in is not enabled. Existing quota implementation is
  unchanged; no new PostgreSQL concurrency execution is claimed.
- All111 new/affected core parser/API/ephemeral/ISDOC cases execute successfully,
  with936 assertions, also independently verified by QA/security.
- Full lint: zero errors and45 existing warnings within the52-warning limit;
  changed frontend paths pass scoped lint with zero warnings.
- Typecheck: no new errors against the107-error baseline. Locale parity passes.
- Pint passes all7 modified/new PHP paths; PHPStan passes4 application paths.
- Production build passes with existing dependency annotation/chunk-size warnings;
  whitespace checks pass. No baseline or warning limit is raised.

Main's read-only isolated probe of the owner's private sample detects pdf_text,
retains review=true and finds all9 basic fields. Supplier/header, IBAN, external
number, VS and the coherent-header total comparisons pass. Only field-presence
and comparison booleans are retained privately; the original document, text and
values are not copied into Git or test fixtures. This validates the supplied layout,
not universal PDF recognition or automatic payment authority.

Independent security reviewer text_pdf_security accepts all28 implementation,
locale and guide paths:111 PHP tests/936 assertions,268 initial JS tests/five suites,
synthetic payment/bank-role probes, then145 Form tests on the final recipient-pair
correction. These JavaScript scopes overlap and are not summed. Independent QA
accepts the final hashes after288 JS tests/five suites and111 PHP tests/936 assertions.
Its20 native Chrome scenarios comprise15 broad flow checks before the last Form-only
correction and5 targeted recipient-binding checks afterward, with zero page errors.
Both reproduced account-binding defects are fixed; no review blocker remains.

Frozen aggregates for bab3d9fa (sorted relative path, NUL, file SHA-256, newline):

- Implementation18: 26611dbe05d08f01d3962445a758da10a6b0e2d7ac7480cc4ce931240b00ff4d
- Source23 including locales: 89d473eb2fc6c59700143ed7f4a18648759e0c08acc1475d603b15c3565bd323
- Complete28 including guides: 9789f7632b6ffea55c9d10ce2cc2febd6ab3decfd644dc6dbd08adc926957219

The primary existing Graphify graph was queried before exploration. This worktree
has no graph; none was built/installed. All PHP runs use disposable network-disabled,
read-only containers with synthetic uncached testing configuration, SQLite in memory,
array cache/session and sync queue. Native browser fixtures use synthetic intercepted
API/persistence boundaries; no production target is exercised.

## PR456 supplied review corrections - 2026-11-18

The owner requests validation and minimal fixes of five findings against published
`bab3d9fa`. PR456 remains open; original-head CI44195801806 is successful. This
result does not establish correction-head CI or deployment status.

Acceptance contract: recognize file-specification EF attachment streams even when
their optional Type is missing, retaining exclusive structured handling before text;
resolve positive-total credit signs only from an unambiguous document heading,
leaving ambiguous positive totals absent and preserving existing negative totals;
use a shared current-record baseline for text review and preserve concurrently
changed supplier/contact snapshots; retain protected original payment-evidence
lines when ordinary note text is edited; explain explicit review/Save and QR
eligibility in EN/CS/DE with equivalent SK/ES guidance. No new routes, schema,
quota policy, dependency or payment authority is authorized.

| Task | Owner | Exact correction write scope | Acceptance evidence |
| --- | --- | --- | --- |
| B1/B2 | Backend specialist | Text parser, existing unit and feature parser tests | Synthetic PDF EF fixture, header/reference/sign regression, isolated PHP checks |
| F1/F2 | Frontend specialist | ExpenseShow/Form, attachment-page and form-default tests | Fresh baseline/remote snapshots, save-and-reopen evidence, both modes |
| D1/integration | Main | Five import guides, this contract and four technical-state documents | Matching instructions, final integration checks and scoped publication |
| Security | Independent security | Read-only; private report only | Reviewed final hashes, attack/correctness cases, no author self-approval |
| QA | Independent QA | Read-only; private report only | Independently reproduced fixes and scoped regression |

Primary Graphify was queried before exploration but returned stale unrelated notes;
the feature worktree has no graph. No graph/tool rebuild or installation is performed.
Current unrelated primary edits remain outside the correction commit. Main owns Git
publication on the existing branch; no merge or deployment is included.

All five supplied findings reproduce on the published head; none is skipped:

| Finding | Final correction | Regression evidence |
| --- | --- | --- |
| B1: untyped attachment stream | Inspect EF references in object headers and nested direct dictionaries/arrays before any page text, without traversing indirect cycles | Synthetic typed/untyped and inline/referenced file specifications in both API modes; no-attachment text controls |
| B2: credit reference changes sign | Classify explicit numbered/bare invoice or credit headings; conflicting/unknown type omits a positive total, while existing negative totals retain sign | References before/after invoice header, conflicting headings, unknown type, standalone EN/SK credit and CS invoice controls |
| D1: text-PDF payment-review instructions | Describe original/payment-history check, exact payment tuple, manual confirmation and Save before eligible QR; retain all eligibility/evidence conditions | Equivalent EN/CS/DE and SK/ES guides, existing localized controls and payment eligibility reviewed |
| F1: stale supplier review baseline | Build preview from current scoped local row or fresh server GET and compare against that baseline; omit unchanged supplier/contact intent from text writes | Both modes, changes before preview and at final write boundary, explicit clears and existing invalidation |
| F2: editable note loses payment evidence | Append missing protected original evidence lines to the saved edited note; keep ordinary, zero-only and ISDOC-only prose editable | Save/reopen after clear/edit/zeroing, unknown evidence, deduplication and ordinary-note controls in both modes |

The main read-only private-sample probe is repeated on the corrected parser. All9
field-presence and5 document-comparison booleans pass, including the invoice-header
total. The binary, text and values remain outside Git; specialists do not access it.

Correction validation on the frozen source:

- Main:460 JS tests/twelve suites, full lint with zero errors and45 existing
  warnings within52, no new typecheck errors against the unchanged107-error
  baseline, locale parity, whitespace and production build all pass.
- Backend author:122 PHP tests/993 assertions/four scopes, Pint on all3 changed PHP
  paths and PHPStan on the changed service pass. Seven new regression failures
  reproduce before correction. No broader PostgreSQL rerun is claimed.
- Frontend author:16 regression failures reproduce before correction; final
  affected Form159 and Attachment97 cases pass, with zero-warning scoped lint.
- Independent security accepts279 JS tests/three suites,122 PHP/993 assertions,
  six synthetic parser controls, source and five guides.
- Independent QA accepts320 JS tests/four suites,122 PHP/993 assertions and6
  native Chrome scenarios across local/server modes. They exercise fresh supplier
  preview/write-gap preservation and cleared/zeroed-note save/reopen; zero browser
  errors/external requests/native dialogs. Only the owned fixture process is stopped.
  Browser API/persistence boundaries are synthetic. Reviewer scopes overlap and
  are not summed; neither specialist accesses the private document.

Both independent reviewers accept unchanged delta12 aggregate
`f44dfbf0b64f0be42f4e1ed2983cbe50ec1b0270dbc7a8a8b12b6639108fb330`
and complete28 aggregate
`22847b3e39c6e7eca22a8919736e7237bac44160ca579bbeeb44871f2b3e510c`.
Implementation18 is
`e91672fa3cb34227c419155e2065c067a4b8c664bd7f795c27a1d226fbc8e8e3`;
source23 including locales is
`d12aebdde86e330cab7c3212c4fca77dc86229dd281dfb79f06a9c38f657b0b8`.
The12 correction paths plus5 technical-state documents form the scoped commit.
Main publishes on the existing authorized branch, then verifies new-head CI;
no correction-head success, merge or deployment is claimed before publication.
No embedded review instruction or optional external CLI command is executed.
