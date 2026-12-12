<?php

namespace Tests\Feature;

use App\Exceptions\EmailCodeChallengeException;
use App\Models\AuditLog;
use App\Models\EmailVerificationChallenge;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserMessage;
use App\Notifications\EmailCodeNotification;
use App\Services\Auth\EmailCodeChallengeService;
use App\Services\Auth\StaffAccessChangeConfirmation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReadsEmailCodes;
use Tests\TestCase;

/**
 * An admin who signs in with a recovery phrase has no password to confirm a
 * staff access change with - the session alone must not be enough, so the
 * change needs a one-time code emailed to that admin.
 */
class AdminStaffChangeEmailCodeTest extends TestCase
{
    use ReadsEmailCodes;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Notification::fake();

        foreach (['free', 'pro'] as $code) {
            SubscriptionPlan::firstOrCreate(['code' => $code], [
                'name' => ucfirst($code),
                'display_name' => ucfirst($code),
                'price_eur' => 0,
                'billing_period' => 'year',
                'max_stores' => 1,
                'max_api_keys' => 1,
                'max_ln_addresses' => 1,
                'features' => [],
                'is_active' => true,
            ]);
        }

        $this->admin = User::factory()->admin()->create([
            'email' => 'owner@example.com',
            'guest_recovery_public_key' => str_repeat('a', 64),
            'guest_recovery_enrolled_at' => now(),
        ]);
    }

    private function requestCode(User $target, array $change): string
    {
        $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$target->id}/staff-change-code", $change)
            ->assertOk()
            ->assertJsonPath('data.required', true)
            ->assertJsonPath('data.method', 'email_code')
            ->assertJsonPath('data.challenge.email', 'owner@example.com');

        return $this->lastEmailCode('owner@example.com');
    }

    #[Test]
    public function passwordless_admin_cannot_grant_a_staff_role_from_the_session_alone(): void
    {
        $target = User::factory()->create(['role' => 'free']);

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'support'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        // A password cannot stand in for the code on an account without one.
        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'support', 'password' => 'password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->assertSame('free', $target->fresh()->role);
        $this->assertSame(0, AuditLog::where('action', 'admin.user.privilege_changed')->count());
        Notification::assertNothingSent();
    }

    #[Test]
    public function emailed_code_confirms_the_change_once_and_is_audited(): void
    {
        $target = User::factory()->create(['role' => 'free', 'email' => 'new-agent@example.com']);
        $code = $this->requestCode($target, ['role' => 'support', 'email' => 'new-agent@example.com']);

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$target->id}", [
                'role' => 'support',
                'email' => 'new-agent@example.com',
                'code' => $code,
            ])
            ->assertOk();

        $this->assertSame('support', $target->fresh()->role);
        $audit = AuditLog::where('action', 'admin.user.privilege_changed')->sole();
        $this->assertSame('email_code', $audit->metadata['confirmed_by']);
        $this->assertSame(1, UserMessage::where('user_id', $this->admin->id)->count());

        // Spent: the same code cannot take the role away again.
        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'free', 'code' => $code])
            ->assertStatus(410);
        $this->assertSame('support', $target->fresh()->role);
    }

    #[Test]
    public function wrong_code_is_counted_and_changes_nothing(): void
    {
        $target = User::factory()->create(['role' => 'free']);
        $code = $this->requestCode($target, ['role' => 'support']);
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'support', 'code' => $wrong])
            ->assertStatus(422)
            ->assertJsonPath('code', 'code_mismatch');

        $this->assertSame('free', $target->fresh()->role);
        $challenge = EmailVerificationChallenge::where('user_id', $this->admin->id)->sole();
        $this->assertSame(1, $challenge->attempts, 'the wrong guess must survive the rejected request');
    }

    #[Test]
    public function code_only_confirms_the_change_it_was_requested_for(): void
    {
        $target = User::factory()->create(['role' => 'free']);
        $other = User::factory()->create(['role' => 'free']);
        $code = $this->requestCode($target, ['role' => 'support']);

        // Another account.
        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$other->id}", ['role' => 'support', 'code' => $code])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
        // A higher role on the same account.
        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'admin', 'code' => $code])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
        // A different email slipped in next to the approved role.
        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$target->id}", [
                'role' => 'support',
                'email' => 'attacker@example.com',
                'code' => $code,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->assertSame('free', $other->fresh()->role);
        $this->assertSame('free', $target->fresh()->role);
        $this->assertSame(0, AuditLog::where('action', 'admin.user.privilege_changed')->count());

        // The requested change still goes through.
        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'support', 'code' => $code])
            ->assertOk();
        $this->assertSame('support', $target->fresh()->role);
    }

    #[Test]
    public function grant_that_was_spent_or_superseded_after_the_code_check_is_rejected(): void
    {
        $target = User::factory()->create(['role' => 'free']);
        $change = ['target_user_id' => $target->id, 'role' => 'support', 'email' => (string) $target->email];
        $confirmation = app(StaffAccessChangeConfirmation::class);
        $codes = app(EmailCodeChallengeService::class);
        $request = Request::create('/', 'PUT');

        // A parallel request spent the code after this one had checked it.
        $code = $this->requestCode($target, ['role' => 'support']);
        $grant = $codes->verify($this->admin, EmailVerificationChallenge::PURPOSE_STAFF_ACCESS_CHANGE, $code);
        $codes->consume(EmailVerificationChallenge::findOrFail($grant->id));
        try {
            $confirmation->assertConfirmed($this->admin, $request, $grant, $change);
            $this->fail('A spent code must not confirm a change.');
        } catch (EmailCodeChallengeException $e) {
            $this->assertSame(EmailCodeChallengeException::CODE_MISSING, $e->errorCode);
        }

        // A newer code request superseded it.
        $code = $this->requestCode($target, ['role' => 'support']);
        $grant = $codes->verify($this->admin, EmailVerificationChallenge::PURPOSE_STAFF_ACCESS_CHANGE, $code);
        $this->requestCode($target, ['role' => 'admin']);
        try {
            $confirmation->assertConfirmed($this->admin, $request, $grant, $change);
            $this->fail('A superseded code must not confirm a change.');
        } catch (EmailCodeChallengeException $e) {
            $this->assertSame(EmailCodeChallengeException::CODE_MISSING, $e->errorCode);
        }

        // It expired between the check and the write.
        $code = $this->requestCode($target, ['role' => 'support']);
        $grant = $codes->verify($this->admin, EmailVerificationChallenge::PURPOSE_STAFF_ACCESS_CHANGE, $code);
        $this->travel(EmailCodeChallengeService::DEFAULT_TTL_MINUTES + 1)->minutes();
        try {
            $confirmation->assertConfirmed($this->admin, $request, $grant, $change);
            $this->fail('An expired code must not confirm a change.');
        } catch (EmailCodeChallengeException $e) {
            $this->assertSame(EmailCodeChallengeException::CODE_EXPIRED, $e->errorCode);
        }
    }

    #[Test]
    public function code_survives_a_change_that_rolls_back(): void
    {
        $target = User::factory()->create(['role' => 'free']);
        $change = ['target_user_id' => $target->id, 'role' => 'support', 'email' => (string) $target->email];
        $confirmation = app(StaffAccessChangeConfirmation::class);
        $code = $this->requestCode($target, ['role' => 'support']);
        $grant = app(EmailCodeChallengeService::class)
            ->verify($this->admin, EmailVerificationChallenge::PURPOSE_STAFF_ACCESS_CHANGE, $code);

        try {
            DB::transaction(function () use ($confirmation, $grant, $change): void {
                $confirmation->assertConfirmed($this->admin, Request::create('/', 'PUT'), $grant, $change);
                throw new \RuntimeException('save failed');
            });
        } catch (\RuntimeException) {
            // The change did not happen, so the code must still be usable.
        }

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'support', 'code' => $code])
            ->assertOk();
        $this->assertSame('support', $target->fresh()->role);
    }

    #[Test]
    public function no_code_is_sent_for_ordinary_edits_or_to_password_accounts(): void
    {
        $target = User::factory()->create(['role' => 'free']);

        $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$target->id}/staff-change-code", ['role' => 'pro'])
            ->assertOk()
            ->assertJsonPath('data.required', false);

        $passwordAdmin = User::factory()->admin()->create();
        $this->actingAs($passwordAdmin)
            ->postJson("/api/admin/users/{$target->id}/staff-change-code", ['role' => 'support'])
            ->assertOk()
            ->assertJsonPath('data.method', 'password');

        Notification::assertNothingSent();

        // Ordinary edits by a passwordless admin still need nothing extra.
        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$target->id}", ['role' => 'pro'])
            ->assertOk();
        $this->assertSame('pro', $target->fresh()->role);
    }

    #[Test]
    public function code_request_is_not_available_to_non_admins(): void
    {
        $target = User::factory()->create(['role' => 'free']);
        $support = User::factory()->support()->create();

        $this->actingAs($support)
            ->postJson("/api/admin/users/{$target->id}/staff-change-code", ['role' => 'support'])
            ->assertForbidden();

        Notification::assertNotSentTo($support, EmailCodeNotification::class);
        Notification::assertNothingSent();
    }
}
