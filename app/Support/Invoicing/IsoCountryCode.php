<?php

namespace App\Support\Invoicing;

use Illuminate\Support\Facades\File;
use Normalizer;

final class IsoCountryCode
{
    /**
     * Normalize stored country labels to ISO 3166-1 alpha-2 for API validation.
     */
    public static function normalize(?string $country): ?string
    {
        $text = trim((string) ($country ?? ''));
        if ($text === '') {
            return null;
        }

        if (strlen($text) === 2) {
            return strtoupper($text);
        }

        static $countryNames;
        $countryNames ??= json_decode(
            File::get(resource_path('data/invoicing-country-names.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $key = Normalizer::normalize(mb_strtolower($text), Normalizer::FORM_D);
        $key = preg_replace('/\p{M}/u', '', (string) $key);

        return $countryNames[$key] ?? null;
    }
}
