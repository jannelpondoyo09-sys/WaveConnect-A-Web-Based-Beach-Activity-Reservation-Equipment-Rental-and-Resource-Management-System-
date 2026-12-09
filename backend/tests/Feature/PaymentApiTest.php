<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PaymentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_confirm_and_reject_online_payments(): void
    {
        $customer = User::query()->create([
            'name' => 'Payment Customer',
            'email' => 'payment-customer@example.test',
            'password' => 'safe-password',
            'role' => Role::Customer,
        ]);
        $staff = User::query()->create([
            'name' => 'Payment Staff',
            'email' => 'payment-staff@example.test',
            'password' => 'safe-password',
            'role' => Role::Staff,
        ]);
        $activity = Activity::query()->create([
            'name' => 'Payment Surfing',
            'type' => 'surfing',
            'description' => 'Test session',
            'price' => 500,
            'duration_minutes' => 60,
            'max_participants' => 4,
            'is_active' => true,
        ]);
        $schedule = ActivitySchedule::query()->create([
            'activity_id' => $activity->id,
            'instructor_id' => null,
            'date' => Carbon::tomorrow()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'capacity' => 4,
            'booked_count' => 1,
        ]);
        $reservation = Reservation::query()->create([
            'user_id' => $customer->id,
            'activity_schedule_id' => $schedule->id,
            'participants' => 1,
            'status' => ReservationStatus::Pending,
            'unit_price' => 500,
            'total_amount' => 500,
            'payment_status' => 'unpaid',
        ]);
        $payment = Payment::query()->create([
            'payable_type' => Reservation::class,
            'payable_id' => $reservation->id,
            'amount' => 500,
            'method' => 'gcash',
            'reference_no' => 'GCASH-123',
            'status' => 'pending',
        ]);

        $staffToken = $staff->createToken('test')->plainTextToken;
        $this->withToken($staffToken)
            ->postJson("/api/v1/payments/{$payment->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'confirmed');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'payment_status' => 'paid',
            'status' => 'confirmed',
        ]);

        $secondReservation = Reservation::query()->create([
            'user_id' => $customer->id,
            'activity_schedule_id' => $schedule->id,
            'participants' => 1,
            'status' => ReservationStatus::Pending,
            'unit_price' => 500,
            'total_amount' => 500,
            'payment_status' => 'pending',
        ]);
        $second = $secondReservation->payments()->create([
            'amount' => 500,
            'method' => 'maya',
            'reference_no' => 'MAYA-456',
            'status' => 'pending',
        ]);
        $this->withToken($staffToken)
            ->postJson("/api/v1/payments/{$second->id}/reject", [
                'reason' => 'Reference number could not be verified.',
            ])
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'rejected');

        $this->assertDatabaseHas('payments', [
            'id' => $second->id,
            'status' => 'rejected',
            'rejection_reason' => 'Reference number could not be verified.',
        ]);
    }

    public function test_customer_cannot_access_payment_verification(): void
    {
        $customer = User::query()->create([
            'name' => 'Customer',
            'email' => 'payment-forbidden@example.test',
            'password' => 'safe-password',
            'role' => Role::Customer,
        ]);
        $token = $customer->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/payments')
            ->assertForbidden();
    }

    public function test_customer_can_resubmit_a_rejected_payment(): void
    {
        $customer = User::query()->create([
            'name' => 'Resubmitting Customer',
            'email' => 'payment-resubmit@example.test',
            'password' => 'safe-password',
            'role' => Role::Customer,
        ]);
        $staff = User::query()->create([
            'name' => 'Payment Reviewer',
            'email' => 'payment-reviewer@example.test',
            'password' => 'safe-password',
            'role' => Role::Staff,
        ]);
        $activity = Activity::query()->create([
            'name' => 'Resubmission Surfing',
            'type' => 'surfing',
            'description' => 'Test session',
            'price' => 500,
            'duration_minutes' => 60,
            'max_participants' => 4,
            'is_active' => true,
        ]);
        $schedule = ActivitySchedule::query()->create([
            'activity_id' => $activity->id,
            'instructor_id' => null,
            'date' => Carbon::tomorrow()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'capacity' => 4,
            'booked_count' => 1,
        ]);
        $reservation = Reservation::query()->create([
            'user_id' => $customer->id,
            'activity_schedule_id' => $schedule->id,
            'participants' => 1,
            'status' => ReservationStatus::Pending,
            'unit_price' => 500,
            'total_amount' => 500,
            'payment_status' => 'pending',
        ]);
        $firstPayment = $reservation->payments()->create([
            'amount' => 500,
            'method' => 'gcash',
            'reference_no' => 'GCASH-INITIAL-1',
            'status' => 'pending',
        ]);

        $this->withToken($staff->createToken('test')->plainTextToken)
            ->postJson("/api/v1/payments/{$firstPayment->id}/reject", [
                'reason' => 'Reference number could not be verified.',
            ])
            ->assertOk();

        $this->withToken($customer->createToken('test')->plainTextToken)
            ->postJson("/api/v1/reservations/{$reservation->id}/payments", [
                'payment_method' => 'maya',
                'reference_no' => 'MAYA-RESUBMIT-1',
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.payment.reference_no', 'MAYA-RESUBMIT-1');

        $this->assertDatabaseHas('payments', [
            'id' => $firstPayment->id,
            'status' => 'rejected',
        ]);
        $this->assertDatabaseHas('payments', [
            'payable_type' => Reservation::class,
            'payable_id' => $reservation->id,
            'reference_no' => 'MAYA-RESUBMIT-1',
            'status' => 'pending',
        ]);
    }
}
