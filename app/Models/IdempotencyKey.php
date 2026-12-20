<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

class IdempotencyKey extends Model
{
    use Prunable;

    const UPDATED_AT = null;

    protected $fillable = ['user_id', 'key', 'route', 'status_code', 'response'];

    protected function casts(): array
    {
        return ['response' => 'array'];
    }

    // Retention rule (docs/DATA-INVENTORY.md): rows older than 1 day are deleted by `php artisan model:prune`.
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(1));
    }
}
