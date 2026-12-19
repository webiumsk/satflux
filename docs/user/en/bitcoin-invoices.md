---
title: Bitcoin invoices in a separate number series
category: invoicing
order: 6
meta_description: Issue invoices paid in Bitcoin in their own number series, with a Bitcoin payment QR code and without e-invoicing (Peppol).
updated: 2026-12-19
---

# Bitcoin invoices in a separate number series

When you know a customer will pay in Bitcoin, you can issue the invoice as a **Bitcoin invoice**. It differs from an ordinary invoice in three ways:

- it is numbered in its **own number series**, separate from your other invoices,
- it always carries the **Bitcoin payment QR code** of your store,
- it is **not sent through e-invoicing (Peppol)** - you deliver it by e-mail or post.

Bitcoin invoices are part of local-first invoicing, the mode described in [Getting started with invoicing](/documentation/getting-started-with-invoicing).

> Whether an invoice may stay out of e-invoicing depends on your tax obligations, not on the payment method alone. Satflux does not decide this for you. Check with your accountant which invoices you may issue this way.

## Before you start

Your company needs a **linked store**, because the invoice must be payable in Bitcoin. Open the company profile, tab **Contact and billing details**, and choose the store in **Store for Bitcoin payment**. Without a linked store the Bitcoin series cannot be created and the option is not offered on invoices.

## Enable Bitcoin invoices

In the invoicing top menu open **Tools → Application** and the tab **Number series**. In the box **Invoices paid in Bitcoin** choose **Enable Bitcoin invoices**. Until Bitcoin invoices are enabled, a new invoice shows a link **Enable Bitcoin invoices** under the customer that takes you to this tab (if the company has no store yet, the link **Link a store** leads to the company profile). Satflux creates two number series:

| Series | Format | First number in 2026 |
| --- | --- | --- |
| Bitcoin invoices | `XBTYYYYNNNN` | `XBT20260001` |
| Bitcoin credit notes | `XBTDYYYYNNNN` | `XBTD20260001` |

You can rename a series, change its format or enter the last used number, the same way as for any other series. Two rules apply:

- The format must produce numbers that cannot be mistaken for another series of the same document type. Satflux refuses a format that would.
- A Bitcoin series is never the default series, and each document type has at most one.

**Why `XBT` and not `BTC`?** In a number format the letter `C` stands for a counter digit, so `BTC` cannot be used as fixed text. `XBT` is a currency code commonly used for Bitcoin.

You can also create the series by hand: add a series for invoices or credit notes and tick **Series for invoices paid in Bitcoin**. The box can be ticked only while the series is being created.

## Issue a Bitcoin invoice

On a new invoice, tick **Bitcoin invoice** below the customer. Satflux then:

- shows the next number of the Bitcoin series,
- switches the **Bitcoin / Lightning** payment on, through the linked store,
- switches the bank transfer off (you can switch it back on if you also want bank details on the invoice).

The store and the Bitcoin payment cannot be changed while the invoice is a Bitcoin invoice. Untick **Bitcoin invoice** to return to an ordinary invoice - this is possible until the invoice is issued.

Issuing works as usual. The number is reserved on the server from the Bitcoin series' own counter, so your ordinary invoices continue without a gap.

### Customers that always pay in Bitcoin

Open the contact, tab **Default values**, and tick **Pays in Bitcoin**. Once Bitcoin invoices are enabled and the store is linked, every new invoice for this contact starts as a Bitcoin invoice. You can still untick it on a single invoice, and once you change the switch yourself, picking another customer no longer moves it.

## After issuing

- The invoice shows a **Bitcoin** label in the list and on its detail.
- Instead of the e-invoice panel, the detail says the document is not sent through e-invoicing. The document history records it as well.
- Deliver the invoice with **Send by email**, or download the PDF and send it by post.
- The number series and the Bitcoin payment of an issued Bitcoin invoice can no longer be changed.
- Bitcoin invoices and their credit notes are not part of the [export for your accountant](/documentation/export-for-your-accountant). The export preview shows how many documents were left out; hand them to your accountant separately.

### Filter in the document list

When the company has a Bitcoin series, the invoice and credit-note lists get a **Bitcoin** button among the filters. One click shows only documents of the Bitcoin series, a second click clears the filter. Under **+ More** there is a **Number series** field with three choices: **All**, **Bitcoin series only** and **Without the Bitcoin series**. The filter combines with status, period and the other filters, and also applies to bulk actions and the list export.

### VAT report

For a company with a Bitcoin series the VAT report has a **Number series** field. It opens with **Without the Bitcoin series** - Bitcoin invoices and their credit notes are not in it, and a line above the report says how many documents of the period were left out. **Bitcoin series only** shows a separate report for the Bitcoin documents, **All documents** the whole period. CSV and print contain what is currently shown.

> The view in the report does not change your tax obligations. For the owner and members with the Member role, the alert for the VAT registration turnover limit always counts all documents, Bitcoin invoices included. For a member with the Accountant role it counts only the documents that member sees - that is, without Bitcoin invoices.

### Shared company

A member with the **Accountant** role does not see Bitcoin invoices and their credit notes - neither in the list nor in the VAT report. It is a display rule, not data protection; see [Share a company with your accountant](/documentation/share-with-accountant).

A **credit note** created from a Bitcoin invoice is numbered in the Bitcoin credit-note series and is not sent through e-invoicing. It cannot be issued in an ordinary series: if you removed the Bitcoin credit-note series, Satflux asks you to create it again first (**Enable Bitcoin invoices**, or add the series by hand).

## Good to know

- Only the latest number of **each series** can be deleted - a Bitcoin invoice does not block deleting your latest ordinary invoice, and the other way round.
- Whether a series is a Bitcoin series is set when the series is created and cannot be changed afterwards; a Bitcoin series also keeps its document type. If you created a series by mistake, delete it and create a new one.
- A Bitcoin series cannot be deleted while documents on this device use it (drafts included). The check sees only the documents this device already has - if you work on more devices, let them synchronize before you delete a series.
- Bitcoin series exist for **invoices and credit notes**. Proformas, recurring invoices and automatically issued invoices (for example from WooCommerce) use the default series.

## Related

- [Companies and branding - Numbering](/documentation/companies-and-branding)
- [Slovak e-invoicing](/documentation/efaktura-slovakia)
- [Contacts](/documentation/contacts)
