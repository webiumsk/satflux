<?php

namespace Tests\Unit;

use App\Services\Invoicing\BankImport\Camt053Parser;
use App\Support\Invoicing\ExpenseInvoiceXml;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uploaded XML must never carry a document type: its internal entities would
 * expand when a value is read (a few hundred kilobytes become gigabytes).
 */
class UploadedXmlDoctypeGuardTest extends TestCase
{
    private const UBL = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';

    #[Test]
    public function invoice_xml_without_a_doctype_is_read(): void
    {
        $xpath = ExpenseInvoiceXml::load(
            '<?xml version="1.0"?><Invoice xmlns="'.self::UBL.'"><ID>F-1</ID></Invoice>',
            'Invoice',
            self::UBL,
            ['i' => self::UBL],
        );

        $this->assertNotNull($xpath);
        $this->assertSame('F-1', ExpenseInvoiceXml::one($xpath, '/i:Invoice/i:ID'));
    }

    #[Test]
    public function invoice_xml_rejects_a_doctype_hidden_in_utf16(): void
    {
        // No ASCII "<!DOCTYPE" in the bytes; the namespace the caller looks for
        // sits in a trailing comment whose bytes are valid UTF-16 code units.
        $body = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE Invoice [<!ENTITY a "AAAAAAAAAA">]>'
            .'<Invoice xmlns="'.self::UBL.'"><ID>&a;&a;&a;</ID></Invoice>';
        $padding = strlen(self::UBL) % 2 === 0 ? self::UBL : self::UBL.' ';
        $xml = "\xFF\xFE".mb_convert_encoding($body, 'UTF-16LE', 'UTF-8')
            .mb_convert_encoding('<!--', 'UTF-16LE', 'UTF-8').$padding.mb_convert_encoding('-->', 'UTF-16LE', 'UTF-8');

        $this->assertFalse(stripos($xml, '<!DOCTYPE'));
        $this->assertStringContainsString(self::UBL, $xml);

        $this->assertNull(ExpenseInvoiceXml::load($xml, 'Invoice', self::UBL, ['i' => self::UBL]));
    }

    #[Test]
    public function bank_statement_without_a_doctype_is_parsed(): void
    {
        $rows = (new Camt053Parser)->parse($this->statement('', 'REF-1'));

        $this->assertCount(1, $rows);
        $this->assertSame('REF-1', $rows[0]->bankTransactionId);
    }

    #[Test]
    public function an_empty_or_malformed_bank_statement_is_a_validation_error(): void
    {
        foreach (['', '   ', '<Document><Ntry>'] as $contents) {
            try {
                (new Camt053Parser)->parse($contents);
                $this->fail('Expected a validation error for '.json_encode($contents));
            } catch (ValidationException $e) {
                $this->assertSame(['Invalid CAMT.053 XML file.'], $e->errors()['file']);
            }
        }
    }

    #[Test]
    public function bank_statement_with_entities_is_rejected_before_any_value_is_read(): void
    {
        $xml = $this->statement('<!DOCTYPE Document [<!ENTITY a "AAAAAAAAAA">]>', str_repeat('&a;', 50));

        $this->expectException(ValidationException::class);
        (new Camt053Parser)->parse($xml);
    }

    private function statement(string $doctype, string $reference): string
    {
        return '<?xml version="1.0"?>'.$doctype
            .'<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.02"><BkToCstmrStmt><Stmt>'
            .'<Ntry><Amt Ccy="EUR">12.50</Amt><CdtDbtInd>CRDT</CdtDbtInd><BookgDt><Dt>2026-01-15</Dt></BookgDt>'
            .'<NtryRef>'.$reference.'</NtryRef></Ntry>'
            .'</Stmt></BkToCstmrStmt></Document>';
    }
}
