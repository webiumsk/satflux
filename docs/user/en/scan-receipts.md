---
title: Scan receipts
category: invoicing
order: 14
updated: 2026-12-28
---

# Scan receipts

Add receipts from Slovak eKasa cash registers to your expenses without typing them in. The QR code identifies the receipt, and the public receipt verification service of the Slovak Financial Administration returns its details.

## Add receipts

1. Open **Expenses** and select **Scan receipts**.
2. Read the code in one of these ways:
   - Select **Turn on camera** and hold the QR code of the receipt in front of the camera. You can show one receipt after another.
   - Select **Upload photos**. You can choose several photos at once.
   - In the **Receipt code** field, type the UID printed on the receipt, or use a USB QR code scanner like those at shop checkouts: select the field and scan the code.
3. Check the supplier, date and amount. You can edit them.
4. Select **Add to expenses**. Until you do, the receipts exist only on this page.

If the camera of your computer cannot focus on a small QR code, scan the receipts with your phone.

## Scan by phone

1. On the scanning page on your computer, select **Scan by phone**. A QR code appears.
2. Scan it with the camera of your phone and open the link. The phone needs no app and no sign-in.
3. Turn on the camera on the phone and scan one receipt after another, or select **Take a photo of a receipt**. To send photos you already have, select **Upload photos**. If eKasa does not confirm a receipt, the phone asks for its photo.
4. Check the receipts on your computer and select **Add to expenses**. They appear there within a few seconds.

The QR code works for one hour, and each receipt you send extends it, for at most 12 hours. A new QR code or **Stop scanning by phone** ends the previous one. If a code shown earlier or on another device still works, the page says so and lets you stop it. Anyone who has the code can send receipts to you, but cannot see your expenses. The receipts belong to the company whose page shows the code. Other pages only show how many receipts they cannot open and let you delete them, for example when someone sent you unwanted ones.

You can close the page on your computer while you scan. The receipts wait for you for 7 days. If the phone loses its connection, keep its page open until the receipts are marked as sent. If eKasa did not confirm a receipt and its photo arrives after you added it, select **Save photo** to save it. If the phone sends another photo of a receipt that already has one, the page keeps the first one. If the receipt needs a photo, the other one appears when you open the page again after adding the receipt. To use it, save the picture from the page and attach it to the expense.

## What is saved

The expense is saved as paid on the day of the purchase, in euros, with the receipt identifier as its document number. The company, tax and VAT numbers, the VAT breakdown and the items are in the internal note. If you paid by card, you can link the bank transaction later in **Payments**, see [Review expense payments](/documentation/expense-payment-review).

A receipt that is already among the expenses of the company is not added again. The page points out an expense with the same title, date and amount.

- **Payment of an invoice:** a receipt for paying an invoice is not selected in advance. Add it only if the invoice is not among your expenses, otherwise the amount would count twice.
- **eKasa does not know the receipt or does not respond:** a receipt from a register without a connection may appear in eKasa later, and its code contains the date and the amount. Check them, fill in the supplier and add the receipt. Any other receipt has only the UID in its code and cannot be added until eKasa confirms it, because the page could not tell whether you already have it. Check the UID or try again later. If you enter such a receipt as an ordinary expense instead, first look for its date and amount among your expenses: the form cannot recognize a receipt saved under its other code. Use the UID as the document number, so that the scanning page finds the expense later.
- **Invalid documents, cash deposits and withdrawals** cannot be added.

## Photo of the receipt

A photo is saved only when the details are not confirmed: eKasa did not find the receipt, did not respond, or you changed the date or the amount. A reduced version of the uploaded photo is then saved with the expense, and you can attach one if you scanned the code by camera. The page shows the photo before you save it; select it to enlarge it. Check that it shows this receipt, especially if it came from a phone, because Satflux does not compare them. If the photo was not saved, for example because you closed the page, scan the receipt again and the page offers to add it. The photo of a receipt that matches eKasa is not saved. Ask your accountant whether the details from eKasa are enough to keep as a record.

## Extraction limit

Each receipt with details from eKasa that you add to expenses uses one extraction from the same limit as reading data from ISDOC and PDF files. Each receipt counts once, even if you cancel its expense and add it again. Looking at a scanned receipt, removing it, or filling one in by hand uses none. The page shows how many extractions you have left; Enterprise has no limit. When none are left, enter the receipt as an ordinary expense.

## Privacy

Your browser sends the receipt code directly to the Slovak Financial Administration, not through Satflux. Satflux receives only a number that counts the receipt once, never the receipt code or its details. It is created with your key, so Satflux cannot tell which receipt it stands for. The QR code on a photo is read in your browser. Receipts from a phone, including photos, are encrypted on the phone and only your devices with the recovery phrase can read them. Satflux stores them encrypted until you add or remove them. Otherwise it deletes them automatically after 7 days. The saved expense and photo are part of your encrypted data.

Scanning is available with local-first invoicing. Add receipts from other countries as ordinary expenses.
