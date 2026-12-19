---
title: Export pre účtovníka
category: accounting-exports
order: 1
meta_description: Odovzdajte účtovníkovi čistý balík faktúr a nákladov.
updated: 2026-12-18
---

# Export pre účtovníka

Keď príde čas na účtovníctvo, Satflux vie zabaliť vaše doklady pre účtovníka vo formátoch, ktoré používa.

## Balík pre účtovníka

Vo firme otvorte **Nástroje > Export pre účtovníka** a zvoľte obdobie. Výber používa dátum vystavenia dokladov danej firmy vrátane zaznamenaných nákladov, nie dátum importu alebo úhrady. Satflux zostaví export, ktorý môže obsahovať:

- Vystavené doklady (faktúry, dobropisy) a ich PDF
- Zaznamenané náklady
- Štruktúrované dáta, ktoré softvér účtovníka vie importovať (napríklad ISDOC a Pohoda XML, kde je to relevantné)

ISDOC a generované UBL súbory sa týkajú vystavených dokladov. Podporované originály uložené pri prijatých nákladoch môžete zahrnúť samostatne. Náhľad príloh počíta tieto prijaté originály; generované PDF a XML vystavených dokladov do tohto počtu nepatria.

## Kontrola výberu

Nulový počet prijatých dokladov znamená, že aktuálnemu výberu exportu nezodpovedá žiadny vhodný náklad. Skontrolujte firmu, obdobie a cez odkaz na Náklady overte dátumy vystavenia; zrušené náklady sa nezahŕňajú. Ak je doklad ešte iba v schránke e-faktúr a nie v Nákladoch, najprv ho importujte.

## Bitcoin faktúry sa do balíka nedostanú

Doklady číslované v [Bitcoin číselnom rade](/documentation/bitcoin-invoices) firmy - Bitcoin faktúry a ich dobropisy - nie sú súčasťou balíka. Náhľad ukáže, koľko vystavených dokladov z obdobia zostalo mimo; samotný balík ich nespomína.

Zostávajú vystavenými dokladmi vašej firmy: účtovníkovi ich odovzdajte osobitne. Nájdete ich v zozname dokladov cez filter **Bitcoin** a [DPH report](/documentation/bitcoin-invoices) má pre ne samostatný pohľad. V [zdieľanej firme](/documentation/share-with-accountant) ich člen s rolou Účtovník tiež nevidí.

## Obmedzenia Pohody

Pohoda XML obsahuje rozpis DPH vystavených dokladov. Prijaté náklady sa exportujú ako celkové sumy bez rozpisu DPH; ich pôvodné prílohy môžu podrobnú DPH obsahovať. Pri dokladoch v cudzej mene export do Pohody používa kurz 1, ktorý treba pri importe overiť.

## Viac častí ZIP

Väčší výber sa rozdelí podľa počtu dokladov alebo veľkosti príloh. Časti môžu pokrývať rovnaký dátum; nejde o samostatné kalendárne obdobia. Náhľad aj tlačidlo stiahnutia ukazujú počet častí ZIP. Ak sa prehliadač opýta, povoľte viacnásobné sťahovanie a účtovníkovi odovzdajte všetky časti.

## Priame zdieľanie

Ak chcete, aby účtovník pracoval priamo v aplikácii, môžete namiesto toho [zdieľať s ním firmu](/documentation/share-with-accountant) - dostane živý prístup bez akéhokoľvek exportu.

## Tiež užitočné

- [CSV / XLSX exporty](/documentation/csv-xlsx-exports) do tabuliek
- Výkaz DPH a auditné pohľady v sekcii **Nástroje** firmy
