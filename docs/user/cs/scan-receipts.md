---
title: Skenování účtenek
category: invoicing
order: 14
updated: 2026-12-28
---

# Skenování účtenek

Účtenky ze slovenských pokladen eKasa přidáte do nákladů bez přepisování. QR kód na účtence určuje doklad a jeho údaje vrátí veřejná služba Finanční správy SR pro ověření dokladu.

## Přidání účtenek

1. Otevřete **Náklady** a klikněte na **Skenovat účtenky**.
2. Načtěte kód jedním ze způsobů:
   - **Zapnout kameru** a držte QR kód účtenky před kamerou. Účtenky můžete ukazovat jednu za druhou.
   - **Nahrát fotky** - najednou můžete vybrat více fotek.
   - Do pole **Kód účtenky** opište UID vytištěné na účtence nebo použijte USB čtečku QR kódů, jakou znáte od pokladen v obchodech: klikněte do pole a načtěte kód.
3. Zkontrolujte dodavatele, datum a částku. Údaje můžete upravit.
4. Klikněte na **Přidat do nákladů**. Dokud to neuděláte, účtenky existují jen na této stránce.

Pokud kamera počítače nezaostří na malý QR kód, naskenujte účtenky telefonem.

## Skenování telefonem

1. Na stránce skenování v počítači klikněte na **Skenovat telefonem**. Zobrazí se QR kód.
2. Naskenujte ho fotoaparátem telefonu a otevřete odkaz. Telefon nepotřebuje aplikaci ani přihlášení.
3. V telefonu zapněte kameru a skenujte účtenky jednu za druhou, nebo klikněte na **Vyfotit účtenku**. Hotové fotky z galerie pošlete přes **Nahrát fotky**. Pokud eKasa účtenku nepotvrdí, telefon si vyžádá její fotku.
4. V počítači účtenky zkontrolujte a klikněte na **Přidat do nákladů**. Zobrazí se tam během několika sekund.

QR kód platí hodinu a každá odeslaná účtenka platnost prodlouží, nejvýše na 12 hodin. Nový QR kód nebo **Ukončit skenování telefonem** ukončí platnost předchozího. Pokud ještě platí kód zobrazený dříve nebo na jiném zařízení, stránka na to upozorní a umožní ho ukončit. Kdo má kód, může vám posílat účtenky, ale vaše náklady nevidí. Účtenky patří firmě, na jejíž stránce se kód zobrazil. Stránky jiných firem zobrazí jen počet účtenek, které neumějí otevřít, a umožní je smazat, například když vám někdo poslal nechtěné.

Stránku v počítači můžete během skenování zavřít. Účtenky na vás počkají 7 dní. Pokud telefon ztratí připojení, nechte jeho stránku otevřenou, dokud účtenky nebudou označené jako odeslané. Pokud eKasa účtenku nepotvrdila a její fotka přijde až po přidání do nákladů, uložíte ji kliknutím na **Uložit fotku**. Pokud telefon pošle další fotku účtenky, která už fotku má, stránka si nechá první. Pokud účtenka fotku potřebuje, druhá se zobrazí, když stránku po přidání účtenky znovu otevřete. Pokud ji chcete použít, uložte si obrázek ze stránky a přiložte ho k nákladu.

## Co se uloží

Náklad se uloží jako uhrazený dnem nákupu, v eurech a s identifikátorem účtenky jako číslem dokladu. IČO, DIČ, IČ DPH, rozpis DPH a položky najdete v interní poznámce. Pokud jste platili kartou, bankovní pohyb později přiřadíte v **Platbách**, viz [Kontrola úhrad](/documentation/expense-payment-review).

Účtenka uložená mezi náklady firmy se podruhé nepřidá. Na náklad se stejným názvem, datem a částkou stránka upozorní.

- **Úhrada faktury:** účtenka, kterou jste zaplatili fakturu, není předem vybraná. Přidejte ji, jen pokud fakturu nemáte mezi náklady, jinak by se částka započítala dvakrát.
- **eKasa účtenku nezná nebo neodpovídá:** účtenka z pokladny bez připojení se v eKasa může objevit až později a datum s částkou má přímo v kódu. Zkontrolujte je, doplňte dodavatele a účtenku přidejte. Ostatní účtenky mají v kódu jen UID a přidat je lze, až když je eKasa potvrdí, jinak by stránka nepoznala, zda je už nemáte. Zkontrolujte UID, nebo to zkuste později. Pokud takovou účtenku přesto zadáte jako běžný náklad, nejprve její datum a částku vyhledejte mezi náklady: formulář nepozná účtenku uloženou pod jejím druhým kódem. Jako číslo dokladu použijte UID, aby stránka skenování náklad později našla.
- **Neplatné doklady, vklady a výběry** přidat nelze.

## Fotka účtenky

Fotka se ukládá jen tehdy, když údaje nejsou potvrzené: eKasa účtenku nenašla, neodpověděla nebo jste změnili datum či částku. K nákladu se pak uloží zmenšená verze nahrané fotky; pokud jste kód naskenovali kamerou, fotku můžete přiložit. Stránka fotku před uložením zobrazí, kliknutím ji zvětšíte. Zkontrolujte, zda je na ní tato účtenka, zejména pokud přišla z telefonu, Satflux to neporovnává. Pokud se fotka neuložila, například proto, že jste stránku zavřeli, naskenujte účtenku znovu a stránka nabídne její doplnění. Fotka účtenky, která se shoduje s eKasa, se neukládá. Zda k uchování dokladu stačí údaje z eKasa, si ověřte u účetního.

## Limit vytěžení

Každá účtenka s údaji z eKasa, kterou přidáte do nákladů, použije jedno vytěžení ze stejného limitu jako čtení údajů ze souborů ISDOC a PDF. Každá účtenka se započítá jednou, i když její náklad stornujete a přidáte ji znovu. Zobrazení naskenované účtenky, její odstranění ani ruční vyplnění se nepočítá. Stránka zobrazuje počet zbývajících vytěžení; Enterprise limit nemá. Až vytěžení dojdou, zadejte účtenku jako běžný náklad.

## Soukromí

Kód účtenky posílá k ověření váš prohlížeč přímo Finanční správě SR, ne přes Satflux. Satflux dostane jen číslo, podle kterého se účtenka započítá jednou, nikdy ne kód účtenky ani její údaje. Číslo vzniká s vaším klíčem, proto Satflux neví, ke které účtence patří. QR kód na fotce čte váš prohlížeč. Účtenky z telefonu včetně fotek se zašifrují v telefonu a přečtou je jen vaše zařízení s obnovovací frází. Satflux je uchovává zašifrované, dokud je nepřidáte nebo neodstraníte. Jinak je po 7 dnech automaticky smaže. Uložený náklad i fotka patří mezi vaše šifrované údaje.

Skenování je dostupné při lokální fakturaci. Účtenky z jiných zemí přidejte jako běžný náklad.
