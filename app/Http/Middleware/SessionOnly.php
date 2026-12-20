<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

// Route alias: session.only
// A mobile/third-party API token may only use the few routes that name an ability.
// Everything else (wallet, listings, admin, ...) needs the browser login, even if the token's
// owner is an administrator. This is "deny by default" for tokens.
class SessionOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->currentAccessToken() instanceof PersonalAccessToken) {
            abort(403, 'This action is not available to API tokens.');
        }

        return $next($request);
    }
}
