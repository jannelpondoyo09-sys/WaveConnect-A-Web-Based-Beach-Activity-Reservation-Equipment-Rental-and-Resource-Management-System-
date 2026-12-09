<?php

namespace App\Observers;

use App\Enums\Role;
use App\Models\User;
use App\Services\NotificationDeliveryService;

class UserObserver
{
    public function __construct(private readonly NotificationDeliveryService $notifications) {}

    public function created(User $user): void
    {
        $this->notifyAdminsForPrivilegedAccount($user);
    }

    public function updated(User $user): void
    {
        if ($user->wasChanged('role')) {
            $this->notifyAdminsForPrivilegedAccount($user);
        }
    }

    private function notifyAdminsForPrivilegedAccount(User $user): void
    {
        if (! in_array($user->role, [Role::Staff, Role::Admin], true)) {
            return;
        }

        $this->notifications->sendToRole(
            Role::Admin,
            'account.privileged_created',
            'Staff account created',
            'A new '.$user->role->value.' account was created.',
            '/admin',
            'users',
            'user',
            $user->id,
            excludeUserId: $user->id,
            dedupeKey: 'privileged-account:'.$user->id,
        );
    }
}
