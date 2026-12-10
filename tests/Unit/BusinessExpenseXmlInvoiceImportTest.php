<?php

namespace Tests\Unit;

use App\Services\Invoicing\BusinessExpenseFacturXImportService;
use App\Services\Invoicing\BusinessExpenseXmlInvoiceImportService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SyntheticFacturX;
use Tests\Support\SyntheticUbl;
use Tests\TestCase;

class BusinessExpenseXmlInvoiceImportTest extends TestCase
{
    /** @return array<string, mixed>|null */
    private function read(string $xml): ?array
    {
        return (new BusinessExpenseXmlInvoiceImportService(new BusinessExpenseFacturXImportService))->draft($xml);
    }

    /**
     * @param  array<string, string>  $parts
     * @return array<string, mixed>|null
     */
    private function ubl(array $parts = [], string $root = 'Invoice'): ?array
    {
        return $this->read(SyntheticUbl::xml($parts, $root));
    }

    #[Test]
    public function maps_the_header_of_a_ubl_invoice(): void
    {
        $draft = $this->ubl();
        $this->assertSame('einvoice', $draft['source']);
        $this->assertSame('Synthetic Software s.r.o.', $draft['supplier_name']);
        $this->assertSame('Synthetic Software s.r.o.', $draft['title']);
        $this->assertSame('UBL-2026-0007', $draft['external_number']);
        $this->assertSame('2026-11-03', $draft['issue_date']);
        $this->assertSame('2026-11-03', $draft['delivery_date']);
        $this->assertSame('2026-11-17', $draft['due_date']);
        $this->assertSame(120.0, $draft['total']);
        $this->assertSame('EUR', $draft['currency']);
        $this->assertSame('2026000007', $draft['variable_symbol']);
        $this->assertNull($draft['constant_symbol']);
        $this->assertNull($draft['specific_symbol']);
        $this->assertSame(SyntheticUbl::IBAN, $draft['supplier_iban']);
        $this->assertStringContainsString('Imported from e-invoice XML', $draft['internal_note']);
        $this->assertStringContainsString('Supplier bank account: '.SyntheticUbl::IBAN, $draft['internal_note']);
        $this->assertArrayNotHasKey('mark_paid', $draft);
    }

    #[Test]
    public function maps_a_standalone_cross_industry_invoice_like_an_attached_one(): void
    {
        $attached = (new BusinessExpenseFacturXImportService)->extract([SyntheticFacturX::xml()]);
        $draft = $this->read(SyntheticFacturX::xml());
        $this->assertSame('einvoice', $draft['source']);
        $this->assertStringContainsString('Imported from e-invoice XML', $draft['internal_note']);
        $this->assertStringNotContainsString('Factur-X', $draft['internal_note']);
        unset($attached['source'], $attached['internal_note'], $draft['source'], $draft['internal_note']);
        $this->assertSame($attached, $draft);
    }

    #[Test]
    public function payment_details_always_need_confirmation(): void
    {
        $this->assertTrue($this->ubl()['payment_review_required']);
        $this->assertTrue($this->ubl(['means' => SyntheticUbl::means('48')])['payment_review_required']);
        $this->assertTrue($this->read(SyntheticFacturX::xml())['payment_review_required']);
    }

    #[Test]
    public function elements_are_named_by_their_namespace_not_by_a_prefix(): void
    {
        $draft = $this->read(SyntheticUbl::xml([], 'Invoice', 'b,a'));
        $this->assertSame('UBL-2026-0007', $draft['external_number']);
        $this->assertSame(SyntheticUbl::IBAN, $draft['supplier_iban']);
        // A document may give the prefixes of the paths to the other namespace.
        $this->assertSame($this->ubl(), $this->read(SyntheticUbl::xml([], 'Invoice', 'cac,cbc')));
        $swapped = strtr(SyntheticFacturX::xml(), ['xmlns:ram=' => 'xmlns:udt=', 'xmlns:udt=' => 'xmlns:ram=', 'ram:' => 'udt:', 'udt:' => 'ram:']);
        $this->assertSame($this->read(SyntheticFacturX::xml()), $this->read($swapped));
        $this->assertSame('FX-2026-0042', $this->read($swapped)['external_number']);
    }

    #[Test]
    public function the_supplier_is_the_legal_name_and_the_trading_name_only_without_one(): void
    {
        $this->assertSame('Synthetic Trade', $this->ubl(['seller' => '<cac:PartyName><cbc:Name>Synthetic Trade</cbc:Name></cac:PartyName>'])['supplier_name']);
        // The buyer in the fixture is never taken for the supplier.
        $this->assertNull($this->ubl(['seller' => '']));
    }

    #[Test]
    public function the_delivery_date_prefers_the_tax_point_then_the_delivery_then_the_end_of_the_billed_period(): void
    {
        $period = '<cac:InvoicePeriod><cbc:StartDate>2026-10-01</cbc:StartDate><cbc:EndDate>2026-10-31</cbc:EndDate></cac:InvoicePeriod>';
        $delivery = '<cac:Delivery><cbc:ActualDeliveryDate>2026-10-28</cbc:ActualDeliveryDate></cac:Delivery>';
        $taxpoint = '<cbc:TaxPointDate>2026-10-30</cbc:TaxPointDate>';
        // The period of the line in the fixture is never taken for the period of the invoice.
        $this->assertSame('2026-10-31', $this->ubl(['period' => $period])['delivery_date']);
        $this->assertSame('2026-10-28', $this->ubl(['period' => $period, 'delivery' => $delivery])['delivery_date']);
        $this->assertSame('2026-10-30', $this->ubl(['period' => $period, 'delivery' => $delivery, 'taxpoint' => $taxpoint])['delivery_date']);
    }

    #[Test]
    public function dates_are_calendar_dates_with_an_optional_time_zone(): void
    {
        $this->assertSame('2026-11-03', $this->ubl(['issued' => '2026-11-03+01:00'])['issue_date']);
        $this->assertSame('2026-11-03', $this->ubl(['issued' => '2026-11-03Z'])['issue_date']);
        $this->assertNull($this->ubl(['issued' => '2026-02-30']));
        $this->assertNull($this->ubl(['issued' => '03.11.2026']));
        $this->assertNull($this->ubl(['due' => '<cbc:DueDate>soon</cbc:DueDate>'])['due_date']);
    }

    #[Test]
    public function the_due_date_of_a_document_without_one_comes_from_its_only_payment_means(): void
    {
        $means = SyntheticUbl::means('30', SyntheticUbl::IBAN, '2026000007', '<cbc:PaymentDueDate>2026-11-20</cbc:PaymentDueDate>');
        $this->assertSame('2026-11-20', $this->ubl(['due' => '', 'means' => $means])['due_date']);
        $this->assertSame('2026-11-17', $this->ubl(['means' => $means])['due_date']);
        $this->assertNull($this->ubl(['due' => ''])['due_date']);
        // One date among several payment means does not say when the document is due.
        $this->assertNull($this->ubl(['due' => '', 'means' => $means.SyntheticUbl::means('30', SyntheticUbl::IBAN)])['due_date']);
    }

    /** @return array<string, array{array<string, string>}> */
    public static function withheldAccounts(): array
    {
        return [
            'cheque' => [['means' => SyntheticUbl::means('20', SyntheticUbl::IBAN)]],
            'two payment means' => [['means' => SyntheticUbl::means('30', SyntheticUbl::IBAN).SyntheticUbl::means('30', SyntheticUbl::IBAN)]],
            'separate payee' => [['payee' => '<cac:PayeeParty><cac:PartyName><cbc:Name>Synthetic Factoring a.s.</cbc:Name></cac:PartyName></cac:PayeeParty>']],
            'prepaid amount' => [['total' => SyntheticUbl::total('120.00', '20.00', '100.00')]],
            'unreadable prepaid amount' => [['total' => SyntheticUbl::total('120.00', '120.00', 'none')]],
            'invalid account' => [['means' => SyntheticUbl::means('30', 'DE00370400440532013000')]],
            'no account' => [['means' => SyntheticUbl::means('30')]],
        ];
    }

    /** @param array<string, string> $parts */
    #[Test]
    #[DataProvider('withheldAccounts')]
    public function the_account_is_offered_only_for_a_plain_transfer_to_the_seller(array $parts): void
    {
        $draft = $this->ubl($parts);
        $this->assertNull($draft['supplier_iban']);
        $this->assertStringNotContainsString('Supplier bank account', $draft['internal_note']);
        $this->assertSame('UBL-2026-0007', $draft['external_number']);
    }

    #[Test]
    public function the_account_name_in_the_file_is_not_compared_with_the_supplier(): void
    {
        // Only a separate payee withholds the account; the buyer confirms the recipient in payment review.
        $means = str_replace('<cac:PayeeFinancialAccount>', '<cac:PayeeFinancialAccount><cbc:Name>Synthetic other holder</cbc:Name>', SyntheticUbl::means('30', SyntheticUbl::IBAN));
        $draft = $this->ubl(['means' => $means]);
        $this->assertSame(SyntheticUbl::IBAN, $draft['supplier_iban']);
        $this->assertTrue($draft['payment_review_required']);
    }

    #[Test]
    public function a_zero_prepaid_amount_does_not_withhold_the_account(): void
    {
        $this->assertSame(SyntheticUbl::IBAN, $this->ubl(['total' => SyntheticUbl::total('120.00', '120.00', '0.00')])['supplier_iban']);
    }

    #[Test]
    public function only_a_short_numeric_payment_reference_becomes_the_variable_symbol(): void
    {
        $symbol = fn (?string $reference): ?string => $this->ubl(['means' => SyntheticUbl::means('30', SyntheticUbl::IBAN, $reference)])['variable_symbol'];
        $this->assertSame('2026000007', $symbol('/VS2026000007'));
        $this->assertNull($symbol('RF18539007547034'));
        $this->assertNull($symbol('12345678901'));
        $this->assertNull($symbol('/VS1/SS2'));
        $this->assertNull($symbol(null));
        $two = SyntheticUbl::means('30', SyntheticUbl::IBAN, '1').SyntheticUbl::means('58', SyntheticUbl::IBAN, '1');
        $this->assertNull($this->ubl(['means' => $two])['variable_symbol']);
    }

    #[Test]
    public function the_total_is_the_amount_to_pay_or_the_invoice_total_once_nothing_is_due(): void
    {
        $this->assertSame(20.0, $this->ubl(['total' => SyntheticUbl::total('120.00', '20.00', '100.00')])['total']);
        $this->assertSame(120.0, $this->ubl(['total' => SyntheticUbl::total('120.00', '0.00', '120.00')])['total']);
        $this->assertSame(120.0, $this->ubl(['total' => SyntheticUbl::total('120.00', null)])['total']);
        // Plain UBL requires only the amount to pay.
        $this->assertSame(120.0, $this->ubl(['total' => SyntheticUbl::total(null, '120.00')])['total']);
    }

    #[Test]
    public function a_credit_note_is_a_negative_expense_without_an_account(): void
    {
        foreach ([$this->ubl([], 'CreditNote'), $this->ubl(['type' => '<cbc:InvoiceTypeCode>381</cbc:InvoiceTypeCode>'])] as $draft) {
            $this->assertSame(-120.0, $draft['total']);
            $this->assertNull($draft['supplier_iban']);
            $this->assertTrue($draft['payment_review_required']);
        }
        // A settled credit note keeps its amount.
        $this->assertSame(-120.0, $this->ubl(['total' => SyntheticUbl::total('120.00', '0.00', '120.00')], 'CreditNote')['total']);
        // The source sign is negated, not forced: a negative original shows up as a positive expense to check.
        $this->assertSame(120.0, $this->ubl(['total' => SyntheticUbl::total('-120.00', '-120.00')], 'CreditNote')['total']);
    }

    #[Test]
    public function a_ubl_invoice_without_a_type_code_is_an_invoice(): void
    {
        $this->assertSame(120.0, $this->ubl(['type' => ''])['total']);
    }

    /** @return array<string, array{array<string, string>}> */
    public static function unreadableInvoices(): array
    {
        return [
            'pro forma type' => [['type' => '<cbc:InvoiceTypeCode>325</cbc:InvoiceTypeCode>']],
            'repeated type' => [['type' => '<cbc:InvoiceTypeCode>380</cbc:InvoiceTypeCode><cbc:InvoiceTypeCode>381</cbc:InvoiceTypeCode>']],
            'no number' => [['number' => '']],
            'long number' => [['number' => str_repeat('9', 65)]],
            'no issue date' => [['issued' => '']],
            'no currency' => [['currency' => '']],
            'invalid currency' => [['currency' => '<cbc:DocumentCurrencyCode>euro</cbc:DocumentCurrencyCode>']],
            'no total' => [['total' => '']],
            'unreadable total' => [['total' => SyntheticUbl::total('1,20', '1,20')]],
            'total in another currency' => [['total' => SyntheticUbl::total('120.00', '120.00', null, 'CZK')]],
            'supplier with a line break' => [['seller' => "<cac:PartyLegalEntity><cbc:RegistrationName>Synthetic\nSoftware</cbc:RegistrationName></cac:PartyLegalEntity>"]],
        ];
    }

    /** @param array<string, string> $parts */
    #[Test]
    #[DataProvider('unreadableInvoices')]
    public function an_invoice_without_a_mandatory_field_is_not_read_in_part(array $parts): void
    {
        $this->assertNull($this->ubl($parts));
    }

    #[Test]
    public function other_xml_and_malformed_or_entity_carrying_xml_is_not_an_invoice(): void
    {
        $xml = SyntheticUbl::xml();
        $this->assertNull($this->read(''));
        $this->assertNull($this->read('synthetic text'));
        $this->assertNull($this->read(substr($xml, 0, -10)));
        $this->assertNull($this->read(str_replace('<Invoice ', '<!DOCTYPE Invoice [<!ENTITY e "x">]><Invoice ', $xml)));
        // The right element names in another namespace, and another document of the same family.
        $this->assertNull($this->read(str_replace('xsd:Invoice-2', 'xsd:Order-2', $xml)));
        $this->assertNull($this->read(str_replace(['<Invoice ', '</Invoice>', 'xsd:Invoice-2'], ['<Order ', '</Order>', 'xsd:Order-2'], $xml)));
        $this->assertNull($this->read('<?xml version="1.0"?><Invoice xmlns="http://isdoc.cz/namespace/2013" version="6.0.2"><ID>1</ID></Invoice>'));
        $this->assertNull($this->read(SyntheticFacturX::xml(['number' => ''])));
    }
}
