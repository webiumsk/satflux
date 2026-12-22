---
title: Export for your accountant
category: accounting-exports
order: 1
meta_description: Hand your accountant a clean package of invoices and expenses.
updated: 2026-12-18
---

# Export for your accountant

When it is time to do the books, Satflux can package your documents for your accountant in the formats they use.

## Accountant package

From your company, open **Tools > Accountant export** and choose the period. Selection uses the issue date of documents in that company, including recorded expenses. It does not use the import or payment date. Satflux assembles an export that can include:

- Issued documents (invoices, credit notes) and their PDFs
- Recorded expenses
- Structured data your accountant's software can import (for example ISDOC, and Pohoda XML where applicable)

ISDOC and generated UBL files cover issued documents. Supported originals already attached to received expenses can be included separately. The attachment preview counts those received originals; generated issued PDFs and XML files are not part of that count.

## Check the selection

A zero received count means no expenses are eligible for the current export selection. Check the company, period and issue dates using the Expenses link; cancelled expenses are excluded. If a document is still only in the e-invoice inbox and not in Expenses, import it first.

## Bitcoin invoices are left out

Documents numbered in the company's [Bitcoin number series](/documentation/bitcoin-invoices) - Bitcoin invoices and their credit notes - are not part of the package. The preview shows how many issued documents of the period were left out; the package itself does not mention them.

They remain issued documents of your company: hand them to your accountant separately. You find them in the document list with the **Bitcoin** filter, and the [VAT report](/documentation/bitcoin-invoices) has a separate view for them. In a [shared company](/documentation/share-with-accountant) a member with the Accountant role does not see them either.

## Pohoda limitations

Pohoda XML includes VAT breakdown for issued documents. Received expenses are exported as totals without a VAT breakdown; their original attachments may still contain detailed VAT information. Foreign-currency Pohoda entries use an exchange rate of 1, which needs checking during import.

## Multiple ZIP parts

Larger selections are split by document count or attachment size. Parts can cover the same date; they are not calendar-period partitions. The preview and download action show the number of ZIP parts. Allow multiple downloads if your browser asks, and hand every part to your accountant.

## Sharing directly

If you would rather your accountant work in the app, you can instead [share the company with them](/documentation/share-with-accountant) - they get live access without exporting anything.

## Also useful

- [CSV / XLSX exports](/documentation/csv-xlsx-exports) for spreadsheets
- VAT report and audit views inside the company's **Tools**
