<?php

namespace App\Support\Invoicing;

use DOMDocument;
use DOMXPath;

/**
 * The header of an EN 16931 invoice as an expense draft. Each XML syntax (Cross Industry Invoice, UBL)
 * only says where its values stand; the rules for the values are the same for all of them.
 */
final class ExpenseInvoiceXml
{
    // UNTDID 1001: partial, commercial, corrected and prepayment invoice, and invoice information for accounting.
    public const INVOICE_TYPES = ['326', '380', '384', '386', '751'];

    public const CREDIT_NOTE_TYPE = '381';

    // UNTDID 4461: credit transfer, payment to a bank account and SEPA credit transfer.
    private const TRANSFER_MEANS = ['30', '42', '58'];

    /**
     * A document whose root is the given element, or null. Nothing is fetched and no entity is expanded.
     *
     * @param  array<string, string>  $namespaces  Prefixes for the paths, each with its namespace.
     */
    public static function load(string $xml, string $root, string $namespace, array $namespaces): ?DOMXPath
    {
        // Neither syntax has a document type declaration; refusing one keeps entities out of the parser.
        if (! str_contains($xml, $namespace) || stripos($xml, '<!DOCTYPE') !== false) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument;
            if (! $document->loadXML($xml, LIBXML_NONET)) {
                return null;
            }
            // The byte check above only sees an ASCII-compatible declaration.
            // A UTF-16 document hides it, and its entities would then expand
            // to hundreds of megabytes when a value is read - ask the parser.
            if ($document->doctype !== null) {
                return null;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $element = $document->documentElement;
        if ($element === null || $element->localName !== $root || $element->namespaceURI !== $namespace) {
            return null;
        }
        // Only the prefixes given here name the paths; the document's own would replace them otherwise.
        $xpath = new DOMXPath($document, false);
        foreach ($namespaces as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }

        return $xpath;
    }

    /** The trimmed text of a node that occurs exactly once. */
    public static function one(DOMXPath $xpath, string $path): ?string
    {
        $nodes = $xpath->query($path);
        if ($nodes === false || $nodes->length !== 1) {
            return null;
        }
        $value = trim((string) $nodes->item(0)?->textContent);

        return $value === '' ? null : $value;
    }

    /** How often a node occurs; an unreadable path counts as many, which is neither none nor one. */
    public static function count(DOMXPath $xpath, string $path): int
    {
        $nodes = $xpath->query($path);

        return $nodes === false ? PHP_INT_MAX : $nodes->length;
    }

    public static function amount(?string $value): ?string
    {
        return $value !== null && preg_match('/^-?[0-9]{1,12}(?:\.[0-9]{1,4})?$/D', $value) ? $value : null;
    }

    /** Only a missing amount or one readable zero says that nothing was prepaid. */
    public static function nothingPrepaid(DOMXPath $xpath, string $path): bool
    {
        return self::count($xpath, $path) === 0 || (float) (self::amount(self::one($xpath, $path)) ?? '1') === 0.0;
    }

    /**
     * @param array{
     *     credit: ?bool, number: ?string, issue_date: ?string, supplier: ?string, currency: ?string,
     *     grand: ?string, payable: ?string, delivery_date: ?string, due_date: ?string,
     *     means: int, means_code: ?string, reference: ?string, iban: ?string, separate_payee: bool, nothing_prepaid: bool,
     * } $header credit is null for a document that is neither an invoice nor a credit note
     * @param  string  $source  The name of the source in the draft.
     * @param  string  $origin  The first line of the note, which says where the fields come from.
     * @return array<string, mixed>|null
     */
    public static function draft(array $header, string $source, string $origin): ?array
    {
        $credit = $header['credit'];
        $number = $header['number'];
        $issued = $header['issue_date'];
        $supplier = $header['supplier'];
        $currency = $header['currency'];
        $grand = self::amount($header['grand']);
        $payable = self::amount($header['payable']);

        // These fields are mandatory in every profile; a document without them is not read in part.
        if ($credit === null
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

        $singleMeans = $header['means'] === 1;
        $reference = $header['reference'];
        $variableSymbol = $singleMeans && $reference !== null && preg_match('/^[0-9]{1,10}$/D', $reference) ? $reference : null;
        // The account of the only payment means, when it is a transfer to the seller and nothing was prepaid.
        // A separate payee is somebody other than the seller named as the supplier.
        $iban = $singleMeans && ! $credit && in_array($header['means_code'], self::TRANSFER_MEANS, true)
            && ! $header['separate_payee'] && $header['nothing_prepaid']
            ? SupplierPaymentIban::normalize($header['iban'] ?? '') : null;

        $note = [$origin, 'Supplier: '.$supplier];
        if ($iban !== null) {
            $note[] = 'Supplier bank account: '.$iban;
        }

        return [
            'source' => $source,
            'supplier_name' => $supplier,
            'supplier_iban' => $iban,
            // The data is what the supplier's software wrote; the buyer confirms it before paying.
            'payment_review_required' => true,
            'title' => $supplier,
            'external_number' => $number,
            'variable_symbol' => $variableSymbol,
            'constant_symbol' => null,
            'specific_symbol' => null,
            'issue_date' => $issued,
            // The issue date is the last resort, as with ISDOC.
            'delivery_date' => $header['delivery_date'] ?? $issued,
            'due_date' => $header['due_date'],
            'total' => round($total, 2),
            'currency' => $currency,
            'internal_note' => implode("\n\n", $note),
        ];
    }
}
