---
title: "Platobné nastavenia obchodu"
category: payments
order: 4
meta_description: "Nastavte časové limity faktúr a verejné CSS odkazy obchodu."
updated: 2026-12-12
---

# Platobné nastavenia obchodu

## Časové nastavenia

Nastavenia obchodu zobrazujú časy v minútach:

- Platnosť faktúry a časovač prijímajú **1 až 34 560 minút**.
- Monitorovanie platieb prijíma **10 až 34 560 minút**.

Ide o predvolené hodnoty obchodu. Ich zmena neodstráni existujúce pozastavenie zmeny peňaženky ani neprepíše termíny starších faktúr.

## Potvrdenia on-chain platieb

Na karte **Platby** určuje voľba **Faktúru považovať za vyrovnanú, keď platba má**, koľko potvrdení v blokoch potrebuje on-chain Bitcoin platba, aby bola faktúra vyrovnaná: **1**, **2** alebo **6**. Lightning platby sú vyrovnané hneď po prijatí a toto nastavenie sa ich netýka.

Obchod, ktorý mal predtým nastavené vyrovnanie už pri nepotvrdenej platbe, túto voľbu zobrazuje, kým ju nezmeníte. Novšie verzie BTCPay Servera nepotvrdené platby nevyrovnávajú a túto voľbu berú ako 1 potvrdenie.

## Jazyk pokladne

Podľa verzie BTCPay Servera, na ktorej beží váš účet, ponúka karta **Vzhľad pokladne** predvolený jazyk pokladne a automatickú detekciu jazyka prehliadača zákazníka. Ak je namiesto týchto prvkov zobrazená poznámka, pokladňa používa jeden jazyk pre celý obchod, ktorý nastavuje administrátor Satfluxu, a zákazník ho na stránke pokladne neprepne. Ak ho potrebujete zmeniť, kontaktujte podporu.

## Vlastné CSS

Odkazy na vlastné CSS musia používať úplnú HTTP alebo HTTPS URL. Nepodporovaný odkaz treba pred uložením opraviť.
