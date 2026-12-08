<?php

namespace App\Support\Invoicing\Pdf;

use Exception;
use Smalot\PdfParser\RawData\FilterHelper;

final class ExpensePdfFilter extends FilterHelper
{
    protected function decodeFilterFlateDecode(string $data, int $decodeMemoryLimit): ?string
    {
        try {
            return parent::decodeFilterFlateDecode($data, $decodeMemoryLimit);
        } catch (Exception $exception) {
            // Smalot 2.14 rejects even a successfully decoded empty content stream.
            // zlib ignores trailing bytes, so removing the final byte must invalidate it.
            if (@gzuncompress($data, 1) === '' && @gzuncompress(substr($data, 0, -1), 1) === false) {
                return '';
            }

            throw $exception;
        }
    }
}
