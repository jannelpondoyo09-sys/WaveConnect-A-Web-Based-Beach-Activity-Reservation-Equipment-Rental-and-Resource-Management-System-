<?php

namespace Tests\Feature;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentCondition;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WalkInApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_create_a_paid_cash_walk_in_with_activity_and_equipment(): void
    {
        $staff = $this->createUser(Role::Staff);
        $schedule = $this->createSchedule();
        $equipment = $this->createEquipment();

        $response = $this->withToken($staff->createToken('test')->plainTextToken)
            ->postJson('/api/v1/walk-ins', [
                'name' => 'Ava Santos',
                'phone' => '09171234567',
                'activity_schedule_id' => $schedule->id,
                'participants' => 2,
                'items' => [['equipment_id' => $equipment->id, 'quantity' => 2]],
                'duration_hours' => 4,
                'payment_method' => 'cash',
                'amount_received' => '1500.00',
            ])
            ->assertCreated()
            ->assertJsonPath('data.receipt.customer.name', 'Ava Santos')
            ->assertJsonPath('data.receipt.total', '1200.00')
            ->assertJsonPath('data.receipt.payment.amount_received', '1500.00')
            ->assertJsonPath('data.receipt.payment.change_due', '300.00')
            ->assertJsonPath('data.reservation.payment_status', 'paid')
            ->assertJsonPath('data.rental.payment_status', 'paid')
            ->assertJsonPath('data.rental.status', 'checked_out');

        $reservationId = $response->json('data.reservation.id');
        $rentalId = $response->json('data.rental.id');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservationId,
            'user_id' => null,
            'walk_in_name' => 'Ava Santos',
            'walk_in_phone' => '09171234567',
            'participants' => 2,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'paid_amount' => '1000.00',
        ]);
        $this->assertDatabaseHas('rental_transactions', [
            'id' => $rentalId,
            'user_id' => null,
            'guest_name' => 'Ava Santos',
            'guest_phone' => '09171234567',
            'status' => 'checked_out',
            'payment_status' => 'paid',
            'paid_amount' => '200.00',
        ]);
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseHas('payments', [
            'payable_type' => \App\Models\Reservation::class,
            'payable_id' => $reservationId,
            'amount' => '1000.00',
            'method' => 'cash',
            'status' => 'confirmed',
        ]);
        $this->assertDatabaseHas('payments', [
            'payable_type' => \App\Models\RentalTransaction::class,
            'payable_id' => $rentalId,
            'amount' => '200.00',
            'method' => 'cash',
            'status' => 'confirmed',
        ]);
        $this->assertSame(2, $schedule->fresh()->booked_count);
        $this->assertSame(2, $equipment->fresh()->quantity_rented);
    }

    public function test_staff_can_create_a_paid_gcash_walk_in_and_persist_the_reference(): void
    {
        $staff = $this->createUser(Role::Admin);
        $schedule = $this->createSchedule();

        $response = $this->withToken($staff->createToken('test')->plainTextToken)
            ->postJson('/api/v1/walk-ins', [
                'name' => 'Noah Reyes',
                'phone' => '09181234567',
                'activity_schedule_id' => $schedule->id,
                'participants' => 1,
                'payment_method' => 'gcash',
                'reference_no' => 'GC-REFERENCE-001',
            ])
            ->assertCreated()
            ->assertJsonPath('data.reservation.payment_method', 'gcash')
            ->assertJsonPath('data.reservation.payment_reference', 'GC-REFERENCE-001')
            ->assertJsonPath('data.receipt.payment.reference_no', 'GC-REFERENCE-001')
            ->assertJsonPath('data.receipt.payment.change_due', '0.00');

        $this->assertDatabaseHas('reservations', [
            'id' => $response->json('data.reservation.id'),
            'payment_reference' => 'GC-REFERENCE-001',
            'payment_status' => 'paid',
        ]);
        $this->assertDatabaseHas('payments', [
            'payable_type' => \App\Models\Reservation::class,
            'payable_id' => $response->json('data.reservation.id'),
            'method' => 'gcash',
            'reference_no' => 'GC-REFERENCE-001',
            'status' => 'confirmed',
        ]);
        $this->assertDatabaseHas('reservations', ['user_id' => null, 'walk_in_name' => 'Noah Reyes']);
    }

    public function test_customer_cannot_create_walk_ins(): void
    {
        $customer = $this->createUser(Role::Customer);

        $this->withToken($customer->createToken('test')->plainTextToken)
            ->postJson('/api/v1/walk-ins', [])
            ->assertForbidden();
    }

    public function test_capacity_failure_rolls_back_the_reservation_and_equipment_checkout(): void
    {
        $staff = $this->createUser(Role::Staff);
        $schedule = $this->createSchedule(capacity: 1);
        $equipment = $this->createEquipment();

        $this->withToken($staff->createToken('test')->plainTextToken)
            ->postJson('/api/v1/walk-ins', [
                'name' => 'Mia Cruz',
                'phone' => '09191234567',
                'activity_schedule_id' => $schedule->id,
                'participants' => 2,
                'items' => [['equipment_id' => $equipment->id, 'quantity' => 1]],
                'duration_hours' => 4,
                'payment_method' => 'cash',
                'amount_received' => '2000.00',
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('rental_transactions', 0);
        $this->assertSame(0, $schedule->fresh()->booked_count);
        $this->assertSame(0, $equipment->fresh()->quantity_rented);
    }

    private function createSchedule(int $capacity = 4): ActivitySchedule
    {
        $activity = Activity::query()->create([
            'name' => 'Surfing',
            'description' => 'A local surf lesson.',
            'price' => '500.00',
            'duration_minutes' => 60,
            'max_participants' => 4,
            'is_active' => true,
        ]);

        return ActivitySchedule::query()->create([
            'activity_id' => $activity->id,
            'date' => Carbon::tomorrow()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'capacity' => $capacity,
            'booked_count' => 0,
        ]);
    }

    private function createEquipment(): Equipment
    {
        return Equipment::query()->create([
            'name' => 'Longboard',
            'category' => EquipmentCategory::Surfboard,
            'rental_price' => '100.00',
            'condition' => EquipmentCondition::Good,
            'quantity_total' => 4,
            'quantity_rented' => 0,
            'quantity_damaged' => 0,
            'quantity_maintenance' => 0,
            'low_stock_threshold' => 1,
            'is_active' => true,
        ]);
    }

    private function createUser(Role $role): User
    {
        $email = strtolower($role->value).'-walk-in-'.uniqid().'@example.test';

        return User::query()->create([
            'name' => 'Walk In Test User',
            'email' => $email,
            'password' => 'safe-password',
            'role' => $role,
        ]);
    }
}
