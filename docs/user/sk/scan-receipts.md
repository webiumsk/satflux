---
title: Skenovanie bločkov
category: invoicing
order: 14
updated: 2026-12-28
---

# Skenovanie bločkov

Bločky zo slovenských pokladníc eKasa pridáte do nákladov bez prepisovania. QR kód na bločku určuje doklad a jeho údaje vráti verejná služba Finančnej správy SR na overenie dokladu.

## Pridanie bločkov

1. Otvorte **Náklady** a kliknite na **Skenovať bločky**.
2. Načítajte kód jedným zo spôsobov:
   - **Zapnúť kameru** a držte QR kód bločku pred kamerou. Bločky môžete ukazovať jeden za druhým.
   - **Nahrať fotky** - naraz môžete vybrať viac fotiek.
   - Do poľa **Kód bločku** prepíšte UID vytlačené na bločku alebo použite USB čítačku QR kódov, akú poznáte od pokladní v obchodoch: kliknite do poľa a načítajte kód.
3. Skontrolujte dodávateľa, dátum a sumu. Údaje môžete upraviť.
4. Kliknite na **Pridať do nákladov**. Kým to neurobíte, bločky existujú len na tejto stránke.

Ak kamera počítača nezaostrí na malý QR kód, naskenujte bločky telefónom.

## Skenovanie telefónom

1. Na stránke skenovania v počítači kliknite na **Skenovať telefónom**. Zobrazí sa QR kód.
2. Naskenujte ho fotoaparátom telefónu a otvorte odkaz. Telefón nepotrebuje aplikáciu ani prihlásenie.
3. V telefóne zapnite kameru a skenujte bločky jeden za druhým, alebo kliknite na **Odfotiť bloček**. Hotové fotky z galérie pošlete cez **Nahrať fotky**. Ak eKasa bloček nepotvrdí, telefón si vypýta jeho fotku.
4. V počítači bločky skontrolujte a kliknite na **Pridať do nákladov**. Zobrazia sa tam do niekoľkých sekúnd.

QR kód platí hodinu a každý odoslaný bloček platnosť predĺži, najviac na 12 hodín. Nový QR kód alebo **Ukončiť skenovanie telefónom** ukončí platnosť predchádzajúceho. Ak ešte platí kód zobrazený skôr alebo na inom zariadení, stránka na to upozorní a umožní ho ukončiť. Kto má kód, môže vám posielať bločky, ale vaše náklady nevidí. Bločky patria firme, na ktorej stránke sa kód zobrazil. Stránky iných firiem zobrazia iba počet bločkov, ktoré nevedia otvoriť, a umožnia ich vymazať, napríklad keď vám niekto poslal nechcené.

Stránku v počítači môžete počas skenovania zavrieť. Bločky na vás počkajú 7 dní. Ak telefón stratí pripojenie, nechajte jeho stránku otvorenú, kým bločky nebudú označené ako odoslané. Ak eKasa bloček nepotvrdila a jeho fotka príde až po pridaní do nákladov, uložíte ju kliknutím na **Uložiť fotku**. Ak telefón pošle ďalšiu fotku bločku, ktorý už fotku má, stránka si nechá prvú. Ak bloček fotku potrebuje, druhá sa zobrazí, keď stránku po pridaní bločku znova otvoríte. Ak ju chcete použiť, uložte si obrázok zo stránky a priložte ho k nákladu.

## Čo sa uloží

Náklad sa uloží ako uhradený dňom nákupu, v eurách a s identifikátorom bločku ako číslom dokladu. IČO, DIČ, IČ DPH, rozpis DPH a položky nájdete v internej poznámke. Ak ste platili kartou, bankový pohyb neskôr priradíte v **Platbách**, pozrite [Kontrolu úhrad](/documentation/expense-payment-review).

Bloček uložený medzi nákladmi firmy sa druhýkrát nepridá. Na náklad s rovnakým názvom, dátumom a sumou stránka upozorní.

- **Úhrada faktúry:** bloček, ktorým ste zaplatili faktúru, nie je vopred vybraný. Pridajte ho, len ak faktúru nemáte medzi nákladmi, inak by sa suma započítala dvakrát.
- **eKasa bloček nepozná alebo neodpovedá:** bloček z pokladnice bez pripojenia sa v eKasa môže objaviť až neskôr a dátum so sumou má priamo v kóde. Skontrolujte ich, doplňte dodávateľa a bloček pridajte. Ostatné bločky majú v kóde iba UID a pridať sa dajú, až keď ich eKasa potvrdí, inak by stránka nevedela zistiť, či ich už nemáte. Skontrolujte UID alebo to skúste neskôr. Ak taký bloček predsa zadáte ako bežný náklad, najprv jeho dátum a sumu vyhľadajte medzi nákladmi: formulár nespozná bloček uložený pod jeho druhým kódom. Ako číslo dokladu použite UID, aby stránka skenovania náklad neskôr našla.
- **Neplatné doklady, vklady a výbery** sa pridať nedajú.

## Fotka bločku

Fotka sa ukladá iba vtedy, keď údaje nie sú potvrdené: eKasa bloček nenašla, neodpovedala alebo ste zmenili dátum či sumu. K nákladu sa vtedy uloží zmenšená verzia nahratej fotky; ak ste kód naskenovali kamerou, fotku môžete priložiť. Stránka fotku pred uložením zobrazí, kliknutím ju zväčšíte. Skontrolujte, či je na nej tento bloček, najmä ak prišla z telefónu, Satflux to neporovnáva. Ak sa fotka neuložila, napríklad preto, že ste stránku zatvorili, naskenujte bloček znova a stránka ponúkne jej doplnenie. Fotka bločku, ktorý sa zhoduje s eKasa, sa neukladá. Či vám na uchovanie dokladu stačia údaje z eKasa, si overte u účtovníka.

## Limit vyťažení

Každý bloček s údajmi z eKasa, ktorý pridáte do nákladov, použije jedno vyťaženie z rovnakého limitu ako čítanie údajov zo súborov ISDOC a PDF. Každý bloček sa započíta raz, aj keď jeho náklad stornujete a pridáte ho znova. Zobrazenie naskenovaného bločku, jeho odstránenie ani ručné vyplnenie sa nepočíta. Stránka zobrazuje počet zostávajúcich vyťažení; Enterprise limit nemá. Keď sa vyťaženia minú, zadajte bloček ako bežný náklad.

## Súkromie

Kód bločku posiela na overenie váš prehliadač priamo Finančnej správe SR, nie cez Satflux. Satflux dostane iba číslo, podľa ktorého sa bloček započíta raz, nikdy nie kód bločku ani jeho údaje. Číslo vzniká s vaším kľúčom, preto Satflux nevie, ku ktorému bločku patrí. QR kód na fotke číta váš prehliadač. Bločky z telefónu vrátane fotiek sa zašifrujú v telefóne a prečítajú ich iba vaše zariadenia s obnovovacou frázou. Satflux ich uchováva zašifrované, kým ich nepridáte alebo neodstránite. Inak ich po 7 dňoch automaticky vymaže. Uložený náklad aj fotka patria medzi vaše šifrované údaje.

Skenovanie je dostupné pri lokálnej fakturácii. Bločky z iných krajín pridajte ako bežný náklad.
