<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Throwable;

// Usage:  Audit::log('listing.deleted', $request->user(), $listing, ['title' => $listing->title]);
class Audit
{
    // Any context key containing one of these words is removed. Secrets must never reach the audit table.
    private const FORBIDDEN = ['password', 'token', 'secret', 'phone', 'code', 'authorization', 'cookie', 'card'];

    public static function log(string $action, ?User $actor = null, ?Model $subject = null, array $context = []): void
    {
        try {
            $actor ??= Auth::user();

            AuditLog::create([
                'user_id'      => $actor?->id,
                'action'       => $action,
                'subject_type' => $subject ? strtolower(class_basename($subject)) : null,
                'subject_id'   => $subject?->getKey(),
                'ip'           => request()->ip(),
                'user_agent'   => mb_substr((string) request()->userAgent(), 0, 255) ?: null,
                'context'      => self::clean($context) ?: null,
            ]);
        } catch (Throwable $e) {
            // Logging must never break the request. Only the class name is reported (no data).
            report(new \RuntimeException('Audit write failed: ' . get_class($e)));
        }
    }

    // Removes forbidden keys and replaces an e-mail by its keyed hash.
    public static function clean(array $context): array
    {
        $clean = [];

        foreach ($context as $key => $value) {
            $name = strtolower((string) $key);

            if ($name === 'email') {
                $clean['email_hash'] = LoginGuard::emailHash((string) $value);
                continue;
            }
            foreach (self::FORBIDDEN as $word) {
                if (str_contains($name, $word)) {
                    continue 2;
                }
            }
            $clean[$key] = is_array($value) ? self::clean($value) : $value;
        }

        return $clean;
    }
}
