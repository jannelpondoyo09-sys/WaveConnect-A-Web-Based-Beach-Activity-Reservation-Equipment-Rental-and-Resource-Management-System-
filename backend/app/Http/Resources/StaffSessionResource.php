<?php

namespace App\Http\Resources;

use App\Enums\ReservationStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'capacity' => $this->capacity,
            'activity' => ActivityResource::make($this->whenLoaded('activity')),
            'instructor' => InstructorResource::make($this->whenLoaded('instructor')),
            'participants' => $this->whenLoaded('reservations', fn () => $this->reservations
                ->whereIn('status', [
                    ReservationStatus::Pending,
                    ReservationStatus::Confirmed,
                    ReservationStatus::Completed,
                ])
                ->map(fn ($reservation): array => [
                    'reservation_id' => $reservation->id,
                    'name' => $reservation->user?->full_name
                        ?? $reservation->walk_in_name
                        ?? 'Customer unavailable',
                    'participants' => $reservation->participants,
                    'status' => $reservation->status->value,
                ])
                ->values()),
        ];
    }
}
