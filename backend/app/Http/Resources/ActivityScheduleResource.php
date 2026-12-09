<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'activity_id' => $this->activity_id,
            'instructor_id' => $this->instructor_id,
            'date' => $this->date->toDateString(),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'capacity' => $this->capacity,
            'booked_count' => $this->booked_count,
            'remaining_capacity' => max(0, $this->capacity - $this->booked_count),
            'activity' => ActivityResource::make($this->whenLoaded('activity')),
            'instructor' => InstructorResource::make($this->whenLoaded('instructor')),
        ];
    }
}
