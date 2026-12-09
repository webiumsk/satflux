<?php

namespace Tests\Unit;

use App\Support\Invoicing\Pdf\ExpensePdfTextLayout;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ExpensePdfTextLayoutTest extends TestCase
{
    /** A date label accepts only an ISO date. Other labels have no typed value. */
    private function pair(string $text): string
    {
        return ExpensePdfTextLayout::pairLabelColumns($text, static fn (string $label, string $value): ?bool => str_contains($label, 'date')
            ? (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) : null);
    }

    #[Test]
    public function separates_only_an_upper_case_identifier_from_its_label(): void
    {
        $labels = 'invoice\h+(?:number|#)';
        $this->assertSame("Invoice number AB12-0042\n", ExpensePdfTextLayout::separateJoinedIdentifiers("Invoice numberAB12-0042\n", $labels));
        $this->assertSame('Invoice # 100042', ExpensePdfTextLayout::separateJoinedIdentifiers('Invoice #100042', $labels));
        foreach (['Invoice numbering', 'Invoice numberAB12-0042pending', 'See Invoice numberAB12-0042', 'Invoice numberAB'] as $text) {
            $this->assertSame($text, ExpensePdfTextLayout::separateJoinedIdentifiers($text, $labels));
        }
    }

    #[Test]
    public function labels_a_heading_identifier_and_leaves_dates_years_and_prose(): void
    {
        $label = static fn (string $text): string => ExpensePdfTextLayout::labelHeadingIdentifiers($text, 'invoice', static fn (string $value): bool => $value === '2026-12-04');
        $this->assertSame("Paid\nInvoice no.: 20260103\nDue", $label("Paid\nInvoice 20260103\nDue"));
        $this->assertSame("Total\tInvoice no.: INV-0042\tPage 1", $label("Total\tInvoice #INV-0042\tPage 1"));
        foreach (['Invoice 2026-12-04', 'Invoice 2026', 'Invoice 12', 'Invoice summary', 'Invoice overdue123', 'Invoice 20260103 is overdue', 'Your invoice 20260103'] as $text) {
            $this->assertSame($text, $label($text));
        }
    }

    #[Test]
    public function moves_a_currency_code_from_the_label_behind_the_amount(): void
    {
        $this->assertSame("Amount due: 49.98 EUR\nNext", ExpensePdfTextLayout::moveLabelCurrencies("Amount due EUR: 49.98\nNext", 'EUR|USD'));
        foreach (['EUR IBAN: SK6807200002891987426353', 'Amount due EUR: unknown', 'Amount due eur: 49.98'] as $text) {
            $this->assertSame($text, ExpensePdfTextLayout::moveLabelCurrencies($text, 'EUR|USD'));
        }
    }

    #[Test]
    public function pairs_a_label_column_only_when_typed_values_fit(): void
    {
        $this->assertSame("Issue date: 2026-11-01\nNote: paid by card\nDue date: 2026-11-15\nEnd",
            $this->pair("Issue date:\nNote:\nDue date:\n2026-11-01\npaid by card\n2026-11-15\nEnd"));
        // A leading untyped row can be a section heading.
        $this->assertSame("Terms:\nIssue date: 2026-11-01\nDue date: 2026-11-15",
            $this->pair("Terms:\nIssue date:\nDue date:\n2026-11-01\n2026-11-15"));
        // Untyped labels alone give no evidence of a column layout.
        $this->assertSame("Seller:\nBuyer:\nFirst Ltd.\nSecond Ltd.", $this->pair("Seller:\nBuyer:\nFirst Ltd.\nSecond Ltd."));
    }

    #[Test]
    public function an_unpaired_typed_column_is_detached_from_the_value_below_it(): void
    {
        // The missing value makes every remaining row ambiguous, so the last label must not take the first value.
        $this->assertSame("Issue date:\nDelivery date:\nDue date:\n\n2026-11-01\n2026-11-15\nNote",
            $this->pair("Issue date:\nDelivery date:\nDue date:\n2026-11-01\n2026-11-15\nNote"));
        // A typed label is never skipped as a heading.
        $this->assertSame("Issue date:\nDue date:\n\n2026-11-15\nNote", $this->pair("Issue date:\nDue date:\n2026-11-15\nNote"));
        // An untyped last label keeps its adjacent value.
        $this->assertSame("Issue date:\nDue date:\nSeller:\nFirst Ltd.\nStreet 1\nTown", $this->pair("Issue date:\nDue date:\nSeller:\nFirst Ltd.\nStreet 1\nTown"));
        $this->assertSame("Issue date: 2026-11-01\nTotal", $this->pair("Issue date: 2026-11-01\nTotal"));
    }

    #[Test]
    public function a_label_run_over_the_limit_is_left_unpaired_as_a_whole(): void
    {
        $labels = static fn (int $untyped): string => str_repeat("Note:\n", $untyped)."Issue date:\nDue date:\n";
        $values = static fn (int $untyped): string => str_repeat("text\n", $untyped)."2026-11-01\n2026-11-15";
        // Twelve rows are still one table.
        $this->assertSame(str_repeat("Note: text\n", 10)."Issue date: 2026-11-01\nDue date: 2026-11-15", $this->pair($labels(10).$values(10)));
        // The labels past the limit must not start a column of their own and take the first values.
        $this->assertSame($labels(11)."\n".$values(11), $this->pair($labels(11).$values(11)));
        $this->assertSame($labels(11)."\n2026-11-01\n2026-11-15", $this->pair($labels(11)."2026-11-01\n2026-11-15"));
    }
}
