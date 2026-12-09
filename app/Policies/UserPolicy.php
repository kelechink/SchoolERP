<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('users.view');
    }

    public function view(User $actor, User $user): bool
    {
        // Explicit school check on top of the global scope.
        return $actor->school_id !== null
            && $actor->school_id === $user->school_id
            && ($actor->is($user) || $actor->can('users.view'));
    }
}
