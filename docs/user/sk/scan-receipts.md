---
title: Skenovanie bločkov
category: invoicing
order: 14
updated: 2026-12-23
---

# Skenovanie bločkov

Bločky zo slovenských pokladníc eKasa pridáte do nákladov bez prepisovania. QR kód na bločku určuje doklad a jeho údaje vráti verejná služba Finančnej správy SR na overenie dokladu.

## Pridanie bločkov

1. Otvorte **Náklady** a kliknite na **Skenovať bločky**.
2. Načítajte kód jedným zo spôsobov:
   - **Zapnúť kameru** a držte QR kód bločku pred kamerou. Bločky môžete ukazovať jeden za druhým.
   - **Nahrať fotky** - naraz môžete vybrať viac fotiek.
   - Do poľa **Kód bločku** načítajte kód ručnou čítačkou alebo prepíšte UID vytlačené na bločku.
3. Skontrolujte dodávateľa, dátum a sumu. Údaje môžete upraviť.
4. Kliknite na **Pridať do nákladov**. Kým to neurobíte, bločky existujú len na tejto stránke.

Ak kamera počítača nezaostrí na malý QR kód, bloček odfoťte telefónom a nahrajte fotku.

## Čo sa uloží

Náklad sa uloží ako uhradený dňom nákupu, v eurách a s identifikátorom bločku ako číslom dokladu. IČO, DIČ, IČ DPH, rozpis DPH a položky nájdete v internej poznámke. Ak ste platili kartou, bankový pohyb neskôr priradíte v **Platbách**, pozrite [Kontrolu úhrad](/documentation/expense-payment-review).

Bloček uložený medzi nákladmi firmy sa druhýkrát nepridá. Na náklad s rovnakým dodávateľom, dátumom a sumou stránka upozorní.

- **Úhrada faktúry:** bloček, ktorým ste zaplatili faktúru, nie je vopred vybraný. Pridajte ho, len ak faktúru nemáte medzi nákladmi, inak by sa suma započítala dvakrát.
- **eKasa bloček nepozná alebo neodpovedá:** doplňte údaje ručne. Bloček z pokladnice bez pripojenia sa v eKasa môže objaviť až neskôr; dátum a sumu má priamo v kóde.
- **Neplatné doklady, vklady a výbery** sa pridať nedajú.

## Fotka bločku

K nákladu môžete uložiť zmenšenú fotku. Pri bločku, ktorý eKasa nenašla, je pri nahratej fotke uloženie vopred zapnuté. Fotky zaberajú miesto v synchronizovaných údajoch. Či vám na uchovanie dokladu stačia údaje z eKasa, si overte u účtovníka.

## Súkromie

Kód bločku posiela na overenie váš prehliadač priamo Finančnej správe SR, nie cez Satflux. QR kód na fotke číta váš prehliadač. Uložený náklad aj fotka patria medzi vaše šifrované údaje.

Skenovanie je dostupné pri lokálnej fakturácii. Bločky z iných krajín pridajte ako bežný náklad.
