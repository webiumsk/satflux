---
title: Import nákladů ze SuperFaktury
category: invoicing
order: 12
updated: 2026-12-10
---

# Import nákladů ze SuperFaktury

Ve firmě otevřete **Nástroje > Import**, vyberte **Náklady** a zvolte **Import nákladů**. Import je dostupný také přes **Náklady > Import**.

1. Vyberte export XLSX ze SuperFaktury nebo soubor XLS/CSV.
2. Zkontrolujte mapování sloupců. Datum vystavení a částka jsou povinné.
3. Spusťte import a zkontrolujte počty importovaných a přeskočených řádků i důvody přeskočení.
4. Přes **Zobrazit náklady** otevřete záznamy ze všech let.

Aktuální export s 33 sloupci se rozpozná automaticky. Zachovají se původní interní čísla, čísla dokladů, data, částky a symboly. Údaje dodavatele, kategorií, úhrad a položek se uloží do interní poznámky. Nevytvářejí se kontakty dodavatelů ani samostatné položky nákladu.

Úhrada s datem a dostatečnou částkou v měně nákladu označí náklad jako uhrazený. Částečné úhrady a úhrady v jiné měně zůstanou neuhrazené ke kontrole se zachovanými údaji úhrady. Starší soubory obsahující pouze datum úhrady zachovávají původní označení jako uhrazené.

Existující interní čísla se v dané firmě přeskočí. Bez interního čísla se přidělí nové; opakovaný import takových řádků vytvoří nové náklady.

Limity: **10 MB, 2 000 řádků a 256 sloupců** na soubor. Neplatné nebo příliš dlouhé řádky se přeskočí bez zkrácení. Vzorce se zpracují jako text.

Při lokální fakturaci se soubor zpracuje v prohlížeči a uloží mezi stávající šifrované údaje. Zálohujte si obnovovací frázi. Přílohy PDF se importují samostatně.


## Vyhledávání a filtrování nákladů

Seznam zúžíte tlačítky stavu a obdobím podle data vystavení. Na začátku se zobrazuje aktuální rok; můžete zvolit všechna data, předvolené období nebo vlastní meze. V dalších filtrech nastavíte částku, splatnost a hledaný text. Vyhledává se v interním čísle, čísle dodavatelského dokladu, názvu, variabilním symbolu a poznámkách.

Rozšířené podmínky potvrďte tlačítkem **Filtrovat**. Na mobilu použijte panel filtrů. **Vymazat filtry** (na mobilu **Vymazat vše**) odstraní vyhledávání i ostatní podmínky. Změna použitých filtrů zruší aktuální výběr. Součty i **vybrat vše** používají celý filtrovaný výsledek včetně záznamů na dalších stránkách.

## Předvyplnění nového nákladu

Variabilní symbol se průběžně nastavuje podle číslic v čísle dokladu včetně úvodních nul. Datum dodání se nastavuje podle data přijetí. Ruční úpravou předvyplněné hodnoty se její propojení vypne. Výslovné hodnoty vytěžené z přílohy se zachovají; existující náklady si ponechají uložené hodnoty. Ručně vymazané datum dodání zůstane prázdné i po uložení a opětovném otevření.

Pokud číslo dokladu obsahuje více než 32 číslic, automatický variabilní symbol zůstane prázdný a číslo dokladu se zachová. Po zkrácení čísla se předvyplnění obnoví, dokud symbol neupravíte ručně.

Lokální změny nákladů před uložením počkají na probíhající párování plateb. Pokud prohlížeč nedokáže koordinovat změny, znovu načtěte kartu nebo použijte aktuální prohlížeč. Pokud výsledek nelze potvrdit, před dalším pokusem kartu znovu načtěte a zkontrolujte uložený záznam. Pozdější vědomá úprava uhrazeného nákladu zachová jeho existující stav úhrady.

Před změnou částky nebo měny propojeného nákladu odpojte bankovní platbu. Offline párování se po synchronizaci znovu ověří. Pokud je třeba propojení zkontrolovat, v Platbách i u nákladu se zobrazí upozornění; před opětovným párováním nevyřešené bankovní propojení odpojte. Ostatní párování a samostatně zaznamenané úhrady se zachovají. Na všech zařízeních používejte aktuální verzi aplikace.

## Souhrn nákladů

Souhrn pod seznamem **Nákladů** zahrnuje všechny doklady odpovídající aktuálním filtrům na všech stránkách. Zobrazuje počet, celkovou částku a součet neuhrazených nákladů. Výběr položek součet nemění. Každá měna má vlastní součty.

Součet neuhrazených nákladů zahrnuje celé částky dokladů, které nejsou označené jako uhrazené. Částečné úhrady uložené v poznámkách z importu se automaticky neodečítají. Než součet použijete jako zbývající dluh, tyto doklady zkontrolujte.

## PDF příloha k jednotlivému nákladu

Otevřete konkrétní náklad a přidejte jeho PDF. V lokálním účetnictví se přílohy i vytěžené údaje ukládají mezi vaše šifrovaná lokální data. Jedna lokální příloha může mít nejvýše **10 MiB**. Ve formuláři vytvoření nebo úpravy zvolte **Uložit**, aby se uložily připravené přílohy. V detailu nákladu se přílohy uloží ihned po dokončení nebo přeskočení volitelného zpracování ISDOC.

Hned po výběru souboru se aplikace zeptá na povolení dočasného zpracování na serveru pro kontrolu vloženého ISDOC nebo dat Factur-X / ZUGFeRD, případně čitelného textu PDF faktury. Volbou ponechat přílohu bez zpracování kontrolu přeskočíte. U přílohy vidíte stav kontroly a můžete ji zopakovat. Pokud se najdou podporované údaje, samostatně potvrďte vytěžení. Kontrola i vytěžení proběhnou před **Uložit** ve formuláři; dokud čeká rozhodnutí, uložení není dostupné. Každé úspěšné vytěžení se jednou započítá do vašeho stávajícího limitu nebo kreditů. Nejde o OCR: obrázkové skeny můžete nadále přiložit a údaje zadat ručně. Kromě PDF můžete přiložit samostatný soubor ISDOC (`.isdoc` nebo `.xml`) nebo balíček ISDOCX (`.isdocx`). Balíček se čte z jeho položky ISDOC a ukládá se jako příloha, kterou lze pouze stáhnout.

PDF s vloženými daty faktury **Factur-X / ZUGFeRD** - XML, které do PDF vkládá mnoho německých a francouzských dodavatelů - se čte z těchto dat místo viditelného textu: dodavatel, číslo faktury, datum vystavení, dodání a splatnosti, částka a měna. Datum dodání je to, které uvádějí data, jinak konec fakturovaného období, jinak datum vystavení. Částka je částka k úhradě, nebo celková částka faktury, pokud už nic nezbývá uhradit; dobropis je záporný. IBAN dodavatele se vyplní jen při jediné platbě bankovním převodem dodavateli bez zaplacené zálohy a platební reference se stane variabilním symbolem jen tehdy, když je to číslo s nejvýše 10 číslicemi. Platební údaje z těchto dat vždy vyžadují kontrolu úhrady, stejně jako u textových PDF, a samy nikdy neoznačí náklad jako uhrazený ani nezpřístupní Platební QR. Hodnoty zkontrolujte podle vytištěné faktury. Pokud vložená data nelze přečíst, nevytěží se nic a viditelný text se místo nich nepoužije; pole zadejte ručně. PDF, které obsahuje i ISDOC, se čte z ISDOC.

Samostatný soubor **XML e-faktury** (`.xml`) v syntaxi UBL nebo Cross Industry Invoice (CII) - formát e-faktur Peppol, XRechnung a dalších podle EN 16931 - se čte podle stejných pravidel: dodavatel, číslo faktury, data, částka a měna a variabilní symbol jen z číselné reference s nejvýše 10 číslicemi (v UBL se akceptuje předpona `/VS`). IBAN dodavatele se vyplní jen tehdy, když doklad není dobropis, úhrada je jediný bankovní převod, není zaplacena žádná záloha a soubor neuvádí samostatného příjemce platby. Název účtu uvedený v souboru se s dodavatelem neporovnává, proto příjemce potvrďte při kontrole úhrady. V UBL je dodavatelem obchodní firma podle rejstříku, jinak obchodní název, a datum dodání je datum zdanitelného plnění, jinak datum dodání, jinak konec fakturovaného období, jinak datum vystavení. Dobropis UBL je záporný, protože znaménko jeho částky se obrátí. Dobropis, který už uvádí zápornou částku, proto vyjde kladný; zkontrolujte znaménko vytěžené částky. Platební údaje ze souboru vždy vyžadují kontrolu úhrady a samy nikdy neoznačí náklad jako uhrazený ani nezpřístupní Platební QR. Vytěžení se nabídne jen tehdy, když soubor uvádí číslo faktury, datum vystavení, název dodavatele, měnu a částku a jde o fakturu nebo dobropis; položky a další údaje se nekontrolují. Soubor XML bez těchto polí, nebo takový, který není touto e-fakturou ani ISDOC, vytěžení nenabídne; můžete jej ponechat jako přílohu a pole zadat ručně.

Textové PDF vytvoří částečně předvyplněný návrh podle rozpoznaných slovenských, českých, anglických, německých, polských nebo španělských označení polí. Název dodavatele se přebírá z označení, například **Dodavatel** nebo **Prodávající**. Pokud doklad takové označení nemá, aplikace může dodavatele odhadnout: je jím jediná firma, která uvádí vlastní daňové nebo registrační číslo před označeným odběratelem s jiným názvem. Odhad je ve formuláři i v náhledu označen a nikdy s sebou nepřináší bankovní účet. Odhad, který se shoduje s právním nebo obchodním názvem uloženým pro vaši firmu, se zahodí; jinak zapsaný název na dokladu nemusí být rozpoznán jako váš. Zkontrolujte jej podle původního dokladu. Samotný znak **$** se čte jako USD, pokud doklad neuvádí některou z několika rozpoznávaných jiných dolarových měn nebo zemí; tehdy měna zůstane prázdná. Dolarová měna mimo tento seznam se proto může vyplnit jako USD, měnu si tedy ověřte podle původní faktury. Textové PDF může mít nejvýše **25 stran** v rámci stávajícího limitu přílohy **10 MiB**. Chybějící, nejednoznačné nebo nepodporované údaje zůstanou nevyplněné a nevymažou uloženého dodavatele ani účet. Porovnejte údaje s původním dokladem. Ve formuláři vytvoření nebo úpravy je po kontrole uložte. V detailu nákladu se u textového PDF otevře náhled a náklad změní až uložení vytěžených údajů; ponechání pouze přílohy jeho pole nezmění. Stávající vytěžení ISDOC v detailu nadále údaje použije po potvrzení vytěžení. Platební údaje z textového PDF vždy vyžadují kontrolu úhrady a nikdy automaticky neoznačí náklad jako uhrazený ani nezpřístupní Platební QR. Pokud u vytěžené částky chybí měna, před uložením vyberte měnu uvedenou na faktuře.

Když textové PDF obsahuje také **platební QR kód vytištěný dodavatelem** - PAY by square, kód EPC (SEPA) nebo QR Platba - po potvrzení vytěžení se přečte i tento kód. Samotné PDF včetně vytištěného kódu už tehdy odešlo na server k dočasnému zpracování, které jste povolili. Pro přečtení kódu váš prohlížeč vykreslí první tři strany a kód hledá v tomto vykreslení; vykreslení ani to, co se z kódu přečetlo, se při tom nikam neodesílá a nezapočítá se žádné další vytěžení. Kód doplňuje jen to, co text nechal prázdné: IBAN dodavatele, variabilní, konstantní a specifický symbol a, pokud text označuje doklad jako fakturu, ale neuvádí částku, částku k úhradě s její měnou. Měna uvedená v textu se nikdy nenahrazuje; je-li kód v jiné měně, jeho částka se nepřevezme. Pokud text uvádí částku bez měny a kód uvádí stejnou částku, doplní se měna z kódu. Kód QR Platba bez uvedené měny je podle svého standardu v CZK. Pokud text obsahuje měnu, kterou se nepodařilo jednoznačně rozpoznat, kód nepřinese částku ani měnu. Pokud text uvádí částku, kterou se nepodařilo určit, například dvě částky, které si odporují, kód částku také nedoplní. Datum z kódu se jako splatnost nepoužívá, protože v něm často bývá datum vystavení. Pokud text a kód uvádějí rozdílný účet nebo variabilní symbol, nevyplní se ani jedna hodnota a formulář na to upozorní. Hodnota, která byla ve formuláři už předtím, například účet vybraného kontaktu nebo ručně zadaná hodnota, zůstává a upozornění to uvede; účet doplněný dřívějším vytěžením a variabilní symbol, který byl jen odvozen z čísla dokladu, se vymažou. Vytištěný účet, který se liší od účtu v kódu, může znamenat, že s fakturou někdo manipuloval, proto jej ověřte u dodavatele. Kód, který nabízí více účtů, nepřináší žádný účet. Trvalé příkazy, inkasa a více plateb v jednom kódu se nečtou. Pokud první tři strany obsahují více platebních kódů, které aplikace čte, musí se shodovat: účet musí být stejný a částka, její měna ani symboly se nesmí lišit. Částka nebo symbol, které některý kód neuvádí, nejsou rozpor, účet však ano: kód bez jediného účtu, například takový, který nabízí více účtů, se neshoduje s kódem, který účet uvádí. Jinak se nepřečte žádný. Hodnoty se přebírají jen z nejpodrobnějšího kódu a mezi kódy se nespojují. Kódy, které aplikace nečte - trvalý příkaz, kód EPC v jiné měně nebo poškozený kód - se do tohoto porovnání nezapojují. Další strany se neprohledávají. Doklad, který text označuje jako dobropis, nebo jehož částka je záporná, z kódu nepřebírá nic. Pokud text neumožňuje rozlišit fakturu od dobropisu, účet a symboly se doplnit mohou, částka ne. Název účtu v kódu se s dodavatelem neporovnává. Hodnoty z kódu vyžadují kontrolu úhrady stejně jako zbytek návrhu z textového PDF a na detailu nákladu se zachovává uložený dodavatel i účet, stejně jako uložený variabilní symbol, u kterého se text a kód liší; náhled na to upozorní. Kód se nemusí podařit najít, například když je velmi malý nebo poškozený; skeny bez textu se neprohledávají.

Pro **Platební QR** po vytěžení textu zkontrolujte platební údaje ve formuláři vytvoření nebo úpravy; z detailu nákladu otevřete **Upravit**. Porovnejte původní doklad a historii úhrad, ověřte přesného příjemce, IBAN dodavatele, částku, měnu a variabilní symbol a potvrďte, že celá částka zůstává neuhrazená. Zvolte **Uložit**. **Platební QR** bude dostupné v seznamu nákladů pouze při splnění podmínek v části **Platební QR kódy** níže. Výběr kontaktu ani vytěžení polí tuto kontrolu nenahrazuje. Evidované důkazy o úhradě nebo bankovní propojení potvrzení neumožní; vytěžení neoznačí náklad jako uhrazený ani automaticky nezpřístupní QR.

Pokud se ukládání větší přílohy přeruší, opakujte ho, dokud je soubor stále vybraný. Po obnovení stránky odstraňte neúplnou přílohu a znovu vyberte původní soubor. Před vytvořením úplné zálohy dokončete nahrávání nebo neúplnou přílohu odstraňte.

## Kontakt dodavatele a IBAN

U nového nákladu volitelně vyberte **Kontakt dodavatele**. Jeho IBAN se vloží do pole **IBAN dodavatele**. Pokud kontakt IBAN nemá, použije se účet bezpečně vytěžený z PDF/XML stejného dodavatele; jinak pole zůstane prázdné. Název a IBAN můžete zadat také ručně. U jiného dodavatele se vytěžený účet původního dodavatele nepřevezme.

Uložený náklad si ponechá název a účet i po pozdější změně kontaktu. Ruční úpravy a vymazaný účet zůstanou zachovány při dalším vytěžení; vědomou změnu proveďte v úpravě nákladu. Interní poznámka neurčuje příjemce QR platby.

## Platební QR kódy

U neuhrazeného nákladu v EUR s kladnou částkou, názvem dodavatele do 70 znaků, platným IBANem a variabilním symbolem do 10 číslic klikněte na **Platební QR**. Vyberte **PAY by square** nebo **PayMe**. V bankovní aplikaci ověřte příjemce, přesnou částku a variabilní symbol. Vytvoření ani naskenování QR neoznačí náklad jako uhrazený. Pro větší přesné částky nepodporované PayMe použijte PAY by square.

Bez IBANu se QR nezobrazí. Uhrazené a zrušené náklady, sporná bankovní párování, záporné dobropisy a importy vyžadující kontrolu úhrady nemají platební QR. Výběr kontaktu kontrolu úhrady nenahrazuje. U staršího neuhrazeného nákladu ISDOC/Peppol otevřete **Upravit**, zkontrolujte původní doklad a historii plateb a potvrďte přesného příjemce, IBAN, částku, měnu, variabilní symbol a to, že celá částka zůstává neuhrazená. Po uložení bude **Platební QR** dostupné v seznamu nákladů. Pokud platební údaje změníte před uložením, potvrďte je znovu. Evidované datum platby, nenulová nebo nejasná uhrazená částka a bankovní propojení toto potvrzení neumožňují. Údaje dodavatele z poznámky se do platebních polí nepřebírají.

## Ruční přidání přijatého dobropisu

V **Nákladech** vyberte **Nový přijatý dobropis**, nebo v novém nákladu zvolte typ **Přijatý dobropis**. Zadejte vlastní číslo dokladu a variabilní symbol, dodavatele a **zápornou celkovou částku**, pak uložte. Dobropisy zůstávají v Nákladech s označením a snižují součty. Nemají QR pro odchozí platbu ani párování s debetní úhradou nákladu.

Detail nákladu nabízí také **Přidat přijatý dobropis**. Předvyplní dodavatele a zápornou částku, vlastní číslo a variabilní symbol ponechá prázdné. Nevytváří trvalé propojení s původním nákladem. Vystavené zákaznické dobropisy zůstávají v Doklady > Dobropisy.
