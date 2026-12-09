<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class RevenueReportPolicy
{
    public function view(User $user): bool
    {
        return $user->role === Role::Admin;
    }
}
