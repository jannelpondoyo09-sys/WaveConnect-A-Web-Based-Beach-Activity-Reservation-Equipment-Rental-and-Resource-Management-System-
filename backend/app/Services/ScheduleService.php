<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Instructor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleService
{
    /**
     * @param  array{activity_id:int, instructor_id:int|null, date:string, start_time:string, end_time:string, capacity:int}  $attributes
     */
    public function create(array $attributes): ActivitySchedule
    {
        return DB::transaction(function () use ($attributes): ActivitySchedule {
            $attributes = $this->normalizeTimes($attributes);
            $activity = $this->lockActivity($attributes['activity_id']);

            if (! $activity->is_active) {
                throw ValidationException::withMessages([
                    'activity_id' => 'The selected activity is not active.',
                ]);
            }

            $this->assertActivityCapacity($activity, $attributes['capacity']);
            $this->lockAndValidateInstructors([$attributes['instructor_id']], $attributes['instructor_id']);
            $this->assertValidTimeRange($attributes['start_time'], $attributes['end_time']);
            $this->assertNoOverlap(
                $attributes['instructor_id'],
                $attributes['date'],
                $attributes['start_time'],
                $attributes['end_time'],
            );

            return ActivitySchedule::query()->create($attributes);
        }, attempts: 3);
    }

    /**
     * @param  array{activity_id:int, instructor_id:int|null, date:string, start_time:string, end_time:string, capacity:int}  $attributes
     */
    public function update(ActivitySchedule $schedule, array $attributes): ActivitySchedule
    {
        return DB::transaction(function () use ($schedule, $attributes): ActivitySchedule {
            $schedule = ActivitySchedule::query()->lockForUpdate()->findOrFail($schedule->id);
            $attributes = $this->normalizeTimes($attributes);
            $activity = $this->lockActivity($attributes['activity_id']);

            if ($schedule->booked_count > $attributes['capacity']) {
                throw ValidationException::withMessages([
                    'capacity' => 'Capacity cannot be lower than the number of participants already booked.',
                ]);
            }

            $scheduleDetailsChanged = $schedule->activity_id !== $attributes['activity_id']
                || $schedule->instructor_id !== $attributes['instructor_id']
                || $schedule->date->toDateString() !== $attributes['date']
                || $schedule->start_time !== $attributes['start_time']
                || $schedule->end_time !== $attributes['end_time'];

            if ($scheduleDetailsChanged && $schedule->reservations()->exists()) {
                throw ValidationException::withMessages([
                    'schedule' => 'Activity, instructor, date, and time cannot change after reservations exist.',
                ]);
            }

            if ($schedule->activity_id !== $attributes['activity_id']) {
                if (! $activity->is_active) {
                    throw ValidationException::withMessages([
                        'activity_id' => 'The selected activity is not active.',
                    ]);
                }
            }

            $this->assertActivityCapacity($activity, $attributes['capacity']);
            $this->lockAndValidateInstructors(
                [$schedule->instructor_id, $attributes['instructor_id']],
                $attributes['instructor_id'],
            );
            $this->assertValidTimeRange($attributes['start_time'], $attributes['end_time']);
            $this->assertNoOverlap(
                $attributes['instructor_id'],
                $attributes['date'],
                $attributes['start_time'],
                $attributes['end_time'],
                $schedule->id,
            );

            $schedule->update($attributes);

            return $schedule->refresh();
        }, attempts: 3);
    }

    public function assignInstructor(ActivitySchedule $schedule, ?int $instructorId): ActivitySchedule
    {
        return DB::transaction(function () use ($schedule, $instructorId): ActivitySchedule {
            $schedule = ActivitySchedule::query()->lockForUpdate()->findOrFail($schedule->id);

            return $this->update($schedule, [
                'activity_id' => $schedule->activity_id,
                'instructor_id' => $instructorId,
                'date' => $schedule->date->toDateString(),
                'start_time' => $schedule->start_time,
                'end_time' => $schedule->end_time,
                'capacity' => $schedule->capacity,
            ]);
        }, attempts: 3);
    }

    public function delete(ActivitySchedule $schedule): void
    {
        DB::transaction(function () use ($schedule): void {
            $schedule = ActivitySchedule::query()->lockForUpdate()->findOrFail($schedule->id);

            if ($schedule->reservations()->exists()) {
                throw ValidationException::withMessages([
                    'schedule' => 'A schedule with reservations cannot be deleted.',
                ]);
            }

            $schedule->delete();
        });
    }

    /**
     * @return array{available_for_requested_time:bool|null, schedules:Collection<int, ActivitySchedule>}
     */
    public function instructorAvailability(
        Instructor $instructor,
        string $date,
        ?string $startTime = null,
        ?string $endTime = null,
    ): array {
        $schedules = $instructor->schedules()
            ->with('activity')
            ->whereDate('date', $date)
            ->orderBy('start_time')
            ->get();

        $availableForRequestedTime = null;

        if ($startTime !== null && $endTime !== null) {
            $startTime = Carbon::parse($startTime)->format('H:i:s');
            $endTime = Carbon::parse($endTime)->format('H:i:s');
            $this->assertValidTimeRange($startTime, $endTime);
            $hasConflict = $schedules->contains(
                fn (ActivitySchedule $schedule): bool => $schedule->start_time < $endTime
                    && $schedule->end_time > $startTime,
            );
            $availableForRequestedTime = $instructor->is_available && ! $hasConflict;
        }

        return [
            'available_for_requested_time' => $availableForRequestedTime,
            'schedules' => $schedules,
        ];
    }

    /**
     * @param  list<int|null>  $instructorIds
     */
    private function lockAndValidateInstructors(array $instructorIds, ?int $candidateInstructorId): void
    {
        $ids = collect($instructorIds)
            ->filter(fn (?int $id): bool => $id !== null)
            ->unique()
            ->sort()
            ->values();

        if ($ids->isEmpty()) {
            return;
        }

        $instructors = Instructor::query()
            ->whereKey($ids->all())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($instructors->count() !== $ids->count()) {
            throw (new ModelNotFoundException)->setModel(Instructor::class, $ids->all());
        }

        foreach ($ids as $id) {
            if (! $instructors->get($id)->is_available && $id === $candidateInstructorId) {
                throw ValidationException::withMessages([
                    'instructor_id' => 'The selected instructor is not currently available.',
                ]);
            }
        }
    }

    private function lockActivity(int $activityId): Activity
    {
        return Activity::query()->lockForUpdate()->findOrFail($activityId);
    }

    private function assertActivityCapacity(Activity $activity, int $capacity): void
    {
        if ($capacity > $activity->max_participants) {
            throw ValidationException::withMessages([
                'capacity' => 'Schedule capacity cannot exceed the activity participant limit.',
            ]);
        }
    }

    private function assertValidTimeRange(string $startTime, string $endTime): void
    {
        if ($startTime >= $endTime) {
            throw ValidationException::withMessages([
                'end_time' => 'The end time must be after the start time.',
            ]);
        }
    }

    private function assertNoOverlap(
        ?int $instructorId,
        string $date,
        string $startTime,
        string $endTime,
        ?int $exceptScheduleId = null,
    ): void {
        if ($instructorId === null) {
            return;
        }

        $query = ActivitySchedule::query()
            ->where('instructor_id', $instructorId)
            ->whereDate('date', $date)
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime);

        if ($exceptScheduleId !== null) {
            $query->whereKeyNot($exceptScheduleId);
        }

        if ($query->lockForUpdate()->first() !== null) {
            throw ValidationException::withMessages([
                'instructor_id' => 'The instructor already has a schedule during this time.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalizeTimes(array $attributes): array
    {
        $attributes['start_time'] = Carbon::parse($attributes['start_time'])->format('H:i:s');
        $attributes['end_time'] = Carbon::parse($attributes['end_time'])->format('H:i:s');

        return $attributes;
    }
}
