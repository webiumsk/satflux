---
title: "Platební nastavení obchodu"
category: payments
order: 4
meta_description: "Nastavte časové limity faktur a veřejné CSS odkazy obchodu."
updated: 2026-12-14
---

# Platební nastavení obchodu

## Časová nastavení

Nastavení obchodu zobrazují časy v minutách:

- Platnost faktury a časovač přijímají **1 až 34 560 minut**.
- Sledování plateb přijímá **10 až 34 560 minut**.

Jde o výchozí hodnoty obchodu. Jejich změna neodstraní existující pozastavení změny peněženky ani nepřepíše termíny starších faktur.

## Potvrzení on-chain plateb

Na kartě **Platba** určuje volba **Považovat fakturu za vyrovnanou, když platba má**, kolik potvrzení v blocích potřebuje on-chain Bitcoin platba, aby byla faktura vyrovnaná: **1**, **2** nebo **6**. Lightning platby jsou vyrovnané hned po přijetí a toto nastavení se jich netýká.

Obchod, který měl dříve nastavené vyrovnání už při nepotvrzené platbě, tuto volbu zobrazuje, dokud ji nezměníte. Novější verze BTCPay Serveru nepotvrzené platby nevyrovnávají a tuto volbu berou jako 1 potvrzení.

## Jazyk pokladny

Co nabízí karta **Vzhled pokladny**, závisí na verzi BTCPay Serveru, na které běží váš účet:

- **Jazyk pro zákazníky** - vyberte jeden z jazyků nainstalovaných na platebním serveru nebo ponechte **Výchozí jazyk serveru**. Použije se na pokladně, účtenkách, žádostech o platbu, PoS terminálu, crowdfundech a dalších stránkách, které vidí vaši zákazníci. Zákazník jej na stránce nepřepne a texty, které vybraný jazyk nepokrývá, zůstávají v angličtině. Stejně jako ostatní volby na této kartě je součástí placené úpravy obchodu.
- Na starších serverech karta místo toho nabízí výchozí jazyk pokladny a automatickou detekci jazyka prohlížeče zákazníka.
- Pokud je místo těchto prvků zobrazena poznámka, jazyk nastavuje pro celý obchod administrátor Satfluxu. Pokud jej potřebujete změnit, kontaktujte podporu.

Jazyk, který v seznamu chybí, ještě není na platebním serveru nainstalován - o jeho doplnění požádejte podporu.

## Vlastní CSS

Odkazy na vlastní CSS musí používat úplnou HTTP nebo HTTPS URL. Nepodporovaný odkaz je třeba před uložením opravit.
