---
title: Pay Button
category: payments
order: 2
meta_description: Fügen Sie mit einem HTML-Ausschnitt eine Bitcoin-Zahlungsschaltfläche auf Ihrer Website ein.
updated: 2026-12-29
---

# Pay Button

Ein **Pay Button** ist ein HTML-Ausschnitt, mit dem Sie Bitcoin oder Lightning auf Ihrer Website empfangen, etwa für Trinkgeld oder Spenden.

## Schaltfläche erstellen

1. Öffnen Sie **Pay Button** in Ihrem Shop.
2. Wählen Sie einen festen oder vom Kunden bestimmten Betrag und die Währung.
3. Kopieren Sie das erzeugte HTML und fügen Sie es auf Ihrer Seite ein.

Beim Anklicken öffnet der Besucher die Zahlungsansicht. Für einen vollständigen Onlineshop verwenden Sie die WooCommerce-Integration anstelle einzelner Schaltflächen.

## Rücksprungadresse nach der Zahlung

Die optionale **Browser-Weiterleitung** ist die Seite, zu der Kunden nach der Zahlung zurückkehren. Sie muss eine vollständige HTTP- oder HTTPS-Adresse sein, etwa `https://example.com/thanks?order=123`. Relative Pfade und andere URL-Schemata werden abgelehnt. Korrigieren Sie ungültige Adressen, bevor Sie den erzeugten Code kopieren.

Wenn der Code auf Ihrer Website `redirectURL` enthält, ist er älter und leitet Kunden nicht zu dieser Adresse zurück. Erzeugen Sie den Code neu und ersetzen Sie ihn auf Ihrer Website.

Um über Zahlungen informiert zu werden, richten Sie die E-Mail-Regeln des Shops ein. Die Schaltfläche selbst sendet keine Benachrichtigungen an Ihren Server.
