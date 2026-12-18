---
title: Slovenská e-fakturácia - prepojenie ePostman
category: invoicing
order: 6
meta_description: Prepojte firemný účet ePostman, prijímajte e-faktúry a importujte ich originály do nákladov v Satfluxe.
updated: 2026-12-14
---

# Slovenská e-fakturácia - prepojenie ePostman

Prepojenie podporuje **prijímanie a manuálne odosielanie**. Príjem a import faktúry aj dobropisu boli overené v testovacej sieti Peppol. Manuálne odoslanie oboch typov cez ePostman do Recommandu bolo tiež potvrdené v tejto testovacej sieti. Produkčnú aktiváciu, zákonné hlásenie a podmienky archívu poštára treba potvrdiť samostatne. Satflux neprezentujeme ako kompletné riešenie povinnej slovenskej e-fakturácie.

V profile firmy sú sprievodcovia nastavením zobrazení ako kompaktné karty. Otvor kartu a zobrazí sa kontrolný zoznam aj možnosť skrytia alebo pripomenutia neskôr. Stav neovereného napojenia eFaktúry zostáva viditeľný aj pri zatvorenej karte.

## Prepojenie firmy

Každú firmu pripojte samostatne. Zapnutie prijímania slovenskej firmy ho nezapne pre zahraničnú LLC.

1. Otvorte nastavenia **e-fakturácie** správnej firmy a zapnite e-fakturáciu. Vyberte **ePostman** a príslušné prostredie. Produkčné a testovacie účty majú oddelené prístupové údaje; pri zmene prostredia potrebujete údaje daného prostredia. Adresu servera ePostman vyplní Satflux.
2. Dokončite aktiváciu firmy v ePostman. Pre produkciu postupujte podľa [návodu poštára na aktiváciu](https://postman.slovakodata.com/help/zaciname/onboarding/) a potvrďte registráciu na prijímanie. Výber poštára v Satfluxe nezaregistruje firmu u poštára ani na Finančnej správe. Pri testovaní používajte výhradne testovací portál a testovacie údaje.
3. V portáli ePostman otvorte **Nastavenia > SAPI klienti** a vytvorte samostatného klienta pre Satflux. Jeho **Client ID** a **Client Secret** skopírujte do Satfluxu. Ide o údaje SAPI klienta, nie o REST API kľúč. Poštár zobrazí secret iba pri vytvorení; uchovávajte ho v súkromí. Pozrite si [návod na nastavenia poštára](https://postman.slovakodata.com/help/portal/nastavenia/).
4. Skontrolujte identitu firmy zobrazenú v Satfluxe. Identifikátor na prijímanie sa odvodzuje z firemných údajov. Ak sprievodca hlási chýbajúce DIČ, najskôr doplňte správne slovenské DIČ v údajoch firmy. Použite prístupové údaje patriace tejto firme.
5. Vyberte **Otestovať pripojenie**. Test overuje iba prístupové údaje. Nepotvrdzuje registráciu na prijímanie, doručenie dokladu ani splnenie zákonných povinností. Pred pokračovaním opravte prípadnú chybu.
6. Nechajte prijímanie zapnuté a nastavenia **uložte**. Samotný úspešný test neuloží celé nastavenie prijímania. Vyriešte prípadnú chybu uloženia alebo synchronizácie. Po úspešnom uložení môže Satflux sťahovať prichádzajúce doklady na pozadí aj pri zatvorenom prehliadači. Ak formulár po uložení zmeneného pripojenia žiada nový test, zopakujte ho na overenie uložených prístupových údajov.

Ak je secret už uložený pre rovnaké pripojenie, jeho pole nechajte prázdne. Pri zmene poštára alebo prostredia zadajte údaje nového pripojenia a test zopakujte.

## Samostatné pripojenie pre príjem a odosielanie

Firma iba na príjem vidí jedno nastavenie **Poštár na prijímanie** so svojím existujúcim pripojením. Vyberte poštára, zadajte alebo ponechajte jeho prístupové údaje, pripojenie otestujte a uložte. V tomto režime sa nezobrazuje voľba odosielacieho pripojenia. Otvorenie nastavení nepresúva údaje ani nemení poštára.

Firmy s príjmom aj odosielaním majú samostatné časti **Poštár na odosielanie** a **Poštár na prijímanie**. Predvolene je zapnutá voľba **Na prijímanie použiť pripojenie na odosielanie**: príjem používa poštára a údaje zadané v časti odosielania. Po jej vypnutí nastavte podporovaného prijímacieho poštára s vlastnými údajmi. Obe sady údajov zostanú pri prepnutí zachované; zmenu použite uložením. Neúplné samostatné prijímanie sa nenahradí odosielacím pripojením.

Ak má firma iba na príjem prázdne samostatné nastavenie a dostupné predchádzajúce uložené pripojenie, tlačidlo **Použiť predchádzajúce pripojenie** ho vyberie vo formulári. Výber použite uložením. Existujúce samostatné údaje ani rozpracované zmeny sa automaticky neprepisujú.

Kontrola schránky používa prijímacie pripojenie; manuálne odosielanie a Enterprise API kľúč používajú odosielacie pripojenie. Zmena prijímacích údajov neprepisuje pokus o odoslanie ani jeho históriu. Neisté odoslanie overte u pôvodného poštára; Satflux ho automaticky neodošle cez iného.

Výber poštára tu nezaregistruje ani nepresunie prijímaciu službu. Firma môže mať jedného prijímacieho poštára na DIČ; prípadný presun si dohodnite samostatne. Preset nepotvrdzuje otestovanú kompatibilitu s každým poštárom. Samostatné pripojenia vyžadujú kompatibilný server Satfluxu.

## Kde nájsť a importovať doklady

V rovnakej firme otvorte **Náklady > Prijaté e-faktúry**. Doklad skontrolujte alebo stiahnite pôvodné XML a potom ho importujte do nákladov. Dobropisy sa importujú ako opravy so zodpovedajúcim znamienkom sumy. Úspešné prázdne stiahnutie znamená, že sa nestiahli nové doklady; nepotvrdzuje doručenie testovacej faktúry.

Cez **Skontrolovať schránku** priamo v **Náklady > Prijaté e-faktúry** načítaš prichádzajúce doklady od poštára a následne obnovíš schránku aj stav prijímania. **Obnoviť** iba načíta doklady a stav už uložené v Satfluxe. V nastaveniach e-fakturácie firmy zostáva dostupné aj **Stiahnuť prichádzajúce teraz**. Už importované doklady zostávajú v Nákladoch; schránka zobrazuje iba doklady čakajúce na lokálny import. Prázdna schránka je po importe bežný stav.

Po úspešnom lokálnom teste pripojenia formulár upozorní, že overenie ešte treba uložiť. Zachováš ho cez **Uložiť moje údaje**. Uloženie rovnakého pripojenia a prístupových údajov zachová poslednú kontrolu schránky; zmena alebo odstránenie prístupových údajov toto overenie zneplatní. Ak záznam kontroly chýba alebo je stav starý, použi **Skontrolovať schránku**. Úspešná prázdna kontrola nepotvrdzuje doručenie ani produkčnú pripravenosť.

Podporované originálne XML do 10 MiB sa dá importovať do tvojich lokálnych dát Evolu. Synchronizácia používa koncové šifrovanie. Pred potvrdením lokálneho prevzatia sa overí celý originál. Po prerušení zopakuj import na opravu rovnakého nákladu a prílohy bez vytvorenia duplicity. Samotná existencia nákladu import nedokončí. Vyšší limit platí pre import prijatých e-faktúr; ručne pridávané lokálne prílohy si zachovávajú limit 384 KiB.

Na každom zariadení, kde chceš veľké originály otvárať alebo zálohovať, používaj aktualizovanú aplikáciu. Aj obnovenie ich nového formátu zálohy vyžaduje aktualizovanú aplikáciu. Starší klienti nezaručujú prístup ani úplné zálohy týchto originálov.

Export pre účtovníka si zachováva samostatný limit prílohy 512 KiB. Väčšie originály sa pri zvolenom exporte príloh označia ako vynechané; potrebné XML súbory stiahni samostatne.

Ak pôvodné UBL obsahuje vložené PDF prílohy, detail dokladu ponúkne pri každom PDF **Zobraziť** a **Stiahnuť**. Rovnaké možnosti sú dostupné po výbere pôvodnej XML prílohy v už importovanom náklade. Zobrazenie otvorí náhľad strán; stiahnutie zachová pôvodné bajty vloženého PDF. Pôvodné XML sa nemení. Satflux nenačítava externé odkazy na prílohy. Podporuje najviac desať PDF, každé do 1 MiB, v XML doklade do 2 MiB. Aj pri prekročení tohto limitu náhľadu môžeš väčšie originálne XML uložiť a stiahnuť. Nepodporované, poškodené alebo príliš veľké PDF zobrazia upozornenie. Ak náhľad zlyhá, úspešne extrahované PDF si môžeš naďalej stiahnuť.

## Uchovanie originálov a náklady poštára

Kým sa lokálny import overene nedokončí, originál je na serveri šifrovaný kľúčmi servera. Spracúvajú sa tam aj prístupové údaje poštára a rozparsovaný súhrn dokladu. Čakajúce originály sa automaticky nemažú podľa veku. Po overenom lokálnom prevzatí sa dočasný obsah servera odstráni. Nejde o dlhodobý serverový archív Satfluxu. Prístup do archívu, dobu uchovania a export si potvrďte s poštárom aj pre prípad zrušenia účtu.

Účet poštára môže mať osobitné poplatky za API alebo podmienky používania. Bezplatná webová schránka nemusí zahŕňať prístup zo Satfluxu. Pred používaním produkčného prepojenia si v ePostman potvrďte príslušný balík, SAPI prístup a podmienky archívu.

## Manuálne odosielanie a zákonné povinnosti

Pri tomto tuzemskom odosielaní musia mať obe strany krajinu Slovensko a adresu `0245:<DIČ>` s vlastným desaťmiestnym DIČ.

Táto prvá verzia odosielania odmietne doklady so zľavou na položke alebo faktúre, cenami so stratou presnosti pri exporte alebo sumami odlišnými od vystaveného dokladu. Tieto doklady bude možné odoslať až po doplnení príslušného exportu. Čiastočná úhrada sa započíta do zostatku v XML.

Pri oprávnenej slovenskej firme, ktorá je plným platiteľom DPH, otvorte vystavenú tuzemskú B2B faktúru alebo dobropis a vyberte **Odoslať e-faktúru**. Najskôr uložte správne firemné pripojenie. Vystaviteľ aj prístupové údaje musia patriť rovnakej firme. Automatické odosielanie cez ePostman zostáva vypnuté.

Doklady z Bitcoin číselného radu sa na odoslanie neponúkajú - kým je doklad v stave **Vystavená**, na jeho detaile je namiesto **Odoslať e-faktúru** informácia. Po úhrade sa panel e-faktúry nezobrazuje, rovnako ako pri iných dokladoch. Pozrite [Bitcoin faktúry](/documentation/bitcoin-invoices).

Úspešné podanie znamená **prijatie na spracovanie**. Doručenie a daňové hlásenie sa zobrazujú oddelene, ak je nastavený Enterprise API kľúč. Odkaz do portálu ePostman zostáva dostupný pre rovnaké produkčné alebo testovacie prostredie.

Ak je výsledok neistý, zopakujte pokus iba vtedy, keď to Satflux ponúkne. Opakovaný pokus používa pôvodnú požiadavku a identifikátor v časovom limite poštára. Po uplynutí limitu alebo zmene dokladu či pripojenia najskôr overte výsledok u poštára. Nevytvárajte novú faktúru iba na zopakovanie neistého podania.

## Automatické stavy doručenia

V nastaveniach e-fakturácie rovnakej firmy zadajte **ePostman API kľúč** z **Nastavenia > API Kľúče** v príslušnom produkčnom alebo testovacom portáli a nastavenia uložte. Je oddelený od SAPI Client ID a Client Secret. Satflux ho uchováva šifrovane na serveri a nezahŕňa ho do zdieľaných firemných dát. Uchovávajte ho v súkromí. Odstránenie API kľúča vypne automatické kontroly stavov; príjem a odosielanie cez SAPI používajú pôvodné prístupové údaje.

Satflux pravidelne kontroluje odoslané doklady aj pri zatvorenom prehliadači. Panel dokladu zobrazuje doručenie, potvrdenie **C3 MLS** od príjemcu a technický stav **C5** podľa údajov poštára oddelene. Pri podporovanom doklade môžete použiť **Obnoviť stav**, s krátkym odstupom medzi kontrolami. Otvorený viditeľný panel priebežne načítava aj uložené výsledky.

**UNCONFIRMED / TIMEOUT** znamená, že prístupový bod príjemcu správu prevzal, ale finálne MLS potvrdenie neprišlo včas. Samotný tento stav neznamená neúspešné odoslanie. Kladné C5 je technický stav uvedený poštárom. Nepotvrdzuje daňové schválenie ani obchodné schválenie príjemcom. Pri chybe kontroly zostane viditeľný posledný platný výsledok spolu s chybou kontroly. Expirovaný alebo odvolaný API kľúč nahraďte v nastaveniach firmy.

Pri starších podaniach nemusí byť automatická kontrola dostupná. Také doklady skontrolujte v portáli poštára. Existujúcu faktúru neposielajte znova iba kvôli získaniu stavu.

Konkrétne povinnosti a termíny firmy si potvrďte u Finančnej správy alebo účtovníka. Samotné funkčné pripojenie nepotvrdzuje splnenie všetkých povinností odosielania a hlásenia.
