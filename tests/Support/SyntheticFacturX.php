<?php

namespace Tests\Support;

/** A Cross Industry Invoice with synthetic contents only, as a Factur-X / ZUGFeRD PDF attaches it. */
final class SyntheticFacturX
{
    /**
     * @param  array<string, string>  $parts  Replaces a whole block: type, number, issued, delivery, seller,
     *                                        payee, reference, currency, means, period, terms, summation.
     */
    public static function xml(array $parts = []): string
    {
        $parts += [
            'type' => '380',
            'number' => 'FX-2026-0042',
            'issued' => self::date('20261103'),
            'delivery' => '',
            'seller' => '<ram:Name>Synthetic Hosting GmbH</ram:Name>',
            'payee' => '',
            'reference' => '<ram:PaymentReference>2026000042</ram:PaymentReference>',
            'currency' => 'EUR',
            'means' => self::means('58', 'DE89370400440532013000'),
            'period' => '',
            'terms' => '<ram:SpecifiedTradePaymentTerms><ram:DueDateDateTime>'.self::date('20261117').'</ram:DueDateDateTime></ram:SpecifiedTradePaymentTerms>',
            'summation' => self::summation('48.50', '48.50'),
        ];

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<rsm:CrossIndustryInvoice xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"'
            .' xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100"'
            .' xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100">'
            .'<rsm:ExchangedDocumentContext><ram:GuidelineSpecifiedDocumentContextParameter><ram:ID>urn:cen.eu:en16931:2017</ram:ID></ram:GuidelineSpecifiedDocumentContextParameter></rsm:ExchangedDocumentContext>'
            ."<rsm:ExchangedDocument><ram:ID>{$parts['number']}</ram:ID><ram:TypeCode>{$parts['type']}</ram:TypeCode><ram:IssueDateTime>{$parts['issued']}</ram:IssueDateTime></rsm:ExchangedDocument>"
            .'<rsm:SupplyChainTradeTransaction>'
            // A line carries its own name, period and amounts; none of them belongs to the header.
            .'<ram:IncludedSupplyChainTradeLineItem><ram:SpecifiedTradeProduct><ram:Name>Synthetic server</ram:Name></ram:SpecifiedTradeProduct>'
            .'<ram:SpecifiedLineTradeSettlement><ram:BillingSpecifiedPeriod><ram:EndDateTime>'.self::date('20261015').'</ram:EndDateTime></ram:BillingSpecifiedPeriod>'
            .'<ram:SpecifiedTradeSettlementLineMonetarySummation><ram:LineTotalAmount>7.25</ram:LineTotalAmount></ram:SpecifiedTradeSettlementLineMonetarySummation></ram:SpecifiedLineTradeSettlement></ram:IncludedSupplyChainTradeLineItem>'
            ."<ram:ApplicableHeaderTradeAgreement><ram:SellerTradeParty>{$parts['seller']}</ram:SellerTradeParty>"
            .'<ram:BuyerTradeParty><ram:Name>Synthetic buyer s.r.o.</ram:Name></ram:BuyerTradeParty></ram:ApplicableHeaderTradeAgreement>'
            ."<ram:ApplicableHeaderTradeDelivery>{$parts['delivery']}</ram:ApplicableHeaderTradeDelivery>"
            ."<ram:ApplicableHeaderTradeSettlement>{$parts['reference']}<ram:InvoiceCurrencyCode>{$parts['currency']}</ram:InvoiceCurrencyCode>"
            ."{$parts['payee']}{$parts['means']}{$parts['period']}{$parts['terms']}{$parts['summation']}"
            .'</ram:ApplicableHeaderTradeSettlement></rsm:SupplyChainTradeTransaction></rsm:CrossIndustryInvoice>';
    }

    public static function date(string $value): string
    {
        return '<udt:DateTimeString format="102">'.$value.'</udt:DateTimeString>';
    }

    public static function means(string $code, ?string $iban = null): string
    {
        return "<ram:SpecifiedTradeSettlementPaymentMeans><ram:TypeCode>{$code}</ram:TypeCode>"
            .($iban === null ? '' : "<ram:PayeePartyCreditorFinancialAccount><ram:IBANID>{$iban}</ram:IBANID></ram:PayeePartyCreditorFinancialAccount>")
            .'</ram:SpecifiedTradeSettlementPaymentMeans>';
    }

    public static function summation(string $grand, ?string $payable, ?string $prepaid = null): string
    {
        return "<ram:SpecifiedTradeSettlementHeaderMonetarySummation><ram:GrandTotalAmount>{$grand}</ram:GrandTotalAmount>"
            .($prepaid === null ? '' : "<ram:TotalPrepaidAmount>{$prepaid}</ram:TotalPrepaidAmount>")
            .($payable === null ? '' : "<ram:DuePayableAmount>{$payable}</ram:DuePayableAmount>")
            .'</ram:SpecifiedTradeSettlementHeaderMonetarySummation>';
    }
}
