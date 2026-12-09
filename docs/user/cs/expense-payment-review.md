---
title: Kontrola úhrad a duplicitních nákladů
category: invoicing
order: 13
updated: 2026-12-08
---

# Kontrola úhrad a duplicitních nákladů

## Přiřazení platby k existujícímu nákladu

V **Platbách** firmy zvolte párování nákladu u nespárovaného odchozího pohybu.
Zkontrolujte navržený náklad a potvrďte přiřazení. Nabízejí se náklady
bez přiřazeného bankovního pohybu se stejnou celou kladnou částkou a měnou,
neuhrazené i již označené jako uhrazené. Jako první jsou uvedeny náklady, u kterých
se shoduje i variabilní symbol platby; pokud platba variabilní symbol nemá, počítá
se shodná reference dokladu. Má-li platba jiný variabilní symbol než náklad, shoda
reference dokladu se nezohledňuje. Ostatní jsou označeny jako
shoda jen podle částky a seřazeny od data nejbližšího k platbě - takto se přiřazuje
platba kartou bez variabilního symbolu. Před potvrzením takového návrhu zkontrolujte
dodavatele a datum. Částečné úhrady, přeplatky a e-mailové pohyby s neověřeným
směrem platby nejsou vhodné.

Najetím myší, zaměřením z klávesnice nebo klepnutím na text protistrany u pohybu
zobrazíte celý popis platby, účet protistrany a variabilní symbol.

Potvrzení označí neuhrazený náklad jako uhrazený s datem bankovního pohybu. Náklad,
který jste již označili jako uhrazený, se pouze přiřadí a ponechá si vlastní datum
úhrady. V žádném případě nevznikne nový náklad. Zastaralé nebo konfliktní přiřazení se odmítne. Před dalším
pokusem obnovte seznam a zkontrolujte aktuální údaje.

Zrušení přiřazení nemění stav úhrady nákladu. Pokud potřebujete opravit také stav
úhrady, zkontrolujte náklad samostatně.

## Možné duplicitní náklady

Při zadávání nebo úpravě nákladu zkontrolujte případné upozornění na duplicitu.
Porovnává číslo dokladu, částku a měnu nebo název, datum přijetí, částku a měnu.
Neověřuje, zda jde o stejného dodavatele.

Otevřete navržený existující záznam a porovnejte jej. Upozornění nic neslučuje ani
nemaže a nebrání uložení samostatného oprávněného nákladu.

V lokální fakturaci se návrhy počítají v zařízení bez odesílání lokálních údajů
o nákladech na server.

Po přiřazení sloupců tabulky v **Importu nákladů** náhled porovná také existující
náklady a opakující se řádky v souboru. Zobrazí nejvýše dvacet upozornění.
Před importem je zkontrolujte; samotná podobnost řádek nepřeskočí ani nemění
dosavadní pravidla konfliktů interních čísel. Selhání kontroly duplicit se zobrazí
samostatně a neznamená, že žádné duplicity neexistují.
