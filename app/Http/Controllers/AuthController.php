<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Handles: register, login, logout, "who am I?".
// Login uses a session cookie (Laravel Sanctum, SPA mode). Chapter 3 hardens it
// (rate limiting, stronger passwords, session settings).
class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => ['required', 'string', 'max:80'],
            'email'    => ['required', 'email', 'max:254', 'unique:users,email'],
            'phone'    => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::create([
            'name'     => $data['name'],
            'email'    => strtolower($data['email']),
            'phone'    => $data['phone'] ?? null,
            'password' => $data['password'],        // hashed automatically by the model
        ]);

        $user->wallet()->create(['balance' => 0]);  // every user gets an empty wallet

        Auth::login($user);                          // log the new user in
        $request->session()->regenerate();

        return response()->json($this->userData($user), 201);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials)) {
            // Same message whether the email or the password is wrong.
            return response()->json(['message' => 'Invalid credentials'], 422);
        }

        $request->session()->regenerate();           // new session id after login

        return response()->json($this->userData($request->user()));
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    // GET /api/user : who is logged in?
    public function me(Request $request)
    {
        return response()->json($this->userData($request->user()));
    }

    // The only user fields we send to React.
    private function userData(User $user): array
    {
        return [
            'id'      => $user->id,
            'name'    => $user->name,
            'email'   => $user->email,
            'phone'   => $user->phone,
            'role'    => $user->role,
            'balance' => (int) optional($user->wallet)->balance,
        ];
    }
}
