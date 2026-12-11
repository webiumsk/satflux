---
title: Import expenses from SuperFaktura
category: invoicing
order: 12
updated: 2026-12-10
---

# Import expenses from SuperFaktura

Open your company’s **Tools > Import**, select **Expenses**, then choose **Import expenses**. You can also use **Expenses > Import**.

1. Select your SuperFaktura XLSX export, or an XLS/CSV file.
2. Review the suggested column mapping. Issue date and total are required.
3. Start the import and check the imported/skipped summary. Skipped rows show a reason.
4. Choose **View expenses** to see records from all years.

The current 33-column SuperFaktura export is recognized automatically. Original internal/document numbers, dates, totals and symbols are preserved. Supplier, category, payment and item details go into the internal note; the import does not create supplier contacts or separate expense items.

A dated payment with sufficient amount in the expense currency marks the expense paid. Partial and foreign-currency payments remain unpaid for review, with their original payment details retained. Older files containing only a payment date retain the existing paid behavior.

Existing internal numbers are skipped within the selected company. Rows without an internal number receive a new number; importing those rows again creates new expenses.

Limits: **10 MB, 2,000 rows, 256 columns** per file. Invalid or overlong rows are skipped without truncation. Spreadsheet formulas are treated as text.

In local-first invoicing, the spreadsheet is processed in your browser and saved with the existing encrypted invoicing data. Keep your recovery phrase backed up. PDF attachments are separate from spreadsheet import.


## Search and filter expenses

Use the status buttons and issue-date period to narrow the list. The initial period is the current year; choose all dates, a preset or your own date bounds. Open **More** to filter the amount, due date and text. Search covers internal and supplier document numbers, title, variable symbol and notes.

Choose **Filter** to commit advanced fields. On mobile, use the filter drawer. **Clear filters** (on mobile **Clear all**) removes the search and other criteria. Changing applied filters clears the current selection. Totals and **select all** use the entire filtered result, including records on other pages.

## Defaults for a new expense

The variable symbol follows the digits in the document number, including leading zeros. The delivery date follows the received date. Editing either default manually stops that link. Explicit values extracted from an attachment are preserved; existing expenses keep their saved values. A manually cleared delivery date stays blank after saving and reopening.

If the document number contains more than 32 digits, the automatic variable symbol stays blank and the document number is kept. Shortening the number restores the default until the symbol is edited manually.

Local expense changes wait for ongoing bank matching before they are saved. If the browser cannot coordinate changes, reload the tab or use an up-to-date browser. If a result cannot be confirmed, reload and check the saved record before another attempt. Later deliberate edits to a paid expense keep its existing payment status.

Unlink a bank payment before changing the linked expense amount or currency. Offline matches are confirmed again after synchronization. If a link needs review, Payments and the expense show a warning; unlink the unresolved bank link before matching again. Other matches and separately recorded payments are preserved. Use up-to-date clients on every device.

## Expense list summary

The summary below **Expenses** covers every document matching the current filters, across all pages. It shows the count, total and unpaid expense total. Selecting rows does not change it. Each currency has its own totals.

The unpaid expense total adds the full amounts of documents not marked paid. Partial payments retained in import notes are not automatically deducted; review those documents before treating this figure as an outstanding balance.

## PDF attachments on an individual expense

Open an individual expense and add its PDF. In local-first invoicing, attachments and extracted expense fields are saved with your encrypted local data. Each local attachment may be at most **10 MiB**. In the create or edit form, choose **Save** to save pending attachments. On the expense detail page, attachments are saved immediately after you finish or skip optional ISDOC processing.

Immediately after selecting a file, the app asks whether to allow temporary server processing to check embedded ISDOC or Factur-X / ZUGFeRD data or readable PDF invoice text. Choose **Keep attachment without processing** to skip. The attachment shows the check status and offers retry. If supported data is found, confirm extraction separately. Detection and extraction happen before form **Save**, which stays unavailable while a decision is open. Extraction uses your existing allowance and credits once per successful extraction. It does not perform OCR: image-only scans can still be attached and entered manually. Besides a PDF, you can attach a standalone ISDOC file (`.isdoc` or `.xml`) or an ISDOCX package (`.isdocx`). A package is read from its ISDOC entry and is kept as a download-only attachment.

A PDF with attached **Factur-X / ZUGFeRD** invoice data - the XML that many German and French suppliers embed in the PDF - is read from that data instead of the visible text: supplier, invoice number, issue, delivery and due dates, total and currency. The delivery date is the one stated in the data, otherwise the end of the billed period, otherwise the issue date. The total is the amount due, or the invoice total when nothing remains due; a credit note is negative. A supplier IBAN is filled only for a single bank-transfer payment to the supplier with nothing prepaid, and a payment reference becomes the variable symbol only when it is a number of at most 10 digits. Payment details from this data always require payment review, as with text PDFs, and never mark an expense paid or enable Payment QR on their own. Check the values against the printed invoice. If the attached data cannot be read, nothing is extracted and the visible text is not used instead; enter the fields manually. A PDF that also contains ISDOC is read from ISDOC.

A standalone **e-invoice XML** file (`.xml`) in UBL or Cross Industry Invoice (CII) syntax - the format of Peppol, XRechnung and other EN 16931 e-invoices - is read under the same rules: supplier, invoice number, dates, total and currency, and a variable symbol only from a numeric reference of at most 10 digits (in UBL a `/VS` prefix is accepted). The supplier IBAN is filled only when the document is not a credit note, payment is a single bank transfer, nothing is prepaid and the file names no separate payee. The account name stated in the file is not compared with the supplier, so confirm the recipient during payment review. In UBL the supplier is the legal name, otherwise the trading name, and the delivery date is the tax point date, otherwise the delivery date, otherwise the end of the billed period, otherwise the issue date. A UBL credit note becomes negative because the sign of its total is reversed. A credit note that already states a negative total therefore comes out positive, so check the sign of the imported total. Payment details from the file always require payment review and never mark an expense paid or enable Payment QR on their own. Extraction is offered only when the file states the invoice number, issue date, supplier name, currency and total, and is an invoice or a credit note; lines and other details are not checked. An XML file without these fields, or one that is neither such an e-invoice nor ISDOC, offers no extraction; you can still keep it as an attachment and enter the fields manually.

Text PDFs create a partial draft from recognized Slovak, Czech, English, German, Polish or Spanish invoice labels. The supplier name is taken from a label such as **Supplier** or **Seller**. When the document has no such label, the app may estimate the supplier: the one company that prints its own tax or company registration before a labelled, differently named customer. An estimate is marked in the form and in the preview and never brings a bank account with it. An estimate that matches the legal or trade name saved for your company is discarded; a name spelled differently on the document may not be recognized as yours. Check it against the original document. A bare **$** is read as USD unless the document names one of a few recognized other dollar currencies or countries, in which case the currency stays empty. A dollar currency outside that set can therefore be filled as USD, so check the currency against the original invoice. Text PDFs may have at most **25 pages** within the existing **10 MiB** attachment limit. Missing, conflicting or unsupported fields stay unfilled and do not clear saved supplier details. Check the extracted values against the original document. In create/edit forms, save after reviewing. On the expense detail page, text extraction opens a preview and requires **Save extracted values** before changing the expense; **Keep attachment only** leaves its fields unchanged. Existing ISDOC detail extraction still applies after its extraction confirmation. Text-PDF payment details always require payment review and never automatically mark an expense paid or enable Payment QR. If the imported amount has no currency, select the currency printed on the invoice before saving.

When a text PDF also shows a **payment QR code printed by the supplier** - PAY by square, an EPC (SEPA) code or QR Platba - the code is read as well once you confirm extraction. The PDF itself, including the printed code, has by then gone to the server for the temporary processing you allowed. To read the code, your browser draws the first three pages and searches the drawing; neither the drawing nor what was read from the code is sent anywhere for this, and no further extraction is counted. The code fills only what the text left empty: supplier IBAN, variable, constant and specific symbol and, when the text identifies the document as an invoice but states no total, the amount to pay with its currency. A currency stated in the text is never replaced; if the code is in another currency, its amount is not taken. When the text states a total without a currency and the code states the same amount, the currency of the code is filled. A QR Platba code that names no currency is in CZK, as its standard defines. If the text shows a currency that could not be recognized unambiguously, the code brings neither amount nor currency. If the text states a total that could not be settled, for example two totals that disagree, the code does not supply the total either. The date in a code is not used as the due date, because it is often the issue date. If the text and the code state a different account or variable symbol, neither value is filled and the form says so. A value that was in the form before, such as a selected contact's account or one you typed, stays and the notice says so; an account filled in by an earlier extraction and a variable symbol that only followed the document number are cleared. A printed account that differs from the one in the code can mean the invoice was tampered with, so verify it with the supplier. A code that offers several accounts brings no account. Standing orders, direct debits and several payments in one code are not read. When the first three pages show several payment codes that the app reads, they must agree: the account must be the same, and an amount, its currency or a symbol must not differ. An amount or symbol that one code leaves out is no disagreement, but an account is: a code without a single account, such as one that offers several, does not agree with a code that names one. Otherwise none is read. The values come from the most detailed code only and are not combined across codes. Codes that the app does not read - a standing order, an EPC code in another currency or a damaged code - take no part in this comparison. Later pages are not searched. A document that the text identifies as a credit note, or whose total is negative, takes nothing from a code. When the text does not tell an invoice from a credit note, the account and the symbols can still be filled, but not the amount. The account name in the code is not compared with the supplier. Values from the code require payment review like the rest of a text PDF draft, and on the expense detail page the saved supplier and account are kept, as is a saved variable symbol that the text and the code dispute; the preview says so. A code may be missed, for example a very small or damaged one; image-only scans are not searched.

For **Payment QR** after text extraction, check the payment details in the create/edit form; from the expense detail, open **Edit**. Compare the original document and payment history, verify the exact recipient, supplier IBAN, amount, currency and variable symbol, then confirm that the entire amount remains unpaid. Choose **Save**. **Payment QR** becomes available in the expense list only when the conditions under **Payment QR codes** below are met. Selecting a contact or extracting fields does not complete this review. Recorded payment evidence or a bank link prevents confirmation; extraction does not mark the expense paid or enable QR automatically.

If saving a larger attachment is interrupted, retry while the file is still selected. After reloading, remove the incomplete attachment and select the original file again. Complete the upload or remove the incomplete attachment before creating a full backup.

## Supplier contact and IBAN

In a new expense, optionally select **Supplier contact**. Its IBAN is copied into **Supplier IBAN**. If the contact has no IBAN, an account safely extracted from the same supplier's PDF/XML is used; otherwise the field stays empty. You can also enter the supplier name and IBAN manually. A conflicting supplier does not reuse another supplier's extracted account.

Saved expenses retain their supplier name and account when a contact later changes. Manual edits and cleared accounts survive subsequent extraction; use the expense editor to deliberately change them. Internal note is for notes and does not provide the QR recipient.

## Payment QR codes

An unpaid EUR expense with a positive amount, supplier name of up to 70 characters, valid supplier IBAN and a variable symbol of up to 10 digits offers **Payment QR** in its row. Choose **PAY by square** or **PayMe**. Check the recipient, exact amount and variable symbol in your bank app. Generating or scanning the QR does not mark the expense paid. Larger exact amounts unsupported by PayMe can use PAY by square.

No IBAN means no QR. Paid/cancelled expenses, bank conflicts, negative credit notes and imports requiring payment review have no payable QR. Selecting a contact does not complete payment review. For an older unpaid ISDOC/Peppol expense, open **Edit**, check the original document and payment history, and confirm the exact recipient, IBAN, amount, currency and variable symbol and that the entire amount remains unpaid. Save to enable **Payment QR** in the expense list. If you change payment details before saving, confirm them again. Recorded payment dates, nonzero or unclear payment amounts, and bank links prevent this confirmation. Historical supplier lines in notes are not copied into payment fields.

## Add a received credit note manually

In **Expenses**, choose **New received credit note**, or select **Received credit note** as the document type in the new expense form. Enter its own document number and variable symbol, supplier details and a **negative total**, then save. Received credits remain in Expenses, carry a label and reduce signed expense totals. They do not generate outgoing-payment QR codes or match debit expense payments.

The expense detail also offers **Add received credit note**. It prefills supplier details and a negative amount in a new form, leaving the new document number and variable symbol empty. This does not create a permanent link to the original expense. Issued customer credit notes remain under Documents > Credit notes.
