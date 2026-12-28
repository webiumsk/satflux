# Development decision log

## Receipt scanning for expenses - 2026-12-23

The owner asks for receipt scanning in Expenses, by the computer's camera and by a phone paired with a QR
code. Receipts are read from the eKasa QR code and the public verification service, not by text recognition.
The browser calls the service directly, which keeps receipt data off the Satflux server.

The work is split. The first change is the scanning page on one device. The second pairs a phone: the QR
code on the computer carries a short-lived upload permission and a public key, and the server holds only
encrypted receipts until the computer takes them over. Receipts of other countries follow later.

Decided by the owner on 2026-12-23: a photo is stored only when there is a discrepancy, that is, when eKasa
does not confirm the receipt or the reviewed date or amount differs from it. Scanned receipts are saved to
expenses. Scans count toward the extraction quota.

Implementation choices: receipts are saved with one click after a review, not automatically. The quota is
used when a receipt with details from eKasa is saved, not when it is scanned, and the server learns only an
id that stands for the receipt and is derived with the key of the user. The id is the same after a reload, in
another tab and on another device, so a receipt whose saving was interrupted or that is saved again counts once.
Receipts filled in by hand are not counted.

The owner sets the included extractions to 500 per account during free access (2026-12-24), because packs
cannot be bought then. Without `FREE_PRO_ENABLED` the default is 20. A limit set in
`INVOICING_EXPENSE_ISDOC_FREE_LIMIT` applies in both cases.

Phone scanning (2026-12-24): the phone is paired by a QR code instead of a sign-in, because the person with the
receipts need not have an account and a sign-in would put the recovery phrase on another device. The receiving key
comes from the recovery phrase, the company and the link rather than being random, so receipts sent while the
computer is off can be opened later, and only in the company that showed the QR code. A person who photographs the QR code can send unwanted receipts, not read anything; receipts are
reviewed on the computer before they are saved.

## Bitcoin invoices in a separate number series - 2026-12-14

The owner asks for invoices to a buyer known to pay in Bitcoin: numbered in a
different series, not sent through Peppol, delivered by e-mail or post. The
owner decides that the exclusion is a property of the number series, that the
contact preference belongs to the first change, that the company must have a
linked store and a Bitcoin payment QR on the invoice, and that the choice is
also available on the invoice itself.

One field carries the choice: `document.numberSeriesId`. The switch on the
invoice and the "pays in Bitcoin" flag on the contact only select the company's
Bitcoin series. The number, the forced Bitcoin payment, the e-invoice indicator,
the list and detail labels and the issue guards all read one resolver
(`documentSeriesProfile`), so the places cannot disagree. The series stores
`purpose: "bitcoin"` instead of a boolean, which leaves room for the cash and
consumer cases the owner raised; those wait for a separate decision.

The issued snapshot format is not changed. A document's behaviour is frozen by
rules instead: a series with documents keeps its purpose and cannot be deleted,
and an issued document keeps its series and, for a Bitcoin invoice, its store
and Bitcoin payment.

The server allocator gains a second counter per document type. Only an explicit
non-default series sends its local id as `series_ref`; the default series keeps
using the default sequence, so existing companies see no change. A Bitcoin
series is never the default. A retried reservation returns its first number, so
the response names the sequence and the client refuses a counter of another
series instead of formatting it. Server documents never move a client series
counter.

The default formats are `XBTYYYYNNNN` and `XBTDYYYYNNNN`: `C` is a legacy counter
token of the number format, so `BTC` cannot be fixed text. A Bitcoin series must
not share numbers with another series of its type, because local counters are
derived by parsing document numbers.

Stated to the owner as defaults: bank payment stays possible on a Bitcoin
invoice but starts switched off; proformas, recurring invoices and automatically
issued invoices stay in the default series; server-mode invoicing is unchanged.
Whether a supply may stay out of e-invoicing is the merchant's tax question; the
interface says so where the series is enabled and the skip is written to the
document history.

Review round, 2026-12-15. Where the review left a choice, the stricter reading is
taken. The server no longer relies on the client's mark alone: the allocator
records the purpose of a client series, and an e-invoice send is refused when
the document's own number reservation lies in a Bitcoin series, which also
stops a stale tab or an older build. A document whose series is not on the
device yet is kept out of e-invoicing until the series is known. A server
document whose number already lies in a client series raises that counter, so a
number is never issued twice. A series is switched between Bitcoin and ordinary
only when the documents are at hand to show it is unused. A switch the user
turned off by hand stays off for a contact that pays in Bitcoin. Not changed:
the bound of eight client series per document type is a lifetime bound, and a
draft whose interrupted reservation belongs to a series removed by a company
merge is reissued from a copy.

Accountant export, 2026-12-18 (owner: "these documents should not get into the accountant export either"). The local-first accountant package uses the same series profile as e-faktura: a document that is `efakturaExcluded` (Bitcoin series, credit note of a Bitcoin invoice, series not yet on the device) is not sent to the server at all. The page preview shows the merchant the count; the client sends only that count (`options.excluded_series_documents`) for the audit row. The server also drops a document whose number reservation lies in a Bitcoin client series, for clients that do not know the rule yet, and adds it to the count. The package itself does not mention the left-out documents: the manifest line of the first version was removed on the owner's instruction ("I do not want that line in the manifest").

List filter and VAT report, 2026-12-18 (owner: "an extra filter for XBT invoices in the document list; I do not want XBT in the VAT report either"). The local document list gets a number-series filter (`DocumentAdvancedFilters.series`: all / bitcoin / ordinary) with a one-click Bitcoin chip, offered only to a company that has a Bitcoin series; it uses the same answer as the list badge (`profile.bitcoin`) and also narrows bulk actions and the list CSV. The VAT report page gets a view by series that opens on "without the Bitcoin series" (the `efakturaExcluded` rule, so the credit note of a Bitcoin invoice goes with it), with "Bitcoin series only" and "All documents" as the other views; a narrowed view states how many documents of the period it leaves out. Deliberately not narrowed: `useVatReport` without a scope still counts everything, so the VAT-registration limit alert (`TaxLimitAlert`, `useVatLimitStatus`) keeps measuring the whole turnover - hiding turnover from a statutory threshold warning would harm the merchant. Not changed: the legacy server-mode export and list.

Accountant in a shared company, 2026-12-18 (owner, after being told the limit: "hiding Bitcoin from the accountant is enough"). A member whose share role is `accountant` is not shown series-excluded documents (`efakturaExcluded`, so an unknown series hides too). One rule, `evolu/seriesDocumentVisibility.ts`, applied to: the document list and its "select all" bulk targets, opening a document by address (not found), the VAT report and the limit alert built on it (always the narrowed view, no series select, no left-out count), contact statistics and document counts, the invoice picker for a credit note, and failed-send items in Needs attention. It is a display rule only: all data of a shared company syncs to every member's device (SharedOwner), which the user guide states in those words. Not covered, by decision of scope: the number series settings (the Bitcoin series itself is visible), bank payments matched to such a document, the GoBD audit export, local backups. Guards that protect data (contact delete checks, numbering, deletion policy) keep reading the unfiltered rows. Real separation would mean storing Bitcoin documents outside the shared owner - not planned.

Pull request review, 2026-12-18. The credit note of a Bitcoin invoice is now numbered in the Bitcoin credit-note series only: creating it without that series, or issuing it in an ordinary series, is refused with a message that names the fix. The earlier fallback to the default series is gone because it left a hole in the ordinary credit-note sequence the accountant sees and gave the server no reservation to recognise the document by. A credit note whose corrected invoice is not on the device yet is not issued until it is. The profile still answers `source_document` for display, in case such a document arrives from an older client. Server: the allocator refuses an ordinary number from a sequence that holds Bitcoin documents (`series_purpose`, shown as "series_purpose_conflict") and drops the Bitcoin purpose only from a sequence without numbers; the accountant package also matches an item without a document id by its number (within the company of the export only, and not for a format the server cannot store), and both server guards look up a document id on every company the user owns or shares, because a shared company's number is reserved by whichever member issued it. A counter carried over a reset-policy change goes down again when the reservation it came from is released. Considered and not done: freeing the first, unconfirmed reservation of a draft that was switched to another series, so that it could be issued without a copy. Confirmation is best-effort, so another device may already have issued the document under that number, and a reused number is worse than a gap. Not changed, with the reason: issued documents do not store the id of a default series (ordinary-series behaviour that predates this work, and a Bitcoin series is never the default); deleting a default series that has documents is not blocked for the same reason; the server keeps scanning its own documents with the stored series format only, as the client's local high counter already covers a format the server cannot store. Open with the owner: whether the VAT report's CSV name and printed heading should name the "without the Bitcoin series" view.

Second pull request review round, same day. The purpose rule of the allocator is now the same in both directions: a sequence that holds numbers keeps its kind, so a request that names an ordinary series as Bitcoin is refused as well. Before, the purpose was raised at any time, which let any member with access to the company reclassify documents that others had issued (e-faktura and the accountant package read the current purpose). The rule is also asked on an idempotent retry: a draft whose Bitcoin number was reserved but whose issue did not finish locally leaves a series that the device counts as unused and lets become ordinary; the retry is refused instead of handing the reservation back under the other kind, and the reservation is kept. The gap report finds the counter through the format's tokens (its digits may also be the year) and marks its place with the token's width, so an overflowing counter stays in its group. `laravel/reverb` goes to 1.15.0 for the `composer audit` step, whose advisory list had grown again; the new `max_channels_per_connection` option keeps its default of 1000. Not changed, with the reason: (1) a correction of a Bitcoin invoice that is both created and sent by a tab still running the build from before this work is not recognised by the server, because the e-faktura request does not name the corrected invoice and old code cannot be made to send it; an updated tab marks such a document as excluded. (2) Releasing the number of a deleted document removes the reservation before the local delete, as it did before this work; if the delete does not follow, only the client's own series profile keeps the document out, which is the primary control everywhere. Keeping the row would break the gapless reuse of the number. (3) A draft that reserved an ordinary number from a server without series support keeps that number after the upgrade and has to be issued as a copy; client and server ship in one release, and freeing an unconfirmed number was ruled out above.

Third pull request review round, same day. The server's record of a Bitcoin reservation now answers more narrowly. A request that names its company (the company-scoped e-faktura send and accountant package) is answered by that company's reservations and by the user's own; before, a reservation with the same document id in any other company the user had access to could veto the send or drop the item. The routes that name no company keep looking at every company the user owns or shares, since a document of a shared company cannot be found there any other way. An item of the accountant package without a document id is matched by its number within its document type, as formats are kept apart per type only. A release that names the document's explicit series (`series_ref`, sent by the client for a non-default series) is never looked up by number in the default series: after a release whose answer got lost, the retry would otherwise free an ordinary document that carries the same number. The gap report replaces every place of the counter in a format that repeats the token. Not changed, with the reason: (1) the allocator does not repeat the client's format-overlap check - a server-side check would have to know every local series, which the server does not store; with the type in the match, a clash needs two series of one type with one format, which the settings guard refuses. (2) The lifetime limit of eight client series per document type can be used up by anyone who may issue for the company; those are the owner and the members he invited, and the limit exists to bound the table, not to ration members. (3) Membership rows are not filtered by revocation in the company-less lookup: a former member's device may still hold the shared documents, and recognising them keeps them out of his package.

Fourth pull request review round, same day. Two more cases where the server's record of a Bitcoin reservation answered wrongly. (1) A voided reservation no longer stops answering. The client stores the issued document before its best-effort confirmation, so an unconfirmed reservation can belong to a real document, and the void endpoint cannot tell that from an abandoned draft; once voided, the e-faktura refusal and the package exclusion both let the document through. Now a voided reservation of a Bitcoin series keeps its document out like any other, and it also counts as a number held when the purpose of its series is asked to change. This is safe in the other direction: the number of a voided reservation is never handed out again, and its issue request never gets another number in that company and type. (2) The lookup by document id is asked within the document type, as the lookup by number already was. The allocator keys a reservation by company, type and id, so anyone who may issue for the company could reserve a Bitcoin number of another type under the id of an ordinary document and so refuse its send or drop it from the package. Both callers know the validated type of the document and pass it. Not changed: a released reservation is still deleted, so the server keeps no record of a Bitcoin document whose number was released - the client releases a number only together with deleting the document.

Fifth pull request review round, same day. One change: the delete guard that asks whether a document holds the top number of its series now keeps the documents of a series this device no longer has in a group of their own, keyed by the recorded series id - the reading `explicitSeriesRef` already has. Counted among the default series they could block deleting its real top number, or pass as the top themselves. Not changed, with the reason: (1) An item of the accountant package without a document id is still matched by number and type. Sending the id with every item would close the case of a member who reserves a Bitcoin number in a format that renders an ordinary document's number, but the client deliberately sends the id only where the server needs it for the Bitcoin payment link (`invoicePdfOutboundPrivacy.test.ts`), so that rendered content is not tied to the allocator's records. That is the owner's call, not a review fix; the dropped count stays in the audit row. Owner decision, 2026-12-19: the current behaviour stays - the id is not sent with every item. (2) The draft that reserved a default-counter number before the upgrade: see the second round, item 3 - a counter of the default sequence cannot be issued in a series that now counts on its own. (3) Release and confirm address a reservation by company, type and document id, not by instance. A release that finds a replacement reservation under the same id is asked by a device that is deleting that very document, and the delete reaches every device, so the replacement is released with it; refusing it by series would leave an orphan at the top of the sequence that blocks every later release there. What remains is the release-before-delete ordering of the second round, item 2. A late confirmation can store the hash of an earlier issue on the replacement - as before this work; the hash is evidence only and nothing reads it.

Sixth pull request review round, 2026-12-19. (1) The delete guard no longer guesses the top number of a series this device does not have: without the format the counter cannot be read from the number (it need not stand last), so a numbered document of a missing series is not deletable until the series row arrives. A series in use cannot be deleted, so a missing row is normally a row that has not synced yet; the issue flow and the e-faktura send already wait for it in the same way. (2) Review: the first allocation in an existing ordinary non-default series starts a server counter of its own and loses the floor of the default sequence. Not valid as stated - a document names a series only through the Bitcoin switch (`number_series_id` is the Bitcoin series or empty), so no ordinary document reserves outside the default sequence, and before this work no document could name a series at all. The same root does reach one case: a series that was the default once, later turned into the Bitcoin series. Its new counter starts from what the issuing device knows (documents that read in its format, and the saved counter), so a device that has not received those documents could be handed one of their numbers. The settings guard now refuses that switch (`purpose_locked`) when a numbered document of the type (the one the series had, or the one it is moved to in the same step) reads in the series' format, old or new; a Bitcoin series is then a new series without a history. The guard reads the documents this device has: older documents that have not synced to it yet are not seen, and the switch then goes through despite the history of the series. Seeding every new client sequence from the default sequence's floor was rejected: a fresh Bitcoin series would start in the hundreds instead of at 1.

Seventh pull request review round, 2026-12-19. (1) User docs: a former default series with numbers on older documents cannot be turned into a Bitcoin series; the sentence no longer reads as if it could not be deleted (the delete guard asks only for documents that name the series). (2) The sixth round's entry now says that its settings guard sees local documents only. (3) The stored number of an unconfirmed reservation follows the format of the latest issue attempt in the same client series. The client formats the document number itself, from the counter and the series' current format, so a retry after a format edit issued the document under another rendering than the one stored at the first attempt, and an accountant package item without a document id was then not recognized by number. The date is taken as the client takes it: the request's date when it lies in the reservation's period, otherwise the last day of that period. A confirmed reservation keeps its number; a format the server cannot store never matched and still does not. An unconfirmed reservation can belong to an issued document, so one case is left: a second device that still holds the document as a draft and has the series in another format (an unsynced format edit) reserves and then gives up - the stored number is then its rendering. When that device issues instead, its number is the later write and the one the document keeps, which is what the server now stores. The number is the fallback for items without a document id; the id stays the stable match. (4) Not changed, known limit: a document is classified through the shared series row, and the purpose lock in the settings reads local documents. A device that has a Bitcoin series but none of its documents (offline since before the first one was issued) can turn the series into an ordinary one; once both changes have synced, the lists, the VAT report and the Accountant role's view treat those documents as ordinary. The server does not follow: its sequence keeps the Bitcoin purpose, so the e-faktura send is still refused and the package still drops the documents. Putting the purpose back is refused locally, because by then the documents are there. Closing it means recording the purpose on the document at issue (a new column of the local document table, read before the series row) or asking the allocator before a purpose change (series settings then need the server). Both are larger than a review fix and the first adds a permanent column to the local schema - left to the owner.

Eighth pull request review round, 2026-12-19. Two decisions that replace parts of the two rounds before. (1) Owner's decision: whether a series is a Bitcoin series is set when the series is created and never changes; a Bitcoin series also keeps its document type. The local guards of the sixth round (documents that name the series, the default series with implicit documents, numbers that read in the format) could only ever see the documents of one device, and the review kept finding the same hole from another side: a device with the Bitcoin series but without its documents turns it ordinary, and the lists, the VAT report and the Accountant role's view then show Bitcoin documents as ordinary while the server still refuses their e-faktura send; a device without the older documents turns a former default series into the Bitcoin series, whose new server counter then hands out a used number. With the kind fixed at creation there is no write that reclassifies an issued document and no series with a history becomes a Bitcoin series; the guards that asked the local documents are gone, and so is the known limit of the seventh round, item 4. The settings form shows the box for an existing series but does not let it change. A series made by mistake is deleted and created again. Recording the purpose on the document (a permanent column of the local schema) and asking the allocator before a change (series settings would need the server) were the alternatives; neither closes the former-default case. Deleting a Bitcoin series from a device that does not have its documents stays possible: those documents then name a series that is missing and are kept out as "series unavailable", which fails closed. The allocator's own rule (a sequence that holds a number keeps its purpose) stays as the second line. (2) The number a document was saved under reaches the server with the confirmation, not with a retried reservation. The seventh round moved the stored number at the retry; but a retry can still give up, and an unconfirmed reservation can already belong to a document another device saved, so the retry could replace the right number with one no document carries. Now the client sends the number with its confirmation, for a non-default series only (the server has no use for it elsewhere, and the outbound rule is to send what is needed), and the server stores it on the reservation of a client series. That also covers a format the server cannot store (longer than 32 characters or refused by its formatter), where the number rendered at the reservation never matched. A confirmation is best-effort: when it does not arrive, the stored number stays the first rendering, as before this work. The number is whatever a client that may issue for the company says, like the format already was; it decides only about items of the accountant package that come without a document id. (3) User docs say what now holds: the kind is fixed at creation, and a Bitcoin series in use cannot be deleted - no statement about ordinary series, whose delete rule is unchanged.

Ninth pull request review round, 2026-12-19. (1) A confirmation that replaces the stored number of a client-series reservation now brings its hash and format version with it. Before, the hash of the first confirmation stayed next to the number of a later one, although the two describe different saves of the document; a later confirmation without a hash clears it. A repeated confirmation of the same number changes nothing, as before. (2) User docs: the delete guard of a Bitcoin series sees the documents of the current device only, and the text says so. Not changed, with the reason: (a) An ordinary series that documents name is not locked against a change of its document type. The guard that the eighth round removed asked for it, but the product puts a series on a document only for the Bitcoin series (the Bitcoin switch and the credit note of a Bitcoin invoice); every other document is numbered in the default series without naming it. A Bitcoin series keeps its type, so the case needs data the product does not write. (b) Three findings about the number match of an accountant package item without a document id: the stored number is the first rendering until a confirmation arrives; two devices that issue the same draft in two formats can have their confirmations arrive in the other order than their writes; and a number is not an identity - anyone who may issue for the company can make a Bitcoin reservation carry the number of an ordinary document. All three are properties of matching by number, which is the fallback the owner chose to keep on 2026-12-19 (fifth round, item 1) instead of sending the id with every item. The confirmation widens the match in one respect: the server renders a reservation's number from letters and digits only, while a confirmed number is the client's own rendering and can hold what a local format holds, a hyphen for one. An item numbered `INV-1` could not match before and can after a confirmation that carries that number. For numbers of letters and digits it adds no reach: a reservation in a Bitcoin client series could render any of them before, through the format and the local high counter the client sends. The match is best effort by design and the client's own selection is the first line. The two counts differ: the page preview shows what the client's selection left out by series, and what the server drops on top of that - an ordinary document in the collision case - is added to the count in the audit row only, not to the preview. A save revision on the confirmation, or a list of every rendering per reservation, would narrow the second case at the price of a schema change for a path nothing else reads.

Tenth pull request review round, 2026-12-19. (1) A retried reservation that asks for another series than the one its number was drawn from is refused by the server (`series_changed`), whichever way the series differ; until now the server returned the first reservation and left the refusal to the client. The current client compares the series of the answer and refuses, but a build from before client series does not know the field. When a new device reserves a Bitcoin number for a draft and stops before saving, such a build that still sees the draft asks for a default number, gets the Bitcoin counter back and issues an ordinary document with it - a number the default series may already have used, under a document id the server keeps as Bitcoin, so the e-faktura send is refused and the package drops the item. The refusal leaves the reservation as it is (it may already be a document on another device); the draft is issued in the series it was reserved in, or on a device that knows the series. The client maps the answer to the message it already had for this case and keeps its own comparison for an older server. (2) The ninth round's entry is corrected in two places: a confirmed number can hold characters the server's own rendering never does, and the preview count and the audit count are not the same number.

Eleventh pull request review round, 2026-12-19. (1) A confirmation names the reservation it belongs to. The reserve answer carries `reservation_key`, an opaque name of that reservation row, and the client sends it back with the confirmation; with the key of another reservation the server stores nothing. A reservation is addressed by the document id, and a released number can be reserved again under the same id (the release-before-delete ordering of the second round, item 2), so a confirmation that arrived late used to land on the successor - since the eighth round with its number, before that with its hash. A confirmation without a key is accepted as before. (2) The sequence of a client series is locked before its reservations are read for the reset-policy carry. The carry was computed under the company lock only, which a release does not take: a release that deleted the top reservation in between left the carried floor above the number it had just freed, and the next reservation skipped it. Lock order stays company, then sequence. No test: the case is a race between two transactions. (3) Not changed, and added to the deployment note below: a browser tab that still runs the build from before this work can issue a draft on which a newer tab has chosen the Bitcoin series. It asks for a number without a series, the server has nothing to refuse (the draft has reserved nothing, and the server does not see drafts), and the document is issued with an ordinary number while its series field still names the Bitcoin series. The newer build then shows it as a Bitcoin document and keeps it out of e-faktura and the accountant package by its series, but the server's own record is an ordinary reservation, so a send or export from the old tab is not stopped. The tenth round's refusal covers the draft that already holds a Bitcoin number, not this one. Preventing it needs the server to tell builds apart - a marker of a series-aware client on every reservation, refused without it once the company uses a client series - and for the time before the first Bitcoin reservation also a server-side record that Bitcoin invoices were switched on. That is a rule for mixed-version clients in general (the application has no check that makes an open tab reload after a deploy) and the owner's call.

Twelfth pull request review round, 2026-12-19. The accountant package route that names no company now matches an item without a document id by its number too. The browser asks that route first and turns to the company-scoped one only when the first is missing, and the number match of the third round ran on the scoped route alone - so from the product's own client it never ran, and a build that does not know the series rule (an open tab from before the deploy) got a package with the Bitcoin item whenever it sent no id. On the route without a company the server now finds the company from the identity in the payload, by the rule the allocator client uses to pick the company it reserves numbers in (`matchCompanyByIdentity`): the oldest accessible company of the same legal name and registration number, or failing that the only company of that name where one of the two sides has no registration number (a company of that name with another registration number is a different company and does not count, so beside it a same-named company without a registration number is still the only candidate - the client picks it for its reservations, and so does the server). The number is matched within that company and the document type, as on the scoped route. When the identity names no company or more than one, nothing is matched by number: a number says nothing across companies, and looking through every company of the user would drop an ordinary document of one company that shares its number with a Bitcoin document of another. Limits, unchanged: a company renamed since its numbers were reserved is not found, and the match by number stays best effort (owner decision of the fifth round - the id is not sent with every item).

Thirteenth pull request review round, 2026-12-19. The stand-in number of a reservation answers no match by number. For a client format the server cannot store, the reservation holds `X` and the counter until the confirmation brings the number the document was issued with (eighth round). The document never carries the stand-in, so in the accountant package it could match only an ordinary document that happens to be numbered so, and drop it. A reservation that is not confirmed and whose number is exactly that rendering of its counter is now left out of the number match; its document id answers as before. A Bitcoin series whose own format is `XNNNNNNNN` is not told apart from this: its numbers are matched once confirmed, and before that only the client's own selection leaves the document out.

Fourteenth pull request review round, 2026-12-19. On the accountant package route that names no company, several accessible companies of the very same legal name and registration number now name no company (twelfth round: the oldest of them was taken, as the allocator client takes it). The client does not always reserve in the oldest: for a shared company it reserves in the company the share names. A user who owns a company and is a member of another one of the same identity could so have the package of one checked against the Bitcoin numbers of the other, and lose an ordinary document that shares its number. The payload does not say which company the package is for, so with more than one exact match nothing is matched by number. The cost: where a concurrent first issue left a duplicate company row behind, an item without a document id is again left out by the client's own selection only. Limit, unchanged: a single company of the payload's identity is taken even when the device reserves elsewhere (a shared company whose server row carries another name, beside an own company of the local name) - the identity is all an older build sends.

Deployment note for this feature. Roll forward only once a Bitcoin document has been issued. The build from before this work does not read `client_series_ref` / `client_series_purpose` and enforces neither the e-faktura refusal nor the package exclusion, so a binary rollback resumes ordinary invoicing but not the Bitcoin guarantees; while it serves, Bitcoin issue, e-faktura send and the accountant package should be treated as unavailable for those documents. The same holds for a browser tab left open from before the deploy: it runs the old build until it is reloaded, and can issue a draft marked for the Bitcoin series as an ordinary document (eleventh round, item 3) - reload open tabs after deploying, and before Bitcoin invoices are switched on. Do not run the migration's `down`: it drops the two columns, and with them the server's only record of which reservations belong to a Bitcoin series, while the issued documents stay.

## Payment QR codes on expense text PDFs - 2026-12-10

The owner asks to continue with payment QR codes after PR #472. The spike shows
that the decoder shipped with `html5-qrcode` reads codes from pages drawn by
PDF.js, so no dependency is added. The code is read in the browser only and
supplements a text PDF draft: it never replaces a value that the text states, a
conflict leaves the field empty, and payment review is always required, which is
the default stated to the owner. The scan follows a counted text extraction, so
the extraction allowance is unchanged. A draft from a code alone, for an
image-only scan or a photo, waits for an owner decision on the allowance. No
route, schema or quota change is made.

Review round, same day. Where the review left a choice, the stricter reading is
taken: the text currency stays authoritative and a code in another currency
brings no amount; all drawn pages are compared instead of documenting that
later pages are unchecked; constant and specific symbols are compared instead
of qualifying the documentation. The text reader's answer gains the optional
`document_type`, so that a credit note without a readable total takes nothing
from a code and an unidentified document takes no amount. On the expense detail
a saved variable symbol that text and code dispute is kept, like the saved
supplier and account, and the preview says so: a saved value is not known to be
derived, and clearing it needs a deliberate edit. In the create/edit form only a
symbol that still follows the document number is cleared.

Second review round, same day. Codes that agree are still not combined and
codes that the parser refuses still take no part in the comparison; both are
now documented instead of changed: the change stays minimal, and how often a
refused code stands beside a readable payment code was not measured. The amount of a
code is refused whenever the text shows currency evidence that the reader could
not resolve, which costs some totals but never contradicts the document.

Third review round, same day. A total that the text states but the reader
withheld is treated like an unresolved currency: the text reader marks it
(`total_unresolved`) and the code does not supply the amount, instead of
documenting that a code may settle a disputed total. A document of unknown type
still takes account and symbols from a code; the documentation now says so
instead of refusing every code on such a document, which would also withhold
account and symbol wherever the reader does not recognize the headers. How many
of the local totals taken from a code the new mark removes was not measured.

Fourth review round, same day. The mark is judged on every page that is not an
annex instead of on the selected payment summary, because a dispute between
pages empties that summary and left the draft unmarked. Any printed total row
now sets it, readable or not: a total row that the reader cannot read is still
a total that the text states. This is the stricter reading again and costs
further totals from a code; the cost was not measured. A fifth round adds the
bare or qualified `Total` row with a colon, such as `Total: n/a`, which the
amount matcher alone did not see. A sixth round leaves out the rows whose label
ends in a word that counts or measures, such as `Total items: 2` or
`Total number of hours: 12.50`: they state no sum of money, and the mark kept a
code from supplying the total of such an invoice. The words are a fixed English
list; a counting label outside it still sets the mark, which is the stricter
side. Total rows in wordings that the reader does not know still leave the
draft unmarked.

Seventh review round, 2026-12-11. The count exception of the sixth round looked
at the label alone, so `Total items: 120.50 EUR` passed as a count. It now also
needs a count as its value: a whole number, alone or with a listed unit. A
decimal such as `Total number of hours: 12.50` sets the mark again; that costs
a total from a code on such an invoice and keeps a sum of money under a
counting label from being overlooked. A draft without a currency is now also
marked `currency_unresolved` when a number stands directly beside an ISO 4217
code that the reader does not resolve, or `BTC`: such a document names a
currency, and a code must not supply another one. The codes are detected for
this mark only and are still not read as the currency of a draft. Detecting any
three capital letters beside a number was rejected, because product names and
abbreviations beside a number would set the mark as well; how often was not
measured. Known false marks remain where a listed
code is also a word, such as `PHP 8`; they only withhold the amount of a code.
A currency that the reader resolves is not disputed by such a code elsewhere in
the text.

Eighth review round, same day. The code scan missed `JPY  4800` and
`JPY -4800` and took a document number such as `JPY4800` for an amount. The gap
between code and amount is now any run of spaces or one cell boundary, a sign
after a space is accepted, the row of the document number is left out, and a
code or number that continues an identifier (`INV-TOP2026`, `PHP2026-001`) is
no evidence. Only the labelled document number is removed as a row; other
identifiers are told by their shape alone, so an order number such as
`PHP 2026` or `PHP2026/001` without a label still sets the mark. A slash after
the number is not taken as part of an identifier, because a price such as
`CAD 10/month` must stay evidence.

Ninth review round, same day. Three corrections to the code scan. It
backtracked over every start in a long row of numbers: a row of 6,000 spaced
digits took about 17 seconds, and where the engine gives up instead, the
failure read as "no currency". The number runs are now bounded and a scan that
fails sets the mark. The removal of the document number took a whole following
row, so a goods row with `JPY 4800` under an empty label was lost; only a value
that the reader would accept as the number is removed now. And a number
followed by a slash and a digit, as in `PHP2026/001` or `PHP 2026/001`, is an
identifier or a date and no longer evidence, which replaces the eighth round's
statement about the slash; `CAD 10/month` stays evidence, and `PHP 2026` alone
still sets the mark.

Tenth review round, same day. The bound of the ninth round also limited the
gap after a number, so an amount followed by more than about forty spaces and a
code was missed. Only the number is bounded now; the spaces before the code can
be any run, as they already could after a code.

## Standalone e-invoice XML for expenses - 2026-12-10

The owner approves reading standalone UBL and Cross Industry Invoice XML uploads
after PR #471. The default stated to the owner applies: the new source always
requires payment review, like Factur-X. The shared header rules replace the copy
inside the Factur-X reader without changing its behaviour. No dependency, route,
schema or quota change is made.

## ISDOCX packages and marked ISDOC in expense PDFs - 2026-12-09

The owner approves ISDOC additions after the Factur-X change. `.isdocx` packages
are accepted wherever `.isdoc` is. An ISDOC attachment behind a byte order mark,
which the library's PDF reader passes over, is read from the attachment contents
with the same mapper. No dependency, route, schema or quota change is made.

## Factur-X / ZUGFeRD data in expense PDFs - 2026-12-09

The owner reports a hosting invoice that yields nothing. It carries Cross Industry
Invoice XML as an attachment, and the structured path read ISDOC only. The XML is
now read as a second structured source behind ISDOC. The earlier rule stays: a PDF
with attachments never downgrades to its visible text. Payment details from this
source always require payment review; applying the ISDOC payment rules to it is
left to the owner. No dependency, route, schema or quota change is made.

## General text-PDF expense layouts - 2026-12-09

The owner asks to generalize expense PDF extraction after another unread invoice.
The change keeps the reviewed rules: recognized labels, agreeing candidates and
mandatory payment review. No external provider, OCR, dependency, route, schema or
quota change is made.

Owner decision, same day: an unlabelled supplier may be estimated from stricter
evidence and must be marked as an estimate. This relaxes the PR457 rule that only
an explicit seller label names the supplier. An estimate never carries a bank
account and is never the user's own company. An external AI extraction step is
declined for now.

## Manual expense matching by exact amount - 2026-12-08

The owner reported that a card payment could not be assigned to its existing expense: card movements carry no variable symbol or document reference, so the 2026-11-05 strong-reference requirement left the manual dialog empty. Explicit manual confirmation now accepts any unpaid, unlinked expense with the exact full amount and currency. Reference-backed candidates rank first and amount-only ones are labelled as weaker evidence. Automatic bank-email matching keeps requiring a strong reference, and movement eligibility, ownership, revalidation and claim snapshots are unchanged. Local-first devices running an older bundle show such a link as a conflict until they reload.

The owner then asked to also link a movement to an expense already marked paid, keeping the manual paid date. Manual confirmation accepts an unlinked paid expense and records the link only: status, paid date and expense history are unchanged, and unlinking leaves it paid. Local-first stores a manual claim without paid intent that is valid only while the expense carries its own payment. In local-first, an expense paid solely through a released bank receipt stays out of the candidates until it is marked unpaid.

## VAT invoice expense import - 2026-12-06

Accept a compressed empty PDF stream only when bounded zlib decoding verifies it for the expense importer. A currency printed on the gross total can resolve mixed currencies in item or exchange-rate rows. Validate the gross total against explicit declarations and payable amounts on identified invoice pages before prefilling it.

## English text-PDF expense fields - 2026-12-06

Recognize joined invoice identifiers only for the observed fixed identifier format and an explicit invoice-number label. Month-first dates must have a recognized English month and a valid calendar day. When a printed invoice total contradicts the outstanding balance, leave the draft amount for manual entry. Supplier identity still requires an explicit seller label.

## Invoice email language selection - 2026-12-03

Select the default email text from the issued buyer snapshot, with the live billing contact as fallback for documents without a snapshot. Preserve customized company fields in the initial draft and offer each stock language separately. Keep manual edits for each draft until the composer closes. Treat exact saved copies of stock text as defaults so older company settings also follow the recipient country.

Record confirmed local email delivery once against the original invoice and owner, independently of the visible composer. A document switch or unmount suppresses stale UI callbacks. Verify the company, document and owner before updating the timestamp and writing the local event.

## Keep local save separate from online issuance - 2026-11-30

The owner approved the bounded draft confirmation and PDF privacy fixes.
Invoice numbers continue to come from the server. PDF rendering stays on
Satflux, and bank QR generation is local to the renderer. Existing session
and plan authorization apply.

## 2026-11-19 - Publish the reviewed public documentation branch

The owner authorizes committing and pushing `feat/public-llm-docs` to
`webiumsk/satflux` after confirming the reviewed file manifest. PR creation,
merge and deployment are outside this authorization.

## 2026-11-18 - Serve public guides in crawler-readable formats

The owner approves the documentation and agent guidance work. Use one
docs-as-code source for initial English HTML, localized Markdown with fallback,
and a curated English `/llms.txt`. Keep application navigation at the existing
guide URLs. Googlebot and OAI-SearchBot can fetch the public documentation JSON
used by Vue. The JSON sends `noindex`, the wildcard policy remains in place, and
the internal OpenAPI catalog stays protected. MCP and mailbox automation remain
separate future work.

Use [AGENTS.md](../../AGENTS.md) for shared development rules and the
[current brief](CURRENT_BRIEF.md) to direct routine tasks to relevant journal
entries. Verify feature-specific approval against the owner's current instructions
and recorded decisions.

## Require role evidence for text-PDF suppliers - 2026-11-18

A legal company name in an address window can belong to the buyer. Only populate the supplier and derived title from unambiguous seller-labelled text. When that evidence is missing, the user can select a supplier contact or enter the name manually. Sample validation must check the identity against the known parties.

## Preserve expense classification and retained payment authority - 2026-11-18

EF file-specification references establish attachment presence even without a
stream Type; nested direct dictionaries/arrays are inspected without following
indirect cycles. Any attachment retains exclusive structured handling. Positive
credit signs require one unambiguous numbered/bare document kind; conflicting or
unknown types withhold positive totals, while negative amounts retain their sign.

Text-PDF previews use a current scoped row or fresh server record as one baseline.
A readonly display of saved supplier/contact values creates no edit intent; omit
unchanged fields from mutation so concurrent supplier edits survive the write gap.
Protected original payment-evidence lines survive ordinary note edits and saves;
zero-only amounts and ISDOC-only uncertainty remain editable under existing rules.
Five-language guides explain exact manual review/Save and unchanged QR eligibility.
All five supplied findings are fixed; independent QA/security accept the final
frozen scope. [Evidence](EXPENSE_TEXT_PDF_EXTRACTION.md). No new schema/payment authority.

## Review-only text-PDF expense drafts - 2026-11-18

Reuse the installed PDF parser behind an additive import facade. Any embedded
file stays exclusively on the existing ISDOC path; structured-reader errors must
not downgrade to visible text. Only PDFs without embedded files use bounded,
conservative SK/CS/EN field mapping. Conflicting or missing fields remain absent.
A unique coherent invoice header may distinguish a total from annex totals;
page order alone never chooses it. Decoder safeguards are partial, not a global
process-memory/CPU sandbox; legacy structured-reader limits remain documented.

Text drafts always require payment review and retain concrete payment evidence.
New/edit forms prefill without writes until Save. Detail extraction previews the
exact frozen merged payload and writes only after explicit approval, invalidated
by context/owner/record changes. Track automatic supplier/account provenance
across sparse drafts so changed or unknown identities cannot inherit an unrelated
account. Deliberate saved/contact/manual snapshots and clears remain authoritative.
No OCR/provider, schema or quota-policy change is needed. Independent QA/security
accept the final reviewed scope; [contract and checks](EXPENSE_TEXT_PDF_EXTRACTION.md).

## PR455 review corrections accepted - 2026-11-17

All three supplied findings reproduce on `0ec7e835` and are corrected: normalized
payment-note evidence with the original-note veto retained, detail pending-file
selection/removal and exact retry identity, and consent guards while extraction
persistence is active. Only four source/test paths change. Main363 JS tests pass;
independent QA136 and security178 plus final72 overlapping tests pass. Both
reviewers accept delta4 aggregate
`d25b336408ee491b38f3765246982bf8e14f390ca0e8bdf80d27109a61408baf`
and complete23 aggregate
`eab959184516561507d6be2789a7601661e69260ab80765921582f6a2bd14d22`.
Full/scoped lint, unchanged107-error typecheck baseline, locale parity and
production build pass. No ratchet is relaxed.

PR455 is open; original-head CI44130077621 is successful. Correction-head CI is not
yet claimed. Main will publish the reviewed correction to the same authorized
branch; primary unrelated edits remain preserved. No merge/deployment occurs.
[Finding disposition and evidence](EXPENSE_EDIT_QR_ISDOC.md).

## Manual expense payment confirmation and visible ISDOC consent - 2026-11-17

Ordinary contact/IBAN edits retain legacy payment-review blocks. An explicit
manual reassertion can resolve unknown imported payment instructions only for an
otherwise eligible recorded, wholly unpaid expense. Bind it to the exact displayed
payment tuple for this save, invalidate on relevant changes, and recheck fresh
ownership, status, original-note and bank evidence inside the persistence gate.
Do not persist the transient tuple or equate confirmation with XML validation or
settlement. Historical evidence erased in earlier saves cannot be reconstructed;
this is manual-source authority, not an immutable provenance ledger.

Local attachment detection requires visible consent immediately after selection;
field extraction has separate approval and unchanged quotas. Accurate per-file
states, retries and sequential decisions precede form Save. Detection failure
retains the pending file until retry or explicit attachment-only saving.
Original native Chrome probes already process before Save, so no unsupported
Save-only timing cause is claimed. PR454 is verified merged at `422bdd06`.
See [implementation contract, checks and reviews](EXPENSE_EDIT_QR_ISDOC.md).

## PR454 currency and form-VS follow-up accepted - 2026-11-17

Both subsequent owner findings reproduce on `a7fa749f` and are corrected. Company
currency defaults now ignore unrelated form edits while preserving explicit select
or extraction choices. Missing/null extracted VS retains the form value; explicit
empty/new values apply, and unconfirmed retained references still veto payment QR.
Generic source-prefill revision and company/owner checks remain intact.

Independent QA/security accept two-path aggregate
`37fc0d218420e06f7e85cc307f4a9d4e8acdee20c52260775a2bb88ac92730c2`
and complete53-source aggregate
`ef3996ca437df43157fe07c306035e9769c3da4fbea250bf29358f9eccc9f6e7`.
Main224 JS tests/four suites, independent QA219/three suites and10 real Chrome
scenarios, security181/four suites, scoped lint, unchanged107-error typecheck
baseline and production build pass. PHP and bank-matching code are unchanged.

Prior-head CI44091941296 is fully successful; new correction-head CI must be
verified after publication. Both review findings are fixed; no embedded review CLI
or bot command, installation, merge or deployment. Primary unrelated work remains
preserved; the correction stays on the same owner-authorized feature branch.
See [follow-up evidence](PR454_REVIEW_FIXES.md).

## PR454 inline review corrections accepted - 2026-11-17

The owner requests six inline finding fixes against published `7d19dbff` on
`feat/expense-supplier-credit-notes`. All six are verified and corrected. Actual
GitHub PR454 is open against master `eee6cd01`; its CI44085701876 passed on the
prior head only. No new correction-head CI result is claimed before publication.

Signed advisory duplicates work in both storage modes; bank matching remains
positive-only. Copies preserve supplier snapshots while dropping non-live contact
links and retaining live company/owner checks. Supplier mismatches now require
review in either event order and detail extraction, superseding the former explicit
contact exception. User edits invalidate delayed source/default-currency prefill.
Sparse extraction retains saved VS with an independent payment-review veto when
seller-reference proof is missing. All five guides document the 70-character limit.

Independent QA/security accept delta16 aggregate
`acd818ec378d89d78b81af04287941aa98b5a79e452cbbcdab4cf3a7ad1b381e`
and complete53-source aggregate
`c0b061befb7f7c053abdb11d0176f0e9ff2c7db968e943642f24d4f85879ac05`.
Main checks: 324 JavaScript tests / nine suites; 164 PHP tests / 862 assertions;
scoped ESLint zero warnings, unchanged107-error typecheck baseline, Pint/PHPStan,
locale parity and production build pass. Independent QA: 208 JS,126 PHP/566,
six real Chrome desktop/320px scenarios. Security independently passes243 JS.
Test scopes overlap and are not summed; no unresolved review blocker remains.

Only the retained feature branch is published. Primary unrelated edits remain
preserved. No unsolicited bot command, dependency installation, production-data
operation, merge, release or deployment. Next is correction-head CI/owner review.
[Finding disposition and evidence](PR454_REVIEW_FIXES.md).

## Expense supplier and received-credit source pushed - 2026-11-17

The owner requested publication. Normal Git push publishes implementation commit
`1ee599001c5edcb4b2431366a9e8223a806e5b90` to owned repository
`webiumsk/satflux`, branch `feat/expense-supplier-credit-notes`, based on verified
master `eee6cd01`. Direct remote Git confirms the same implementation SHA.

The source commit includes exactly 59 scoped files: 49 independently accepted
source/test/locale paths and ten matching guide/development documents. All 49
reviewed blobs retain aggregate
`bb7a48f142f9d4ec6ba8906462c729403ccafb758c8bfd2d1e1ca32d4b064c0f`.
This publication follow-up changes five development documents only. Local and
independent test/review evidence remains attributed to that unchanged source;
no new remote CI pass is claimed. The CI workflow runs for master/main pushes
and pull requests, not an isolated feature-branch push.

The feature checkout is otherwise clean and tracks its matching origin branch.
Primary remains `fix/sepa-confirmation-isolation` with unrelated work preserved.
No PR creation, review-bot request, merge, release, deployment, package publication
or external-repository write is performed. Next is owner review of the published
branch. Public changelog publication remains tied to its normal deployment gate.
See [scope and validation](EXPENSE_SUPPLIER_CREDITS.md).

## Structured expense suppliers and manual received credits accepted locally - 2026-11-17

The owner-authorized implementation is complete in retained worktree
`storage/app/private/worktrees/expense-supplier-credit-notes`, branch
`feat/expense-supplier-credit-notes`, based on fetched remote master `eee6cd01`.
GitHub and remote Git verify that PR451 and PR452 are merged; earlier open-PR
notes below are historical. Actual deployment remains unverified.

Expenses now save optional company-scoped contact references and supplier
name/IBAN snapshots. Explicit contact IBAN takes priority, then a compatible safe
extraction, otherwise the account stays empty and QR is absent. Notes never
supply a QR recipient. Saved/manual recipient edits and explicit clears survive
hydration and extraction. Independent structured review evidence prevents a
contact account from bypassing unsafe XML or partial-payment restrictions.
Legacy original evidence is frozen before note edits and preserved on duplication.

Manual received credits use a sign-inferred document choice and negative totals,
with visible labels and a new source-prefill action that clears the new document
number/VS. Negative totals cannot enable outgoing QR or debit matching. Existing
bank-linked edit locks and local/server duplicate amount behavior are preserved.
All five locales and expense guides are updated together.

Independent QA/security accept all 49 source/test/locale paths at aggregate
`bb7a48f142f9d4ec6ba8906462c729403ccafb758c8bfd2d1e1ca32d4b064c0f`.
Main PHP checks pass 285 tests / 1,806 assertions; independent QA passes 91 / 476,
289 JavaScript tests / 13 suites and 11 real Chrome desktop/320px scenarios with
QR bitmap decoding and no external requests. Main affected JavaScript run passes
837/838 with one unchanged 10 MiB archive timeout under concurrent load; its
complete single-worker retry passes all 35 tests without tolerance changes.
Typecheck adds no errors (107 inherited tolerated); scoped ESLint has no warnings,
Pint/PHPStan, locale parity and whitespace checks pass. The final production build
passes on the accepted source; an interrupted attempt passed on unchanged retry.

Primary remains on `fix/sepa-confirmation-isolation` with unrelated work preserved.
No commit, push, PR creation, merge, deployment, dependency installation, production
operation or external-repository write is performed. Next is owner review of the
local implementation. Publication and deployment remain separate approved steps.
See [scope, contract and validation](EXPENSE_SUPPLIER_CREDITS.md).

## PR452 precision and recovery corrections - 2026-11-17

Both requested CodeRabbit reviews completed in owner order: parent #451 first,
then child #452. Child review5932293520 examined `2357c2a0` and reported two valid
findings. ISDOC payment metadata now rejects more than two raw fractional digits
in payable, paid-instruction, deposit and already-claimed amounts before scale-2
comparisons. No amount is normalized or rounded to authorize a QR; legacy expense
display remains unchanged. Five guides now explain the actual Internal note fields,
exact English metadata labels, separate VS field and verification of the original
full unpaid amount/currency, preserving other notes/payment facts.

The two-source delta against `2357c2a0` has aggregate
`f8e2860d595b0cd4ccca37fb4ac2909a12ec869ec7eda6a186217579f5ead827`;
seven source/guide blobs have aggregate
`0b1acfe93cb1e7f12406300426f78c79b8be1fe3d571bfe4573fd4c7906e0775`.
The complete 27-source scope against parent `156078e4` is
`12abd048b549aa777ddf95c11653c40178d1a4a76ae24ab122f4ff05c03571d7`.
Final ISDOC checks pass 39 tests / 369 assertions. Independent actual-XML probing
passes 24 contexts / 360 assertions, including raw fractions and normal controls.
Pint/PHPStan and whitespace checks pass. Independent QA and security accept the
exact hashes and recovery guidance without blockers. No client/UI source
changed, so earlier browser/client results retain their unchanged-blob attribution.

Next publish the correction and verify new exact-head CI. Parent `156078e4` stays
unchanged with five successful checks. The fresh child automated review covered
`2357c2a0`, not this follow-up. No additional included review slot, PR merge or
deployment is claimed.

## Expense stack integrated for final QR review - 2026-11-17

Parent PR451 corrections are published as `156078e4`: literal VS `0` filtering
and concrete overdue cutoffs for successful-load bulk snapshots. CodeRabbit
review5931726200 covered the preceding `8feb1e8a`; its two findings were verified
and fixed with independent QA/security acceptance. The owner explicitly requests
PR452 as the next included review after PR451.

QR source `2c00627a` enforces PayMe's nine-character amount field without rounding;
PAY by square remains available when PayMe cannot encode the exact amount. The
nine-file correction freeze is
`e8b5a6c229233092ab261889995105c3994e304b67d8c7190dbebb1024b2c8c8`.
The integrated 27-blob QR scope against `156078e4` is
`33d155cf46e020ed0776400189637abf4d7fa189bca6341b6067c6b750a7cbcb`.
All accepted blobs are preserved except the expected combined expense service,
whose cutoff and explicit-null changes received independent integration review.

Final integration checks pass 131 frontend tests / five suites and 47 PHP API
tests / 274 assertions. Typecheck adds no errors against the unchanged 110-error
baseline. Seven new Chrome scenarios verify lossless PayMe amounts and exact
PAY by square bitmap decoding at desktop/320px; that UI source is unchanged by
integration. Scoped lint/style/static checks and locale parity pass. Both
independent reviewers accept the combined source. Documentation conflicts retain
both branches' historical records.

Next publish the synchronized child, verify both exact-head CI runs and request
PR452 review after included capacity returns. No fresh automated approval of the
new parent correction, PR merge or deployment is claimed.

## PR451 second review corrections - 2026-11-17

CodeRabbit review5931726200 examined `8feb1e8a` and reported two valid issues.
The bank variable-symbol predicate now treats `"0"` as a supplied search value,
keeping matching rows and totals consistent. Expense list requests capture an
optional `overdue_before` date for either overdue filter. The successful-load
snapshot carries it unchanged into local bulk targets and server bulk payloads;
failed or superseded loads cannot refresh the snapshot. Both server predicates
validate/use the same cutoff, with the existing current-day fallback for callers
that omit it. No company, selection, status or custom-boundary checks are relaxed.

Independent QA and security accepted the ten source/test blobs with aggregate
`b007c62783a8303c947bf69e7b8c3012c84b9b21657d90391906dde2400a46a9`.
Independent regression runs pass 65 JavaScript tests and 43 PHP tests / 274
assertions. Scoped ESLint, Pint, PHPStan and whitespace checks pass; typecheck
adds no errors against the unchanged 110-error baseline. The new server cutoff
cases failed before the fix and pass afterward.

The owner requested review451 followed by review452. The parent review is complete;
next publish these corrections, verify exact-head CI and synchronize the dependent
branch. The next included CodeRabbit slot remains reserved for PR452. Review of
`8feb1e8a` is not automated approval of this follow-up. PR merges and deployment
require separate applicable approval.

## PR452 second review corrections verified - 2026-11-17

The fresh CodeRabbit review of `7e8c0764` reported two valid findings: foreign-
currency ISDOC payment metadata and incomplete missing-reference recovery guidance.
Both are corrected. A related independently reproduced manual-note clearing issue
also now persists explicit null instead of retaining an old supplier bank account.

The follow-up source/test freeze has four blobs, aggregate
`5a8d56bcec7885be22fc7bfc12dc76b29f6f99b2158c734d32eb5029b64de26f`;
complete QR scope remains 27 blobs, aggregate
`4686938f35a5d7279feaad76f5cd75c880a77261e4af97b88d2f3512f22568bf`.
Independent QA and security accepted the final hashes. The affected PHP suites
pass 29 tests / 271 assertions; style/static checks and locale parity pass. Client/UI sources remain unchanged. See [review disposition
and evidence](PR452_REVIEW_FIXES.md). Publish after independent acceptance and
verify new-head CI, preserving the parent branch and stack. No merge/deployment.

## PR452 review corrections verified locally - 2026-11-17

The owner-triggered CodeRabbit review of `481e9c4c` produced three inline findings
and one outside the diff; all four were valid and fixed. Independent review added
server explicit-null persistence and direct-root UBL financial binding regressions.
Shared SWIFT country lengths, explicit supplier references and document replacement
now stay consistent through both storage modes. See [scope, disposition and exact
validation](PR452_REVIEW_FIXES.md).

Independent QA and security accepted the final correction freeze: 17
source/test/data blobs, aggregate
`3b8f3f9b85cb97cd918610409525d4183082dc8b26afb07496f969b5fb22a0b3`.
Whole QR source now has 27 blobs, aggregate
`b2e4ba1b1fb440b7da8f731be681c8dff8fe020e3ac21043516183575a1f3436`.
Focused frontend141, import PHP85/449, server API13/83 and nine Chrome scenarios
pass; lint/typecheck ratchets, locale parity, build and scoped style/static checks
pass. Publish the reviewed correction once, then verify new exact-head CI. PR451
stays unchanged as the stack base. No PR merge or deployment is performed.

## Supplier payment QR source published as PR452 - 2026-11-17

Reviewed QR source `e0dab7a7015842c76ad05c164c56216b565c5536` is pushed to
`feat/expense-payment-qr`. [PR452](https://github.com/webiumsk/satflux/pull/452) is
open and unmerged against PR451's `fix/expense-attachments-bank-direction` at
`8feb1e8a6e5af1ce19cbf85d4ecfe0a775dd1a7c`. The diff contains 30 scoped paths;
this follow-up adds publication documentation and one changelog fragment only.
The 20 reviewed source blobs retain aggregate
`80ba25a20302921fd1aa0bb68f4453bfc1f65d19e1e188084b62742c17f903ff`.

The dependent PR has observed exact-head CI, including five successful jobs on
`7270625a` in run43997399339. The earlier assumption that its stack base prevented
CI was incorrect. Reverify checks after each new head and base change. Neither
PR is merged or deployed.
The public changelog is deferred until its normal approved deployment workflow.
See [implementation evidence and limits](EXPENSE_PAYMENT_QR.md).

## Supplier payment QR implementation reviewed - 2026-11-17

The owner authorized expense-row PayMe/PAY by square QR codes. The isolated
`feat/expense-payment-qr` branch depends on open PR451 at `8feb1e8a`. Both formats
are generated locally for eligible unpaid EUR expenses with explicit supplier
name/account and VS. Import metadata preserves direct-creditor provenance;
partial, ambiguous and nonpositive-payable cases are withheld. No settlement,
subscription, entitlement or production-state changes are introduced.

Independent QA/security accept the 20-blob source freeze
`80ba25a20302921fd1aa0bb68f4453bfc1f65d19e1e188084b62742c17f903ff`.
Nine real-browser scenarios, focused frontend and 37 PHP import tests / 202
assertions pass. Lint/typecheck baselines, five-locale parity and build pass.
See [scope, protocol, limits and exact evidence](EXPENSE_PAYMENT_QR.md), including
historical imports without retained IBAN and the full-run timeout/retry result.
The next step is publication as a dependent review PR; no PR merge or deployment
is authorized or performed by this implementation.

## PR451 review corrections - 2026-11-17

All three owner-supplied CodeRabbit findings were verified against the current
source and retained as valid. Bank scans now use a descending `(booked_at, id)`
keyset cursor in batches of 250 while preserving filtered page slicing. Reopening
the advanced filter resets both browser numeric-validity flags. Expense bulk
operations use concrete criteria captured by the last accepted successful load,
including across midnight; pending/failed loads cannot authorize an old selection.

Independent QA and security reviews found no blockers in the six-file source/test
diff against `0e9ea219`. Validation: 66 targeted JavaScript tests, 9 PHP bank-list
tests with 85 assertions, scoped ESLint/Pint and whitespace checks passed.
Typecheck retains the unchanged 110-error baseline. Publication to the existing
PR451 branch is authorized; merge and deployment remain separate owner gates.
The supplier payment QR feature is separate ongoing work on a dependent branch.

## PR451 source published and review handoff - 2026-11-17

The owner requests normal publication of the complete accepted expense/bank
initiative. Source commit `08e68fefc980ec5e8829078110255c0ef883ed29` is pushed to
`fix/expense-attachments-bank-direction`. PR451 is open and unmerged against
verified master `18729a26fc7f99d34364f8317b852d205a33f107`:
https://github.com/webiumsk/satflux/pull/451 .

All 56 reviewed source/test/locale blobs retain aggregate
`dacf07ba8f8487ec8b70562c14838e9c5cd2d2818db5367bca554f2ce7e871b0`.
The initial commit contains exactly 72 scoped paths. This publication follow-up
contains documentation and one reviewed combined changelog fragment only;
feature-branch/PR activity does not publish a public changelog entry.

Local checks and independent QA/security acceptance remain attributed in
[filter evidence](EXPENSE_BANK_LIST_FILTERS.md) and
[attachment/direction evidence](EXPENSE_ATTACHMENTS_BANK_DIRECTION.md).
Current head, exact-head CI and automated review must be checked on PR451;
older/local checks are not new-head GitHub CI or deployed readiness. Source
publication does not establish production behavior. Next is remote check/review
verification and owner merge review. No merge or deployment is performed.

Primary remains `fix/sepa-confirmation-isolation` at `885168f2` with unrelated
work preserved; the isolated feature has its own branch and publication scope.
No private artifacts, screenshots, credentials or unrelated edits are included.

## Detailed expense and bank filters accepted locally - 2026-11-16

The owner requests invoice-style detailed filters/search for expenses and bank
movements. Implementation continues in the retained
`fix/expense-attachments-bank-direction` worktree, based on `18729a26`.
Expenses now combine status, issue period, due range, amount and literal search;
list, summary, pagination, export and select-all share applied criteria. Pending
bulk writes recheck captured context inside the existing financial gate.
Bank filters include booking period, direction, matching state, amount and
scoped reference/counterparty/account/document search before the 50-row display
cap. Totals cover all matches by currency; actual bank balance remains separate.
Local search is not sent into synchronization requests. Prior attachment and
direction fixes remain preserved.

Independent QA/security accept final combined 56-file freeze
`dacf07ba8f8487ec8b70562c14838e9c5cd2d2818db5367bca554f2ce7e871b0`
and continuation 32-file freeze
`211ef9ea8993b0fa92a9f5f76d0d88c37e33a676515676dd16767f54f6d1a556`.
No unresolved blocking findings remain. Full JavaScript passes 3,751 tests /
260 files on the preceding reviewed freeze; the final two-file native mobile
Enter correction passes 125 tests / three affected suites, including nine shared
bar cases. Other 54 files are byte-identical. Fourteen real browser scenarios
pass, including Slovak 320px controls, mobile Enter/validation and draft Clear.
Author PHP scopes pass 49 tests / 278 assertions and 119 tests / 612 assertions;
counts overlap other checks and are not summed. Final build passes 7,680 modules;
typecheck adds no errors against the unchanged 110-error baseline. Full lint has
zero errors / 46 inherited warnings; the final two paths pass zero-warning lint.
Locale parity, API inventory, scoped Pint/PHPStan and whitespace checks pass.
[Filter evidence and precise revisions](EXPENSE_BANK_LIST_FILTERS.md) records
independent tests, privacy/scan limits and prior archive review attribution.

Primary stays `fix/sepa-confirmation-isolation` at `885168f2` with unrelated
changes preserved. The combined feature remains uncommitted and unpublished in
`storage/app/private/worktrees/expense-attachments-bank-direction`; both source
freezes and safe validation evidence remain in the matching private review
folder. Next is owner review. Git publication, merge and deployment are separate
steps. No commit, push, merge, deployment, production-data operation, dependency
installation or external-repository write is performed.

## Manual expense attachment and bank-direction fixes accepted locally - 2026-11-16

The owner-authorized fixes are complete in the isolated
`fix/expense-attachments-bank-direction` worktree, based on verified remote master
`18729a26fc7f99d34364f8317b852d205a33f107` (including PR449/PR450 source).
Manual local expense uploads accept through 10 MiB using canonical MIME-bound
v2 encrypted archives; the 384 KiB inline cell bound and eFaktura v1 custody
remain intact. Interrupted files are visible/deletable and retries keep one
identity. Generic reference/counterparty text no longer changes a recorded bank
debit into credit; display, totals and expense actions agree while original
recorded-direction payment evidence remains separate.

Independent security and QA accept the 30-file source/test/locale freeze
`b677cde350ac194bd89089339877a13c88f914c6222740bf2348a8f663083dc0`.
No unresolved blocking findings remain. Final JavaScript passes 3,685 tests /
257 files; focused PHP passes 77 tests / 243 assertions. Pint and scoped PHPStan
pass. Final lint has zero errors / 46 inherited warnings; typecheck has no new
errors against the unchanged 110-error baseline. Locale parity and build
(7,674 modules) pass. Independent native browser checks verify 450 KiB / 10 MiB
bytes, restart, backup, interruption/retry and canonical deletion. Native
fresh-target restore remains unverified; restore over existing tombstones is
not claimed as that proof. Full details and overlapping review/test counts:
[implementation evidence](EXPENSE_ATTACHMENTS_BANK_DIRECTION.md).

Primary remains `fix/sepa-confirmation-isolation` at `885168f2`; unrelated edits
and other worktrees are preserved. The feature changes are uncommitted and
unpublished in `storage/app/private/worktrees/expense-attachments-bank-direction`.
The source freeze is retained under the matching private review directory.
Next is owner review. Scoped Git publication, merge and deployment remain
separate steps. No commit, push, merge, deployment, tool installation,
production data mutation or provider operation is performed.

## PR450 paid-state and live-row corrections - 2026-11-16

Both findings against published input `f1446a7b` are valid and fixed with two
production-line changes. Paid presentation cannot be replaced by an active
intent, and local settlement uses the guarded live rows rather than a lagging
reactive list. Activation, ownership and retry contracts remain intact.

The four-file freeze is
`e140e46945daf14f33ef2092c358c9274ee03bdd46680404b69a913affcd4df4`;
the complete 62-file source freeze is
`e7ff8e75f96bd2e3e96268e389d134adeb3f9788d4e4bf9ad5ce332f07f9755a`.
Independent QA and security accept both freezes. Local and independent QA
tests pass 85 PHP cases / 412 assertions and 58 JS cases / three suites. Pint, PHPStan, lint, typecheck and locale checks pass.
[Follow-up evidence](PR450_FOLLOWUP_REVIEW.md) attributes independent reviews
and exact-head CI separately from old checks and deployed readiness.

Primary remains `fix/sepa-confirmation-isolation` at `885168f2`; unrelated work
is preserved. Corrections use the existing isolated `fix/invoicing-lazy-btcpay`
worktree and open PR450. No merge, deployment or live provider operation occurs.

## PR450 follow-up corrections reviewed - 2026-11-16

All five further findings against published input head
`4ad6930369c12bb6a43d9be60af79e6f0eaac370` are valid and corrected.
Independent QA and security accept the 11-file follow-up freeze
`e6b0f1ec72791eef2b9326ab30226e0ed87d6700866f9dba59eace606a691e48`
and complete 62-file source/test/locale/CI/API freeze
`daceef31e5a8b867dda6df76d2fc8f3e8117529d19322c85ad26aea9e7b0aae4`.
No blocking review findings remain. See [follow-up evidence](PR450_FOLLOWUP_REVIEW.md).

Issuance preserves invalid-store rejection with fresh preflight before the
transaction and an actionable local-UUID `store_id` message. Query-only service
availability preserves existing behavior. Structured diagnostics exclude original
error data; rejected local paid writes retain polling. All five guides explain
uncertain-attempt reconciliation before refresh.

Local checks pass 134 targeted PHP tests / 676 assertions, 3,648 JavaScript tests /
255 files, Pint 1,185 files, PHPStan zero errors, build, locale parity and unchanged
frontend ratchets. Independent test counts overlap; full PHP is an exact-head CI
gate. Current publication/check results are tracked in PR450 separately from the
input head's earlier green CI and from deployment readiness.

Primary remains `fix/sepa-confirmation-isolation` at `885168f2`, preserving unrelated
work. Corrections use the existing isolated `fix/invoicing-lazy-btcpay` worktree.
Owner review/merge follows exact-head checks. No merge, deployment, installation
or live provider operation is performed.

## PR450 verified review corrections - 2026-11-16

Historical paid state cannot authorize payment of revised terms. Current owner,
company, store and outstanding amount must match; known older settled attempts
remain discoverable. Unknown historical terms recover only from an exactly bound
provider response during explicit reconciliation, never from edited document terms.

Issuance and persisted PDF preparation acquire the document payment mutex before
transactions or financial derivation. The creation claim and attempt commit
atomically inside the existing wallet guard after key/client preconditions, just
before the single provider POST. Definite preflight rejection remains retryable;
uncertain submission stays blocked. The optional callback preserves other callers.

Browser cleanup follows request-generation ownership, settlement needs an
authoritative matching intent, and frozen financial fields retain one version.
Five user guides require explicit refresh after invalidation. Independent QA and
security accept the final 61-file source freeze
`d244deb8958f524db573c8974dbd004d4d1fd34debc5de7b5a2bdc94836fa640`
against published review parent `5badc9d`. See [review evidence](PR450_REVIEW_FIXES.md).

## PR450 published; reviewed source and remote checks - 2026-11-16

The owner requests publication. Normal push publishes reviewed source revision
`627b273386c5c6c5007d8261e5cf39f32f1e103c` on `fix/invoicing-lazy-btcpay`.
PR450 is open and unmerged against master
`077c597df065e000991a67cb9a1b2d32b2d34739`:
https://github.com/webiumsk/satflux/pull/450 . All 68 changed paths belong to
this initiative; unrelated primary-checkout work is excluded.

Independent security and QA accept the unchanged 58-file source/test/locale/
CI/API freeze `1426c72b55687cf866f4ef31a04a9d4d8862e6a75351b0f76033b0612c22fb64`.
The 45-file production aggregate remains
`e047dc6e5f26f7ace5da0fefbb2659cdb020efe325382cc86930b6ad21b6d528`.
The publication follow-up changes documentation only. Local evidence remains
3,637 JavaScript tests / 254 files, three real QR cases, and 3,506 PHP passes /
69 skips / 19,199 assertions with one inherited PHPUnit deprecation. Existing
lint/typecheck ratchets are unchanged; Pint, PHPStan, build, locales and API
checks pass as attributed in `INVOICING_LAZY_BTCPAY.md`.

Current remote head, exact-head CI and CodeRabbit evidence are tracked on the
PR; prior PR449 checks do not substitute for this feature's checks. Deployment
compatibility is not established by local/provider-fake tests. Offline state
propagation, uncertain-attempt reconciliation, historical direct checkout URLs
and the inherited external bank-QR fallback remain explicit limits.

Primary remains `fix/sepa-confirmation-isolation` at `885168f2`; preserve all
unrelated edits and the separate accountant-export clarity freeze. The feature
has its own durable worktree. Next is exact-head CI/review verification and
owner review/merge. No merge, deployment, package/tool installation, live
provider operation or public changelog publication is performed.

## Deferred invoicing BTCPay checkout accepted locally - 2026-11-16

The owner's authorized change is complete in `fix/invoicing-lazy-btcpay`, based
on merged PR449/master `077c597df065e000991a67cb9a1b2d32b2d34739`.
Fresh direct remote verification still reports this master. PR449's reviewed
head `111f5015a67629256241e3c7f61162e897e71511` has the same Git tree.
The new implementation remains uncommitted and unpublished in the durable
`storage/app/private/worktrees/invoicing-lazy-btcpay` worktree.

Issuance, PDF/email/bulk rendering and public GET/HEAD do not create BTCPay
invoices. A stable Satflux link presents a CSRF-protected Bitcoin payment
confirmation. Explicit activation shares encrypted minimal intent/attempt
state, locks and durable CAS with the existing merchant action. Uncertain
creation blocks another automatic POST; actual settlement validates current
terms and known historical attempts. Bank/manual paid, cancellation, deletion
and changed terms terminalize the offer without fabricating BTC settlement.
BTC QR capabilities render locally; a failed renderer retains a clickable link.
An owned unassigned legacy store keeps a generic GET/HEAD page; activation
continues to require exact company assignment, including after plan expiry.

Independent QA and security accept the final 58-file source/test/locale/CI/API
freeze `1426c72b55687cf866f4ef31a04a9d4d8862e6a75351b0f76033b0612c22fb64`.
Production scope is 45 files, aggregate
`e047dc6e5f26f7ace5da0fefbb2659cdb020efe325382cc86930b6ad21b6d528`.
No unresolved blocking findings remain. Main's full JavaScript run passes
3,637 tests / 254 files; three separate real QR encoding cases pass. Final
full PHP exits successfully: 3,506 passed, 69 skipped, 19,199 assertions and
one inherited PHPUnit deprecation. Full Pint passes 1,182 files; the final
two-file compatibility check also passes. PHPStan has zero errors. Lint has
zero errors / 46 inherited warnings; typecheck adds no errors against the
existing 110-error baseline. Locale parity, build 7,673 modules, API inventory,
Blade compilation, CI YAML, whitespace and exact hash checks pass.

The isolated PHP runner reuses existing matching dependencies and Node 22,
synthetic loopback-only DNS, SQLite in memory, temporary storage and no network.
Initial environment failures reproduce on the unchanged base; application
validators and health thresholds remain intact. Provider/race tests are
synthetic; deployed BTCPay, distributed Redis contention and native execution
of the new Evolu projection are not established. Offline terminal updates take
effect after synchronization. Historical direct checkouts and the inherited
external bank-QR fallback remain separate limits. Full details and overlapping
independent test counts are in `INVOICING_LAZY_BTCPAY.md`.

Primary remains `fix/sepa-confirmation-isolation` at `885168f2`. Unrelated edits
and the separate accountant-export clarity freeze are preserved. Next is owner
review and requested Git publication. No merge, deployment, package/tool install,
real provider operation or public changelog publication is performed.

## Deferred invoicing BTCPay checkout authorized - 2026-11-16

PR449 is merged at `077c597df065e000991a67cb9a1b2d32b2d34739`.
The reviewed head `111f5015a67629256241e3c7f61162e897e71511` has the
same Git tree. Remote master was verified directly; deployment is unverified.
This supersedes the earlier open/unmerged milestone below.

The owner authorizes delaying actual BTCPay invoice creation until customer
payment activation. A new isolated `fix/invoicing-lazy-btcpay` worktree starts
from this merged base. PDF/email/issuance will prepare a stable Satflux link;
GET displays the payment page and CSRF-protected POST activates BTC payment.
The bounded design includes minimal encrypted payment-intent state, durable
uncertain-attempt protection, owner-scoped bank/manual/cancel reconciliation,
and payment discovery before the merchant knows a provider invoice ID.

Independent security and QA accept the architecture subject to implementation
gates. Final implementation reviews and tests are pending. Offline local-first
payment changes reach the server only after authenticated reconciliation; this
limit was explained to the owner. Existing provider requests are not silently
cancelled or marked BTC-paid following a bank transfer.

Primary remains `fix/sepa-confirmation-isolation` at `885168f2`; unrelated
work and the separate accountant-export clarity freeze remain preserved.
No merge, deployment or provider operation is performed. Contract and ownership:
`INVOICING_LAZY_BTCPAY.md` in the feature worktree.

## PR449 late-sync deletion intent accepted locally - 2026-11-16

The six original CodeRabbit comments are resolved on published `033fd831`,
whose CI43780501107 passes all five jobs. The owner's seventh finding,
[delayed archive arrival after deletion](https://github.com/webiumsk/satflux/pull/449#discussion_r4580967386),
is independently verified and now corrected in the same branch.

Fresh authorized attachment/reference bindings derive the exact source and
at most 40 chunk IDs. Present row-level checks remain; one atomic, explicit-owner
batch records deletion intent for every canonical ID even when absent. Readback
requires exactly one owner-scoped tombstone per target. No payload bytes or
financial metadata are invented; foreign rows and retry-resurrection guards
remain protected. This supersedes the earlier only-existing-row defense.

Independent QA/security accept the final 44-file source/test/locale freeze:
`2699055fc1a21886a68fd65d7790d35cf2f6698a4dc48ab05716f680929a9688`.
Only the archive helper/test change from the 42-file parent; two existing
memory-only SDK test helpers extend the scope. Total PR scope is 55 paths.
Author57/3, security70/3, selected QA19 (16 filtered) and corrected native10/10
pass. Genuine older SDK history retains original timestamps; replay fills
metadata while tombstones stay1 and backup restore preflight passes. Immutable
parent baseline reproduces the bug; no newer-upsert proxy or relay claim.

Full lint passes with0errors/46inherited warnings, typecheck110inherited/no new,
locale parity, build7,672 and whitespace pass; ratchets are unchanged. Synthetic
native processes/profiles are removed and their port is closed. Evidence and
scope manifest are retained privately.

CodeRabbit CLI is installed, but automatic permission review rejects execution
before start because source upload to external SaaS lacks explicit consent.
The consent question remains pending; no CLI upload/review result is claimed.
Independent local review and tests complete unaffected, with no install, login,
credit, trust or configuration changes.

The follow-up is ready for normal push and exact-head CI. Primary remains
`fix/sepa-confirmation-isolation` at `885168f2`; preserve unrelated edits
and the separate accountant-export clarity freeze. No merge, provider operation,
public changelog publication or deployment.

## PR449 CodeRabbit follow-up accepted locally - 2026-11-16

All six actionable comments are independently checked against published parent
`3f95ad5c9ad6608d24da74f8306d1eb8574b9844`. Missing mocks and the owner-column
SQL ambiguity were already fixed. The remaining four valid findings are now
corrected in the same branch: archive-arrival preview refresh, coherent captured
export selection, checkpoint-before-byte-proof ordering with fresh authority
checks, and authorized deletion of damaged/incomplete archives.

Export selection captures typed rows, range, company/name and copied options
(including formats), and cancels on synchronous selection changes before bridge
requests or held ZIP downloads. Source/chunk evidence refreshes previews.
Private post-proof company/share reads preserve owner, fingerprint and exact
active-share authority checks after the earlier worker marker. Deletion validates
available structural bindings, atomically tombstones only existing owned rows,
and prevents deleted attachments from recreating missing archives. Existing
limits, financial contracts, server protocol, schema, dependencies and global
owner/reconciliation wrappers remain unchanged.

Independent QA and security accept the final 42-file source/test/locale freeze:
`225967876edbab39c8364a6a061aefbdd8b2e4fa100d10b1ddcefe987df86237`.
Seven prior files change; one bank-performance mock adds two query tokens with
all assertions unchanged. The combined PR scope is 53 paths. Author core
128/6, main consumer/planner/performance 31/3, security 102/4 including six private
probes, QA consumer 12 plus six private probes, selected core 28/3 and native
12/12 pass. Runs overlap; 56 QA-filtered tests are not counted as passed.
Lint 0 errors / 46 inherited warnings, typecheck 110 inherited errors / nothing
new, locale parity, build 7,672 modules and whitespace pass.

The wrapper-exit checkpoint and final local read to remote completion interval
remain explicit non-atomic limits. Native fixtures/profile data are removed,
their port is closed, and private evidence distinguishes mocks, native storage
and earlier CI. Details and finding links: `EFAKTURA_LARGE_ORIGINALS.md`.

The reviewed follow-up is ready for normal push and CI on its exact new head.
Prior green CI43776670496 belongs to `3f95ad5c`. Primary remains
`fix/sepa-confirmation-isolation` at `885168f2`; preserve unrelated edits
and the separate accountant-export clarity freeze. No merge, provider operation,
public changelog publication or deployment is performed.

## PR449 startup query correction accepted locally - 2026-11-16

PR449's published head `a7410fc59910aa699a7a6cf10b6581e3c4ed5fd0` passes
CI43773954997 Node (3,555 tests / 250 files), PHP (3,501 passed / 19,624 assertions,
31 skipped), PostgreSQL and changelog. E2E exposes two blank initial routes.
A comparison rerun of PR448 head `54b9eea1` passes 26 tests with two existing
flaky footer cases and three skips, distinguishing the new startup regression.

The actual owner wrapper appends unqualified `ownerId`; the new archive join
makes that generated SQL ambiguous even on an empty database. Replace only the
outer join with a correlated `EXISTS`, retaining source ID, owner, company,
exact kind and live source/chunk predicates. The global wrapper is unchanged.
A new actual-client/wrapper/serializer SQLite regression fails 2/2 before and
passes 2/2 after; 26 focused tests / six suites, scoped ESLint and full typecheck
(110 inherited errors / nothing new) pass.

Independent security accepts both corrected file hashes. QA verifies seven native
Chrome/Evolu/OPFS checks: empty query, snapshot, refresh, fingerprint, exact
owner/company/live-source filtering and account seed binding after page reload.
The immediate SDK restore result and successful post-reload pending-sync read
are distinguished; no real account, provider or multi-device delivery is claimed.

The combined 41-file source/test/locale freeze is
`48b383cc6e879a2d8380ca3a223ada392b206bee2597a39909ddfd032e41ec22`.
Relative to the original 38-file review, only `client.ts` changes; 37 files
retain their hashes. Two prior QA-approved mock corrections and the new SQL
regression extend the scope to 41; with docs/changelog the total is 52 paths.
Contract and evidence: `EFAKTURA_LARGE_ORIGINALS.md`.

Next is normal push of the bounded correction and CI for that exact final head.
Primary remains `fix/sepa-confirmation-isolation` at `885168f2`; unrelated
changes and the separate accountant-export clarity freeze remain preserved.
No merge, provider operation, public changelog publication or deployment.

## PR449 published; publication checks in progress - 2026-11-16

The owner's push instruction publishes reviewed implementation
`91748ce3e7208353f7584e9a323a00139a02c268` on
`feat/efaktura-large-originals`. GitHub PR449 is open against master
`2201bf1bacdc9a26571f188382b5e10999bbbf55`:
https://github.com/webiumsk/satflux/pull/449 . Remote metadata matches that
implementation commit. This supersedes the local-only status below.

The documentation follow-up adds publication records and one PR-linked
user-facing changelog fragment. CI43773180167 on `802412ad` then passes
3,550 tests in 248 files but cannot load two other suites because their existing
client mocks lack the new original-source/chunk query exports. The correction
adds those two tokens to each mock, preserving all test assertions; all five
targeted tests and two-file ESLint pass. Independent QA accepts both exact
file hashes and confirms unchanged assertions. This is a test-fixture correction,
with no additional production-code changes.

All 38 accepted source/test/locale hashes retain aggregate
`d0ba510c9b9617484f65d63fb9981db7673e8c9ba000de5d5318f4b5b8c1143d`.
The fragment and two existing test-file corrections make 51 scoped paths.
Remote checks must be verified on the corrected final head; neither the earlier
local tests nor the failed first CI establish that head's CI or production readiness.

Primary remains `fix/sepa-confirmation-isolation` at `885168f2`, with unrelated
changes preserved. The separate accountant-export clarity freeze is unchanged.
No merge, provider operation, public changelog publication or deployment is
performed. The changelog uses the existing gated deployment publication process.

## Larger eFaktura originals accepted locally - 2026-11-16

The owner authorizes remaining point 1: received originals above 384 KiB,
including UBL/XML with embedded PDF. Implementation remains uncommitted on
`feat/efaktura-large-originals`, based on verified PR448 merge
`2201bf1bacdc9a26571f188382b5e10999bbbf55` from reviewed head `54b9eea1`.
Primary remains `fix/sepa-confirmation-isolation` at `885168f2`; unrelated work
and the separate 17-file accountant-export clarity diff remain preserved.
Merge evidence and these local checks do not establish deployed production readiness.

Owner-scoped archives store at most 40 chunks of 256 KiB under the existing
10 MiB server admission bound. Strict receipt-bound references, durable writes
and fresh context/byte/digest checks before and after custody preparation protect
the unchanged server API and post-ACK cleanup contract. Backup v3 validates the
complete archive before output or restore writes. Download, deletion, sharing,
rekey, fingerprint and resend consumers handle the representation. Ordinary
attachments remain 384 KiB; preview and accountant-export caps remain unchanged.

Independent QA and security accept all 38 source/test/locale files at aggregate
`d0ba510c9b9617484f65d63fb9981db7673e8c9ba000de5d5318f4b5b8c1143d`.
Two medium findings are fixed: noncanonical snapshot live flags now fail before
restore writes, and post-proof company/receiving-context changes prevent custody
completion. Main checks pass 274 frontend tests in 20 suites, 49 PHP tests /
605 assertions, lint with 0 errors / 46 inherited warnings, typecheck with
110 inherited errors and nothing new, locale parity and build (7,672 modules).
Pint passes for both changed PHP test files; no production PHP changes.

QA additionally verifies 44 compatibility/integrity cases, 15 malformed-flag
cases, and 22 native Chrome/Evolu/OPFS checks plus four native context-race
regressions. Exact 10 MiB survives a full browser restart; interrupted writes
resume, and atomic deletion failures retain originals. Review runs overlap.
All synthetic fixture processes are stopped and private browser profiles removed.

New originals require the updated client for access, backup, restore and sharing;
rollback needs a compatible reader/backport. Existing E2EE synchronization is
preserved; SQLite encryption at rest is not configured or certified. Tests use
synthetic custody callbacks and disabled external transports, so real provider,
multi-device synchronization and deployment remain unverified. Contract, evidence,
limits and final review dispositions: `EFAKTURA_LARGE_ORIGINALS.md`.

Source and documentation remain local, with no new commit, push, PR, head CI,
provider operation or deployment. Next is scoped publication when requested;
merge and deployment retain their approval gates.

## PR448 published; final publication checks in progress - 2026-11-15

The owner's push instruction publishes reviewed implementation commit
`373f7e1411b401563c225b6edc9068495e09d302` on
`fix/efaktura-settings-clarity`. GitHub PR448 is open against master `c418dcc3`:
https://github.com/webiumsk/satflux/pull/448 . Remote metadata matches that
reviewed implementation head. A follow-up adds the combined user-facing
changelog fragment linked to PR448 and this publication record; all19 accepted
source/test/locale files retain aggregate
`28e1d944f3b711f361836595c2d93303bd5a4f8fd271d5163390f4424c9f7e10`.

Initial CI43759061107 started for the implementation commit. Fresh-head CI must
be checked again after the metadata/changelog follow-up; no passing CI result is
claimed yet. Main394frontend/19 and independent QA/security/browser evidence
remain attributed to their reviewed source freeze. Earlier local-only and
publication-authorization checkpoints below are historical and superseded by
this observed push/PR. No merge, deployment, provider call or new implementation.
Primary remains `fix/sepa-confirmation-isolation` at `885168f2`, unrelated work
preserved. Owner retains merge/deployment decisions.

## Clarity branch publication authorized - 2026-11-15

The Product Owner explicitly requests pushing the reviewed eFaktura/settings and
profile/navigation corrections. Publish only `fix/efaktura-settings-clarity` to
the owned Satflux repository, open its review PR and verify CI for the resulting
head. Fresh fetch confirms master `c418dcc3` still matches the scoped base;
there is no existing PR for this branch. Primary unrelated work stays preserved.

All19 reviewed source/test/locale hashes still match aggregate
`28e1d944f3b711f361836595c2d93303bd5a4f8fd271d5163390f4424c9f7e10`.
The earlier394frontend/19, static/build, QA44/5+62browserchecks and security40/4
results remain applicable; no source changes or redundant product-test reruns.
Main owns scoped commits/push/PR and a user-facing changelog note linked to the
actual PR. Publication outcome and fresh-head CI must be verified separately.
Earlier local-only/owner-review checkpoints below are historical and superseded
by this authorization. Merge, deployment and larger-original implementation are
not part of this publication request.

## 2026-11-15 - Use compact profile disclosures and consistent Tools navigation

The owner asks for less obstructive setup guidance and suggests an accordion.
Use optional native disclosures on the company profile: keep progress or the
explicit unverified eFaktura title visible, and show checklist/disclaimer/actions
when expanded. Visible cards share a desktop row; a lone card fills it and an
empty wrapper disappears. Keep sharing below at full width. Existing invoice-list
callers retain expanded guidance; company-keyed roots reset expansion without
new persistence or readiness claims.

Suppress the unused filter bar explicitly on the three affected report pages,
leaving their real controls intact. Add the exact WooCommerce application route
to existing shell/active-section lists. A reproduced readiness reload defect on
same-mode company switches needs only companyId in the guarded watcher sources;
retain the existing stale-response and company-scoped persistence boundaries.

Independent QA/security accept final19-file aggregate
`28e1d944f3b711f361836595c2d93303bd5a4f8fd271d5163390f4424c9f7e10`;
prior seven-file editor freeze is unchanged. Main394/19 and static/build gates,
QA44/5 plus62browserchecks/28syntheticPNG and security40/4 pass with overlapping
counts. See `INVOICING_LAYOUT_CLARITY.md` for scope, reviews and fixture limits.
Local/uncommitted only; no backend, provider, publication or deployment change.
Owner Live confirmation remains attributed to merged PR447.

## 2026-11-15 - Show one effective receiver for receiving-only companies

Owner screenshots and current source confirm duplicated receiving titles and a
sharing choice whose sending role is unavailable to receiving-only firms. Use one
editor bound to the saved effective connection without migrating settings on
render. Keep both explicit roles for full mode and explain the sending-connection
choice. Retain full onboarding for separate receivers and receiving-only option
titles independent of dormant sender data.

Allow an explicit previous-connection action only for an empty saved separate
setup with unchanged stored shared credentials and no saved separate secret.
Select the form mode, preserve credential sets and require Save; retain existing
capability, test-cancellation, submitted-save/marker and ownership protections.
Security hardens the saved-secret gate; QA closes an inner-card mobile URL spill.
No global theme or backend policy change is included.

Design/QA/security accept final7-file freeze
`afe36c2da53365e9d0112bbbdaf108ab67f4e5bae8e541af3cbe4425a15a2bd8`.
Main360/14, lint0/46, type110/no new, locale/whitespace/build7,669 pass;
independent QA200/4+36browserchecks and security183/4 overlap. Complete evidence
and inherited theme observation: `EFAKTURA_SETTINGS_CLARITY.md`.
Local/uncommitted only; no publication, provider operation or deployment. Earlier
owner Live confirmation remains attributed to merged PR447. Larger originals are
still proposed and are not implemented through this UI authorization.

## PR447 review corrections independently accepted locally - 2026-11-15

Observed review baseline: open/unmerged PR447 at `a48570d11bbf73956f89f47e36d7c38f446f3389`,
base master `4b00e2ee`. The directional checkout has this HEAD plus the local
corrective diff; the primary checkout remains `fix/sepa-confirmation-isolation`
at `885168f2` with unrelated work preserved. This is remote review evidence and
local source state, not an established deployment or production/provider proof.

All three supplied findings are current and fixed: PR447 milestone evidence,
submitted-company receiving confirmation and complete bounded settings JSON.
The PHP CI failure is the missing legitimate capability in PublicConfigTest's
exact expectation; the exact assertion remains. No requested finding is skipped.
QA/security accept five frozen source/test files after before-failing regressions.
Main passes304PHP/2,223,329frontend/15, PHPStan0, Pint3, lint0/46inherited,
type110/no new, locales/API/three schemas/whitespace and build7,669. Counts and
independent overlapping probes are attributed in `PR447_REVIEW_FIXES.md`.

Baseline CI43710844183 has one PHP failure,3,489passes/31skips; its other four
jobs pass and later PHP static/audit steps are skipped. The corrections above
are not yet published or checked as a new head. Main proceeds with normal
existing-branch publication and fresh-head CI under the owner's existing
publication authorization. Owner retains PR447 merge and deployment. Earlier
local-only/publication records below are historical, superseded by this milestone.

## 2026-11-15 - Separate receiving without changing outgoing history

After owner-merged PR446 (`4b00e2ee`), the owner authorizes the proposed independent
eFaktura connection implementation. Retain legacy SAPI fields for sending/shared
use and make a separate receiver opt-in. This avoids credential migration and
network/account changes for existing users. Separate receiving fails closed;
capability and response checks reject unsupported servers. Enterprise status
credentials remain server-only and outgoing-bound.

Version new sender fingerprints independently of receiving preferences; verify
complete old fingerprints for either receiving flag rather than rewrite uncertain
attempts. Preserve original request/UUID/content/owner/provider checks and incoming
provenance, committed custody and ACK ordering. Independent QA/security close
owner-transfer, unreadable-clear, pending-test and touched owner-export findings.

Final main checks: 293 PHP / 2,054, 318 frontend / 14, PHPStan0, Pint20,
lint0/46 inherited, type110/no new, locale/API/schema/whitespace/build7,669.
Exact freezes, independent overlapping results and resolved setup limitations are
in `EFAKTURA_DIRECTIONAL_CONNECTIONS.md`. No source review blocker remains.
Prefeature backend downgrade is unsupported without compatible routing/redaction
or separately reviewed offline recovery; stopping incoming workers alone does
not preserve the secret-output boundary. Local/uncommitted only; no publication,
merge, deployment, real provider operation or production-readiness claim.

## PR446 E2E runner compatibility repair approved - 2026-11-15

Exact-head CI43697361409 forbec2c34f passes PHP, Node, PostgreSQL and changelog,
but E2E fails before tests at browser installation: locked Playwright1.60.0 does
not support chromium on ubuntu26.04-x64 selected by ubuntu-latest. This is
runner compatibility evidence, not an application/E2E assertion failure.

Owner explicitly approves only the prepared E2E-runner repair. Change exactly
`jobs.e2e.runs-on` from ubuntu-latest to ubuntu-24.04. The installed locked
Playwright registry includes ubuntu24.04-x64. Existing Node YAML parser verifies
that this scalar is the only semantic workflow change; whitespace checks pass.
No dependency/action versions, other jobs, permissions, application or tests change.
The accepted two-file runtime/test freeze remains
`b342a06d14ed1ba1cade2bfc67716b4bfb7f1685cc4d5c03fb2ab60cf59f1d89`.

Normal corrective publication and new-head CI follow. The failed run is not
reported green, and no tests are marked skipped to bypass the compatibility issue.
No installation, provider operation, PR merge or deployment. Owner retains merge/deploy.

## PR446 inbound poll budget correction independently accepted - 2026-11-15

The current owner-supplied finding is valid at64d7bcd7. The previous10-second poll
limit is shorter than the server120-second cooperative admission budget plus
finishing provider operations. A dedicated finite300-second poll timeout now
accommodates default30-second detail/ACK and one token-renewal/retry sequence;
ordinary inbox/health/custody requests remain10 seconds. Endpoint/auth/payload,
explicit-only retry and backend acknowledged-receipt skipping are unchanged.

Before-failing virtual regressions now accept a240-second completed poll and
expire a stalled request at300 seconds. Main66frontend/3 and44PHP/519assertions
pass; lint0errors/46inherited, type110/no new, locales/whitespace/build7,669 pass.
Independent QA/security each accept66/3 and the verified two-file freeze
`b342a06d14ed1ba1cade2bfc67716b4bfb7f1685cc4d5c03fb2ab60cf59f1d89`.
Counts overlap. The deadline is not a server-cancellation guarantee or universal
ceiling for arbitrary longer provider/DB settings. See `INBOUND_POLL_TIMEOUT_REVIEW.md`.
Main owns existing-branch publication and exact-head CI; owner retains merge/deploy.
Unrelated primary changes remain preserved; no provider operation or installation.

## PR446 review fixes independently accepted - 2026-11-15

Both owner-supplied findings against1411529a are current and reproduced; none is
skipped. Bound pollInbound with the existing10-second inbox timeout, retaining
POST/auth/payload and explicit retry. Prevent Save/Test overlap in button and
handler admission, preserving unsaved verification and exact existing dirty checks.
Only two runtime paths and two regression files change; no backend/API/schema,
locale, credential-autosave, provider or dependency expansion.

Main passes174 tests /five suites, lint0errors/46inherited, type110/no new,
parity/whitespace and build7,669. Independent QA155/5 and security145/4 accept
four-file freeze `1aa1218f2de98f82442e238caa7db611d3d004e8a3e514f987d4819815f88dd1`.
Counts overlap. Baseline PR446 CI43654838725 passes at1411529a; fresh-head CI
must be verified after normal corrective publication. Scope/dispositions:
`INVOICING_STATUS_REVIEW_FIXES.md`. Main owns existing-branch push/thread handling;
owner retains PR merge/deployment. Primary unrelated edits remain preserved.

## Invoicing status publication reconciliation verified - 2026-11-15

Owner requests push of both accepted corrections. Implementation commit `8d0b4999`
contains exactly31 reviewed paths. Fresh remote master is `4b9cc230`, the owner's
merged PR445. Reconcile it locally with a normal feature-branch merge before push.
Ten conflicts preserve both development histories, the newer five-guide date and
both required inbox imports. The combined panel is exactly the accepted receiving
panel plus the master's PDF import/component. No additional product logic is added.

Independent QA accepts all41 affected paths and162 tests /five suites; security
accepts the narrow17-file byte-preserving integration. Main passes391 combined
tests /15 suites, lint0errors/46inherited, type110/no new, parity/whitespace and
build7,669. Earlier136 PHP/1,018, PHPStan0 and Pint2 remain applicable through
unchanged backend bytes. Merged source fingerprint is
`42fa35d13d66eccc9f6e04224db322cb3066019d11eba289a6901f10097279ee`.

Main owns the pending normal push and remote-head verification. No new-head CI,
PR merge or deployment is claimed by this pre-publication record. Owner retains
PR creation and merge/deployment decisions. Earlier uncommitted/read-only notes
below are historical; both corrections are now authorized and committed locally.

## eFaktura receiving status correction independently accepted locally - 2026-11-15

Owner authorizes fixing the receiving warning after confirming Test plus Save
removes the setup checklist. Extend the unpublished `fix/relay-status-banner`
worktree over remote-verified master `ce725a99`; retain the reviewed relay change.
Equal readable nonempty SAPI secrets now preserve trusted poll/test metadata.
Changed/cleared/unreadable credentials and connection/provider changes invalidate
it; incoming server-owned evidence/ciphertext cannot forge values.

Expenses now offers Check mailbox through the captured current local-company and
bridge poll endpoint, followed by independent list/health reads. Refresh stays
read-only. Duplicate/poll/refresh races, stale company/bridge results and unmounts
are fenced; partial documents remain recoverable after failures. Empty receiving
is neutral, and successful local Test visibly requires explicit Save. Five locales
and guides agree; custody, snooze, payments and dependencies are preserved.

Main passes246 frontend /11 suites,136 PHP /1,018 assertions, full PHPStan0,
Pint2, lint0errors/46inherited, type110/no new, parity/whitespace, existing16
changelog fragments and build7,664. Independent QA accepts120PHP/945assertions
and133frontend/5; security77PHP/480 and123frontend/4. Counts overlap. Frozen18-file
aggregate `4609260d8df5d14e31c16d533ef07c44d467cd650337d1e281fe21ce9bbc8811`
remains verified; prior relay runtime/test hashes are unchanged. No blockers remain.

See `EFAKTURA_RECEIVING_STATUS.md` for contracts, reviewers, tests and limitations.
Initial disposable-harness and sandbox checks were corrected through normal setup/
approval, with subsequent complete checks passing. No installation, production
provider action or deployed-SHA verification. Both corrections remain uncommitted
and unpublished; no PR/new-head CI/merge/deployment is claimed. Primary unrelated
edits and other worktrees remain preserved. Next: review local result, then
publication/fresh-head CI under applicable authorization and owner merge/deployment.

## Current relay banner independently accepted locally - 2026-11-14

Owner authorizes a current per-relay warning and recommended recovery actions.
Implementation is isolated on `fix/relay-status-banner` over remote-verified
master `ce725a99`, in durable worktree `relay-status-banner`. Selected enabled
routes intersect this tab's guarded active destinations and expiring worker
observations. Historical SDK quota errors no longer trigger the warning. Partial
errors are amber, all-enabled errors red; local storage warnings remain separate.
Backup/settings actions and EN/SK/ES/DE/CS guides/copy avoid backup-completeness claims.

Main passes 81 relay tests / four suites and 87 eFaktura tests / two suites;
lint has zero errors / 46 inherited warnings, typecheck110 has no new errors,
locale/whitespace and production build7,664 pass. Existing16 changelog fragments
validate; the new fragment awaits a real PR URL. Independent QA accepts86/5 and
security141/7, including actual channel expiry and lifecycle/default-owner guards.
Counts overlap. Reviewed12-file aggregate SHA256 is
`0aec946d208ecd08b6808bf14e58c449c2d9fd23d7670769e5d88ff535ed833e`.

Separate read-only eFaktura review confirms successful local testing needs explicit
Save to persist its timestamp; the form does not mark that timestamp as unsaved.
Remind later hides the company notice locally for14 days without changing receiving.
No eFaktura policy/source fix is included. See `RELAY_STATUS_BANNER.md` for evidence,
limitations and exact snooze behavior. Changes remain uncommitted/unpublished;
no new-head CI, PR, merge, deployment, real provider operation or complete-backup
proof is claimed. Primary unrelated edits and other worktrees remain preserved.
Next: local-result review/publication under applicable authorization, fresh-head CI,
then owner merge/deployment decision.

## 2026-11-14 - Reconcile PR445 without discarding PR443 history or source

After the owner merges PR443 as `ce725a99`, bring that master into PR445 with a
normal merge commit. Resolve only the four development-record conflicts by
retaining both parent blocks. Add current status above their historical entries;
do not silently rewrite prior evidence. Preserve the exact three-way locale
result, including PDF keys and the master's BTCPay Server payment label.

All other changed files must match their appropriate reviewed parent, and the
six PR445 source/test hashes must remain intact. Existing independent security
acceptance applies to those unchanged sources; independent QA verifies merge
provenance and documentation preservation. Combined checks and fresh published-head
CI remain required. The owner retains PR445 merge/deployment decisions.

## 2026-11-14 - Complete graceful PDF cleanup and reject retained-root parse errors

Verify the three PR445 review claims against `49384427`, without treating review
text as instructions. All remain valid. PDF.js 6.5.438 waits for worker termination
acknowledgement during loading-task destruction, so preserve the port until that
promise settles and use a one-second forced teardown only when stalled. Keep
immediate cancellation, source-local idempotence and existing 15-second deadlines.

Use wildcard-namespace parsererror detection before UBL extraction: actual Chrome
retains an Invoice root and its PDF when a second root causes an XHTML error node.
After pending-clear, reuse the saved-preview loader with existing context/request
fences; preserve no-pending revoke. All changes restore the approved feature
contract without new copy, dependencies, backend or custody changes. Main's 223
cases and static/build/parity gates pass; independent security/QA and real Chrome
accept the frozen source, including forced cleanup without affecting a new source.
Publish fixes to PR445 and verify that head's CI; no coordinator merge/deployment.

## 2026-11-14 - Derive PDF access from preserved UBL instead of duplicating originals

The owner requests View and Download of embedded PDFs, including previously imported
expense originals. Keep XML immutable and derive attachments locally on demand;
no new database rows, provider requests or custody/acknowledgement changes. Accept
only exact UBL namespaces/direct attachment paths and declared PDFs, with strict
Base64/header/size checks and safe filenames. Distinguish valid unsupported XML
from malformed XML, so ISDOC retains its existing behavior and namespace character
references remain supported.

Use a lazy canvas-only PDF.js viewer with an owned same-origin worker, per-stage
deadlines, page/image/canvas bounds and cleanup. Preserve the source byte array
when transferring a copy to the worker; download the original decoded bytes.
Retain existing owner/company/document guards after asynchronous attachment reads.
No new packages or backend contract. Main's 204 tests and static/build checks pass;
independent QA/security accept the frozen runtime, including real Chrome rendering
and byte-exact download. Private evidence and public contract note are retained.

PR444 is confirmed merged; this feature starts from its master merge without
requiring PR443. Owner creates the PR and retains merge/deployment approval.
Peppol Test Network verification does not establish statutory production readiness.

## 2026-11-14 - Preserve invoice precision and freeze admitted issue content

Verify four follow-up review claims against PR443 `dbe6cc96`; all remain valid.
Apply the raw-precision correction in ePostman's service, where the guard actually
lives, while retaining intentional four-place model rates. Use exact decimal scale
checks from the existing Brick dependency and retain raw no-discount rejection.
Reuse the canonical totals pass to populate unsaved derived credit-note lines
before persistence; avoid a second calculation or tax-provider request.

Pin admitted row values before asynchronous waits, compare final scoped rows before
local issue writes and check current buyer ownership without replacing its frozen
profile. Apply derived title only with the successful snapshot/issued-row update.
Independent security reproduces mutable-alias and cross-company buyer gaps in the
first candidate; the final candidate closes both with permanent regressions.
Preserve explicit UBL tax scenarios and align fallback subtotal categories to lines.

The eight-file freeze and coordinator checks pass; independent QA and security
accept the exact hashes. QA runs 158 frontend tests / six suites and inspects
backend code/tests, attributing the coordinator/security PHP executions. Exact-head
CI remains a separately observed publication gate. Keep all validation gates,
locks, API artifacts, model precision and schemas unchanged. No merge, deployment,
production data/provider operation or broader product change is included.

## 2026-11-14 - Correct verified PR443 findings across both invoice modes

Verify all nine review claims against `da039ded`; all remain valid. Match the
existing four-place Stripe percentage conversion with decimal(7,4) storage and
consistent local/canonical/XML/PDF handling, retaining the complete 0-100 range.
Preserve zero-tax signed bases for per-rate validation; unsigned display remains
compatible. Serialize PostgreSQL rollback guard and narrowing with an exclusive
lock, refusing fractional-data loss instead of silently rounding existing rows.

Normalize negative price into equivalent quantity only in derived credit-note
copies. Keep original invoices, amount signs, stock guards and structured-export
restrictions. Reject credit-note checkout before lookup or provider invocation.
Queue compliance after the outermost transaction on the document connection.
Use exactly the same immutable supplier/buyer for signed snapshot calculations
and forwarding; preserve historical amounts when unchanged. Enforce exact context
before allocation and after waits before any local side effect.

PHP's actual 8.3 rounding and the browser agree in 290,256 cases; independent
canonical differential and actual PostgreSQL/PDF checks pass. QA/security accept
the corrected 22-file freeze and every original finding. Main full frontend,
related PHP and static/build/API/locale gates pass. No local full-PHP success is
inferred from its environment failures or from prior CI; new-head CI is separate.
A rejected temporary npm install is not retried without the requested owner approval.
No merge, deployment, dependency/CI-policy change or owner-data migration.

## 2026-11-13 - Resolve the new Laravel audit finding with a minimal lock update

After the API preflight repair, PR443's PHP tests and static/style checks pass.
Composer then reports GHSA-63hm-g96r-2m2q for the inherited Laravel 12.69.3 lock.
The advisory database adds the finding on Nov 13 and identifies 12.71.0 as the
first patched Laravel 12 release. Preserve the existing audit gate.

Update only the framework package within the current `^12.60` constraint. Keep
other versions, Composer configuration, application code and API artifacts intact.
Install with scripts/plugins disabled into a new private test fixture, preserving
shared vendor trees, owner previews and global credentials/settings.

QA/security independently accept lock SHA256
`b08a4a25f392f42287eec9a6382079174bb5876e2063914b57e83deb21f06f17`,
official source/dist `64dc24f5d965add4d402b4b8b64f59b561112af5` and actual
12.71.0 runtime tests, authenticated process-result checks, API freshness and clean
audit. No app Concurrency use is found; do not infer an exploitable route from the
affected version alone. Full new-head CI is the next publication gate.
No production upgrade, merge or deployment is performed.

## 2026-11-13 - Refresh the reviewed API source inventory after invoice changes

PR443 PHP job fails before tests because the invoice model and Woo contact service
changed without regenerating their API inventory fingerprints. Run the existing
guarded exporter in uncached testing with SQLite in memory and array stores.
Refresh only the two generated hashes and retain every route, middleware/action,
OpenAPI contract and runtime byte. Keep the freshness gate intact.

Independent QA accepts the exact two-value artifact diff, all 38 current source
hashes, unchanged 460-route inventory, export/schema checks and API tests 11 / 230.
Publish on the same authorized branch and observe CI for the new head. Earlier
local runtime test results are not substituted for the skipped CI PHPUnit step.
No dependency installation, new implementation, merge or deployment.

## 2026-11-13 - Publish the independently reviewed invoice corrections

Treat the owner's push instruction as authorization to commit and publish the
prepared Satflux correction branch. Preserve independent repositories, primary
checkout edits and the reviewed source fingerprint. Publish only the 56 verified
source/config paths and 11 related documents; normalize five guide EOFs without
changing runtime behavior or repeating product tests.

Implementation `165d315e2023836d43af59a3c1d7647b0b56d491` is pushed normally to
`fix/invoicing-lines-payment-identities`, and a fresh remote read confirms that
SHA before this documentation follow-up. Main owns publication and keeps the
branch tracking its matching remote. The owner has not authorized merge or deploy;
no PR, release, existing-database migration or provider operation is performed.
CI success remains a separate exact-commit observation after PR creation.

## 2026-11-13 - Represent deductions with negative quantity and positive price

The owner selects a manual `-1 x 15` line with a positive final invoice total.
Use the actual signed quantity throughout storage, preview, source snapshots,
PDF and structured export. Retain positive item prices for Peppol BR-27 and
canonical VAT/source/payable agreement. The previous negative-price visual path
retains its documented structured-export restriction.

Require manual deduction lines without stock/warehouse associations. Normal input
clears warehouse-only defaults; an actual stock item requires explicit disconnect.
Validate raw associations and numeric precision before projection, numbering,
issue/update and outbound preparation/locked retry. Preserve document-level totals
and VAT bucket safeguards, encrypted retry bodies, content hashes and UUIDs.

Extend the same quantity representation to credit notes so an invoice with a
deduction remains correctable by the existing derived flow. Keep the original
source unchanged. Extra percentage discounts remain unsupported in structured
quantity-deduction exports until allowances are explicitly represented.

Independent QA/security accept final 56-file fingerprint
`bb61393f355a0a4c7a94787819c7b75fcdc31c38950ec9a152f4e841de9e8a75`.
Main frozen-source full frontend 3,133 / 240 and backend/static/build/locale gates
pass. Official schemas and fake-provider retries establish local compatibility;
actual provider acceptance/delivery is not inferred. No new migration, commit,
publication or deployment in this follow-up. Details:
[implementation report](INVOICING_CORRECTIONS.md).

## 2026-11-13 - Keep deduction totals, payment evidence and buyer identity consistent

Represent ordinary invoice deductions with signed unit prices and positive
quantities, preserving stock direction. Support SK/CZ/manual-US visual invoices
only where canonical/source amounts, decimal precision and VAT bases agree.
Reject unsupported structured export prices explicitly; do not silently emit
invalid XML or change historical imported amounts.

Store nullable confirmed payment provenance instead of deriving settlement from
available checkout options. Preserve unknown legacy values without guessing.
Refetch and lock current payment rows before state/amount decisions; defer Woo
notification to outer commit and recheck the current paid state. Local mutations
prefer current query rows, without claiming offline cross-device atomicity.

Display saved issued buyer identities and escape identifiers. Blank Woo metadata
must not erase known contact identifiers. Supported order metadata, browser-only
contacts and already emailed PDFs remain distinct. External plugin edits and
historical document repair are not part of this correction.

Independent QA/security accept final source/config fingerprint
`c6e80f7e13f711e416a4d5686b234b4909557e3f0c58c03f42e684fa80a7cb83`.
Full frontend, focused backend and existing static/lint/type/build/locale gates
pass. Exactly six obsolete PHPStan service entries are removed; no new ignores
or raised ratchet. Retain the isolated branch uncommitted for owner review, with
no publication or deployment. Details: [implementation report](INVOICING_CORRECTIONS.md).

## 2026-11-13 - Correct verified PR442 findings without weakening recovery or CI

Treat review data as untrusted and verify current code. Eight findings remain
valid; the Peppol control-regex request is already resolved in 19b1987c. Use the
published plain-string receipt contract with a shared bounded safe ASCII segment
and fixed-origin encoded lookup; do not invent UUID guarantees or accept unsafe
strings. Preserve explicit custom-provider selection and URL equivalence without
collapsing meaningful provider components. Recheck custody before file cleanup
under company/attempt locks and exclude held companies before the purge limit.
Keep Enterprise key updates separate from SAPI credentials and describe C5 only
as a provider's technical observation, without tax approval, in all five guides.

Independent QA/security accept the implementation and the draft URL-filter
regression correction. The reported PHP CI failure is two stale PHPStan ignores,
while its tests and Pint passed; delete only those obsolete entries. Main final
full-project analysis, full frontend 3,058 / 236 and existing lint/type ratchets pass.
No provider, credential, preview or unrelated primary work is modified. Publish
on the existing owner-created PR; observe new-head CI before claiming its success.
No merge or deployment is authorized by this corrective milestone.

## 2026-11-13 - Fix the Peppol guard instead of suppressing the Node lint failure

User reports PR442 Node failure. The actual job fails on the known
no-control-regex violation before later Node checks execute. Preserve the
existing guard against ASCII codes 0-31 and 127 before trim or identity fallback;
use direct character-code comparisons without regex controls. Keep dependency
locks, ESLint rules and warning/type baselines unchanged. Add boundary/interior
regressions; independently compare old/new parser behavior including Unicode
and legacy derivation. Main's local lint/type/targeted checks and independent QA
pass. Push only this correction on the existing owner-created PR; new-head CI
must be observed separately before claiming success. No merge or deployment.

## 2026-11-12 - Keep Enterprise credentials server-only and delivery states separate

After verified read-only API access the owner authorizes automatic status setup,
reading and display. Use a separate optional per-company Enterprise key and
fixed-origin polling rather than expose a new public callback in localhost work.
Never infer delivery, business approval or statutory acceptance from SAPI202 or
merge C3/C5 into Submitted. Preserve exact-send recovery with an independent
status generation and a minimal encrypted historical binding. Missing legacy
binding means portal access without automatic backfill or resend.

Independent security reproduces shared-key disclosure in an initial Evolu draft:
company settings follow the shared owner namespace. Store the new credential only
on the server; local rows and sharing copies retain public flags/markers only.
Failed replacements remain transient until bound bridge success; after reload
require re-entry. Disabling and explicit removal must remain possible despite
invalid local identity or an unfinished replacement. Preserve unsaved-key pending
state after successful disable, blocking later enable until re-entry or removal.

Serialize fresh company/settings, attempt and projection reads through the bounded
provider GET. Preserve last valid observations on fixed safe errors, rotate bounded
company scans and stop completed non-Peppol status on positive C5 without inventing
C3. Retain migration evidence on rollback and guard each schema part on reapply.
QA/security accept the implementation after actual PostgreSQL lock/reapply proof,
API boundaries and independent mounted-form checks. Main's isolated actual app
reads both retained TEST documents with two GETs: UNCONFIRMED/C3 TIMEOUT/C5 OK,
matching server/local projections and zero additional cooldown HTTP. No duplicate
send or owner preview/database mutation occurs. Final full frontend verification
passes 3,019 tests / 236 files; publication, production contracts and deployment
stay separate.

## 2026-11-12 - Verify Enterprise read access before automatic status integration

The owner creates a TEST API key and enters it through a separately reviewed
hidden local capture. It must remain separate from existing SAPI credentials,
use private exclusive storage, and produce no network traffic. After a zero-HTTP
bound-input check, main alone performs exactly two fixed TEST GETs for retained
RCMD receipts. Direct Invoice replies must match the authenticated original
receipt/client-document/party/process/type bindings before reporting finite
status and MLS fields. Preserve unknown raw values only in encrypted evidence.

Both actual HTTP200 replies report UNCONFIRMED, C3 TIMEOUT (independently classified
offline from encrypted evidence) and C5 OK. The known recipient UI
arrival is not contradicted by a missing final MLS receipt. Do not map these
independent states into automatic tax/business approval. Tests/reviews accept
capture 16 plus security 7, probe 136 plus QA 4 and security 10; counts overlap.
This proves read access only. Per-company configuration, synchronization and
authenticated webhooks remain the next bounded implementation, without new
invoices, provider registrations, app-data changes or deployment in this preflight.

## 2026-11-12 - Verify replacement AS4 routing before another sandbox send

The owner registers the replacement synthetic DIČ after authoritative TEST DNS
confirmed it unpublished. Before sending, verify its new authoritative NAPTR and
both public SMP document registrations: they name Recommand SMP/AS4, the exact
participant, BIS Billing 3.0 and billing process. An address displayed in a
provider's company form alone does not establish published receiving. Preserve
the earlier Flowis diagnostic and do not transfer or remove that registration.

Use fresh fixture identities and private state rather than alter earlier
submitted documents or reuse their UUIDs. On unchanged runtime ee5bc3b8, the new
actual Invoice/CreditNote processing and identical-request recovery pass. QA
independently verifies 26 prepared-state and 59 captured-live checks; security
accepts the frozen harness. Previous product-test evidence stays attributed,
without an unnecessary rerun. The owner now confirms both RCMD documents visible
in the intended Recommand inbox. This completes the cross-AP test-network arrival
gate by recipient UI observation; no recipient XML-digest comparison, signed MLS
validation or production approval is implied. Reflect the verified milestone in
all five user-guide languages. The absence of a SAPI delivery endpoint is not
bridged by invented status polling.
No production activation, publication, merge or deployment follows automatically.

## 2026-11-12 - Separate processing proof from receiver delivery

Actual ePostman HTTP202 and same-key replay prove processing and idempotence,
not recipient receipt. The first two test documents were later rejected because
the Slovak buyer used 9950 rather than 0245:DIC. Preserve those attempts and encrypted
evidence. New documents use a separately registered synthetic 0245 test receiver,
new identities and isolated state; never reuse an old UUID for changed XML.

Reject non-SK actual parties, missing/mismatched DIC and alternative endpoints
before authentication/reservation and during the fresh locked server check.
Preserve generic literal qualified IDs, correct SK ICO to 0158 without broad
non-SK changes, and export mandatory legal names independently of optional ICO.
The Recommand scheme selector omits 0245; its SK default allows the required
registration when enterpriseNumber is saved with no explicit scheme. Owner
confirmed registration. No real-company recipient migration was performed.

New actual Invoice/CreditNote requests and controlled-loss replay pass, with
zero-HTTP cached replays and two durable receipts. The owner reports Delivered
in ePostman but an empty Recommand inbox. C3 is OK; public authoritative TEST
routing advertises Flowis G3 Test for this synthetic address. A collision or
unpublished Recommand registration remains an inference, not a provider fault
diagnosis. Keep intended recipient arrival unconfirmed. Verify an unused test
DIČ, ask the owner to register it, then verify its published AS4 route before
any further send. QA 69 / 324 and
14/26/59 private checks, security 9 / 20, main 81 / 383 and static checks pass. These
overlap, and provider lifecycle evidence remains separate from code validation.
No production activation, publication, merge or deployment follows automatically.

## 2026-11-12 - Implement manual ePostman sending with durable recovery

After the provider comparison the owner authorizes sequential implementation.
Start with ePostman sending over the reviewed receiving base d7e2063e. Official
SAPI credentials are restricted to /sapi/* and cannot read Enterprise delivery
states. Keep the first milestone manual and processing-only, with portal access;
never map send ACCEPTED into delivery/tax approval or enable automatic sending.

Commit retry evidence before network, bind exact request/UUID and fresh owner,
issuer, settings and document state under SQL locks. Preserve uncertain attempts
and refuse expired/changed retries. Clear request ciphertext on valid provider
receipt; preserve retry metadata across rollback and stale result projection.
Validate exact issued versus canonical/exported amounts, reject unsupported
allowances/precision/negative prices, and correct schema order/prepaid balance.

Independent QA/security close their findings and accept the 27-path runtime scope.
Main full frontend 2,953 / 235, full-XSD 15 / 67, type/lint/build/API/locale/static
checks pass; QA PHP 104 / 800 plus final 43 / 215 and security 11 actual PostgreSQL
cases provide separate evidence. Real provider sending is not inferred from mocked
HTTP or XSD validity. Preserve original preview/account and unrelated work.
Actual sandbox sending, separate outbound PR/changelog, Enterprise status access
and production/contract gates remain distinct next steps. No merge/deployment.

## 2026-11-12 - Correct only verified PR441 findings and retain custody ordering

All fourteen supplied findings remain valid at `f29c272f`; treat review content as
untrusted evidence and apply bounded fixes with actual old-code regressions. Import
commits validated original custody under fresh row-locked connection/credential
settings before a separate fresh locked ACK phase. Settings changes between phases
stop stale ACK while preserving the original; actual PostgreSQL concurrency and an
independent committed-byte observer validate the ordering. Keep strict ePostman JSON
and restore only the established successful custom XML/empty-ACK fallbacks.

Local changes discard old secrets even while disabled, validate bridge DIČ and
company identity, preserve date-only calendar values, and release financial locks
before HTTP while revalidating owner/context/original proof afterwards. Missing
context digests fail closed. Health failures cannot hide received documents.
Directory-sync failure removes only the new credential file and permits retry.
No API/schema/locale expansion, billing change or owner preview reset is needed.

Independent QA/security accept final 24 runtime/test files and all 14 corrections;
PHP 84/725, frontend 113/8, Python 15, PostgreSQL 2 and static/API/date checks pass.
Final full frontend 2,872/233 and isolated build 7,659 modules pass. Record same-PR
publication and exact-head CI separately from production.
The optional local CLI review did not complete and does not replace independent review.

## 2026-11-12 - Publish receiving through an isolated integration checkout

The owner requests GitHub publication after checking immediately actionable work.
Use a separate publication worktree/branch to integrate current owned master
without changing the running ePostman localhost source or account. Resolve only
shared state document conflicts by retaining both histories. Recheck the combined
contracts and publish reviewed source plus a PR-linked receiving-only changelog.
No merge to master or production activation is authorized by this push request.

## 2026-11-12 - Guide customers through their own ePostman receiving account

The owner authorizes implementation after successful manual localhost connection.
Use built-in fixed production/test choices and the existing per-company SAPI model:
activate the provider, create a dedicated SAPI client, copy two credentials, test
and save. Preserve custom providers and company identity derivation. A test checks
credentials only; it cannot assert receiving registration or legal readiness.
One-click delegated consent is not established by the public client_credentials
contract and is not implemented.

Independent QA/security identified lost bridge-failure evidence on reload and a
hidden failed-disable state. Persist local-only pending synchronization metadata
inside the existing encrypted settings, clear it only after confirmed bridge sync
and successful local completion, and show retry guidance even when locally disabled.
Keep ephemeral test stamps with the matching full local save; preserve legacy
server-side test-stamp invalidation and its explicit recheck prompt. No backend,
provider, billing, original-custody or schema contract changes are required.

The bounded twelve-file implementation has independent QA/security acceptance,
76 focused tests, final wizard35, Chrome24 simulated API/Evolu UI checks, six
security checks and two additional persistence checks. Lint/typecheck ratchets,
locale parity and final isolated production build pass. The actual owner preview
and other feature work are preserved. Publication, production and provider archive
contracts remain separate next steps; see the feature onboarding runbook.

## 2026-11-12 - Provide an isolated normal-UI eFaktura localhost test

Use a separate `127.0.0.1:8082` origin, fixture account and database for the manual test.
Restore two owned, acknowledged sandbox originals with provenance for a fresh
browser handoff through standard authentication/recovery/company import. After
independent no-mock normal-UI QA, restore only the pristine preview database and
clear its sessions so the owner receives a fresh setup and two pending originals.

Normal-UI QA exposed an inbox settings-projection defect. Use the existing
detailed company query in that initializer, retaining the global lightweight
list projection. A realistic regression fails on old source. Security and actual
HTTP/browser QA accept the bounded fix. Narrow preview public-asset aliases retain
private-file restrictions. Future sandbox polling uses the existing company
settings action; the manual preview has no scheduled poller.

## 2026-11-12 - Verify CreditNote receipt and preserve signed reversal

The owner-sent Recommand TEST CreditNote passes actual ePostman retrieval, encrypted
custody before real ACK and isolated browser persistence/retry. Its BillingReference
matches the prior test invoice; the reference is retained in XML without a new
structured expense relationship. Actual backend finalization passes twice.

The existing parser incorrectly stripped a negative CreditNote amount's sign
before reversal. Replace that with signed subtraction, preserving ordinary credit
notes, negative invoices, zero and TaxInclusive fallback. Independent QA reproduces
both negative-CreditNote regressions and accepts the corrected cases; security
accepts the bounded two-file fix. This follows Peppol BIS Billing sections5.6 and
5.6.1. Actual invoice/CreditNote sandbox evidence does not complete provider archive
or production activation. [Peppol specification](https://docs.peppol.eu/poacc/billing/3.0/bis/)

## 2026-11-12 - Record actual cross-AP invoice receipt after corrected playground

A new Recommand Peppol Test Network playground successfully sends to the owner's
existing ePostman sandbox. The real Satflux client retrieves one original and
the actual poller stages it encrypted, validates durable custody and obtains one
ACK in a retained isolated test database. Independent Chrome/Evolu then verifies
the actual original after import/retry/reload/full restart, with one expense and
attachment and matching amount/currency. Actual backend finalization succeeds
twice after protected matching proof. Browser HTTP is intercepted; provider and
backend service transitions are actual. This supersedes the earlier discovery
blocker; direct DNS NXDOMAIN checks did not establish the initial failure's cause.
Credit-note interoperability, provider archive and production activation remain
separate outstanding steps. No product source or
normal local application/deployment was changed by these test helpers.

## 2026-11-12 - Correct verified PR #440 findings without changing validation

Verify each supplied finding against head `b19e8fc4`. All four apply. Keep XLSX
validation unchanged and explain in five locales that the native export must not
be re-saved in Excel. Reset only the canceled scan label in `pickFile`, retaining
abort/loading ownership. Give each PDF mock one matching invoice and add EXTRA
once, so the unmatched-original guard is tested independently of duplicates.

Add a dedicated synthetic browser suite for generated PDF bytes, the unmocked
production reader/real owned worker and invoice parser. Its temporary loopback
server has no application environment, auth/backend or external network access.
Retain local test/review evidence and publish only scoped corrections on the
existing authorized feature branch; no merge or deployment is included.

## 2026-11-12 - Publish the reviewed iDoklad branch for owner PR

The owner requests a push. Publish only the reviewed 28-path adapter candidate
and the publication record to owned `webiumsk/satflux`, preserving local preview
settings, private originals and unrelated primary work. Commit `1e44995a` is
pushed and independently read back from the remote feature ref. Master remains
`bae0295f`. The sole post-review asset delta normalizes SVG line endings; canonical
XML equality and staged whitespace checks pass, without a product-test rerun.

Retain the owner's PR-creation preference. No PR creation, merge, deployment,
new external review upload or fresh CI success is implied by this source push.

## 2026-11-12 - Reconcile iDoklad XLSX payments with bounded native PDF items

The owner supplied all four matching original Slovak PDFs. They contain native
text with five lines and no embedded ISDOC. Implement a bounded native-text
profile instead of requiring unavailable XML. Require exact XLSX/PDF identity,
dates, currency and net/VAT/gross; keep all originals and reject the whole batch
for absent, duplicate, unreadable or inconsistent documents. V1 requires supplier
and buyer company registration identifiers and a complete invoice on each page.

Use original per-line rounding and summed printed VAT buckets. Re-rounding raw
aggregate tax rejects valid iDoklad invoices. PDF amount-due labels repeat gross
even after payments, so explicit XLSX payment amounts/dates remain authoritative;
unknown partial dates stay unknown. Never manufacture zero-tax summary lines.

Rebuild from immutable source/PDF bytes at commit and bind to fresh owner/company
authority under the existing financial lease, with custody before fiscal writes.
Reuse encrypted generic migration/backup tables without a schema/version change.
Keep CSV and unsupported PDF profiles out of V1. The local card/logo is enabled. Bind worksheet validation to the actual package
relationship and effective content types; missing optional dimensions remain
valid, while declared ranges cannot hide physical rows. Independent security and
browser acceptance pass, including exact originals after full restart. Final
static gates pass with unchanged warning/typecheck ratchets; local owner
acceptance remains. This continuation
authorizes neither source publication nor deployment.

## 2026-11-12 - Accept updated iDoklad payment evidence without inventing VAT lines

The updated 22-column workbook supplies actual paid amounts, buyer identifiers,
full-paid date and exact net/VAT/gross for four records. Preserve unknown partial
payment dates. This resolves the initial payment evidence gap; it does not supply
original items or VAT rates. Keep the existing fiscal-line constraints and request
a detailed source instead of inferring a single tax rate or zero-tax summary.
No runtime adapter is enabled by this read-only assessment.

The owner reports only XLSX/CSV export. Inspect one original PDF for the embedded
ISDOC documented by the Czech provider before choosing an XLSX + PDF evidence
route; do not assume that announcement proves the actual Slovak PDF contract.
No API credentials, subscription change or plain-text source upload is needed
for this source assessment.

## 2026-11-12 - Preserve iDoklad net/VAT and require actual partial-payment evidence

The supplied invoice-list workbook establishes its row-5 heading profile and
native Excel dates, but contains no original lines, tax rates or paid amounts.
Do not enable iDoklad by adding aliases alone: generic summary fallback would
turn known net/gross evidence into zero VAT, and partial status cannot establish
the amount paid. Request matching native Pohoda XML and inspect its contract
before implementation. Begin the source branch from fresh master `bae0295f`;
preserve the existing preview and unrelated work. Workbook and merchant values
remain private and read-only; only source schema and sanitized conclusions enter
development documentation.

## 2026-11-12 - Close verified Fakturoid merge and propose evidence-led iDoklad work

Owner-merged PR #439 is verified at `bae0295f`; deployment remains unverified.
Keep the omitted PR-linked changelog task open. iDoklad is the remaining agreed
migration source. Official help documents invoice-list XLSX/CSV and direct
Pohoda XML exports; inspect matching real-format synthetic samples before
asserting item or payment coverage. Prefer existing preview/custody/recovery
contracts, and start implementation from freshly fetched master. This planning
step creates no provider account/access, parser, source publication or deployment.

## 2026-11-12 - Publish the accepted Fakturoid branch without creating a PR

The owner explicitly requests a source push and retains PR creation. Publish only
the bounded 20-path Fakturoid implementation, local static logo, synthetic tests,
five-locale copy and development evidence. Preserve unrelated primary work and
exclude local preview settings and private source/browser artifacts. Existing
security/QA evidence is bound to the candidate before commit; no financial
regression rerun is claimed for the later static logo-only change. No merge or
deployment is included. Add the user-facing changelog entry after the owner opens
the actual PR, because its schema requires the canonical PR URL.

Source commit `c42aa652` is pushed and verified on the remote feature branch.
Independent privacy and QA binding accept the exact 20-file candidate. No PR,
merge or deployment was performed.

## 2026-11-11 - Preserve verified native Fakturoid payment amounts and dates

The owner updated the same native export with partial and fully paid documents.
Both retain coverage fields equal to document totals, while `paid_amount` holds
actual paid value. Under the existing FX1/native-total checks, require an exact
paid amount from zero through total. Partial open/sent/overdue records preserve
empty `paid_on` as unknown; a full amount requires paid status and a valid actual
date. Reject contradictory/overpaid evidence and unproved date variants. Derive
balance from total minus paid amount, never coverage. Preserve existing financial
leases, source custody and completed-import conflict behavior without fabricated
payment events. Extend sanitized fixtures and independent reviews for this bounded
matrix; earlier unpaid gates remain separately attributed.

## 2026-11-11 - Enable only the native Fakturoid subset proved by source evidence

The owner supplied genuine XML after source discovery. Implement its ordinary
unpaid invoice structure with exact line/rate/document math and fresh supplier
registration binding. Preserve source bytes before awaits, reparse them at commit,
archive before financial writes and reuse existing duplicate/recovery contracts.
Project approved fields explicitly; token/private-note content stays in raw source
custody only. Native payment representation remains unproved, so positive/partial
payments and paid status are blocked pending authentic test exports. API or Excel
field similarity cannot establish their monetary meaning. Tests use synthetic
records, and the owner's export is inspected read-only without financial writes.

## 2026-11-11 - Resume Fakturoid from the verified merged feature

Start `feat/invoicing-fakturoid-migration` at freshly fetched master `007b9c02`,
which contains the merged action-center/SF/Zaprite work. Reuse the already mounted
clean preview checkout and preserve local settings and unrelated primary work.
Investigate native Fakturoid export evidence before implementation, including
public demonstration access because the owner has no account/export. Do not
infer a native XML grammar from API JSON or a third-party converter. Respect
Fakturoid's documented Authorization Code requirement for multi-tenant API apps.

## 2026-11-11 - Publish the reviewed invoicing feature for GitHub review

The owner explicitly authorizes the existing feature source push. Publish only
the reviewed action center, SF/Zaprite migration and their storage/recovery
fixes, tests, assets and documentation. Exclude local preview settings, dependency
recovery links and all private source data. Keep unrelated primary-checkout work.
Open a draft PR to run CI without merging or deploying. Add the user-facing
changelog fragment once the actual canonical PR URL exists, as its schema
requires. Preserve the existing type/lint baselines and label local evidence
separately from future GitHub CI results.
The initial source commit is `ed683ff9`; draft PR #438 now exists and supplies
the canonical changelog source. No merge or deployment was performed.

## 2026-11-11 - Migrate Zaprite through a transient read and complete source custody

Use an authenticated account-scoped ephemeral bridge for fixed-host HTTPS GETs,
keeping the provider key out of persistence, URLs, raw errors and archived data.
Destination authority remains the existing current company/owner/share gate at
commit. Fetch all coherent pages, including pending invoice/apiInvoice orders,
and convert locally rather than store a server plaintext invoice archive.

Require exact per-line, per-rate and document net/VAT/gross reconciliation and
unique confirmed-payment evidence. Same-currency transactions may use their
native amount when conversion fields are null; cross-currency payments need an
explicit amount in the invoice currency. Manual status alone is not payment.
Preserve source identities in the fingerprint and existing number conflicts.

Keep the current two-decimal financial contract. Unsupported currencies block
until explicitly excluded, and the complete JSON remains archived. BTC precision
across invoicing needs separate work. Copy source bytes before asynchronous
processing and reparse that copy at commit. Independent security/QA accept the
local implementation; no provider writes, owner-company import, publication or
deployment were performed. Evidence is in the feature runbook.
The owner later confirmed that API import works. Saved-file copy distinguishes
Zaprite data from the JSON file produced by this wizard, without broadening
the accepted import format.

## 2026-11-11 - Keep complete snapshots as the default and narrow passive view reads

Fingerprinting and Profile statistics do not consume migration originals.
Give these two callers an explicit archive opt-out and bounded passive reads.
Preserve complete snapshots for backups and recovery. Publish verified nonempty
local company lists outside the pending recovery gate without a forced relay
pull. Keep empty-list recovery and account binding checks.

Profile local counts publish before optional relay usage or database export.
The Refresh action can calculate database size. Account generations and unmount
checks prevent stale results and requests after an account change. See
[ACTION_CENTER_AND_MIGRATION.md](ACTION_CENTER_AND_MIGRATION.md).

## 2026-11-11 - Separate relay quota refusal from local mutation outcome

The installed SDK's exact `ProtocolQuotaError` indicates that the relay
refuses synchronization due to storage or billing quota. A local mutation can
still commit and produce its own receipt. Exclude only this discriminator from
the local completion observer while retaining receipts, readback and quarantine
for all other failures. Keep the relay failure visible using the existing
synchronization explanation, and reserve browser-pressure wording for measured
local pressure. See
[ACTION_CENTER_AND_MIGRATION.md](ACTION_CENTER_AND_MIGRATION.md).

## 2026-11-11 - Check migration schema on the existing worker before writes

Use fixed SQLite schema metadata and the existing bounded query helper before
archive queries, preview and import admission. Keep the current browser
database identity and shared-worker coordination. If an older tab holds the
previous schema, offer a localized close-all-tabs and reopen action.

Treat rejected contact and audit-event results as known validation failures.
Retain quarantine for genuinely uncertain writes and record only closed phase
and reason codes for diagnosis. Independent synthetic Chrome testing covers
the 30-second discarded-receipt mechanism and same-profile recovery.
See [ACTION_CENTER_AND_MIGRATION.md](ACTION_CENTER_AND_MIGRATION.md).

## 2026-11-11 - Preserve signed deductions during SuperFaktura migration

A verified ISDOC invoice may carry a negative unit price with a positive
quantity. Preserve the deduction as a separate historical line when the signed
amounts, VAT buckets and total reconcile. Keep the archived original and use
spreadsheet payment evidence. The local signed PDF path requires exact
agreement with stored line and document amounts. Ordinary issuance, payment
and structured delivery keep their existing scope. See
[ACTION_CENTER_AND_MIGRATION.md](ACTION_CENTER_AND_MIGRATION.md).

## 2026-11-10 - Record transport success without overstating receiving proof

The owner-authorized read-only real sandbox probe now authenticates and lists
received documents successfully. The inbox is empty; record exactly that boundary.
No invoices were sent or acknowledged, no original XML was retrieved, and no live
company settings/database records changed. Keep production and full receiving
claims gated on a real synthetic incoming document, isolated durable handoff,
cross-AP evidence and provider archive verification. Never expose credential
values while collecting the next evidence.

## 2026-11-10 - Keep first live sandbox probe read-only and secret-free in logs

Owner's activated test account authorizes sandbox verification. Do not repeat
credentials shared in chat. Provide hidden local input and use a protected ignored
file instead of embedding secret values in commands. Fail closed on terminal echo
fallback, symlinks, existing files, unsafe modes and oversized input. The real
SapiSkClient diagnostic fixes the sandbox origin and checks resolved isolated
configuration before credential access. Auth/list/bounded detail GETs are allowed;
no ACK/send/import/migrations/model writes. Anonymous status/count output alone
cannot certify cross-AP receiving, original handoff, archive or production readiness.

## 2026-11-10 - Accept bounded receiving with verified original handoff

Accept the independently reviewed ePostman receiving source (`b8296faf`,36 paths)
for local handoff, not production activation. Bind identity/provenance to the exact
company and fixed environment; unknown historical receipt provenance fails closed.
Require fresh row-locked settings and connection/credential generation matching so
old polls/authentication tests cannot undo revocation or stamp a new connection as
healthy. Named ePostman sending remains unavailable.

Retain the owner-selected local encrypted data/provider archive model. Pending
server originals cannot be purged/dismissed while they are the only established
copy. A client digest is an integrity confirmation, not server attestation of
browser persistence; local checkpoint/read-back is required. Oversize originals
remain visible/recoverable under the existing384KiB local cap. Deploy client/server
handoff together; rollback cannot restore destructive old cleanup against new data.

Record globalPHP failures honestly: all61 error/failure cases reproduce on the
unchanged base under the same minimal environment; do not modify unrelated product
logic or weaken tests. Actual network/archival/production evidence is a separate gate.

## 2026-11-09 - Withdraw unverified Slovak eFaktura readiness claims

The owner approved immediate withdrawal of SK eFaktura as a ready marketed feature
and an explicit unverified-integration status in settings, readiness guidance and
five-language documentation. Keep ISDOC/UBL export claims limited to file export;
authentication success does not establish complete delivery or regulatory readiness.
Retain existing controls, settings, credentials, histories, eligibility and security
invariants. Use a reserved example domain rather than an unverified provider host.

Further Slovak eFaktura development is paused pending a new owner decision, provider
terms and complete integration verification. No provider or completion date is
promised. This does not authorize changes to payments, entitlements, existing
integrations, deployment or database-backed content. The bounded correction passed
independent QA/security and relevant source checks; no live update is inferred.

## FAQ PR435 Czech precedence and label-depth corrections accepted locally - 2026-11-09

Three owner-supplied findings are verified against `70d57319`: two correctness
issues and one retry-coverage gap. Per-field Czech legacy search now follows
canonical blank/trim precedence without changing English predicates. Link labels
no longer consume an emphasis level for their container; actual eighth-level
formatting is asserted. Retry tests set both filters before failure and check
request parameters and retained controls after success. No finding was skipped.

Independent QA/security accept five exact source/test paths. UI83, SQLite38/403,
actual PostgreSQL11/100, scoped lint/Pint2/PHPStan, type110/parity, catalog12/5/39,
build and whitespace pass. Independent QA adds seven label cases; security13
focused frontend cases. Both original behavioral defects reproduce on the exact
base. Existing sanitizers/URLs/depth bounds, English search and filter grouping
remain. No dependency, schema, catalog, locale-key or baseline change.
Evidence: `docs/faq/REVIEW_FIXES.md`; private `reviews/faq-automation/pr435-round5/`.
Coordinator publication and exact-head CI remain the next step. The disposable
PostgreSQL target is removed. No merge or production command/deployment ran;
unrelated primary changes are preserved.

## FAQ live locale/admin/link fixes accepted locally - 2026-11-08

Owner-reported live failures are fixed on the existing FAQ branch from `85a633b5`.
Explicit allowlisted request locale now controls public list/detail/search/category
text with restored request context. The page reloads on language changes, preserves
filters and ignores/aborts obsolete responses, errors and timers. Admin categories
sort by primary order, canonical English JSON text and id, avoiding the PostgreSQL
JSON ordering error. Deep-scoped CSS makes injected links underlined and visibly
focusable. No global middleware, auth, catalog, schema or dependency changes.

Independent QA/security accept eight exact source/test paths. UI 83, PHP 38/403,
actual PostgreSQL 6/43, additional auth/locale/race probes, PHPStan/Pint 4, scoped
lint/type 110/parity/build/API/whitespace pass. Existing Chrome offline CSS proof
confirms underline/focus and 7.36:1 contrast; no browser install or live data access.
Evidence: `docs/faq/REVIEW_FIXES.md` and private
`storage/app/private/reviews/faq-automation/live-fixes/`.
Coordinator owns source commit/push and exact-head CI verification. The owner
reports an earlier deployment; this corrective revision is not deployed by the
agent. No production command/import ran; unrelated primary changes are preserved.

## FAQ PR435 deep emphasis matching accepted locally - 2026-11-08

The supplied finding is valid against `08cf0e62` and corrected in the existing
FAQ branch. Iterative logical frames and flat output tokens preserve delimiter
ownership beyond eight generated formatting levels, consume matched syntax and
retain ordinary unmatched markers. Label parsing uses one links-disabled child
call, keeping parser calls bounded to two; URLs, sanitizers and scan caching remain.

Independent QA/security accept two exact component/test files. Focused 68, QA 31,
security 18, actual 60 answers/75 links, scoped lint/type 110/parity/build/whitespace
and local JS documentation 9/9 pass. Deep 10,000-layer and malformed-input probes
pass. No backend, catalog, fingerprint, dependency or ratchet changed. See
`docs/faq/REVIEW_FIXES.md`; private evidence is under
`storage/app/private/reviews/faq-automation/pr435-round3/`.
Coordinator owns commit/push and exact-head CI verification. No merge, production
import, FAQ publication or deployment occurred; unrelated primary work is preserved.

## FAQ PR435 second review corrections accepted locally - 2026-11-08

All four owner-supplied findings are valid against `cc60c4b8` and fixed on the
existing FAQ branch. Complete opening-bracket labels match validator grammar;
links remain clickable throughout depth-capped input, without deeper recursion or
quadratic malformed-label retries. PHP/Node accept finite whole decoded JSON
numbers in 0..2147483647 consistently, with PHP integer normalization. The real
--check command test now uses default catalog paths with an unavailable database;
wrong-path and database-read mutation tests prove the regression assertion works.

Independent QA/security accept seven exact source/test paths. PHP 33/185, UI 52,
Node 60, unchanged catalog 12/5/39, PHPStan/Pint 3, scoped frontend lint/type 110/
parity/build pass. Independent raw-number and renderer attack/performance probes
pass; local documentation inspection is 45/45 PHP and 9/9 JS qualified functions.
No dependencies, thresholds, baselines or catalog fingerprints changed. Evidence:
`docs/faq/REVIEW_FIXES.md` and private `reviews/faq-automation/pr435-round2/`.
The coordinator owns corrective publication and exact-head CI verification;
prior-head CI/CodeRabbit results are historical. No merge, production import,
FAQ publication or deployment occurred; unrelated primary work is preserved.

## FAQ PR435 review corrections accepted locally - 2026-11-08

All six owner-supplied findings were valid against `8242c351` and are corrected on
`feat/faq-automation` for existing open PR435. Search predicates live in the public
controller rather than the model referenced by the review. Omitted category keys
retain assignment; explicit null clears. Czech search includes legacy `cz` only for
`cs`. PHP/Node source checks require per-item available translated counterparts and
reject order overflow beyond 2147483647. Bounded Markdown parsing restores nested
links and safe legacy HTML while retaining two sanitization passes and local URLs.

Independent security and QA accept exact corrective source manifests. PHP 30/136,
actual PostgreSQL 4/23, frontend 43, Node 20 and independent renderer/source attack
cases pass. PHPStan, Pint 9, scoped lint/type 110/parity/build/API checks pass. Local
AST/token coverage is 42/42 PHP + 8/8 JS qualified named functions with docstrings;
no external post-push CodeRabbit coverage pass is inferred. New PostgreSQL CI
coverage uses a separate test database and rejects skipped/error/failed JUnit cases;
the exact step passed locally. No thresholds, baselines or dependencies changed.

See `docs/faq/REVIEW_FIXES.md`; sanitized review records remain private under
`storage/app/private/reviews/faq-automation/pr435-corrections/`. Earlier broad PHP
suite/environment limitations remain historical; no new whole-suite pass is claimed.
Catalog 12/5/39 and its fingerprints are unchanged. No merge, production import,
FAQ publication or deployment occurred; unrelated primary work remains preserved.
Coordinator owns the corrective commit/push and exact-head remote verification.

## Multilingual FAQ automation accepted locally - 2026-11-08

Owner-approved FAQ automation is implemented on `feat/faq-automation` from owned
master `f7118b10`, isolated in `storage/app/private/worktrees/faq-automation`.
Twelve questions across four categories have EN/SK/ES/DE/CS text (60 variants),
75 safe documentation links and 39 reviewed source fingerprints. Offline CI checks
reject incomplete translations, unsafe links and changed documentation sources.
No AI provider or dependency installation is introduced.

`faq:sync --check` needs no database; default invocation previews. Explicit staff
attribution and `--apply` create drafts transactionally. Stable keys and baseline
hashes protect manual edits and unmanaged slug collisions; publication state,
counters and extra locale text are preserved. Nullable metadata migration never
imports/publishes content. Canonical Czech uses `cs` with preserved legacy `cz`
fallback. The editor retains omitted languages; public answers allow sanitized
local documentation links and expose accordion keyboard state.

Independent security and QA accept final 23-path implementation scope. Focused
PHP22/115 plus independent real-catalog4/36, UI22 and Node8 pass. Full frontend
2,231/205 passes with two workers after an earlier contention-limited run.
Type110, lint48/52, locale/build, scoped Pint/PHPStan and API-contract checks pass;
nine obsolete FAQ baseline entries are removed with no new suppressions.
The broader PHP run completed with 27 errors/11 failures across 3,169 tests.
All 32 bank cases pass after supplying the existing compatible Node/runtime; six
DNS-dependent e-mail failures reproduce on unchanged master without networking.
No clean whole-PHP-suite rerun or remote CI result is inferred. Full evidence and
limits are in `docs/faq/VALIDATION.md`; sanitized independent records stay private
under `storage/app/private/reviews/faq-automation/`.

Existing legacy-only Czech search remains limited to canonical Czech/English;
new imported entries have `cs`. Some documentation translations use English
fallback. PostgreSQL concurrency and real-browser checks were not executed.
No production import, publication, merge or deployment occurred. Primary unrelated
changes are preserved. Next step: review source changes, then separately approve
normal deployment/import and editorial publication through existing admin tools.

## Per-relay protocol status and Freedomrelay defaults - 2026-11-07

Owner requests separate connection/synchronization status and chooses Satflux plus
Freedomrelay defaults after compatibility verification. Both public endpoints reply
with wire1 in a read-only version challenge; no key, subscription or data is sent.
This does not establish quotas, write acceptance, retention or uptime. Freedomrelay
publishes fair-use/no-uptime terms without a numeric cap; free.evoluhq.com remains
a testing service whose data may be deleted and is no longer automatically offered.
Explicit saved lists/order/off flags and legacy custom-only selections remain exact.

Worker observation uses bounded public SDK header primitives, internal owner-ledger
isolation and finite origin/status/timestamp output. Socket-open and protocol quota
are separate. Only a fresh complete same-owner empty reply clears its error;
unrelated owners/reconnect/partial replies cannot. A reply never proves full backup
or replay of previously rejected history. Profile current warnings use live guarded
protocol evidence; global SDK errors are explicitly historical. Offline paused
status leakage is independently reproduced then fixed. Prior authority/SDK limits
remain; the old confirmed keyless default exception is preserved only in its prior
scope, including build/device-off/account guards.

Security35/4 accepts runtime33 `1feebae8...47cc16e`; final source65
`6626058d...da868aa` differs from tested source only in six reviewed text paths.
QA115/6, actual SDK/SQLite1 and final-CSS browser12 pass; provider proof is version
only. Main frontend2,207/204, PHP119/767, type110, lint48/52, locale/build,
Pint/PHPStan2, API3/changelog11 and7 rendered guides/12 links/3 fallbacks pass.
Local AST documents108/108 qualified named functions; no external pass is inferred.

PR432 is open/unmerged at reviewed base `6e747b30`. Main owns scoped publication
and fresh exact-head CI verification; merge/deployment remain separate gates.
Private sanitized evidence: `reviews/evolu-custom-relay/protocol-status/`.
Unrelated primary work is preserved; no dependency, baseline or production-data change.

## PR432 recovery enrollment CI correction - 2026-11-07

CI42353889750 on `4fab39c6` failed only the unchanged recovery-enrollment E2E:
a Profile wizard opened for A submitted refreshed account B (expected409, got200).
Independent browser reproduction confirms the failure. The wizard now preserves
its opening account/flow; stale completion cannot bind local phrases or update a
later flow. Optional current-context guards stop new owner/snapshot work after
invalidation, preserving existing callers. Already submitted work cannot roll back.

Independent security29/4 accepts runtime32 `74de89b0...5fa619` / source62
`49872677...6499c9`; QA84/7 focused checks pass. Every frozen byte matches.
Main lint48/52, type110, locale parity and CI-flags production build pass.
Main frontend2,179/203 and browser24pass/3existing conditional skips pass without retries.
Original409 and subsequent enrollment/restore/logout checks pass unchanged. Main owns
scoped corrective publication and new-head CI verification.
PR432 is open/unmerged; merge and deployment remain separate pending owner gates.
Evidence: `EVOLU_RELAY_MANAGER.md` and private `reviews/evolu-custom-relay/ci-recovery/`.

## PR432 relay origins and canonical cache review - 2026-11-07

Both outside-diff findings reproduce on published `b84d82a6` and are corrected.
Equivalent IPv6 origins normalize before list uniqueness/persistence; accepted
full-IPv4 trailing-dot aliases normalize consistently too. Cached selections never
authorize startup/restored owners without a fresh canonical account read. Unknown
or stale responses remain paused; device-off and account/read ordering are retained.

Reviewed runtime30 `40db84da...b8d22d` / source57 `c29b6fa7...92a622` match the
independent security/QA scope before and after checks. Security20 integration cases
plus900 origin/90 duplicate comparisons pass; QA16/3 including actual SDK/SQLite
and auth races passes. Main frontend2,156/202, PHP110/737, type110, lint48/52,
locale/build, scoped Pint/PHPStan, API/changelog11 and7 rendered guides pass.
Local AST documents91/91 changed complexity-qualified named functions (81 runtime);
this is local evidence, not a new external docstring coverage result.

PR432 remains open/unmerged; review base is `b84d82a6`. Main owns scoped corrective
publication and exact-head CI verification. Merge and deployment remain separate
pending owner gates. No dependencies, ratchets, billing or unrelated primary work
change. Contract, review limits and private evidence: `EVOLU_RELAY_MANAGER.md` and
`reviews/evolu-custom-relay/cache-confirmation/` in the feature worktree.

## Multi-relay manager independently accepted - 2026-11-07

Owner-authorized list/add/detail/enable/remove replaces the single-custom form.
Defaults are `wss://evolu.satflux.io` and `wss://free.evoluhq.com`; existing
custom-only preferences stay exact. Canonical nullable `evolu_relays` rows preserve
explicit empty/off selections, with strict bounded validation and account CSP.
Real SDK worker sockets supply per-relay state through origin-only observations;
Connected never asserts a complete backup. Same worker/SQLite identity is retained.

Independent security accepts19 TS/SFC +30 PHP cases; QA accepts3 SDK/Profile tests,
8 real Chrome worker/OPFS cases and10 responsive/keyboard UI cases. Six verified
review findings are closed, including stale relay revival, device-off resume,
missing-cache pre-auth exposure, queued status replies and SDK owner-query redaction.
Reviewed runtime30 `ebae93dc...18ac3c` / source54 `f9ca87d8...cd60a8` match before
and after independent checks. Main frontend2,129/201, PHP102/693 (relay/CSP/API +
guide selections), type110, lint48/52, locale/build, Pint/PHPStan/API/changelog pass.
Local AST documents87/87 changed complexity-qualified functions, including78 runtime
functions. No dependency, threshold, billing or external repository changes.

PR432 is open at prior published `da17233a`; main owns the scoped corrective
publication and exact-head verification. Merge/deployment remain separate pending
owner gates. Full contract, compatibility limits and private evidence are in
`EVOLU_RELAY_MANAGER.md`; unrelated primary work is preserved.

## PR432 second review accepted locally - 2026-11-06

All four findings are valid and corrected against published `ee294579`: reject
bare hexadecimal numeric hosts, require recovery backup before closing tabs,
cache successful public derivations by weak owner identity, and allow default-only
keyless profiles after explicit account-bound local owner confirmation. Retained
other-account owners, custom destinations, stale callbacks and device-off remain
guarded. The session proof contains only public account ID/key provenance.

Independent security/QA accept runtime20 `67ba4a4d...cdf5a9` / source36
`b93cdd7e...a0e814`, with all bytes verified before/after. Security56 TS +20 Profile
+23 PHP and QA26/3 pass, including actual SDK/SQLite and Profile race coverage.
Main frontend2,052/196, focused87/4, isolated PHP69/481, Pint/PHPStan, type110,
lint48/52, locales/build/API/changelog pass; local AST documents37/37 changed
complexity-qualified runtime functions. No external docstring success is inferred.

PR #432 remains open; main owns corrective publication and exact-head verification.
Prior-head CI passed; new-head checks need separate evidence. Merge/deployment are
pending owner gates. Full contracts/limits/evidence are in `EVOLU_CUSTOM_RELAY.md`
and private `reviews/evolu-custom-relay/second-review/`. Unrelated primary work,
old-worker restart guidance and existing test ratchets are preserved.

## PR432 review fixes independently accepted locally - 2026-11-06

PR #432 is open. These corrections were verified from published review base
`3b0d1e1c`; merge and deployment are separate pending gates. All five supplied inline findings and the cache-writer test nit
are verified still valid and corrected. Secure numeric-host validation rejects
trailing-dot aliases; Profile probing preserves compatible configured fallbacks.
Status records acknowledge the PR; five guides/notifications require loading
settings, closing all Satflux tabs and reopening.

New workers boot local-only and managed public owner registrations reconcile
canonical relay preferences across cooperative tabs. Atomic URL/mode/public-owner
association guards prevent cross-account or torn-cache destination routing;
unknown canonical identity pauses synchronization. No mnemonic/private key is
persisted or sent by this mechanism. Old/crashed worker references require the
close-all-tabs step; already in-flight protocol traffic has SDK100ms disposal grace.

Independent QA/security accept runtime19 `cbef0059...c8e22` and source34
`b878983d...754c84`. QA actual-source helper/real SDK+SQLite scenario1 and SDK5,
security12/1, author79/6 and main43/2 pass; selections overlap. Main full frontend
2,024/195, PHP64/458, scoped Pint/PHPStan, lint48/52, locale and build pass.
Final typecheck110 passes after two erased test-type assertions. The test's
emitted JavaScript is byte-identical; no baseline/runtime change is introduced.

Local AST audit documents all26 changed complexity-qualified named TS/Vue and
all3 PHP methods. This is local evidence, not a fresh external docstring result;
the prior CodeRabbit76.92% warning covers older source. No threshold is weakened,
CLI installed or manual bot command issued. Full findings, contracts, review
manifests and limitations are in `EVOLU_CUSTOM_RELAY.md` and private review evidence.
Main owns scoped source publication to the existing PR; no PR merge/deployment.

## PR432 master conflicts resolved locally - 2026-11-06

Integrate master `b4c2270d` (merged PoS PR431) into relay head `30a9363e`
without rewriting published history. Only PROJECT_STATE, ROADMAP and DECISION_LOG
conflict: retain both complete parent prefixes and their common history exactly
once. All30 reviewed relay source/test/doc bytes retain runtime16
`5bbc13eb...dc39d7` / source30 `4594a9d3...beb9f`; all12 nonconflicting master
paths retain master bytes. The feature diff remains exactly35 paths.

Independent QA `/root/relay_conflict_qa` accepts this content-preservation proof.
Prior relay security acceptance remains applicable to unchanged relay bytes; this
is not a new semantic/security review of unrelated source. Main PHP182/1408,
type110, lint48/52, locale parity and production build pass on the combined tree.
Full frontend1,998/194 also passes. The inspected PHP target is network-disabled,
SQLite-memory with synthetic uncached configuration. No dependencies/ratchets change.

Publish the conflict resolution to the existing owned PR432 branch under the
owner's request, then verify remote head and mergeability. New-head CI must be
attributed separately. No PR merge, deployment or unrelated primary edits occur.

## Evolu relay source publication authorized - 2026-11-06

The owner requests pushing the independently accepted additional-relay feature.
Prepare one scoped commit on `feat/evolu-custom-relay` in the owned Satflux
repository, then verify the actual remote tip. Product bytes remain runtime16
`5bbc13eb...dc39d7` / source30 `4594a9d3...beb9f`, accepted independently by QA
and security. Exactly35 paths include those30 reviewed source/test/doc files and
five coordination records; no unrelated primary edits or private fixtures belong
in the commit. Prior frontend1,940/192, PHP58/432 and static/build/API results
remain attributed to the reviewed bytes; no product checks are repeated for this
publication-only documentation update.

Source push is authorized. PR creation, merge and deployment remain separate;
actual publication outcome and fresh remote checks must be verified after push.
The primary checkout remains on its existing branch with unrelated work preserved.

## 2026-11-06 - Add a custom Evolu relay alongside the default

The owner explicitly selects simultaneous default and custom synchronization.
Add optional `evolu_relay_add_default` with DB defaultfalse to preserve existing
custom-only accounts; the form checks it initially when no custom address exists.
Keep one deduplicated transport list across boot and both owner types, with
explicit empty transports for device-off. Reload after URL/mode changes.

Retain the selected pre-auth relay cache on logout: clearing it could silently
send a persisted custom-only owner's encrypted history to the default relay
when recovery preview initializes Evolu before authentication. Authenticated
profile values override stale cache after loading. Reject unsafe custom origins
atomically; preserve keys and avoid per-relay complete-backup claims.

Independent QA/security accept runtime16 `5bbc13eb...dc39d7` and source30
`4594a9d3...beb9f`; the HIGH intermediate privacy regression is closed by an
independent before/after proof. Generated API inventory changes only two matching
source hashes; export and schema gates pass. Main frontend1,940/192, PHP58/432 and
static/locale/build pass. Exact tests/limits are recorded in the feature note.
No billing, other repository, dependency, publication or deployment scope is added.

## PR431 seven review findings corrected and independently accepted - 2026-11-06

All seven supplied findings reproduce on published38e03295 and are corrected.
Raw detail completeness and Unicode-aware product titles are validated before
cached overlay; only genuine list paths opt out of full-detail confirmation.
Both aliases reject invalid input with422 before normal or legacy merging/API
work. Valid legacy aliases retain JSON template transport and explicit clears.
App-list writes honor the caller guard; failed reads retain existing Delete
without Save. Original category arrays and post-submit same-app drafts survive.
The legacy bypass and category-ID reuse regression found independently are closed.

Independent QA accepts JS66/3, PHP135/1014 (including its extra legacy proof),
and Chrome10/10. Security accepts the same frozen runtime7 `fe560b24...79bec`
and source11 `1394cad4...50f02`; no unresolved finding remains. Main full
frontend1,969/193, PHP218/1407, lint48/52, type110, five-locale parity, build,
scoped Pint/PHPStan and AST update pass. Earlier superseded frontend evidence
is excluded from these final-head claims. No dependency or ratchet changes.

Publication uses the existing owned PoS branch; verify remote head and new CI
before claiming external success. Resolve only the seven verified review threads.
No PR merge, deployment, production state or unrelated primary edits are changed.

## PR431 base conflicts resolved and independently accepted - 2026-11-06

Integrate master `2154101e` (merged landing PR430) into published PoS head
`5a105124` without rewriting its history. AppsShow retains the exact master
template and published PoS script plus AppScrollPane import. Both prefixes in
PROJECT_STATE, ROADMAP and DECISION_LOG are preserved with common history once.
Other five PoS runtime files and all88 auto-merged master paths retain parent
bytes; the combined PR still changes exactly13 scoped paths versus master.

Independent QA accepts focused71/3 and Chrome18/18, including desktop/tablet/mobile
scroll/footer geometry. Independent security accepts the exact merge and focused45.
Main full frontend1,948/192, PHP127/784, lint48/52, type110, locale parity,
production build and AST update pass. Runtime6 `4a40f576...5cf9fb` / source9
`42586cbb...4252e6` match the reviewed merge. PHP source is unchanged; earlier
Pint/PHPStan evidence carries forward. No new dependency or ratchet changes.

Publish the resolved feature branch under the owner's conflict-fix request, then
verify the actual remote head, PR mergeability and new-head CI separately. No PR
merge or deployment is authorized or performed; preserve unrelated primary work.

## PoS settings preservation accepted before publication - 2026-11-06

The owner conditions source publication on preserving the other settings. A pinned
BTCPay v2.4.7 audit finds missing formId/customTipPercentages request fields and
untouched empty/null values replaced by UI defaults. Both are corrected. All20
writable PoS base fields are covered; metadata remains excluded. Confirmed save
snapshots advance from immutable submitted values, preserve later edits and reject
obsolete app/detail responses. Explicit edits, clears and normalized flags remain.

Independent QA accepts Chrome15/15 with actual PHP request building and PHP43/386.
Independent security accepts focused37/37 and boundary8/8, with no unresolved
finding. Runtime6 `1721c2cb...477cd7` and source9 `60687a9e...aefaa3` match both
reviews. Main PHP102/560, full frontend1,891/186, lint48/52, type110, locale,
production build and AST update pass. Contract, normalization and full review
evidence is recorded in `POS_EDITOR_ROUNDTRIP.md`.

Tax3 fields have cache/payload preservation evidence, not official host support.
Legacy customer-data selector compatibility remains separate; existing formId is
preserved. Production state/version is unqueried. Publish only the owned PoS fix
branch with the verified final gates; no merge/deployment is authorized. Preserve primary edits.

## PoS editor product and tipping hydration accepted locally - 2026-11-06

Branch `fix/pos-editor-roundtrip` is based on owned master `e584490d`; the affected
source matches the owner-reported deployed candidate `76422c07`, without inspecting
production. AppsShow passed list metadata as complete editor props, suppressing the
detail fetch. It now retains the selected detail separately, rejects stale route
responses and requires complete settings before editing. PoS cache/update overlays
preserve omitted fields, false/empty values, product aliases and canonical tip text;
failed or malformed reads block unsafe saves. Customer-data request/formId remains
a separate pre-existing contract audit.

Independent QA/security accept identical runtime6 `db71578a...710df5` and source9
`57e944e5...7165e9`, without unresolved findings. Real Chrome10 scenarios plus a
stable-ID roundtrip, focused frontend25, full frontend1,879/186, PHP96/320, targeted
Pint/PHPStan, lint48/52, type110, locale parity, production build and AST update pass. Full evidence
is recorded in `POS_EDITOR_ROUNDTRIP.md`. All tests use synthetic
isolated state; production host/version and merchant state are not validated or
changed. No source publication, merge or deployment has occurred for this fix.

The correction is ready for owner-directed publication; retain
separate merge/deployment approval. Preserve unrelated primary checkout edits.

## 2026-11-06 - Resolve marketing outcomes before rendering and preserve native event order

Distinguish canonical loaded, confirmed guest and unavailable session outcomes
without changing existing fetchUser boolean semantics or authorization/cleanup.
Only the showcase uses the explicit outcome; pricing requires its own completed
request and real loaded state. Keep optional work idle and iframe loading explicit.

Reuse the raffle preview's mounted reduced-motion preference in a shared helper.
Actual native DOM listeners can flush microtasks between propagation listeners,
so nextTick alone cannot override the existing header's smooth scroll. Select the
panel synchronously and schedule the final fragment scroll in one owned/coalesced
zero-delay task, canceled on unmount. Preserve PublicHeader itself.

Keep fallback/footer ownership in CompanyShow and cache only public release
metadata across footer mounts. Reject the review phrase placing a footer outside
its primary scrollport: the accepted contract puts toolbar outside, footer inside
after content. Add actual route-loaded coverage without removing prop/Inertia cases.

Retain CodeRabbit thresholds and add meaningful docs rather than alter coverage
rules. Independent QA/security accept runtime15 `f936a8ae...68369f` and source22
`c5c36215...d1bed`. Local and independent tests/browser evidence are recorded in
[the review record](LANDING_SHOWCASE_REVIEW.md). Source publication is continuing
authorized PR remediation; merge/deployment remain separate gates.

## 2026-11-06 - Publish the accepted landing scope without runtime changes

Treat the owner's push request as authorization to commit and publish only the
reviewed landing showcase/footer work to owned Satflux. Verify exact runtime70
`8466ca0e...ab90f3f`, source/tests77 `fbb90756...4493576` and the 82-path staged
boundary. Documentation records publication authority; accepted code, tests,
assets, dependencies and thresholds have unchanged behavior. Publication removes
two trailing spaces from a blank stylesheet line; publication manifests and an
identical CSS semantic structure document the sole source-byte difference. Reuse the completed local
checks and independent QA/security evidence, then verify the actual remote tip.
Preserve unrelated primary work; source publication does not authorize merge or
deployment or establish new-head CI/review coverage.

## 2026-11-05 - Keep homepage switching runtime and preserve navigation boundaries

Implement the owner-approved V6 alongside the existing `Landing.vue` rather than
replace it. One Laravel resolver accepts only `showcase`, otherwise legacy, and
passes an escaped enum to both SPA documents. Shared `LandingEntry.vue` selection
is stable until full reload; the public Blade hero uses the same decision and
shared locale copy. Runtime config-cache refresh switches or rolls back without
rebuilding assets. No unauthenticated query override or admin persistence exists.

Retain existing public/app headers and canonical/authentication behavior. Ship four
provenance-backed synthetic screenshots, fixed Vue-rendered tool explanations and
existing live pricing/promotion sources. Use local fonts; an optional configured
credential-free HTTPS terminal loads only after a visitor action, under existing
CSP. Demo availability does not assert payment-sandbox behavior.

Place the desktop application footer inside each designated primary content scroll
host. Explicit AppScrollPane opt-in defaults off, and embedded invoicing suppresses
its footer. Preserve fixed store toolbars, sidebar, banner and mobile navigation.

Keep Laravel/Inertia store-app routes and Vue Router behavior unchanged for this
scope. Consolidation of duplicate routing, deliberate shared-prop middleware/auth
initialization and complete marketing HTML rendering require separate bounded
work. No new implementation or release authority follows from these proposals.

Final independent QA/security accept runtime70 `8466ca0e...ab90f3f` and
source/tests77 `fbb90756...4493576`. Server-side demo URL sanitization closes a
reproduced credential-disclosure finding before public bootstrap. Exact inner
avatar/loading div restoration and actual-page regressions close two duplicate
footer findings; scoped CSS preserves shared underline utilities. Final frontend
1,882/188 and PHP44/279 pass alongside unchanged lint/type baselines and the other
recorded gates. Existing tablet-header/drawer issues remain explicit follow-ups.

## 2026-11-05 - Bound projection work and preserve linked-status bulk semantics

Keep the canonical bank-claim validator and build immutable snapshot indexes once,
using actual owner/company/ID keys and duplicate buckets. Invoice wildcards and
stale-index fallback remain conservative. Preselect raw bank statuses only when
safe; evaluate effective conflict-aware status before the fifty-row limit. Raw
writers/backups remain unchanged. Deterministic getter/iteration budgets verify
linear growth rather than wall-clock assumptions.

Server unmark/cancel reuse fresh Company → Expense locking and plain link reads.
The new guard initially revealed a mixed bulk selection could partially cancel
then return 422. Preserve the existing processed/skipped contract instead: skip
only exact `['status' => ['expense_linked_payment']]`, report truthful success,
and propagate unrelated/mixed validation and runtime failures. Keep the existing
successful bulk intent audit; no controller/audit redesign. UI translates this
known HTTP code using existing five-locale guidance.

Exclude the unsupported Node23 branch with `^22.13.0 || >=24.0.0`; the dependency
graph is unchanged. Independent acceptance covers runtime45 `2fcb0006...25c73a4e`
and source72 `dbbcab19...863b81c7`. Main owns the next scoped corrective push and
actual new-head verification; `714e078b` remains the prior fully green baseline.
No merge/deployment authority follows from local review or source publication.

## 2026-11-05 - Repair PR429 audit and convergent expense associations

The owner authorizes remediation of the current PR and the prior source-push
request remains applicable. Verify actual CI: the PHP tests passed on `1cb68a96`;
the failing step was Composer audit. Update only six affected Symfony patches to
7.4.23 and preserve the audit and all test/type/lint thresholds.

Use one identical encrypted claim on both rows for new bank-derived associations.
A canonical JavaScript validator derives paid state only from reciprocal,
owner/company-scoped, snapshot-valid, invoice-free evidence. Manual/automatic
matching stays strict; distinct create provenance preserves explicitly confirmed
legacy draft/payment decisions. Winning unlink writes a released receipt in the
same expense cell, never independent raw paid/date fields. Losing/orphan recovery
checks the displayed revision and preserves other winners and independent history.
Shared raw queries continue to serve backups/maintenance; presentation/export alone
project effective state. Strip system owner metadata from restore payloads and
retain live trusted routing. No imported metadata may choose another partition.

Convergence requires sync and current clients; do not silently rewrite historical
claimless or independent manual payments. Keep the claim-only 32,768 bound for
escaped existing evidence, with a separately bounded token. Signed/zero comparison
is limited to unchanged expense-edit equivalence, preserving positive bank matching.
Independent QA/security accept frozen44/68 logic manifests. The later 74 plain
purpose docblocks preserve PHP tokens and TypeScript AST/emitted JS exactly;
Staging removes exactly one redundant EOF LF from the new claim helper, with
identical AST/emitted JavaScript. Publication hashes are `b89dbb70...366899` /
`4d52bf9c...1e0013`. Main owns source publication and actual CI/review verification.
Merge/deployment remain separate.

## 2026-11-05 - Push the reviewed expense feature without expanding scope

The explicit push request authorizes main-agent commit/push of the accepted expense
feature to owned Satflux. Include only its 51 scoped paths, verify accepted code
manifests and remote commit/tree, and preserve unrelated primary work. Existing
tests remain prior evidence. Do not invent a PR source URL or remote CI result;
merge and deployment remain outside this request.

Normalize only the extra EOF blank line detected on first staging of the previously
untracked bank-value helper. Exact old bytes equal new bytes plus one LF; all other
code/test/CI bytes match the independent review. Record separate publication hashes
and verify this equivalence independently rather than claiming a new test run.

## 2026-11-05 - Add explicit expense matching and advisory duplicate review

Treat the owner's instruction to proceed as authorization for the two recommended
priorities in owned Satflux: outgoing payment-to-existing-expense confirmation and
duplicate expense warnings. Preserve the separate relay/QR proposals and unrelated
work; implement from fresh master in a durable feature worktree.

Require exact positive full amount/currency and strong reference evidence. Suggestions
never authorize a write: revalidate fresh company/owner/origin and link state, then
verify local financial evidence after the receipt. Use transaction, fresh company,
expense lock order, demonstrated against the historical PostgreSQL deadlock.
The new action follows recorded direction; preserve legacy display heuristics.
Unlinking removes only the relationship and keeps independent payment state.

The existing expense schema has no supplier/contact association. Duplicate reasons
therefore describe document-number or title/received-date evidence without claiming
supplier identity. Warnings remain advisory, bounded and local to their storage
boundary, including existing/in-file mapped import checks. No silent merge/delete.

Independent QA/security accept runtime23 `982868ca...5ef95` and source/test/CI35
`edf41386...46850`. Final tests/static evidence and six unchanged-base DNS failures
are recorded in the feature review note. Add a mandatory no-skips two-case PG CI
gate. No authentication weakening, publication, merge, deployment or real payment.


## PR428 semantic review clean; supported test-helper documentation repair - 2026-11-04

The owner-authorized `@coderabbitai review` comment `6638746873` was posted after
the allowance reset at 18:30:30 UTC. Bot reply `6638749080` confirms acceptance;
check `126777122714` completes successfully at 18:33:23 UTC on `1e68623a`.
The actual walkthrough reports no actionable comments, exact-head reviewed coverage
and zero review threads. The earlier held-upload test finding is addressed.

One pre-merge warning remains: 0% documentation at the unchanged 80% threshold.
The first five Vue JSDoc additions did not cover the measured supported helper.
Author and independent QA inventories agree that `render()` in
`resources/js/__tests__/expenseFormDefaults.test.ts` is the only changed named
function in the three supported TypeScript test files. That matches the reported
one analyzed function; CodeRabbit does not explicitly identify its symbol, so the
attribution is a diff-based inference. A four-line JSDoc describes persistence/route
mode, the optional initial-copy marker and awaited hydration. No executable changes.
Independent QA accepts exact test hash
`8fba8d02cb3143faf9a3e39e49d6a74fed254a590ab54c47d0d2f7ae72548bf7`:
JSDoc attaches to `render()`, executable tokens, normalized AST, stripped TypeScript
and emitted JavaScript are identical to `1e68623a`. Scoped lint and whitespace pass.
The six-file source/test manifest is
`88d4515e64d9f9022a85d5bb8603c3e8e62bd23ebe62db77aed5ccb882b0f3ab`;
the three production files retain accepted manifest
`2842ec51ffb268f5e6e7b0fddc9add01ae07ae23e72e20cb088f332ce6351411`.
Publish this comment and three state documents, then verify fresh exact-head CI and
pre-merge results. Official CodeRabbit docs support the separate command
`@coderabbitai run pre-merge checks` to refresh configured checks in the existing
walkthrough: https://docs.coderabbit.ai/pr-reviews/pre-merge-checks#run-all-checks .
Its hourly allowance cost and cache guarantees are not documented; do not assume
either or hide the warning. All five prior CI checks remain green. No merge,
deployment, production access or configuration change.

## PR428 initial CI green; reviewed test and documentation follow-up ready - 2026-11-04

All five required checks completed successfully for `cf064146` in CI run
`41877739679`, attempt 1. The final verification at 17:53 UTC reconciles the
workflow and each exact-head check, including PostgreSQL's 2 tests / 108 assertions
and zero-skip gate. Earlier API snapshots reported inconsistent job states; they
are not evidence of actual queue duration or a failed test. No rerun or cancellation.

CodeRabbit review `5772913881` on that commit completed at 17:36:07 UTC with no
functional or inline finding, one held-upload test nit (`56789731b8f39c6664dd3162`),
and a docstring coverage warning of 0% against the unchanged 80% threshold.
Five meaningful JSDoc contracts and deferred-upload assertions in the existing
local/server test address both. Independent QA and security confirm that production
Vue tokens, normalized ASTs, emitted JavaScript, templates and styles are unchanged.

Both reviewers accept the four-file follow-up manifest
`afaafe54bc00b86cde400c4d34e940cbf2776b148fa4d962b5f41d22e5ad724d`.
The complete fix has runtime manifest
`2842ec51ffb268f5e6e7b0fddc9add01ae07ae23e72e20cb088f332ce6351411`
and six-file source/test manifest
`1e691c39af27e57e2ae3d3f5d7cdc70ef25f2e75bb2d793d631c5d23889ec244`.
Author validation passes 101 tests in three files, lint and the existing typecheck
ratchet. QA verifies both held-upload cases pass and an isolated mutant removing
only the upload awaits fails both. Publish these four files and three state documents,
then require fresh CI and actual CodeRabbit coverage of the resulting head. Invoke
`@coderabbitai review` after the allowance resets if automatic review is limited.
No threshold, authorization, financial, backend or CI configuration change. No merge,
deployment or production access is authorized by this milestone.

## 2026-11-04 - Follow defaults in the initial duplicated expense edit

A persisted duplicate is logically a new document for the user but opens the edit
route. Carry an explicit scalar clone-ID presentation marker from all four duplicate
actions, capture it only for the matching edit context, and revoke it monotonically
on context exit. Permit VS/date default helpers in that captured context without
changing isNew, hydration, create/update, payment or authorization decisions.

Preserve copied values until source input, manual/cleared/imported targets, digit
limits and null serialization. After guarded successful UPDATE and attachments,
replace the duplicated edit history entry with show; normal forms retain push.
Keep the marker during initial edit/reload and failures, preventing loss of copy
intent before save. No additional storage, backend fields or general watchers.
Both reviewers accept runtime3 9125a87c...41e10/source6 f7768cff...1a679; full1700/173
and relevant static/build gates pass. Publish only nine accepted paths and require
fresh CI/review. Merge and deployment remain separate owner decisions.

## 2026-11-04 - Close the final two review nits with behavior assertions only

Add PostgreSQL assertions that consume real head-derived next_cursor values until
a genuine movement is returned; retain all existing plan/migration checks and two
PG test methods. Add client orchestration coverage for an empty nonterminal page:
strict owner admission precedes checkpoint persistence and the next movement read.
These protect observable behavior rather than mirroring the implementation.

Both files are frozen in tests-two manifest 31757baa...1bb7e7; QA independently
passes the 122-case hook suite and reviews actual PG two/108 evidence. R13 runtime,
CI and migration bytes remain unchanged, so its security acceptance continues to
apply. Publish only the two tests/four documents, require all five current CI jobs
and another actual clean CodeRabbit review. No application policy or deployment.

## 2026-11-04 - Bound raw candidates before snapshot exclusion

Index ordering removes the sort but does not bound a long excluded-snapshot run.
Keep the existing exact SQL classification, project it on a bounded raw candidate
window, filter only payload and derive cursor progress from that raw window.
Snapshot-only chunks retain ordinary exclusion while existing strict empty-page
owner admission permits progress. No protocol, payment eligibility, financial
ACK, unresolved-cycle, key or local storage change is needed. Independent security
accepts the exact shared fixed-column SQL/bindings design.

Use PostgreSQL concurrent index DDL outside migration transactions with SQLite
fallback, and fail visibly rather than masking a leftover invalid index. Add a
fifth CI job with explicit disposable DB opt-in, temporary schema, actual service
SQL capture, deterministic fixtures/ANALYZE and no planner-disable switches. Test
migration validity/rollback and all four query partitions. No production DDL or
full application migration under PG is part of development verification. Require
independent exact-byte acceptance, fresh CI and actual clean CodeRabbit review.
Both reviewers now accept runtime4 2c1fb965...936bc / source6 e8ebc2c9...39ffa.
Author and independent security each execute actual PG two/100, with 43/312
SQLite cases and related regression/style/static evidence. Publish only ten paths;
all five new CI jobs and another actual manual review remain gates.

## 2026-11-04 - Separate scan progress from coverage behind incomplete pages

The R11 retry frontier preserves uncovered rows but can indefinitely revisit the
same poisoned initial page. Revise that tradeoff with protocol 2: encrypted scan
positions may progress after an admitted known incomplete result, while durable
unresolved and current-cycle-incomplete flags retain the retry obligation. Full
cyclic rescans revisit surviving rows without unbounded lists or raw local data.
Only a fully clean acknowledged cycle can clear the unresolved flag. This is not
a complete-coverage ACK; strict importer, owner and Unknown boundaries stay exact.

Return both pre-page unresolved and unresolved-after-success booleans. Latch known
pre-state before import; replace status only after successful selected-cursor CAS.
This covers a remount whose first page would cleanly wrap but loses its CAS race.
An error before any metadata response retains existing best-effort behavior and
makes no fresh coverage claim. Protocol 2 prevents v1 clients silently interpreting
new semantics; ordinary production pagination remains compatible.

Accept a scoped reversible composite index and portable partitioned range reads
for the reviewed performance defect. Verify actual plans without claiming constant
rows examined when the existing balance-snapshot filter rejects candidates. Require
independent frozen-byte QA/security, full fresh CI and actual clean review. Both reviewers accept runtime4 0090c754...32557 / source6 d075ba2e...9c589.
Main 1,675/173, build/static and backend 41/264 pass; publish only ten reviewed
paths and verify exact bytes before fresh CI and actual manual review. No
production migration, replay, merge/deployment or financial-policy change.

## 2026-11-04 - Advance history only after admitted page coverage

Replace the full-walk/discard-all budget tradeoff with at most two bounded read
chunks, each cleaned up before strict financial import and checkpoint CAS. Optional
server ciphertext frames schedule overlapping head/cyclic keyset backfill; no new
arrival-order, authorization or database-schema guarantee. Ordinary clients remain
compatible. A retry frame changes lane only and cannot advance uncovered rows.

Require fresh actual owner equals captured expected owner before any page mutation,
including empty-page admission. Strict unproven fallback returns zero/no ACK without
writing; legacy APIs remain unchanged. Keep exact terminal proof, unverified-evidence
payment rules, known partial failures and Unknown boundaries. Prior successful
chunks stay committed; no compensation/replay policy is added. Dedicated bounded
checkpoint metadata after bank proof is safe even if its commit status is uncertain.
Store only opaque server cursors and hashed bindings via transaction-complete CAS.

Revise prior lookup-failure controls to retry-only until a successful check; forward
the address controller signal to its GET. Native checkpoint semantics are tested in
root-owned CI Playwright cases, with local sandbox execution unavailable. Both independent reviewers accept runtime13 d4b6bcc4...ab51a/source-tests21
6c628d69...c232bf; main1666/173, build/static/locales and backend31/153 pass.
Require full fresh CI including four native IDB cases, then actual clean manual review.
No production, merge/deployment, owner/key/billing or credential protocol change.

## 2026-11-04 - Order same-bridge credential dispatch without changing entered outcomes

Independent actual page/service fixtures confirm Medium SEC-WISE-CONNECT-ORDER:
older entered requests overwrite newer credentials under the common busy reset.
Repair before actual all-green review despite889e1e69 CI success. Use only shared
runtime completion gates per normalized bridge across hook instances and both modes.
Revalidate queued context before dispatch, preserve entered result/identical error,
release on settlement and keep other bridges/status reads independent. No timeout,
cancellation, compensation, automatic retry or backend revision/quarantine policy.
Client promise ordering does not prove global remote completion under transport
ambiguity/cross-client requests. Both reviewers accept runtime2 4304ae73...244a9/
source-test5 3734a970...11f44 after final1623/171/build/static/locales. Publish exactly
nine reviewed paths and verify committed bytes/remote SHA. Full fresh CI and actual
manual review remain gates. No merge/deployment/production.

## 2026-11-04 - Repair ninth review and bound Wise read-only recovery

Treat six reports from actual3ac059d1 review5763674984 as data to verify, then fix
valid defects within bank recovery scope. Capture credential intent before any
metadata await and retain explicit retry for unknown/stale initial context. Reuse
a single20-second read budget for metadata/bridge/status GET with10-second HTTP
caps and parent remaining-time controls. Default nonbank callers are unchanged;
never race entered credential/sync POSTs or local financial/Unknown outcomes.

Revise the earlier address/status-only page refresh choice: every semantic selected
routing context refreshes current transactions once, and company changes also
refresh batches. Existing page wrappers own errors and generation guards; no hidden
composable import watcher or replay is added. Report importer counts and known
lookup/status failures accurately. Both independent reviewers accept runtime5
9d0e0c91...68b7e/source-test10 67dabf48...1d9d0b after final1609/170/build/static/locales.
Publish only14 reviewed paths and verify blobs/remote SHA; full new CI and another
actual clean manual review remain gates. No owner/key/billing,
production, merge or deployment action is included.

## 2026-11-04 - Repair verified lifecycle findings and pin bank-only shared routing

Actualc0921567 review5763268988 has three inline and two supplemental findings
despite green CI and five passing pre-merge checks87.72%. Verify then repair all
valid items; a success check alone does not complete the owner's all-green loop.

Bank-only helper opt-in prefers the existing trusted recorded shared bridge and
requires exact selected-company owner evidence. Keep ordinary helper/issuance
defaults. A selected semantic routing context invalidates stale lookup, Wise and
address results without importing automatically on metadata edits. Initial bank
reads await trusted registry readiness within their current20-second budget.
Install the existing subscription before marking readiness/unchanged maintenance
so maintenance failure cannot leave a ready unsubscribed routing snapshot.
Both independent reviewers accept final runtime10 b1f3de86...a26c/source-test15
e08706b2...9052 after verified final1579frontend/169files/build/static/locales.
Reject unresolved Wise connect beforePOST without token loss or false success;
preserve entered outcomes and guard only subsequent reads/UI by captured context.
Publish exactly19 reviewed paths, then verify blobs/remote SHA, full fresh CI and
another actual manual review. No owner/billing/key policy, production,
merge or deployment action is included.

## 2026-11-04 - Cancel disposed view reads before financial entry

Actual Vue/Evolu query lifecycle proof confirms that retained shallow snapshots
stop updating after view disposal. Invalidate the local scope and settle/cancel
pending reads so old identity cannot reach import. Explicit disposed guards stop
retained continuations from starting new work. Remove read cancellation before
the separate import await; never cancel committed/in-flight financial operations
or transform Unknown outcomes. This fixes the before-import guard, not company
CRUD/queued-edit atomicity. No API, owner, key or billing policy changes.

QA/security accept exact1/2 manifests. Main209 affected cases, build/static and
independent real-Vue probes pass. Publish6 scoped paths and require fresh complete
CI and another actual review under the standing owner instruction. No merge,
deployment or production writes are authorized by this lifecycle repair.

## 2026-11-04 - Bound bank bridge selection without changing issuance policy

The sixth review requires stale legal identity rejection, total pagination bounds
and a meaningful deleted-inbox query test. Reuse existing normalized identity;
await initial metadata and track semantic generations, including A-B-A.
One20-second read-stage budget also fixes the concretely unbounded bridge lookup
before pagination. Forward optional caller-scoped options through list/create/
re-list only for bank synchronization; preserve ordinary number/Wise defaults.
Dispose the deadline before financial import. A timed-out metadata POST may have
created a server row; only explicit canonical lookup recovery is permitted.

Separate QA/security accept the final4/7 manifests. Do not claim queued/commit-wide
legal identity serialization, change company CRUD gates, or race financial writes.
Main final1504frontend/167files, build/lint/typecheck/locales pass on the accepted
bytes. Publish11 reviewed paths and repeat CI/manual review until green. No server migration, billing/key/owner-policy change,
merge, deployment or production replay is introduced.

## 2026-11-04 - Accept the fifth request-lifecycle repair for publication

Both independent reviewers accept the exact4/9 manifests for scoped cancellation,
batch freshness, bounded best-effort HTTP, visible local import failure and narrow
ACK recovery. The page owns refresh/error reporting; remove only its redundant
private watcher loads. Generic/auth/unknown ACK failures retain their contracts.
Main1485frontend plus focused/native/backend-contract/static checks pass with
unchanged warning/type/docstring thresholds. Main publishes only13 reviewed paths,
verifies new CI and actual capacity, and repeats the authorized review command.
No merge, deployment, production replay or other repository change is approved.

## 2026-11-04 - Complete the CodeRabbit loop without weakening checks

The owner authorizes the exact manual review command after capacity resets and
requires all tests and review to finish green. CI41751685173 already passes on
6ba7e908. Address the existing80% documentation check by documenting actual changed
contracts, preserving executable behavior and the configured threshold.
Use independent source equivalence rather than redundant local runtime tests for
plain comment additions; independent QA accepts all20 frozen bytes and exact
TS/PHP token/emission equivalence. Remote CI still runs completely on the new commit.
No annotation tags, test logic, dependency, auth/owner/payment or server changes.
Main alone publishes and sends the authorized bot command after CI and reset;
review evidence, not a neutral capacity status, determines completion.

## 2026-11-04 - Bound bridge waits and preserve bank action context

Continue the owner's PR427 review-repair/publication scope. Bound inbox detail
and acknowledgment requests to 10 seconds on the same authenticated API instance.
A lost ACK can have succeeded remotely; preserve the committed stable-ID expense
and never compensate or retry automatically. Rejected match inserts return false
to automatic matching and a known visible rejection to manual actions; genuine
unknown outcomes retain quarantine.

Regression tests expose a stale parent-owner snapshot for new inbound credits.
Use existing scoped row-batch commit/read completion to refresh metadata before
the unchanged every-ID/company/hash proof and automatic matching. Keep child
ownership strict and unlocked fallback unchanged. Add no per-row query or marker.

Guard server transaction results/loading by company and request generation. Only
fully handled bank mutations and post-action refreshes opt out of global error
flashes; ordinary callers retain defaults and current-company errors stay visible.
Independent QA/security accept the final runtime4/source-test10 manifests with no
unresolved finding. Main owns scoped publication, remote verification and new CI.
No server migration, auth, key, Store, billing or payment policy expansion occurs.

## 2026-11-04 - Serialize every critical local expense writer with reconciliation

The owner requests repair of the third CodeRabbit review on PR427. A fresh-read
alone cannot close the expense-edit/write gap; every production matching-critical
writer must share the origin gate, including restore/share/merge/delete and bank
Ignore/manual-match/unmatch actions. Public writes become awaited, compound groups
keep synchronous mutations and live opaque capabilities cannot be forged/revived.

Installed public query APIs cannot force an uncached worker read. Approve one inert
local-only `_expenseReconciliation` row, AppOwner-only and free of company/financial
fields, outside explicit backup/share/relay allowlists. Its actual entry/terminal
mutations precede private worker reads. Keep the five financial query identities;
add only bounded private auxiliary keys needed by writer preconditions. Ordinary
expense changes avoid eager attachment/snapshot/stock scans. Required-lock failure
precedes every expense mutation; inherited unlocked basic bank import remains and
cannot auto-pay expenses. Preserve other-device/old-client and fallback limits.

Use explicit fresh target/parent/company ownership without registering keys or
falling back to AppOwner on lag. Preflight ALL duplicate-company groups before any
reassignment/deletion, including groups with no expenses. Known validation aborts
restore only in-memory expectations and preserve earlier committed groups; keep
specific bank failure contracts/localization. Unknown retains quarantine without
compensation or replay. A valid match followed by an intentional edit keeps the
existing paid-edit policy. Do not add automatic unpay, unlink or immutability.

Independent review accepts runtime41 a9478719...76ee7 and source/test65
5f74ae7b...471c1 after final bounded delta reconciliation. Main owns exact scoped
Git publication/new CI, with current behavior and test evidence in the review note.
No server schema, auth/CSRF, encryption, Store evidence, entitlement or price change.

## 2026-11-03 - Bound bank row batches and expose matching failures

The owner's additional-CodeRabbit request continues repair/publication scope on
PR427. Compact debit dates must be complete tokens, including optional times;
malformed candidates cannot disappear beside a valid date. Compact credit amount
and currency must come from the bank-authored prefix. Automatically derived VS
longer than32digits stays blank without truncating the document number; later
shortening resumes the default unless the user overrides it.

Prevalidate import rows individually, then reserve their hashes and queue actual
inserts in one synchronous microtask batch. Known invalid rows remain skipped;
an unexpected actual validation false aborts the whole row group explicitly with
zero reported row count or matches. Empty groups skip the nonexistent row receipt.
Require one genuine private worker snapshot to verify every actual id/company/
hash, and retain final metadata verification. Unknown outcomes never auto-retry
or release quarantine. Fixed five queries, origin lock and owner boundaries stay.

Localize busy, unknown-result, known rejected-import and generic matching errors
in all five languages; preserve successful refresh and expose no raw worker data.
Document32digit/recovery behavior and correct Spanish movement-direction wording.
Independent QA/security must accept final bytes before main-owned publication;
new exact-head CI remains required. No payment authority, schema or pricing change.

## 2026-11-03 - Close PR427 review findings with durable browser qualification

The owner's CodeRabbit follow-up authorizes bounded remediation on the existing
owned PR427 branch. Add one nullable Evolu direction-evidence field; new rows
always distinguish recorded credit/debit from unverified inference, while legacy
null rows keep explicit normalized-ledger batch behavior. This additive browser
field supersedes the earlier no-schema-change note for this specific qualifier;
there is no server migration or expansion of Store/SEPA fulfillment authority.

Use one origin Web Lock and five fixed private, unsubscribed queries. Installed
Evolu callbacks occur before COMMIT, so require subsequent worker reads after
legitimate batch mutations and verify financial state before reporting success.
Unknown worker results quarantine the entered gate until tab reload/close; late
callbacks cannot unlock it and canceled queued requests cannot mutate later.
Without an origin lock, preserve import but disable automatic expense payment.
The guarantee covers updated cooperating same-browser clients, not other devices.

Preserve explicit null delivery dates separately from omitted defaults; guard Wise
and shared bridge cache responses by request/company generations. Narrow SQL
candidate locks by exact amount/currency while retaining strict rechecks and
uniqueness. Restrict parser qualification to bank-authored fields and reject
numeric symbol continuations. Keep auth, tenant isolation, pricing and previous
payment history intact. Independent QA/security verify final byte manifests;
main owns scoped publication and fresh CI. No merge/deployment or mail replay.

## 2026-11-03 - Publish the reviewed expense/bank repair branch

The owner's explicit push instruction authorizes committing and publishing the
reviewed candidate to `webiumsk/satflux`, branch
`fix/expense-defaults-bank-import`. Stage exactly36allowlisted source/test/guide/
review/state/API-inventory paths from the retained worktree. Reconcile runtime11
manifest07d8edd3...198b29 and source/test21manifest2b843d64...aab4ab before staging
and after commit; independent QA checks publication scope. Main verifies the exact
remote commit after push. Do not include unrelated primary changes or treat push
as PR creation, merge, deployment, a new test pass or current CI success.

## 2026-11-03 - Link expense defaults and reconcile exact bank-email debits

Owner explicitly requests supplier-number/VS and received/delivery defaults, then
clarifies existing-expense automatic payment from today's delivered bank email.
Treat this as bounded Satflux bookkeeping implementation authorization. Preserve
manual/ISDOC overrides and existing expense values. Align address and import on
the selected company's identity; never use a first-company fallback or stale
response. Keep existing recipient tokens with exact domain/prefix/DB lookup.

Approve conservative email-only expense matching after independent QA/security
design review: one same-company recorded/unpaid/uncancelled/unlinked candidate,
exact positive fixed-point amount/currency and VS precedence, exact full reference
fallback only without bank VS, recorded debit distinct from inferred display,
valid booking date, atomic link/status/audit and same-instance serialization.
Do not broaden to partial sums, CSV/Wise expense matching, arbitrary reference
substrings, schema/provenance migration or Store/SEPA fulfillment. Qualify future
debits before parser defaults or compact fallback; legacy explicit batch matching
remains deliberate normalized-ledger bookkeeping with its provenance limitation.

Final accepted runtime manifest07d8edd3...198b29 and source/test2b843d64...aab4ab
supersede earlier hashes after raw DB comparisons and one precise impure PHPDoc
annotation. No static baseline, lint/typecheck ratchet, authentication or pricing
policy is weakened. Validate functionally with SQLite225/740, independentPG225/730
and true2connection contention1/16, full1335frontend and independent reviewers;
keep unavailable optional Scramble/full generator separate from passed checks.

Delivered means webhook accepted. Owner reports enabled intake,2email rows today
and healthy emptyqueue; this is insufficient to prove the selected-company fix
is deployed or missing history recovered. Keep all production data and failed
jobs unchanged. Source remains local/uncommitted on its new branch; no new PR,
publication, merge or deployment is authorized/performed by this milestone.

## 2026-11-03 - Preserve quota and document state across PDF retries

Serialize final quota accounting on one actual connection after parsing and
before legacy persistence. Preserve free/purchased/unlimited priorities and
prices. Use owned PG Read Committed, supported nested savepoints and fail-closed
connection/isolation checks. Clean only a verified fresh directory on ordinary
callback failure before commit; no automatic file-callback retries or uncertain-
commit cleanup. Outer callers retain their recovery responsibilities.

Query local targets including tombstones, expose attachment-only retry, block
active extraction dismissal and suppress stale detail state. Clarify five guides.
Architecture/security/QA accept the bounded design and final16-source manifest;
real-PG contention and synthetic UI/file recovery checks pass. Publish reviewed
changes and require fresh exact-head CI. No policy expansion, real import,
PR merge or deployment follows.

## 2026-11-03 - Keep local expense PDFs out of server company UUID lookups

The owner confirms the individual attachment form, so leave bulk PDF/ZIP import
unchanged. Add only company-free, session-authenticated ISDOC detection/extraction/
quota routes with existing plan gates, parser limits and user quota. Omit local
document identity from audit metadata; do not create a shadow server company.
Retain company ownership on legacy routes and reject malformed UUIDs before SQL.

Require consent before temporary plaintext processing and preserve attachment-
only use on decline. Store files and extracted edits through Evolu, including new
form save and detail refresh. Validate the existing size cap before transfer,
guard stale contexts and preserve retry progress. Verify ownership from actual
Evolu rows rather than inventing a field in the API-shaped adapter. Hide only the
unsupported local company-bound pack action; no billing/purchase policy changes.
Architecture/security/QA accept the bounded design before implementation; require
independent final source reviews, existing ratchets and exact-head CI before
reporting publication as verified. Merge and deployment remain separate gates.

Both reviewers accept the final14-file source manifest after the corrected
real-adapter ownership test and deferred-save busy guard. Main publishes only
that reviewed scope; no raw merchant identifiers or PDF fixtures enter source.

## 2026-11-03 - Verify fixture targets after removing inherited routing

The snapshot/year runtime repair passes complete CI, but its new fixture copies
raw connection URLs that Laravel parses after the database-name guard. Treat the
confirmed CodeRabbit finding as test safety, not a reason to change production
snapshot code. Construct allowlisted settings without URL/read/write routing;
verify effective and actual driver/database before DDL. Cleanup requires owned,
verified fixture state even when setup fails. Prove poison configurations without
opening their targets. Existing isolated runs and fresh-head CI remain distinct;
require independent security/QA review before publishing the test-only follow-up.

Both reviewers accept the same three-file manifest after pure configuration and
isolated PostgreSQL checks. Retain all accepted runtime code and analysis gates;
remove the dedicated test infrastructure only after the independent run finishes.

## 2026-11-03 - Keep each expense list response within one stable read

Confirm the two new CodeRabbit findings after the prior summary head passes CI.
Reset page and selection before changing the year for desktop and mobile.
Bind summary, count, page rows and response serialization to the query's actual
connection. A plain PostgreSQL Read Committed transaction is insufficient.

Architecture, independent security and QA accept transaction-scoped PostgreSQL
Repeatable Read / Read Only for owned reads and managed savepoints for existing
stable transactions. Reject weaker outer isolation before expense queries;
do not upgrade caller transactions or alter session defaults. Preserve normal
SQLite deferred transactions and reject uncommitted-read mode. Ordinary SQL
errors roll back the owned level; PostgreSQL serialization/deadlock failures
retain the caller's Laravel rollback/retry requirements. No schema, tenant,
auth, payment or dependency change follows. Require deterministic concurrent
writer and later-response regressions on disposable SQLite/PostgreSQL, followed
by independent reviews and fresh exact-head CI. No merge or deployment follows.

## 2026-11-03 - Adopt the verified expense-summary handoff without rollback

The owner hands off27uncommitted paths and verified recovery evidence. Compare
all live and backup hashes before adoption, preserve the immutable snapshot and
review current code rather than restoring files over shared work. Existing
publication authorization continues on PR426 after final receiving reviews.

Retain the owner's whole-unpaid-document total, company/filter scope, all-page
aggregation and separate currencies. Exact BCMath/integer cents avoid mixed or
rounded totals. Invalid legacy currency identifiers receive exact decimal/literal
display without rewriting stored data. Repair existing typed boundaries using
established app-row adapters; do not regenerate the baseline, alter encryption
or broaden query selection. Independent security/QA accept the frozen source.
Publish reviewed code and a combined PR426 changelog fragment; fresh exact-head
CI remains required. PR merge, real expense import and deployment stay separate.

## 2026-11-02 - Shrink the PHPStan baseline after expense import cleanup

Treat the failed PHP job precisely: tests and Pint pass, while full analysis
rejects one no-longer-matching arrayFilter.same ignore for the expense importer.
Remove only that stale one-count baseline entry. Preserve every other entry,
level5, unmatched-ignore checks, CI commands and application/test source.
Use full-project analysis rather than relying on scoped results, reproduce the
old failure and verify the corrected result before publication. Independent QA
checks the exact ratchet decrease; fresh CI must verify the published head.
No new feature scope, PR merge, release or deployment follows this repair.

## 2026-11-02 - Preserve both histories when resolving expense-import documentation

The owner's instruction authorizes repairing and pushing PR #426's conflicts.
Bring current master `86e77e81` into the existing feature branch without rewriting
published history. Keep all expense-import and upstream milestone records;
resolve only the three conflicting project documents. Existing implementation
reviews continue to apply to unchanged expense source. Distinguish the feature
branch synchronization from merging the PR into master or deploying the feature.

## 2026-11-02 - Extend the existing expense importer for current SuperFaktura exports

The owner's explicit request authorizes bounded Satflux implementation.
Extend existing local/server import and expose Expenses alongside invoices on
company Import. Preserve the existing expense schema: extra supplier, category,
payment and item information belongs in the private note. Do not create supplier
contacts or line-item relationships from summary exports.

Use original internal numbers for company-scoped duplicate protection; reserve
explicit numbers later in a batch before generating numbers. Without an internal
number, legitimate identical costs must remain possible, so do not deduplicate
by a content hash. Reimporting such rows creates new records.

Keep historical paid dates atomically. With a supplied payment amount, only
sufficient same-currency payment implies fully paid; unresolved FX/partial
evidence stays in notes with recorded status. Legacy date-only imports retain
their paid behavior. Never infer exchange-rate direction.

Preserve local-first encryption and fail closed without local context. Load
duplicate state before writes, guard stale previews/concurrent submits, and
show results before navigation. Keep original invoice date regression coverage
while fixing numeric typing, formula handling and CSV delimiter recognition.
QA/security independently accept. Private workbook inspection stays with the
coordinator; only structural facts and synthetic fixtures enter source/reports.
No actual import, external repository write, billing change, publication,
merge or deployment follows this implementation authorization.

## 2026-11-02 - Compare changelog CRLF without rewriting immutable state

Public read-only evidence isolates the stalled automation to CRLF body line
endings in the first two managed, already-published notes. Treat only CRLF/LF as
equivalent during source/content comparison. Preserve raw source/journal hashes,
remote bodies, metadata and all uncertainty guards; do not repair by resetting
the journal, overwriting editor content or republishing existing notes.

Prepare missing user-facing fragments for merged #411/#413/#415, consolidating
the included bank-mail foundation into the final #415 note. Draft creation,
confirmed exact-deployment publication and notification delivery remain distinct.
Require independent reviews before handoff and applicable owner merge/publication
approval; no deployed revision is inferred from source or image CI.
Independent QA/security now accept the frozen implementation and three notes;
71 maintained cases, baseline/fixed recovery and 92 security cases/310 assertions
pass. Preserve the separate exact-head CI and owner merge/publication gates.

## 2026-11-01 - Admit the observed fixed operation label without changing identity

Use only the public literal Platba and anonymized shape from the owner's private
copy. Preserve the same bounded numeric grammar, whole frame/reference/tail,
cryptographic provenance and account/amount/provider rules. Keep literal-bearing
v1 identities; do not invent equivalence to CCINT/CSO or rewrite historical keys.

Independent provider inspection shows a changed event hash with the same signed
reference still locks the same globally keyed request and returns duplicate for
confirmed state; recording uses the same stable reference ID. A different invoice
also needs a different genuinely authenticated bank reference for one credit,
which is not established. Security therefore revises the initial strong block to
an informational residual assumption and accepts the narrow design for frozen
review/testing. Those source and replay checks now pass without findings. Publish
the narrow fix, verify fresh CI and retain owner rollout as a separate step. Do
not expand to contract 3/schema work without an actual need.
No provider writes, package regeneration, migration or payment-state change.

## 2026-11-01 - Diagnose credit eligibility without guessing a bank template

Treat incomplete_credit_evidence as a distinct downstream gate: parsed credits
and sender/origin matching passed, none is eligible, and provider reporting has
not started. Missing verifier_reason is expected here, not a verifier crash.
The current bank frame cannot be inferred from this audit or recovered from an
empty prior capture. Do not relax matching based on a real test payment.

Add only a bounded fixed diagnostic projection to the existing review audit and
a pure first-stage projection sharing exact Tatra parser validation. Preserve
all five predicates, trusted-reference provenance, identity bytes and successful
report behavior. Profile identity remains informational, never a new gate.
No parsed values, new raw retention, automatic capture/retry or backfill is part
of this change. Independent source QA/security accept the frozen four files
with baseline execution/identity and financial-path parity. Main static/API/hash
checks pass. Publish to existing PR #415 and verify fresh CI/review; no merge,
deployment or payment follows from source acceptance.

## 2026-11-01 - Bind the observed Tatra ASCII body independently of MIME labels

The live safe facts show valid core DKIM with unsigned MIME controls, plain
UTF-8/7bit ASCII and relaxed/relaxed. Do not merely remove MIME signature names
while retaining MIME-selected decoding: independent probes preserve DKIM PASS
while changing the latter. Add a separate fixed canonical ASCII profile bound
to one same eligible bank signature's hashes/lengths. Keep full-MIME precedence
and every remaining proof, strict evidence and financial guard unchanged.

Independent source QA/security and synthetic normal/report/no-replay regressions
accept the candidate. Publish as a follow-up to existing PR #415 rather than
requiring a branch change on the owner's current deployment. Preserve 406e1fef
as reviewed historical capture evidence; require fresh head CI/review. Pure
operator frame status is not settlement and cannot replay a consumed payment.

## 2026-11-01 - Deliver the approved one-shot private capture behind an off switch

Implement owner-approved design ba1177a5 as a separate follow-up to037a6fa7/PR414.
Keep proof acceptance/retry and financial handlers unchanged. Use existing Redis7
with authenticated whole-envelope binding, server-time absolute expiry and atomic
existing-state transition. State loss fails closed; no handler can re-arm it.
Operator commands expose fixed tri-state facts and cannot replay payments.

Independent QA/security accept the frozen manifest after real concurrency,
deadline, owner, hostile-input, privacy and no-replay regressions. Preserve the
recorded local results separately from fresh Node22/exact-head CI and from actual
rollout. Implementation approval/default-off source readiness does not activate
retention or establish bank-message interoperability/settlement.

## 2026-11-01 - Keep financial deduplication policy outside the route repair

CodeRabbit correctly identified that optional midnight normalization can silently
merge distinct same-day compact company credits. Independent QA reproduced the
loss and the legacy retry limitation. Withdraw that optional parser/unit change;
this supersedes the earlier candidate decision to normalize explicit compact dates.
Keep parser, dedupe, importer and history byte-identical to merged base. Qualify
native/MIME retries with a classic bank timestamp and prove compact non-loss;
leave broader event identity/reconciliation for a separately evidenced design.

Ignore unusable optional sender metadata without blocking strict Store proof;
usable envelope sender retains legacy Company precedence. Check the executable
selected by effective Laravel node configuration. Independent follow-up QA and
security accept the revised source. Initial CI is historical; fresh head CI and
owner merge/deployment remain separate. See [evidence](artifacts/bank-mail-single-route-review-2026-11-01/README.md).

## 2026-11-01 - Support existing bank-mail behavior through one MIME route

The owner's confirmed Mailgun Free plan permits one inbound route. Correct the
previous two-route prerequisite within the existing bank-mail repair: one MIME
receiver chooses strict Store verification or bounded Company extraction using
server-owned recipient records. Keep strict verifier bytes and settlement guards
unchanged. Preserve company charset/multipart, envelope sender, forwarded checks,
local document matching, owner binding and encrypted job privacy. The native-to-MIME
regression also exposed inherited processing seconds in explicit compact booking
dates. Normalize that date precision only with `!d.m.Y`; preserve missing-date
fallback and all proof flags, with no history or dedup-algorithm migration.
Document legacy replay and indistinguishable same-day collision limits. Company parsing
never grants bank-origin proof or a SEPA report.

Independent backend/security/QA architecture review precedes implementation. No
paid-plan upgrade, provider/billing/UI feature or production action is included.
Document worker-first rollout and coordinated rollback, retaining parsed/native
compatibility. Failed historical MIME retrieval does not justify bypassing proof.
See [the contract and ownership](BANK_MAIL_SINGLE_ROUTE.md).

## 2026-11-01 - Separate SEPA activation from crypto wallet drift

The generic payment-method monitor incorrectly classified the SEPA activation
Boolean as a crypto receiving-wallet change. Exclude exact case-insensitive
SEPA_INSTANT alongside the existing LNURL rule in snapshots and both comparison
maps. Preserve unknown methods, crypto/Cashu guards, saved baseline, payee evidence,
locks and fresh authenticated verification. Existing SEPA-only incidents may clear
only through successful matching verification, retaining historical audits.

Independent security and QA accept the bounded patch; publish it separately from
bank-mail diagnosis. The supplied origin-review log proves processing reached the
origin guard, not authenticated payment or the exact active Mailgun route. Keep
unknown bank origin unconfirmed and distinguish owner-reported deployment from
verified merges. See [evidence](WALLET_SEPA_DRIFT_INCIDENT.md).

## 2026-10-31 - Implement useful automatic Tatra B-mail with real verification

Use existing Mailgun MIME delivery and Node runtime, isolated locked mailauth/
mailparser dependencies and no new service. Verify actual signed message content
before strict known-format transaction parsing; encrypt raw jobs and replace
private downstream exceptions. Preserve observed QR case and reference-independent
conservative event identity. Install runtime dependencies through normal deploy
source, without executing deployment. Keep unknown formats unconfirmed.

The debtor choosing a reference is normal and earlier selection probes did not
prove theft by that fact alone. Product acceptance requires a positive automatic
path; cd951b3b's manual-only fallback was temporary. Independent security/QA and
synthetic cryptographic/real-parser tests qualify source; current bank format and
actual routing remain explicit operational evidence gaps. Do not invent a bank
transaction ID, claim all-bank coverage or use real funds in automated tests.

## 2026-10-30 - Integrate SEPA isolation with exact BTCPay 2.4.7

Apply the prepared consumer repair to merged compatibility instead of modifying
the dirty original checkout. Require matching contract-v2 origin/original-account
proof; preserve scoped ownership, positive-credit tolerance and explicit manual
behavior. Include the reviewed automatic nonpositive-amount rejection in the
companion provider. Keep old compatibility-only archives, independent histories,
review manifests and synthetic runtime evidence. Publish only reviewed source
branches and verified local installable candidates; no release/deployment follows.

## 2026-10-30 - Keep review evidence reproducible and the browser test portable

Accept the three minor incremental CodeRabbit comments on `0e0098db`. Distinguish
historical uncommitted QA observations from committed runnable commands; retain
old source hashes as historical evidence. Use a repository-safe agent identifier
for reviewer attribution. Let Playwright discover its installed browser unless
BROWSER_EXECUTABLE_PATH explicitly overrides it. Independent QA accepts 19 option
checks and 121 actual native assertions; product source is unchanged. Do not
install a browser, change test expectations or suppress the documentation metric.

## 2026-10-30 - Preserve partial settings behavior in PR411 review fixes

Accept both verified CodeRabbit findings on `7bb1677d`. Restrict payment-sound
assets to HTTP(S). Disable the two newly bounded Payment duration controls when
inactive or inaccessible and omit only invalid inactive values, retaining valid
and nullable values and the existing paid-field filter. Do not clamp or silently
rewrite merchant settings. Preserve optional active fields, numeric range/step
validation and server-side authorization. Upstream merged-store validation may
still reject its own invalid persisted values; the merchant must correct those
explicitly. Documentation coverage is an advisory to improve useful contracts,
not evidence of runtime correctness or authority to expand the patch.

## 2026-10-30 - Publish the reviewed BTCPay 2.4.7 consumer branch

The owner approved the audited compatibility implementation and explicitly asked
for the Satflux branch on GitHub and local installable plugin archives. Retain
separate repository histories, existing SEPA work and release gates. Publish only
the scoped consumer changes and their tests/docs; no merge or deployment authority
is inferred. Correct seconds/minutes without changing wire format, preserve
recurrence integers and sparse updates, and retain server-side authorization.
Independent QA/security accepted the core source and existing ratchets stay intact.

## 2026-10-30 - Publish isolated Blink probe diagnostics

The owner authorizes pushing diagnostics to the owned Satflux repository and
plans to deploy separately. Isolate the reviewed change from SEPA implementation
and local environment repairs. Preserve API results and payment protections;
log only stage, hostname, bounded category and available HTTP status. Independent
source security/QA accepted the implementation; local tests and scoped checks
are recorded in [the runbook](BLINK_PROBE_DIAGNOSTICS.md). No merge or agent-run
deployment is implied by this publication.

## 2026-10-22 - Resolve wallet checkout review without relaxing safety gates

Consumer #399's initial Node CI fails on npm's critical dependency-audit finding
for locked DOMPurify 3.4.16; PHP and Playwright pass at `eae6f32f`. Apply the upstream
3.4.17 patch only and preserve audit thresholds. Upstream non-default-mode attack
conditions do not establish exploitable Satflux XSS. Other pre-existing dependency
advisories require separate triage, not a forced major upgrade in this fix.

Accept CodeRabbit's capped-query ambiguity and LNURL-only description findings.
Expose total matching row count/truncation without returning recovery contents or
removing the read-only timeout/cap. Correct the provider description while retaining
Unknown/null/no-payout classification and configured-Lightning checkout exclusion.
Make persisted snapshot-before/after preservation explicit in the provider test.
No settlement, funds guard, core, third-party plugin or production change follows.
Previously built package checksums remain historical; no silent artifact replacement.

## 2026-10-22 - Hide Cashu checkout with any configured Lightning wallet

The owner reports draft-character wallet detection, selectable parallel Cashu and
blocked unchanged-target re-enable. The explicit product choice is to hide Cashu
with every configured Lightning wallet, including Blink API and Boltz, even when
excluded or unavailable. Preserve already materialized Cashu prompts and recovery;
do not substitute a new quote for unverifiable/partial existing prompt material.
Exact server-side store/invoice/quote binding is mandatory. Host request-time
StoreData determines eligibility; no cross-system transaction with simultaneous
core configuration edits is claimed.

Detect only committed input on the existing wallet-change screen, with latest-value
Save/Test and stale-response guards. Preserve the creation wizard's existing
default behavior and all email/ownership restrictions. Re-enable with identical
mint/unit/payout/trust/caps is availability-only: compare fresh provider settings
under its exclusive store lease, preserve consumer grants/journals/Lightning
methods, and retain intent during read-only recovery. Combined changes keep the
fund guard; existing provider standalone fee/trust edits are not tightened.

The owner later confirms the first invoice paid directly through Lightning and is
Settled. That supports an unused parallel quote hypothesis but does not establish
the separate mint quote's funding outcome. HTTP 400 remains unknown; no automatic
cleanup, paid/unpaid override or safety-hold release is authorized. Deliver an exact
read-only diagnostic runbook before asking for additional production data.

Consumer critical-source security hash is `a56ad0da3d63fc2e0f9403e2e5af0fd2aecabadc01086bca58be49097362dcb6`;
provider source/version/docs/test hash is `f42a707e2c486e6a1f27fc70d8ad372888de1f1a9d65cbbac2ff8c8c3410f461`.
Independent source reviews find no change-specific blockers; QA and isolated
runtime checks are recorded in the contract. No new core/third-party changes,
schema/configuration, production access, publication or deployment is included.

## 2026-10-22 - Bound future wallet-attestation probe monitoring

The owner reports a monitored-invoice hold despite creating no customer invoices
on a new store. Source tracing confirms automatic real 100-sat Lightning probes
can inherit approximately one day of monitoring despite one-minute checkout
validity. Archive is a soft flag, not cancellation. This is a confirmed repository
defect; the reported production invoice and deadline remain unverified.

Choose an explicit one-minute monitoring buffer for newly created probes only,
following independent security review. Keep checkout validity, amount, LN-only
methods, merchant credentials, locks and every outstanding-payment/Cashu/journal/
confirmation/ownership guard unchanged. Do not exempt metadata-marked probes or
retroactively alter old invoices. A marker is merchant-controlled, not provenance.

Two new regressions reproduce the omission before the service fix. Independent
QA verifies exact locked dependencies and passes 24 tests/150 assertions; security
accepts the three-file digest recorded in the contract. The deadline regression
proves guard release only, not a full provider wallet replacement. Actual BOLT11
expiry and delayed settlement require isolated provider acceptance; there is no
production cancellation or immediate-unblock claim. Document safe read-only
diagnosis and rollback. No new environment variable, schema, plugin/core change,
production mutation, merge or deployment is authorized by this repair.

## 2026-10-16: Cashu recovery API controller classification

Within the existing owner-authorized Satflux/owned-CashuMelt defect work, change
the recovery API to `ControllerBase`. Pinned BTCPay 2.4.5 classifies its previous
`Controller` base as UI and rejects API export/verify for missing form CSRF.
Keep API-key-only authentication, store policy, strict JSON, private headers and
Satflux single-use owner email codes. Do not exempt native UI or modify core.

Require the actual host filter regression with a UI rejection control, denied
non-API authentication and exact consumer wire assertions. Candidate 1.4.0.6 needs
a new provider PR because #38 was owner-merged. Independent security/QA, native
regressions, package identity and exact-head CI are handoff gates. No production
access, recovery, merge, release publication or deployment is performed.

This log starts with the current bootstrap. It does not reconstruct undocumented
historical decisions. Product history is linked from PROJECT_STATE with source evidence.

## 2026-10-16: recover durable Cashu payment phases without interpreting HTTP errors as settlement

Status: bounded continuation of owner-authorized owned CashuMelt/Satflux repair.
The owner confirms plugin 1.4.0.4 and two native failures; a counter of three
obligations is not evidence of a third failure. Implement the reviewed contract
[CASHU_PAYMENT_RECOVERY](CASHU_PAYMENT_RECOVERY.md), candidate 1.4.0.5, using existing
restore-only issuance and exact original-payout recovery. Require original snapshot
and issuance/proof binding; preserve legacy, incomplete, corrupt, mismatched and
unknown evidence. Never infer unpaid/settled state from HTTP 400/404 or age.

Expose only allowlisted read-only blocker categories/reasons/phases. Keep counts of
FAILED, other unfinished and terminal-with-material records distinct. Diagnostics
do not authorize operations. Automatic retry accounting is monotonic under the
quote lock; explicit authorized manual retry retains existing reset behavior.
Independent security/QA, disposable tests, package identity and separate exact-head
CI remain delivery gates. No production/fund operations, core/third-party changes,
merge, package release or deployment follow from source implementation approval.

## 2026-10-16: show Cashu wallet-change safety before editing

Status: owner-authorized bounded Satflux UX follow-up. Present the existing
merchant-scoped safety evidence on the Cashu connection screen before edit/save,
with recovery navigation and explicit unavailable status. Add the aggregate to the
existing settings read; preserve first-setup/Lightning-switch behavior. Refresh must
not overwrite edits, reuse grants, send codes or initiate fund operations. Retain
server-side write checks and existing email confirmation. Update all five locales
and user guides; independently review source and verify focused regressions plus
existing static/build gates before publication. No provider/core/package change,
production operation, merge or deployment follows from this authorization.

## 2026-10-13: project-local orchestration

Status: authorized setup decision from the Product Owner's bootstrap request.
Main remains the PM/technical lead/orchestrator and owns shared state and publication.
Specialists have bounded ownership and independent security/QA review. Ten roles live
in `.codex/agents/`, reusable skills in `.agents/skills/`, portable registry in workspace/.
Keep existing Claude/Cursor/CI/security conventions; record contradictions explicitly.
External repositories remain read-only during setup. No global settings are changed.

## 2026-10-13: conservative concurrency and inherited settings

Status: bootstrap implementation choice, validated against CLI 0.162.1.
Set `max_concurrent_threads_per_session` to 3 because the supported key counts spawned
threads excluding main. This yields four simultaneous agents total, matching current
runtime capacity. Inherit model/reasoning/provider/approval settings; security, QA and
researcher default read-only. Live runtime permissions remain authoritative.

## 2026-10-13: independent repositories and version evidence

Status: authorized workspace constraint.
Keep separate histories/PRs/tests/releases. Use relative/env-configurable paths, verify
remotes, and distinguish stale checkout, fresh PR status and unverified deployment.
Do not create a monorepo, submodules, speculative relay repository or external edits.
Treat the NBDP workflow as reference, adapting ownership and trust boundaries to
Satflux rather than copying protocol-specific instructions or local Git workarounds.

## 2026-10-13: temporarily free PRO

Status: PROPOSED, NOT AUTHORIZED FOR IMPLEMENTATION.
Preferred architecture is a centralized reversible promotional entitlement policy,
separate from billing, security authorization, administrative privilege and limits.
The next task is a read-only multi-agent audit. Eligibility, promotion end/data access,
costs, quotas, existing subscriber behavior and rollout require Product Owner decisions.
Do not create subscriptions, cancel recurring payments or grant Enterprise/admin rights.

## Publication follow-up: owner clarification and authorization

Status: authorized orchestration publication only. Create a dedicated Satflux branch,
commit only prepared orchestration files, push to the owned repository and open a PR
to verified default branch `master`. Do not merge, deploy, change product code or
write to sibling repositories. Do not start the free-PRO audit in this step.

The Product Owner reports ZERO paying subscribers and intends promotional PRO access
for eligible registered users. This statement is not a verified production billing
finding. The future audit should use available non-production evidence only and
document its limitations. Existing paid-customer migration/refunds/communications
are not required under the stated assumption; revisit only if evidence contradicts it.
Prioritize centralized reversible entitlements, disabling new PRO purchases and
upgrade prompts during promotion, preserving billing for future monetization,
unchanged authorization/isolation/security and a safe return to paid plans.
Implementation remains NOT AUTHORIZED.

## 2026-10-14: SATFLUX-001 policy decisions and SATFLUX-002 authorization

Status: explicit Product Owner approval for bounded Satflux implementation, tests,
localization and documentation following the read-only audit. No external repository
writes, push, merge, deployment, production billing/configuration change or activation
is authorized. Historical audit-only instructions are superseded only within this
approved source/test scope.

Approved eligibility is non-guest plus verified email. Duration is indefinite.
Use current PRO quotas, retain over-limit objects and existing purchased allowances.
Existing manual PRO retains its current validity; no permanent grant or provenance
migration was approved. Pause all new PRO/trial/PRO-credit purchases, company slots
and ISDOC packs. Enterprise and administrative privileges remain unchanged.
No paying subscribers or in-flight payments exist according to the owner; production
records were neither accessed nor changed to verify those statements.

Implement effective access separately from factual billing with an explicit PRO
feature allowlist, preserving Enterprise exclusion, tenant/company-owner checks,
guest/verification restrictions and existing fulfillment/reconciliation. Promotion
defaults off; purchase flags default closed independently. No subscription, role,
email verification, trial usage or balance is manufactured by promotional access.

Source implementation passed independent security/QA review and full validation
recorded in PROJECT_STATE. Targeted fixes preserve numbered WooCommerce completion,
owner/member isolation, fresh verified local writes and actual-provider Enterprise
credit behavior. PHPStan debt was reduced without adding suppressions.

Release prerequisite: Satflux purchase guards alone cannot close direct BTCPay sales,
funding portals or prefunded AutoRenew. Verify the exact deployed provider and a
PRO-only closure before activation; plan deletion or subscription cancellation is
not authorized. Hosted-relay costs and rollout propagation also require readiness
evidence. Future notice/data-access policy, permanent manual grants and paid reopening
remain separate owner decisions. Next milestone is SATFLUX-003 readiness.

## 2026-10-14: SATFLUX-003 readiness continuation and provider boundary

Status: owner-authorized readiness preparation after the local implementation.
The owner reports deployed BTCPay Server 2.4.5. This identifies the intended version,
not the exact deployed build, plugin inventory or live purchase closure.
Independent payments/devops/security/QA source reviews completed read-only; the
coordinator records documentation only. No provider or production changes authorized.

Activation is NO-GO: the modern core provider reference has independently reachable
checkout, funding, migration and prefunded AutoRenew paths. Existing Retired/Renewable
concepts do not provide a complete sales pause. Recommend separately authorizing a
central reversible policy in owned `webiumsk/btcpayserver` at a selected compatible
revision, preserving subscriber intentions/balances/settlement and Enterprise.
No automatic catch-up debit on reopening; no blanket cancellation or plan deletion.

Clarified reversal: current-artifact promotion-off may retain data while blocking
regular legacy reads/exports and local invoicing navigation. Older code ignores new
purchase flags and may reopen sales. Routine reversal uses the new reviewed artifact;
code rollback needs separately proven selective purchase closure and access terms.
No new historical read-only allowance or permanent manual grant was approved.

Prepared [FREE_PRO_READINESS](FREE_PRO_READINESS.md) includes exact source references,
staging acceptance gaps, operational/cache/backup/relay limitations and a local PR
handoff. Fresh master/CI evidence does not imply feature publication or deployment.
Repository-specific provider implementation and subsequent publication/merge/release/
activation require their own applicable approval.

## 2026-10-14: SATFLUX-004 owned-provider implementation approval

Status: explicit owner approval for scoped subscription sales-pause implementation
and isolated tests in `webiumsk/btcpayserver` for BTCPay 2.4.5. No push, merge,
deployment, release, production configuration/record changes or activation.
Upstream and unrelated repositories remain read-only.

Use exact v2.4.5 baseline `5d0745cae6be5d8210459e38813f317673aa97b8` in an isolated
owned branch. Central pause defaults off and uses validated store/offering/plan
identities; Enterprise, permissions, settlement/recovery and balances remain intact.
Block new intent/execution and prefunded/scheduled PRO work, preserve stored
preferences, and prevent surprise catch-up debit on reopening. Existing settings
may hold a scoped resume barrier; no schema/subscriber/plan migration is authorized.
Exact project dependencies may be restored privately for authorized isolated tests;
no tools are installed or package versions changed. Independent security/QA review
must assess the final provider implementation before release readiness advances.

### SATFLUX-004 completion evidence

The bounded provider implementation is complete locally on the exact approved host
baseline, commit `734791fdd8ac6df46088c43fa0152ad5f185be3e`. Independent security and QA accept the final source; native policy 20,
real configuration 3, lifecycle integration 1 and generated documentation/help 1
tests pass. Release build has zero errors and three obsolete setter warnings only
in synthetic invoice fixtures. Swagger and whitespace checks pass. Source fingerprint,
contract, evidence limits and runbook are in
[FREE_PRO_PROVIDER_IMPLEMENTATION](FREE_PRO_PROVIDER_IMPLEMENTATION.md).

The enabled policy pauses all non-exempt plans in the configured offering, including
unknown/new identities; only explicit distinct Enterprise IDs remain exempt. Durable
uncached JSONB barriers in existing settings retain monotonic cutoff and individual
historical-fulfillment holds. Turning OFF does not debit old credit automatically;
deliberate fresh purchase reauthorizes future renewal and buys a full current period
from held Grace. Historical obligations retain dating, genuine fulfillment and
idempotency. Do not erase barriers or downgrade to stock workers to reopen sales.

No push/merge/deploy or production mutation occurred. Synthetic invoice lifecycle
coverage is not Bitcoin/NBXplorer regtest evidence or full upstream-suite acceptance.
Next proposed milestone is SATFLUX-005 coordinated staging and release handoff;
deployed build/mappings/replicas/legacy inventory, relay costs/quotas, private restore,
exact release-head CI and end-access/reopening decisions still gate activation.

## 2026-10-14: owner-approved feature branch publication

The Product Owner requested push after the reviewed SATFLUX-004 handoff. Main
published `feat/free-pro-access` to `webiumsk/satflux` and
`feat/satflux-pro-sales-pause` to `webiumsk/btcpayserver`. Verified initial remote
heads are `a5ed908e384936678d4b41bdddf89c07e2eb9489` and
`734791fdd8ac6df46088c43fa0152ad5f185be3e`, respectively. Both were new remote
branches; no force, tags, upstream write, PR creation, merge or deployment.

Publication authorization supersedes the earlier no-push milestone boundary only
for these owned feature branches. This follow-up changes documentation only; no
application implementation or test rerun was necessary. No feature CI runs were
returned by the current GitHub queries; no remote validation success is claimed.
Release/base/ancestry review, exact head CI, operational evidence and explicit
applicable merge/release/deployment/activation approvals remain outstanding.

## 2026-10-14: provider work withdrawn; Satflux-only delivery

The Product Owner clarified that BTCPay must not be changed and then explicitly
requested deletion of the published provider feature branch. Main deleted only
`webiumsk/btcpayserver:feat/satflux-pro-sales-pause`, protected by an expected-head
lease for reviewed commit `734791fdd8ac6df46088c43fa0152ad5f185be3e`. Remote
verification confirms absence; master remains
`3ec6a9847bd06e5dad348caaec373276dc718520`. No provider merge/deployment or
production mutation occurred. Local source is retained as historical evidence;
no republication/integration/deployment is authorized.

SATFLUX-004 is withdrawn from the release plan. The Satflux feature branch remains
published and application code is unchanged. The owner accepted the stated limitation
that Satflux guards do not block independently reachable direct BTCPay purchases;
provider-side automatic credit renewals also remain outside those guards. Do not
claim global purchase closure or deploy provider pause controls from the historical
runbook. SATFLUX-005 is narrowed to Satflux review/CI/staging and its existing
operational readiness. Merge/deployment/activation still require applicable approval.

## 2026-10-14: approved Satflux CI repair

The owner requested repair of PR #394 CI 38563933755 at `c22660c0`. Keep the scope
Satflux only. A confirmed 429 is fixed by an independent ordinary checkout fixture
account, not by increasing/disabling production limits. Real authentication/CSRF
and signed settlement remain in the browser scenario; JSON/status diagnostics must
not print document snapshots or auth state.

The typecheck wrapper must reject silent nonzero/compiler failures. Its previous
local zero-error success was unreliable and is superseded by the real captured
121-error run. The baseline may refresh only the 32 proven equivalent existing
diagnostic prefixes, retaining exactly 100 groups/121 occurrences and file/code
allowances. No broad suppression or error-count increase is permitted. Independent
security and QA must inspect the migration proof and regression behavior.

Use the existing feature branch for the reviewed repair and authorized publication;
final PR head CI is required. Local/remote test results remain distinct. No merge,
deployment, activation, provider code/configuration or production billing changes.

Local completion: independent security and QA accept the bounded fix. Full Playwright
passes 20 tests, three intentional promotion-only skips, zero failures/retries in
2.5 minutes; real checkout creation/signed settlement and recovery are exercised.
Six runner regressions, actual 121-diagnostic typecheck, 119 Vitest files/708 tests,
lint (zero errors/48 existing warnings), five-language parity, build, changed-seeder
Pint/syntax, Graphify AST update and doc-link/whitespace checks pass. Browser/runtime
and network remain disposable/synthetic, with no production connection. Fresh remote
head CI must be checked after this publication; local results are not its substitute.

Remote completion: repair commit `7b06ed7f1c1b7bda708e62887953a7a6303c6582`
passed all PHP, frontend and E2E jobs in
[CI 38594038116](https://github.com/webiumsk/satflux/actions/runs/38594038116).
Verified counts: 1,631 PHP tests/6,891 assertions, Pint 1,036 files, clean PHPStan,
six gate regressions, actual 121-error baseline with no new errors, 119 Vitest files/
708 tests, 20 E2E passes/three intentional promo skips/no retries. Lint, locales,
builds and dependency audits succeeded. The completion follow-up changes docs only;
later PR heads still need matching checks. Local task containers/network/proxy were
stopped/removed; provider scope remains withdrawn. No merge or deployment occurred.

## 2026-10-15: bounded Cashu wallet-change repair

Status: authorized Satflux defect repair on the existing unmerged feature branch.
The owner reports missing six-digit confirmation and an outstanding-settlement error
on unchanged saves, with two settled and one expired unpaid payment displayed.
These observations do not authorize inspecting or modifying production wallets.
The no-BTCPay-change constraint remains binding.

Reuse the existing password/session and email challenge, centralize configured Cashu
and shared wallet-path enforcement under the store lock, and preserve tenant/guest/
verification restrictions. Wizard selection alone is not a configured wallet: use
the provider's exact empty settings response or explicit missing configuration to
recognize first setup; unknown/malformed reads cannot remove a confirmation gate.

Treat an authoritative exact settings/payment-method match on an existing pure
Cashu store as read-only, with no provider mutation, journal or code consumption.
Real changes retain outstanding-invoice and settlement checks. Explicit false safety
means outstanding funds; missing/malformed/unavailable safety means verification is
unavailable. Neither permits mutation. Terminal visible payment labels do not prove
that no retained proofs or recoverable change exist.

Capture and consume the exact pre-write grant ID after confirmed success; encrypted
journal envelopes remain readable alongside legacy records. Failed local grant
finalization must not discard recovery intent. An older reader cannot safely handle
new unresolved envelopes, so prefer a forward correction over a blind code downgrade.
The pre-existing fallback combined-write durable journal/readback gap is documented,
not expanded into a provider or recovery redesign. No combined atomicity is claimed.

Require independent security/QA source review and focused/static/frontend checks
before publication; the complete backend suite and exact head CI must pass before
final delivery. Main owns shared documentation and existing branch publication.
No environment change, migration, billing rewrite, provider
modification, merge, deployment or activation is authorized by this repair.

Candidate evidence: independent security/QA accept final application manifest
`141a69b0f473cbc552f79f42fb7b1c070699a5e690df08f89061305cac553251`.
Focused Cashu 28/147 and both corrected fixture classes 32/109 pass; full Pint,
PHPStan, 726 Vitest tests, actual unchanged 121-diagnostic typecheck, lint (zero
errors/48 existing warnings), locale parity, build and graph/docs checks pass.
Initial full PHP had 1,648 passes and eight old fixture failures; the targeted
corrections preserve their assertions and negative ownership coverage. Exact-head
remote full CI remains required, so this is not a claim of local full-suite success.

## 2026-10-15: repair newly failing Composer audit without suppressions

The Cashu source commit `e24608d1` passed all application tests/static checks in
CI 38808562407, including 1,656 PHP cases/7,025 assertions, 726 Vitest cases and
20 browser cases (three intentional promotion skips). The final Composer audit
failed on existing `symfony/http-foundation` 7.4.14 with `CVE-2026-108082`.

Within the approved Satflux CI repair, update only this dependency to 7.4.21 using
Composer's partial update and unchanged Laravel/PHP constraints. This contains both
the security fix and the subsequent header-whitespace fix; do not stop at 7.4.19.
See the [upstream release](https://symfony.com/blog/symfony-7-4-21-released) and
[advisory](https://symfony.com/blog/cve-2026-108082-redos-in-headerutils-split-reachable-through-the-cache-control-request-header).
Do not add audit ignores, broaden constraints or update unrelated dependencies.

The generated lock changes one of 167 packages, retaining all other package objects
and metadata. An isolated manifests-only PHP 8.3/Composer run passes strict validation
and fresh `audit --locked` with no advisories. Existing vendor and production are
untouched. Security/QA must independently accept the exact lock, and new-head CI must
install it and repeat tests before delivery. No BTCPay, merge or deployment action.

## 2026-10-16: expose blocked wallet-change evidence without weakening safety

Owner testing confirms unchanged saves work, while a changed address is blocked.
CashuMelt version 1.4.0.3 is owner-reported; visible history shows two settled rows
and one expired unpaid row. Previous final head `6b289f75` passed all CI 38809977505,
including the updated dependency, with independent final QA acceptance.

Independent read-only source reviews establish missing visibility, not the live
asset state: the provider counts retained recovery fields and separate change rows;
Satflux discards those counts and normalizes some provider states for display.
Keep the provider boolean authoritative and preserve existing recovery behavior.

Within the authorized Satflux defect repair, add only safe diagnostic status/counts
to existing error/payment-list responses and known original provider state alongside
the existing normalized field. Counts are bounded integers or unknown, never inferred
amounts or permission. Do not expose/log raw provider extras, errors or recovery
material. The BTCPay client correction is limited to safety-endpoint logging and
error redaction; authentication, retries and unrelated logs are preserved.

Update the existing UI, five locales and user guides, test denied access, stale
snapshots, counter validation, sensitive-extra stripping, read-only behavior and
unchanged write/no-op/grant safety, then require independent security/QA and exact
head CI. No production inspection, provider modification, fund movement, new recovery
action, merge or deployment. Actual refusal diagnosis still needs the new read-only
counts/raw state; do not claim it is solved from screenshots alone.

Independent security and QA accept the frozen application/locale manifest recorded
in [CASHU_SAFETY_DIAGNOSTICS](CASHU_SAFETY_DIAGNOSTICS.md). Focused backend checks,
full frontend tests, full Pint and full PHPStan pass. A test-only translation mock
was made compatible with the existing TypeScript target without changing assertions
or expanding a baseline. Publication requires the remaining frontend checks and
fresh exact-head CI; local vendor does not validate the locked security patch.
Remaining frontend checks subsequently pass: actual typecheck (121 unchanged
baseline diagnostics), lint (zero errors/48 existing warnings), five-locale parity
and production build. Exact published-head CI remains required for handoff.

## 2026-10-16: owned CashuMelt and Satflux change recovery implementation

Status: explicitly authorized by the Product Owner. The restriction on changing
BTCPay concerns core and third-party plugins; the owned CashuMelt plugin may be
changed together with Satflux. Earlier blanket provider restrictions are superseded
only for this bounded owned-plugin initiative, not the withdrawn core subscription
sales-pause branch. No production access, fund operations, merge, release publication
or deployment is authorized.

Implement [CASHU_CHANGE_RECOVERY](CASHU_CHANGE_RECOVERY.md) using existing provider
recovery services and advisory locks. Add only Greenfield-scoped summary/export/
verification routes in CashuMelt and actual-owner-only action-bound six-digit
confirmation in Satflux. Consume authorization before one provider dispatch, sanitize
logs at source, retain uncertain outcomes and fresh verification, and keep unsupported
old-plugin behavior explicit. Do not lower sweep limits or discard small balances.

Separate repository branches, plugin 1.4.0.4 before dependent Satflux controls,
unchanged exact host pin, frozen-source independent security and QA, and disposable
stubbed tests are required. Preserve all existing billing, tenant and wallet-change
protections. Main owns shared state and publication. Application and plugin specialists
have disjoint writable ownership; core and other plugin source remain untouched.

Implementation evidence: independent security accepts plugin manifest `00769c84...`
and Satflux manifest `e1321b46...` (full hashes in the contract); independent QA
accepts both. Plugin `b86e6193` has green exact-head CI 38824816578 (583 maintained
tests), and the private 1.4.0.4 package matches the independently tested DLL. Satflux
full PHP 1,737/7,600 assertions, full frontend 778 cases, independent final focus 30,
Pint 1,041 files, PHPStan/typecheck/lint/parity/build and AST graph/docs checks pass.
Fresh-lock exact-head Satflux CI remains required after publication; real-host
installation and cross-application wire-level recovery remain staging acceptance.
No package release, merge, deployment, production change or real recovery performed.

## 2026-10-19: offline security and reliability investigation

Product Owner authorized offline analysis and focused reversible repository fixes
for guest concurrency, BTCPay file upload authorization, webhook store identity,
BTCPay app-list routing/logging and CashuMelt invalid-quote retries. Preserve
passwordless guests and all existing payment operations. Satflux focused tests:
82/82, 298 assertions; CashuMelt: 147/147 and successful build. Independent
security and QA reviews are complete. Production log conclusions are limited to
provided artifacts. No production access, changes, commits, package publication
or deployment occurred. See the incident report and read-only runbook linked from
PROJECT_STATE. The next milestone is operator-provided, redacted aggregate evidence;
publication requires separately reviewed clean-base branches and exact-head CI.

## 2026-10-20: scoped ticket images and retirement of email password reset

Status: owner-authorized implementation; publication and deployment remain separate.
Fix event-scoped ticket-type paths and use the merchant-scoped event logo endpoint,
matching the working store-logo permission model. Never fall back to the server key
for ticket images or infer URLs from opaque file IDs. Require the owned Tickets
2.0.4 additive logo response before deploying the consumer; preserve identity, schema,
existing ticket email QR behavior, core and third-party plugins.

Stage image replacement and removal until Save; retain the persisted event ID and
pending changes on failure. Independent QA identified and closed removal before Save.
Support JPEG/PNG/GIF/WebP up to 2 MiB in all three layers.

The owner chooses a temporary migration password entry for old accounts without
recovery/passkey credentials. Retire reset email and reset-token consumption uniformly,
including framework notification suppression, without invalidating existing accounts,
sessions or hashes. Redirect both historic URL formats on the server; this does not
remove secrets from old incoming access logs. Do not attribute the reported default
Laravel notices to abuse without request evidence. Independent security's missing
query-link server redirect is closed. See the contract for reproducible checks and
remaining provider persistence/staging gates. No production inspection was performed.


### Satflux publication authorization

The Product Owner subsequently requests pushing the Satflux changes to GitHub.
Commit/push only the reviewed consumer repair and its scoped tests/documentation in
`webiumsk/satflux`. Preserve local plugin changes and its installer without publishing
them under this request. Exact-head CI/review and provider-first staging remain
required; the push request does not authorize merging or deploying either repository.


### PR #396 obsolete reset-test alignment

The initial complete PHP CI run exposes five general-auth tests still asserting
legacy reset behavior. Preserve the Product Owner's disabled-reset decision and
update those expectations to the explicit 410/no-side-effect contract. Do not restore
email resets, skip the tests or change application/CI configuration for this fix.
The entire changed AuthTest and dedicated reset regressions pass locally (25 tests,
118 assertions) with disposable SQLite/array mail and no network. Independent QA
accepts the bounded test delta; fresh full CI is the next acceptance gate.


The follow-up CI passes all 1,836 PHP tests/8,425 assertions, Pint, Node and
Playwright, then exposes three unmatched baseline ignores for defects removed by
the ticket repair. Delete exactly those three entries; preserve all other patterns,
counts, PHPStan level and unmatched-ignore enforcement. Run the full PHPStan command
without restricting paths: it passes with no errors. Independent QA accepts the
exact three-entry deletion. Verify fresh exact-head CI. No application behavior
changes are needed for this correction.


### Ready-for-review partial-create visibility correction

CodeRabbit review of `9bc086fe` identifies one minor stale-list/count path after
an event is durably created but its image upload fails. Keep the known saved event
in the local list before refresh, retain editing ID/pending image for retry and
refresh before showing the image error (loading clears notices). Cancel must reveal
the saved event and enforce its event limit even when the refresh request fails.
Add bounded regression coverage and align existing SK/DE ticket terminology.
Independent QA accepts the source and independently passes all 13 focused tests.
Full lint/typecheck/locale parity/build pass; fresh published-head CI/review precede
handoff. No production,
backend/auth or provider modification is part of this follow-up.


### Integration after PR #395 merge

The owner merged #395 into `master` at `d37153ce` and requests resolving #396's
conflict. Merge that base into the existing feature branch, preserving both the
October 19 incident decisions and October 20 ticket/auth decisions. Only their
append sections conflict; no manual application-code resolution is needed. The
combined PHPStan baseline keeps both branches' reductions. Independent integration
QA accepts the result; combined offline checks pass (128 PHP tests/507 assertions,
13 frontend cases and full PHPStan). Require fresh combined-tree CI; this updates
the PR branch and does not
merge #396, publish the provider or deploy anything.

## 2026-10-21: unified Tickets sales and persisted merchant ordering

Status: implementation authorized by the Product Owner after reviewing the public
sales prototype and confirming that existing event authoring must be preserved.

The public sales page remains in the owned Satflux Tickets plugin on the BTCPay
host, using existing URLs. Combine event information, ticket selection and contact
entry before the existing hosted payment. Render saved title, full rich description,
physical/virtual type, optional image/location/end date, UTC times, effective
currency, capacities, redirects, email templates and optional raffle bundle. Remata
is example content only; introduce no accommodation-specific authoring fields or
universal free-entry claims.

Extend existing management lists in Satflux and native BTCPay with inline ordering;
no new Satflux page, tab or competing event/type form. The plugin owns the saved
order. Use a complete permutation, safe revision compare-and-swap and event-level
membership serialization; preserve disabled/default types, prices and sales counters.
Explicit old name/price sorting remains supported. Additive migration backfills by
name and ID because historical creation order was not stored.

The public retry flow must preserve immutable checkout intent, reuse the exact
invoice and retain hosted fulfillment authority. Independent security review found
a pre-existing incorrect internal-tag-prefix lookup and a related missing-invoice-ID
settlement recovery gap, now within the bounded integration review. Do not create
an additional invoice when existing intent evidence conflicts or lookup is unknown.

Separate owned repository branches and reviews are required. Candidate plugin
version is 2.1.0, retaining the uncommitted 2.0.4 dependency. No core/third-party
plugin source changes, real-fund tests, production changes, commits/publication,
merges or deployment are implied. Strict inventory holds and zero-price fulfillment
remain outside scope. See [implementation record](TICKETS_SALES_ORDERING.md).


### Tickets 2.1.0 local packaging and Satflux branch publication

The Product Owner explicitly requested an installable Tickets 2.1.0 package and
push of the Satflux branch to GitHub. Package the accepted, unchanged Release DLL
using the exact pinned BTCPay 2.4.5 packer, preserving standalone plugin identity
and recording archive/DLL hashes. Commit and push only the scoped Satflux feature
branch. This authorizes neither plugin source publication nor merge, installation,
release publication or deployment. Exact-head CI requires a pull request under the
current workflow; existing host dependency advisories and staging gates remain.


## 2026-10-22: public sales language and time-zone presentation

The approved 2.1.0 follow-up corrects plugin presentation without editing BTCPay
core. The host's invariant culture is not an anonymous customer's language preference.
Use allowlisted EN/SK/ES/DE/CS choice or bounded weighted browser languages, and
a CSRF-protected presentation-only language POST preserving the existing session
and incomplete draft. Do not change invoice language/settings or recreate intents.

Events currently store UTC instants without a venue time-zone field. Render those
instants in the visitor's browser zone and explicitly label the zone; keep UTC when
formatting is unavailable. Do not hardcode CET or reinterpret stored dates. Venue
time-zone authoring is a separate product decision, not silently inferred from
location text or language. Candidate version is 2.1.1; no schema change is required.


## 2026-10-22: automatic header language and content-addressed assets

The Product Owner requests changing language immediately from the header rather
than submitting a separate language button. Use the five constant dictionaries in
the existing DOM; update text/allowed attributes, local dates/amounts and form
language without HTTP requests or recipient-data transport. Retain input identity,
drafts, delivery choice, nonce and frozen checkout intent. The bounded backend
presentation action remains compatible.

Unversioned URLs allowed an old 2.1.0 script to be reused against the 2.1.1 page
in offline reproduction, matching the reported failure pair. Require content-hash
asset paths, exact version validation and explicit caching while retaining old
routes; do not weaken CSP. Reproduce the real shared host layout/CSP and check
actual generated route contracts, not only an overridden layout. This does not
confirm the operator's cache origin or authorize production cache/config changes.
Stored 08:00 UTC and browser-local 09:00 CET represent the same winter instant.

## 2026-10-22: physical event venue time, virtual visitor time

Status: Product Owner authorizes implementation and confirms every existing physical
Tickets event belongs to `Europe/Bratislava`. Add explicit IANA metadata with a
metadata-only historical backfill; never rewrite UTC instants. Future physical events
must choose a venue zone in existing authoring forms; old API clients remain compatible
with a clearly labelled unknown-zone UTC fallback. Physical public/ticket output uses
venue time even for foreign visitors; virtual public output uses visitor time. Provider
2.2.0 owns the catalog and civil conversion. Reject DST gaps and ambiguous edited civil
hours rather than silently choose an offset; UTC instant API compatibility remains.
Sparse date writes preserve original precision on unrelated edits. Install provider
before dependent Satflux consumer. See TICKETS_SALES_ORDERING.md for contract/review
ownership. No production operation, merge or deployment follows from this decision.

### 2026-10-22 clarification: store default with event override

The Product Owner approves using the Satflux store's saved timezone as the initial
choice for a new physical event, retaining a per-event override. Snapshot the chosen
zone on the event; later store changes must not alter existing events. Apply defaults
only from the matching store after provider validation, before user interaction.
Do not infer a zone from IP, browser location or a missing catalog.

Source inspection of pinned BTCPay 2.4.5 shows no persisted store timezone in its
standard Store API: the unknown outbound `timeZone` extension is not mapped. Satflux's
local `Store.timezone` is authoritative. Fix settings reload to prefer it rather than
show UTC and risk overwriting the saved choice on an ordinary subsequent save. The
manual form defaults UTC while the guest provisioner explicitly stores Europe/Vienna;
these are code findings, not production observations. Do not automatically rewrite
existing store records or change provisioning defaults in this milestone. Native
BTCPay event creation keeps explicit venue selection because it cannot read Satflux's
local store preference; do not invent a core field or cross-service write bridge.

The independent review also requires a native stale-schedule guard: original UTC
baseline hints detect concurrent start/end changes before civil conversion or writes,
retain the draft and require a fresh reload. These hints do not replace authorization.

### 2026-10-22: publish reviewed Satflux follow-up

The Product Owner explicitly authorizes pushing Satflux changes to its existing owned
feature branch. Publish the reviewed timezone/default/settings consumer and its docs
as an update to PR #397; keep plugin source/package publication separate. No merge,
production change or deployment is authorized. Preserve the unrelated image edit.

### PR #397 review: classify catalog and write failures separately

Confirm and fix the bounded CodeRabbit error-classification finding within the approved
Tickets scope. Catalog failures remain safely mapped; event writes use that mapping
only for exact allowlisted event-time codes when new time fields are present. Preserve
legacy UTC-only and unrelated provider exception behavior. Keep the shared code/field
map as the sole classification authority; no prefix matching or payment/API contract
expansion. Correct the three documentation comments in the same follow-up. Existing
publication authorization applies to the reviewed fix; no merge or deployment follows.

## 2026-10-24: PR #400 review fixes preserve authoritative wallet checks

The owner explicitly requested remediation. Integrate already-merged #399 through
master `709befa2` without rewriting the feature history. Treat settings 404 as absent
configuration consistently with existing consumers, but require a separate fresh,
strictly safe Cashu response; maintained provider source returns 200 for empty
configuration, so do not claim a proven provider regression. Cache only successful
presentation invoice scans for ten seconds, scoped by store/credential/server/state;
never reuse that advisory for a mutation. Keep unresolved-write and safety checks
fresh. Repair timer scheduling and visible retry guidance while preserving
identity/account revisions and stale-result isolation. Independent security and QA
review accepted this bounded scope; main retains publication ownership.

## 2026-10-27: implement a protected, bounded API reference

The owner approved implementation on a new branch after the read-only proposal.
Use Scramble at build time, reviewed OpenAPI 3.1 artifacts and locally pinned
Scalar. Serve a private admin/support portal with server-side authorization,
explicit scope exclusions and deterministic CI generation/validation. Preserve
session/CSRF, integration bearer, one-time code and webhook signature distinctions;
generation never calls production controller endpoints. No provider repository
writes or deployment approval are inferred.

Independent review exposed two concrete documentation/privacy defects: Mailgun
aliases were narrower than the actual receiver, and a separate Scalar MCP upload
control bypassed the normal renderer transport. Model all supported aliases while
retaining signatures, and disable MCP/AI/developer upload features explicitly.
Scoped dependency patches remove new advisories without a Vue/Node upgrade;
the CSS parser 6.1.4 -> 6.1.5 patch is the sole pre-existing package version change.
Security and QA accept digest `88db19b2`; remaining baseline advisories, incomplete
API coverage and offline PHP DNS failures are recorded rather than hidden by
weakened gates. Main owns publication and the next remote-CI handoff.

## 2026-10-27: repair PR #405 with reproducible npm 10 installs

The owner authorizes remediation and push to the same branch/PR. Keep security
patches and locked versions while moving the SDK utility override to project scope
for npm 10 peer resolution; restore missing esbuild dev/optional records. Require
normal clean-install evidence with CI's exact npm, not success over existing
node_modules, a CI toolchain change, legacy-peer flags or an audit bypass.

Correct all four reviewed reference inaccuracies. Document the existing named-PAT
exception for both admin and support because `User::isSupport()` includes both;
do not change authorization to fit previous prose. Add real-PAT regression coverage.
Independent QA/security accept digest `dc86ea04`; normal npm 10/11 installs and
fresh-dependency tests/build pass. Publication is authorized; merge/deployment is
not. Retain the docstring advisory separately instead of adding boilerplate or
weakening review configuration.


## 2026-10-28 - Chronological messages with separate critical visibility

The owner requests date-based message ordering, including security alerts. Replace
security pinning with one chronological feed while retaining critical labels, the
global unread-security banner and a dedicated critical filter. Apply category and
unread filtering before continuation, with user-scoped local keysets and encrypted
user/filter/page-size-bound cursors. Bounded upstream scans may return empty
continuation pages; they must not make older matches permanently unreachable.
Recognize actual BTCPay invoicestate invoice paths and resolve only owned stores to
local UUIDs. Preserve the existing 30-day read-local-message window and every unread
local alert. Document upstream offset insertion limits instead of claiming snapshot
stability. Automatically refresh expired cursors once, isolating stale responses.

Use the current merged master in an isolated feature worktree and preserve the
dirty bootstrap checkout served at local port 8080. Verification uses synthetic browser
data and disposable PHP targets. QA/security accept source digest `5c2bd32c`; obsolete
PHPStan exceptions are removed, with no baseline or auth/security gate relaxation.
Publication, PR-linked changelog synchronization and actual runtime deployment are
separate from this local implementation milestone.


The owner authorizes pushing the usability branch. PR407 is the canonical source
for one combined reviewed changelog fragment; keep the previously accepted runtime
implementation unchanged. CI/check initiation is evidence of publication, not
evidence of approval, merge or deployment.


## 2026-10-28 - Empty filtered-feed continuation remains navigable

Do not infer another filtered page from uninspected raw rows. Reuse the bounded
peek to consume excluded trailing rows, retaining a continuation if the scan budget
prevents proving exhaustion. A later scan can legitimately end empty, so Previous
must remain available outside the message-list branch. Regression tests reproduce
both failures before the fix; independent QA/security accept four-file `949cf289`.
Preserve the 500-row budget, cursor/ownership checks, canonical changelog and all
quality ratchets. Record old green CI separately from fresh followup verification.


## 2026-10-28 - Distinguish passing PHP tests from a failed security audit

Treat run 40753609416's passing 2072 PHP tests separately from its failed Composer
audit. Follow the live October 28 advisory range and official MIME 7.4.22 security
release, not stale indexed patch-version descriptions. Target only symfony/mime
with native Composer and verify actual freshly installed version/reference, normal
mail behavior and malformed MIME-parameter rejection. Preserve audit enforcement,
all other packages and runtime constraints. Independent QA/security accept lock
SHA `8f3133e4`; require fresh exact-head PHP-job completion through audit after push.


## 2026-10-28 - Gate new account creation with Turnstile only

The owner narrows the prior abuse proposal to Turnstile, leaving existing accounts
and their address/status handling alone. Enforce the challenge on the server before
new guest or enabled legacy registration side effects. Preserve authenticated retry
and signed recovery behavior; a public recovery key is never a login proof.

Use deployment-owned exact hostnames, a fixed Siteverify endpoint and register action; do not
trust incoming Host/forwarded-IP fields for the proof. Omit remoteip from Siteverify,
retain existing rate limits, and defer proxy/origin hardening as separate work.
Incomplete enabled configuration and provider failures cannot disable the gate.
Known public test credentials must fail closed in production.

Keep confirmed enrollment local after backup, require explicit fresh-proof retries,
and treat CF code as a trusted CSP origin without claiming executed third-party
code can be unloaded. Preserve all quality baselines; the public-config contract
test gains only the additive expected object. QA/security accept `305d24d0`.
Actual activation requires verified real keys and deployed configuration; a local
implementation, a merged PR or a disabled flag does not establish protection.


Publish the authorized Turnstile implementation as PR408 with one canonical
changelog fragment. Retain the independently accepted runtime scope while adding
publication metadata. Distinguish default-disabled readiness from actual deployed
protection; runtime credentials stay server-side and activation requires verification.


## 2026-10-28 - Keep one visible registration failure

Use the accessible inline signup error as the single failure presentation. Remove
the duplicate global toast to fix E2E selection and UX while preserving 409
identity protections; do not mask it with a relaxed locator. Keep German signup
copy consistent with formal auth language. QA/security accept `dab15e0d`; unchanged
backend evidence remains valid and fresh CI must verify the new full revision.
Widget activation remains distinct from reviewed code and public-key receipt.


## 2026-10-28 - Verify Turnstile asynchronous readiness against the provider SDK

Do not combine an asynchronously loaded Turnstile script with `turnstile.ready()`; the provider rejects this with3857. Use the documented named SDK onload handshake, registered before script insertion, with bounded cleanup and stale-attempt protection. A browser script load event or an early global alone does not release the pending handshake. Include independent real-SDK initialization evidence in addition to mocks; intercept all challenge/account traffic and never create production accounts for QA. Enabled public configuration and CSP are separate evidence from successful token verification.


Accept PR409's bounded asynchronous SDK compatibility fix after independent security/QA review and actual-SDK failure/initialization/retry evidence. Preserve server proof verification, post-backup loading and callback cleanup; neither a successful SDK render nor enabled public configuration establishes a completed human challenge or valid server secret. Publish a separate immutable user-facing PR409 changelog correction and keep owner merge/deployment separate.
