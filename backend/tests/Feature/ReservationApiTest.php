<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ReservationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_book_and_only_sees_their_own_reservations(): void
    {
        $schedule = $this->createSchedule();
        $customer = $this->createUser('reservation-owner@example.test', Role::Customer);
        $otherCustomer = $this->createUser('reservation-other@example.test', Role::Customer);
        $token = $customer->createToken('test')->plainTextToken;

        $created = $this->withToken($token)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 2,
                'notes' => 'First time surfing.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.reservation.status', 'pending')
            ->assertJsonPath('data.reservation.schedule.remaining_capacity', 2)
            ->assertJsonPath('data.reservation.schedule.activity.name', 'Surfing');

        $reservationId = $created->json('data.reservation.id');
        $this->assertDatabaseHas('reservations', [
            'id' => $reservationId,
            'user_id' => $customer->id,
            'status' => 'pending',
        ]);
        $this->assertSame(2, $schedule->fresh()->booked_count);

        Auth::forgetGuards();
        $otherToken = $otherCustomer->createToken('test')->plainTextToken;
        $this->withToken($otherToken)
            ->getJson("/api/v1/reservations/{$reservationId}")
            ->assertForbidden();
        $this->withToken($otherToken)
            ->getJson('/api/v1/reservations')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0);
    }

    public function test_customer_booking_creates_one_pending_payment_with_reference(): void
    {
        $schedule = $this->createSchedule();
        $customer = $this->createUser('reservation-bank-transfer@example.test', Role::Customer);
        $token = $customer->createToken('test')->plainTextToken;

        $reservationId = $this->withToken($token)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 1,
                'payment_method' => 'bank_transfer',
                'reference_no' => 'TRANSFER-REFERENCE',
            ])
            ->assertCreated()
            ->assertJsonPath('data.reservation.payment_status', 'pending')
            ->assertJsonPath('data.reservation.latest_payment.reference_no', 'TRANSFER-REFERENCE')
            ->json('data.reservation.id');

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', [
            'payable_type' => Reservation::class,
            'payable_id' => $reservationId,
            'method' => 'bank_transfer',
            'reference_no' => 'TRANSFER-REFERENCE',
            'status' => 'pending',
        ]);
    }

    public function test_local_demo_payment_can_be_submitted_without_a_reference_or_real_account(): void
    {
        config([
            'rentals.demo_mode' => true,
            'rentals.payment_account_name' => '',
            'rentals.payment_account_number' => '',
        ]);
        $schedule = $this->createSchedule();
        $customer = $this->createUser('reservation-demo-payment@example.test', Role::Customer);
        $token = $customer->createToken('test')->plainTextToken;

        $reservationId = $this->withToken($token)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 1,
                'payment_method' => 'demo',
            ])
            ->assertCreated()
            ->json('data.reservation.id');

        $this->assertDatabaseHas('payments', [
            'payable_type' => Reservation::class,
            'payable_id' => $reservationId,
            'amount' => '750.00',
            'method' => 'demo',
            'reference_no' => null,
            'status' => 'pending',
        ]);

        config(['rentals.demo_mode' => false]);
        $this->withToken($token)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 1,
                'payment_method' => 'demo',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_method');
    }

    public function test_capacity_is_reserved_atomically_and_overbooking_is_rejected(): void
    {
        $schedule = $this->createSchedule(capacity: 2);
        $firstCustomer = $this->createUser('first-booker@example.test', Role::Customer);
        $firstToken = $firstCustomer->createToken('test')->plainTextToken;

        $this->withToken($firstToken)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 2,
            ])
            ->assertCreated();

        Auth::forgetGuards();
        $secondCustomer = $this->createUser('second-booker@example.test', Role::Customer);
        $secondToken = $secondCustomer->createToken('test')->plainTextToken;

        $this->withToken($secondToken)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.participants.0', 'There are not enough spaces remaining in this session.');

        $this->assertSame(2, $schedule->fresh()->booked_count);
        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_staff_transitions_release_capacity_for_rejected_and_cancelled_bookings(): void
    {
        $schedule = $this->createSchedule();
        $customer = $this->createUser('transition-customer@example.test', Role::Customer);
        $staff = $this->createUser('transition-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;

        $reservation = $this->withToken($customerToken)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 2,
            ])
            ->assertCreated()
            ->json('data.reservation.id');

        Auth::forgetGuards();
        $staffToken = $staff->createToken('test')->plainTextToken;
        $this->withToken($staffToken)
            ->postJson("/api/v1/reservations/{$reservation}/reject")
            ->assertOk()
            ->assertJsonPath('data.reservation.status', 'rejected');
        $this->assertSame(0, $schedule->fresh()->booked_count);

        Auth::forgetGuards();
        $customerToken = $customer->createToken('test')->plainTextToken;
        $secondReservation = $this->withToken($customerToken)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 1,
            ])
            ->assertCreated()
            ->json('data.reservation.id');

        Auth::forgetGuards();
        $this->withToken($staffToken)
            ->postJson("/api/v1/reservations/{$secondReservation}/confirm")
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->withToken($staffToken)
            ->patchJson("/api/v1/reservations/{$secondReservation}/payment", [
                'payment_method' => 'cash',
                'amount_received' => '750.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.reservation.status', 'confirmed');

        Auth::forgetGuards();
        $this->withToken($customerToken)
            ->postJson("/api/v1/reservations/{$secondReservation}/cancel")
            ->assertOk()
            ->assertJsonPath('data.reservation.status', 'cancelled');
        $this->assertSame(0, $schedule->fresh()->booked_count);

        Auth::forgetGuards();
        $this->withToken($customerToken)
            ->postJson("/api/v1/reservations/{$secondReservation}/cancel")
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Reservation cannot transition from cancelled to cancelled.');
    }

    public function test_staff_updates_adjust_capacity_and_completed_bookings_remain_recorded(): void
    {
        $schedule = $this->createSchedule(capacity: 3);
        $customer = $this->createUser('update-customer@example.test', Role::Customer);
        $staff = $this->createUser('update-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;

        $reservationId = $this->withToken($customerToken)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 2,
            ])
            ->assertCreated()
            ->json('data.reservation.id');

        Auth::forgetGuards();
        $staffToken = $staff->createToken('test')->plainTextToken;
        $this->withToken($staffToken)
            ->putJson("/api/v1/reservations/{$reservationId}", [
                'participants' => 3,
                'notes' => 'Updated participant count.',
            ])
            ->assertOk()
            ->assertJsonPath('data.reservation.participants', 3);
        $this->assertSame(3, $schedule->fresh()->booked_count);

        $this->withToken($staffToken)
            ->putJson("/api/v1/reservations/{$reservationId}", [
                'participants' => 1,
                'notes' => null,
            ])
            ->assertOk();
        $this->assertSame(1, $schedule->fresh()->booked_count);

        $this->withToken($staffToken)
            ->putJson("/api/v1/reservations/{$reservationId}", [
                'participants' => 4,
            ])
            ->assertUnprocessable();
        $this->assertSame(1, $schedule->fresh()->booked_count);

        $this->withToken($staffToken)
            ->patchJson("/api/v1/reservations/{$reservationId}/payment", [
                'payment_method' => 'cash',
                'amount_received' => '2250.00',
            ])
            ->assertOk();
        $this->withToken($staffToken)
            ->postJson("/api/v1/reservations/{$reservationId}/complete")
            ->assertOk()
            ->assertJsonPath('data.reservation.status', 'completed');
        $this->assertSame(1, $schedule->fresh()->booked_count);
        $this->assertSame(ReservationStatus::Completed, Reservation::findOrFail($reservationId)->status);
    }

    public function test_customers_cannot_confirm_or_change_reservations(): void
    {
        $schedule = $this->createSchedule();
        $customer = $this->createUser('action-customer@example.test', Role::Customer);
        $token = $customer->createToken('test')->plainTextToken;

        $reservationId = $this->withToken($token)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 1,
            ])
            ->assertCreated()
            ->json('data.reservation.id');

        $this->withToken($token)
            ->postJson("/api/v1/reservations/{$reservationId}/confirm")
            ->assertForbidden();
        $this->withToken($token)
            ->putJson("/api/v1/reservations/{$reservationId}", [
                'participants' => 2,
            ])
            ->assertForbidden();
    }

    public function test_staff_records_activity_payment_and_paid_cancellation_is_non_refundable(): void
    {
        $schedule = $this->createSchedule();
        $customer = $this->createUser('reservation-payment-customer@example.test', Role::Customer);
        $staff = $this->createUser('reservation-payment-staff@example.test', Role::Staff);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $reservationId = $this->withToken($customerToken)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 2,
            ])
            ->assertCreated()
            ->assertJsonPath('data.reservation.total_amount', '1500.00')
            ->assertJsonPath('data.reservation.payment_status', 'unpaid')
            ->assertJsonPath('data.reservation.paid_amount', '0.00')
            ->json('data.reservation.id');

        $this->withToken($customerToken)
            ->patchJson("/api/v1/reservations/{$reservationId}/payment", [
                'payment_method' => 'cash',
                'amount_received' => '1500.00',
            ])
            ->assertForbidden();

        Auth::forgetGuards();
        $staffToken = $staff->createToken('test')->plainTextToken;
        $this->withToken($staffToken)
            ->patchJson("/api/v1/reservations/{$reservationId}/payment", [
                'payment_method' => 'cash',
                'amount_received' => '1600.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.reservation.payment_status', 'paid')
            ->assertJsonPath('data.reservation.paid_amount', '1500.00');
        $this->withToken($staffToken)
            ->patchJson("/api/v1/reservations/{$reservationId}/payment", [
                'payment_method' => 'cash',
                'amount_received' => '1500.00',
            ])
            ->assertStatus(409);

        Auth::forgetGuards();
        $this->withToken($customerToken)
            ->postJson("/api/v1/reservations/{$reservationId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.reservation.payment_status', 'paid')
            ->assertJsonPath('data.reservation.latest_payment.status', 'confirmed');
        $this->assertSame(Reservation::query()->findOrFail($reservationId)->payment_status, 'paid');
    }

    public function test_payment_failure_rolls_back_the_new_reservation(): void
    {
        $schedule = $this->createSchedule();
        $customer = $this->createUser('reservation-payment-failure@example.test', Role::Customer);
        $token = $customer->createToken('test')->plainTextToken;

        $this->mock(\App\Services\PaymentService::class, function ($mock): void {
            $mock->shouldReceive('createOnline')->once()->andThrow(new \RuntimeException('Payment insert failed.'));
        });

        $this->withToken($token)
            ->postJson('/api/v1/reservations', [
                'activity_schedule_id' => $schedule->id,
                'participants' => 1,
                'payment_method' => 'gcash',
                'reference_no' => 'GCASH-ROLLBACK-1',
            ])
            ->assertServerError();

        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(0, $schedule->fresh()->booked_count);
    }

    public function test_staff_reservations_can_filter_by_activity_and_customer_search(): void
    {
        $schedule = $this->createSchedule();
        $customer = $this->createUser('staff-search-customer@example.test', Role::Customer);
        $customer->update(['name' => 'Ari Guest']);
        Reservation::query()->create([
            'user_id' => $customer->id,
            'activity_schedule_id' => $schedule->id,
            'participants' => 1,
            'status' => 'pending',
        ]);
        $staff = $this->createUser('staff-search@example.test', Role::Staff);
        $token = $staff->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/reservations?activity_id='.$schedule->activity_id.'&search=Ari&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.user.name', 'Ari Guest');

        $this->withToken($token)
            ->getJson('/api/v1/reservations?activity_id=9999')
            ->assertUnprocessable()
            ->assertJsonPath('errors.activity_id.0', 'The selected activity id is invalid.');
    }

    private function createSchedule(int $capacity = 4): ActivitySchedule
    {
        $activity = Activity::query()->create([
            'name' => 'Surfing',
            'description' => 'A Dahican surfing lesson.',
            'price' => 750,
            'duration_minutes' => 60,
            'max_participants' => 4,
            'is_active' => true,
        ]);

        return ActivitySchedule::query()->create([
            'activity_id' => $activity->id,
            'instructor_id' => null,
            'date' => Carbon::tomorrow()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'capacity' => $capacity,
            'booked_count' => 0,
        ]);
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
