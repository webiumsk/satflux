<?php

namespace Tests\Support;

/** A UBL invoice or credit note with synthetic contents only, as a standalone e-invoice XML file. */
final class SyntheticUbl
{
    public const IBAN = 'DE89370400440532013000';

    /**
     * @param  array<string, string>  $parts  Replaces a whole block: number, issued, due, type, taxpoint, currency,
     *                                        period, seller, payee, delivery, means, total.
     */
    public static function xml(array $parts = [], string $root = 'Invoice', string $prefixes = 'cbc,cac'): string
    {
        $parts += [
            'number' => 'UBL-2026-0007',
            'issued' => '2026-11-03',
            'due' => $root === 'Invoice' ? '<cbc:DueDate>2026-11-17</cbc:DueDate>' : '',
            'type' => $root === 'Invoice' ? '<cbc:InvoiceTypeCode>380</cbc:InvoiceTypeCode>' : '<cbc:CreditNoteTypeCode>381</cbc:CreditNoteTypeCode>',
            'taxpoint' => '',
            'currency' => '<cbc:DocumentCurrencyCode>EUR</cbc:DocumentCurrencyCode>',
            'period' => '',
            'seller' => '<cac:PartyName><cbc:Name>Synthetic Trade</cbc:Name></cac:PartyName>'
                .'<cac:PartyLegalEntity><cbc:RegistrationName>Synthetic Software s.r.o.</cbc:RegistrationName></cac:PartyLegalEntity>',
            'payee' => '',
            'delivery' => '',
            'means' => self::means('30', self::IBAN, '2026000007'),
            'total' => self::total('120.00', '120.00'),
        ];
        $line = $root === 'Invoice' ? 'InvoiceLine' : 'CreditNoteLine';
        $xml = "<{$root} xmlns=\"urn:oasis:names:specification:ubl:schema:xsd:{$root}-2\""
            .' xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"'
            .' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
            .'<cbc:CustomizationID>urn:cen.eu:en16931:2017</cbc:CustomizationID>'
            ."<cbc:ID>{$parts['number']}</cbc:ID><cbc:IssueDate>{$parts['issued']}</cbc:IssueDate>"
            ."{$parts['due']}{$parts['type']}{$parts['taxpoint']}{$parts['currency']}{$parts['period']}"
            ."<cac:AccountingSupplierParty><cac:Party>{$parts['seller']}</cac:Party></cac:AccountingSupplierParty>"
            .'<cac:AccountingCustomerParty><cac:Party><cac:PartyName><cbc:Name>Synthetic buyer</cbc:Name></cac:PartyName>'
            .'<cac:PartyLegalEntity><cbc:RegistrationName>Synthetic buyer s.r.o.</cbc:RegistrationName></cac:PartyLegalEntity></cac:Party></cac:AccountingCustomerParty>'
            ."{$parts['payee']}{$parts['delivery']}{$parts['means']}{$parts['total']}"
            // A line carries its own number, period and amounts; none of them belongs to the header.
            ."<cac:{$line}><cbc:ID>1</cbc:ID><cbc:LineExtensionAmount currencyID=\"EUR\">7.25</cbc:LineExtensionAmount>"
            .'<cac:InvoicePeriod><cbc:EndDate>2026-10-15</cbc:EndDate></cac:InvoicePeriod>'
            ."<cac:Item><cbc:Name>Synthetic licence</cbc:Name></cac:Item></cac:{$line}></{$root}>";
        if ($prefixes !== 'cbc,cac') {
            // The same document under other prefixes: namespaces, not prefixes, name the elements.
            [$basic, $aggregate] = explode(',', $prefixes);
            $xml = strtr($xml, ['xmlns:cbc=' => "xmlns:{$basic}=", 'xmlns:cac=' => "xmlns:{$aggregate}=", 'cbc:' => $basic.':', 'cac:' => $aggregate.':']);
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'.$xml;
    }

    public static function means(string $code, ?string $iban = null, ?string $reference = null, string $extra = ''): string
    {
        return "<cac:PaymentMeans><cbc:PaymentMeansCode>{$code}</cbc:PaymentMeansCode>{$extra}"
            .($reference === null ? '' : "<cbc:PaymentID>{$reference}</cbc:PaymentID>")
            .($iban === null ? '' : "<cac:PayeeFinancialAccount><cbc:ID>{$iban}</cbc:ID></cac:PayeeFinancialAccount>")
            .'</cac:PaymentMeans>';
    }

    public static function total(?string $inclusive, ?string $payable, ?string $prepaid = null, string $currency = 'EUR'): string
    {
        return '<cac:LegalMonetaryTotal>'
            .($inclusive === null ? '' : "<cbc:TaxInclusiveAmount currencyID=\"{$currency}\">{$inclusive}</cbc:TaxInclusiveAmount>")
            .($prepaid === null ? '' : "<cbc:PrepaidAmount currencyID=\"{$currency}\">{$prepaid}</cbc:PrepaidAmount>")
            .($payable === null ? '' : "<cbc:PayableAmount currencyID=\"{$currency}\">{$payable}</cbc:PayableAmount>")
            .'</cac:LegalMonetaryTotal>';
    }
}
