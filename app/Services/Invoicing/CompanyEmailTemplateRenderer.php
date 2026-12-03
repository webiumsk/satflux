<?php

namespace App\Services\Invoicing;

use App\Models\BusinessDocument;
use App\Models\Company;
use App\Models\User;
use App\Support\Invoicing\CompanyEmailSettings;
use App\Support\Invoicing\IsoCountryCode;
use App\Support\Invoicing\PlaceholderLegacyAliases;

class CompanyEmailTemplateRenderer
{
    public function render(
        Company $company,
        string $templateKey,
        BusinessDocument $document,
        ?User $sender = null,
    ): array {
        $document->loadMissing('contact', 'company', 'sourceDocument');
        $country = IsoCountryCode::normalize($document->resolvedBuyer()?->country);
        $locale = match ($country) {
            'SK' => 'sk',
            'CZ' => 'cs',
            'AT', 'CH', 'DE', 'LI' => 'de',
            'AR', 'BO', 'CL', 'CO', 'CR', 'CU', 'DO', 'EC', 'ES', 'GQ', 'GT',
            'HN', 'MX', 'NI', 'PA', 'PE', 'PR', 'PY', 'SV', 'UY', 'VE' => 'es',
            default => 'en',
        };

        $replacements = $this->replacements($company, $document, $sender);
        $variants = [];
        $stockFields = ['subject' => [], 'body' => []];
        foreach (CompanyEmailSettings::localizedTemplates() as $language => $templates) {
            $template = $templates[$templateKey] ?? ['subject' => '', 'body' => ''];
            foreach ($template as $field => $text) {
                $variants[$language][$field] = $this->applyTokens($text, $replacements);
                $stockFields[$field][] = $text;
            }
        }

        $selected = $variants[$locale];
        $stored = $company->getAttribute('email_settings')['templates'][$templateKey] ?? [];
        // Older settings saves include the stock text even for untouched fields.
        foreach (array_keys($selected) as $field) {
            $override = $stored[$field] ?? null;
            if (is_string($override) && trim($override) !== '' && ! in_array($override, $stockFields[$field], true)) {
                $selected[$field] = $this->applyTokens($override, $replacements);
            }
        }

        return [...$selected, 'locale' => $locale, 'variants' => $variants];
    }

    /**
     * @return array<string, string>
     */
    protected function replacements(Company $company, BusinessDocument $document, ?User $sender): array
    {
        $contact = $document->resolvedBuyer();
        $payUrl = app(BusinessDocumentPaymentTokenService::class);
        $payUrl->ensureForDocument($document);
        $onlinePay = $payUrl->payUrl($document) ?? '';

        return PlaceholderLegacyAliases::merge([
            '#MY_COMPANY#' => $company->displayName(),
            '#SENDER_NAME#' => $sender?->name ?? $company->issuer_name ?? '',
            '#CLIENT_NAME#' => $contact?->name ?? '',
            '#TITLE#' => $document->title ?? '',
            '#NUMBER#' => $document->number ?? '',
            '#PROFORMA_NUMBER#' => $document->sourceDocument?->number ?? '',
            '#ORDER_NUMBER#' => '',
            '#DELIVERY_DATE#' => $document->delivery_date?->format('d.m.Y') ?? '',
            '#VALID_UNTIL#' => $document->due_date?->format('d.m.Y') ?? '',
            '#NOTE_ABOVE#' => $document->note_above_lines ?? '',
            '#AMOUNT#' => number_format((float) $document->total, 2, ',', ' ').' '.($document->currency ?? 'EUR'),
            '#PAID_AMOUNT#' => number_format((float) ($document->amount_paid ?? 0), 2, ',', ' '),
            '#LAST_PAYMENT#' => '',
            '#DUE_DATE#' => $document->due_date?->format('d.m.Y') ?? '',
            '#PAYMENT_METHOD#' => '',
            '#IBAN#' => $company->iban ?? '',
            '#ACCOUNT#' => $company->bank_account ?? $company->iban ?? '',
            '#VARIABLE_SYMBOL#' => $document->variable_symbol ?? '',
            '#CONSTANT_SYMBOL#' => $document->constant_symbol ?? '',
            '#SPECIFIC_SYMBOL#' => $document->specific_symbol ?? '',
            '#ONLINE_PAYMENT#' => $onlinePay,
            '#QR#' => '',
        ]);
    }

    /**
     * @param  array<string, string>  $replacements
     */
    protected function applyTokens(string $text, array $replacements): string
    {
        return str_replace(array_keys($replacements), array_values($replacements), $text);
    }
}
