<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActivityScheduleRequest;
use App\Http\Requests\AssignInstructorRequest;
use App\Http\Resources\ActivityScheduleResource;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Services\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityScheduleController extends Controller
{
    public function scheduleDates(Request $request, Activity $activity): JsonResponse
    {
        $filters = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        if (! $activity->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Activity not found.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        $start = \Illuminate\Support\Carbon::createFromFormat('Y-m', $filters['month'])->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $schedules = $activity->schedules()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereDate('date', '>=', now()->toDateString())
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();

        $dates = $schedules
            ->filter(fn (ActivitySchedule $schedule): bool =>
                (int) $schedule->capacity - (int) $schedule->booked_count > 0
                && \Illuminate\Support\Carbon::parse($schedule->date->toDateString().' '.$schedule->start_time)->isFuture())
            ->groupBy(fn (ActivitySchedule $schedule): string => $schedule->date->toDateString())
            ->map(fn ($items, $date): array => [
                'date' => $date,
                'open_spots' => $items->sum(fn (ActivitySchedule $schedule): int =>
                    max(0, (int) $schedule->capacity - (int) $schedule->booked_count)),
                'session_count' => $items->count(),
            ])
            ->values();

        $nextDate = $activity->schedules()
            ->whereDate('date', '>=', now()->toDateString())
            ->get()
            ->filter(fn (ActivitySchedule $schedule): bool =>
                (int) $schedule->capacity - (int) $schedule->booked_count > 0
                && \Illuminate\Support\Carbon::parse($schedule->date->toDateString().' '.$schedule->start_time)->isFuture())
            ->sortBy(fn (ActivitySchedule $schedule): string => $schedule->date->toDateString().' '.$schedule->start_time)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Activity schedule dates retrieved successfully.',
            'data' => [
                'items' => $dates,
                'next_date' => $nextDate?->date?->toDateString(),
            ],
            'errors' => null,
        ]);
    }
    public function index(Request $request, Activity $activity): JsonResponse
    {
        $filters = $request->validate([
            'date' => ['sometimes', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        if (! $activity->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Activity not found.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        $now = now();
        $schedules = $activity->schedules()
            ->with('instructor')
            ->where(function ($query) use ($now): void {
                $query->whereDate('date', '>', $now->toDateString())
                    ->orWhere(function ($today) use ($now): void {
                        $today->whereDate('date', $now->toDateString())
                            ->whereTime('start_time', '>', $now->toTimeString());
                    });
            })
            ->when(isset($filters['date']), fn ($query) => $query->whereDate('date', $filters['date']))
            ->orderBy('date')
            ->orderBy('start_time')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'message' => 'Activity schedules retrieved successfully.',
            'data' => [
                'items' => ActivityScheduleResource::collection($schedules->items())->resolve($request),
                'pagination' => [
                    'current_page' => $schedules->currentPage(),
                    'last_page' => $schedules->lastPage(),
                    'per_page' => $schedules->perPage(),
                    'total' => $schedules->total(),
                ],
            ],
            'errors' => null,
        ]);
    }

    public function store(ActivityScheduleRequest $request, ScheduleService $scheduleService): JsonResponse
    {
        $schedule = $scheduleService->create($request->validated());
        $schedule->load('instructor');

        return response()->json([
            'success' => true,
            'message' => 'Activity schedule created successfully.',
            'data' => [
                'schedule' => new ActivityScheduleResource($schedule),
            ],
            'errors' => null,
        ], 201);
    }

    public function update(
        ActivityScheduleRequest $request,
        ActivitySchedule $activitySchedule,
        ScheduleService $scheduleService,
    ): JsonResponse {
        $schedule = $scheduleService->update($activitySchedule, $request->validated());
        $schedule->load('instructor');

        return response()->json([
            'success' => true,
            'message' => 'Activity schedule updated successfully.',
            'data' => [
                'schedule' => new ActivityScheduleResource($schedule),
            ],
            'errors' => null,
        ]);
    }

    public function assignInstructor(
        AssignInstructorRequest $request,
        ActivitySchedule $activitySchedule,
        ScheduleService $scheduleService,
    ): JsonResponse {
        $schedule = $scheduleService->assignInstructor(
            $activitySchedule,
            $request->validated('instructor_id'),
        );
        $schedule->load('instructor');

        return response()->json([
            'success' => true,
            'message' => 'Schedule instructor updated successfully.',
            'data' => [
                'schedule' => new ActivityScheduleResource($schedule),
            ],
            'errors' => null,
        ]);
    }

    public function destroy(ActivitySchedule $activitySchedule, ScheduleService $scheduleService): JsonResponse
    {
        $scheduleService->delete($activitySchedule);

        return response()->json([
            'success' => true,
            'message' => 'Activity schedule deleted successfully.',
            'data' => null,
            'errors' => null,
        ]);
    }
}
