---
title: Pay Button
category: payments
order: 2
meta_description: Přidejte na web platební tlačítko Bitcoin pomocí krátkého HTML úryvku.
updated: 2026-12-29
---

# Pay Button

**Pay Button** je HTML úryvek pro přijímání Bitcoinu nebo Lightning na vašem webu, například pro spropitné nebo dary.

## Vytvoření tlačítka

1. V obchodě otevřete **Pay Button**.
2. Nastavte pevnou nebo zákazníkem zvolenou částku a měnu.
3. Zkopírujte vygenerované HTML a vložte je na svou stránku.

Po kliknutí návštěvník otevře platební obrazovku. Pro plnohodnotný obchod použijte místo jednotlivých tlačítek integraci s WooCommerce.

## Návratová adresa po platbě

Volitelné **Přesměrování prohlížeče** je stránka, na kterou se zákazník po zaplacení vrátí. Musí to být úplná HTTP nebo HTTPS adresa, například `https://example.com/thanks?order=123`. Relativní cesty a jiná schémata URL se odmítnou. Před kopírováním vygenerovaného kódu opravte neplatnou adresu.

Pokud kód na vašem webu obsahuje `redirectURL`, je starší a zákazníka na tuto adresu nevrátí. Vygenerujte kód znovu a na webu ho vyměňte.

Pokud chcete dostávat zprávy o platbách, nastavte emailová pravidla obchodu. Samotné tlačítko oznámení na váš server neposílá.
