---
title: Contacts
category: invoicing
order: 3
meta_description: Manage the customers and suppliers you invoice.
updated: 2026-12-14
---

# Contacts

Contacts are the customers (and suppliers) you put on your documents. Adding a contact once means you can reuse it on every future invoice.

## Add a contact

Open **Contacts** in your company and choose **New contact**. Fill in the details you need:

- Name and address
- Tax identifiers (registration number, tax ID, VAT number)
- Email (used when you send a document by email)
- Default payment terms and bank details, if relevant
- **Pays in Bitcoin** (tab **Default values**) - once [Bitcoin invoices](/documentation/bitcoin-invoices) are enabled for the company, new invoices for this contact start as Bitcoin invoices

## Import contacts

Have an existing list? Use the **import** option to bring contacts in from a spreadsheet (CSV/XLSX). Map the columns once and Satflux creates or updates the contacts.

The file can be XLSX, XLS or CSV, at most **5 MB**, **5,000 rows** and **256 columns**. A larger file is refused as a whole - split it into smaller files. Formulas are not calculated: a formula cell is read as the result your spreadsheet program saved in the file, and formula-looking text in a CSV stays text.

## Peppol / e-invoicing IDs

If you send e-invoices (for example Slovak e-invoicing), your customers may need a Peppol participant ID. Satflux can derive it from the tax ID where possible, and the e-invoicing readiness checklist flags any contacts still missing one.

These fields and checklist items do not confirm provider compatibility or invoice delivery. Read the [current Slovak e-invoicing limitations](/documentation/efaktura-slovakia) before relying on this connection.

## Next step

[Issue your first invoice](/documentation/issue-your-first-invoice).
