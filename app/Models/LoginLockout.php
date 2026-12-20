<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

class LoginLockout extends Model
{
    use Prunable;

    const UPDATED_AT = null;

    protected $fillable = [
        'type', 'identifier', 'ip', 'email_hash', 'reason',
        'failed_count', 'blocked_until', 'released_at', 'released_by',
    ];

    protected function casts(): array
    {
        return [
            'blocked_until' => 'datetime',
            'released_at'   => 'datetime',
        ];
    }

    // Blocks that are still in force: not released and not yet expired.
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('released_at')->where('blocked_until', '>', now());
    }

    // Retention rule (docs/DATA-INVENTORY.md): rows older than 30 days are deleted by `php artisan model:prune`.
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(30));
    }
}
