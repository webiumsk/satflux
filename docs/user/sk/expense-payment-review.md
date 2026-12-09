---
title: Kontrola úhrad a duplicitných nákladov
category: invoicing
order: 13
updated: 2026-12-08
---

# Kontrola úhrad a duplicitných nákladov

## Priradenie platby k existujúcemu nákladu

V **Platbách** vašej firmy zvoľte párovanie nákladu pri nespárovanom odchádzajúcom
pohybe. Skontrolujte navrhnutý náklad a potvrďte priradenie. Ponúkajú sa náklady
bez priradeného bankového pohybu s rovnakou celou kladnou sumou a menou, neuhradené
aj už označené ako uhradené. Ako prvé sú uvedené náklady, pri ktorých sa zhoduje aj
variabilný symbol platby; ak platba variabilný symbol nemá, počíta sa zhodná
referencia dokladu. Ak má platba iný variabilný symbol než náklad, zhoda referencie
dokladu sa neberie do úvahy. Ostatné sú
označené ako zhoda len podľa sumy a zoradené od dátumu najbližšieho k platbe - takto
sa priraďuje platba kartou bez variabilného symbolu. Pred potvrdením takého návrhu
skontrolujte dodávateľa a dátum. Čiastočné úhrady, preplatky a e-mailové pohyby
s neovereným smerom platby nie sú vhodné na toto párovanie.

Prejdením myšou, zameraním z klávesnice alebo ťuknutím na text protistrany pri pohybe
zobrazíte celý popis platby, účet protistrany a variabilný symbol.

Potvrdenie označí neuhradený náklad ako uhradený s dátumom bankového pohybu. Náklad,
ktorý ste už označili ako uhradený, sa len priradí a ponechá si vlastný dátum
úhrady. V žiadnom prípade sa nevytvorí nový náklad. Zastarané alebo konfliktné priradenie sa odmietne. Pred ďalším
pokusom obnovte zoznam a skontrolujte aktuálne údaje.

Zrušenie priradenia nemení stav úhrady nákladu. Ak potrebujete opraviť aj stav
úhrady, skontrolujte náklad samostatne.

## Možné duplicitné náklady

Pri zadávaní alebo úprave nákladu skontrolujte prípadné upozornenie na duplicitu.
Porovnáva číslo dokladu, sumu a menu alebo názov, dátum prijatia, sumu a menu.
Neoveruje, či ide o rovnakého dodávateľa.

Otvorte navrhnutý existujúci záznam a porovnajte ho. Upozornenie nič nezlučuje ani
nemaže a nebráni uloženiu samostatného oprávneného nákladu.

V lokálnej fakturácii sa návrhy vypočítavajú v zariadení bez odosielania lokálnych
údajov o nákladoch na server.

Po priradení stĺpcov tabuľky v **Importe nákladov** náhľad porovná aj existujúce
náklady a opakujúce sa riadky v súbore. Zobrazí najviac dvadsať upozornení.
Pred importom ich skontrolujte; samotná podobnosť riadok nepreskočí ani nemení
doterajšie pravidlá pre konflikty interných čísel. Zlyhanie kontroly duplicít sa
zobrazí samostatne a neznamená, že žiadne duplicity neexistujú.
