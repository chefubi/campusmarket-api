<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Audit;
use App\Support\LoginGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Register, login, logout, "who am I?".
class AuthController extends Controller
{
    public function register(RegisterRequest $request)
    {
        $data = $request->validated();

        $user = User::create([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'phone'    => $data['phone'] ?? null,
            'password' => $data['password'],   // hashed by the model; role stays 'member' (not fillable)
        ]);

        $user->wallet()->create(['balance' => 0]);

        Audit::log('auth.register', $user);

        Auth::login($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request, LoginGuard $guard)
    {
        $credentials = $request->validated();
        $ip = (string) $request->ip();

        // 1. Is this email + IP (or this IP) blocked at the moment?
        if ($lockout = $guard->activeLockout($credentials['email'], $ip)) {
            return $this->blocked($lockout->blocked_until);
        }

        // 2. Only ACTIVE accounts can log in. Same error for every kind of failure.
        if (! Auth::attempt($credentials + ['status' => 'active'])) {
            $lockout = $guard->recordFailure($credentials['email'], $ip, $request->userAgent());

            Audit::log('auth.login_failed', null, null, ['email' => $credentials['email']]);   // stored as a hash
            if ($lockout) {
                Audit::log('auth.account_locked', null, null, ['email' => $credentials['email'], 'until' => $lockout->blocked_until->toDateTimeString()]);
            }

            return response()->json(['message' => 'Invalid credentials'], 422);
        }

        $request->session()->regenerate();   // new session id after login (session fixation)
        $guard->recordSuccess($request->user(), $ip, $request->userAgent());
        Audit::log('auth.login', $request->user());

        return new UserResource($request->user());
    }

    public function logout(Request $request)
    {
        Audit::log('auth.logout', $request->user());   // must come BEFORE the logout line below
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function me(Request $request)
    {
        return new UserResource($request->user());
    }

    private function blocked($until)
    {
        $seconds = max(1, now()->diffInSeconds($until, false));

        return response()->json(
            ['message' => 'Too many failed attempts. Try again in ' . (int) ceil($seconds / 60) . ' minute(s).'],
            429,
            ['Retry-After' => (int) $seconds]
        );
    }
}
