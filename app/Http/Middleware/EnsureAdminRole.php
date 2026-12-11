<?php

namespace App\Http\Middleware;

use App\Support\Auth\ApiTokenAuth;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            abort(403, 'Unauthorized. Admin role required.');
        }

        // The admin API is browser-session only. A personal access token is a
        // long-lived bearer secret held by headless clients (the BTCPay config
        // bot); if one leaks it must not be able to manage users or roles.
        if (ApiTokenAuth::usesPersonalAccessToken($request)) {
            abort(403, 'Admin API is not available to API tokens.');
        }

        return $next($request);
    }
}
