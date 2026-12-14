---
title: "Store payment settings"
category: payments
order: 4
meta_description: "Set invoice timing and public CSS links for your store."
updated: 2026-12-14
---

# Store payment settings

## Payment timing

Store settings show durations in minutes:

- Invoice expiration and the display timer accept **1 to 34,560 minutes**.
- Payment monitoring accepts **10 to 34,560 minutes**.

These are store defaults. Changing them does not remove an existing wallet-change hold or rewrite the deadlines of earlier invoices.

## On-chain confirmations

On the **Payment** tab, **Consider invoice settled when payment has** sets how many block confirmations an on-chain Bitcoin payment needs before its invoice is settled: **1**, **2** or **6**. Lightning payments settle as soon as they are received and are not affected.

A store that was earlier set to settle on unconfirmed payments keeps showing that choice until you change it. Newer BTCPay Server versions no longer settle unconfirmed payments and treat that choice as 1 confirmation.

## Checkout language

What the **Checkout appearance** tab offers depends on the BTCPay Server version behind your account:

- **Language for customers** - choose one of the languages installed on the payment server, or keep **Server default**. It applies to checkout, receipts, payment requests, the point of sale, crowdfunds and the other pages your customers see. Customers cannot switch it on the page, and texts the chosen language does not cover stay in English. Like the other options on this tab, it is part of the paid store customization.
- On older servers the tab offers a default checkout language and automatic detection of the customer's browser language instead.
- Where a note replaces these controls, the language is set for the whole store by the Satflux administrator. Contact support to change it.

A language missing from the list is not installed on the payment server yet - contact support to have it added.

## Custom CSS

Custom CSS links must use a complete HTTP or HTTPS URL. An unsupported link must be corrected before saving.
