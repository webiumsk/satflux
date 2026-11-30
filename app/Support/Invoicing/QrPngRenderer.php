<?php

namespace App\Support\Invoicing;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Process;

final class QrPngRenderer
{
    /** @return string|null data:image/png;base64,... for embedding in PDF */
    public static function dataUri(string $data, int $size = 200): ?string
    {
        if (class_exists(QRCode::class)) {
            try {
                $options = new QROptions([
                    'outputType' => QRCode::OUTPUT_IMAGE_PNG,
                    'scale' => max(4, (int) floor($size / 25)),
                    'imageBase64' => true,
                ]);
                $qr = new QRCode($options);

                return $qr->render($data);
            } catch (\Throwable) {
                // Try the local Node renderer when the optional PHP encoder is unavailable.
            }
        }

        try {
            // Pass bank details and private payment links to the local renderer over stdin.
            $result = Process::input(json_encode(['data' => $data, 'size' => $size], JSON_THROW_ON_ERROR))
                ->timeout(5)->run(['node', base_path('scripts/render-payment-qr.cjs')]);
            $rawOutput = $result->output();
            $output = trim($rawOutput);
            if ($result->successful() && strlen($rawOutput) <= 1_048_576
                && str_starts_with($output, 'data:image/png;base64,')) {
                $png = base64_decode(substr($output, 22), true);
                if (is_string($png) && str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
                    $dimensions = @getimagesizefromstring($png);
                    if ($dimensions && $dimensions[0] > 0 && $dimensions[0] <= 512 && $dimensions[1] > 0 && $dimensions[1] <= 512) {
                        return $output;
                    }
                }
            }
        } catch (\Throwable) {
            // Omit the QR when local rendering is unavailable.
        }

        return null;
    }
}
