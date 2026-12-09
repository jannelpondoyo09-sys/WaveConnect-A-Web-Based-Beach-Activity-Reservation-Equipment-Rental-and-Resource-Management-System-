<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWalkInRequest;
use App\Http\Resources\RentalResource;
use App\Http\Resources\ReservationResource;
use App\Services\WalkInService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class WalkInController extends Controller
{
    public function store(StoreWalkInRequest $request, WalkInService $walkIns): JsonResponse
    {
        Gate::authorize('createWalkIn', $request->user());

        $result = $walkIns->create($request->user(), $request->validated());
        $reservation = $result['reservation'];
        $rental = $result['rental'];

        $reservation?->load(['user', 'schedule.activity', 'schedule.instructor', 'latestPayment']);
        $rental?->load(['user', 'handler', 'items.equipment', 'latestPayment']);

        return response()->json([
            'success' => true,
            'message' => 'Walk-in transaction completed.',
            'data' => [
                'reservation' => $reservation === null
                    ? null
                    : (new ReservationResource($reservation))->resolve($request),
                'rental' => $rental === null
                    ? null
                    : (new RentalResource($rental))->resolve($request),
                'receipt' => $result['receipt'],
            ],
            'errors' => null,
        ], 201);
    }
}
