<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function csp_header_is_absent_when_disabled(): void
    {
        config(['security.csp.enabled' => false]);

        $response = $this->get('/');

        $response->assertHeaderMissing('Content-Security-Policy');
        $response->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    #[Test]
    public function csp_report_only_header_is_sent_during_rollout(): void
    {
        config(['security.csp.enabled' => true, 'security.csp.report_only' => true]);

        $response = $this->get('/');

        $response->assertHeaderMissing('Content-Security-Policy');
        $policy = $response->headers->get('Content-Security-Policy-Report-Only');
        $this->assertNotNull($policy);
        $this->assertStringContainsString("script-src 'self'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
    }

    #[Test]
    public function csp_is_enforced_when_report_only_is_off(): void
    {
        config(['security.csp.enabled' => true, 'security.csp.report_only' => false]);

        $response = $this->get('/');

        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($policy);
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
        // YouTube embeds (landing video, documentation) must stay allowed
        $this->assertStringContainsString('https://www.youtube-nocookie.com', $policy);
    }

    #[Test]
    public function enabled_turnstile_has_scoped_script_and_frame_sources_without_loosening_connect_policy(): void
    {
        config([
            'security.csp.enabled' => true,
            'security.csp.report_only' => false,
            'turnstile.enabled' => true,
        ]);

        $policy = (string) $this->get('/register')->headers->get('Content-Security-Policy');
        foreach (['script-src', 'frame-src'] as $directive) {
            preg_match('/'.preg_quote($directive, '/').' ([^;]+)/', $policy, $matches);
            $this->assertStringContainsString('https://challenges.cloudflare.com', $matches[1] ?? '');
        }
        preg_match('/connect-src ([^;]+)/', $policy, $connect);
        $this->assertStringNotContainsString('https://challenges.cloudflare.com', $connect[1] ?? '');
        $this->assertStringNotContainsString("'unsafe-eval'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
    }

    #[Test]
    public function disabled_turnstile_does_not_expand_csp_sources(): void
    {
        config([
            'security.csp.enabled' => true,
            'security.csp.report_only' => false,
            'turnstile.enabled' => false,
        ]);

        $policy = (string) $this->get('/register')->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('https://challenges.cloudflare.com', $policy);
    }

    #[Test]
    public function connect_src_is_an_explicit_allowlist_not_bare_wildcards(): void
    {
        config([
            'security.csp.enabled' => true,
            'security.csp.report_only' => false,
            'security.csp.evolu_relay_url' => 'wss://relay.example.com',
            'services.btcpay.public_url' => 'https://pay.example.com',
        ]);

        $policy = $this->get('/')->headers->get('Content-Security-Policy');

        // The connect-src directive must not fall back to bare https:/wss:.
        preg_match('/connect-src ([^;]+)/', (string) $policy, $m);
        $connect = $m[1] ?? '';
        $this->assertStringContainsString("'self'", $connect);
        $this->assertStringContainsString('https://pay.example.com', $connect);
        $this->assertStringContainsString('wss://relay.example.com', $connect);
        // The relay host serves the usage endpoint over HTTPS too.
        $this->assertStringContainsString('https://relay.example.com', $connect);
        $this->assertStringNotContainsString(' https: ', " {$connect} ");
        $this->assertStringNotContainsString(' wss: ', " {$connect} ");
    }

    /** Scanned receipts are verified by the browser, so no receipt passes through this server. */
    #[Test]
    public function connect_src_allows_the_receipt_verification_service(): void
    {
        config(['security.csp.enabled' => true, 'security.csp.report_only' => false]);

        $policy = (string) $this->get('/')->headers->get('Content-Security-Policy');
        $this->assertSame(1, substr_count($policy, 'https://ekasa.financnasprava.sk'));
        preg_match('/connect-src ([^;]+)/', $policy, $m);
        $this->assertStringContainsString('https://ekasa.financnasprava.sk', $m[1] ?? '');
    }

    /**
     * The camera is allowed only for the documents of the camera routes. The router
     * loads a new document for them (`meta.camera`), so both lists must agree.
     */
    #[Test]
    public function nginx_allows_the_camera_only_on_the_camera_routes(): void
    {
        $uuid = '0f8fad5b-d9cb-469f-a165-70867728950e';
        foreach (['prod', 'standalone'] as $name) {
            $config = (string) file_get_contents(base_path("docker/nginx/{$name}.conf"));
            preg_match('/map \$request_uri \$satflux_camera_allowlist \{(.*?)\n\}/s', $config, $map);
            preg_match_all('/"~\*(.+)" "\(self\)";/', $map[1] ?? '', $rules);
            $this->assertCount(3, $rules[1], $name);
            $allowed = fn (string $uri): bool => array_filter($rules[1], fn (string $rule) => preg_match('#'.$rule.'#i', $uri) === 1) !== [];

            foreach (["/stores/{$uuid}/ticket-check-in/event_1", '/invoicing/companies/f60eLX4bok7g-_x/expenses/scan',
                '/invoicing/companies/f60eLX4bok7g/expenses/scan/?from=list', '/receipt-scan', '/receipt-scan/', '/receipt-scan?lang=sk'] as $uri) {
                $this->assertTrue($allowed($uri), "{$name}: {$uri}");
            }
            foreach (['/', '/invoicing/companies/a/expenses', '/invoicing/companies/a/expenses/scanner', '/invoicing/companies/a/b/expenses/scan',
                '/x/invoicing/companies/a/expenses/scan', '/receipt-scanner', '/x/receipt-scan', '/login?next=/invoicing/companies/a/expenses/scan'] as $uri) {
                $this->assertFalse($allowed($uri), "{$name}: {$uri}");
            }
        }
    }

    #[Test]
    public function connect_src_includes_the_authenticated_users_custom_relay(): void
    {
        config(['security.csp.enabled' => true, 'security.csp.report_only' => false]);

        $user = User::factory()->create(['evolu_relay_url' => 'wss://my-relay.example.com']);

        $policy = (string) $this->actingAs($user)->get('/')->headers->get('Content-Security-Policy');
        preg_match('/connect-src ([^;]+)/', $policy, $m);
        $this->assertStringContainsString('wss://my-relay.example.com', $m[1] ?? '');
    }

    /** Verify enabled origins are isolated from disabled and other-account relays. */
    #[Test]
    public function csp_allows_only_this_users_enabled_canonical_relay_origins(): void
    {
        config(['security.csp.enabled' => true, 'security.csp.report_only' => false]);
        $user = User::factory()->create([
            'evolu_relays' => [
                ['url' => 'wss://enabled-one.example.com', 'enabled' => true],
                ['url' => 'wss://disabled.example.com', 'enabled' => false],
                ['url' => 'wss://enabled-two.example.com:8443', 'enabled' => true],
            ],
            'evolu_relay_url' => 'wss://legacy.example.com',
        ]);
        User::factory()->create(['evolu_relays' => [['url' => 'wss://other-user.example.com', 'enabled' => true]]]);
        $this->actingAs($user);

        $policy = (string) $this->get('/')->headers->get('Content-Security-Policy');
        foreach (['wss://enabled-one.example.com', 'https://enabled-one.example.com',
            'wss://enabled-two.example.com:8443', 'https://enabled-two.example.com:8443'] as $origin) {
            $this->assertStringContainsString($origin, $policy);
        }
        foreach (['disabled.example.com', 'legacy.example.com', 'other-user.example.com'] as $host) {
            $this->assertStringNotContainsString($host, $policy);
        }
        $this->assertStringContainsString('wss://evolu.satflux.io', $policy);
        $this->assertStringContainsString('wss://evolu.eu.freedomrelay.dev', $policy);
    }

    /** The retired testing default is allowed only when explicitly configured for this account. */
    #[Test]
    public function csp_preserves_an_explicit_testing_relay_without_allowing_it_as_a_default(): void
    {
        config(['security.csp.enabled' => true, 'security.csp.report_only' => false,
            'security.csp.evolu_relay_url' => '']);
        $this->assertStringNotContainsString('free.evoluhq.com', (string) $this->get('/')
            ->headers->get('Content-Security-Policy'));

        $user = User::factory()->create(['evolu_relays' => [
            ['url' => 'wss://free.evoluhq.com', 'enabled' => true],
        ]]);
        $this->actingAs($user);
        $policy = (string) $this->get('/')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('wss://free.evoluhq.com', $policy);
        $this->assertStringContainsString('https://free.evoluhq.com', $policy);
        $this->assertStringContainsString('wss://evolu.eu.freedomrelay.dev', $policy);
    }

    /** Empty or malformed canonical lists must not restore legacy relay permissions. */
    #[Test]
    public function csp_does_not_restore_legacy_or_disabled_origins_for_empty_or_invalid_canonical_lists(): void
    {
        config(['security.csp.enabled' => true, 'security.csp.report_only' => false]);
        foreach ([[], [['url' => 'wss://disabled.example.com', 'enabled' => false]],
            [['url' => 'wss://evil.example.com;script-src *', 'enabled' => true]]] as $relays) {
            $user = User::factory()->create(['evolu_relays' => $relays, 'evolu_relay_url' => 'wss://legacy.example.com']);
            $this->actingAs($user);

            $policy = (string) $this->get('/')->headers->get('Content-Security-Policy');
            foreach (['disabled.example.com', 'legacy.example.com', 'evil.example.com', 'script-src *'] as $fragment) {
                $this->assertStringNotContainsString($fragment, $policy);
            }
        }
    }

    #[Test]
    public function csp_disabled_in_production_fails_closed(): void
    {
        config(['security.csp.enabled' => false]);
        app()->detectEnvironment(fn () => 'production');

        $this->get('/')->assertStatus(500);
    }

    #[Test]
    public function script_src_allows_wasm_and_chorala_but_not_eval(): void
    {
        config([
            'security.csp.enabled' => true,
            'security.csp.report_only' => false,
            'services.chorala.widget_url' => 'https://chorala.com',
        ]);

        $policy = (string) $this->get('/')->headers->get('Content-Security-Policy');
        preg_match('/script-src ([^;]+)/', $policy, $m);
        $script = $m[1] ?? '';

        // Evolu sqlite WASM needs wasm compilation; JS eval stays blocked.
        $this->assertStringContainsString("'wasm-unsafe-eval'", $script);
        $this->assertStringContainsString('https://chorala.com', $script);
        $this->assertStringNotContainsString("'unsafe-eval'", $script);
        $this->assertStringContainsString('report-uri /api/csp-report', $policy);
    }

    #[Test]
    public function csp_report_endpoint_accepts_and_logs_reports(): void
    {
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                return $message === 'CSP violation reported'
                    && ($context['violated_directive'] ?? null) === 'script-src'
                    && ($context['blocked_uri'] ?? null) === 'https://evil.example.com/x.js';
            });

        $this->call('POST', '/api/csp-report', [], [], [], [
            'CONTENT_TYPE' => 'application/csp-report',
        ], json_encode([
            'csp-report' => [
                'document-uri' => 'https://satflux.io/invoicing',
                'violated-directive' => 'script-src',
                'blocked-uri' => 'https://evil.example.com/x.js',
            ],
        ]))->assertStatus(204);

        // Oversized bodies are dropped without error - and without logging
        // (the mock above allows exactly one warning call).
        $this->call('POST', '/api/csp-report', [], [], [], [
            'CONTENT_TYPE' => 'application/csp-report',
        ], str_repeat('x', 20000))->assertStatus(204);
    }

    #[Test]
    public function csp_report_endpoint_strips_sensitive_url_parts_before_logging(): void
    {
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                return $message === 'CSP violation reported'
                    && ($context['document_uri'] ?? null) === 'https://satflux.io/password/reset'
                    && ($context['source_file'] ?? null) === 'https://satflux.io/auth/verify-email/123/abcdef'
                    && ! str_contains(json_encode($context), 'reset-token')
                    && ! str_contains(json_encode($context), 'user@example.com')
                    && ! str_contains(json_encode($context), 'signed-secret');
            });

        $this->call('POST', '/api/csp-report', [], [], [], [
            'CONTENT_TYPE' => 'application/csp-report',
        ], json_encode([
            'csp-report' => [
                'document-uri' => 'https://satflux.io/password/reset?token=reset-token&email=user@example.com',
                'violated-directive' => 'script-src',
                'blocked-uri' => 'data:text/html,<script>secret</script>',
                'source-file' => 'https://satflux.io/auth/verify-email/123/abcdef?signature=signed-secret&expires=999',
            ],
        ]))->assertStatus(204);
    }

    #[Test]
    public function matomo_origin_is_added_to_script_src_when_configured(): void
    {
        config([
            'security.csp.enabled' => true,
            'security.csp.report_only' => false,
            'services.matomo.url' => 'https://analytics.example.com/matomo',
        ]);

        $response = $this->get('/');

        $policy = (string) $response->headers->get('Content-Security-Policy');
        preg_match('/script-src ([^;]+)/', $policy, $m);
        $this->assertStringContainsString('https://analytics.example.com', $m[1] ?? '');
    }

    #[Test]
    public function frame_src_allows_the_btcpay_origin_for_the_pos_embed(): void
    {
        config([
            'security.csp.enabled' => true,
            'security.csp.report_only' => false,
            'services.btcpay.public_url' => 'https://btcpay.example.com/some/path',
        ]);

        $response = $this->get('/');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $frameSrc = collect(explode(';', $csp))
            ->map(fn (string $directive) => trim($directive))
            ->first(fn (string $directive) => str_starts_with($directive, 'frame-src'));

        $this->assertNotNull($frameSrc, 'frame-src directive missing: '.$csp);
        $this->assertStringContainsString('https://btcpay.example.com', $frameSrc);
        $this->assertStringNotContainsString('/some/path', $frameSrc);
    }

    #[Test]
    public function frame_src_falls_back_to_the_base_url_like_api_config(): void
    {
        config([
            'security.csp.enabled' => true,
            'security.csp.report_only' => false,
            'services.btcpay.public_url' => '',
            'services.btcpay.base_url' => 'https://btcpay-internal.example.com',
        ]);

        $response = $this->get('/');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $frameSrc = collect(explode(';', $csp))
            ->map(fn (string $directive) => trim($directive))
            ->first(fn (string $directive) => str_starts_with($directive, 'frame-src'));

        $this->assertNotNull($frameSrc, 'frame-src directive missing: '.$csp);
        $this->assertStringContainsString('https://btcpay-internal.example.com', $frameSrc);
    }
}
