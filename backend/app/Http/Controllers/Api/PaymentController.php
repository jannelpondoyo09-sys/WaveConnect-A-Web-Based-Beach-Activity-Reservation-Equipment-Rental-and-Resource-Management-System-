<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RejectPaymentRequest;
use App\Models\Payment;
use App\Models\RentalTransaction;
use App\Models\Reservation;
use App\Services\PaymentService;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function config(): JsonResponse
    {
        $methods = collect(config('rentals.payment_methods', []))
            ->map(function (array $method, string $key): array {
                $isBankTransfer = $key === 'bank_transfer';
                $method['configured'] = filled($method['account_name'] ?? null)
                    && filled($method['account_number'] ?? null)
                    && (! $isBankTransfer || filled($method['bank_name'] ?? null));
                $method['qr_image_url'] = $this->paymentImageUrl($method['qr_image'] ?? null);
                unset($method['qr_image']);

                return $method;
            });

        return response()->json([
            'success' => true,
            'message' => 'Payment instructions retrieved successfully.',
            'data' => [
                'methods' => $methods,
                'allow_counter_payment' => (bool) config('rentals.allow_counter_payment', false),
                'demo_mode' => (bool) config('rentals.demo_mode', false),
            ],
            'errors' => null,
        ]);
    }
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'in:pending,confirmed,rejected'],
            'method' => ['sometimes', 'string', 'max:30'],
            'payment_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $payments = Payment::query()
            ->with([
                'payable' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                    Reservation::class => ['user', 'schedule.activity'],
                    RentalTransaction::class => ['user', 'items.equipment'],
                ]),
                'receiver',
            ])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['method']), fn ($query) => $query->where('method', $filters['method']))
            ->when(isset($filters['payment_id']), fn ($query) => $query->whereKey($filters['payment_id']))
            ->latest()
            ->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'success' => true,
            'message' => 'Payments retrieved successfully.',
            'data' => [
                'items' => $payments->map(fn (Payment $payment): array => [
                    'id' => $payment->id,
                    'payable_type' => $payment->payable_type,
                    'payable_id' => $payment->payable_id,
                    'amount' => $payment->amount,
                    'method' => $payment->method,
                    'reference_no' => $payment->reference_no,
                    'proof_url' => $payment->proofUrl(),
                    'status' => $payment->status,
                    'customer' => $payment->payable?->user?->name ?? $payment->payable?->walk_in_name ?? $payment->payable?->guest_name,
                    'payable_summary' => $this->payableSummary($payment),
                    'received_by' => $payment->receiver?->name,
                    'rejection_reason' => $payment->rejection_reason,
                    'paid_at' => $payment->paid_at,
                    'created_at' => $payment->created_at,
                ]),
                'pagination' => [
                    'current_page' => $payments->currentPage(),
                    'last_page' => $payments->lastPage(),
                    'per_page' => $payments->perPage(),
                    'total' => $payments->total(),
                ],
            ],
            'errors' => null,
        ]);
    }

    public function confirm(Request $request, Payment $payment, PaymentService $service): JsonResponse
    {
        $payment = $service->confirm($payment, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Payment confirmed successfully.',
            'data' => ['payment' => $payment],
            'errors' => null,
        ]);
    }

    public function reject(RejectPaymentRequest $request, Payment $payment, PaymentService $service): JsonResponse
    {
        $payment = $service->reject($payment, $request->user(), $request->validated('reason'));

        return response()->json([
            'success' => true,
            'message' => 'Payment rejected successfully.',
            'data' => ['payment' => $payment],
            'errors' => null,
        ]);
    }

    private function payableSummary(Payment $payment): array
    {
        $payable = $payment->payable;
        if ($payable instanceof Reservation) {
            return [
                'kind' => 'Activity booking',
                'reference' => 'Reservation #'.$payable->id,
                'details' => $payable->schedule?->activity?->name ?? 'Activity booking',
            ];
        }
        if ($payable instanceof RentalTransaction) {
            $items = $payable->items
                ->map(fn ($item): string => ($item->equipment?->name ?? 'Equipment').' x'.$item->quantity)
                ->implode(', ');

            return [
                'kind' => 'Equipment rental',
                'reference' => 'Rental #'.$payable->id,
                'details' => $items !== '' ? $items : 'Equipment rental',
            ];
        }

        return [
            'kind' => 'Unknown request',
            'reference' => 'Payment #'.$payment->id,
            'details' => 'Request details unavailable',
        ];
    }

    private function paymentImageUrl(?string $image): ?string
    {
        if (! filled($image)) {
            return null;
        }

        if (str_starts_with($image, 'https://') || str_starts_with($image, 'http://')) {
            return $image;
        }

        return asset('storage/'.ltrim($image, '/'));
    }
}
