<?php

namespace App\Services\Invoicing;

use App\Support\Invoicing\ExpenseInvoiceXml;
use DateTimeImmutable;
use DOMXPath;
use Illuminate\Validation\ValidationException;

/**
 * Reads the Cross Industry Invoice XML that a Factur-X / ZUGFeRD PDF carries as an attachment.
 * Only header fields are read, so every profile from MINIMUM to EXTENDED and XRechnung is covered.
 */
class BusinessExpenseFacturXImportService
{
    private const NAMESPACES = [
        'rsm' => 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100',
        'ram' => 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100',
        'udt' => 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100',
    ];

    private const ROOT = '/rsm:CrossIndustryInvoice';

    private const SETTLEMENT = self::ROOT.'/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement';

    /** @param list<string> $files Contents of the files attached to one PDF. */
    public function hasInvoice(array $files): bool
    {
        return $this->fields($files) !== null;
    }

    /**
     * @param  list<string>  $files  Contents of the files attached to one PDF.
     * @return array<string, mixed>
     */
    public function extract(array $files): array
    {
        return $this->fields($files) ?? throw ValidationException::withMessages([
            'file' => ['Could not read Factur-X / ZUGFeRD data from this PDF.'],
        ]);
    }

    /**
     * @param  list<string>  $files
     * @return array<string, mixed>|null
     */
    private function fields(array $files): ?array
    {
        $invoices = [];
        foreach ($files as $xml) {
            $invoice = $this->invoice($xml);
            if ($invoice !== null) {
                $invoices[] = $invoice;
            }
        }

        // Two invoices in one PDF do not say which of them the printed pages show.
        return count($invoices) === 1 ? ExpenseInvoiceXml::draft(
            $this->headerOf($invoices[0]),
            'facturx',
            'Imported from Factur-X / ZUGFeRD. Check payment details against the original document.',
        ) : null;
    }

    /**
     * The header of a standalone Cross Industry Invoice file, for {@see ExpenseInvoiceXml::draft()}.
     *
     * @return array<string, mixed>|null Null when the XML is not a Cross Industry Invoice.
     */
    public function header(string $xml): ?array
    {
        $invoice = $this->invoice($xml);

        return $invoice === null ? null : $this->headerOf($invoice);
    }

    private function invoice(string $xml): ?DOMXPath
    {
        return ExpenseInvoiceXml::load($xml, 'CrossIndustryInvoice', self::NAMESPACES['rsm'], self::NAMESPACES);
    }

    /**
     * @return array{
     *     credit: ?bool, number: ?string, issue_date: ?string, supplier: ?string, currency: ?string,
     *     grand: ?string, payable: ?string, delivery_date: ?string, due_date: ?string,
     *     means: int, means_code: ?string, reference: ?string, iban: ?string, separate_payee: bool, nothing_prepaid: bool,
     * }
     */
    private function headerOf(DOMXPath $xpath): array
    {
        $type = ExpenseInvoiceXml::one($xpath, self::ROOT.'/rsm:ExchangedDocument/ram:TypeCode');
        $summation = self::SETTLEMENT.'/ram:SpecifiedTradeSettlementHeaderMonetarySummation';
        $means = self::SETTLEMENT.'/ram:SpecifiedTradeSettlementPaymentMeans';

        return [
            'credit' => $type === ExpenseInvoiceXml::CREDIT_NOTE_TYPE ? true : (in_array($type, ExpenseInvoiceXml::INVOICE_TYPES, true) ? false : null),
            'number' => ExpenseInvoiceXml::one($xpath, self::ROOT.'/rsm:ExchangedDocument/ram:ID'),
            'issue_date' => $this->date($xpath, self::ROOT.'/rsm:ExchangedDocument/ram:IssueDateTime'),
            'supplier' => ExpenseInvoiceXml::one($xpath, self::ROOT.'/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:Name'),
            'currency' => ExpenseInvoiceXml::one($xpath, self::SETTLEMENT.'/ram:InvoiceCurrencyCode'),
            'grand' => ExpenseInvoiceXml::one($xpath, $summation.'/ram:GrandTotalAmount'),
            'payable' => ExpenseInvoiceXml::one($xpath, $summation.'/ram:DuePayableAmount'),
            // A service billed for a period is delivered at its end.
            'delivery_date' => $this->date($xpath, self::ROOT.'/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ActualDeliverySupplyChainEvent/ram:OccurrenceDateTime')
                ?? $this->date($xpath, self::SETTLEMENT.'/ram:BillingSpecifiedPeriod/ram:EndDateTime'),
            'due_date' => $this->date($xpath, self::SETTLEMENT.'/ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime'),
            'means' => ExpenseInvoiceXml::count($xpath, $means),
            'means_code' => ExpenseInvoiceXml::one($xpath, $means.'/ram:TypeCode'),
            'reference' => ExpenseInvoiceXml::one($xpath, self::SETTLEMENT.'/ram:PaymentReference'),
            'iban' => ExpenseInvoiceXml::one($xpath, $means.'/ram:PayeePartyCreditorFinancialAccount/ram:IBANID'),
            'separate_payee' => ExpenseInvoiceXml::count($xpath, self::SETTLEMENT.'/ram:PayeeTradeParty') !== 0,
            'nothing_prepaid' => ExpenseInvoiceXml::nothingPrepaid($xpath, $summation.'/ram:TotalPrepaidAmount'),
        ];
    }

    /** A calendar date in format 102 (CCYYMMDD), the only date format of the invoice profiles. */
    private function date(DOMXPath $xpath, string $path): ?string
    {
        $value = ExpenseInvoiceXml::one($xpath, $path.'/udt:DateTimeString[@format="102"]');
        if ($value === null || ! preg_match('/^[0-9]{8}$/D', $value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Ymd', $value);

        return $date !== false && $date->format('Ymd') === $value ? $date->format('Y-m-d') : null;
    }
}
