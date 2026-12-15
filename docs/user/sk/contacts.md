---
title: Kontakty
category: invoicing
order: 3
meta_description: Spravujte zákazníkov a dodávateľov, ktorých fakturujete.
updated: 2026-12-14
---

# Kontakty

Kontakty sú zákazníci (a dodávatelia), ktorých dávate na doklady. Keď kontakt pridáte raz, môžete ho použiť na každej ďalšej faktúre.

## Pridanie kontaktu

Vo firme otvorte **Kontakty** a zvoľte **Nový kontakt**. Vyplňte potrebné údaje:

- Meno a adresa
- Daňové identifikátory (IČO, DIČ, IČ DPH)
- E-mail (použije sa pri odoslaní dokladu e-mailom)
- Predvolené platobné podmienky a bankové údaje, ak sú relevantné
- **Platí Bitcoinom** (záložka **Predvolené hodnoty**) - keď má firma zapnuté [Bitcoin faktúry](/documentation/bitcoin-invoices), nové faktúry pre tento kontakt sa začnú ako Bitcoin faktúry

## Import kontaktov

Máte existujúci zoznam? Použite **import** a načítajte kontakty z tabuľky (CSV/XLSX). Priraďte stĺpce raz a Satflux kontakty vytvorí alebo aktualizuje.

Súbor môže byť XLSX, XLS alebo CSV, najviac **5 MB**, **5 000 riadkov** a **256 stĺpcov**. Väčší súbor sa odmietne celý - rozdeľte ho na menšie. Vzorce sa nevypočítavajú: bunka so vzorcom sa načíta ako výsledok, ktorý do súboru uložil váš tabuľkový program, a text v CSV, ktorý vyzerá ako vzorec, ostane textom.

## Peppol / e-fakturačné ID

Ak posielate e-faktúry (napríklad slovenská e-fakturácia), vaši zákazníci môžu potrebovať Peppol participant ID. Satflux ho vie odvodiť z daňového ID, kde je to možné, a kontrolný zoznam pripravenosti na e-fakturáciu označí kontakty, ktorým ešte chýba.

Tieto polia ani položky kontrolného zoznamu nepotvrdzujú kompatibilitu poskytovateľa ani doručenie faktúry. Pred používaním prepojenia si prečítajte [aktuálne obmedzenia slovenskej e-fakturácie](/documentation/efaktura-slovakia).

## Ďalší krok

[Vystavte prvú faktúru](/documentation/issue-your-first-invoice).
