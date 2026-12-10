<?php

namespace App\Services\Invoicing;

use App\Support\Invoicing\ExpenseInvoiceXml;
use DOMXPath;

/**
 * Reads a standalone e-invoice XML file in one of the two EN 16931 syntaxes: UBL (Peppol BIS, XRechnung and
 * national profiles) and Cross Industry Invoice (XRechnung, ZUGFeRD). Only header fields are read.
 */
class BusinessExpenseXmlInvoiceImportService
{
    private const UBL = 'urn:oasis:names:specification:ubl:schema:xsd:';

    private const NAMESPACES = [
        'cbc' => self::UBL.'CommonBasicComponents-2',
        'cac' => self::UBL.'CommonAggregateComponents-2',
    ];

    private const ORIGIN = 'Imported from e-invoice XML. Check payment details before paying.';

    public function __construct(protected BusinessExpenseFacturXImportService $crossIndustry) {}

    /**
     * @return array<string, mixed>|null Null when the XML is not an invoice in either syntax or lacks a mandatory field.
     */
    public function draft(string $xml): ?array
    {
        $header = $this->crossIndustry->header($xml) ?? $this->ublHeader($xml);

        return $header === null ? null : ExpenseInvoiceXml::draft($header, 'einvoice', self::ORIGIN);
    }

    /**
     * @return array{
     *     credit: ?bool, number: ?string, issue_date: ?string, supplier: ?string, currency: ?string,
     *     grand: ?string, payable: ?string, delivery_date: ?string, due_date: ?string,
     *     means: int, means_code: ?string, reference: ?string, iban: ?string, separate_payee: bool, nothing_prepaid: bool,
     * }|null
     */
    private function ublHeader(string $xml): ?array
    {
        $creditNote = false;
        $xpath = ExpenseInvoiceXml::load($xml, 'Invoice', self::UBL.'Invoice-2', self::NAMESPACES);
        if ($xpath === null) {
            $creditNote = true;
            $xpath = ExpenseInvoiceXml::load($xml, 'CreditNote', self::UBL.'CreditNote-2', self::NAMESPACES);
        }
        if ($xpath === null) {
            return null;
        }

        // The root is already known, so every path starts at it and reaches no line or nested party.
        $one = fn (string $path): ?string => ExpenseInvoiceXml::one($xpath, '/*/'.$path);
        $currency = $one('cbc:DocumentCurrencyCode');
        $total = 'cac:LegalMonetaryTotal/';
        $supplier = 'cac:AccountingSupplierParty/cac:Party/';
        $reference = $one('cac:PaymentMeans/cbc:PaymentID');
        $means = ExpenseInvoiceXml::count($xpath, '/*/cac:PaymentMeans');

        return [
            'credit' => $creditNote ? true : $this->invoiceIsCredit($xpath),
            'number' => $one('cbc:ID'),
            'issue_date' => $this->date($one('cbc:IssueDate')),
            // The legal name is the one that an invoice must carry; the trading name stands in for it.
            'supplier' => $one($supplier.'cac:PartyLegalEntity/cbc:RegistrationName') ?? $one($supplier.'cac:PartyName/cbc:Name'),
            'currency' => $currency,
            // Plain UBL requires only the amount to pay; EN 16931 adds the total with tax.
            'grand' => $this->amountIn($xpath, $total.'cbc:TaxInclusiveAmount', $currency) ?? $this->amountIn($xpath, $total.'cbc:PayableAmount', $currency),
            'payable' => $this->amountIn($xpath, $total.'cbc:PayableAmount', $currency),
            // The tax point is the date that ISDOC supplies; a service billed for a period is delivered at its end.
            'delivery_date' => $this->date($one('cbc:TaxPointDate')) ?? $this->date($one('cac:Delivery/cbc:ActualDeliveryDate'))
                ?? $this->date($one('cac:InvoicePeriod/cbc:EndDate')),
            // A credit note has no due date of its own; its only payment means may carry one.
            'due_date' => $this->date($one('cbc:DueDate')) ?? ($means === 1 ? $this->date($one('cac:PaymentMeans/cbc:PaymentDueDate')) : null),
            'means' => $means,
            'means_code' => $one('cac:PaymentMeans/cbc:PaymentMeansCode'),
            // Slovak Peppol documents write the variable symbol as /VS followed by its digits.
            'reference' => $reference !== null && preg_match('/^\/VS([0-9]{1,10})$/D', $reference, $symbol) ? $symbol[1] : $reference,
            'iban' => $one('cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:ID'),
            'separate_payee' => ExpenseInvoiceXml::count($xpath, '/*/cac:PayeeParty') !== 0,
            'nothing_prepaid' => ExpenseInvoiceXml::nothingPrepaid($xpath, '/*/'.$total.'cbc:PrepaidAmount'),
        ];
    }

    /** Plain UBL leaves the type code out of an invoice; a code that is present must be a known one. */
    private function invoiceIsCredit(DOMXPath $xpath): ?bool
    {
        if (ExpenseInvoiceXml::count($xpath, '/*/cbc:InvoiceTypeCode') === 0) {
            return false;
        }
        $type = ExpenseInvoiceXml::one($xpath, '/*/cbc:InvoiceTypeCode');

        return $type === ExpenseInvoiceXml::CREDIT_NOTE_TYPE ? true : (in_array($type, ExpenseInvoiceXml::INVOICE_TYPES, true) ? false : null);
    }

    /** An amount of the document, which is never stated in another currency than the document's own. */
    private function amountIn(DOMXPath $xpath, string $path, ?string $currency): ?string
    {
        $stated = ExpenseInvoiceXml::one($xpath, '/*/'.$path.'/@currencyID');
        if (ExpenseInvoiceXml::count($xpath, '/*/'.$path.'/@currencyID') !== 0 && $stated !== $currency) {
            return null;
        }

        return ExpenseInvoiceXml::one($xpath, '/*/'.$path);
    }

    /** A calendar date, with the time zone that the XML date type allows after it. */
    private function date(?string $value): ?string
    {
        if ($value === null || ! preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})(?:Z|[+-][0-9]{2}:[0-9]{2})?$/D', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return "{$parts[1]}-{$parts[2]}-{$parts[3]}";
    }
}
