<?php

namespace Tests\Unit;

use App\Services\Invoicing\BusinessExpenseFacturXImportService;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SyntheticFacturX;
use Tests\TestCase;

class BusinessExpenseFacturXImportTest extends TestCase
{
    /**
     * @param  array<string, string>  $parts
     * @return array<string, mixed>
     */
    private function draft(array $parts = []): array
    {
        return (new BusinessExpenseFacturXImportService)->extract([SyntheticFacturX::xml($parts)]);
    }

    #[Test]
    public function maps_the_header_of_an_attached_invoice(): void
    {
        $draft = $this->draft();
        $this->assertSame('facturx', $draft['source']);
        $this->assertSame('Synthetic Hosting GmbH', $draft['supplier_name']);
        $this->assertSame('Synthetic Hosting GmbH', $draft['title']);
        $this->assertSame('FX-2026-0042', $draft['external_number']);
        $this->assertSame('2026-11-03', $draft['issue_date']);
        $this->assertSame('2026-11-03', $draft['delivery_date']);
        $this->assertSame('2026-11-17', $draft['due_date']);
        $this->assertSame(48.5, $draft['total']);
        $this->assertSame('EUR', $draft['currency']);
        $this->assertSame('2026000042', $draft['variable_symbol']);
        $this->assertSame('DE89370400440532013000', $draft['supplier_iban']);
        $this->assertStringContainsString('Supplier bank account: DE89370400440532013000', $draft['internal_note']);
        $this->assertArrayNotHasKey('mark_paid', $draft);
    }

    #[Test]
    public function payment_details_always_need_confirmation_against_the_printed_pages(): void
    {
        $this->assertTrue($this->draft()['payment_review_required']);
        $this->assertTrue($this->draft(['means' => SyntheticFacturX::means('48')])['payment_review_required']);
    }

    #[Test]
    public function the_delivery_date_prefers_the_delivery_event_then_the_end_of_the_billed_period(): void
    {
        $period = '<ram:BillingSpecifiedPeriod><ram:StartDateTime>'.SyntheticFacturX::date('20261001').'</ram:StartDateTime><ram:EndDateTime>'.SyntheticFacturX::date('20261031').'</ram:EndDateTime></ram:BillingSpecifiedPeriod>';
        $event = '<ram:ActualDeliverySupplyChainEvent><ram:OccurrenceDateTime>'.SyntheticFacturX::date('20261028').'</ram:OccurrenceDateTime></ram:ActualDeliverySupplyChainEvent>';
        // The period of the line item in the fixture is never taken for the period of the invoice.
        $this->assertSame('2026-10-31', $this->draft(['period' => $period])['delivery_date']);
        $this->assertSame('2026-10-28', $this->draft(['period' => $period, 'delivery' => $event])['delivery_date']);
    }

    /** @return array<string, array{array<string, string>}> */
    public static function withheldAccounts(): array
    {
        return [
            'card payment' => [['means' => SyntheticFacturX::means('54')]],
            'direct debit with an account' => [['means' => SyntheticFacturX::means('59', 'DE89370400440532013000')]],
            'two payment means' => [['means' => SyntheticFacturX::means('58', 'DE89370400440532013000').SyntheticFacturX::means('30', 'SK6807200002891987426353')]],
            'invalid check digits' => [['means' => SyntheticFacturX::means('58', 'DE89370400440532013001')]],
            'separate payee' => [['payee' => '<ram:PayeeTradeParty><ram:Name>Synthetic Factoring AG</ram:Name></ram:PayeeTradeParty>']],
            'partly prepaid' => [['summation' => SyntheticFacturX::summation('48.50', '28.50', '20.00')]],
            'empty prepaid amount' => [['summation' => SyntheticFacturX::summation('48.50', '48.50', '')]],
            'worded prepaid amount' => [['summation' => SyntheticFacturX::summation('48.50', '48.50', 'none')]],
            'repeated prepaid amount' => [['summation' => str_replace('<ram:TotalPrepaidAmount>', '<ram:TotalPrepaidAmount>0.00</ram:TotalPrepaidAmount><ram:TotalPrepaidAmount>', SyntheticFacturX::summation('48.50', '48.50', '20.00'))]],
            'credit note' => [['type' => '381']],
        ];
    }

    /** @param array<string, string> $parts */
    #[Test]
    #[DataProvider('withheldAccounts')]
    public function the_account_is_offered_only_for_a_plain_transfer_to_the_seller(array $parts): void
    {
        $draft = $this->draft($parts);
        $this->assertNull($draft['supplier_iban']);
        $this->assertStringNotContainsString('bank account', $draft['internal_note']);
        $this->assertSame('Synthetic Hosting GmbH', $draft['supplier_name']);
    }

    #[Test]
    public function a_zero_prepaid_amount_does_not_withhold_the_account(): void
    {
        $this->assertSame('DE89370400440532013000', $this->draft(['summation' => SyntheticFacturX::summation('48.50', '48.50', '0.00')])['supplier_iban']);
    }

    #[Test]
    public function only_a_short_numeric_payment_reference_becomes_the_variable_symbol(): void
    {
        $this->assertNull($this->draft(['reference' => '<ram:PaymentReference>RE-2026-42</ram:PaymentReference>'])['variable_symbol']);
        $this->assertNull($this->draft(['reference' => '<ram:PaymentReference>12345678901</ram:PaymentReference>'])['variable_symbol']);
        $this->assertNull($this->draft(['reference' => ''])['variable_symbol']);
        $this->assertNull($this->draft(['means' => ''])['variable_symbol']);
    }

    #[Test]
    public function the_total_is_the_amount_to_pay_or_the_invoice_total_once_nothing_is_due(): void
    {
        $this->assertSame(28.5, $this->draft(['summation' => SyntheticFacturX::summation('48.50', '28.50', '20.00')])['total']);
        $this->assertSame(48.5, $this->draft(['summation' => SyntheticFacturX::summation('48.50', '0.00', '48.50')])['total']);
        $this->assertSame(48.5, $this->draft(['summation' => SyntheticFacturX::summation('48.50', null)])['total']);
    }

    #[Test]
    public function a_credit_note_is_a_negative_expense(): void
    {
        $draft = $this->draft(['type' => '381']);
        $this->assertSame(-48.5, $draft['total']);
        $this->assertTrue($draft['payment_review_required']);
        // A refunded credit note has nothing due, and its amount is still the total of the document.
        $this->assertSame(-48.5, $this->draft(['type' => '381', 'summation' => SyntheticFacturX::summation('48.50', '0.00', '48.50')])['total']);
    }

    /** @return array<string, array{array<string, string>}> */
    public static function unreadableInvoices(): array
    {
        return [
            'self-billed invoice' => [['type' => '389']],
            'no number' => [['number' => '']],
            'number over the field limit' => [['number' => str_repeat('9', 65)]],
            'issue date in another format' => [['issued' => '<udt:DateTimeString format="610">202611</udt:DateTimeString>']],
            'impossible issue date' => [['issued' => SyntheticFacturX::date('20261341')]],
            'no seller name' => [['seller' => '<ram:ID>SELLER-1</ram:ID>']],
            'seller name with a line break' => [['seller' => "<ram:Name>Synthetic\nHosting</ram:Name>"]],
            'currency sign' => [['currency' => '€']],
            'worded total' => [['summation' => SyntheticFacturX::summation('about fifty', '48.50')]],
        ];
    }

    /** @param array<string, string> $parts */
    #[Test]
    #[DataProvider('unreadableInvoices')]
    public function an_invoice_without_a_mandatory_field_is_not_read_in_part(array $parts): void
    {
        $service = new BusinessExpenseFacturXImportService;
        $this->assertFalse($service->hasInvoice([SyntheticFacturX::xml($parts)]));
        $this->expectException(ValidationException::class);
        $service->extract([SyntheticFacturX::xml($parts)]);
    }

    #[Test]
    public function other_attachments_are_ignored_but_two_invoices_are_ambiguous(): void
    {
        $service = new BusinessExpenseFacturXImportService;
        $xml = SyntheticFacturX::xml();
        $this->assertTrue($service->hasInvoice(['%PDF-1.4 terms and conditions', '<?xml version="1.0"?><Invoice xmlns="http://isdoc.cz/namespace/2013"/>', $xml]));
        $this->assertFalse($service->hasInvoice([$xml, SyntheticFacturX::xml(['number' => 'FX-2026-0043'])]));
        $this->assertFalse($service->hasInvoice([]));
    }

    #[Test]
    public function malformed_or_entity_carrying_xml_is_refused(): void
    {
        $service = new BusinessExpenseFacturXImportService;
        $xml = SyntheticFacturX::xml();
        $entity = str_replace('<rsm:CrossIndustryInvoice', '<!DOCTYPE x [<!ENTITY name "Synthetic Hosting GmbH">]><rsm:CrossIndustryInvoice', $xml);
        $this->assertFalse($service->hasInvoice([$entity]));
        $this->assertFalse($service->hasInvoice([substr($xml, 0, -30)]));
        // The namespace in a comment does not make another document an invoice.
        $this->assertFalse($service->hasInvoice(['<?xml version="1.0"?><!-- urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100 --><Invoice/>']));
    }
}
