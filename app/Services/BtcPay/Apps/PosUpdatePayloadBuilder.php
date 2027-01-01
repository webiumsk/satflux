<?php

namespace App\Services\BtcPay\Apps;

use Illuminate\Support\Facades\Log;

/**
 * Maps satflux PoS (and other non-crowdfund) app config to the Greenfield
 * PUT body. Extracted verbatim from AppService::updateApp.
 */
class PosUpdatePayloadBuilder
{
    /** BTCPay 2.5.1 rejects longer pay button texts (PR btcpayserver#7951). */
    public const MAX_BUTTON_TEXT_LENGTH = 30;

    public const BUTTON_TEXT_FIELDS = ['fixedAmountPayButtonText', 'customAmountPayButtonText'];

    /**
     * Shorten a pay button text the way BTCPay does on the storefront, in UTF-16
     * units, without leaving a part of the `{0}` price placeholder behind.
     * Keep in sync with resources/js/utils/posButtonText.ts.
     */
    public static function limitButtonText(string $text): string
    {
        $utf16Length = fn (string $value): int => intdiv(strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')), 2);
        if ($utf16Length($text) <= self::MAX_BUTTON_TEXT_LENGTH) {
            return $text;
        }

        $text = mb_substr($text, 0, self::MAX_BUTTON_TEXT_LENGTH);
        while ($utf16Length($text) > self::MAX_BUTTON_TEXT_LENGTH) {
            $text = mb_substr($text, 0, -1);
        }

        // The class is the whitespace JavaScript's trimEnd() removes; rtrim() leaves a non-breaking space.
        return preg_replace(['/\{0?\z/u', '/[\t-\r\p{Z}\x{FEFF}]+\z/u'], '', $text);
    }

    /**
     * @return array PUT body for /api/v1/apps/pos/{appId}
     */
    public function build(array $config): array
    {
        $filteredConfig = [];

        $fieldMapping = [
            'appName' => 'appName',
            'archived' => 'archived',
            'title' => 'title',
            'description' => 'description',
            'defaultView' => 'defaultView',
            'currency' => 'currency',
            'showItems' => 'showItems',
            'showCustomAmount' => 'showCustomAmount',
            'showDiscount' => 'showDiscount',
            'showSearch' => 'showSearch',
            'showCategories' => 'showCategories',
            'enableTips' => 'enableTips',
            'tipsMessage' => 'tipText', // BTCPay uses 'tipText'
            'tipText' => 'tipText',
            'customTipPercentages' => 'customTipPercentages',
            'defaultTaxRate' => 'defaultTaxRate',
            'tipTaxRate' => 'tipTaxRate',
            'taxIncludedInPrice' => 'taxIncludedInPrice',
            'fixedAmountPayButtonText' => 'fixedAmountPayButtonText',
            'customAmountPayButtonText' => 'customAmountPayButtonText',
            'htmlLang' => 'htmlLang',
            'htmlMetaTags' => 'htmlMetaTags',
            'redirectUrl' => 'redirectUrl',
            'redirectAutomatically' => 'redirectAutomatically',
            'notificationUrl' => 'notificationUrl',
            'formId' => 'formId',
        ];

        foreach ($fieldMapping as $ourField => $btcpayField) {
            if (array_key_exists($ourField, $config)) {
                $value = $config[$ourField];
                // Keep explicit nullable values so callers can reset these settings.
                if (in_array($ourField, ['tipTaxRate', 'tipsMessage', 'tipText', 'customTipPercentages', 'formId'], true) && $value === null) {
                    $filteredConfig[$btcpayField] = null;

                    continue;
                }
                if (is_string($value) && in_array($btcpayField, self::BUTTON_TEXT_FIELDS, true)) {
                    $value = self::limitButtonText($value);
                }
                // Skip null values (but keep empty strings, 0, false, and empty arrays)
                if ($value !== null) {
                    $filteredConfig[$btcpayField] = $value;
                }
            }
        }

        // Map requestCustomerData to request field.
        // BTCPay expects: "email", "name", or "email,name" (comma-separated);
        // the 'request' field is required, so always include it.
        if (isset($config['requestCustomerData'])) {
            $requestValue = $config['requestCustomerData'];
            $requestMapping = [
                'email' => 'email',
                'name' => 'name',
                'email_name' => 'email,name',
                '' => '',
            ];
            $filteredConfig['request'] = $requestMapping[$requestValue] ?? ($requestValue ?: '');
        } else {
            $filteredConfig['request'] = '';
        }

        // Template must be a valid JSON string or array (not double-encoded)
        if (isset($config['template'])) {
            $template = $config['template'];
            if ($template !== null && $template !== '') {
                if (is_string($template)) {
                    $decoded = json_decode($template, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        $filteredConfig['template'] = json_encode(AppItemTemplateNormalizer::normalizePriceTypes($decoded));
                    } elseif (json_last_error() === JSON_ERROR_NONE) {
                        $filteredConfig['template'] = $template;
                    } else {
                        Log::warning('Invalid JSON in template field, attempting to fix', [
                            'template' => substr($template, 0, 100),
                        ]);
                        $filteredConfig['template'] = json_encode([$template]);
                    }
                } elseif (is_array($template)) {
                    $filteredConfig['template'] = json_encode(AppItemTemplateNormalizer::normalizePriceTypes($template));
                }
            }
        }

        return $filteredConfig;
    }
}
