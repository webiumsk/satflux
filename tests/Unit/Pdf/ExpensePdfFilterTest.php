<?php

namespace Tests\Unit\Pdf;

use App\Support\Invoicing\Pdf\ExpensePdfFilter;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExpensePdfFilterTest extends TestCase
{
    #[Test]
    public function decodes_complete_flate_streams_including_empty_content(): void
    {
        $filter = new ExpensePdfFilter;
        foreach (['', 'PDF text'] as $content) {
            $this->assertSame($content, $filter->decodeFilter('FlateDecode', gzcompress($content), 8));
        }
    }

    /** @return array<string, array{string}> */
    public static function invalidStreams(): array
    {
        $empty = gzcompress('');

        return [
            'corrupt stream' => ['invalid'],
            'truncated empty stream' => [substr($empty, 0, -1)],
            'empty stream with trailing bytes' => [$empty.'invalid'],
            'output exceeds limit' => [gzcompress('longer than eight')],
        ];
    }

    #[Test]
    #[DataProvider('invalidStreams')]
    public function preserves_flate_decoding_failures(string $stream): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('decodeFilterFlateDecode: invalid data');
        (new ExpensePdfFilter)->decodeFilter('FlateDecode', $stream, 8);
    }
}
