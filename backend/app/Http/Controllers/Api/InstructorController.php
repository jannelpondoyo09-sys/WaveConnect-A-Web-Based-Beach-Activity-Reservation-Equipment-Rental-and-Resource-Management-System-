<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\InstructorAvailabilityRequest;
use App\Http\Requests\InstructorRequest;
use App\Http\Resources\ActivityScheduleResource;
use App\Http\Resources\InstructorResource;
use App\Models\Instructor;
use App\Services\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InstructorController extends Controller
{
    public function availability(
        InstructorAvailabilityRequest $request,
        Instructor $instructor,
        ScheduleService $scheduleService,
    ): JsonResponse {
        $filters = $request->validated();
        $availability = $scheduleService->instructorAvailability(
            $instructor,
            $filters['date'],
            $filters['start_time'] ?? null,
            $filters['end_time'] ?? null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Instructor availability retrieved successfully.',
            'data' => [
                'instructor' => new InstructorResource($instructor),
                'date' => $filters['date'],
                'available_for_requested_time' => $availability['available_for_requested_time'],
                'schedules' => ActivityScheduleResource::collection($availability['schedules'])->resolve($request),
            ],
            'errors' => null,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $instructors = Instructor::query()
            ->when(
                isset($filters['search']),
                fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%'),
            )
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'message' => 'Instructors retrieved successfully.',
            'data' => [
                'items' => InstructorResource::collection($instructors->items())->resolve($request),
                'pagination' => [
                    'current_page' => $instructors->currentPage(),
                    'last_page' => $instructors->lastPage(),
                    'per_page' => $instructors->perPage(),
                    'total' => $instructors->total(),
                ],
            ],
            'errors' => null,
        ]);
    }

    public function store(InstructorRequest $request): JsonResponse
    {
        $instructor = Instructor::query()->create($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Instructor created successfully.',
            'data' => [
                'instructor' => new InstructorResource($instructor),
            ],
            'errors' => null,
        ], 201);
    }

    public function show(Instructor $instructor): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Instructor retrieved successfully.',
            'data' => [
                'instructor' => new InstructorResource($instructor),
            ],
            'errors' => null,
        ]);
    }

    public function update(InstructorRequest $request, Instructor $instructor): JsonResponse
    {
        $instructor->update($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Instructor updated successfully.',
            'data' => [
                'instructor' => new InstructorResource($instructor->refresh()),
            ],
            'errors' => null,
        ]);
    }

    public function destroy(Instructor $instructor): JsonResponse
    {
        DB::transaction(function () use ($instructor): void {
            $instructor = Instructor::query()->lockForUpdate()->findOrFail($instructor->id);

            if ($instructor->schedules()->exists()) {
                throw ValidationException::withMessages([
                    'instructor' => 'An instructor with schedules cannot be deleted.',
                ]);
            }

            $instructor->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Instructor deleted successfully.',
            'data' => null,
            'errors' => null,
        ]);
    }
}
