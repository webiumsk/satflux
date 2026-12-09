<?php

namespace App\Services\Invoicing;

use App\Support\Invoicing\SupplierPaymentIban;
use DateTimeImmutable;
use DOMDocument;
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

    // UNTDID 1001: partial, commercial, corrected and prepayment invoice, and invoice information for accounting.
    private const INVOICE_TYPES = ['326', '380', '384', '386', '751'];

    private const CREDIT_NOTE_TYPE = '381';

    // UNTDID 4461: credit transfer, payment to a bank account and SEPA credit transfer.
    private const TRANSFER_MEANS = ['30', '42', '58'];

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
        return count($invoices) === 1 ? $this->map($invoices[0]) : null;
    }

    private function invoice(string $xml): ?DOMXPath
    {
        // The format has no document type declaration; refusing one keeps entities out of the parser.
        if (! str_contains($xml, self::NAMESPACES['rsm']) || stripos($xml, '<!DOCTYPE') !== false) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument;
            if (! $document->loadXML($xml, LIBXML_NONET)) {
                return null;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $root = $document->documentElement;
        if ($root === null || $root->localName !== 'CrossIndustryInvoice' || $root->namespaceURI !== self::NAMESPACES['rsm']) {
            return null;
        }
        $xpath = new DOMXPath($document);
        foreach (self::NAMESPACES as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }

        return $xpath;
    }

    /** @return array<string, mixed>|null */
    private function map(DOMXPath $xpath): ?array
    {
        $type = $this->one($xpath, self::ROOT.'/rsm:ExchangedDocument/ram:TypeCode');
        $credit = $type === self::CREDIT_NOTE_TYPE;
        $number = $this->one($xpath, self::ROOT.'/rsm:ExchangedDocument/ram:ID');
        $issued = $this->date($xpath, self::ROOT.'/rsm:ExchangedDocument/ram:IssueDateTime');
        $supplier = $this->one($xpath, self::ROOT.'/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:Name');
        $currency = $this->one($xpath, self::SETTLEMENT.'/ram:InvoiceCurrencyCode');
        $summation = self::SETTLEMENT.'/ram:SpecifiedTradeSettlementHeaderMonetarySummation';
        $grand = $this->amount($this->one($xpath, $summation.'/ram:GrandTotalAmount'));
        $payable = $this->amount($this->one($xpath, $summation.'/ram:DuePayableAmount'));

        // These fields are mandatory in every profile; a document without them is not read in part.
        if ((! $credit && ! in_array($type, self::INVOICE_TYPES, true))
            || $number === null || mb_strlen($number) > 64 || $issued === null || $grand === null
            || $supplier === null || mb_strlen($supplier) > 255 || preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $supplier)
            || $currency === null || ! preg_match('/^[A-Z]{3}$/D', $currency)) {
            return null;
        }

        // The amount to pay, or the invoice total once nothing is due. A settled credit note keeps its amount too.
        $total = (float) ($payable ?? $grand);
        if ($total <= 0) {
            $total = (float) $grand;
        }
        if ($credit) {
            // Negate the source sign; abs() would conceal an unexpected negative original.
            $total = -$total;
        }

        $means = $xpath->query(self::SETTLEMENT.'/ram:SpecifiedTradeSettlementPaymentMeans');
        $singleMeans = $means !== false && $means->length === 1;
        $reference = $this->one($xpath, self::SETTLEMENT.'/ram:PaymentReference');
        $variableSymbol = $singleMeans && $reference !== null && preg_match('/^[0-9]{1,10}$/D', $reference) ? $reference : null;
        $iban = $singleMeans && ! $credit ? $this->transferIban($xpath) : null;

        $note = ['Imported from Factur-X / ZUGFeRD. Check payment details against the original document.', 'Supplier: '.$supplier];
        if ($iban !== null) {
            $note[] = 'Supplier bank account: '.$iban;
        }

        return [
            'source' => 'facturx',
            'supplier_name' => $supplier,
            'supplier_iban' => $iban,
            // The printed pages are what the buyer sees; the attached data is confirmed against them.
            'payment_review_required' => true,
            'title' => $supplier,
            'external_number' => $number,
            'variable_symbol' => $variableSymbol,
            'constant_symbol' => null,
            'specific_symbol' => null,
            'issue_date' => $issued,
            // A service billed for a period is delivered at its end; the issue date is the last resort, as with ISDOC.
            'delivery_date' => $this->date($xpath, self::ROOT.'/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery/ram:ActualDeliverySupplyChainEvent/ram:OccurrenceDateTime')
                ?? $this->date($xpath, self::SETTLEMENT.'/ram:BillingSpecifiedPeriod/ram:EndDateTime') ?? $issued,
            'due_date' => $this->date($xpath, self::SETTLEMENT.'/ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime'),
            'total' => round($total, 2),
            'currency' => $currency,
            'internal_note' => implode("\n\n", $note),
        ];
    }

    /** The account of the only payment means, when it is a transfer to the seller and nothing was prepaid. */
    private function transferIban(DOMXPath $xpath): ?string
    {
        $means = self::SETTLEMENT.'/ram:SpecifiedTradeSettlementPaymentMeans';
        $prepaid = self::SETTLEMENT.'/ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TotalPrepaidAmount';
        $prepaidRows = $xpath->query($prepaid);
        $payees = $xpath->query(self::SETTLEMENT.'/ram:PayeeTradeParty');
        if (! in_array($this->one($xpath, $means.'/ram:TypeCode'), self::TRANSFER_MEANS, true)
            // A separate payee is somebody other than the seller named as the supplier.
            || $payees === false || $payees->length !== 0
            // Only a missing amount or one readable zero says that nothing was prepaid.
            || $prepaidRows === false
            || ($prepaidRows->length !== 0 && (float) ($this->amount($this->one($xpath, $prepaid)) ?? '1') !== 0.0)) {
            return null;
        }

        return SupplierPaymentIban::normalize($this->one($xpath, $means.'/ram:PayeePartyCreditorFinancialAccount/ram:IBANID') ?? '');
    }

    /** The trimmed text of a node that occurs exactly once. */
    private function one(DOMXPath $xpath, string $path): ?string
    {
        $nodes = $xpath->query($path);
        if ($nodes === false || $nodes->length !== 1) {
            return null;
        }
        $value = trim((string) $nodes->item(0)?->textContent);

        return $value === '' ? null : $value;
    }

    private function amount(?string $value): ?string
    {
        return $value !== null && preg_match('/^-?[0-9]{1,12}(?:\.[0-9]{1,4})?$/D', $value) ? $value : null;
    }

    /** A calendar date in format 102 (CCYYMMDD), the only date format of the invoice profiles. */
    private function date(DOMXPath $xpath, string $path): ?string
    {
        $value = $this->one($xpath, $path.'/udt:DateTimeString[@format="102"]');
        if ($value === null || ! preg_match('/^[0-9]{8}$/D', $value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Ymd', $value);

        return $date !== false && $date->format('Ymd') === $value ? $date->format('Y-m-d') : null;
    }
}
