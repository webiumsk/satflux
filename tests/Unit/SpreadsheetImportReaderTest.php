<?php

namespace Tests\Unit;

use App\Support\Invoicing\SpreadsheetImportReader;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uploaded spreadsheets are data: nothing in them is calculated, only the
 * declared formats are opened and the row budget holds before cells exist.
 */
class SpreadsheetImportReaderTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /** @param  list<list<mixed>>  $rows */
    private function xlsx(array $rows, bool $saveFormulaResults): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $cell = $sheet->getCell([$columnIndex + 1, $rowIndex + 1]);
                // The application binds "=..." as text when it writes; a file
                // from a real spreadsheet program carries real formulas.
                is_string($value) && str_starts_with($value, '=')
                    ? $cell->setValueExplicit($value, DataType::TYPE_FORMULA)
                    : $cell->setValue($value);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'sf-reader-');
        $this->files[] = $path;
        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas($saveFormulaResults);
        $writer->save($path);

        return $path;
    }

    private function text(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sf-reader-');
        $this->files[] = $path;
        file_put_contents($path, $contents);

        return $path;
    }

    #[Test]
    public function formulas_are_never_calculated(): void
    {
        // No saved result in the file: calculating would yield 30 and "AB".
        $rows = SpreadsheetImportReader::rows(
            $this->xlsx([['Name', 'Amount'], ['="A"&"B"', '=10*3'], ['Plain', 12.5]], false),
            100,
        );

        $this->assertNull($rows[1][0]);
        $this->assertNull($rows[1][1]);
        $this->assertSame('Plain', $rows[2][0]);
        $this->assertSame('12.5', (string) $rows[2][1]);
    }

    #[Test]
    public function formula_cells_yield_the_result_saved_by_the_spreadsheet_program(): void
    {
        $rows = SpreadsheetImportReader::rows(
            $this->xlsx([['Name', 'Amount'], ['Total', '=10*3']], true),
            100,
        );

        $this->assertSame('30', (string) $rows[1][1]);
    }

    #[Test]
    public function csv_formula_text_stays_text(): void
    {
        $rows = SpreadsheetImportReader::rows($this->text("Name,Phone\n=2+2,+421900000000\n"), 100);

        $this->assertSame('=2+2', $rows[1][0]);
        $this->assertSame('+421900000000', $rows[1][1]);
    }

    #[Test]
    public function rows_past_the_budget_are_not_read(): void
    {
        $data = [['Name']];
        for ($i = 1; $i <= 60; $i++) {
            $data[] = ['Row '.$i];
        }

        $rows = SpreadsheetImportReader::rows($this->xlsx($data, false), 10);

        // Header, ten data rows and one more that tells the importer the file was longer.
        $this->assertCount(12, $rows);
        $this->assertSame('Row 11', $rows[11][0]);
    }

    #[Test]
    public function only_the_declared_formats_are_opened(): void
    {
        // A SYLK document is plain text that passes for one in upload
        // validation; the library has a reader for it that must stay unused.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported spreadsheet format');

        SpreadsheetImportReader::rows($this->text("ID;PWXL;N;E\nC;Y1;X1;K\"secret\"\nE\n"), 100);
    }
}
