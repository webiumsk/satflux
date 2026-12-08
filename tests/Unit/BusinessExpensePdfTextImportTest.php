<?php

namespace Tests\Unit;

use App\Services\Invoicing\BusinessExpensePdfTextImportService;
use App\Support\Invoicing\ExpensePaymentReview;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BusinessExpensePdfTextImportTest extends TestCase
{
    private function invoice(string $extra = ''): string
    {
        return "Supplier: Synthetic supplier s.r.o.\nIBAN: SK68 0720 0002 8919 8742 6353\n".$extra."\nCustomer: Synthetic buyer\nInvoice no.: INV-001\nInvoice date: 2026-11-01\nDelivery date: 2026-11-02\nDue date: 2026-11-15\nVariable symbol: 0000123\nTotal due: 1 234,50 EUR\n";
    }

    #[Test]
    public function maps_labelled_fields_without_trusting_text_as_payment_authority(): void
    {
        $text = str_replace('Variable symbol:', 'Variabilný symbol:', $this->invoice());
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText($text);
        $this->assertSame('pdf_text', $draft['source']);
        $this->assertTrue($draft['payment_review_required']);
        $this->assertSame('Synthetic supplier s.r.o.', $draft['supplier_name']);
        $this->assertSame('INV-001', $draft['external_number']);
        $this->assertSame('0000123', $draft['variable_symbol']);
        $this->assertSame('SK6807200002891987426353', $draft['supplier_iban']);
        $this->assertSame('2026-11-01', $draft['issue_date']);
        $this->assertSame('2026-11-02', $draft['delivery_date']);
        $this->assertSame('2026-11-15', $draft['due_date']);
        $this->assertSame(1234.50, $draft['total']);
        $this->assertSame('EUR', $draft['currency']);
        $this->assertArrayNotHasKey('mark_paid', $draft);
        $this->assertArrayNotHasKey('paid_at', $draft);
    }

    #[Test]
    public function a_joined_invoice_number_can_start_with_a_hex_letter(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Invoice\nSupplier:\nInvoice numberCAFE1234-00000007");
        $this->assertSame('CAFE1234-00000007', $draft['external_number']);
        $this->assertArrayNotHasKey('supplier_name', $draft);
    }

    /** @return array<string, array{string, string}> */
    public static function unsupportedEnglishFields(): array
    {
        return [
            'unlabelled number in prose' => ['Reminder for CAFE1234-00000007', 'external_number'],
            'ordinary word after label' => ['Invoice numbering is provisional', 'external_number'],
            'prose glued after number' => ['Invoice numberCAFE1234-00000007pending', 'external_number'],
            'invalid leap day' => ['Date due February 29, 2027', 'due_date'],
            'invalid month' => ['Date due Octember 10, 2028', 'due_date'],
            'Roman numeral month' => ['Date due VIII 2, 2028', 'due_date'],
            'date with trailing content' => ['Date due March 5, 2028 pending', 'due_date'],
            'conflicting currency symbols' => ['Amount due: €48.00 USD', 'total'],
            'two leading symbols' => ['Amount due: €€48.00', 'total'],
            'excess decimal places' => ['Amount due: €48.005', 'total'],
        ];
    }

    #[Test]
    #[DataProvider('unsupportedEnglishFields')]
    public function malformed_english_fields_remain_absent(string $line, string $field): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Invoice\nInvoice date: 2028-02-01\n".$line);
        $this->assertArrayNotHasKey($field, $draft);
    }

    #[Test]
    public function supports_slovak_and_czech_invoice_labels(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Synthetic carrier s.r.o.\nIBAN\tSK6807200002891987426353\nOdberateľ:\nSynthetic customer s.r.o.\nFaktúra č. : 00000042\nDátum vystavenia: 1.11.2026\nDátum dodania služby: 2.11.2026\nDatum splatnosti: 15.11.2026\nVariabilní symbol: 00000042\nCelkom k úhrade\t42,50\nMena: EUR");
        $this->assertArrayNotHasKey('supplier_name', $draft);
        $this->assertSame('00000042', $draft['external_number']);
        $this->assertSame('00000042', $draft['variable_symbol']);
        $this->assertSame('2026-11-01', $draft['issue_date']);
        $this->assertSame('2026-11-02', $draft['delivery_date']);
        $this->assertSame('2026-11-15', $draft['due_date']);
        $this->assertSame(42.5, $draft['total']);
    }

    #[Test]
    public function a_repeated_slovak_invoice_heading_can_end_with_a_page_counter(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Faktúra č.: 000123\nFAKTÚRA č.:  000123        strana 1/1");
        $this->assertSame('000123', $draft['external_number']);
    }

    /** @return array<string, array{string, string}> */
    public static function ambiguousFields(): array
    {
        return [
            'number' => ['Invoice no.: OTHER-002', 'external_number'],
            'conflicting joined number' => ['Invoice numberCAFE1234-00000007', 'external_number'],
            'different number in footer' => ['FAKTÚRA č.: OTHER-002    strana 1/1', 'external_number'],
            'prose in footer' => ['FAKTÚRA č.: INV-001    strana 1/1 continued', 'external_number'],
            'malformed number in footer' => ['FAKTÚRA č.: INV 001    strana 1/1', 'external_number'],
            'incomplete counter' => ['FAKTÚRA č.: INV-001    strana 1/', 'external_number'],
            'invalid adjacent counter cell' => ["FAKTÚRA č.: INV-001\tstrana 2/1", 'external_number'],
            'invalid counter' => ['FAKTÚRA č.: INV-001    strana 2/1', 'external_number'],
            'symbol' => ['Variabilný symbol: 0000777', 'variable_symbol'],
            'account' => ['IBAN: DE89370400440532013000', 'supplier_iban'],
            'invalid account' => ['IBAN: SK6807200002891987426354', 'supplier_iban'],
            'date' => ['Due date: 2026-12-01', 'due_date'],
            'invalid date' => ['Due date: 2026-02-30', 'due_date'],
            'short local year' => ['Due date: 1.1.26', 'due_date'],
            'short ISO year' => ['Due date: 26-1-1', 'due_date'],
            'total' => ['Total due: 42.00 EUR', 'total'],
            'invalid precision' => ['Total due: 12.345 EUR', 'total'],
            'invalid spaced grouping' => ['Total due: 12 34,56 EUR', 'total'],
            'ambiguous spaced digits' => ['Total due: 1 2 EUR', 'total'],
            'wide ambiguous spaced digits' => ['Total due: 1  2 EUR', 'total'],
            'currency' => ['Currency: USD', 'currency'],
        ];
    }

    #[Test]
    #[DataProvider('ambiguousFields')]
    public function conflicting_or_invalid_candidates_remain_absent(string $extra, string $field): void
    {
        $text = str_replace('Variable symbol:', 'Variabilný symbol:', $this->invoice($extra));
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText($text);
        $this->assertArrayNotHasKey($field, $draft);
        $this->assertTrue($draft['payment_review_required']);
    }

    #[Test]
    public function absent_payment_fields_are_never_derived_from_other_invoice_fields(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Invoice no.: 0000042\nInvoice date: 2026-11-01\nTax subtotal: 100.00 EUR\nTax total: 23.00 EUR");
        foreach (['total', 'due_date', 'variable_symbol', 'supplier_iban', 'supplier_name', 'delivery_date'] as $field) {
            $this->assertArrayNotHasKey($field, $draft);
        }
        $this->assertSame('0000042', $draft['external_number']);
    }

    /** @return array<string, array{string, ?string}> */
    public static function partyLayouts(): array
    {
        return [
            'buyer postal window' => ["Synthetic Shop s.r.o.\nOdberateľ:\nSynthetic Shop s.r.o.", null],
            'delivery and billing addresses differ' => ["Synthetic Warehouse s.r.o.\nCustomer: Synthetic Shop Ltd.", null],
            'sole unlabelled company' => ['Synthetic Shop s.r.o.', null],
            'role word inside a postal name' => ["Synthetic Supplier Ltd.\nCustomer: Synthetic Shop Ltd.", null],
            'signer is not the seller label' => ["Digitally signed by\nSynthetic Signatory Ltd.\nBuyer: Synthetic Shop Ltd.", null],
            'explicit supplier after buyer' => ["Odběratel: Synthetic Shop s.r.o.\nDodavatel:\nSynthetic Carrier s.r.o.", 'Synthetic Carrier s.r.o.'],
            'total and number in supplier name' => ["Bill to: Synthetic Shop Ltd.\nSupplier: Total 24 Ltd.", 'Total 24 Ltd.'],
            'currency letters inside a supplier name' => ["Bill to: Synthetic Shop Ltd.\nSupplier: Total 24 ENTREPRENEUR", 'Total 24 ENTREPRENEUR'],
            'payable label with malformed digits' => ["Supplier:\nAmount due 48.xx", null],
            'payable label with malformed currency amount' => ["Supplier:\nAmount due 48.xx EUR", null],
            'total with malformed symbol-prefixed amount' => ["Supplier:\nTotal €48.xx", null],
            'total with malformed code-suffixed amount' => ["Supplier:\nTotal 48.xx EUR", null],
            'same seller and buyer candidate' => ["Seller: Synthetic Shop s.r.o.\nBill to: SYNTHETIC SHOP s. r. o.", null],
            'space-separated buyer matches seller' => ["Seller: Synthetic Shop s.r.o.\nBuyer SYNTHETIC SHOP s. r. o.", null],
            'competing explicit sellers' => ["Supplier: Synthetic Carrier Ltd.\nVendor: Synthetic Other Ltd.", null],
            'adjacent party headings' => ["Seller:\tBuyer:\nSynthetic Carrier Ltd.\tSynthetic Shop Ltd.", null],
        ];
    }

    #[Test]
    #[DataProvider('partyLayouts')]
    public function supplier_and_title_require_a_distinct_explicit_seller(string $parties, ?string $expected): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("IBAN: SK6807200002891987426353\n{$parties}\nInvoice no.: INV-001\nTotal due: 19.50 EUR");
        if ($expected === null) {
            $this->assertArrayNotHasKey('supplier_name', $draft);
            $this->assertArrayNotHasKey('title', $draft);
        } else {
            $this->assertSame($expected, $draft['supplier_name']);
            $this->assertSame($expected, $draft['title']);
        }
        if ($expected !== null) {
            $this->assertArrayNotHasKey('supplier_iban', $draft);
        } else {
            $this->assertSame('SK6807200002891987426353', $draft['supplier_iban']);
        }
        $this->assertTrue($draft['payment_review_required']);
    }

    #[Test]
    public function a_supplier_named_only_in_an_annex_does_not_receive_the_invoice_payment(): void
    {
        $invoice = "IBAN: SK6807200002891987426353\nInvoice no.: INV-001\nInvoice date: 2026-11-01\nDue date: 2026-11-15\nTotal due: 19.50 EUR";
        $annex = "Service detail\nSupplier: Synthetic Subcontractor Ltd.\nIBAN: DE89370400440532013000";
        foreach ([$invoice."\f".$annex, $annex."\f".$invoice] as $text) {
            $draft = (new BusinessExpensePdfTextImportService)->extractFromText($text);
            $this->assertArrayNotHasKey('supplier_name', $draft);
            $this->assertArrayNotHasKey('title', $draft);
            $this->assertSame('SK6807200002891987426353', $draft['supplier_iban']);
            $this->assertSame(19.5, $draft['total']);
        }
    }

    #[Test]
    public function a_numbered_annex_cannot_displace_the_invoice_seller_when_dates_are_missing(): void
    {
        $invoice = "Supplier: Synthetic Carrier Ltd.\nIBAN: SK6807200002891987426353\nInvoice no.: INV-001\nInvoice date: 2026-11-01\nTotal due: 19.50 EUR";
        $other = "Supplier: Synthetic Subcontractor Ltd.\nIBAN: DE89370400440532013000\nInvoice no.: INV-001\nInvoice date: 2026-11-01\nDue date: 2026-11-15";
        $service = new BusinessExpensePdfTextImportService;
        foreach (['Service detail', ''] as $heading) {
            $detail = $heading."\n".$other;
            foreach ([$invoice."\f".$detail, $detail."\f".$invoice] as $text) {
                $draft = $service->extractFromText($text);
                if ($heading === '') {
                    $this->assertArrayNotHasKey('supplier_name', $draft);
                    $this->assertArrayNotHasKey('title', $draft);
                    $this->assertArrayNotHasKey('supplier_iban', $draft);
                    $this->assertArrayNotHasKey('total', $draft);
                } else {
                    $this->assertSame('Synthetic Carrier Ltd.', $draft['supplier_name']);
                    $this->assertSame('Synthetic Carrier Ltd.', $draft['title']);
                    $this->assertSame('SK6807200002891987426353', $draft['supplier_iban']);
                    $this->assertSame(19.5, $draft['total']);
                }

                $withAnnexTotal = $service->extractFromText(str_replace($other, $other."\nTotal due: 3.00 EUR", $text));
                if ($heading === '') {
                    $this->assertArrayNotHasKey('total', $withAnnexTotal);
                } else {
                    $this->assertSame(19.5, $withAnnexTotal['total']);
                    $onlyAnnexTotal = str_replace('Total due: 19.50 EUR', '', $text);
                    $draft = $service->extractFromText(str_replace($other, $other."\nTotal due: 3.00 EUR", $onlyAnnexTotal));
                    $this->assertSame('Synthetic Carrier Ltd.', $draft['supplier_name']);
                    $this->assertArrayNotHasKey('total', $draft);
                }
            }
        }
    }

    #[Test]
    public function an_unmarked_page_cannot_supply_the_payee_for_another_numbered_pages_total(): void
    {
        $other = "Invoice no.: INV-001\nSupplier: Synthetic Contractor Ltd.\nIBAN: DE89370400440532013000\nInvoice date: 2026-11-01\nDue date: 2026-11-15";
        foreach (['', 'IBAN: SK6807200002891987426353'] as $account) {
            $invoice = "Invoice no.: INV-001\nTotal due: 19.50 EUR\n".$account;
            foreach ([$invoice."\f".$other, $other."\f".$invoice] as $text) {
                $draft = (new BusinessExpensePdfTextImportService)->extractFromText($text);
                $this->assertArrayNotHasKey('supplier_name', $draft);
                $this->assertArrayNotHasKey('title', $draft);
                $this->assertArrayNotHasKey('supplier_iban', $draft);
                $this->assertArrayNotHasKey('total', $draft);
            }
        }
    }

    /** @return array<string, array{string, string, array<string, mixed>}> */
    public static function invoiceScopes(): array
    {
        $invoice = "Invoice no.: I-01\nSupplier: Carrier Ltd.\nInvoice date: 2026-11-01";
        $dated = $invoice."\nDue date: 2026-11-10";
        $detail = "Service detail\nInvoice no.: I-01\nSupplier: Contractor Ltd.\nIBAN: DE89370400440532013000\nDue date: 2026-12-01\nInvoice date: 2026-11-20";
        $sameSeller = str_replace('Contractor Ltd.', 'Carrier Ltd.', $detail);
        $unmarked = "Invoice no.: I-01\nSupplier: Contractor Ltd.\nTotal due: 3.00 USD";

        return [
            'only numbered page is a marked annex' => ["Invoice\nSupplier: Carrier Ltd.\nTotal due: 11 EUR", $detail,
                ['external_number' => null, 'supplier_iban' => null, 'total' => 11.0, 'currency' => 'EUR', 'due_date' => null]],
            'number printed only on invoice and a conflicting marked annex' => [$dated, str_replace('I-01', 'OTHER', $detail),
                ['external_number' => 'I-01', 'supplier_name' => 'Carrier Ltd.']],
            'unmarked footer retains a conflicting number' => [$dated, 'Invoice no.: OTHER strana 2/2', ['external_number' => null]],
            'footer-only repeat keeps partial header seller' => [$invoice."\nTotal due: 11 EUR", 'Invoice no.: I-01 strana 2/2',
                ['supplier_name' => 'Carrier Ltd.', 'title' => 'Carrier Ltd.', 'total' => 11.0]],
            'partial header gross disagrees with unnumbered payable currency' => [$invoice."\nTOTAL AMOUNT EUR48.00",
                "Supplier: Carrier Ltd.\nAmount due 48.00USD", ['total' => null, 'currency' => null]],
            'partial header declaration disagrees with an unnumbered gross declaration' => [$invoice."\nCurrency: EUR\nAmount due 48",
                "Supplier: Carrier Ltd.\nCurrency: USD\nTOTAL AMOUNT 48", ['total' => null, 'currency' => null]],
            'partial header inferred currency conflicts with a marked total' => [$invoice."\nFee: EUR 1\nAmount due 48",
                "Supplier: Carrier Ltd.\nTOTAL AMOUNT USD 48", ['total' => null, 'currency' => null]],
            'partial header printed currency conflicts with a marked total' => [$invoice."\nAmount due 48\nTotal 48EUR\nFee: USD 1",
                "Supplier: Carrier Ltd.\nAmount due 48 USD", ['total' => null, 'currency' => null]],
            'partial header agrees with the unnumbered gross' => [$invoice."\nAmount due 48.00 €",
                "Supplier: Carrier Ltd.\nTOTAL AMOUNT EUR 48", ['total' => 48.0, 'currency' => 'EUR']],
            'partial header has only a currency and the unnumbered page has the gross' => [$invoice."\nCurrency: EUR",
                "Supplier: Carrier Ltd.\nTOTAL AMOUNT EUR 48", ['total' => null, 'currency' => null]],
            'partial header cannot borrow the currency of an agreeing total' => [$invoice."\nAmount due 48",
                "Supplier: Carrier Ltd.\nTOTAL AMOUNT EUR 48", ['total' => 48.0, 'currency' => null]],
            'unrelated table cell following a number' => [$invoice, "Invoice no.: I-01\tTerms", ['external_number' => 'I-01']],
            'valid adjacent counter cell' => [$invoice, "Invoice no.: I-01\tstrana 2/2", ['external_number' => 'I-01']],
            'conflicting unnumbered invoice' => ["Invoice\nSupplier: Other Ltd.", $dated,
                ['supplier_name' => null, 'title' => null]],
            'unnumbered dated page with a different seller' => [$dated, "Supplier: Other Ltd.\nInvoice date: 2026-11-02\nDue date: 2026-11-30",
                ['supplier_name' => null, 'title' => null]],
            'numberless gross fallback with a missing total on another page' => ["Invoice\nInvoice date: 2026-11-01\nTOTAL AMOUNT EUR 48",
                "Summary\nTOTAL AMOUNT", ['external_number' => null, 'issue_date' => '2026-11-01', 'total' => null, 'currency' => null]],
            'empty qualified payable label on another page' => [$dated."\nTOTAL AMOUNT EUR 48", "Summary\nTOTAL AMOUNT DUE",
                ['issue_date' => '2026-11-01', 'total' => null, 'currency' => null]],
            'missing payable value on another page' => [$dated."\nTOTAL AMOUNT EUR 48", "Summary\nAmount due",
                ['issue_date' => '2026-11-01', 'total' => null, 'currency' => null]],
            'split total value with neutral text on another page' => [$dated."\nTOTAL AMOUNT\nEUR 48", 'Terms and conditions',
                ['issue_date' => '2026-11-01', 'total' => 48.0, 'currency' => 'EUR']],
            'numberless gross fallback with an unreadable total on another page' => ["Invoice\nInvoice date: 2026-11-01\nTOTAL AMOUNT EUR 48",
                'TOTAL AMOUNT: EUR 48.xx', ['external_number' => null, 'issue_date' => '2026-11-01', 'total' => null, 'currency' => null]],
            'numberless gross fallback with neutral terms' => ["Invoice\nInvoice date: 2026-11-01\nTOTAL AMOUNT EUR 48",
                'Total amount is specified on the invoice.', ['external_number' => null, 'issue_date' => '2026-11-01', 'total' => 48.0, 'currency' => 'EUR']],
            'supported gross currency followed by unreadable text' => [$dated."\nAmount due 48 EUR\nTOTAL AMOUNT EUR unreadable",
                'Terms', ['issue_date' => '2026-11-01', 'supplier_name' => 'Carrier Ltd.', 'total' => null, 'currency' => null]],
            'tax qualifying a gross label is separate from the payable total' => [$dated."\nAmount due 48 EUR\nTOTAL AMOUNT VAT EUR unreadable",
                'Terms', ['total' => 48.0, 'currency' => 'EUR']],
            'unreadable gross on an unnumbered page requires review' => [$dated."\nAmount due 48 EUR", "Summary\nTOTAL AMOUNT: EUR 48.xx",
                ['total' => null, 'currency' => null]],
            'gross mentioned in neutral terms preserves the payable total' => [$dated."\nAmount due 48 EUR", "Terms\nCheck the total amount: see invoice.",
                ['total' => 48.0, 'currency' => 'EUR']],
            'terms leave complete header intact' => [$dated, 'Terms and conditions', ['supplier_name' => 'Carrier Ltd.', 'title' => 'Carrier Ltd.']],
            'same-invoice payable continuation uses header currency' => [$dated."\nCurrency: USD", $invoice."\nTotal due: 11",
                ['currency' => 'USD', 'total' => 11.0]],
            'unsupported declared continuation currency with a fee in euros' => [$dated."\nCurrency: USD", $invoice."\nCurrency: CAD\nTotal due: 11\nBank fee: 1 EUR",
                ['currency' => null, 'total' => 11.0]],
            'conflicting declarations on a continuation' => [$dated, $invoice."\nMena CAD\nCurrency: EUR\nTotal due: 11 EUR",
                ['currency' => null, 'total' => 11.0]],
            'currency in a supplier name is not a declaration' => ["Invoice no.: I-01\nSupplier:\nCurrency Exchange Ltd.\nTotal due: 11 EUR", 'Terms',
                ['currency' => 'EUR', 'total' => 11.0]],
            'supported declared continuation currency' => [$dated."\nCurrency: USD", $invoice."\nCurrency: EUR\nTotal due: 11",
                ['currency' => 'EUR', 'total' => 11.0]],
            'conflicting currencies do not fall back to header currency' => [$dated."\nCurrency: USD", $invoice."\nTotal due: 11\nCurrency: EUR or CZK",
                ['currency' => null, 'total' => 11.0]],
            'invoice cannot borrow a credit note total' => [$dated, str_replace('Invoice no.', 'Credit note no.', $invoice)."\nTotal due: 11 EUR",
                ['total' => null]],
            'credit note cannot borrow an invoice total' => [str_replace('Invoice no.', 'Credit note no.', $dated), $invoice."\nTotal due: 11 EUR",
                ['total' => null]],
            'same-type credit note continuation keeps its sign' => [str_replace('Invoice no.', 'Credit note no.', $dated),
                str_replace('Invoice no.', 'Credit note no.', $invoice)."\nTotal due: 11 EUR", ['total' => -11.0]],
            'unnumbered invoice and neutral terms' => ["Invoice\nTotal due: 19.50 EUR", 'Terms and conditions',
                ['external_number' => null, 'total' => 19.5, 'currency' => 'EUR']],
            'annex with the same seller has the only total' => [$dated, $sameSeller."\nTotal due: 3.00 USD", ['total' => null]],
            'invoice has amount without currency' => [$invoice."\nTotal due: 11", $detail."\nTotal due: 3.00 USD", ['total' => 11.0, 'currency' => null]],
            'invoice has complete amount and currency' => [$dated."\nTotal due: 11 EUR", $sameSeller."\nTotal due: 3.00 USD", ['total' => 11.0, 'currency' => 'EUR']],
            'only the invoice has authority for dates' => [$invoice, $detail."\nDelivery date: 2026-11-21",
                ['issue_date' => '2026-11-01', 'delivery_date' => null, 'due_date' => null]],
            'only a rejected seller states an amount' => [$dated, $unmarked, ['supplier_name' => null, 'total' => null]],
            'incomplete competing headers cannot combine dates' => [$invoice, $unmarked."\nDue date: 2026-11-20",
                ['issue_date' => null, 'due_date' => null, 'total' => null]],
            'same seller has differently formatted accounts' => [$dated."\nIBAN: SK68 0720 0002 8919 8742 6353",
                $invoice."\nIBAN: SK6807200002891987426353", ['supplier_name' => 'Carrier Ltd.', 'supplier_iban' => 'SK6807200002891987426353']],
            'continuation disagrees with balance' => [$dated."\nAmount due 28 EUR", $invoice."\nTotal 48 EUR", ['total' => null]],
            'continuation agrees with balance' => [$dated."\nAmount due 48 EUR", $invoice."\nTotal 48 EUR", ['total' => 48.0]],
            'currency-only continuation contradicts the header gross' => [$dated."\nTOTAL AMOUNT EUR 48", $invoice."\nCurrency: USD",
                ['total' => null, 'currency' => null, 'payment_review_required' => true]],
            'currency-only continuation agrees with the header gross' => [$dated."\nTOTAL AMOUNT EUR 48", $invoice."\nCurrency: EUR",
                ['total' => 48.0, 'currency' => 'EUR']],
            'unnumbered currency declaration cannot contradict the header gross' => [$dated."\nTOTAL AMOUNT EUR 48", "Supplier: Carrier Ltd.\nCurrency: USD",
                ['total' => 48.0, 'currency' => 'EUR']],
            'continuation gross total differs from balance' => [$dated."\nAmount due 28 EUR", $invoice."\nTOTAL AMOUNT\tEUR 48",
                ['total' => null]],
            'continuation gross total agrees with balance' => [$dated."\nAmount due 48", $invoice."\nTOTAL AMOUNT\tEUR 48",
                ['total' => 48.0, 'currency' => 'EUR']],
            'continuation gross currency differs from balance' => [$dated."\nAmount due 48 USD", $invoice."\nTOTAL AMOUNT\tEUR 48",
                ['total' => null, 'currency' => null]],
            'continuation payable contradicts both header totals' => [$dated."\nTOTAL AMOUNT EUR 48\nAmount due EUR 48",
                $invoice."\nAmount due EUR 28", ['total' => null]],
            'unmarked continuation total contradicts the marked payable currency' => [$dated."\nAmount due 48 EUR", $invoice."\nCurrency: USD\nTotal 48",
                ['total' => null, 'currency' => null]],
            'unknown currency on a compared total' => [$dated."\nAmount due 48 EUR", $invoice."\nCurrency: CAD\nTotal 48",
                ['total' => null, 'currency' => null]],
            'only the printed total supplies a currency' => [$dated."\nAmount due 48", $invoice."\nCurrency: EUR\nTotal 48",
                ['total' => 48.0, 'currency' => 'EUR']],
            'unmarked totals have distinct page currencies' => [$dated."\nCurrency: EUR\nAmount due 48", $invoice."\nCurrency: USD\nTotal 48",
                ['total' => null, 'currency' => null]],
            'unmarked totals have agreeing page currencies' => [$dated."\nCurrency: EUR\nAmount due 48", $invoice."\nCurrency: EUR\nTotal 48",
                ['total' => 48.0, 'currency' => 'EUR']],
            'a printed total contradicts its own page currency' => [$dated."\nAmount due 48 EUR", $invoice."\nCurrency: USD\nTotal 48 EUR",
                ['total' => null, 'currency' => null]],
            'payment override conflicts with an unmarked header total' => [$dated."\nCurrency: USD\nTotal 48", $invoice."\nCurrency: EUR\nAmount due 48",
                ['total' => null, 'currency' => null]],
            'payment override with both totals on the continuation' => [$dated."\nCurrency: USD", $invoice."\nCurrency: EUR\nTotal 48\nAmount due 48",
                ['total' => 48.0, 'currency' => 'EUR']],
            'continuation total has a different currency' => [$dated."\nAmount due 48 EUR", $invoice."\nTotal USD 48", ['total' => null]],
            'annex printed total is excluded' => [$dated."\nAmount due 28 EUR", "Annex\n".$invoice."\nTotal 48 EUR", ['total' => 28.0]],
            'unnumbered printed total is excluded' => [$dated."\nAmount due 28 EUR", "Item details\nTotal 48 EUR", ['total' => 28.0]],
            'unsupported account still conflicts' => [$dated."\nIBAN: SK6807200002891987426353",
                $invoice."\nIBAN: unsupported", ['supplier_name' => null, 'supplier_iban' => null]],
        ];
    }

    #[Test]
    #[DataProvider('invoiceScopes')]
    public function fields_respect_the_invoice_scope_in_either_page_order(string $invoice, string $other, array $fields): void
    {
        $service = new BusinessExpensePdfTextImportService;
        foreach ([$invoice."\f".$other, $other."\f".$invoice] as $text) {
            $draft = $service->extractFromText($text);
            foreach ($fields + ['external_number' => 'I-01'] as $key => $expected) {
                if ($expected === null) {
                    $this->assertArrayNotHasKey($key, $draft);
                } else {
                    $this->assertSame($expected, $draft[$key] ?? null, $key);
                }
            }
        }
    }

    #[Test]
    public function competing_unnumbered_invoices_do_not_establish_a_payable_amount(): void
    {
        $service = new BusinessExpensePdfTextImportService;
        $a = "Invoice\nTotal due: 19.50 EUR";
        $b = "Invoice\nTotal due: 3.00 EUR";
        $this->assertFalse($service->hasExtractableFields($a."\f".$b));
        $this->assertFalse($service->hasExtractableFields($b."\f".$a));
    }

    #[Test]
    public function buyer_words_inside_a_supplier_name_preserve_the_supplier_bank_section(): void
    {
        foreach (["Customer:\n", "Buyer\n", 'Buyer ', "\tBill to:\t"] as $heading) {
            $text = "Supplier: Synthetic Customer Service Ltd.\nIBAN: SK6807200002891987426353\n".$heading."Client Ltd.\nIBAN: DE89370400440532013000\nInvoice no.: I-01";
            $draft = (new BusinessExpensePdfTextImportService)->extractFromText($text);
            $this->assertSame('Synthetic Customer Service Ltd.', $draft['supplier_name']);
            $this->assertSame('SK6807200002891987426353', $draft['supplier_iban'] ?? null);
        }
    }

    #[Test]
    public function an_empty_seller_label_does_not_name_the_invoice_heading_or_metadata_as_the_supplier(): void
    {
        $service = new BusinessExpensePdfTextImportService;
        foreach (['Invoice', 'Faktúra', 'Credit note', 'Invoice date', 'Variabilný symbol', 'Total due', 'Date due March 5, 2028', 'Date due March 5, 2028 (provisional)', 'Subtotal €40.00', 'Total €48.00', 'Amount due €48.00', 'Invoice no. I-01', 'FAKTÚRA č. I-01 strana 1/1', 'strana 1/2', 'Currency EUR', 'IBAN DE89370400440532013000'] as $heading) {
            $draft = $service->extractFromText("Supplier:\n{$heading}\nInvoice no.: I-01");
            $this->assertArrayNotHasKey('supplier_name', $draft, $heading);
            $this->assertArrayNotHasKey('title', $draft);
        }
        foreach (['Invoice Services Ltd.', 'Swift Logistics Ltd.'] as $company) {
            $draft = $service->extractFromText("Supplier:\n{$company}\nInvoice no.: I-01");
            $this->assertSame($company, $draft['supplier_name']);
            $this->assertSame($company, $draft['title']);
        }
        $draft = $service->extractFromText("Supplier:\nInvoice\nSeller: Carrier Ltd.\nInvoice no.: I-01");
        $this->assertSame('Carrier Ltd.', $draft['supplier_name']);
    }

    #[Test]
    public function a_buyer_account_never_becomes_the_supplier_account(): void
    {
        foreach (['Customer:', 'Customer', 'Odberateľ:', 'Odberateľ'] as $heading) {
            $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Supplier: Synthetic seller s.r.o.\n{$heading}\nSynthetic buyer\nIBAN: SK6807200002891987426353\nInvoice no.: INV-001\nTotal due: 12.50 EUR");
            $this->assertSame('Synthetic seller s.r.o.', $draft['supplier_name']);
            $this->assertArrayNotHasKey('supplier_iban', $draft);
        }
    }

    #[Test]
    public function aligns_a_complete_vertical_issuer_bank_table_without_reading_buyer_accounts(): void
    {
        $text = "BANKOVÉ SPOJENIE\nIBAN\nBIC/SWIFT\nSynthetic bank\nSK6807200002891987426353\nTATRSKBX\nSynthetic carrier s.r.o.\nOdberateľ:\nSynthetic buyer\nIBAN: DE89370400440532013000\nFaktúra č.: INV-001\nCelkom k úhrade: 19,50 EUR";
        $service = new BusinessExpensePdfTextImportService;
        $draft = $service->extractFromText($text);
        $this->assertSame('SK6807200002891987426353', $draft['supplier_iban']);
        $this->assertTrue($draft['payment_review_required']);

        $invalid = $service->extractFromText(str_replace('SK6807200002891987426353', 'SK6807200002891987426354', $text));
        $this->assertArrayNotHasKey('supplier_iban', $invalid);
        $conflicting = $service->extractFromText(str_replace('Odberateľ:', "IBAN: DE89370400440532013000\nOdberateľ:", $text));
        $this->assertArrayNotHasKey('supplier_iban', $conflicting);
    }

    #[Test]
    public function the_legal_bank_name_in_a_vertical_table_cannot_become_a_missing_supplier(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("BANKOVÉ SPOJENIE\nIBAN\nBIC/SWIFT\nSynthetic Savings s.r.o.\nSK6807200002891987426353\nBREXSKBX\nOdberateľ:\nSynthetic buyer\nFaktúra č.: INV-001\nCelkom k úhrade: 19,50 EUR");
        $this->assertArrayNotHasKey('supplier_name', $draft);
        $this->assertArrayNotHasKey('title', $draft);
        $this->assertTrue($draft['payment_review_required']);
    }

    #[Test]
    public function resolves_annex_totals_only_from_one_coherent_invoice_summary_regardless_of_page_order(): void
    {
        $main = $this->invoice();
        $annex = "Synthetic annex\nTotal due: 3.00 EUR";
        $service = new BusinessExpensePdfTextImportService;
        foreach ([$main."\f".$annex, $annex."\f".$main] as $text) {
            $draft = $service->extractFromText($text);
            $this->assertSame(1234.5, $draft['total']);
            $this->assertTrue($draft['payment_review_required']);
        }
        $draft = $service->extractFromText($main."\f".$annex."\nPaid: 3.00 EUR");
        $this->assertSame(1234.5, $draft['total']);
        $this->assertTrue(ExpensePaymentReview::hasPaymentEvidence($draft['internal_note']));
    }

    #[Test]
    public function incomplete_conflicting_or_multiple_header_pages_cannot_select_a_total(): void
    {
        $main = $this->invoice();
        $annex = "Synthetic annex\nTotal due: 3.00 EUR";
        foreach ([
            $main."\f".str_replace('1 234,50', '3.00', $main),
            $main."\f".$annex."\nInvoice no.: OTHER-002",
            $main."\nTotal due: 7.00 EUR\f".$annex,
            str_replace('Due date: 2026-11-15', '', $main)."\f".$annex,
            $main."\f".$annex."\nTotal due: malformed",
        ] as $text) {
            $draft = (new BusinessExpensePdfTextImportService)->extractFromText($text);
            $this->assertArrayNotHasKey('total', $draft);
        }
    }

    #[Test]
    public function a_single_page_with_an_unreadable_total_only_supplies_header_fields(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText(
            "Invoice no.: I-01\nInvoice date: 2026-11-01\nTOTAL AMOUNT EUR 48\nTOTAL AMOUNT: EUR 48.xx"
        );
        $this->assertSame('I-01', $draft['external_number']);
        $this->assertSame('2026-11-01', $draft['issue_date']);
        $this->assertArrayNotHasKey('total', $draft);
        $this->assertArrayNotHasKey('currency', $draft);
    }

    /** @return array<string, array{string, ?string}> */
    public static function slashDates(): array
    {
        return [
            'ambiguous day/month' => ['01/02/2026', null],
            'only day/month valid' => ['13/02/2026', '2026-02-13'],
            'only month/day valid' => ['02/13/2026', '2026-02-13'],
            'same interpretation' => ['02/02/2026', '2026-02-02'],
        ];
    }

    #[Test]
    #[DataProvider('slashDates')]
    public function slash_dates_require_one_unambiguous_calendar_interpretation(string $date, ?string $expected): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Invoice no.: INV-001\nDue date: {$date}");
        if ($expected === null) {
            $this->assertArrayNotHasKey('due_date', $draft);
        } else {
            $this->assertSame($expected, $draft['due_date']);
        }
    }

    #[Test]
    public function a_remaining_balance_cannot_replace_the_printed_invoice_total(): void
    {
        $mapper = new BusinessExpensePdfTextImportService;
        foreach (['28.00', '0.00'] as $balance) {
            $draft = $mapper->extractFromText("Invoice no.: INV-008\nTotal\t€48.00\nAmount due\t€{$balance}");
            $this->assertArrayNotHasKey('total', $draft);
            $this->assertTrue($draft['payment_review_required']);
        }

        foreach (["Total: EUR 48.00\nAmount due €28.00", "Total\t€48.00\tAmount due\t€28.00"] as $summary) {
            $draft = $mapper->extractFromText("Invoice no.: INV-008\n".$summary);
            $this->assertArrayNotHasKey('total', $draft);
        }

        $draft = $mapper->extractFromText("Invoice no.: INV-008\nSubtotal\t€40.00\nAmount due\t€48.00");
        $this->assertSame(48.0, $draft['total']);
    }

    #[Test]
    public function equivalent_currency_amounts_with_a_single_marker_agree(): void
    {
        $mapper = new BusinessExpensePdfTextImportService;
        foreach (["Total EUR 48.00\nAmount due 48.00 EUR", "Total 48.00 EUR\nAmount due EUR 48.00"] as $summary) {
            $draft = $mapper->extractFromText("Invoice no.: INV-008\n".$summary);
            $this->assertSame(48.0, $draft['total'] ?? null);
            $this->assertSame('EUR', $draft['currency']);
        }
        foreach (['EUR 48.00 EUR', 'EUR €48.00', 'XYZ 48.00'] as $invalid) {
            $draft = $mapper->extractFromText("Invoice no.: INV-008\nAmount due ".$invalid);
            $this->assertArrayNotHasKey('total', $draft);
        }
        $draft = $mapper->extractFromText("Invoice no.: INV-008\nAmount due USD 48.00\nInvoice total 48.00 EUR");
        $this->assertArrayNotHasKey('total', $draft);
        $this->assertArrayNotHasKey('currency', $draft);
    }

    #[Test]
    public function a_printed_total_on_a_continuation_cannot_override_the_invoice_currency(): void
    {
        $identity = "Invoice no.: INV-008\nSupplier: Example Ltd.";
        $pages = [
            $identity."\nInvoice date: 2028-03-01\nDue date: 2028-03-10\nCurrency: EUR",
            $identity."\nAmount due 48.00",
            $identity."\nTotal USD 48.00",
        ];
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText(implode("\f", $pages));
        $this->assertArrayNotHasKey('total', $draft);
        $this->assertArrayNotHasKey('currency', $draft);
    }

    #[Test]
    public function upper_case_total_due_is_a_single_payable_label(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Invoice no.: INV-008\nTOTAL DUE 48.00 EUR");
        $this->assertSame(48.0, $draft['total'] ?? null);
    }

    #[Test]
    public function tax_totals_do_not_override_the_payable_amount(): void
    {
        $mapper = new BusinessExpensePdfTextImportService;
        foreach (['TOTAL VAT', 'TOTAL TAX', 'TOTAL GST', 'TOTAL DPH', 'TOTAL IVA', 'TOTAL TVA'] as $label) {
            $draft = $mapper->extractFromText("Invoice no.: INV-008\n{$label} 8.00 EUR\nTotal EUR 48.00\nAmount due 48.00 EUR");
            $this->assertSame(48.0, $draft['total'] ?? null, $label);
        }
    }

    #[Test]
    public function vat_invoice_totals_respect_currency_declarations_and_conflicting_balances(): void
    {
        $mapper = new BusinessExpensePdfTextImportService;
        $text = "VAT Invoice Number: VAT-0042\nSynthetic service\tUSD 50.00\nTOTAL AMOUNT\tEUR 48.00";
        $draft = $mapper->extractFromText($text."\nCurrency: EUR\nAmount due 48.00 EUR");
        $this->assertSame(48.0, $draft['total'] ?? null);
        $this->assertSame('EUR', $draft['currency'] ?? null);

        $draft = $mapper->extractFromText($text."\nCurrency: USD");
        $this->assertArrayNotHasKey('total', $draft);
        $this->assertArrayNotHasKey('currency', $draft);
        $draft = $mapper->extractFromText($text."\nAmount due 28.00 EUR");
        $this->assertArrayNotHasKey('total', $draft);
        $this->assertTrue($draft['payment_review_required']);
        $draft = $mapper->extractFromText($text."\nAmount due 48.00 USD");
        $this->assertArrayNotHasKey('total', $draft);
        $this->assertArrayNotHasKey('currency', $draft);
    }

    #[Test]
    public function a_dash_separated_payable_field_is_compared_with_the_gross_total(): void
    {
        $mapper = new BusinessExpensePdfTextImportService;
        $header = "Invoice no.: I-01\nTOTAL AMOUNT EUR 48\n";
        $draft = $mapper->extractFromText($header.'Payment summary - Amount due: EUR 28');
        $this->assertArrayNotHasKey('total', $draft);
        $this->assertTrue($draft['payment_review_required']);

        $draft = $mapper->extractFromText("Invoice no.: I-01\nPayment summary \u{2013} Amount due: EUR 12.00");
        $this->assertSame(12.0, $draft['total'] ?? null);
        $this->assertSame('EUR', $draft['currency'] ?? null);
    }

    #[Test]
    public function terms_referring_to_the_amount_due_preserve_the_payable_amount(): void
    {
        $mapper = new BusinessExpensePdfTextImportService;
        foreach ([
            'Terms: see amount due',
            "Terms: see amount due\nPayment by transfer.",
            'Terms: see amount due:',
            'Terms - see amount due: EUR 28',
            "Terms: see amount due:\nPayment by transfer.",
        ] as $terms) {
            $draft = $mapper->extractFromText("Invoice no.: I-01\nAmount due: EUR 48\n".$terms);
            $this->assertSame(48.0, $draft['total'] ?? null);
            $this->assertSame('EUR', $draft['currency'] ?? null);
        }
    }

    #[Test]
    public function an_empty_inline_payable_field_with_a_colon_withholds_payment_fields(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText(
            "Invoice no.: I-01\nTotal amount EUR 48\nSummary: Amount due:"
        );
        $this->assertSame('I-01', $draft['external_number']);
        $this->assertArrayNotHasKey('total', $draft);
        $this->assertArrayNotHasKey('currency', $draft);
    }

    #[Test]
    public function qualified_total_amount_labels_preserve_the_payable_amount(): void
    {
        $mapper = new BusinessExpensePdfTextImportService;
        foreach (['TOTAL AMOUNT 12.00 EUR', 'TOTAL AMOUNT DUE EUR 12.00', 'Summary: Amount due EUR 12.00', "Summary: Amount due:\nEUR 12.00", "TOTAL AMOUNT VAT 2.00 EUR\nAmount due EUR 12.00"] as $summary) {
            $draft = $mapper->extractFromText("VAT Invoice Number: VAT-0042\n".$summary);
            $this->assertSame(12.0, $draft['total'] ?? null, $summary);
            $this->assertSame('EUR', $draft['currency'] ?? null, $summary);
        }
    }

    #[Test]
    public function an_unmarked_total_with_mixed_item_currencies_has_no_currency(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText(
            "VAT Invoice Number: VAT-0042\nSynthetic goods\tUSD 25.00\nSynthetic service\tEUR 20.00\nTOTAL AMOUNT\t48.00"
        );
        $this->assertArrayNotHasKey('currency', $draft);
    }

    #[Test]
    public function item_and_tax_amounts_are_not_invoice_totals(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText(
            "VAT Invoice\nVAT Invoice Number: VAT-0042\nItem total amount EUR 8.00\nTOTAL VAT\tEUR 8.00"
        );
        $this->assertSame('VAT-0042', $draft['external_number']);
        $this->assertArrayNotHasKey('total', $draft);
    }

    #[Test]
    public function a_credit_note_keeps_a_negative_total_amount(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Credit note no.: CR-0042\nTOTAL AMOUNT\tEUR 48.00");
        $this->assertSame(-48.0, $draft['total'] ?? null);
        $this->assertTrue($draft['payment_review_required']);
    }

    #[Test]
    public function explicitly_declared_and_payable_currencies_must_agree(): void
    {
        $mapper = new BusinessExpensePdfTextImportService;
        foreach (['', "\nTotal USD 48.00"] as $printedTotal) {
            $draft = $mapper->extractFromText("Invoice no.: INV-008\nCurrency: EUR\nAmount due USD 48.00".$printedTotal);
            $this->assertArrayNotHasKey('total', $draft);
            $this->assertArrayNotHasKey('currency', $draft);
        }
        $draft = $mapper->extractFromText("Invoice no.: INV-008\nCurrency: USD\nCurrency: EUR\nAmount due 48.00 EUR");
        $this->assertArrayNotHasKey('total', $draft);
        $draft = $mapper->extractFromText("Invoice no.: INV-008\nCurrency: EUR\nTotal EUR 48.00\nAmount due 48.00 EUR");
        $this->assertSame(48.0, $draft['total'] ?? null);
        $this->assertSame('EUR', $draft['currency']);
    }

    #[Test]
    public function a_numberless_invoice_with_only_a_currency_conflict_is_rejected(): void
    {
        $mapper = new BusinessExpensePdfTextImportService;
        $text = "Invoice\nCurrency: EUR\nAmount due 48.00 USD";
        $this->assertFalse($mapper->hasExtractableFields($text));
        $this->expectException(ValidationException::class);
        $mapper->extractFromText($text);
    }

    #[Test]
    public function a_total_conflict_alone_produces_a_reviewable_draft(): void
    {
        $mapper = new BusinessExpensePdfTextImportService;
        $text = "Invoice\nTotal 48.00 EUR\nAmount due 28.00 EUR";
        $this->assertTrue($mapper->hasExtractableFields($text));
        $draft = $mapper->extractFromText($text);
        $this->assertTrue($draft['payment_review_required']);
        $this->assertSame('EUR', $draft['currency']);
        $this->assertArrayNotHasKey('total', $draft);
        $withoutCurrency = "Invoice\nTotal 48.00\nAmount due 28.00";
        $this->assertTrue($mapper->hasExtractableFields($withoutCurrency));
        $draft = $mapper->extractFromText($withoutCurrency);
        $this->assertTrue($draft['payment_review_required']);
        $this->assertArrayNotHasKey('total', $draft);
        $this->assertArrayNotHasKey('currency', $draft);
        $this->assertFalse($mapper->hasExtractableFields("Invoice\nCurrency: EUR"));
        $this->assertFalse($mapper->hasExtractableFields("Invoice\nTotal €48.xx\nAmount due 28.00 EUR"));
    }

    /** @return array<string, array{string, float}> */
    public static function amounts(): array
    {
        return [
            'comma' => ['1234,56', 1234.56],
            'dot' => ['1234.56', 1234.56],
            'space grouped' => ['1 234,56', 1234.56],
            'dot grouped' => ['1.234,56', 1234.56],
            'comma grouped' => ['1,234.56', 1234.56],
            'negative' => ['-12,50', -12.5],
            'credit' => ['12,50', 12.5],
        ];
    }

    #[Test]
    #[DataProvider('amounts')]
    public function parses_exact_supported_amount_formats(string $amount, float $expected): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Invoice no.: INV-001\nTotal due: {$amount} EUR");
        $this->assertSame($expected, $draft['total']);
    }

    #[Test]
    public function credit_notes_keep_a_negative_total_and_payment_review(): void
    {
        foreach (['12.50', '-12.50'] as $amount) {
            $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Credit note no.: CR-001\nTotal due: {$amount} EUR");
            $this->assertSame(-12.5, $draft['total']);
            $this->assertTrue($draft['payment_review_required']);
        }
    }

    #[Test]
    public function a_body_reference_to_a_credit_note_does_not_change_the_invoice_sign(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText($this->invoice('This invoice is not a credit note.'));
        $this->assertSame(1234.5, $draft['total']);
    }

    /** @return array<string, array{string, ?float}> */
    public static function documentHeaders(): array
    {
        return [
            'invoice with a separate credit reference' => ["Invoice no.: INV-001\nCredit note: CR-001", 12.5],
            'credit reference before the invoice header' => ["Credit note: CR-001\nInvoice no.: INV-001", 12.5],
            'conflicting numbered headers' => ["Invoice no.: INV-001\nCredit note no.: CR-001", null],
            'conflicting bare headers' => ["Invoice\nCredit note", null],
            'no document header' => ['Invoice date: 2026-11-01', null],
            'standalone English credit header' => ['Credit note', -12.5],
            'standalone VAT invoice header' => ['VAT Invoice', 12.5],
            'standalone Slovak credit header' => ['Dobropis č.: CR-001', -12.5],
            'standalone Czech invoice header' => ['Číslo faktury: INV-001', 12.5],
        ];
    }

    #[Test]
    #[DataProvider('documentHeaders')]
    public function positive_total_sign_uses_only_unambiguous_document_headers(string $header, ?float $expected): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("{$header}\nDue date: 2026-11-15\nTotal due: 12.50 EUR");
        if ($expected === null) {
            $this->assertArrayNotHasKey('total', $draft);
        } else {
            $this->assertSame($expected, $draft['total']);
        }
        $this->assertTrue($draft['payment_review_required']);
    }

    #[Test]
    public function already_negative_totals_keep_their_sign_despite_ambiguous_document_headers(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Invoice no.: INV-001\nCredit note no.: CR-001\nTotal due: -12.50 EUR");
        $this->assertSame(-12.5, $draft['total']);
    }

    #[Test]
    public function explicit_paid_or_deposit_evidence_becomes_existing_review_vetoes(): void
    {
        $service = new BusinessExpensePdfTextImportService;
        foreach (['Uhradené: 10,00 EUR', 'Prijatá záloha: 10,00 EUR', 'Uhradená záloha: 10,00 EUR',
            'Zaplatená záloha: 10,00 EUR', 'Uhradená suma: 10,00 EUR', 'Paid: 10.00 EUR', 'Amount paid: unknown'] as $evidence) {
            $draft = $service->extractFromText($this->invoice($evidence));
            $this->assertStringContainsString('Payment amount: ', $draft['internal_note']);
            $this->assertTrue(ExpensePaymentReview::hasPaymentEvidence($draft['internal_note']));
        }
        $draft = $service->extractFromText($this->invoice('Payment date: 2026-11-01'));
        $this->assertStringContainsString('Payment date: 2026-11-01', $draft['internal_note']);
    }

    #[Test]
    public function zero_paid_amount_is_not_reclassified_as_concrete_payment(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText($this->invoice('Amount paid: 0.00 EUR'));
        $this->assertFalse(ExpensePaymentReview::hasPaymentEvidence($draft['internal_note']));
        $this->assertTrue($draft['payment_review_required']);
        foreach (['Neuhradené: 10.00 EUR', 'This invoice is not paid.'] as $line) {
            $draft = (new BusinessExpensePdfTextImportService)->extractFromText($this->invoice($line));
            $this->assertFalse(ExpensePaymentReview::hasPaymentEvidence($draft['internal_note']));
        }
    }

    #[Test]
    public function unrecognized_text_and_currency_only_documents_offer_no_extraction(): void
    {
        $service = new BusinessExpensePdfTextImportService;
        foreach (['', 'An ordinary text document with 12.50 EUR.', 'Invoice with EUR and IBAN: SK6807200002891987426353'] as $text) {
            $this->assertFalse($service->hasExtractableFields($text));
        }
        $this->expectException(ValidationException::class);
        $service->extractFromText('');
    }

    #[Test]
    public function raw_document_text_is_never_copied_to_the_internal_note(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText($this->invoice('Synthetic private line which is not a recognized field.'));
        $this->assertStringNotContainsString('Synthetic private line', $draft['internal_note']);
        $this->assertStringNotContainsString('Synthetic supplier', $draft['internal_note']);
    }

    #[Test]
    public function oversized_text_is_rejected_with_a_static_error(): void
    {
        $this->expectException(ValidationException::class);
        (new BusinessExpensePdfTextImportService)->extractFromText(str_repeat('x', 200001));
    }
}
