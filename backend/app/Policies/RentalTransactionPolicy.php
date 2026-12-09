<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\RentalTransaction;
use App\Models\User;

class RentalTransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [Role::Customer, Role::Staff, Role::Admin], true);
    }

    public function view(User $user, RentalTransaction $rentalTransaction): bool
    {
        return $this->isStaff($user) || $rentalTransaction->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->role === Role::Customer;
    }

    public function update(User $user, RentalTransaction $rentalTransaction): bool
    {
        return $this->isStaff($user);
    }

    public function checkout(User $user, RentalTransaction $rentalTransaction): bool
    {
        return $this->isStaff($user);
    }

    public function recordPayment(User $user, RentalTransaction $rentalTransaction): bool
    {
        return $this->isStaff($user);
    }

    public function recordFeePayment(User $user, RentalTransaction $rentalTransaction): bool
    {
        return $this->isStaff($user);
    }

    public function return(User $user, RentalTransaction $rentalTransaction): bool
    {
        return $this->isStaff($user);
    }

    public function cancel(User $user, RentalTransaction $rentalTransaction): bool
    {
        return $this->isStaff($user) || $rentalTransaction->user_id === $user->id;
    }

    private function isStaff(User $user): bool
    {
        return in_array($user->role, [Role::Staff, Role::Admin], true);
    }
}
