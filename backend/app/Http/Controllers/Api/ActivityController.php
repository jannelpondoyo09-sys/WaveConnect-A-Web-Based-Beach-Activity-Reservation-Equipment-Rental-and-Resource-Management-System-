<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActivityIndexRequest;
use App\Http\Requests\ActivityRequest;
use App\Http\Resources\ActivityResource;
use App\Models\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivityController extends Controller
{
    public function index(ActivityIndexRequest $request): JsonResponse
    {
        return $this->activityListing($request, includeInactive: false);
    }

    public function adminIndex(ActivityIndexRequest $request): JsonResponse
    {
        return $this->activityListing($request, includeInactive: true);
    }

    private function activityListing(ActivityIndexRequest $request, bool $includeInactive): JsonResponse
    {
        $filters = $request->validated();
        $activities = Activity::query()
            ->when(
                isset($filters['search']),
                fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%'),
            )
            ->when(
                ! $includeInactive,
                fn ($query) => $query->where('is_active', true),
            )
            ->when(
                isset($filters['type']),
                fn ($query) => $query->where('type', $filters['type']),
            )
            ->when(
                isset($filters['max_price']),
                fn ($query) => $query->where('price', '<=', $filters['max_price']),
            )
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'message' => 'Activities retrieved successfully.',
            'data' => [
                'items' => ActivityResource::collection($activities->items())->resolve($request),
                'pagination' => [
                    'current_page' => $activities->currentPage(),
                    'last_page' => $activities->lastPage(),
                    'per_page' => $activities->perPage(),
                    'total' => $activities->total(),
                ],
            ],
            'errors' => null,
        ]);
    }

    public function show(Activity $activity): JsonResponse
    {
        if (! $activity->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Activity not found.',
                'data' => null,
                'errors' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Activity retrieved successfully.',
            'data' => [
                'activity' => new ActivityResource($activity),
            ],
            'errors' => null,
        ]);
    }

    public function store(ActivityRequest $request): JsonResponse
    {
        $activity = Activity::query()->create($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Activity created successfully.',
            'data' => [
                'activity' => new ActivityResource($activity),
            ],
            'errors' => null,
        ], 201);
    }

    public function update(ActivityRequest $request, Activity $activity): JsonResponse
    {
        $attributes = $request->validated();
        $activity = DB::transaction(function () use ($activity, $attributes): Activity {
            $activity = Activity::query()->lockForUpdate()->findOrFail($activity->id);

            if ($activity->schedules()->where('capacity', '>', $attributes['max_participants'])->exists()) {
                throw ValidationException::withMessages([
                    'max_participants' => 'The participant limit cannot be lower than an existing schedule capacity.',
                ]);
            }

            $activity->update($attributes);

            return $activity->refresh();
        });

        return response()->json([
            'success' => true,
            'message' => 'Activity updated successfully.',
            'data' => [
                'activity' => new ActivityResource($activity),
            ],
            'errors' => null,
        ]);
    }

    public function destroy(Activity $activity): JsonResponse
    {
        DB::transaction(function () use ($activity): void {
            $activity = Activity::query()->lockForUpdate()->findOrFail($activity->id);

            if ($activity->schedules()->exists()) {
                throw ValidationException::withMessages([
                    'activity' => 'An activity with schedules cannot be deleted.',
                ]);
            }

            $activity->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Activity deleted successfully.',
            'data' => null,
            'errors' => null,
        ]);
    }
}
