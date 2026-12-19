<?php

namespace App\Policies;

use App\Models\User;

class CommentPolicy
{
    public function create(User $user): bool
    {
        return $user->status === 'active';
    }
}
