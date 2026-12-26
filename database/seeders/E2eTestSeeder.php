<?php

namespace Database\Seeders;

use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;

/**
 * Deterministic fixture for the Playwright e2e suite (docs/E2E_HARNESS.md).
 * Creates a verified, non-guest email user WITHOUT any BTCPay provisioning -
 * the e2e scenarios deliberately cover only flows that work with an empty
 * store list, because CI has no BTCPay Server.
 */
class E2eTestSeeder extends Seeder
{
    public const EMAIL = 'e2e@satflux.test';

    public const PASSWORD = 'E2e-password-123';

    public const CHECKOUT_EMAIL = 'e2e-checkout@satflux.test';

    public const RECEIPTS_EMAIL = 'e2e-receipts@satflux.test';

    public function run(): void
    {
        if (App::environment('production')) {
            $this->command?->error('E2eTestSeeder must never run in production.');

            return;
        }

        $user = User::updateOrCreate(
            ['email' => self::EMAIL],
            [
                'name' => 'E2E Test User',
                'password' => Hash::make(self::PASSWORD),
                'email_verified_at' => now(),
                'is_guest' => false,
                // Deliberately NO enrolled recovery key (explicit null so a
                // re-run heals a previously enrolled fixture): enrolling one
                // disables password login (User::canUsePasswordLogin), which
                // every spec relies on. The mandatory legacy-migration wizard
                // that an un-enrolled user would get is avoided by running
                // the e2e app with SEED_FIRST_REGISTRATION=false instead
                // (see the e2e job env in .github/workflows/ci.yml).
                'guest_recovery_public_key' => null,
                'guest_recovery_enrolled_at' => null,
            ],
        );

        // Recovery enrollment disables password login. These fixtures have
        // their own credentials and API quota, separate from the shared user.
        if (env('E2E_AUTH_RECOVERY') === '1') {
            $fixtureJson = file_get_contents(base_path('e2e/fixtures/recovery-accounts.json'))
                ?: throw new \RuntimeException('Recovery E2E fixtures are missing.');
            /** @var array{password: string, original: string, enrollment: list<string>} $fixtures */
            $fixtures = json_decode($fixtureJson, true, 512, JSON_THROW_ON_ERROR);
            foreach ([$fixtures['original'], ...$fixtures['enrollment']] as $email) {
                User::updateOrCreate(
                    ['email' => $email],
                    [
                        'name' => 'E2E Recovery User',
                        'password' => Hash::make($fixtures['password']),
                        'email_verified_at' => now(),
                        'is_guest' => false,
                        'guest_recovery_public_key' => null,
                        'guest_recovery_enrolled_at' => null,
                        'btcpay_user_id' => env('E2E_BTCPAY') === '1' ? 'stub-recovery-'.hash('sha256', $email) : null,
                        'btcpay_api_key' => env('E2E_BTCPAY') === '1' ? 'stub-merchant-key' : null,
                    ],
                );
            }
        }

        // BTCPay stub scenarios (E2E_BTCPAY=1, docs/BTCPAY_E2E_SCENARIOS.md):
        // the invoices page requires a merchant API key and store creation
        // assigns the merchant by BTCPay user id - the stub accepts any
        // bearer token, so fixed fake values are enough. The local-first
        // checkout scenario additionally needs the Pro entitlement
        // (business_invoicing) - give the fixture user an active Pro plan.
        if (env('E2E_BTCPAY') === '1') {
            // Checkout and receipt scanning have separate real API rate-limit
            // budgets from the earlier store/invoice and authentication scenarios.
            [$checkoutUser, $receiptsUser] = array_map(fn (string $email, string $name): User => User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => Hash::make(self::PASSWORD),
                    'email_verified_at' => now(),
                    'is_guest' => false,
                    'guest_recovery_public_key' => null,
                    'guest_recovery_enrolled_at' => null,
                ],
            ), [self::CHECKOUT_EMAIL, self::RECEIPTS_EMAIL], ['E2E Checkout User', 'E2E Receipts User']);

            $plan = SubscriptionPlan::firstOrCreate(
                ['code' => 'pro'],
                [
                    'name' => 'pro',
                    'display_name' => 'Pro',
                    'price_eur' => 99,
                    'billing_period' => 'year',
                    'max_stores' => 3,
                    'max_api_keys' => 3,
                    'max_ln_addresses' => null,
                    'features' => ['advanced_statistics', 'business_invoicing'],
                    'is_active' => true,
                ],
            );
            // Deterministic fixture even against a pre-existing plan row
            // (local dev DB): guarantee the entitlements the scenarios need
            // WITHOUT clobbering dev-tuned pricing/limits - a full
            // updateOrCreate would overwrite those.
            $features = (array) ($plan->features ?? []);
            $missing = array_diff(['advanced_statistics', 'business_invoicing'], $features);
            if ($missing !== [] || ! $plan->is_active) {
                $plan->forceFill([
                    'features' => array_values(array_merge($features, $missing)),
                    'is_active' => true,
                ])->save();
            }
            foreach ([$user, $checkoutUser, $receiptsUser] as $merchant) {
                $merchant->forceFill([
                    'btcpay_user_id' => match (true) {
                        $merchant->is($user) => 'stub-merchant-user',
                        $merchant->is($checkoutUser) => 'stub-checkout-user',
                        default => 'stub-receipts-user',
                    },
                    'btcpay_api_key' => 'stub-merchant-key',
                ])->save();

                Subscription::updateOrCreate(
                    ['user_id' => $merchant->id],
                    [
                        'plan_id' => $plan->id,
                        'status' => 'active',
                        'starts_at' => now(),
                        'expires_at' => now()->addYear(),
                    ],
                );
            }
        }
    }
}
