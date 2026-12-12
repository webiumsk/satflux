<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Auth\ApiTokenAuth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Rotates the BTCPay config bot's API token. The token is printed once and
 * never stored in plain text - put it straight into the bot's environment
 * (PANEL_BOT_TOKEN), never into docs, tickets or chat.
 */
class IssueBotToken extends Command
{
    public const TOKEN_NAME = ApiTokenAuth::CONFIG_BOT_TOKEN_NAME;

    public const MAX_DAYS = 365;

    protected $signature = 'bot:issue-token {email : E-mail of the bot account} {--days=90 : Days until the token expires (1-'.self::MAX_DAYS.')}';

    protected $description = 'Revoke the config bot\'s API tokens and issue a new one that expires';

    public function handle(): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);
        if ($days === false || $days < 1 || $days > self::MAX_DAYS) {
            $this->error('--days must be a whole number between 1 and '.self::MAX_DAYS.'.');

            return Command::FAILURE;
        }

        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('User not found.');

            return Command::FAILURE;
        }

        if (! $user->isSupport()) {
            $this->error('The bot account needs the support role (php artisan user:set-role '.$user->email.' support).');

            return Command::FAILURE;
        }

        if ($user->isAdmin()) {
            $this->warn('This account is an admin. The bot only calls support endpoints - lower it with: php artisan user:set-role '.$user->email.' support');
        }

        if (! $user->canUsePasswordLogin()) {
            $this->warn('This account signs in with a recovery phrase, so secret reveals are not password-protected: the token alone reads wallet secrets. Use a password-login account if the password should be a second factor.');
        }

        $expiresAt = now()->addDays($days);

        // One transaction: if issuing fails, the working token survives and the
        // bot keeps running. The new token is printed only after the commit.
        [$revoked, $token] = DB::transaction(function () use ($user, $expiresAt) {
            $revoked = $user->tokens()->where('name', self::TOKEN_NAME)->delete();

            return [$revoked, $user->createToken(self::TOKEN_NAME, ['*'], $expiresAt)];
        });

        $this->info("Revoked {$revoked} old token(s). New token expires {$expiresAt->toDateString()}.");
        $this->line('Set it as PANEL_BOT_TOKEN in the bot environment and restart the poller:');
        $this->newLine();
        $this->line($token->plainTextToken);
        $this->newLine();
        $this->warn('Shown once. Do not paste it into documentation, issues or chat.');

        return Command::SUCCESS;
    }
}
