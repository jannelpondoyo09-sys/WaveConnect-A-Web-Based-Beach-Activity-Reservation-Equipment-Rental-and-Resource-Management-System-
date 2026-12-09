<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\RentalTransaction;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AuthorizationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_reservation_ownership_is_enforced_and_staff_can_moderate(): void
    {
        $owner = $this->createUser('owner@example.test', Role::Customer);
        $otherCustomer = $this->createUser('other@example.test', Role::Customer);
        $staff = $this->createUser('staff@example.test', Role::Staff);
        $reservation = new Reservation(['user_id' => $owner->id]);

        $this->assertTrue(Gate::forUser($owner)->allows('view', $reservation));
        $this->assertTrue(Gate::forUser($owner)->allows('cancel', $reservation));
        $this->assertFalse(Gate::forUser($otherCustomer)->allows('view', $reservation));
        $this->assertFalse(Gate::forUser($otherCustomer)->allows('cancel', $reservation));
        $this->assertTrue(Gate::forUser($staff)->allows('confirm', $reservation));
    }

    public function test_rental_ownership_and_admin_user_management_are_authorized(): void
    {
        $owner = $this->createUser('renter@example.test', Role::Customer);
        $otherCustomer = $this->createUser('another-renter@example.test', Role::Customer);
        $admin = $this->createUser('policy-admin@example.test', Role::Admin);
        $rental = new RentalTransaction(['user_id' => $owner->id]);
        $otherUser = $this->createUser('managed@example.test', Role::Customer);

        $this->assertTrue(Gate::forUser($owner)->allows('view', $rental));
        $this->assertFalse(Gate::forUser($otherCustomer)->allows('view', $rental));
        $this->assertTrue(Gate::forUser($admin)->allows('checkout', $rental));
        $this->assertTrue(Gate::forUser($admin)->allows('changeRole', $otherUser));
        $this->assertFalse(Gate::forUser($admin)->allows('changeRole', $admin));
        $this->assertFalse(Gate::forUser($owner)->allows('changeRole', $otherUser));
    }

    private function createUser(string $email, Role $role): User
    {
        return User::query()->create([
            'name' => 'Test User',
            'email' => $email,
            'password' => 'safe-password',
            'role' => $role,
        ]);
    }
}
