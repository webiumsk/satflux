---
title: "Platobné nastavenia obchodu"
category: payments
order: 4
meta_description: "Nastavte časové limity faktúr a verejné CSS odkazy obchodu."
updated: 2026-12-14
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

Čo ponúka karta **Vzhľad pokladne**, závisí od verzie BTCPay Servera, na ktorej beží váš účet:

- **Jazyk pre zákazníkov** - vyberte jeden z jazykov nainštalovaných na platobnom serveri alebo ponechajte **Predvolený jazyk servera**. Použije sa na pokladni, účtenkách, žiadostiach o platbu, PoS termináli, crowdfundoch a ďalších stránkach, ktoré vidia vaši zákazníci. Zákazník ho na stránke neprepne a texty, ktoré vybraný jazyk nepokrýva, ostávajú v angličtine. Rovnako ako ostatné voľby na tejto karte je súčasťou platenej úpravy obchodu.
- Na starších serveroch karta namiesto toho ponúka predvolený jazyk pokladne a automatickú detekciu jazyka prehliadača zákazníka.
- Ak je namiesto týchto prvkov zobrazená poznámka, jazyk nastavuje pre celý obchod administrátor Satfluxu. Ak ho potrebujete zmeniť, kontaktujte podporu.

Jazyk, ktorý v zozname chýba, ešte nie je na platobnom serveri nainštalovaný - o jeho doplnenie požiadajte podporu.

## Vlastné CSS

Odkazy na vlastné CSS musia používať úplnú HTTP alebo HTTPS URL. Nepodporovaný odkaz treba pred uložením opraviť.
