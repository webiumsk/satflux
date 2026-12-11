<?php

namespace Tests\Feature;

use App\Console\Commands\IssueBotToken;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserMessage;
use App\Models\WalletConnection;
use App\Services\SystemHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A leaked bot API token or a hijacked admin session must not be enough to
 * mint a staff account and read merchants' wallet secrets unnoticed.
 */
class AdminStaffAccessHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    #[Test]
    public function admin_api_rejects_personal_access_tokens(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create(['role' => 'free']);
        $token = $admin->createToken('btcpay-config-bot')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/users')
            ->assertForbidden();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'support', 'password' => 'password'])
            ->assertForbidden();

        $this->assertSame('free', $target->fresh()->role);
    }

    #[Test]
    public function granting_a_staff_role_requires_the_admins_password(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create(['role' => 'free']);

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'support'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'support', 'password' => 'wrong-password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        $this->assertSame('free', $target->fresh()->role);
        $this->assertSame(0, UserMessage::count());
    }

    #[Test]
    public function granting_a_staff_role_with_password_is_audited_and_alerts_every_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $target = User::factory()->create(['role' => 'free']);

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$target->id}", [
                'email' => $target->email,
                'role' => 'support',
                'password' => 'password',
            ])
            ->assertOk()
            ->assertJsonPath('data.role', 'support');

        $this->assertSame('support', $target->fresh()->role);

        $audit = AuditLog::where('action', 'admin.user.privilege_changed')->sole();
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame($target->id, $audit->metadata['target_user_id']);
        $this->assertSame('free', $audit->metadata['old_role']);
        $this->assertSame('support', $audit->metadata['new_role']);

        foreach ([$admin, $otherAdmin] as $recipient) {
            $message = UserMessage::where('user_id', $recipient->id)->sole();
            $this->assertSame('security', $message->type);
            $this->assertStringContainsString($target->email, $message->title);
            $this->assertStringContainsString('role free -> support', $message->body);
            $this->assertStringContainsString($admin->email, $message->body);
            $this->assertStringEndsWith('/admin/users/'.$target->id, $message->link);
        }
        $this->assertSame(0, UserMessage::where('user_id', $target->id)->count());
    }

    #[Test]
    public function removing_a_staff_role_or_changing_a_staff_email_requires_the_password(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->support()->create();

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$staff->id}", ['role' => 'free'])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$staff->id}", ['email' => 'taken-over@example.com', 'role' => 'support'])
            ->assertStatus(422);

        $staff->refresh();
        $this->assertSame('support', $staff->role);
        $this->assertNotSame('taken-over@example.com', $staff->email);

        $oldEmail = $staff->email;
        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$staff->id}", [
                'email' => 'new-staff@example.com',
                'role' => 'support',
                'password' => 'password',
            ])
            ->assertOk();

        $message = UserMessage::where('user_id', $admin->id)->sole();
        $this->assertStringContainsString('email '.$oldEmail.' -> new-staff@example.com', $message->body);
    }

    #[Test]
    public function ordinary_account_edits_need_no_password_and_raise_no_alert(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->support()->create();
        $merchant = User::factory()->create(['role' => 'free']);
        foreach (['free', 'pro'] as $code) {
            SubscriptionPlan::create([
                'code' => $code,
                'name' => $code,
                'display_name' => ucfirst($code),
                'price_eur' => $code === 'free' ? 0 : 99,
                'billing_period' => 'year',
                'max_stores' => 1,
                'max_api_keys' => 1,
                'max_ln_addresses' => 1,
                'features' => [],
                'is_active' => true,
            ]);
        }

        // Unchanged staff account re-saved from the edit dialog.
        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$staff->id}", ['email' => $staff->email, 'role' => 'support'])
            ->assertOk();

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$merchant->id}", ['email' => 'renamed@example.com', 'role' => 'pro'])
            ->assertOk()
            ->assertJsonPath('data.role', 'pro');

        $this->assertSame(0, UserMessage::count());
        $this->assertSame(0, AuditLog::where('action', 'admin.user.privilege_changed')->count());
    }

    #[Test]
    public function passwordless_admin_can_grant_from_a_session_but_never_with_a_token(): void
    {
        $admin = User::factory()->admin()->create([
            'guest_recovery_public_key' => str_repeat('a', 64),
            'guest_recovery_enrolled_at' => now(),
        ]);
        $target = User::factory()->create(['role' => 'free']);

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'support'])
            ->assertOk();

        $this->assertSame('support', $target->fresh()->role);
    }

    #[Test]
    public function staff_reveal_from_a_session_alerts_admins_but_bot_token_reveal_does_not(): void
    {
        $admin = User::factory()->admin()->create();
        $support = User::factory()->support()->create();
        $merchant = User::factory()->create();
        $store = Store::factory()->create(['user_id' => $merchant->id, 'name' => 'Corner Shop']);
        $connection = WalletConnection::factory()->create([
            'store_id' => $store->id,
            'submitted_by_user_id' => $merchant->id,
        ]);

        $token = $support->createToken('btcpay-config-bot')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/support/wallet-connections/{$connection->id}/reveal", ['password' => 'password'])
            ->assertOk();

        $this->assertSame(0, UserMessage::where('user_id', $admin->id)->count());
        $this->assertSame(1, UserMessage::where('user_id', $merchant->id)->count());

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        $this->actingAs($support)
            ->postJson("/api/support/wallet-connections/{$connection->id}/reveal", ['password' => 'password'])
            ->assertOk();

        $alert = UserMessage::where('user_id', $admin->id)->sole();
        $this->assertSame('security', $alert->type);
        $this->assertStringContainsString('Corner Shop', $alert->title);
        $this->assertStringContainsString($support->email, $alert->body);
        $this->assertStringContainsString($merchant->email, $alert->body);
        $this->assertSame(2, UserMessage::where('user_id', $merchant->id)->count());
    }

    #[Test]
    public function bot_token_command_rotates_to_an_expiring_token(): void
    {
        $bot = User::factory()->support()->create(['email' => 'bot@example.com']);
        $bot->createToken(IssueBotToken::TOKEN_NAME);
        $bot->createToken(IssueBotToken::TOKEN_NAME);
        $bot->createToken('unrelated');

        $this->artisan('bot:issue-token', ['email' => 'bot@example.com', '--days' => 30])
            ->expectsOutputToContain('Revoked 2 old token(s)')
            ->assertSuccessful();

        $token = PersonalAccessToken::where('name', IssueBotToken::TOKEN_NAME)->sole();
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->between(now()->addDays(29), now()->addDays(31)));
        $this->assertSame(1, PersonalAccessToken::where('name', 'unrelated')->count());
    }

    #[Test]
    public function bot_token_command_refuses_non_staff_accounts_and_bad_lifetimes(): void
    {
        User::factory()->create(['email' => 'merchant@example.com', 'role' => 'free']);
        User::factory()->support()->create(['email' => 'bot@example.com']);

        $this->artisan('bot:issue-token', ['email' => 'merchant@example.com'])->assertFailed();
        $this->artisan('bot:issue-token', ['email' => 'missing@example.com'])->assertFailed();
        $this->artisan('bot:issue-token', ['email' => 'bot@example.com', '--days' => 0])->assertFailed();
        $this->artisan('bot:issue-token', ['email' => 'bot@example.com', '--days' => 9999])->assertFailed();

        $this->assertSame(0, PersonalAccessToken::count());
    }

    #[Test]
    public function expired_bot_token_is_rejected(): void
    {
        $bot = User::factory()->support()->create();
        $token = $bot->createToken(IssueBotToken::TOKEN_NAME, ['*'], now()->subMinute())->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/support/wallet-connections?status=pending')
            ->assertUnauthorized();
    }

    #[Test]
    public function health_check_flags_tokens_without_or_near_expiry(): void
    {
        $health = app(SystemHealthService::class);
        $this->assertTrue($health->runChecks()['tokens']['ok']);

        $bot = User::factory()->support()->create();
        $bot->createToken(IssueBotToken::TOKEN_NAME, ['*'], now()->addDays(60));
        $this->assertTrue($health->runChecks()['tokens']['ok']);

        $bot->createToken('soon', ['*'], now()->addDays(3));
        $check = $health->runChecks()['tokens'];
        $this->assertFalse($check['ok']);
        $this->assertStringContainsString('soon', $check['detail']);

        PersonalAccessToken::where('name', 'soon')->delete();
        $bot->createToken('forever');
        $check = $health->runChecks()['tokens'];
        $this->assertFalse($check['ok']);
        $this->assertStringContainsString('never expires', $check['detail']);
    }
}
