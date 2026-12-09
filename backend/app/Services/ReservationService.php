<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Instructor;
use App\Models\Reservation;
use App\Models\User;
use App\Repositories\ReservationRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class ReservationService
{
    public function __construct(private readonly ReservationRepository $reservations) {}

    /**
     * @param  array{activity_schedule_id:int, participants:int, notes?:string|null}  $attributes
     */
    public function create(User $user, array $attributes): Reservation
    {
        return DB::transaction(
            fn (): Reservation => $this->createLocked($user->id, null, null, $attributes, null),
            attempts: 3,
        );
    }

    /**
     * @param  array{activity_schedule_id:int, participants:int}  $attributes
     * @param  array{payment_method:string, reference_no?:string|null}  $payment
     */
    public function createWalkIn(string $name, string $phone, array $attributes, array $payment): Reservation
    {
        return DB::transaction(
            fn (): Reservation => $this->createLocked(null, $name, $phone, $attributes, $payment),
            attempts: 3,
        );
    }

    /**
     * @param  array{activity_schedule_id:int, participants:int, notes?:string|null}  $attributes
     * @param  array{payment_method:string, reference_no?:string|null}|null  $payment
     */
    private function createLocked(
        ?int $userId,
        ?string $walkInName,
        ?string $walkInPhone,
        array $attributes,
        ?array $payment,
    ): Reservation {
        $schedule = ActivitySchedule::query()
            ->lockForUpdate()
            ->findOrFail($attributes['activity_schedule_id']);
        $activity = Activity::query()->lockForUpdate()->findOrFail($schedule->activity_id);

        if (! $activity->is_active) {
            throw ValidationException::withMessages([
                'activity_schedule_id' => 'The selected activity is no longer available.',
            ]);
        }

        if ($schedule->instructor_id !== null) {
            $instructor = Instructor::query()->lockForUpdate()->findOrFail($schedule->instructor_id);

            if (! $instructor->is_available) {
                throw ValidationException::withMessages([
                    'activity_schedule_id' => 'The instructor for this session is not available.',
                ]);
            }
        }

        if ($attributes['participants'] > $activity->max_participants) {
            throw ValidationException::withMessages([
                'participants' => 'Participant count exceeds the activity limit.',
            ]);
        }

        $startsAt = Carbon::parse($schedule->date->toDateString().' '.$schedule->start_time);

        if ($startsAt->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages([
                'activity_schedule_id' => 'Reservations can only be made for future sessions.',
            ]);
        }

        if ($schedule->booked_count + $attributes['participants'] > $schedule->capacity) {
            throw ValidationException::withMessages([
                'participants' => 'There are not enough spaces remaining in this session.',
            ]);
        }

        $unitPriceCents = $this->priceToCents((string) $activity->price);
        $totalAmount = $this->formatCents($unitPriceCents * $attributes['participants']);
        $reservation = Reservation::query()->create([
            'user_id' => $userId,
            'walk_in_name' => $walkInName,
            'walk_in_phone' => $walkInPhone,
            'activity_schedule_id' => $schedule->id,
            'participants' => $attributes['participants'],
            'status' => $payment === null ? ReservationStatus::Pending : ReservationStatus::Confirmed,
            'notes' => $attributes['notes'] ?? null,
            'unit_price' => $this->formatCents($unitPriceCents),
            'total_amount' => $totalAmount,
            'payment_status' => $payment === null ? 'unpaid' : 'paid',
            'payment_method' => $payment['payment_method'] ?? null,
            'payment_reference' => $payment['reference_no'] ?? null,
            'paid_amount' => $payment === null ? '0.00' : $totalAmount,
            'paid_at' => $payment === null ? null : now(),
        ]);

        $schedule->increment('booked_count', $attributes['participants']);

        return $reservation->refresh();
    }

    /**
     * @param  array{participants:int, notes?:string|null}  $attributes
     */
    public function update(Reservation $reservation, array $attributes): Reservation
    {
        return DB::transaction(function () use ($reservation, $attributes): Reservation {
            $reservation = $this->reservations->lockForUpdate($reservation->id);

            if (! in_array($reservation->status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending or confirmed reservations can be updated.',
                ]);
            }
            if ($reservation->payment_status !== 'unpaid') {
                $this->throwConflict('payment_status', 'A paid reservation cannot be changed.');
            }

            $schedule = ActivitySchedule::query()->lockForUpdate()->findOrFail($reservation->activity_schedule_id);
            $activity = Activity::query()->lockForUpdate()->findOrFail($schedule->activity_id);
            $participantDelta = $attributes['participants'] - $reservation->participants;

            if ($attributes['participants'] > $activity->max_participants) {
                throw ValidationException::withMessages([
                    'participants' => 'Participant count exceeds the activity limit.',
                ]);
            }

            if ($participantDelta < 0 && $schedule->booked_count < abs($participantDelta)) {
                throw new LogicException('Reservation participant reduction exceeds the schedule booking count.');
            }

            if ($participantDelta > 0 && $schedule->booked_count + $participantDelta > $schedule->capacity) {
                throw ValidationException::withMessages([
                    'participants' => 'There are not enough spaces remaining in this session.',
                ]);
            }

            if ($participantDelta !== 0) {
                $schedule->increment('booked_count', $participantDelta);
            }
            $reservation->update([
                ...$attributes,
                'total_amount' => $this->formatCents(
                    $this->priceToCents((string) $reservation->unit_price) * $attributes['participants'],
                ),
            ]);

            return $reservation->refresh();
        }, attempts: 3);
    }

    public function transition(Reservation $reservation, ReservationStatus $nextStatus): Reservation
    {
        return DB::transaction(function () use ($reservation, $nextStatus): Reservation {
            $reservation = $this->reservations->lockForUpdate($reservation->id);
            $reservation->status->assertCanTransitionTo($nextStatus);

            if ($nextStatus === ReservationStatus::Confirmed
                && ! $reservation->payments()->where('status', 'confirmed')->exists()) {
                $this->throwConflict(
                    'payment_status',
                    'Confirm a payment or record a cash payment before confirming this reservation.',
                );
            }

            if (in_array($nextStatus, [ReservationStatus::Rejected, ReservationStatus::Cancelled], true)) {
                $schedule = ActivitySchedule::query()
                    ->lockForUpdate()
                    ->findOrFail($reservation->activity_schedule_id);

                if ($schedule->booked_count < $reservation->participants) {
                    throw new LogicException('Reservation participant count exceeds the schedule booking count.');
                }

                $schedule->decrement('booked_count', $reservation->participants);
            }

            $reservation->update(['status' => $nextStatus]);

            return $reservation->refresh();
        }, attempts: 3);
    }

    /**
     * @param  array{payment_method:string, amount_received:string|int|float}  $payment
     */
    public function recordPayment(Reservation $reservation, array $payment): Reservation
    {
        return DB::transaction(function () use ($reservation, $payment): Reservation {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->payment_status !== 'unpaid') {
                $this->throwConflict('payment_status', 'This reservation has already been paid.');
            }

            if (! in_array($reservation->status, [
                ReservationStatus::Pending,
                ReservationStatus::Confirmed,
                ReservationStatus::Completed,
            ], true)) {
                $this->throwConflict('status', 'Payment can only be recorded for an active reservation.');
            }

            $receivedCents = $this->priceToCents((string) $payment['amount_received']);
            $dueCents = $this->priceToCents((string) $reservation->total_amount);

            if ($receivedCents < $dueCents) {
                throw ValidationException::withMessages([
                    'amount_received' => 'The amount received must cover the reservation total.',
                ]);
            }

            if ($payment['payment_method'] !== 'cash' && $receivedCents !== $dueCents) {
                throw ValidationException::withMessages([
                    'amount_received' => 'For GCash or other payment, enter the exact reservation total.',
                ]);
            }

            $reservation->update([
                'payment_status' => 'paid',
                'payment_method' => $payment['payment_method'],
                'paid_amount' => $this->formatCents($dueCents),
                'paid_at' => now(),
                ...($reservation->status === ReservationStatus::Pending
                    ? ['status' => ReservationStatus::Confirmed]
                    : []),
            ]);

            return $reservation->refresh();
        }, attempts: 3);
    }

    private function priceToCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function formatCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }

    private function throwConflict(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message])->status(409);
    }
}
