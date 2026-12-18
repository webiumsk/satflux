---
title: Export pro účetní
category: accounting-exports
order: 1
meta_description: Předejte účetnímu přehledný balík faktur a nákladů.
updated: 2026-12-18
---

# Export pro účetní

Satflux připraví doklady pro účetního ve formátech, které jeho program podporuje.

## Balík pro účetní

Ve firmě otevřete **Nástroje > Export pro účetní** a vyberte období. Výběr používá datum vystavení dokladů dané firmy včetně zaznamenaných nákladů, nikoli datum importu nebo úhrady. Export může obsahovat:

- Vystavené doklady (faktury, dobropisy) a jejich PDF
- Zaznamenané náklady
- Strukturovaná data pro účetní program, například ISDOC a Pohoda XML

ISDOC a generované soubory UBL se týkají vystavených dokladů. Podporované originály uložené u přijatých nákladů můžete zahrnout samostatně. Náhled příloh počítá tyto přijaté originály; generované PDF a XML vystavených dokladů do tohoto počtu nepatří.

## Kontrola výběru

Nulový počet přijatých dokladů znamená, že aktuálnímu výběru exportu neodpovídá žádný vhodný náklad. Zkontrolujte firmu, období a přes odkaz na Náklady ověřte data vystavení; zrušené náklady se nezahrnují. Pokud je doklad ještě pouze ve schránce e-faktur a ne v Nákladech, nejprve ho importujte.

## Bitcoin faktury se do balíčku nedostanou

Doklady číslované v Bitcoin číselné řadě firmy - Bitcoin faktury a jejich dobropisy - nejsou součástí balíčku. Náhled ukáže, kolik vystavených dokladů z období zůstalo mimo, a stejný počet uvádí `manifest.txt` v ZIPu, takže se balíček nikdy netváří jako úplný.

Zůstávají vystavenými doklady vaší firmy: účetní je předejte zvlášť. Seznam dokladů a jeho exporty, DPH report a firma sdílená s účetní je zobrazují dál.

## Omezení Pohody

Pohoda XML obsahuje rozpis DPH vystavených dokladů. Přijaté náklady se exportují jako celkové částky bez rozpisu DPH; jejich původní přílohy mohou podrobnou DPH obsahovat. U dokladů v cizí měně export do Pohody používá kurz 1, který je nutné při importu ověřit.

## Více částí ZIP

Větší výběr se rozdělí podle počtu dokladů nebo velikosti příloh. Části mohou pokrývat stejné datum; nejde o samostatná kalendářní období. Náhled i tlačítko stažení ukazují počet částí ZIP. Pokud se prohlížeč zeptá, povolte vícenásobné stahování a účetnímu předejte všechny části.

## Přímé sdílení

Účetnímu můžete také [sdílet firmu](/documentation/share-with-accountant), aby pracoval přímo v aplikaci.

## Další možnosti

- [Exporty CSV / XLSX](/documentation/csv-xlsx-exports) pro tabulky
- Výkaz DPH a audit v sekci **Nástroje** firmy
