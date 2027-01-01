<?php

namespace Tests\Unit\Services\BtcPay;

use App\Services\BtcPay\Apps\PosUpdatePayloadBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PosUpdatePayloadBuilderTest extends TestCase
{
    #[Test]
    public function it_maps_btcpay_24_pos_tax_fields(): void
    {
        $builder = new PosUpdatePayloadBuilder;

        $payload = $builder->build([
            'appName' => 'Cafe PoS',
            'taxIncludedInPrice' => true,
            'tipTaxRate' => '10',
            'defaultTaxRate' => '20',
        ]);

        $this->assertTrue($payload['taxIncludedInPrice']);
        $this->assertSame('10', $payload['tipTaxRate']);
        $this->assertSame('20', $payload['defaultTaxRate']);
    }

    #[Test]
    public function it_sends_null_tip_tax_rate_to_clear_tip_tax(): void
    {
        $builder = new PosUpdatePayloadBuilder;

        $payload = $builder->build([
            'tipTaxRate' => null,
        ]);

        $this->assertArrayHasKey('tipTaxRate', $payload);
        $this->assertNull($payload['tipTaxRate']);
    }

    #[Test]
    #[DataProvider('buttonTexts')]
    public function it_keeps_pay_button_texts_within_the_btcpay_251_limit(string $text, string $expected): void
    {
        $payload = (new PosUpdatePayloadBuilder)->build([
            'fixedAmountPayButtonText' => $text,
            'customAmountPayButtonText' => $text,
        ]);

        $this->assertSame($expected, $payload['fixedAmountPayButtonText']);
        $this->assertSame($expected, $payload['customAmountPayButtonText']);
    }

    /**
     * Same cases as resources/js/__tests__/posButtonText.test.ts.
     *
     * @return array<string, array{string, string}>
     */
    public static function buttonTexts(): array
    {
        return [
            'empty' => ['', ''],
            'default' => ['Buy for {0}', 'Buy for {0}'],
            'at the limit' => [str_repeat('á', 30), str_repeat('á', 30)],
            'over the limit' => [str_repeat('á', 31), str_repeat('á', 30)],
            'cut inside the placeholder' => ['Zaplatiť bitcoinom teraz za {0} hneď', 'Zaplatiť bitcoinom teraz za'],
            'emoji across the limit' => [str_repeat('a', 29).'🎉 pay', str_repeat('a', 29)],
            'only emoji' => [str_repeat('🎉', 16), str_repeat('🎉', 15)],
            'space at the limit' => [str_repeat('a', 29).' pay', str_repeat('a', 29)],
            'non-breaking space at the limit' => [str_repeat('a', 29)."\u{00A0}pay", str_repeat('a', 29)],
            'mixed whitespace before the placeholder' => [str_repeat('a', 25)." \u{202F}\u{FEFF}{0} now", str_repeat('a', 25)],
        ];
    }

    #[Test]
    #[DataProvider('tipTextConfigs')]
    public function it_preserves_canonical_and_legacy_tip_text_values(array $config, ?string $expected): void
    {
        $payload = (new PosUpdatePayloadBuilder)->build($config);

        $this->assertArrayHasKey('tipText', $payload);
        $this->assertSame($expected, $payload['tipText']);
    }

    /**
     * Exercise canonical precedence and explicit resets in the Greenfield request.
     *
     * @return array<string, array{array<string, mixed>, ?string}>
     */
    public static function tipTextConfigs(): array
    {
        return [
            'canonical' => [['tipText' => 'Current message'], 'Current message'],
            'legacy' => [['tipsMessage' => 'Edited message'], 'Edited message'],
            'canonical null' => [['tipsMessage' => 'Stale message', 'tipText' => null], null],
            'canonical empty' => [['tipsMessage' => 'Stale message', 'tipText' => ''], ''],
            'legacy null' => [['tipsMessage' => null], null],
        ];
    }

    /**
     * Preserve supported settings that are not represented by editor controls.
     *
     * @param  array<string, mixed>  $config
     */
    #[Test]
    #[DataProvider('unrepresentedSettings')]
    public function it_preserves_tip_percentages_and_form_id(array $config): void
    {
        $payload = (new PosUpdatePayloadBuilder)->build($config + [
            'id' => 'untrusted-app-id',
            'storeId' => 'untrusted-store-id',
            'unknownSetting' => ['doNotForward' => true],
        ]);

        foreach ($config as $key => $value) {
            $this->assertArrayHasKey($key, $payload);
            $this->assertSame($value, $payload[$key]);
        }
        $this->assertArrayNotHasKey('id', $payload);
        $this->assertArrayNotHasKey('storeId', $payload);
        $this->assertArrayNotHasKey('unknownSetting', $payload);
    }

    /**
     * Distinguish deliberate resets from nonempty values, including a zero tip.
     *
     * @return array<string, array{array<string, mixed>}>
     */
    public static function unrepresentedSettings(): array
    {
        return [
            'configured' => [['customTipPercentages' => [0, 5, 20], 'formId' => 'synthetic-form']],
            'empty' => [['customTipPercentages' => [], 'formId' => '']],
            'null reset' => [['customTipPercentages' => null, 'formId' => null]],
        ];
    }
}
