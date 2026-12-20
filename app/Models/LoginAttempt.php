<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoginAttempt extends Model
{
    use Prunable;

    const UPDATED_AT = null;   // the table has created_at only

    protected $fillable = ['email_hash', 'user_id', 'ip', 'user_agent', 'successful'];

    protected function casts(): array
    {
        return ['successful' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Retention rule (docs/DATA-INVENTORY.md): rows older than 90 days are deleted by `php artisan model:prune`.
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(90));
    }
}
