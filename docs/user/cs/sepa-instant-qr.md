---
title: SEPA Instant QR (bankovní platby v eurech)
category: payments
order: 5
meta_description: Přijímejte bankovní převody v eurech pomocí SEPA Instant QR kódu vedle Bitcoinu.
---

# SEPA Instant QR (bankovní platby v eurech)

**SEPA Instant QR** umožňuje při platbě přijímat **bankovní převody v eurech**: zákazník naskenuje QR kód v bankovní aplikaci a odešle platbu SEPA Instant. Tuto možnost můžete používat vedle Bitcoinu a Lightningu.

## Nastavení

1. Otevřete obchod a přejděte na **SEPA Instant QR**.
2. Zadejte bankovní údaje účtu, který má přijímat převody v eurech, a metodu zapněte.
3. Volitelně nastavte zasílání bankovních oznámení přímo na b-mailovou adresu obchodu. Podporované zprávy Tatra banky mohou po ověření automaticky potvrdit přijatou platbu.

## Ověřování bankovního e-mailu

Automatické potvrzení vyžaduje ověřený původ z banky a shodu přijímacího účtu, reference platby, částky a měny. Zprávy s chybějícími nebo nejednoznačnými údaji fakturu neoznačí jako zaplacenou. Pokud automatické ověření není dostupné, zkontrolujte převod v bankovní aplikaci a použijte ruční potvrzení.

Provozovatel serveru musí nastavit důvěryhodné ověřování bankovních zpráv. Samotné doručení přes poskytovatele e-mailu neověřuje odesílající banku. Nepodporované formáty zpráv a starší verze pluginu vyžadují ruční kontrolu. Doba potvrzení závisí na doručení bankovního oznámení a zpracování; okamžité potvrzení není zaručeno. FIO používá interval kontroly omezený bankou.

Podporované klasické textové zprávy Tatra banky mohou platbu potvrdit automaticky po ověření bankovního podpisu, účtu příjemce, reference, částky a měny. Jiné formáty, nepodepsané zprávy a e-maily SLSP vyžadují ruční ověření. Podpora je omezena na zdokumentovaný klasický formát; při změně bankovních oznámení kontaktujte provozovatele serveru. Automatické potvrzení přes Fio, Revolut Business, Wise a NOP zůstává dostupné.

## Revolut Business

Obchody s pluginem SEPA Instant QR ve verzi 0.9.0 nebo novější mohou potvrzovat přijaté převody přímo přes **Revolut Business API** (vyžaduje tarif Revolut Business s přístupem k API - Grow nebo vyšší). Read-only API klíč z Revolut API Console stačí na 60sekundový záložní polling nebo ruční nastavení webhooku; automatická registrace webhooku na 1 klik vyžaduje i oprávnění zápisu webhooků. Pokud váš klíč vyžaduje podepisování požadavků, vygenerujte v nastavení SEPA podpisový pár Ed25519 a jeho veřejný klíč vložte k danému API klíči v Revolut API Console - samotné vygenerování páru ho v Revolutu nezaregistruje. Automatické potvrzení zaúčtuje pouze dokončené kredity, jejichž aktuální bankovní údaje v Revolutu odpovídají původnímu IBANu faktury.

## Wise

Obchody s pluginem SEPA Instant QR ve verzi 0.9.0 nebo novější mohou potvrzovat přijaté převody také přímo přes **Wise API** (osobní nebo firemní API token z Wise Settings -> API tokens). Pro účty v EHP/UK vygenerujte v nastavení SEPA podpisový pár RSA-2048 a veřejný klíč nahrajte ve Wise -> Settings -> API tokens -> Manage public keys, aby výpisy zůstatku automaticky prošly silným ověřením (PSD2 SCA). Volitelně zaregistrujte okamžitý webhook `balances#credit` (ověřovaný oficiálním RSA-SHA256 veřejným klíčem Wise) s 60sekundovým záložným pollingem. Automatické potvrzení zaúčtuje pouze ověřené kredity, jejichž strukturovaná reference (`paymentReference`) a aktuální Wise IBAN odpovídají původní faktuře. Dokumentace Wise API aktuálně omezuje přístup k výpisům zůstatku přes osobní tokeny na účty se sídlem v USA, Kanadě, Austrálii, na Novém Zélandu, v Singapuru a Malajsii. Po nastavení spusťte **Otestovat potvrzovací backend** - test načte výpis z vašeho účtu - a na automatické potvrzení přes Wise spoléhejte, jen když tento test projde.

**Jaký Wise API token použít.** K potvrzování plateb stačí token jen pro čtení: server přibližně jednou za minutu načte výpis zůstatku ve Wise a platbu potvrdí, když sedí reference, částka a přijímající IBAN. Token s plným přístupem je potřebný jen pro okamžitý webhook - Wise pak oznámí serveru platbu hned, jak dorazí, a server načte výpis okamžitě místo čekání na další minutu. Tokenu jen pro čtení Wise registraci webhooku odmítne a stránka to oznámí spolu s odpovědí, kterou Wise dal (tato podrobná hláška vyžaduje plugin ve verzi 0.9.0.4 nebo novější - se starším pluginem stránka zobrazí jen obecnou chybu serveru); bez webhooku se platby potvrzují 60sekundovým pollingem - za předpokladu, že pro uložená nastavení projde **Otestovat potvrzovací backend**; odmítnutá registrace webhooku o tom nic neříká.

**Upozornění:** token s plným přístupem umí víc než číst - Wise API mu dovoluje vytvářet příjemce a převody ve vašem účtu (zda peníze opravdu mohou odejít, závisí na pravidlech Wise pro daný účet). Na BTCPay serveru je uložen šifrovaně a už se nikdy nezobrazí, ale berte ho jako klíč k účtu. Pokud vám stačí potvrzení do minuty, zůstaňte u tokenu jen pro čtení.

## Kde je moje platba

Každá čekající platba nebo platba ke kontrole, jejíž reference začíná na `QR-`, má tlačítko **Kde je moje platba**. Dotáže se veřejné diagnostiky Notifikátoru okamžitých plateb (NOP) Finanční správy SR na tuto referenci a zobrazí časovou osu: vytvoření ID transakce, uložení oznámení banky, spárování s pokladnou, zpřístupnění a přijetí.

Co očekávat:

- **NOP toto ID zná** se zobrazí u obchodů, které potvrzují přes NOP s certifikátem eKasa, a u plateb nahlášených bankovním účtem s aktivními notifikacemi (Tatra banka, SLSP).
- **NOP toto ID neviděl** je běžná odpověď u obchodů s ručním potvrzováním, přes Fio nebo s bankovními e-maily k ruční kontrole: jejich reference se generují lokálně, takže NOP nemá co zobrazit, i když peníze již dorazily a faktura je potvrzená. Neznamená to, že zákazník nezaplatil - zkontrolujte bankovní účet.
- Časová osa nikdy neříká, na který účet peníze dorazily. Před označením platby jako zaplacené ji ověřte v bankovní aplikaci - satflux z této obrazovky nic nepotvrzuje.

Stejné údaje zobrazuje [kdejemojaplatba.sk](https://www.kdejemojaplatba.sk/), nezávislý prohlížeč stejné služby.

## Poznámky

- Dostupné pro všechny účty včetně hostů.
- Platby přicházejí na **váš bankovní účet** - jde o platební kanál v eurech, který ovládáte vy, oddělený od Bitcoinu.
- Doplňuje [fakturaci](/documentation/getting-started-with-invoicing) a [párování bankovních plateb](/documentation/bank-payment-matching), které mohou příchozí převody spárovat s fakturami.
