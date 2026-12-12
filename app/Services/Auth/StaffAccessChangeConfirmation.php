<?php

namespace App\Services\Auth;

use App\Exceptions\EmailCodeChallengeException;
use App\Models\EmailVerificationChallenge;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Second confirmation for an admin who grants, removes or re-points a staff
 * account (AdminController::update), so a hijacked session alone cannot do it.
 *
 * Password accounts confirm with their password. Accounts that sign in with a
 * recovery phrase have no password to check, so they confirm with a 6-digit
 * code sent to their own email - bound to the exact change it was requested
 * for and usable once.
 */
class StaffAccessChangeConfirmation
{
    public const METHOD_PASSWORD = 'password';

    public const METHOD_EMAIL_CODE = 'email_code';

    private const PURPOSE = EmailVerificationChallenge::PURPOSE_STAFF_ACCESS_CHANGE;

    public function __construct(private EmailCodeChallengeService $emailCodes) {}

    public function method(User $actor): string
    {
        return $actor->canUsePasswordLogin() ? self::METHOD_PASSWORD : self::METHOD_EMAIL_CODE;
    }

    /**
     * @param  array{target_user_id: int, role: string, email: string}  $change
     */
    public function issueCode(User $actor, array $change): EmailVerificationChallenge
    {
        $email = trim((string) $actor->email);
        if ($email === '') {
            throw ValidationException::withMessages(['code' => [__('auth.staff_change_no_email')]]);
        }

        return $this->emailCodes->issue($actor, self::PURPOSE, $email, $change);
    }

    /**
     * Checks the submitted code. Call this OUTSIDE any open database
     * transaction: the wrong-guess counter must commit even when the request
     * is rejected, or the attempt cap could be rolled back with it.
     */
    public function verifySubmittedCode(User $actor, Request $request): ?EmailVerificationChallenge
    {
        if ($this->method($actor) !== self::METHOD_EMAIL_CODE || ! $request->filled('code')) {
            return null;
        }

        return $this->emailCodes->verify($actor, self::PURPOSE, (string) $request->input('code'));
    }

    /**
     * Call this INSIDE the transaction that applies the change, so the code is
     * spent atomically with it.
     *
     * @param  array{target_user_id: int, role: string, email: string}  $change
     * @return string the method that confirmed the change
     */
    public function assertConfirmed(User $actor, Request $request, ?EmailVerificationChallenge $grant, array $change): string
    {
        if ($this->method($actor) === self::METHOD_PASSWORD) {
            SensitiveActionAuthorization::assertAllowed($actor, $request);

            return self::METHOD_PASSWORD;
        }

        if ($grant === null) {
            throw ValidationException::withMessages(['code' => [__('auth.staff_change_code_required')]]);
        }

        // Judge the row as it is now, under a lock: between the code check and
        // this transaction a parallel request may have spent the code, or a
        // newer code request may have superseded it.
        $current = EmailVerificationChallenge::query()
            ->whereKey($grant->id)
            ->where('user_id', $actor->id)
            ->where('purpose', self::PURPOSE)
            ->live()
            ->lockForUpdate()
            ->first();
        if ($current === null || $current->verified_at === null) {
            throw EmailCodeChallengeException::missing();
        }
        if ($current->isExpired()) {
            throw EmailCodeChallengeException::expired();
        }

        // The code only confirms the change it was requested for.
        if (self::normalize($current->payload ?? []) !== self::normalize($change)) {
            throw ValidationException::withMessages(['code' => [__('auth.staff_change_code_mismatch')]]);
        }
        // Spent with the change: it commits or rolls back together with it.
        $this->emailCodes->consume($current);

        return self::METHOD_EMAIL_CODE;
    }

    /**
     * @param  array<string, mixed>  $change
     * @return array{target_user_id: int, role: string, email: string}
     */
    public static function normalize(array $change): array
    {
        return [
            'target_user_id' => (int) ($change['target_user_id'] ?? 0),
            'role' => (string) ($change['role'] ?? ''),
            'email' => strtolower(trim((string) ($change['email'] ?? ''))),
        ];
    }
}
