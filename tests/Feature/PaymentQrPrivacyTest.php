<?php

namespace Tests\Feature;

use App\Support\Invoicing\QrPngRenderer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaymentQrPrivacyTest extends TestCase
{
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLbtAAAAABJRU5ErkJggg==';

    #[Test]
    public function existing_local_node_runtime_generates_a_real_payment_png_without_http(): void
    {
        if (getenv('PAYMENT_QR_NATIVE_TEST') !== '1') {
            $this->markTestSkipped('Set PAYMENT_QR_NATIVE_TEST=1 in a verified environment with the existing Node QR dependencies.');
        }
        Http::fake();
        $output = QrPngRenderer::dataUri('https://satflux.test/pay/e/synthetic-capability', 180);
        $this->assertIsString($output);
        $png = base64_decode(substr($output, 22), true);
        $dimensions = getimagesizefromstring($png);
        $this->assertSame([180, 180], [$dimensions[0], $dimensions[1]]);
        Http::assertNothingSent();
    }

    #[Test]
    public function private_payment_capabilities_use_local_stdin_and_never_external_http(): void
    {
        Http::fake();
        Process::fake(['*' => Process::result(output: self::PNG)]);
        $capability = 'https://satflux.test/pay/e/'.str_repeat('a', 64);
        $this->assertSame(self::PNG, QrPngRenderer::dataUri($capability, 180));
        Process::assertRan(fn ($process) => $process->command === ['node', base_path('scripts/render-payment-qr.cjs')]
            && json_decode($process->input, true) === ['data' => $capability, 'size' => 180]
            && $process->timeout === 5);
        Http::assertNothingSent();
    }

    #[Test]
    public function local_failure_omits_the_qr_without_sending_payment_data(): void
    {
        Http::fake();
        Process::fake(['*' => Process::result(exitCode: 1)]);
        $this->assertNull(QrPngRenderer::dataUri('https://satflux.test/pay/e/private', 180));
        Http::assertNothingSent();
    }

    #[Test]
    public function malformed_or_oversized_local_output_is_rejected(): void
    {
        Http::fake();
        foreach (['data:image/png;base64,'.base64_encode('not a PNG'), str_repeat('a', 1_048_577)] as $output) {
            Process::fake(['*' => Process::result(output: $output)]);
            $this->assertNull(QrPngRenderer::dataUri('private', 180));
        }
        Http::assertNothingSent();
    }

    #[Test]
    public function bank_payment_data_uses_local_stdin_without_http(): void
    {
        Http::fake();
        Process::fake(['*' => Process::result(output: self::PNG)]);
        $transfer = "BCD\n002\n1\nSCT\n\nExample Supplier\nDE89370400440532013000\nEUR123.45\n\n\nInvoice 1001";
        $this->assertSame(self::PNG, QrPngRenderer::dataUri($transfer));
        Process::assertRan(fn ($process) => $process->command === ['node', base_path('scripts/render-payment-qr.cjs')]
            && json_decode($process->input, true) === ['data' => $transfer, 'size' => 200]);
        Http::assertNothingSent();
    }
}
