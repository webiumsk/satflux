---
title: SEPA Instant QR (euro bank payments)
category: payments
order: 5
meta_description: Accept euro bank transfers via a SEPA Instant QR code, alongside Bitcoin.
---

# SEPA Instant QR (euro bank payments)

**SEPA Instant QR** lets you accept **euro bank transfers** at checkout: the customer scans a QR code with their banking app and sends a SEPA Instant payment. It sits alongside your Bitcoin and Lightning options.

## Set it up

1. Open your store and go to **SEPA Instant QR**.
2. Enter your bank details (the account that should receive the euro transfers) and enable the method.
3. Optionally send bank notifications directly to the store’s b-mail address. Supported Tatra banka messages can automatically confirm incoming payments after verification.

## Bank e-mail verification

Automatic confirmation requires verified bank origin and a matching receiving
account, payment reference, amount and currency. Messages with missing or ambiguous
evidence do not mark an invoice paid. Check the transfer in your banking app and
use manual confirmation when automatic verification is unavailable.

The server operator must configure a trusted bank-mail verifier. Delivery by an
e-mail provider alone does not verify the bank sender. Unsupported notification
formats and older plugin versions require manual verification. Confirmation time
depends on bank notification delivery and processing; it is not guaranteed to be
instant. FIO confirmation uses a bank-limited polling interval.

Supported classic plain-text Tatra banka messages can confirm payments automatically after the bank signature, receiving account, reference, amount and currency are verified. Other layouts, unsigned messages and SLSP e-mails require manual verification. Supported coverage is limited to the documented classic profile; check with the server operator when your bank changes its notification format. Fio, Revolut Business, Wise and NOP automatic confirmation remain available.

## Revolut Business

Stores running SEPA Instant QR plugin 0.9.0 or newer can confirm completed incoming transfers directly through the **Revolut Business API** (requires a Revolut Business plan with API access, Grow or higher). A read-only API key from the Revolut API Console works with 60-second catch-up polling or manual webhook setup; one-click webhook registration also requires webhook write permission. If your key enforces request signing, generate an Ed25519 signing key pair in SEPA settings and paste its public key into that API key in the Revolut API Console - generating the pair alone does not register it with Revolut. Automatic confirmation only settles completed credits whose live Revolut bank details match the original invoice IBAN.

## Wise

Stores running SEPA Instant QR plugin 0.9.0 or newer can also confirm incoming transfers directly through the **Wise API** (personal or business API token from Wise Settings -> API tokens). For EEA/UK profiles, generate an RSA-2048 SCA key pair in SEPA settings and upload the public key under Wise -> Settings -> API tokens -> Manage public keys so balance statements pass Strong Customer Authentication automatically. Optionally register a real-time `balances#credit` webhook (verified with Wise's official RSA-SHA256 public key) alongside 60-second catch-up polling. Automatic confirmation only settles verified credits whose structured `paymentReference` and live Wise IBAN match the original invoice. Wise's API documentation currently limits balance statement access with personal tokens to accounts based in the US, Canada, Australia, New Zealand, Singapore and Malaysia. After setup, run **Test confirmation backend** - it reads a statement from your account - and rely on automatic Wise confirmation only when that test passes.

**Which Wise API token to use.** A read-only token is enough to confirm payments: the server reads your Wise balance statement about once a minute and settles a payment when its reference, amount and receiving IBAN match. A full access token is needed only for the real-time webhook - Wise then notifies the server the moment a payment arrives, and the server reads the statement right away instead of waiting for the next minute. With a read-only token Wise refuses the webhook registration, and the page says so together with the answer Wise gave (this detailed message needs plugin 0.9.0.4 or newer - with an older plugin the page shows a general server error instead); without the webhook, payments are confirmed by the 60-second polling - provided **Test confirmation backend** passes for the saved settings; a refused webhook registration says nothing about that.

**Warning:** a full access token can do more than read - the Wise API lets it create recipients and transfers in your account (whether money can actually leave depends on Wise's rules for the account). It is stored encrypted on the BTCPay server and never displayed again, but treat it as a key to the account. If confirmation within a minute is enough, stay with a read-only token.

## Where is my payment

Every awaiting or needs-review payment whose reference starts with `QR-` has a **Where is my payment** button. It asks the public diagnostics service of the Slovak Financial Administration's instant payment notifier (NOP) what it knows about that reference and shows the timeline: transaction id created, bank notification stored, matched to the cash register, published, received.

What to expect:

- **NOP knows this id** appears for stores that confirm through NOP with an eKasa certificate, and for payments a notification-enabled bank account (Tatra banka, SLSP) reported.
- **NOP has not seen this id** is the normal answer for stores that confirm manually, through Fio or with bank e-mails requiring manual review: their references are generated locally, so NOP has nothing to show even when the money has already arrived (including payments already confirmed through Fio). It does not mean the customer has not paid - check your bank account.
- The timeline never says which account was credited. Always check the transfer in your banking app before marking a payment as paid - satflux does not confirm anything from this screen.

The same data is on [kdejemojaplatba.sk](https://www.kdejemojaplatba.sk/), an independent viewer of the same service.

## Notes

- Available to all accounts, including guests.
- Payments land in **your bank account** - this is a euro rail you control, separate from Bitcoin.
- Pairs well with [invoicing](/documentation/getting-started-with-invoicing) and [bank payment matching](/documentation/bank-payment-matching), which can reconcile incoming bank payments to your invoices.
