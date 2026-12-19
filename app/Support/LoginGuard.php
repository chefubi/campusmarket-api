<?php

namespace App\Support;

use App\Models\LoginAttempt;
use App\Models\LoginLockout;
use App\Models\User;

// Counts failed logins, records the IP, and blocks TEMPORARILY (never permanently).
//   - 5 failures for the same email + same IP in 15 minutes -> that pair is blocked 15 minutes
//   - 20 failures from the same IP in 15 minutes             -> that IP is blocked 15 minutes
class LoginGuard
{
    public const MAX_PER_ACCOUNT = 5;
    public const MAX_PER_IP = 20;
    public const WINDOW_MINUTES = 15;
    public const BLOCK_MINUTES = 15;

    public static function emailHash(string $email): string
    {
        return hash_hmac('sha256', strtolower(trim($email)), (string) config('app.key'));
    }

    private static function pairId(string $emailHash, string $ip): string
    {
        return hash('sha256', $emailHash . '|' . $ip);
    }

    // Returns the block that applies to this login try, or null.
    public function activeLockout(string $email, string $ip): ?LoginLockout
    {
        $pair = self::pairId(self::emailHash($email), $ip);

        return LoginLockout::active()
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('type', 'email_ip')->where('identifier', $pair))
                ->orWhere(fn ($q) => $q->where('type', 'ip')->where('identifier', $ip)))
            ->orderByDesc('blocked_until')
            ->first();
    }

    public function recordFailure(string $email, string $ip, ?string $userAgent): ?LoginLockout
    {
        $hash = self::emailHash($email);

        LoginAttempt::create([
            'email_hash' => $hash,
            'user_id'    => User::where('email', strtolower(trim($email)))->value('id'),
            'ip'         => $ip,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
            'successful' => false,
        ]);

        $since = now()->subMinutes(self::WINDOW_MINUTES);

        $pairFails = LoginAttempt::where('email_hash', $hash)->where('ip', $ip)
            ->where('successful', false)->where('created_at', '>=', $since)->count();

        $lockout = null;
        if ($pairFails >= self::MAX_PER_ACCOUNT) {
            $lockout = $this->block('email_ip', self::pairId($hash, $ip), $ip, $hash, 'Too many failed logins for this account from this IP', $pairFails);
        }

        $ipFails = LoginAttempt::where('ip', $ip)->where('successful', false)->where('created_at', '>=', $since)->count();
        if ($ipFails >= self::MAX_PER_IP) {
            $lockout = $this->block('ip', $ip, $ip, null, 'Too many failed logins from this IP', $ipFails);
        }

        return $lockout;
    }

    public function recordSuccess(User $user, string $ip, ?string $userAgent): void
    {
        LoginAttempt::create([
            'email_hash' => self::emailHash($user->email),
            'user_id'    => $user->id,
            'ip'         => $ip,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
            'successful' => true,
        ]);

        // Counting restarts: forget old failures of this pair.
        LoginAttempt::where('email_hash', self::emailHash($user->email))->where('ip', $ip)
            ->where('successful', false)->delete();

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $ip])->save();
    }

    private function block(string $type, string $identifier, string $ip, ?string $hash, string $reason, int $count): LoginLockout
    {
        // Do not stack identical blocks while one is already running.
        $existing = LoginLockout::active()->where('type', $type)->where('identifier', $identifier)->first();
        if ($existing) {
            return $existing;
        }

        return LoginLockout::create([
            'type'          => $type,
            'identifier'    => $identifier,
            'ip'            => $ip,
            'email_hash'    => $hash,
            'reason'        => $reason,
            'failed_count'  => $count,
            'blocked_until' => now()->addMinutes(self::BLOCK_MINUTES),
        ]);
    }
}
