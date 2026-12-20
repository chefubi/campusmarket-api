<?php

namespace App\Http\Controllers;

use App\Http\Requests\MobileTokenRequest;
use App\Models\User;
use App\Support\Audit;
use App\Support\LoginGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

// Chapter 7.3: tokens for clients that cannot use the browser cookie (a mobile app).
// The token has a short life and only three abilities.
class MobileTokenController extends Controller
{
    public const ABILITIES = ['listings:read', 'orders:read', 'orders:create'];

    // POST /api/v1/mobile/token {email, password, device_name}
    public function store(MobileTokenRequest $request, LoginGuard $guard)
    {
        $data = $request->validated();
        $ip = (string) $request->ip();

        if ($lockout = $guard->activeLockout($data['email'], $ip)) {
            $seconds = max(1, (int) now()->diffInSeconds($lockout->blocked_until, false));

            return response()->json(['message' => 'Too many failed attempts. Try again later.'], 429, ['Retry-After' => $seconds]);
        }

        $user = User::where('email', $data['email'])->where('status', 'active')->first();

        // Always do one password check, so an unknown e-mail takes as long as a wrong password.
        $passwordOk = Hash::check($data['password'], $user?->password ?? Hash::make('not-a-real-password'));

        if (! $user || ! $passwordOk) {
            $guard->recordFailure($data['email'], $ip, $request->userAgent());
            Audit::log('auth.token_failed', null, null, ['email' => $data['email']]);

            return response()->json(['message' => 'Invalid credentials'], 422);
        }

        $guard->recordSuccess($user, $ip, $request->userAgent());

        $token = $user->createToken($data['device_name'], self::ABILITIES, now()->addDays(7));
        Audit::log('auth.token_issued', $user, null, ['device' => $data['device_name']]);

        // The plain text token is shown ONCE. Only its hash is stored in the database.
        return response()->json([
            'token'      => $token->plainTextToken,
            'abilities'  => self::ABILITIES,
            'expires_at' => $token->accessToken->expires_at,
        ], 201);
    }

    // DELETE /api/v1/mobile/token : revoke the token used for this very request ("log out")
    public function destroy(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 422, 'No API token is used by this request.');

        $token->delete();
        Audit::log('auth.token_revoked', $request->user());

        return response()->noContent();
    }
}
