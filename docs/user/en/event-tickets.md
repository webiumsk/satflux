---
title: Event tickets and display order
category: payments
order: 20
updated: 2026-12-04
---

# Event tickets and display order

Create and edit events in your existing Tickets app. The title, rich description, physical or virtual type, location, dates, image, currency and capacity settings define the public offer.

## Family tickets and accommodation

Expand an event in Satflux and open **Family tickets and accommodation**. With Satflux Tickets 2.4.0 installed on BTCPay, you can configure offers, child ages, stay dates, rooms and beds here. Set the base price of each ticket in **Ticket types**. If the tab only shows saved rules and a sample order, check the plugin version on the connected BTCPay server.

For a **Meetup/Concert**, set the event capacity and ticket prices. To include one child for free, assign both ticket types to the same offer. Select the **Adult** and **Child** roles, enter the maximum child age and allow one free child per booking with a paying adult. An age limit of 12 includes children who are 12 on the first day of the event.

Enter quantities and try the draft before saving. At €85 per adult and €60 per child, one adult with two children pays **€145** (85 + 0 + 60). Two adults with one child pay **€170**. The sample uses the draft rules and configured capacity of an empty venue, so you can test before sales open. Once the price is right, save the rules to apply them to new orders, including bookings through WooCommerce.

For an overnight event, create an offer for each stay. Specify rooms, bed counts and the ticket types that include accommodation. A free child still uses one admission and any bed included in the ticket. For a conference with optional accommodation, also offer an admission-only ticket.

## Order your ticket types

Expand an event and open **Ticket types**. Choose **Edit order**, drag a type or use the up/down buttons, then **Save order**. **Cancel** discards the draft. Include inactive types in your ordering; the public offer skips them while retaining the relative order. New types are appended. Prices and issued tickets are unchanged.

Ordering requires the compatible **Satflux Tickets 2.1.0** plugin. If another administrator changed the event while you edited, reload the latest order before saving again.

## Public sales

Share the existing public event link on your BTCPay server. Visitors choose ticket types and enter attendee details on one page, then complete payment in BTCPay. With Satflux Tickets 2.1.1, the page uses your browser language and offers a language selector (EN/SK/ES/DE/CS). With Satflux Tickets 2.2.0, physical events show the venue time zone and its UTC offset, wherever the visitor is. Virtual events use the visitor’s browser time zone with a clearly labelled UTC fallback. Tickets for one email address are delivered together; separate recipients receive their own tickets. Preserve your configured virtual-event access instructions in the event and email settings.

From Satflux Tickets 2.1.2, select a language in the page header to update the page immediately. Selected tickets and incomplete recipient details stay in place.

## Event time zone

For a physical event, choose the venue’s IANA time zone in the existing event form, for example Europe/Bratislava. Enter the time at the venue. Existing physical events receive Europe/Bratislava under the approved historical migration; stored UTC instants stay unchanged. Changing only the zone changes presentation, not the scheduled instant. Editing a date explicitly changes the schedule; an unavailable or ambiguous hour during a clock change must be corrected before saving. An older plugin must be upgraded before using the new time fields. Your draft remains available after an error.

For a new physical event, Satflux preselects the store’s saved zone when supported. You can choose a different venue zone in the same form. This choice is saved on the event; changing the store zone later does not change existing events. In native BTCPay, select the venue zone explicitly.
