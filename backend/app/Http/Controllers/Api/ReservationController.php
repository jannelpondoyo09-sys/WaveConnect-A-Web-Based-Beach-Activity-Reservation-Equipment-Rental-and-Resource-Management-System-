<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordReservationPaymentRequest;
use App\Http\Requests\ReservationIndexRequest;
use App\Http\Requests\StorePaymentSubmissionRequest;
use App\Http\Requests\StoreReservationRequest;
use App\Http\Requests\UpdateReservationRequest;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Models\User;
use App\Repositories\ReservationRepository;
use App\Services\ReservationService;
use App\Services\PaymentService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ReservationController extends Controller
{
    public function index(
        ReservationIndexRequest $request,
        ReservationRepository $reservations,
    ): JsonResponse {
        Gate::authorize('viewAny', Reservation::class);

        $paginator = $reservations->paginateFor($this->authenticatedUser($request), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Reservations retrieved successfully.',
            'data' => [
                'items' => ReservationResource::collection($paginator->items())->resolve($request),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ],
            'errors' => null,
        ]);
    }

    public function store(
        StoreReservationRequest $request,
        ReservationService $reservationService,
        PaymentService $paymentService,
    ): JsonResponse {
        Gate::authorize('create', Reservation::class);

        $reservation = DB::transaction(function () use ($request, $reservationService, $paymentService): Reservation {
            $attributes = $request->validated();
            $reservation = $reservationService->create($this->authenticatedUser($request), $attributes);

            if ($request->filled('payment_method')) {
                $paymentService->createOnline(
                    $reservation,
                    $attributes,
                    $request->file('proof'),
                );
            }

            return $reservation;
        }, attempts: 3);
        $reservation->load(['user', 'schedule.activity', 'schedule.instructor', 'latestPayment']);

        return response()->json([
            'success' => true,
            'message' => 'Reservation created successfully.',
            'data' => [
                'reservation' => new ReservationResource($reservation),
            ],
            'errors' => null,
        ], 201);
    }

    public function show(Reservation $reservation): JsonResponse
    {
        Gate::authorize('view', $reservation);
        $reservation->load(['user', 'schedule.activity', 'schedule.instructor', 'latestPayment']);

        return response()->json([
            'success' => true,
            'message' => 'Reservation retrieved successfully.',
            'data' => [
                'reservation' => new ReservationResource($reservation),
            ],
            'errors' => null,
        ]);
    }

    public function update(
        UpdateReservationRequest $request,
        Reservation $reservation,
        ReservationService $reservationService,
    ): JsonResponse {
        Gate::authorize('update', $reservation);

        $reservation = $reservationService->update($reservation, $request->validated());

        return $this->reservationResponse($reservation, 'Reservation updated successfully.', $request);
    }

    public function cancel(
        Request $request,
        Reservation $reservation,
        ReservationService $reservationService,
    ): JsonResponse {
        Gate::authorize('cancel', $reservation);

        $reservation = $reservationService->transition($reservation, ReservationStatus::Cancelled);

        return $this->reservationResponse($reservation, 'Reservation cancelled successfully.', $request);
    }

    public function confirm(
        Request $request,
        Reservation $reservation,
        ReservationService $reservationService,
    ): JsonResponse {
        Gate::authorize('confirm', $reservation);

        $reservation = $reservationService->transition($reservation, ReservationStatus::Confirmed);

        return $this->reservationResponse($reservation, 'Reservation confirmed successfully.', $request);
    }

    public function reject(
        Request $request,
        Reservation $reservation,
        ReservationService $reservationService,
    ): JsonResponse {
        Gate::authorize('reject', $reservation);

        $reservation = $reservationService->transition($reservation, ReservationStatus::Rejected);

        return $this->reservationResponse($reservation, 'Reservation rejected successfully.', $request);
    }

    public function complete(
        Request $request,
        Reservation $reservation,
        ReservationService $reservationService,
    ): JsonResponse {
        Gate::authorize('complete', $reservation);

        $reservation = $reservationService->transition($reservation, ReservationStatus::Completed);

        return $this->reservationResponse($reservation, 'Reservation completed successfully.', $request);
    }

    public function recordPayment(
        RecordReservationPaymentRequest $request,
        Reservation $reservation,
        PaymentService $paymentService,
    ): JsonResponse {
        Gate::authorize('recordPayment', $reservation);
        $paymentService->recordByStaff(
            $reservation,
            $this->authenticatedUser($request),
            $request->validated(),
            $request->file('proof'),
        );
        $reservation->refresh();

        return $this->reservationResponse($reservation, 'Reservation payment recorded successfully.', $request);
    }

    public function resubmitPayment(
        StorePaymentSubmissionRequest $request,
        Reservation $reservation,
        PaymentService $paymentService,
    ): JsonResponse {
        Gate::authorize('view', $reservation);
        $payment = $paymentService->resubmit($reservation, $request->validated(), $request->file('proof'));

        return response()->json([
            'success' => true,
            'message' => 'Payment resubmitted successfully.',
            'data' => ['payment' => $payment],
            'errors' => null,
        ], 201);
    }

    private function reservationResponse(
        Reservation $reservation,
        string $message,
        Request $request,
    ): JsonResponse {
        $reservation->load(['user', 'schedule.activity', 'schedule.instructor', 'latestPayment']);

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'reservation' => new ReservationResource($reservation),
            ],
            'errors' => null,
        ]);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return $user;
    }
}
