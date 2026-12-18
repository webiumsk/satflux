---
title: Slovenská e-fakturace - propojení ePostman
category: invoicing
order: 6
meta_description: Propojte firemní účet ePostman, přijímejte e-faktury a importujte jejich originály do nákladů v Satfluxu.
updated: 2026-12-14
---

# Slovenská e-fakturace - propojení ePostman

Propojení podporuje **příjem a ruční odesílání**. Příjem a import faktury i dobropisu byly ověřeny v testovací síti Peppol. Ruční odeslání obou typů přes ePostman do Recommandu bylo také potvrzeno v této testovací síti. Produkční aktivaci, zákonné hlášení a podmínky archivu poskytovatele je třeba potvrdit samostatně. Satflux neprezentujeme jako kompletní řešení povinné slovenské e-fakturace.

V profilu firmy se průvodci nastavením zobrazují jako kompaktní karty. Otevřete kartu a zobrazí se kontrolní seznam i možnost skrytí nebo připomenutí později. Stav neověřeného napojení eFaktury zůstává viditelný i při zavřené kartě.

## Propojení firmy

Každou firmu připojte samostatně. Zapnutí příjmu slovenské firmy ho nezapne pro zahraniční LLC.

1. Otevřete nastavení **e-fakturace** správné firmy a zapněte e-fakturaci. Vyberte **ePostman** a příslušné prostředí. Produkční a testovací účty mají oddělené přístupové údaje; při změně prostředí potřebujete údaje daného prostředí. Adresu serveru ePostman vyplní Satflux.
2. Dokončete aktivaci firmy v ePostman. Pro produkci postupujte podle [návodu poskytovatele k aktivaci](https://postman.slovakodata.com/help/zaciname/onboarding/) a potvrďte registraci pro příjem. Výběr poskytovatele v Satfluxu nezaregistruje firmu u poskytovatele ani na slovenské Finanční správě. Při testování používejte výhradně testovací portál a testovací údaje.
3. V portálu ePostman otevřete **Nastavenia > SAPI klienti** a vytvořte samostatného klienta pro Satflux. Jeho **Client ID** a **Client Secret** zkopírujte do Satfluxu. Jde o údaje SAPI klienta, nikoli REST API klíč. Poskytovatel zobrazí secret jen při vytvoření; uchovávejte ho v soukromí. Viz [návod k nastavení poskytovatele](https://postman.slovakodata.com/help/portal/nastavenia/).
4. Zkontrolujte identitu firmy zobrazenou v Satfluxu. Identifikátor pro příjem se odvozuje z firemních údajů. Pokud průvodce hlásí chybějící DIČ, nejprve doplňte správné slovenské DIČ v údajích firmy. Použijte přístupové údaje patřící této firmě.
5. Vyberte **Otestovat připojení**. Test ověřuje pouze přístupové údaje. Nepotvrzuje registraci pro příjem, doručení dokladu ani splnění zákonných povinností. Před pokračováním opravte případnou chybu.
6. Nechte příjem zapnutý a nastavení **uložte**. Samotný úspěšný test neuloží celé nastavení příjmu. Vyřešte případnou chybu uložení nebo synchronizace. Po úspěšném uložení může Satflux stahovat příchozí doklady na pozadí i při zavřeném prohlížeči. Pokud formulář po uložení změněného připojení žádá nový test, zopakujte ho pro ověření uložených přístupových údajů.

Pokud je secret již uložený pro stejné připojení, jeho pole nechte prázdné. Při změně poskytovatele nebo prostředí zadejte údaje nového připojení a test zopakujte.

## Samostatné připojení pro příjem a odesílání

Firma pouze pro příjem vidí jedno nastavení **Pošťák pro příjem** se svým stávajícím připojením. Vyberte poskytovatele, zadejte nebo ponechte jeho přístupové údaje, připojení otestujte a uložte. V tomto režimu se nezobrazuje volba odesílacího připojení. Otevření nastavení nepřesouvá údaje ani nemění poskytovatele.

Firmy s příjmem i odesíláním mají samostatné části **Pošťák pro odesílání** a **Pošťák pro příjem**. Ve výchozím nastavení je zapnutá volba **Pro příjem použít připojení pro odesílání**: příjem používá poskytovatele a údaje zadané v části odesílání. Po jejím vypnutí nastavte podporovaného přijímacího poskytovatele s vlastními údaji. Obě sady údajů zůstanou při přepnutí zachované; změnu použijte uložením. Neúplný samostatný příjem se nenahradí odesílacím připojením.

Pokud má firma pouze pro příjem prázdné samostatné nastavení a dostupné předchozí uložené připojení, tlačítko **Použít předchozí připojení** je vybere ve formuláři. Výběr použijte uložením. Stávající samostatné údaje ani rozpracované změny se automaticky nepřepisují.

Kontrola schránky používá přijímací připojení; ruční odesílání a Enterprise API klíč používají odesílací připojení. Změna přijímacích údajů nepřepisuje pokus o odeslání ani jeho historii. Nejisté odeslání ověřte u původního poskytovatele; Satflux je automaticky neodešle přes jiného.

Výběr poskytovatele zde nezaregistruje ani nepřesune přijímací službu. Firma může mít jednoho přijímacího poskytovatele na DIČ; případný přesun si dohodněte samostatně. Předvolba nepotvrzuje otestovanou kompatibilitu s každým poskytovatelem. Samostatná připojení vyžadují kompatibilní server Satfluxu.

## Kde najít a importovat doklady

Ve stejné firmě otevřete **Náklady > Přijaté e-faktury**. Doklad zkontrolujte nebo stáhněte původní XML a poté ho importujte do nákladů. Dobropisy se importují jako opravy s odpovídajícím znaménkem částky. Úspěšné prázdné stažení znamená, že se nestáhly nové doklady; nepotvrzuje doručení testovací faktury.

Přes **Zkontrolovat schránku** přímo v **Náklady > Přijaté e-faktury** načteš příchozí doklady od poskytovatele a následně obnovíš schránku i stav příjmu. **Obnovit** pouze načte doklady a stav již uložené v Satfluxu. V nastavení e-fakturace firmy zůstává dostupné také **Stáhnout příchozí nyní**. Již importované doklady zůstávají v Nákladech; schránka zobrazuje pouze doklady čekající na lokální import. Prázdná schránka je po importu běžný stav.

Po úspěšném lokálním testu připojení formulář upozorní, že ověření ještě potřebuje uložit. Zachováš ho přes **Uložit mé údaje**. Uložení stejného připojení a přístupových údajů zachová poslední kontrolu schránky; změna nebo odstranění přístupových údajů toto ověření zneplatní. Pokud záznam kontroly chybí nebo je stav starý, použij **Zkontrolovat schránku**. Úspěšná prázdná kontrola nepotvrzuje doručení ani produkční připravenost.

Podporované původní XML do 10 MiB lze importovat do tvých lokálních dat Evolu. Synchronizace používá koncové šifrování. Před potvrzením lokálního převzetí se ověří celý originál. Po přerušení zopakuj import pro opravu stejného nákladu a přílohy bez vytvoření duplicity. Samotná existence nákladu import nedokončí. Vyšší limit platí pro import přijatých e-faktur; ručně přidávané lokální přílohy si zachovávají limit 384 KiB.

Na každém zařízení, kde chceš velké originály otevírat nebo zálohovat, používej aktualizovanou aplikaci. Také obnovení jejich nového formátu zálohy vyžaduje aktualizovanou aplikaci. Starší klienti nezaručují přístup ani úplné zálohy těchto originálů.

Export pro účetní si zachovává samostatný limit přílohy 512 KiB. Větší originály se při zvoleném exportu příloh označí jako vynechané; potřebné soubory XML stáhni samostatně.

Pokud původní UBL obsahuje vložené PDF přílohy, detail dokladu nabídne u každého PDF **Zobrazit** a **Stáhnout**. Stejné možnosti jsou dostupné po výběru původní XML přílohy v již importovaném nákladu. Zobrazení otevře náhled stran; stažení zachová původní bajty vloženého PDF. Původní XML se nemění. Satflux nenačítá externí odkazy na přílohy. Podporuje nejvýše deset PDF, každé do 1 MiB, v XML dokladu do 2 MiB. I při překročení tohoto limitu náhledu můžeš větší původní XML uložit a stáhnout. Nepodporovaná, poškozená nebo příliš velká PDF zobrazí upozornění. Pokud náhled selže, úspěšně extrahované PDF si můžeš nadále stáhnout.

## Uchování originálů a náklady poskytovatele

Dokud se lokální import ověřeně nedokončí, originál je na serveru šifrován klíči serveru. Zpracovávají se tam také přístupové údaje poskytovatele a rozparsovaný souhrn dokladu. Čekající originály se automaticky nemažou podle stáří. Po ověřeném lokálním převzetí se dočasný obsah serveru odstraní. Nejde o dlouhodobý serverový archiv Satfluxu. Přístup do archivu, dobu uchování a export si potvrďte s poskytovatelem i pro případ zrušení účtu.

Účet poskytovatele může mít zvláštní poplatky za API nebo podmínky používání. Bezplatná webová schránka nemusí zahrnovat přístup ze Satfluxu. Před používáním produkčního propojení si v ePostman potvrďte příslušný balíček, přístup SAPI a podmínky archivu.

## Ruční odesílání a zákonné povinnosti

Při tomto tuzemském odesílání musí mít obě strany zemi Slovensko a adresu `0245:<DIČ>` s vlastním desetimístným DIČ.

Tato první verze odesílání odmítne doklady se slevou na položce nebo faktuře, cenami se ztrátou přesnosti při exportu nebo částkami odlišnými od vystaveného dokladu. Tyto doklady bude možné odeslat až po doplnění příslušného exportu. Částečná úhrada se započítá do zůstatku v XML.

U oprávněné slovenské firmy, která je plným plátcem DPH, otevřete vystavenou tuzemskou B2B fakturu nebo dobropis a zvolte **Odeslat e-fakturu**. Nejprve uložte správné firemní propojení. Vystavitel i přístupové údaje musí patřit stejné firmě. Automatické odesílání přes ePostman zůstává vypnuté.

Doklady z Bitcoin číselné řady se k odeslání nenabízejí - dokud je doklad ve stavu **Vystavená**, je na jeho detailu místo **Odeslat e-fakturu** informace. Po úhradě se panel e-faktury nezobrazuje, stejně jako u jiných dokladů. Viz [Bitcoin faktury](/documentation/bitcoin-invoices).

Úspěšné podání znamená **přijetí ke zpracování**. Doručení a daňové hlášení se zobrazují odděleně, pokud je nastaven Enterprise API klíč. Odkaz do portálu ePostman zůstává dostupný pro stejné produkční nebo testovací prostředí.

Při nejistém výsledku opakujte pokus pouze tehdy, když jej Satflux nabídne. Opakování používá původní požadavek a identifikátor v časovém limitu poskytovatele. Po jeho uplynutí nebo změně dokladu či propojení nejprve ověřte výsledek u poskytovatele. Nevytvářejte novou fakturu pouze pro zopakování nejistého podání.

## Automatické stavy doručení

V nastavení e-fakturace stejné firmy zadejte **ePostman API klíč** z **Nastavení > API Klíče** příslušného produkčního nebo testovacího portálu a nastavení uložte. Je oddělený od SAPI Client ID a Client Secret. Satflux ho uchovává šifrovaně na serveru a nezahrnuje ho do sdílených firemních dat. Uchovávejte ho v soukromí. Odstranění API klíče vypne automatické kontroly stavů; příjem a odesílání přes SAPI používají původní přístupové údaje.

Satflux pravidelně kontroluje odeslané doklady i při zavřeném prohlížeči. Panel dokladu zobrazuje doručení, potvrzení **C3 MLS** od příjemce a technický stav **C5** podle údajů poskytovatele odděleně. U podporovaného dokladu můžete použít **Obnovit stav**, s krátkým odstupem mezi kontrolami. Otevřený viditelný panel průběžně načítá také uložené výsledky.

**UNCONFIRMED / TIMEOUT** znamená, že přístupový bod příjemce zprávu převzal, ale konečné MLS potvrzení nepřišlo včas. Samotný tento stav neznamená neúspěšné odeslání. Kladné C5 je technický stav uvedený poskytovatelem. Nepotvrzuje daňové schválení ani obchodní schválení příjemcem. Při chybě kontroly zůstane viditelný poslední platný výsledek spolu s chybou kontroly. Expirovaný nebo odvolaný API klíč nahraďte v nastavení firmy.

U starších podání nemusí být automatická kontrola dostupná. Takové doklady zkontrolujte v portálu poskytovatele. Existující fakturu neposílejte znovu pouze kvůli získání stavu.

Konkrétní povinnosti a termíny firmy si potvrďte u slovenské finanční správy nebo účetního. Samotné funkční propojení nepotvrzuje splnění všech povinností odesílání a hlášení.
