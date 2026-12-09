<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CheckoutRentalRequest;
use App\Http\Requests\RecordRentalFeePaymentRequest;
use App\Http\Requests\RecordRentalPaymentRequest;
use App\Http\Requests\RentalIndexRequest;
use App\Http\Requests\ReturnRentalRequest;
use App\Http\Requests\StorePaymentSubmissionRequest;
use App\Http\Requests\StoreRentalRequest;
use App\Http\Requests\StoreStaffRentalRequest;
use App\Http\Resources\RentalResource;
use App\Models\RentalTransaction;
use App\Models\User;
use App\Repositories\RentalRepository;
use App\Services\RentalService;
use App\Services\PaymentService;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;

class RentalController extends Controller
{
    public function index(RentalIndexRequest $request, RentalRepository $rentals): JsonResponse
    {
        Gate::authorize('viewAny', RentalTransaction::class);
        $paginator = $rentals->paginateFor($this->authenticatedUser($request), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Rentals retrieved successfully.',
            'data' => [
                'items' => RentalResource::collection($paginator->items())->resolve($request),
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
        StoreRentalRequest $request,
        RentalService $rentalService,
        PaymentService $paymentService,
    ): JsonResponse {
        Gate::authorize('create', RentalTransaction::class);
        if ($request->input('payment_method') === 'counter' && ! (bool) config('rentals.allow_counter_payment', false)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Pay at the counter is not enabled.',
            ]);
        }
        $attributes = $request->validated();
        $rental = DB::transaction(function () use ($request, $rentalService, $paymentService, $attributes): RentalTransaction {
            $rental = $rentalService->request($this->authenticatedUser($request), $attributes);
            if ($request->filled('payment_method') && $request->input('payment_method') !== 'counter') {
                $paymentService->createOnline($rental, $attributes, $request->file('proof'));
            } elseif ($request->input('payment_method') === 'counter') {
                $rental->update([
                    'payment_status' => 'unpaid',
                    'payment_method' => 'counter',
                ]);
            }

            return $rental;
        }, attempts: 3);
        $this->loadRentalDetails($rental);

        return response()->json([
            'success' => true,
            'message' => 'Rental requested successfully.',
            'data' => [
                'rental' => new RentalResource($rental),
            ],
            'errors' => null,
        ], 201);
    }

    public function staffStore(
        StoreStaffRentalRequest $request,
        RentalService $rentalService,
        PaymentService $paymentService,
    ): JsonResponse {
        $attributes = $request->validated();
        $rental = DB::transaction(function () use ($request, $rentalService, $paymentService, $attributes): RentalTransaction {
            $rental = $rentalService->createStaffCheckout($this->authenticatedUser($request), $attributes);
            if ($request->boolean('mark_as_paid')) {
                $paymentService->recordStaffPaymentEntry(
                    $rental,
                    $this->authenticatedUser($request),
                    $attributes,
                    (string) $rental->paid_amount,
                    $request->file('proof'),
                );
            }

            return $rental;
        }, attempts: 3);
        $this->loadRentalDetails($rental);

        return response()->json([
            'success' => true,
            'message' => 'Equipment checked out successfully.',
            'data' => [
                'rental' => new RentalResource($rental),
            ],
            'errors' => null,
        ], 201);
    }

    public function show(RentalTransaction $rentalTransaction): JsonResponse
    {
        Gate::authorize('view', $rentalTransaction);
        $this->loadRentalDetails($rentalTransaction);

        return response()->json([
            'success' => true,
            'message' => 'Rental retrieved successfully.',
            'data' => [
                'rental' => new RentalResource($rentalTransaction),
            ],
            'errors' => null,
        ]);
    }

    public function checkout(
        CheckoutRentalRequest $request,
        RentalTransaction $rentalTransaction,
        RentalService $rentalService,
        PaymentService $paymentService,
    ): JsonResponse {
        Gate::authorize('checkout', $rentalTransaction);
        $payment = $request->boolean('mark_as_paid') ? $request->validated() : null;
        $rental = DB::transaction(function () use ($request, $rentalTransaction, $rentalService, $paymentService, $payment): RentalTransaction {
            $rental = $rentalService->checkout($rentalTransaction, $this->authenticatedUser($request), $payment);
            if ($payment !== null) {
                $paymentService->recordStaffPaymentEntry(
                    $rental,
                    $this->authenticatedUser($request),
                    $payment,
                    (string) $rental->paid_amount,
                    $request->file('proof'),
                );
            }

            return $rental;
        }, attempts: 3);

        return $this->rentalResponse($rental, 'Rental checked out successfully.', $request);
    }

    public function recordPayment(
        RecordRentalPaymentRequest $request,
        RentalTransaction $rentalTransaction,
        RentalService $rentalService,
        PaymentService $paymentService,
    ): JsonResponse {
        Gate::authorize('recordPayment', $rentalTransaction);
        $attributes = $request->validated();
        $rental = DB::transaction(function () use ($request, $rentalTransaction, $rentalService, $paymentService, $attributes): RentalTransaction {
            $amountDue = (string) $rentalTransaction->balance_due;
            $rental = $rentalService->recordPayment($rentalTransaction, $attributes);
            if ((float) $amountDue > 0) {
                $paymentService->recordStaffPaymentEntry(
                    $rental,
                    $this->authenticatedUser($request),
                    $attributes,
                    $amountDue,
                    $request->file('proof'),
                );
            }

            return $rental;
        }, attempts: 3);

        return $this->rentalResponse($rental, 'Rental payment recorded successfully.', $request);
    }

    public function recordFeePayment(
        RecordRentalFeePaymentRequest $request,
        RentalTransaction $rentalTransaction,
        RentalService $rentalService,
    ): JsonResponse {
        Gate::authorize('recordFeePayment', $rentalTransaction);
        $rental = $rentalService->recordFeePayment($rentalTransaction, $request->validated());

        return $this->rentalResponse($rental, 'Rental fee payment recorded successfully.', $request);
    }

    public function return(
        ReturnRentalRequest $request,
        RentalTransaction $rentalTransaction,
        RentalService $rentalService,
        PaymentService $paymentService,
    ): JsonResponse {
        Gate::authorize('return', $rentalTransaction);
        $attributes = $request->validated();
        $rental = DB::transaction(function () use ($request, $rentalTransaction, $rentalService, $paymentService, $attributes): RentalTransaction {
            $paymentAttributes = array_intersect_key($attributes, array_flip([
                'payment_method',
                'amount_received',
                'reference_no',
            ]));
            $returnAttributes = array_diff_key($attributes, array_flip([
                'payment_method',
                'amount_received',
                'reference_no',
                'proof',
            ]));
            $rental = $rentalService->returnRental(
                $rentalTransaction,
                $this->authenticatedUser($request),
                $returnAttributes,
            );
            if (isset($paymentAttributes['payment_method'], $paymentAttributes['amount_received'])) {
                $amountDue = (string) $rental->balance_due;
                $rental = $rentalService->recordPayment($rental, $paymentAttributes);
                $paymentService->recordStaffPaymentEntry(
                    $rental,
                    $this->authenticatedUser($request),
                    $paymentAttributes,
                    $amountDue,
                    $request->file('proof'),
                );
            }

            return $rental;
        }, attempts: 3);

        return $this->rentalResponse($rental, 'Rental returned successfully.', $request);
    }

    public function cancel(
        Request $request,
        RentalTransaction $rentalTransaction,
        RentalService $rentalService,
    ): JsonResponse {
        Gate::authorize('cancel', $rentalTransaction);
        $rental = $rentalService->cancel($rentalTransaction);

        return $this->rentalResponse($rental, 'Rental cancelled successfully.', $request);
    }

    public function resubmitPayment(
        StorePaymentSubmissionRequest $request,
        RentalTransaction $rentalTransaction,
        PaymentService $paymentService,
    ): JsonResponse {
        Gate::authorize('view', $rentalTransaction);
        $payment = $paymentService->resubmit($rentalTransaction, $request->validated(), $request->file('proof'));

        return response()->json([
            'success' => true,
            'message' => 'Payment resubmitted successfully.',
            'data' => ['payment' => $payment],
            'errors' => null,
        ], 201);
    }

    private function rentalResponse(
        RentalTransaction $rental,
        string $message,
        Request $request,
    ): JsonResponse {
        $this->loadRentalDetails($rental);

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'rental' => new RentalResource($rental),
            ],
            'errors' => null,
        ]);
    }

    private function loadRentalDetails(RentalTransaction $rental): void
    {
        $rental->load(['user', 'handler', 'items.equipment', 'latestPayment']);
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
