<?php

namespace App\Policies;

use App\Models\User;

// Administration of accounts. Used with Gate::authorize('manage', User::class), etc.
class UserPolicy
{
    public function manage(User $actor): bool
    {
        return $actor->isAdmin();
    }

    // An admin cannot change his own role or status (avoids locking the last admin out).
    public function changeRole(User $actor, User $target): bool
    {
        return $actor->isAdmin() && $actor->id !== $target->id;
    }

    public function changeStatus(User $actor, User $target): bool
    {
        return $actor->isAdmin() && $actor->id !== $target->id;
    }
}
