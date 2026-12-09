<?php

namespace Tests\Feature;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentCondition;
use App\Enums\EquipmentStatus;
use App\Enums\QueueStatus;
use App\Enums\RentalStatus;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Equipment;
use App\Models\QueueEntry;
use App\Models\RentalTransaction;
use App\Models\Reservation;
use App\Models\User;
use App\Services\RentalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class NotificationEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reservations_notify_users_but_legacy_queue_rows_are_inert(): void
    {
        $staff = User::factory()->create(['role' => Role::Staff]);
        $customer = User::factory()->create([
            'role' => Role::Customer,
            'phone' => '09171234567',
        ]);
        $schedule = $this->createSchedule();

        $reservation = Reservation::query()->create([
            'user_id' => $customer->id,
            'activity_schedule_id' => $schedule->id,
            'participants' => 1,
            'status' => ReservationStatus::Pending,
        ]);
        $reservation->update(['status' => ReservationStatus::Confirmed]);
        $reservation->update(['status' => ReservationStatus::Completed]);

        foreach ([ReservationStatus::Rejected, ReservationStatus::Cancelled] as $status) {
            $reservationToTransition = Reservation::query()->create([
                'user_id' => $customer->id,
                'activity_schedule_id' => $schedule->id,
                'participants' => 1,
                'status' => ReservationStatus::Pending,
            ]);
            $reservationToTransition->update(['status' => $status]);
        }

        $this->assertContains('reservation.requested', $this->notificationEvents($staff));
        $this->assertContains('reservation.confirmed', $this->notificationEvents($customer));
        $this->assertContains('reservation.completed', $this->notificationEvents($customer));
        $this->assertContains('reservation.rejected', $this->notificationEvents($customer));
        $this->assertContains('reservation.cancelled', $this->notificationEvents($customer));

        QueueEntry::query()->create([
            'first_name' => 'Ava',
            'last_name' => 'Santos',
            'phone' => '09171234567',
            'queue_date' => today(),
            'queue_number' => 1,
            'status' => QueueStatus::Waiting,
            'estimated_wait_minutes' => 20,
            'registered_by' => $staff->id,
        ]);
        $entry = QueueEntry::query()->firstOrFail();
        $entry->update(['estimated_wait_minutes' => 35]);
        $entry->update(['status' => QueueStatus::Called]);

        $this->assertNotContains('queue.registered', $this->notificationEvents($customer));
        $this->assertNotContains('queue.wait_changed', $this->notificationEvents($customer));
        $this->assertNotContains('queue.called', $this->notificationEvents($customer));
        $this->assertDatabaseHas('queue_entries', ['id' => $entry->id, 'status' => QueueStatus::Called->value]);
    }

    public function test_rental_equipment_and_account_observers_notify_the_relevant_roles(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $customer = User::factory()->create(['role' => Role::Customer]);
        $staff = User::factory()->create(['role' => Role::Staff]);
        $equipment = $this->createEquipment();

        $this->assertContains('account.privileged_created', $this->notificationEvents($admin));
        $this->assertNotContains('equipment.low_availability', $this->notificationEvents($admin));

        $equipment->update([
            'condition' => EquipmentCondition::Damaged,
            'quantity_damaged' => 1,
        ]);
        $this->assertContains('equipment.damaged', $this->notificationEvents($admin));

        $equipment->update([
            'condition' => EquipmentCondition::UnderMaintenance,
            'quantity_damaged' => 0,
            'quantity_maintenance' => 1,
        ]);
        $this->assertTrue($admin->notifications()
            ->where('data->event', 'equipment.maintenance')
            ->where('data->related_id', $equipment->id)
            ->exists());

        $equipment->update([
            'condition' => EquipmentCondition::Good,
            'quantity_maintenance' => 0,
        ]);
        $rentals = app(RentalService::class);
        $rental = $rentals->request($customer, [
            'items' => [['equipment_id' => $equipment->id, 'quantity' => 3]],
            'due_at' => now()->addHours(8)->toIso8601String(),
        ]);

        $this->assertContains('rental.requested', $this->notificationEvents($staff));

        $rental = $rentals->checkout($rental, $staff);
        $this->assertContains('rental.checked_out', $this->notificationEvents($customer));
        $this->assertContains('equipment.low_availability', $this->notificationEvents($admin));
        $rentals->recordPayment($rental, [
            'payment_method' => 'gcash',
            'amount_received' => '900.00',
        ]);
        $this->assertContains('rental.payment_received', $this->notificationEvents($customer));

        $rentals->returnRental($rental, $staff, ['items' => [[
            'equipment_id' => $equipment->id,
            'returned_good_qty' => 2,
            'returned_damaged_qty' => 1,
            'returned_maintenance_qty' => 0,
        ]]]);
        $this->assertContains('rental.returned', $this->notificationEvents($customer));
        $this->assertContains('equipment.returned_damaged', $this->notificationEvents($staff));
        $this->assertContains('equipment.damaged', $this->notificationEvents($admin));

        $maintenanceEquipment = $this->createEquipment('NOTIFY-SURF-002');
        $maintenanceRental = $rentals->request($customer, [
            'equipment_ids' => [$maintenanceEquipment->id],
            'due_at' => now()->addHours(8)->toIso8601String(),
        ]);
        $maintenanceRental = $rentals->checkout($maintenanceRental, $staff);
        $rentals->returnRental($maintenanceRental, $staff, ['items' => [[
            'equipment_id' => $maintenanceEquipment->id,
            'return_condition' => EquipmentCondition::UnderMaintenance->value,
        ]]]);
        $this->assertTrue($admin->notifications()
            ->where('data->event', 'equipment.maintenance')
            ->where('data->related_id', $maintenanceEquipment->id)
            ->exists());
    }

    public function test_scheduler_sends_due_soon_and_overdue_reminders_once(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 09:00:00'));

        try {
            $customer = User::factory()->create(['role' => Role::Customer]);
            RentalTransaction::query()->create([
                'user_id' => $customer->id,
                'status' => RentalStatus::CheckedOut,
                'due_at' => now()->addHours(3),
                'total_amount' => '100.00',
            ]);
            RentalTransaction::query()->create([
                'user_id' => $customer->id,
                'status' => RentalStatus::CheckedOut,
                'due_at' => now()->subHour(),
                'total_amount' => '100.00',
            ]);

            $this->artisan('rentals:send-reminders')->assertExitCode(0);
            $this->artisan('rentals:send-reminders')->assertExitCode(0);

            $events = $this->notificationEvents($customer);
            $this->assertSame(1, count(array_filter($events, fn (string $event): bool => $event === 'rental.due_soon')));
            $this->assertSame(1, count(array_filter($events, fn (string $event): bool => $event === 'rental.overdue')));
        } finally {
            Carbon::setTestNow();
        }
    }

    private function createSchedule(): ActivitySchedule
    {
        $activity = Activity::query()->create([
            'name' => 'Surfing',
            'description' => 'A local surf lesson.',
            'price' => 750,
            'duration_minutes' => 60,
            'max_participants' => 4,
            'is_active' => true,
        ]);

        return ActivitySchedule::query()->create([
            'activity_id' => $activity->id,
            'date' => Carbon::tomorrow()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'capacity' => 4,
            'booked_count' => 0,
        ]);
    }

    private function createEquipment(string $label = 'surfboard one'): Equipment
    {
        return Equipment::query()->create([
            'name' => 'Demo Surfboard '.str_replace('-', ' ', $label),
            'category' => EquipmentCategory::Surfboard,
            'rental_price' => 300,
            'condition' => EquipmentCondition::Good,
            'status' => EquipmentStatus::Available,
            'quantity_total' => 4,
            'low_stock_threshold' => 2,
        ]);
    }

    /**
     * @return list<string>
     */
    private function notificationEvents(User $user): array
    {
        return $user->notifications()->get()
            ->map(fn ($notification): string => $notification->data['event'])
            ->all();
    }
}
