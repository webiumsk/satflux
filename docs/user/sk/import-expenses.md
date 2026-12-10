---
title: Import nákladov zo SuperFaktúry
category: invoicing
order: 12
updated: 2026-12-10
---

# Import nákladov zo SuperFaktúry

Vo firme otvorte **Nástroje > Import**, vyberte **Náklady** a kliknite na **Import nákladov**. Import nájdete aj cez **Náklady > Import**.

1. Vyberte export XLSX zo SuperFaktúry alebo súbor XLS/CSV.
2. Skontrolujte navrhnuté mapovanie stĺpcov. Dátum vystavenia a suma sú povinné.
3. Spustite import a skontrolujte počet importovaných a preskočených riadkov aj dôvody preskočenia.
4. Cez **Zobraziť náklady** otvoríte záznamy zo všetkých rokov.

Aktuálny export SuperFaktúry s 33 stĺpcami sa rozpozná automaticky. Zachovajú sa pôvodné interné čísla, čísla dokladov, dátumy, sumy a symboly. Údaje dodávateľa, kategórie, úhrad a položiek sa uložia do internej poznámky. Import nevytvára kontakty dodávateľov ani samostatné položky nákladu.

Úhrada s dátumom a dostatočnou sumou v mene nákladu označí náklad ako uhradený. Čiastočné úhrady a úhrady v inej mene zostanú neuhradené na kontrolu so zachovanými údajmi úhrady. Pri starších súboroch obsahujúcich iba dátum úhrady zostáva pôvodné označenie ako uhradené.

Existujúce interné čísla sa v danej firme preskočia. Bez interného čísla sa pridelí nové; opakovaný import takých riadkov vytvorí nové náklady.

Limity sú **10 MB, 2 000 riadkov a 256 stĺpcov** na súbor. Neplatné alebo príliš dlhé riadky sa preskočia bez skracovania. Vzorce sa spracujú ako text.

Pri lokálnej fakturácii sa súbor spracuje vo vašom prehliadači a uloží medzi existujúce šifrované údaje. Zálohujte si obnovovaciu frázu. Prílohy PDF sa importujú samostatne.


## Vyhľadávanie a filtrovanie nákladov

Zoznam zúžite tlačidlami stavu a obdobím podľa dátumu vystavenia. Na začiatku sa zobrazuje aktuálny rok; môžete zvoliť všetky dátumy, predvolené obdobie alebo vlastné hranice. V ďalších filtroch nastavíte sumu, splatnosť a hľadaný text. Vyhľadáva sa v internom čísle, čísle dodávateľského dokladu, názve, variabilnom symbole a poznámkach.

Rozšírené podmienky potvrďte tlačidlom **Filtrovať**. Na mobile použite panel filtrov. **Vymazať filtre** (na mobile **Vymazať všetko**) odstráni vyhľadávanie aj ostatné podmienky. Zmena použitých filtrov zruší aktuálny výber. Súčty aj **vybrať všetky** používajú celý filtrovaný výsledok vrátane záznamov na ďalších stranách.

## Predvyplnenie nového nákladu

Variabilný symbol sa priebežne nastavuje podľa číslic v čísle dokladu vrátane úvodných núl. Dátum dodania sa nastavuje podľa dátumu prijatia. Ručnou úpravou predvyplnenej hodnoty sa jej prepojenie vypne. Výslovné hodnoty vyťažené z prílohy sa zachovajú; existujúce náklady si ponechajú uložené hodnoty. Ručne vymazaný dátum dodania zostane prázdny aj po uložení a opätovnom otvorení.

Ak číslo dokladu obsahuje viac ako 32 číslic, automatický variabilný symbol zostane prázdny a číslo dokladu sa zachová. Po skrátení čísla sa predvyplnenie obnoví, pokiaľ symbol neupravíte ručne.

Lokálne zmeny nákladov pred uložením počkajú na prebiehajúce párovanie platieb. Ak prehliadač nedokáže koordinovať zmeny, znovu načítajte kartu alebo použite aktuálny prehliadač. Ak výsledok nemožno potvrdiť, pred ďalším pokusom kartu znovu načítajte a skontrolujte uložený záznam. Neskoršia vedomá úprava uhradeného nákladu zachová jeho existujúci stav úhrady.

Pred zmenou sumy alebo meny prepojeného nákladu odpojte bankovú platbu. Offline párovania sa po synchronizácii znovu overia. Ak treba prepojenie skontrolovať, v Platbách aj pri náklade sa zobrazí upozornenie; pred opätovným párovaním nevyriešené bankové prepojenie odpojte. Ostatné párovania a samostatne zaznamenané úhrady sa zachovajú. Na všetkých zariadeniach používajte aktuálnu verziu aplikácie.

## Sumár nákladov

Sumár pod zoznamom **Nákladov** zahŕňa všetky doklady zodpovedajúce aktuálnym filtrom na všetkých stránkach. Zobrazuje počet, celkovú sumu a sumu neuhradených nákladov. Výber položiek súčet nemení. Každá mena má vlastné súčty.

Suma neuhradených nákladov zahŕňa celé sumy dokladov, ktoré nie sú označené ako uhradené. Čiastočné úhrady uložené v poznámkach z importu sa automaticky neodpočítavajú. Pred použitím súčtu ako zostávajúceho dlhu tieto doklady skontrolujte.

## PDF príloha k jednotlivému nákladu

Otvorte konkrétny náklad a pridajte jeho PDF. V lokálnom účtovníctve sa prílohy aj vyťažené údaje ukladajú medzi vaše šifrované lokálne dáta. Jedna lokálna príloha môže mať najviac **10 MiB**. Vo formulári vytvorenia alebo úpravy stlačte **Uložiť**, aby sa uložili pripravené prílohy. V detaile nákladu sa prílohy uložia ihneď po dokončení alebo preskočení voliteľného spracovania ISDOC.

Hneď po výbere súboru sa aplikácia opýta na povolenie dočasného spracovania na serveri na kontrolu vloženého ISDOC alebo údajov Factur-X / ZUGFeRD, prípadne čitateľného textu PDF faktúry. Voľbou **Ponechať prílohu bez spracovania** kontrolu preskočíte. Pri prílohe vidíte stav kontroly a môžete ju zopakovať. Ak sa nájdu podporované údaje, samostatne potvrďte vyťaženie. Kontrola aj vyťaženie prebehnú pred **Uložiť** vo formulári; kým čaká rozhodnutie, uloženie je nedostupné. Každé úspešné vyťaženie sa raz započíta do vášho existujúceho limitu alebo kreditov. Nejde o OCR: obrázkové skeny môžete naďalej priložiť a údaje zadať ručne. Okrem PDF môžete priložiť samostatný súbor ISDOC (`.isdoc` alebo `.xml`) alebo balík ISDOCX (`.isdocx`). Balík sa číta z jeho položky ISDOC a ukladá sa ako príloha, ktorú možno len stiahnuť.

PDF s vloženými údajmi faktúry **Factur-X / ZUGFeRD** - XML, ktoré do PDF vkladajú mnohí nemeckí a francúzski dodávatelia - sa číta z týchto údajov namiesto viditeľného textu: dodávateľ, číslo faktúry, dátum vystavenia, dodania a splatnosti, suma a mena. Dátum dodania je ten, ktorý uvádzajú údaje, inak koniec fakturovaného obdobia, inak dátum vystavenia. Suma je čiastka na úhradu, alebo celková suma faktúry, ak už nič nezostáva uhradiť; dobropis je záporný. IBAN dodávateľa sa vyplní len pri jedinej platbe bankovým prevodom dodávateľovi bez zaplatenej zálohy a platobná referencia sa stane variabilným symbolom len vtedy, keď je to číslo s najviac 10 číslicami. Platobné údaje z týchto dát vždy vyžadujú kontrolu úhrady, rovnako ako pri textových PDF, a samy nikdy neoznačia náklad ako uhradený ani nesprístupnia Platobné QR. Hodnoty skontrolujte podľa vytlačenej faktúry. Ak sa vložené údaje nedajú prečítať, nevyťaží sa nič a viditeľný text sa namiesto nich nepoužije; polia zadajte ručne. PDF, ktoré obsahuje aj ISDOC, sa číta z ISDOC.

Samostatný súbor **XML e-faktúry** (`.xml`) v syntaxi UBL alebo Cross Industry Invoice (CII) - formát e-faktúr Peppol, XRechnung a ďalších podľa EN 16931 - sa číta podľa rovnakých pravidiel: dodávateľ, číslo faktúry, dátumy, suma a mena a variabilný symbol len z číselnej referencie s najviac 10 číslicami (v UBL sa akceptuje predpona `/VS`). IBAN dodávateľa sa vyplní len vtedy, keď doklad nie je dobropis, úhrada je jediný bankový prevod, nie je zaplatená žiadna záloha a súbor neuvádza samostatného príjemcu platby. Názov účtu uvedený v súbore sa s dodávateľom neporovnáva, preto príjemcu potvrďte pri kontrole úhrady. V UBL je dodávateľom obchodné meno podľa registra, inak obchodný názov, a dátum dodania je dátum daňovej povinnosti, inak dátum dodania, inak koniec fakturovaného obdobia, inak dátum vystavenia. Dobropis UBL je záporný, pretože znamienko jeho sumy sa obráti. Dobropis, ktorý už uvádza zápornú sumu, preto vyjde kladný; skontrolujte znamienko vyťaženej sumy. Platobné údaje zo súboru vždy vyžadujú kontrolu úhrady a samy nikdy neoznačia náklad ako uhradený ani nesprístupnia Platobné QR. Vyťaženie sa ponúkne len vtedy, keď súbor uvádza číslo faktúry, dátum vystavenia, názov dodávateľa, menu a sumu a ide o faktúru alebo dobropis; položky a ďalšie údaje sa nekontrolujú. Súbor XML bez týchto polí, alebo taký, ktorý nie je touto e-faktúrou ani ISDOC, vyťaženie neponúkne; môžete ho ponechať ako prílohu a polia zadať ručne.

Textové PDF vytvorí čiastočne predvyplnený návrh podľa rozpoznaných slovenských, českých, anglických, nemeckých, poľských alebo španielskych označení polí. Názov dodávateľa sa preberá z označenia, napríklad **Dodávateľ** alebo **Predávajúci**. Ak doklad také označenie nemá, aplikácia môže dodávateľa odhadnúť: je ním jediná firma, ktorá uvádza vlastné daňové alebo registračné číslo pred označeným odberateľom s iným názvom. Odhad je vo formulári aj v náhľade označený a nikdy so sebou neprináša bankový účet. Odhad, ktorý sa zhoduje s právnym alebo obchodným názvom uloženým pre vašu firmu, sa zahodí; inak zapísaný názov na doklade sa nemusí rozpoznať ako váš. Skontrolujte ho podľa pôvodného dokladu. Samotný znak **$** sa číta ako USD, ak doklad neuvádza niektorú z niekoľkých rozpoznávaných iných dolárových mien alebo krajín; vtedy mena zostane prázdna. Dolárová mena mimo tohto zoznamu sa preto môže vyplniť ako USD, menu si teda overte podľa pôvodnej faktúry. Textové PDF môže mať najviac **25 strán** v rámci existujúceho limitu prílohy **10 MiB**. Chýbajúce, nejednoznačné alebo nepodporované údaje zostanú nevyplnené a nevymažú uloženého dodávateľa či účet. Porovnajte údaje s pôvodným dokladom. Vo formulári vytvorenia alebo úpravy ich po kontrole uložte. V detaile nákladu sa pri textovom PDF otvorí náhľad; náklad zmení až **Uložiť vyťažené údaje**, kým **Ponechať iba prílohu** jeho polia nezmení. Existujúce vyťaženie ISDOC v detaile naďalej údaje použije po potvrdení vyťaženia. Platobné údaje z textového PDF vždy vyžadujú kontrolu úhrady a nikdy automaticky neoznačia náklad ako uhradený ani nesprístupnia Platobné QR. Ak pri vyťaženej sume chýba mena, pred uložením vyberte menu uvedenú na faktúre.

Keď textové PDF obsahuje aj **platobný QR kód vytlačený dodávateľom** - PAY by square, kód EPC (SEPA) alebo QR Platba - po potvrdení vyťaženia sa prečíta aj tento kód. Samotné PDF vrátane vytlačeného kódu už vtedy odišlo na server na dočasné spracovanie, ktoré ste povolili. Na prečítanie kódu váš prehliadač vykreslí prvé tri strany a kód hľadá v tomto vykreslení; vykreslenie ani to, čo sa z kódu prečítalo, sa pri tom nikam neodosiela a nezapočíta sa žiadne ďalšie vyťaženie. Kód dopĺňa len to, čo text nechal prázdne: IBAN dodávateľa, variabilný, konštantný a špecifický symbol a, ak text označuje doklad ako faktúru, no neuvádza sumu, sumu na úhradu s jej menou. Mena uvedená v texte sa nikdy nenahrádza; ak je kód v inej mene, jeho suma sa nepreberie. Ak text uvádza sumu bez meny a kód uvádza rovnakú sumu, doplní sa mena z kódu. Kód QR Platba bez uvedenej meny je podľa svojho štandardu v CZK. Ak text obsahuje menu, ktorú sa nepodarilo jednoznačne rozpoznať, kód neprinesie sumu ani menu. Ak text uvádza sumu, ktorú sa nepodarilo určiť, napríklad dve sumy, ktoré si odporujú, kód sumu tiež nedoplní. Dátum z kódu sa ako splatnosť nepoužíva, lebo v ňom často býva dátum vystavenia. Ak text a kód uvádzajú rozdielny účet alebo variabilný symbol, nevyplní sa ani jedna hodnota a formulár na to upozorní. Hodnota, ktorá bola vo formulári už predtým, napríklad účet vybraného kontaktu alebo ručne zadaná hodnota, ostáva a upozornenie to uvedie; účet doplnený skorším vyťažením a variabilný symbol, ktorý bol len odvodený z čísla dokladu, sa vymažú. Vytlačený účet, ktorý sa líši od účtu v kóde, môže znamenať, že s faktúrou niekto manipuloval, preto ho overte u dodávateľa. Kód, ktorý ponúka viac účtov, neprináša žiadny účet. Trvalé príkazy, inkasá a viac platieb v jednom kóde sa nečítajú. Ak prvé tri strany obsahujú viac platobných kódov, ktoré aplikácia číta, musia sa zhodovať: účet musí byť rovnaký a suma, jej mena ani symboly sa nesmú líšiť. Suma alebo symbol, ktoré niektorý kód neuvádza, nie sú rozpor, účet však áno: kód bez jediného účtu, napríklad taký, ktorý ponúka viac účtov, sa nezhoduje s kódom, ktorý účet uvádza. Inak sa neprečíta žiadny. Hodnoty sa preberajú len z najpodrobnejšieho kódu a medzi kódmi sa nespájajú. Kódy, ktoré aplikácia nečíta - trvalý príkaz, kód EPC v inej mene alebo poškodený kód - sa do tohto porovnania nezapájajú. Ďalšie strany sa neprehľadávajú. Doklad, ktorý text označuje ako dobropis, alebo ktorého suma je záporná, z kódu nepreberá nič. Ak text neumožňuje rozlíšiť faktúru od dobropisu, účet a symboly sa doplniť môžu, suma nie. Názov účtu v kóde sa s dodávateľom neporovnáva. Hodnoty z kódu vyžadujú kontrolu úhrady rovnako ako zvyšok návrhu z textového PDF a na detaile nákladu sa zachováva uložený dodávateľ aj účet, rovnako ako uložený variabilný symbol, pri ktorom sa text a kód líšia; náhľad na to upozorní. Kód sa nemusí podariť nájsť, napríklad keď je veľmi malý alebo poškodený; skeny bez textu sa neprehľadávajú.

Pre **Platobné QR** po vyťažení textu skontrolujte platobné údaje vo formulári vytvorenia alebo úpravy; z detailu nákladu otvorte **Upraviť**. Porovnajte pôvodný doklad a históriu úhrad, overte presného príjemcu, IBAN dodávateľa, sumu, menu a variabilný symbol a potvrďte, že celá suma zostáva neuhradená. Zvoľte **Uložiť**. **Platobné QR** bude dostupné v zozname nákladov iba pri splnení podmienok v časti **Platobné QR kódy** nižšie. Výber kontaktu ani vyťaženie polí túto kontrolu nenahrádza. Evidované dôkazy o úhrade alebo bankové prepojenie potvrdenie neumožnia; vyťaženie neoznačí náklad ako uhradený ani automaticky nesprístupní QR.

Ak sa ukladanie väčšej prílohy preruší, zopakujte ho, kým je súbor stále vybraný. Po obnovení stránky odstráňte neúplnú prílohu a znova vyberte pôvodný súbor. Pred vytvorením úplnej zálohy dokončite nahrávanie alebo neúplnú prílohu odstráňte.

## Kontakt dodávateľa a IBAN

Pri novom náklade voliteľne vyberte **Kontakt dodávateľa**. Jeho IBAN sa vloží do poľa **IBAN dodávateľa**. Ak kontakt IBAN nemá, použije sa účet bezpečne vyťažený z PDF/XML rovnakého dodávateľa; inak pole zostane prázdne. Názov a IBAN dodávateľa môžete zadať aj ručne. Pri odlišnom dodávateľovi sa vyťažený účet iného dodávateľa neprevezme.

Uložený náklad si ponechá názov a účet aj po neskoršej zmene kontaktu. Ručné úpravy a vymazaný účet zostanú zachované pri ďalšom vyťažení; vedomú zmenu vykonajte v úprave nákladu. Interná poznámka slúži na poznámky a neurčuje príjemcu QR platby.

## Platobné QR kódy

Pri neuhradenom náklade v EUR s kladnou sumou, názvom dodávateľa do 70 znakov, platným IBAN-om a variabilným symbolom do 10 číslic kliknite v riadku na **Platobné QR**. Vyberte **PAY by square** alebo **PayMe**. V bankovej aplikácii skontrolujte príjemcu, presnú sumu a variabilný symbol. Vytvorenie ani naskenovanie QR neoznačí náklad ako uhradený. Pri väčšej presnej sume, ktorú PayMe nepodporuje, použite PAY by square.

Bez IBAN-u sa QR nezobrazí. Uhradené a zrušené náklady, sporné bankové párovania, záporné dobropisy a importy vyžadujúce kontrolu úhrady nemajú platobné QR. Výber kontaktu kontrolu úhrady nenahrádza. Pri staršom neuhradenom náklade ISDOC/Peppol otvorte **Upraviť**, skontrolujte pôvodný doklad a históriu platieb a potvrďte presného príjemcu, IBAN, sumu, menu, variabilný symbol a to, že celá suma zostáva neuhradená. Po uložení bude **Platobné QR** dostupné v zozname nákladov. Ak platobné údaje zmeníte pred uložením, potvrďte ich znova. Evidovaný dátum platby, nenulová alebo nejasná uhradená suma a bankové prepojenie toto potvrdenie neumožňujú. Staré riadky dodávateľa v poznámke sa do platobných polí nepreberajú.

## Ručné pridanie prijatého dobropisu

V **Nákladoch** vyberte **Nový prijatý dobropis**, prípadne v novom náklade nastavte typ dokladu **Prijatý dobropis**. Zadajte jeho vlastné číslo dokladu a variabilný symbol, údaje dodávateľa a **zápornú celkovú sumu** a uložte ho. Prijaté dobropisy zostávajú v Nákladoch, majú vlastné označenie a znižujú súčty nákladov. Nevytvárajú QR na odchádzajúcu platbu ani sa nepárujú s debetnou úhradou nákladu.

V detaile nákladu je aj **Pridať prijatý dobropis**. Otvorí nový formulár s údajmi dodávateľa a zápornou sumou; nové číslo dokladu a variabilný symbol ostanú prázdne. Nevytvára sa tým trvalé prepojenie na pôvodný náklad. Vystavené dobropisy pre zákazníkov zostávajú v Doklady > Dobropisy.
