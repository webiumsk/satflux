<?php

namespace App\Services\Invoicing\Accounting;

use DateTimeImmutable;
use InvalidArgumentException;

/** What the accountant package should contain. */
final class AccountantPackageOptions
{
    public const FORMAT_POHODA = 'pohoda';

    public const FORMAT_CSV = 'csv';

    /**
     * @param  list<string>  $formats
     */
    public function __construct(
        public readonly array $formats = [self::FORMAT_POHODA, self::FORMAT_CSV],
        public readonly bool $includePdf = true,
        public readonly bool $includeIsdoc = true,
        public readonly bool $includeUbl = false,
        public readonly bool $includeExpenseAttachments = true,
        public readonly ?DateTimeImmutable $from = null,
        public readonly ?DateTimeImmutable $to = null,
        /** Issued documents of the whole export left out by their number series - audit trail only, not printed in the package. */
        public readonly int $excludedSeriesDocuments = 0,
    ) {
        foreach ($this->formats as $format) {
            if (! in_array($format, [self::FORMAT_POHODA, self::FORMAT_CSV], true)) {
                throw new InvalidArgumentException("Unknown accountant export format: {$format}");
            }
        }

        if ($this->formats === [] && ! $this->includePdf && ! $this->includeIsdoc && ! $this->includeUbl && ! $this->includeExpenseAttachments) {
            throw new InvalidArgumentException('The accountant package would be empty - pick at least one format or content type.');
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        $date = static function (mixed $value): ?DateTimeImmutable {
            if ($value === null || $value === '') {
                return null;
            }

            try {
                return new DateTimeImmutable((string) $value);
            } catch (\Exception $exception) {
                throw new InvalidArgumentException("Invalid date option: {$value}", 0, $exception);
            }
        };

        return new self(
            formats: array_values(array_map('strval', (array) ($input['formats'] ?? [self::FORMAT_POHODA, self::FORMAT_CSV]))),
            includePdf: (bool) ($input['include_pdf'] ?? true),
            includeIsdoc: (bool) ($input['include_isdoc'] ?? true),
            includeUbl: (bool) ($input['include_ubl'] ?? false),
            includeExpenseAttachments: (bool) ($input['include_expense_attachments'] ?? true),
            from: $date($input['from'] ?? null),
            to: $date($input['to'] ?? null),
            excludedSeriesDocuments: max(0, (int) ($input['excluded_series_documents'] ?? 0)),
        );
    }

    public function withExcludedSeriesDocuments(int $count): self
    {
        return new self(
            formats: $this->formats,
            includePdf: $this->includePdf,
            includeIsdoc: $this->includeIsdoc,
            includeUbl: $this->includeUbl,
            includeExpenseAttachments: $this->includeExpenseAttachments,
            from: $this->from,
            to: $this->to,
            excludedSeriesDocuments: max(0, $count),
        );
    }

    public function wantsPohoda(): bool
    {
        return in_array(self::FORMAT_POHODA, $this->formats, true);
    }

    public function wantsCsv(): bool
    {
        return in_array(self::FORMAT_CSV, $this->formats, true);
    }
}
