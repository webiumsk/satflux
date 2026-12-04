<?php

namespace App\Support\Invoicing;

use Illuminate\Support\Facades\File;

/**
 * Per-company email delivery and document email/SMS templates.
 */
final class CompanyEmailSettings
{
    public const DELIVERY_SYSTEM = 'system';

    public const DELIVERY_SMTP = 'smtp';

    public const DELIVERY_GMAIL = 'gmail';

    public const DELIVERY_OFFICE = 'office';

    /** @var list<string> */
    public const TEMPLATE_KEYS = [
        'invoice',
        'settlement_invoice',
        'invoice_from_proforma',
        'credit_note',
        'proforma',
        'quote',
        'delivery_note',
        'order_received',
        'order_issued',
        'reminder_sms',
        'reminder_email',
        'dunning_sms',
        'dunning_email',
        'thank_you',
    ];

    public const DEFAULTS = [
        'delivery_method' => self::DELIVERY_SYSTEM,
        'smtp' => [
            'username' => null,
            'password_encrypted' => null,
            'host' => null,
            'port' => null,
            'from_name' => null,
            'encryption' => 'tls',
            'use_smtp_email_as_from' => true,
        ],
        'templates' => [],
    ];

    /**
     * @param  array<string, mixed>  $values
     */
    public function __construct(public array $values = []) {}

    /**
     * @param  array<string, mixed>|null  $stored
     */
    public static function from(?array $stored): self
    {
        $stored = $stored ?? [];
        $templates = array_merge(self::defaultTemplates(), is_array($stored['templates'] ?? null) ? $stored['templates'] : []);
        $smtp = array_merge(self::DEFAULTS['smtp'], is_array($stored['smtp'] ?? null) ? $stored['smtp'] : []);

        return new self([
            'delivery_method' => $stored['delivery_method'] ?? self::DEFAULTS['delivery_method'],
            'smtp' => $smtp,
            'templates' => $templates,
        ]);
    }

    /**
     * @return array<string, array{subject: string, body: string}>
     */
    public static function defaultTemplates(): array
    {
        return self::localizedTemplates()['sk'];
    }

    /**
     * @return array<string, array<string, array{subject: string, body: string}>>
     */
    public static function localizedTemplates(): array
    {
        static $catalog;

        return $catalog ??= json_decode(
            File::get(resource_path('data/company-email-templates.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }
}
