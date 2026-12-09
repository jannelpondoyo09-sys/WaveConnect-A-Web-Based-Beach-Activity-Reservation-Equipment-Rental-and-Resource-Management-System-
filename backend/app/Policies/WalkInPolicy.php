<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class WalkInPolicy
{
    public function create(User $user): bool
    {
        return in_array($user->role, [Role::Admin, Role::Staff], true);
    }
}
