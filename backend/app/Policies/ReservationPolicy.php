<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [Role::Customer, Role::Staff, Role::Admin], true);
    }

    public function view(User $user, Reservation $reservation): bool
    {
        return $this->isStaff($user) || $reservation->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->role === Role::Customer;
    }

    public function update(User $user, Reservation $reservation): bool
    {
        return $this->isStaff($user);
    }

    public function cancel(User $user, Reservation $reservation): bool
    {
        return $this->isStaff($user) || $reservation->user_id === $user->id;
    }

    public function confirm(User $user, Reservation $reservation): bool
    {
        return $this->isStaff($user);
    }

    public function reject(User $user, Reservation $reservation): bool
    {
        return $this->isStaff($user);
    }

    public function complete(User $user, Reservation $reservation): bool
    {
        return $this->isStaff($user);
    }

    public function recordPayment(User $user, Reservation $reservation): bool
    {
        return $this->isStaff($user);
    }

    private function isStaff(User $user): bool
    {
        return in_array($user->role, [Role::Staff, Role::Admin], true);
    }
}
