---
title: "Zahlungseinstellungen des Shops"
category: payments
order: 4
meta_description: "Legen Sie Rechnungsfristen und öffentliche CSS-Links für Ihren Shop fest."
updated: 2026-12-12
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

Je nach Version von BTCPay Server hinter Ihrem Konto bietet der Tab **Checkout-Erscheinungsbild** eine Standardsprache für den Checkout und die automatische Erkennung der Browsersprache des Kunden. Wo stattdessen ein Hinweis erscheint, verwendet der Checkout eine Sprache für den gesamten Shop, die der Satflux-Administrator festlegt, und Kunden können sie auf der Checkout-Seite nicht umschalten. Wenden Sie sich für eine Änderung an den Support.

## Eigenes CSS

Eigene CSS-Links müssen vollständige HTTP- oder HTTPS-URLs sein. Korrigieren Sie nicht unterstützte Links vor dem Speichern.
