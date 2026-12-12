---
title: "Store payment settings"
category: payments
order: 4
meta_description: "Set invoice timing and public CSS links for your store."
updated: 2026-12-12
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

Depending on the BTCPay Server version behind your account, the **Checkout appearance** tab offers a default checkout language and automatic detection of the customer's browser language. Where a note replaces these controls, the checkout uses one language for the whole store, set by the Satflux administrator, and customers cannot switch it on the checkout page. Contact support to change it.

## Custom CSS

Custom CSS links must use a complete HTTP or HTTPS URL. An unsupported link must be corrected before saving.
