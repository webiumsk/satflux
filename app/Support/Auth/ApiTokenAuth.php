<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Tells a headless bearer-token request apart from a first-party browser
 * session. Sanctum marks session requests with a TransientToken; only a real
 * personal access token is a PersonalAccessToken instance.
 */
class ApiTokenAuth
{
    /** Name of the personal access token the BTCPay config bot signs in with. */
    public const CONFIG_BOT_TOKEN_NAME = 'btcpay-config-bot';

    public static function usesPersonalAccessToken(Request $request): bool
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return false;
        }

        // Sanctum documents the return type as PersonalAccessToken, but a
        // session request carries a TransientToken and a plain guard login none.
        /** @var mixed $token */
        $token = $user->currentAccessToken();

        return $token instanceof PersonalAccessToken;
    }
}
