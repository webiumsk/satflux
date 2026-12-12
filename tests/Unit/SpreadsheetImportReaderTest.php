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
    public function a_sheet_within_the_budget_is_read_whole_blank_rows_included(): void
    {
        $data = [['Name']];
        for ($i = 1; $i <= 10; $i++) {
            $data[] = [$i % 3 === 0 ? null : 'Row '.$i];
        }

        $rows = SpreadsheetImportReader::rows($this->xlsx($data, false), 10);

        $this->assertCount(11, $rows);
        $this->assertNull($rows[3][0]);
        $this->assertSame('Row 10', $rows[10][0]);
    }

    #[Test]
    public function values_below_the_row_budget_refuse_the_file_even_behind_blank_rows(): void
    {
        // Three values in all, far fewer than the budget - but the last one
        // sits below it and would otherwise vanish without a word.
        $data = array_fill(0, 13, [null]);
        $data[0] = ['Name'];
        $data[1] = ['First'];
        $data[12] = ['Thirteenth row'];

        foreach ([$this->xlsx($data, false), $this->text("Name\nFirst\n".str_repeat("\n", 10)."Thirteenth row\n")] as $path) {
            try {
                SpreadsheetImportReader::rows($path, 10);
                $this->fail('A file with values below the budget must be refused.');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Row limit exceeded (10)', $e->getMessage());
            }
        }
    }

    #[Test]
    public function values_right_of_the_column_budget_refuse_the_file(): void
    {
        $header = array_fill(0, SpreadsheetImportReader::MAX_COLUMNS, null);
        $header[0] = 'Name';
        $header[SpreadsheetImportReader::MAX_COLUMNS] = 'Column 257';

        foreach ([$this->xlsx([$header, ['A']], false), $this->text('Name'.str_repeat(',', SpreadsheetImportReader::MAX_COLUMNS)."Column 257\nA".str_repeat(',', SpreadsheetImportReader::MAX_COLUMNS)."\n")] as $path) {
            try {
                SpreadsheetImportReader::rows($path, 10);
                $this->fail('A file with values right of the budget must be refused.');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Column limit exceeded (256)', $e->getMessage());
            }
        }
    }

    #[Test]
    public function formatting_without_values_past_the_budget_does_not_refuse_the_file(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([['Name'], ['Only row']]);
        // What spreadsheet programs leave behind: widths and borders far past the data.
        $sheet->getColumnDimension('ZZ')->setWidth(30);
        $sheet->getRowDimension(900)->setRowHeight(40);
        $sheet->getStyle('A500:C600')->getFont()->setBold(true);
        $path = tempnam(sys_get_temp_dir(), 'sf-reader-');
        $this->files[] = $path;
        (new Xlsx($spreadsheet))->save($path);
        $zip = new \ZipArchive;
        $zip->open($path);
        $this->assertStringContainsString('<c r="A500"', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();

        $rows = SpreadsheetImportReader::rows($path, 10);

        $this->assertSame([['Name'], ['Only row']], $rows);
    }

    #[Test]
    public function blank_csv_lines_and_empty_trailing_fields_past_the_budget_do_not_refuse_the_file(): void
    {
        $csv = 'Name,Phone'.str_repeat(',', 300)."\n"
            .'A,1'.str_repeat(',', 300)."\n"
            .str_repeat("\n", 40)
            .str_repeat(str_repeat(',', 301)."\n", 5);

        $rows = SpreadsheetImportReader::rows($this->text($csv), 10);

        $this->assertSame([['Name', 'Phone'], ['A', '1']], $rows);
    }

    #[Test]
    public function the_sheet_that_is_read_is_the_one_held_to_the_budget(): void
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle('Import')->fromArray([['Name'], ['Only row']]);
        $archive = $spreadsheet->createSheet()->setTitle('Archive');
        for ($i = 1; $i <= 40; $i++) {
            $archive->setCellValue([1, $i], 'Old '.$i);
        }
        $path = tempnam(sys_get_temp_dir(), 'sf-reader-');
        $this->files[] = $path;

        $spreadsheet->setActiveSheetIndex(0);
        (new Xlsx($spreadsheet))->save($path);
        $this->assertSame([['Name'], ['Only row']], SpreadsheetImportReader::rows($path, 10));

        $spreadsheet->setActiveSheetIndex(1);
        (new Xlsx($spreadsheet))->save($path);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Row limit exceeded (10)');
        SpreadsheetImportReader::rows($path, 10);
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
