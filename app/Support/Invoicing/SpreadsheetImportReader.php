<?php

namespace App\Support\Invoicing;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Reads an uploaded spreadsheet for a bulk import without trusting it:
 *
 * - only the formats the upload validation names (XLSX, XLS, CSV) are opened,
 *   so a text file cannot pick one of the library's other readers;
 * - a sheet with values past the row or column budget is refused, on the
 *   dimensions a streaming pass reports, so nothing is dropped without the
 *   user learning of it. The read filter stays as the hard bound on what is
 *   materialised; it cannot tell the overflow itself, because the library
 *   also asks it about rows and columns that carry formatting only;
 * - formulas are never calculated. A formula cell yields the result its
 *   author's spreadsheet program saved with it, formatted like any other cell.
 */
final class SpreadsheetImportReader
{
    public const MAX_COLUMNS = 256;

    private const READERS = [IOFactory::READER_XLSX, IOFactory::READER_XLS, IOFactory::READER_CSV];

    /**
     * Formatted cell values of the first sheet, header row included.
     *
     * @return list<list<mixed>>
     *
     * @throws \InvalidArgumentException when the file is not a readable
     *                                   spreadsheet, or has values below row
     *                                   $maxDataRows + 1 or right of column
     *                                   MAX_COLUMNS
     */
    public static function rows(string $path, int $maxDataRows): array
    {
        $lastRow = $maxDataRows + 1;

        try {
            $reader = IOFactory::createReaderForFile($path, self::READERS);
        } catch (ReaderException) {
            throw new \InvalidArgumentException('Unsupported spreadsheet format. Use XLSX, XLS or CSV.');
        }
        if ($reader instanceof Csv) {
            // CSV has no cell types: identifiers and formula-looking values are text.
            $reader->setValueBinder(new StringValueBinder);
        }
        $reader->setReadFilter(new class($lastRow, self::MAX_COLUMNS) implements IReadFilter
        {
            public function __construct(private int $lastRow, private int $lastColumn) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= $this->lastRow
                    && Coordinate::columnIndexFromString($columnAddress) <= $this->lastColumn;
            }
        });
        // Cells that carry formatting but no value are neither counted nor loaded.
        $reader->setReadEmptyCells(false);

        try {
            $dimensions = [];
            foreach ($reader->listWorksheetInfo($path) as $info) {
                $dimensions[(string) $info['worksheetName']] = [(int) $info['totalRows'], (int) $info['totalColumns']];
            }
            if (count($dimensions) === 1) {
                // The usual file: refuse it before any cell is loaded.
                self::assertWithinLimits(array_values($dimensions), $maxDataRows);
            }
            $sheet = $reader->load($path)->getActiveSheet();
        } catch (ReaderException) {
            throw new \InvalidArgumentException('Could not read the spreadsheet.');
        }
        // Which sheet is read is known only now. One the pass above did not name is held to the largest.
        self::assertWithinLimits(
            isset($dimensions[$sheet->getTitle()]) ? [$dimensions[$sheet->getTitle()]] : array_values($dimensions),
            $maxDataRows,
        );

        $highestRow = min($sheet->getHighestDataRow(), $lastRow);
        $highestColumnIndex = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), self::MAX_COLUMNS);
        $range = 'A1:'.Coordinate::stringFromColumnIndex($highestColumnIndex).$highestRow;

        /** @var list<list<mixed>> $rows */
        $rows = $sheet->rangeToArray($range, null, false, true, false);

        foreach ($sheet->getCoordinates() as $coordinate) {
            $cell = $sheet->getCell($coordinate);
            if (! $cell->isFormula()) {
                continue;
            }
            [$column, $row] = Coordinate::indexesFromString($coordinate);
            if ($row > $highestRow || $column > $highestColumnIndex) {
                continue;
            }
            $saved = $cell->getOldCalculatedValue();
            $rows[$row - 1][$column - 1] = $saved === null ? null : NumberFormat::toFormattedString(
                $saved,
                $cell->getStyle()->getNumberFormat()->getFormatCode() ?? NumberFormat::FORMAT_GENERAL,
            );
        }

        return $rows;
    }

    /** @param  list<array{int, int}>  $dimensions  Rows and columns with values, per sheet. */
    private static function assertWithinLimits(array $dimensions, int $maxDataRows): void
    {
        foreach ($dimensions as [$rows, $columns]) {
            if ($rows > $maxDataRows + 1) {
                throw new \InvalidArgumentException('Row limit exceeded ('.$maxDataRows.'). Split the file into smaller ones.');
            }
            if ($columns > self::MAX_COLUMNS) {
                throw new \InvalidArgumentException('Column limit exceeded ('.self::MAX_COLUMNS.').');
            }
        }
    }
}
