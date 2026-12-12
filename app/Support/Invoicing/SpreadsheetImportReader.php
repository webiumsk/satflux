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
 * - cells past the row and column budget are never materialised, however
 *   large the sheet claims to be;
 * - formulas are never calculated. A formula cell yields the result its
 *   author's spreadsheet program saved with it, formatted like any other cell.
 */
final class SpreadsheetImportReader
{
    public const MAX_COLUMNS = 256;

    private const READERS = [IOFactory::READER_XLSX, IOFactory::READER_XLS, IOFactory::READER_CSV];

    /**
     * Formatted cell values of the first sheet, header row included. At most
     * one row more than the header plus $maxDataRows is returned, so the
     * caller can still tell that the file held more than it accepts.
     *
     * @return list<list<mixed>>
     */
    public static function rows(string $path, int $maxDataRows): array
    {
        $lastRow = $maxDataRows + 2;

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

        try {
            $sheet = $reader->load($path)->getActiveSheet();
        } catch (ReaderException) {
            throw new \InvalidArgumentException('Could not read the spreadsheet.');
        }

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
}
