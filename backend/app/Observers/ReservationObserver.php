<?php

namespace App\Observers;

use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\Reservation;
use App\Services\NotificationDeliveryService;

class ReservationObserver
{
    public function __construct(private readonly NotificationDeliveryService $notifications) {}

    private function confirmedMessage(Reservation $reservation): string
    {
        $reservation->loadMissing('schedule');
        if ($reservation->schedule === null) {
            return 'Your reservation has been confirmed.';
        }

        $schedule = $reservation->schedule;
        return 'Your reservation is confirmed for '.$schedule->date->toFormattedDateString()
            .', '.$schedule->start_time.' to '.$schedule->end_time.'.';
    }

    public function created(Reservation $reservation): void
    {
        if ($reservation->user_id === null || $reservation->status !== ReservationStatus::Pending) {
            return;
        }

        $this->notifications->sendToRole(
            Role::Staff,
            'reservation.requested',
            'New reservation request',
            'A customer submitted reservation '.$reservation->id.'.',
            '/staff/reservations',
            'calendar',
            'reservation',
            $reservation->id,
            dedupeKey: 'reservation-requested:'.$reservation->id,
        );
    }

    public function updated(Reservation $reservation): void
    {
        if (! $reservation->wasChanged('status') || $reservation->user === null) {
            return;
        }

        [$event, $title, $message] = match ($reservation->status) {
            ReservationStatus::Confirmed => ['reservation.confirmed', 'Reservation confirmed', $this->confirmedMessage($reservation)],
            ReservationStatus::Rejected => ['reservation.rejected', 'Reservation update', 'Your reservation could not be confirmed.'],
            ReservationStatus::Completed => ['reservation.completed', 'Reservation completed', 'Your activity reservation is complete.'],
            ReservationStatus::Cancelled => ['reservation.cancelled', 'Reservation cancelled', 'Your reservation has been cancelled.'],
            default => [null, null, null],
        };

        if ($event === null) {
            return;
        }

        $this->notifications->sendToUser(
            $reservation->user,
            $event,
            $title,
            $message,
            '/bookings',
            'calendar',
            'reservation',
            $reservation->id,
            dedupeKey: $event.':'.$reservation->id,
        );
    }
}



