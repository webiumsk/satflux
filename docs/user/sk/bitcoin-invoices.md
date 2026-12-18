---
title: Bitcoin faktúry v samostatnom číselnom rade
category: invoicing
order: 6
meta_description: Vystavujte faktúry platené Bitcoinom vo vlastnom číselnom rade, s QR kódom na platbu Bitcoinom a bez eFaktúry (Peppol).
updated: 2026-12-14
---

# Bitcoin faktúry v samostatnom číselnom rade

Keď viete, že odberateľ zaplatí Bitcoinom, môžete faktúru vystaviť ako **Bitcoin faktúru**. Od bežnej faktúry sa líši v troch veciach:

- čísluje sa vo **vlastnom číselnom rade**, oddelene od ostatných faktúr,
- vždy má **QR kód na platbu Bitcoinom** cez váš obchod,
- **neodosiela sa cez eFaktúru (Peppol)** - doručíte ju e-mailom alebo poštou.

Bitcoin faktúry sú súčasťou local-first fakturácie, teda režimu opísaného v článku [Začnite s fakturáciou](/documentation/getting-started-with-invoicing).

> Či faktúra môže zostať mimo eFaktúry, závisí od vašich daňových povinností, nie iba od spôsobu platby. Satflux to za vás nerozhoduje. Overte si u svojho účtovníka, ktoré faktúry môžete takto vystavovať.

## Čo potrebujete

Firma musí mať **pripojený obchod**, pretože faktúra musí byť zaplatiteľná Bitcoinom. Otvorte profil firmy, záložku **Kontaktné a fakturačné údaje**, a v poli **Obchod pre platbu Bitcoinom** vyberte obchod. Bez pripojeného obchodu sa Bitcoin rad nedá vytvoriť a možnosť sa na faktúrach neponúka.

## Zapnutie Bitcoin faktúr

V hornom menu fakturácie otvorte **Nástroje → Aplikácia** a záložku **Číselníky**. V rámčeku **Faktúry platené Bitcoinom** zvoľte **Zapnúť Bitcoin faktúry**. Kým Bitcoin faktúry nie sú zapnuté, nová faktúra má pod odberateľom odkaz **Zapnúť Bitcoin faktúry**, ktorý vás na túto záložku zavedie (ak firma ešte nemá obchod, odkaz **Pripojiť obchod** vedie do profilu firmy). Satflux vytvorí dva číselné rady:

| Rad | Formát | Prvé číslo v roku 2026 |
| --- | --- | --- |
| Bitcoin faktúry | `XBTYYYYNNNN` | `XBT20260001` |
| Bitcoin dobropisy | `XBTDYYYYNNNN` | `XBTD20260001` |

Rad môžete premenovať, zmeniť mu formát alebo zadať posledné použité číslo rovnako ako pri iných radoch. Platia dve pravidlá:

- Formát musí vytvárať čísla, ktoré sa nedajú zameniť s iným radom toho istého typu dokladu. Formát, ktorý by to umožnil, Satflux odmietne.
- Bitcoin rad nikdy nie je predvolený a každý typ dokladu má najviac jeden.

**Prečo `XBT` a nie `BTC`?** Vo formáte čísla znamená písmeno `C` číslicu poradového čísla, preto sa `BTC` nedá použiť ako pevný text. `XBT` je bežne používaný kód meny Bitcoin.

Rad môžete vytvoriť aj ručne: pridajte rad pre faktúry alebo dobropisy a zaškrtnite **Rad pre faktúry platené Bitcoinom**.

## Vystavenie Bitcoin faktúry

Na novej faktúre zaškrtnite pod odberateľom **Bitcoin faktúra**. Satflux potom:

- zobrazí ďalšie číslo z Bitcoin radu,
- zapne platbu **Bitcoin / Lightning** cez pripojený obchod,
- vypne bankový prevod (môžete ho zapnúť späť, ak chcete mať na faktúre aj bankové údaje).

Obchod a platbu Bitcoinom nemožno meniť, kým je faktúra Bitcoin faktúrou. Odškrtnutím **Bitcoin faktúra** sa vrátite k bežnej faktúre - je to možné, kým faktúra nie je vystavená.

Vystavenie funguje ako zvyčajne. Číslo sa rezervuje na serveri z vlastného počítadla Bitcoin radu, takže bežné faktúry pokračujú bez medzery.

### Odberatelia, ktorí vždy platia Bitcoinom

Otvorte kontakt, záložku **Predvolené hodnoty**, a zaškrtnite **Platí Bitcoinom**. Keď sú Bitcoin faktúry zapnuté a obchod je pripojený, každá nová faktúra pre tento kontakt sa začne ako Bitcoin faktúra. Na konkrétnej faktúre to stále môžete odškrtnúť, a keď prepínač zmeníte sami, výber iného odberateľa ho už neprepne.

## Po vystavení

- Faktúra má v zozname aj na detaile štítok **Bitcoin**.
- Namiesto panela eFaktúry je na detaile informácia, že doklad sa cez eFaktúru neodosiela. Zaznamená sa to aj v histórii dokladu.
- Faktúru doručte cez **Odoslať emailom**, alebo si stiahnite PDF a pošlite ho poštou.
- Číselný rad a platbu Bitcoinom na vystavenej Bitcoin faktúre už nemožno zmeniť.
- Do [exportu pre účtovníka](/documentation/export-for-your-accountant) sa Bitcoin faktúry a ich dobropisy nedostanú. Export uvádza, koľko dokladov zostalo mimo; účtovníkovi ich odovzdajte osobitne.

**Dobropis** vytvorený z Bitcoin faktúry sa čísluje v Bitcoin rade dobropisov. Ak ste tento rad odstránili, dobropis použije predvolený rad dobropisov. V oboch prípadoch sa cez eFaktúru neodosiela.

## Dobré vedieť

- Zmazať možno iba posledné číslo **každého radu** - Bitcoin faktúra neblokuje zmazanie poslednej bežnej faktúry a naopak.
- Rad, v ktorom už sú doklady, nemožno zmazať ani prepnúť medzi Bitcoin a bežným radom.
- Bitcoin rady existujú pre **faktúry a dobropisy**. Zálohové faktúry, pravidelné faktúry a automaticky vystavované faktúry (napríklad z WooCommerce) používajú predvolený rad.

## Súvisiace

- [Firmy a branding - Číslovanie](/documentation/companies-and-branding)
- [Slovenská eFaktúra](/documentation/efaktura-slovakia)
- [Kontakty](/documentation/contacts)
