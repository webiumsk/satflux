<?php

namespace App\Support\Invoicing\Pdf;

/**
 * Rewrites common PDF text layouts into "label: value" rows.
 *
 * A PDF stores no reading order. The same field table can be extracted with a
 * label glued to its value, with a heading in place of a label, or as a column
 * of labels followed by a column of values. Each rule undoes one such layout,
 * so the field mapper needs only one row format per field. A rule leaves the
 * text unchanged unless a row fits it exactly.
 */
final class ExpensePdfTextLayout
{
    // Upper case only: a lower-case word after a heading is prose or a glued label, not a document number.
    private const IDENTIFIER = '(?-i:[A-Z0-9][A-Z0-9\/._*-]{0,63})';

    // A longer run of label rows is not one field table. It is left unpaired as a whole, which also bounds the work.
    private const MAX_LABEL_ROWS = 12;

    /** "Invoice numberAB12-0042" and "Invoice #0042": separate the label from the identifier. */
    public static function separateJoinedIdentifiers(string $text, string $labels): string
    {
        return (string) preg_replace(
            '/(^|[\n\t])([ ]*(?:'.$labels.'))(?=(?-i:(?=[A-Z0-9\/._-]*[0-9])[A-Z0-9][A-Z0-9\/._-]{3,63})(?:[ \t\n]|$))/iu',
            '$1$2 ',
            $text
        );
    }

    /**
     * "Invoice 20260042" on a row of its own: the heading carries the document number.
     *
     * @param  callable(string): bool  $isDate
     */
    public static function labelHeadingIdentifiers(string $text, string $headings, callable $isDate): string
    {
        return (string) preg_replace_callback(
            '/(^|[\n\t])[ ]*(?:'.$headings.')[ ]+(?:#[ ]*)?('.self::IDENTIFIER.')[ ]*(?=[\n\t]|$)/iu',
            static fn (array $row): string => preg_match_all('/\d/', $row[2]) < 3 || preg_match('/^(?:19|20)\d{2}$/D', $row[2]) || $isDate($row[2])
                ? $row[0]
                : $row[1].'Invoice no.: '.$row[2],
            $text
        );
    }

    /** "Amount due EUR: 49.98": move the currency code behind the amount. */
    public static function moveLabelCurrencies(string $text, string $currencies): string
    {
        return (string) preg_replace(
            '/(^|[\n\t])([^\n\t:]{3,48}?)[ ]+((?-i:'.$currencies.'))[ ]*:[ ]*([+-]?\d[\d .,]*?)[ ]*(?=[\n\t]|$)/u',
            '$1$2: $4 $3',
            $text
        );
    }

    /**
     * A column of bare labels followed by a column of their values: pair them row by row.
     *
     * The pairing is used only when every label with a typed value, such as a date,
     * receives a valid one. Leading untyped rows of the label run can be section headings.
     * When typed labels cannot be paired, the value below the column belongs to none of them.
     *
     * @param  callable(string $label, string $value): ?bool  $accepts  Null for a label without a typed value.
     */
    public static function pairLabelColumns(string $text, callable $accepts): string
    {
        $lines = explode("\n", $text);
        $count = count($lines);
        $label = static fn (string $line): ?string => preg_match('/^\h*(\p{L}[^\n\t\f:]{1,47}?)\h*:\h*$/u', $line, $match) ? $match[1] : null;
        $typed = static fn (string $name): bool => $accepts($name, '') !== null;
        $result = [];
        for ($index = 0; $index < $count; $index++) {
            $labels = [];
            while ($index + count($labels) < $count && ($name = $label($lines[$index + count($labels)])) !== null) {
                $labels[] = $name;
            }
            $rows = count($labels);
            if ($rows < 2) {
                $result[] = $lines[$index];

                continue;
            }
            $paired = null;
            for ($skip = 0; $rows <= self::MAX_LABEL_ROWS && $rows - $skip >= 2 && $paired === null && ($skip === 0 || ! $typed($labels[$skip - 1])); $skip++) {
                $paired = self::pairedRows(array_slice($labels, $skip), array_slice($lines, $index + $rows, $rows - $skip), $accepts);
                if ($paired !== null) {
                    array_push($result, ...array_slice($lines, $index, $skip), ...$paired);
                    $index += 2 * $rows - $skip - 1;
                }
            }
            if ($paired === null) {
                array_push($result, ...array_slice($lines, $index, $rows));
                if ($typed($labels[$rows - 1]) && count(array_filter($labels, $typed)) > 1) {
                    $result[] = '';
                }
                $index += $rows - 1;
            }
        }

        return implode("\n", $result);
    }

    /**
     * @param  list<string>  $labels
     * @param  list<string>  $values
     * @param  callable(string, string): ?bool  $accepts
     * @return ?list<string>
     */
    private static function pairedRows(array $labels, array $values, callable $accepts): ?array
    {
        if (count($values) !== count($labels)) {
            return null;
        }
        $typed = 0;
        $rows = [];
        foreach ($labels as $position => $name) {
            $value = trim($values[$position]);
            if ($value === '' || preg_match('/[\t\f]|:$/u', $value)) {
                return null;
            }
            $accepted = $accepts($name, $value);
            if ($accepted === false) {
                return null;
            }
            $typed += (int) ($accepted === true);
            $rows[] = $name.': '.$value;
        }

        return $typed > 0 ? $rows : null;
    }
}
