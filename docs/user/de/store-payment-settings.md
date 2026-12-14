---
title: "Zahlungseinstellungen des Shops"
category: payments
order: 4
meta_description: "Legen Sie Rechnungsfristen und öffentliche CSS-Links für Ihren Shop fest."
updated: 2026-12-14
---

# Zahlungseinstellungen des Shops

## Zeitvorgaben

Die Shop-Einstellungen zeigen Zeitspannen in Minuten an:

- Rechnungsablauf und Anzeige-Timer erlauben **1 bis 34.560 Minuten**.
- Die Zahlungsüberwachung erlaubt **10 bis 34.560 Minuten**.

Dies sind Shop-Standardwerte. Änderungen heben weder eine bestehende Sperre für einen Wallet-Wechsel auf noch ändern sie Fristen älterer Rechnungen.

## On-Chain-Bestätigungen

Im Tab **Zahlung** legt **Rechnung als settled betrachten, wenn die Zahlung** fest, wie viele Blockbestätigungen eine On-Chain-Bitcoin-Zahlung benötigt, bevor die Rechnung als beglichen gilt: **1**, **2** oder **6**. Lightning-Zahlungen gelten sofort nach Eingang als beglichen und sind davon nicht betroffen.

Ein Shop, der zuvor bereits unbestätigte Zahlungen als beglichen gewertet hat, zeigt diese Auswahl weiter an, bis Sie sie ändern. Neuere Versionen von BTCPay Server werten unbestätigte Zahlungen nicht mehr als beglichen und behandeln diese Auswahl als 1 Bestätigung.

## Checkout-Sprache

Was der Tab **Checkout-Erscheinungsbild** anbietet, hängt von der Version von BTCPay Server hinter Ihrem Konto ab:

- **Sprache für Kunden** - wählen Sie eine der auf dem Zahlungsserver installierten Sprachen oder behalten Sie **Standardsprache des Servers** bei. Sie gilt für den Checkout, Belege, Zahlungsanforderungen, den Point of Sale, Crowdfunds und die anderen Seiten, die Ihre Kunden sehen. Kunden können sie auf der Seite nicht umschalten, und Texte, die die gewählte Sprache nicht abdeckt, bleiben auf Englisch. Wie die anderen Optionen dieses Tabs gehört sie zur kostenpflichtigen Shop-Anpassung.
- Auf älteren Servern bietet der Tab stattdessen eine Standardsprache für den Checkout und die automatische Erkennung der Browsersprache des Kunden.
- Wo stattdessen ein Hinweis erscheint, legt der Satflux-Administrator die Sprache für den gesamten Shop fest. Wenden Sie sich für eine Änderung an den Support.

Eine Sprache, die in der Liste fehlt, ist auf dem Zahlungsserver noch nicht installiert - wenden Sie sich an den Support, um sie ergänzen zu lassen.

## Eigenes CSS

Eigene CSS-Links müssen vollständige HTTP- oder HTTPS-URLs sein. Korrigieren Sie nicht unterstützte Links vor dem Speichern.
