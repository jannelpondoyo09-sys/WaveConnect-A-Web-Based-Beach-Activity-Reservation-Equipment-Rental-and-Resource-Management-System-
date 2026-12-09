<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StaffSessionIndexRequest;
use App\Http\Resources\StaffSessionResource;
use App\Models\ActivitySchedule;
use Illuminate\Http\JsonResponse;

class StaffSessionController extends Controller
{
    public function index(StaffSessionIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $from = $filters['from'] ?? today()->toDateString();
        $to = $filters['to'] ?? null;
        $perPage = $filters['per_page'] ?? 50;

        $query = ActivitySchedule::query()
            ->with([
                'activity',
                'instructor',
                'reservations' => fn ($query) => $query
                    ->whereIn('status', [
                        ReservationStatus::Pending,
                        ReservationStatus::Confirmed,
                        ReservationStatus::Completed,
                    ])
                    ->with('user'),
            ])
            ->where('date', '>=', $from);

        if ($to !== null) {
            $query->where('date', '<=', $to);
        }

        $schedules = $query
            ->orderBy('date')
            ->orderBy('start_time')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Staff sessions retrieved successfully.',
            'data' => [
                'items' => StaffSessionResource::collection($schedules->items())->resolve($request),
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
}
