---
title: SEPA Instant QR (eurové bankové platby)
category: payments
order: 5
meta_description: Prijímajte eurové bankové prevody cez SEPA Instant QR kód, popri Bitcoine.
---

# SEPA Instant QR (eurové bankové platby)

**SEPA Instant QR** umožňuje prijímať **eurové bankové prevody** pri platbe: zákazník naskenuje QR kód v bankovej aplikácii a pošle SEPA Instant platbu. Sedí popri vašich Bitcoin a Lightning možnostiach.

## Nastavenie

1. Otvorte obchod a prejdite na **SEPA Instant QR**.
2. Zadajte bankové údaje (účet, ktorý má prijímať eurové prevody) a zapnite metódu.
3. Voliteľne nastavte posielanie bankových notifikácií priamo na b-mailovú adresu obchodu. Podporované správy Tatra banky môžu po overení automaticky potvrdiť prijatú platbu.

## Overovanie bankového e-mailu

Automatické potvrdenie vyžaduje overený pôvod z banky a zhodu prijímacieho účtu,
referencie platby, sumy a meny. Správy s chýbajúcimi alebo nejednoznačnými údajmi
neoznačia faktúru ako zaplatenú. Ak automatické overenie nie je dostupné,
skontrolujte prevod v bankovej aplikácii a použite ručné potvrdenie.

Operátor servera musí nastaviť dôveryhodné overovanie bankových správ. Samotné
doručenie cez poskytovateľa e-mailu neoveruje odosielajúcu banku. Nepodporované
formáty správ a staršie verzie pluginu vyžadujú ručnú kontrolu. Čas potvrdenia
závisí od doručenia bankovej notifikácie a spracovania; okamžité potvrdenie nie je
zaručené. FIO používa interval kontroly obmedzený bankou.

Podporované klasické textové správy Tatra banky môžu platbu potvrdiť automaticky po overení bankového podpisu, účtu príjemcu, referencie, sumy a meny. Iné formáty, nepodpísané správy a e-maily SLSP vyžadujú manuálne overenie. Podpora je obmedzená na zdokumentovaný klasický formát; pri zmene bankových notifikácií sa obráťte na operátora servera. Automatické potvrdenie cez Fio, Revolut Business, Wise a NOP zostáva dostupné.

## Revolut Business

Obchody s pluginom SEPA Instant QR vo verzii 0.9.0 alebo novšej môžu potvrdzovať prijaté prevody priamo cez **Revolut Business API** (vyžaduje plán Revolut Business s prístupom k API - Grow alebo vyšší). Read-only API kľúč z Revolut API Console stačí na 60-sekundový záložný polling alebo ručné nastavenie webhooku; automatická registrácia webhooku na 1 klik vyžaduje aj právo zápisu webhookov. Ak váš kľúč vyžaduje podpisovanie požiadaviek, vygenerujte v nastaveniach SEPA podpisový pár Ed25519 a jeho verejný kľúč vložte k danému API kľúču v Revolut API Console - samotné vygenerovanie páru ho v Revolute nezaregistruje. Automatické potvrdenie zaúčtuje iba dokončené kredity, ktorých živé bankové údaje v Revolute sa zhodujú s pôvodným IBANom faktúry.

## Wise

Obchody s pluginom SEPA Instant QR vo verzii 0.9.0 alebo novšej môžu potvrdzovať prijaté prevody aj priamo cez **Wise API** (osobný alebo firemný API token z Wise Nastavenia -> API tokens). Pre účty v EHP/UK vygenerujte v nastaveniach SEPA podpisový pár RSA-2048 a verejný kľúč nahrajte vo Wise -> Settings -> API tokens -> Manage public keys, aby výpisy zostatku automaticky prešli silným overením (PSD2 SCA). Voliteľne zaregistrujte okamžitý webhook `balances#credit` (overovaný oficiálnym RSA-SHA256 verejným kľúčom Wise) so 60-sekundovým záložným pollingom. Automatické potvrdenie zaúčtuje iba overené kredity, ktorých štruktúrovaná referencia (`paymentReference`) a živý Wise IBAN sa zhodujú s pôvodnou faktúrou. Dokumentácia Wise API aktuálne obmedzuje prístup k výpisom zostatku cez osobné tokeny na účty so sídlom v USA, Kanade, Austrálii, na Novom Zélande, v Singapure a Malajzii. Po nastavení spustite **Otestovať potvrdzovací backend** - test načíta výpis z vášho účtu - a na automatické potvrdenie cez Wise sa spoliehajte, len keď tento test prejde.

**Aký Wise API token použiť.** Na potvrdzovanie platieb stačí token len na čítanie: server približne raz za minútu načíta výpis zostatku vo Wise a platbu potvrdí, keď sedí referencia, suma a prijímajúci IBAN. Token s plným prístupom je potrebný iba pre okamžitý webhook - Wise vtedy oznámi serveru platbu hneď, ako príde, a server načíta výpis okamžite namiesto čakania na ďalšiu minútu. Tokenu len na čítanie Wise registráciu webhooku odmietne a stránka to oznámi spolu s odpoveďou, ktorú Wise dal (táto podrobná hláška vyžaduje plugin vo verzii 0.9.0.4 alebo novšej - pri staršom plugine stránka zobrazí len všeobecnú chybu servera); bez webhooku sa platby potvrdzujú 60-sekundovým pollingom - za predpokladu, že pre uložené nastavenia prejde **Otestovať potvrdzovací backend**; odmietnutá registrácia webhooku o tom nič nehovorí.

**Upozornenie:** token s plným prístupom vie viac než čítať - Wise API mu dovoľuje vytvárať príjemcov a prevody vo vašom účte (či peniaze naozaj môžu odísť, závisí od pravidiel Wise pre daný účet). Na BTCPay serveri je uložený šifrovane a už sa nikdy nezobrazí, no berte ho ako kľúč k účtu. Ak vám stačí potvrdenie do minúty, zostaňte pri tokene len na čítanie.

## Kde je moja platba

Každá čakajúca platba alebo platba na kontrolu, ktorej referencia začína na `QR-`, má tlačidlo **Kde je moja platba**. Opýta sa verejnej diagnostiky Notifikátora okamžitých platieb (NOP) Finančnej správy SR, čo o tejto referencii vie, a ukáže časovú os: vznik ID transakcie, uloženie oznámenia banky, spárovanie s pokladnicou, sprístupnenie, prijatie.

Čo očakávať:

- **NOP toto ID pozná** sa zobrazí pri obchodoch, ktoré potvrdzujú cez NOP s eKasa certifikátom, a pri platbách, ktoré nahlásil notifikačný bankový účet (Tatra banka, SLSP).
- **NOP toto ID nevidel** je bežná odpoveď pri obchodoch s ručným potvrdzovaním, cez Fio alebo s bankovými e-mailmi na ručnú kontrolu: ich referencie sa generujú lokálne, takže NOP nemá čo ukázať, ani keď peniaze už prišli (vrátane platieb už potvrdených cez Fio). Neznamená to, že zákazník nezaplatil - skontrolujte bankový účet.
- Časová os nikdy nehovorí, na ktorý účet peniaze prišli. Pred označením platby ako zaplatenej ju vždy skontrolujte v bankovej aplikácii - satflux z tejto obrazovky nič nepotvrdzuje.

Rovnaké údaje ukazuje aj [kdejemojaplatba.sk](https://www.kdejemojaplatba.sk/), nezávislý prehliadač tej istej služby.

## Poznámky

- Dostupné pre všetky účty vrátane hostí.
- Platby prídu na **váš bankový účet** - je to eurový platobný kanál, ktorú ovládate vy, oddelená od Bitcoinu.
- Dobre sa dopĺňa s [fakturáciou](/documentation/getting-started-with-invoicing) a [párovaním bankových platieb](/documentation/bank-payment-matching), ktoré vedia spárovať prichádzajúce bankové platby s vašimi faktúrami.
