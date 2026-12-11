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

    /** @return array<string, array{string, bool}> */
    public static function currencyEvidence(): array
    {
        return [
            'one currency is told' => ["Invoice no.: INV-008\nTotal due: 48.00 EUR", false],
            'no currency is printed' => ["Invoice no.: INV-008\nTotal due: 48.00", false],
            'no currency and no total are printed' => ["Invoice no.: INV-008\nDue date: 2026-11-15", false],
            'two currencies are printed' => ["Invoice no.: INV-008\nCurrency: EUR\nAmount due USD 48.00", true],
            'mixed item currencies' => ["Invoice no.: INV-008\nSynthetic goods\tUSD 25.00\nSynthetic service\tEUR 20.00\nTOTAL AMOUNT\t48.00", true],
            'an unknown declared currency' => ["Invoice no.: INV-008\nCurrency: JPY\nTotal due: 48.00", true],
            'a dollar of another country' => ["Invoice no.: INV-008\nCanada\nTotal due: $48.00", true],
            'an unsupported code after an amount' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nSubtotal: 48.00 JPY", true],
            'an unsupported code before an amount' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nSynthetic goods\tJPY 4800", true],
            'an unsupported code after a negative amount' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nDiscount: -5.00 JPY", true],
            'an unsupported code in a total row' => ["Invoice no.: INV-008\nTotal due: 48.00 CAD", true],
            'a supported currency told beside an unsupported code' => ["Invoice no.: INV-008\nSynthetic goods\tJPY 4800\nTotal due: 48.00 EUR", false],
            'an unsupported code two spaces before an amount' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nSynthetic goods\tJPY  4800", true],
            'an unsupported code before a negative amount' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nSynthetic discount\tJPY -4800", true],
            'an unsupported code joined to an amount' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nSynthetic goods\tJPY4800", true],
            'an unsupported code two spaces after an amount' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nSynthetic goods\t4800  JPY", true],
            'an unsupported code before a price per period' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nSynthetic hosting\tCAD 10/month", true],
            'a document number that starts like a code' => ["Invoice no.: JPY4800\nDue date: 2026-11-15\nTotal due: 48.00", false],
            'such a document number beside the same amount' => ["Invoice no.: JPY4800\nDue date: 2026-11-15\nSynthetic goods\tJPY4800", true],
            'a code-like part inside a document number' => ["Invoice no.: INV-TOP2026\nDue date: 2026-11-15\nTotal due: 48.00", false],
            'a code-like start of another identifier' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nOrder: PHP2026-001\nTotal due: 48.00", false],
            'a code-like word without a number' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nALL SYNTHETIC GOODS\nTotal due: 48.00", false],
            'a code-like end of an identifier' => ["Invoice no.: INV-2026TOP\nDue date: 2026-11-15\nTotal due: 48.00", false],
            'a goods row under an empty document number' => ["Invoice no.:\nSynthetic goods JPY 4800\nDue date: 2026-11-15", true],
            'a document number on the next row' => ["Invoice no.:\nJPY4800\nDue date: 2026-11-15\nTotal due: 48.00", false],
            'a document number before a page counter' => ["Invoice no.: JPY4800 strana 1/2\nDue date: 2026-11-15\nTotal due: 48.00", false],
            'a code-like start of an identifier with a slash' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nOrder: PHP2026/001\nTotal due: 48.00", false],
            'an unsupported code a wide column gap after an amount' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nSynthetic goods\t4800".str_repeat(' ', 41).'JPY', true],
            'an unsupported code a wide column gap before an amount' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nSynthetic goods\tJPY".str_repeat(' ', 41).'4800', true],
            'an unsupported code after many wide column gaps' => ["Invoice no.: INV-008\nDue date: 2026-11-15\n".str_repeat('1'.str_repeat(' ', 60), 3000)."x\nSynthetic goods\tJPY 4800", true],
            'an unsupported code after a long row of numbers' => ["Invoice no.: INV-008\nDue date: 2026-11-15\n".str_repeat('1 ', 20000)."x\nSynthetic goods\tJPY 4800", true],
        ];
    }

    #[Test]
    #[DataProvider('currencyEvidence')]
    public function a_draft_without_a_currency_says_when_the_text_shows_one_that_could_not_be_told(string $text, bool $unresolved): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText($text);
        $this->assertSame($unresolved, $draft['currency_unresolved'] ?? false);
        if ($unresolved) {
            $this->assertArrayNotHasKey('currency', $draft);
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function totalEvidence(): array
    {
        return [
            'one total is told' => ["Invoice no.: INV-008\nTotal due: 48.00 EUR", false],
            'no total is printed' => ["Invoice no.: INV-008\nDue date: 2026-11-15", false],
            'two payable amounts disagree' => ["Invoice no.: INV-008\nTotal due: 48.00 EUR\nAmount due: 58.00 EUR", true],
            'a printed total disagrees with the amount due' => ["Invoice no.: INV-008\nCurrency: EUR\nTotal EUR 58.00\nAmount due 48.00 EUR", true],
            'two pages state different totals, so no payment summary is selected' => ["Invoice no.: INV-008\nIssue date: 2026-11-01\nTotal due: 48.00 EUR\n\f\nTotal due: 58.00 EUR", true],
            'a total row whose value is not an amount' => ["Invoice no.: INV-008\nTotal due: see the attached statement", true],
            'a bare total row whose value is not an amount' => ["Invoice no.: INV-008\nTotal: n/a", true],
            'a bare total row without a value' => ["Invoice no.: INV-008\nTotal:\nDue date: 2026-11-15", true],
            'a qualified total row whose value is not an amount' => ["Invoice no.: INV-008\nTotal incl. VAT: n/a", true],
            'a total that counts items' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nTotal items: 2", false],
            'a total that counts under a longer label' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nTotal number of hours: 12", false],
            'a counted total with a count unit' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nTotal items: 2 pcs", false],
            'a counted total of ten digits' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nTotal items: 1000000000", true],
            'a counting label with a decimal value' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nTotal items: 120.50", true],
            'a counting label with a currency' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nTotal items: 120 EUR", true],
            'a counting label with an unreadable value' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nTotal items: n/a", true],
            'a counting label without a value' => ["Invoice no.: INV-008\nTotal items:\nDue date: 2026-11-15", true],
            'a whole number under a money label' => ["Invoice no.: INV-008\nDue date: 2026-11-15\nTotal incl. VAT: 120", true],
            'a counted total beside an unreadable money total' => ["Invoice no.: INV-008\nTotal items: 2\nTotal incl. VAT: n/a", true],
            'a word that only starts like a total label' => ["Invoice no.: INV-008\nTotally synthetic: yes", false],
            'a bare total row beside an unreadable qualified one' => ["Invoice no.: INV-008\nTotal 48.00 EUR\nTotal incl. VAT: n/a", true],
            'the document type does not tell the sign' => ["Invoice no.: INV-008\nCredit note no.: CR-001\nDue date: 2026-11-15\nTotal due: 48.00 EUR", true],
        ];
    }

    #[Test]
    #[DataProvider('totalEvidence')]
    public function a_draft_without_a_total_says_when_the_text_states_one_that_was_withheld(string $text, bool $unresolved): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText($text);
        $this->assertSame($unresolved, $draft['total_unresolved'] ?? false);
        if ($unresolved) {
            $this->assertArrayNotHasKey('total', $draft);
        }
        if (str_contains($text, "\f")) {
            // The header page still identifies an invoice, so only the mark keeps a payment code from supplying the total.
            $this->assertSame('invoice', $draft['document_type'] ?? null);
        }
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
    #[DataProvider('documentHeaders')]
    public function the_draft_names_the_document_type_only_when_the_headers_are_unambiguous(string $header, ?float $expected): void
    {
        $type = $expected === null ? null : ($expected < 0 ? 'credit_note' : 'invoice');
        // The type does not depend on a readable total.
        foreach (["\nTotal due: 12.50 EUR", ''] as $total) {
            $draft = (new BusinessExpensePdfTextImportService)->extractFromText("{$header}\nDue date: 2026-11-15{$total}");
            $this->assertSame($type, $draft['document_type'] ?? null);
            $this->assertSame($type !== null, array_key_exists('document_type', $draft));
        }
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
    public function a_heading_with_the_document_number_and_symbol_marked_totals_are_read(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText(
            "UNPAID\nSynthetic Hosting LLC\n1 Synthetic Street\nVAT Number: EU100000000\nInvoice #100042\nInvoice Date: 03.11.2026\nDue Date: 10.11.2026\n"
            ."Invoiced To\nSynthetic Buyer LLC\nDescription\tTotal\nServer (10.11.2026 - 09.12.2026)\n$48.50\nSub Total $48.50\nCredit $0.00\nTotal $48.50\nBalance $48.50"
        );
        $this->assertSame('100042', $draft['external_number']);
        $this->assertSame('2026-11-03', $draft['issue_date']);
        $this->assertSame('2026-11-10', $draft['due_date']);
        $this->assertSame(48.50, $draft['total']);
        $this->assertSame('USD', $draft['currency']);
        // The seller has no role label. Its own tax registration before a differently named buyer marks an estimate.
        $this->assertSame('Synthetic Hosting LLC', $draft['supplier_name']);
        $this->assertSame('Synthetic Hosting LLC', $draft['title']);
        $this->assertTrue($draft['supplier_inferred']);
        $this->assertArrayNotHasKey('supplier_iban', $draft);
        $this->assertTrue($draft['payment_review_required']);
    }

    /** @return array<string, array{string, ?string}> */
    public static function unlabelledSellers(): array
    {
        $seller = "Synthetic Hosting LLC\n1 Synthetic Street\nVAT Number: EU100000000\n";

        return [
            'registration before a named buyer' => [$seller."Invoiced To\nSynthetic Buyer LLC", 'Synthetic Hosting LLC'],
            'registration several address rows below' => ["Synthetic Ireland, Limited\n6th Floor\nSynthetic Street\nDublin 4\nD04 0000\nIreland\nbilling@example.com\nIE VATIE1234567AB\nBill to\nSynthetic Person\nSK VATSK2020000000", 'Synthetic Ireland, Limited'],
            'Slovak registration' => ["Synthetic Dodávky, s.r.o.\nSynthetic 1, 010 01 Synthetic\nIČO: 12345678  IČ DPH: SK2020000000\nOdberateľ:\nSynthetic Shop s.r.o.", 'Synthetic Dodávky, s.r.o.'],
            'postal addressee without a registration above the seller' => ["Synthetic Shop s.r.o.\nSynthetic 2\n".$seller."Odberateľ:\nSynthetic Shop s.r.o.", 'Synthetic Hosting LLC'],
            'an account in the seller block is not attached' => [$seller."IBAN: SK6807200002891987426353\nBill to: Synthetic Buyer LLC", 'Synthetic Hosting LLC'],
            'no buyer label' => [$seller.'Synthetic Buyer LLC', null],
            'no registration' => ["Synthetic Hosting LLC\n1 Synthetic Street\nBill to: Synthetic Buyer LLC", null],
            'registration without a number' => ["Synthetic Hosting LLC\nIČ DPH:\nBill to: Synthetic Buyer LLC", null],
            'registration after too many rows' => ["Synthetic Hosting LLC\n1\n2\n3\n4\n5\n6\n7\n8\nVAT Number: EU100000000\nBill to: Synthetic Buyer LLC", null],
            'the company is the labelled buyer' => ["Synthetic Shop s.r.o.\nIČO: 12345678\nOdberateľ:\nSYNTHETIC SHOP s. r. o.", null],
            'two registered companies' => [$seller."Synthetic Other Ltd.\nVAT Number: EU200000000\nBill to: Synthetic Buyer LLC", null],
            'a registered bank' => ["Synthetic banka, a.s.\nIČO: 12345678\nBill to: Synthetic Buyer LLC", null],
            'company after the buyer label' => ["Bill to: Synthetic Person\nSynthetic Trading s.r.o.\nIČO: 12345678", null],
            'an unread seller label' => ["Supplier:\nInvoice\n".$seller.'Bill to: Synthetic Buyer LLC', null],
            'a sentence ending in a short word' => ["Ďakujeme, že ste sa\nIČO: 12345678\nBill to: Synthetic Buyer LLC", null],
            'a tax rate row' => ["Synthetic Hosting LLC\nVAT 20%: 12345.00\nBill to: Synthetic Buyer LLC", null],
            'a tax rate after the base' => ["Synthetic Hosting LLC\nVAT 61725 20 %\nBill to: Synthetic Buyer LLC", null],
            'a tax amount row' => ["Synthetic Hosting LLC\nVAT 12345,00\nBill to: Synthetic Buyer LLC", null],
            'a row with a colon' => ["Note: Synthetic Hosting LLC\nVAT Number: EU100000000\nBill to: Synthetic Buyer LLC", null],
        ];
    }

    #[Test]
    #[DataProvider('unlabelledSellers')]
    public function an_unlabelled_supplier_is_estimated_only_from_its_registration_before_a_named_buyer(string $parties, ?string $expected): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText($parties."\nInvoice no.: INV-001\nTotal due: 19.50 EUR");
        $this->assertSame($expected, $draft['supplier_name'] ?? null);
        $this->assertSame($expected, $draft['title'] ?? null);
        $this->assertSame($expected !== null, $draft['supplier_inferred'] ?? false);
        // An estimated supplier never brings a payment account with it.
        if ($expected !== null) {
            $this->assertArrayNotHasKey('supplier_iban', $draft);
        }
        $this->assertTrue($draft['payment_review_required']);
    }

    #[Test]
    public function a_labelled_supplier_is_not_marked_as_an_estimate(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText($this->invoice("Synthetic Other Ltd.\nVAT Number: EU200000000"));
        $this->assertSame('Synthetic supplier s.r.o.', $draft['supplier_name']);
        $this->assertSame('SK6807200002891987426353', $draft['supplier_iban']);
        $this->assertArrayNotHasKey('supplier_inferred', $draft);
    }

    /** @return array<string, array{string, ?string}> */
    public static function headingIdentifiers(): array
    {
        return [
            'Slovak heading' => ['Faktúra 20260103', '20260103'],
            'prefixed identifier' => ['Faktúra INV20260001', 'INV20260001'],
            'tax document heading' => ['FAKTÚRA - DAŇOVÝ DOKLAD  6612996*95*26*3*47833', '6612996*95*26*3*47833'],
            'hash before a lettered identifier' => ['Invoice #INV-2026-7', 'INV-2026-7'],
            'short joined identifier' => ['Invoice numberD28C59F8-0022', 'D28C59F8-0022'],
            'heading with a date' => ['Invoice 2026-12-04', null],
            'heading with a year' => ['Invoice 2026', null],
            'heading with a short number' => ['Invoice 12', null],
            'heading with a lower-case word' => ['Invoice overdue123', null],
            'heading inside a sentence' => ['See invoice 20260103', null],
            'heading with trailing prose' => ['Invoice 20260103 is overdue', null],
        ];
    }

    #[Test]
    #[DataProvider('headingIdentifiers')]
    public function a_bare_invoice_heading_supplies_only_an_unambiguous_identifier(string $heading, ?string $expected): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText($heading."\nDue date: 2026-12-11\nTotal due: 5.00 EUR");
        $this->assertSame($expected, $draft['external_number'] ?? null);
        // Without a recognized heading the document type, and so the sign of its total, stays unknown.
        $this->assertSame($expected === null ? null : 5.0, $draft['total'] ?? null);
    }

    #[Test]
    public function an_invoice_heading_inside_a_credit_document_is_a_reference(): void
    {
        $service = new BusinessExpensePdfTextImportService;
        $draft = $service->extractFromText("Credit note\nInvoice 12345\nTotal due: 50 EUR");
        $this->assertArrayNotHasKey('external_number', $draft);
        $this->assertSame(-50.0, $draft['total']);

        foreach (["Gutschrift\nRechnungsnummer: RE-2026-0042", "Opravný daňový doklad\nFaktúra č.: 2026001", "Storno faktúra\nFaktúra č.: 2026001"] as $header) {
            $draft = $service->extractFromText($header."\nTotal due: 50 EUR");
            $this->assertArrayNotHasKey('total', $draft, $header);
        }
        $draft = $service->extractFromText("Faktúra č.: 2026001\nStorno poplatok podľa podmienok\nTotal due: 50 EUR");
        $this->assertSame(50.0, $draft['total']);
    }

    #[Test]
    public function a_credit_heading_on_a_marked_annex_does_not_hide_the_invoice_heading_number(): void
    {
        $service = new BusinessExpensePdfTextImportService;
        foreach (["Annex 1\nCredit note\nCredit note no.: CN-7", "Príloha\nGutschrift"] as $annex) {
            $draft = $service->extractFromText("Invoice 20260042\nTotal due: 50 EUR\n\f\n".$annex);
            $this->assertSame('20260042', $draft['external_number'], $annex);
            $this->assertSame(50.0, $draft['total'], $annex);
        }
        // On a retained page the credit heading still makes the invoice heading a reference.
        $draft = $service->extractFromText("Invoice 20260042\nInvoice date: 2026-11-03\nTotal due: 50 EUR\n\f\nGutschrift\nSeite 2");
        $this->assertSame('2026-11-03', $draft['issue_date']);
        $this->assertArrayNotHasKey('external_number', $draft);
    }

    /** @return array<string, array{string, ?float, ?string}> */
    public static function bareTotals(): array
    {
        return [
            'single total' => ["Subtotal $80.00\nTotal VAT $16.00\nTotal $96.00", 96.0, 'USD'],
            'net total before a larger qualified total' => ["Total $80.00\nTax $16.00\nTotal incl. tax $96.00", null, 'USD'],
            'unreadable qualified total' => ["Total $80.00\nTotal incl. tax $96.00 approx.", null, 'USD'],
            'qualified total without a value' => ["Total $80.00\nTotal incl. tax:", null, 'USD'],
            'qualified total with words for a value' => ["Total $80.00\nTotal incl. tax: see the last page", null, 'USD'],
            'qualified total with its value on the next row' => ["Total $80.00\nTotal incl. tax:\n$96.00", null, 'USD'],
            'qualified total that agrees' => ["Total $96.00\nTotal incl. tax: $96.00", 96.0, 'USD'],
            'conflicting totals' => ["Total $80.00\nTotal $96.00", null, 'USD'],
            'qualified total takes priority' => ["Total $80.00\nAmount due $96.00", null, 'USD'],
            'pound sign' => ['Total £12.50', 12.5, 'GBP'],
            'euro after the amount' => ['Total 100,00 €', 100.0, 'EUR'],
            'same currency marked twice' => ['Total due: $96.00 USD', 96.0, 'USD'],
            'dollar in a document naming another dollar country' => ["Toronto, Canada\nTotal $96.00", 96.0, null],
            'prefixed dollar sign' => ['Total CA$96.00', null, null],
            'explicit United States dollar note' => ["Prices in US$\nTotal $96.00", 96.0, 'USD'],
        ];
    }

    #[Test]
    #[DataProvider('bareTotals')]
    public function a_bare_total_row_is_used_only_without_a_competing_total(string $summary, ?float $total, ?string $currency): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Invoice no.: 10001\n".$summary);
        $this->assertSame($total, $draft['total'] ?? null);
        $this->assertSame($currency, $draft['currency'] ?? null);
        $this->assertTrue($draft['payment_review_required']);
    }

    #[Test]
    public function a_fully_paid_invoice_keeps_its_printed_total_with_payment_evidence(): void
    {
        $service = new BusinessExpensePdfTextImportService;
        $header = "Invoice\nInvoice numberAB12CD34-0007\nDate of issue 5 December 2026\n";
        $draft = $service->extractFromText($header."Subtotal\t€180.00\nTotal\t€180.00\nAmount paid\t€180.00\nAmount due\t€0.00");
        $this->assertSame('2026-12-05', $draft['issue_date']);
        $this->assertSame(180.0, $draft['total']);
        $this->assertSame('EUR', $draft['currency']);
        $this->assertTrue(ExpensePaymentReview::hasPaymentEvidence($draft['internal_note']));

        $draft = $service->extractFromText("DODÁVATEĽ\nSynthetic seller s.r.o.\nFaktúra 20260103\nODBERATEĽ\nSynthetic buyer\nCelková suma\t23,08 EUR\nUhradené\t23,08 EUR\nSuma na úhradu\t0,00 EUR\nSUMA NA ÚHRADU\n0,00 EUR");
        $this->assertSame('20260103', $draft['external_number']);
        $this->assertSame('Synthetic seller s.r.o.', $draft['supplier_name']);
        $this->assertSame(23.08, $draft['total']);
        $this->assertTrue(ExpensePaymentReview::hasPaymentEvidence($draft['internal_note']));

        foreach ([
            'zero balance without a paid row' => "Total\t€180.00\nAmount due\t€0.00",
            'partial payment' => "Total\t€180.00\nAmount paid\t€80.00\nAmount due\t€100.00",
            'paid amount differs from the total' => "Total\t€180.00\nAmount paid\t€170.00\nAmount due\t€0.00",
            'conflicting paid rows' => "Total\t€180.00\nAmount paid\t€180.00\nPaid\t€90.00\nAmount due\t€0.00",
        ] as $case => $summary) {
            $this->assertArrayNotHasKey('total', $service->extractFromText($header.$summary), $case);
        }
    }

    #[Test]
    public function a_column_of_labels_is_paired_with_its_column_of_values(): void
    {
        $service = new BusinessExpensePdfTextImportService;
        $draft = $service->extractFromText(
            "Faktúra č.: 77\nPredávajúci:\nSynthetic seller, s.r.o.\nDátum vystavenia:\nDátum zdaniteľného plnenia:\nSpôsob platby:\nMena:\n 2026-10-29\n2026-10-26\nOnline\nEUR\n"
            ."Kupujúci: Synthetic buyer\nČiastka k úhrade EUR: 49.98"
        );
        $this->assertSame('Synthetic seller, s.r.o.', $draft['supplier_name']);
        $this->assertSame('2026-10-29', $draft['issue_date']);
        $this->assertSame('2026-10-26', $draft['delivery_date']);
        $this->assertSame(49.98, $draft['total']);
        $this->assertSame('EUR', $draft['currency']);

        $draft = $service->extractFromText("Faktúra č.: 77\nDátum vystavenia:\nDátum splatnosti:\n01.11.2026\n15.11.2026");
        $this->assertSame(['2026-11-01', '2026-11-15'], [$draft['issue_date'], $draft['due_date']]);
    }

    #[Test]
    public function an_unpaired_column_of_date_labels_supplies_no_dates(): void
    {
        $service = new BusinessExpensePdfTextImportService;
        // One value is missing, so no row can be attributed to a label.
        foreach ([
            "Dátum vystavenia:\nDátum dodania:\nDátum splatnosti:\n01.11.2026\n15.11.2026\nSynthetic note",
            "Dátum vystavenia:\nDátum splatnosti:\n15.11.2026\nSynthetic note",
        ] as $column) {
            $draft = $service->extractFromText("Faktúra č.: 77\n".$column);
            foreach (['issue_date', 'delivery_date', 'due_date'] as $field) {
                $this->assertArrayNotHasKey($field, $draft, $column);
            }
        }

        // An untyped label at the end of the column keeps the value printed below it.
        $draft = $service->extractFromText("Faktúra č.: 77\nOdberateľ:\nDátum vyhotovenia faktúry:\nDátum splatnosti:\nDodávateľ:\nSynthetic seller, s.r.o.\nč. 47\n935 05 Synthetic\n#2743");
        $this->assertSame('Synthetic seller, s.r.o.', $draft['supplier_name']);
        $this->assertArrayNotHasKey('issue_date', $draft);
        $this->assertArrayNotHasKey('due_date', $draft);
    }

    #[Test]
    public function a_due_date_before_the_issue_date_discards_both(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Faktúra č.: 77\nDátum vystavenia: 15.11.2026\nDátum dodania: 14.11.2026\nDátum splatnosti: 01.11.2026");
        $this->assertArrayNotHasKey('issue_date', $draft);
        $this->assertArrayNotHasKey('due_date', $draft);
        $this->assertSame('2026-11-14', $draft['delivery_date']);
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function otherLanguages(): array
    {
        return [
            'German' => ["Rechnung\nLieferant: Synthetic GmbH\nKunde: Synthetic Kunde\nRechnungsnummer: RE-2026-0042\nRechnungsdatum: 01.12.2026\nLeistungsdatum: 30.11.2026\nFällig am: 15.12.2026\nNettobetrag 100,00 EUR\nUSt 19 % 19,00 EUR\nGesamtbetrag 119,00 EUR",
                ['external_number' => 'RE-2026-0042', 'supplier_name' => 'Synthetic GmbH', 'issue_date' => '2026-12-01', 'delivery_date' => '2026-11-30', 'due_date' => '2026-12-15', 'total' => 119.0, 'currency' => 'EUR']],
            'Polish' => ["Faktura VAT nr FV/12/2026\nSprzedawca: Synthetic sp. z o.o.\nNabywca: Synthetic klient\nData wystawienia: 01.12.2026\nTermin płatności: 15.12.2026\nRazem do zapłaty: 123,00 PLN",
                ['external_number' => 'FV/12/2026', 'supplier_name' => 'Synthetic sp. z o.o.', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-15', 'total' => 123.0, 'currency' => 'PLN']],
            'Spanish with an ambiguous slash date' => ["Factura\nNúmero de factura: F-2026-17\nFecha de emisión: 01/12/2026\nFecha de vencimiento: 31/12/2026\nTotal a pagar: 121,00 EUR",
                ['external_number' => 'F-2026-17', 'issue_date' => null, 'due_date' => '2026-12-31', 'total' => 121.0, 'currency' => 'EUR']],
        ];
    }

    #[Test]
    #[DataProvider('otherLanguages')]
    public function supports_common_german_polish_and_spanish_labels(string $text, array $fields): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText($text);
        foreach ($fields as $field => $expected) {
            $this->assertSame($expected, $draft[$field] ?? null, $field);
        }
        $this->assertTrue($draft['payment_review_required']);
    }

    #[Test]
    public function an_ordinary_sentence_after_a_payable_word_is_not_an_unreadable_total(): void
    {
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText("Faktúra č.: 77\nCelkom k úhrade: 10,00 EUR\nK úhrade do 14 dní\nBalance due upon receipt");
        $this->assertSame(10.0, $draft['total']);
    }

    #[Test]
    public function layout_rules_cannot_merge_annex_rows_into_the_invoice(): void
    {
        $service = new BusinessExpensePdfTextImportService;
        $invoice = "Invoice\nIssue date: 2026-11-03\nTotal due: 50 EUR";
        // Pairing the annex marker with a value would hide the marker and keep the annex as a second dated page.
        $draft = $service->extractFromText($invoice."\n\f\nAnnex:\nDue date:\nsee the invoice\n2026-01-15");
        $this->assertSame($service->extractFromText($invoice), $draft);
        $this->assertSame('2026-11-03', $draft['issue_date']);
        $this->assertSame(50.0, $draft['total']);
    }

    #[Test]
    public function a_long_row_of_tax_words_is_processed_in_bounded_time(): void
    {
        $started = microtime(true);
        $draft = (new BusinessExpensePdfTextImportService)->extractFromText(
            "Synthetic Hosting LLC\n".str_repeat('VAT ', 40000)."\nBill to: Synthetic Buyer LLC\nInvoice no.: INV-001\nTotal due: 19.50 EUR");
        $this->assertLessThan(5.0, microtime(true) - $started);
        $this->assertArrayNotHasKey('supplier_name', $draft);
    }

    #[Test]
    public function many_label_like_rows_are_processed_in_bounded_time(): void
    {
        $started = microtime(true);
        $this->assertFalse((new BusinessExpensePdfTextImportService)->hasExtractableFields(str_repeat("ab:\n", 45000)));
        $this->assertLessThan(5.0, microtime(true) - $started);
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
