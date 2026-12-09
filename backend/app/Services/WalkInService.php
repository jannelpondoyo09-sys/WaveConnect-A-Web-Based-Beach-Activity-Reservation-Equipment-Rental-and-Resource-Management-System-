<?php

namespace App\Services;

use App\Models\RentalTransaction;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WalkInService
{
    public function __construct(
        private readonly ReservationService $reservations,
        private readonly RentalService $rentals,
        private readonly PaymentService $payments,
    ) {}

    /**
     * @param  array{
     *     name:string,
     *     phone:string,
     *     activity_schedule_id?:int|null,
     *     participants?:int,
     *     items?:list<array{equipment_id:int,quantity:int}>,
     *     duration_hours?:int,
     *     payment_method:string,
     *     amount_received?:string|int|float,
     *     reference_no?:string|null
     * }  $attributes
     * @return array{reservation:?Reservation,rental:?RentalTransaction,receipt:array<string,mixed>}
     */
    public function create(User $staff, array $attributes): array
    {
        return DB::transaction(function () use ($staff, $attributes): array {
            $paymentMethod = $attributes['payment_method'];
            $referenceNo = $attributes['reference_no'] ?? null;
            $reservation = null;
            $rental = null;
            $totalCents = 0;
            $receiptItems = [];

            if (isset($attributes['activity_schedule_id'])) {
                $reservation = $this->reservations->createWalkIn(
                    $attributes['name'],
                    $attributes['phone'],
                    [
                        'activity_schedule_id' => (int) $attributes['activity_schedule_id'],
                        'participants' => (int) $attributes['participants'],
                    ],
                    [
                        'payment_method' => $paymentMethod,
                        'reference_no' => $referenceNo,
                    ],
                );
                $this->payments->recordStaffPaymentEntry(
                    $reservation,
                    $staff,
                    [
                        'payment_method' => $paymentMethod,
                        'reference_no' => $referenceNo,
                    ],
                    (string) $reservation->total_amount,
                    null,
                );
                $reservation->load(['schedule.activity', 'schedule.instructor']);
                $totalCents += $this->toCents((string) $reservation->total_amount);
                $receiptItems[] = [
                    'type' => 'activity',
                    'description' => $reservation->schedule->activity->name,
                    'date' => $reservation->schedule->date->toDateString(),
                    'start_time' => $reservation->schedule->start_time,
                    'end_time' => $reservation->schedule->end_time,
                    'instructor' => $reservation->schedule->instructor?->name,
                    'quantity' => $reservation->participants,
                    'unit_price' => $reservation->unit_price,
                    'total' => $reservation->total_amount,
                ];
            }

            if (! empty($attributes['items'])) {
                $durationHours = (int) $attributes['duration_hours'];
                $rental = $this->rentals->createStaffCheckout($staff, [
                    'items' => $attributes['items'],
                    'due_at' => now()->addHours($durationHours)->toIso8601String(),
                    'customer_name' => $attributes['name'],
                    'phone' => $attributes['phone'],
                ]);
                $rentalTotalCents = $this->toCents((string) $rental->total_amount);

                if ($rentalTotalCents > 0) {
                    $rental = $this->rentals->recordPayment($rental, [
                        'payment_method' => $paymentMethod,
                        'amount_received' => $paymentMethod === 'cash'
                            ? (string) $attributes['amount_received']
                            : (string) $rental->total_amount,
                    ]);
                    $this->payments->recordStaffPaymentEntry(
                        $rental,
                        $staff,
                        [
                            'payment_method' => $paymentMethod,
                            'reference_no' => $reservation === null ? $referenceNo : null,
                        ],
                        (string) $rental->total_amount,
                        null,
                    );
                } else {
                    $rental->update([
                        'payment_status' => 'paid',
                        'payment_method' => $paymentMethod,
                        'paid_amount' => '0.00',
                        'paid_at' => now(),
                        'balance_due' => '0.00',
                    ]);
                }

                $rental->update(['payment_reference' => $referenceNo]);
                $rental->load('items.equipment');
                $billableDays = max(1, (int) ceil($durationHours / 24));
                $totalCents += $rentalTotalCents;

                foreach ($rental->items as $item) {
                    $receiptItems[] = [
                        'type' => 'equipment',
                        'description' => $item->equipment->name,
                        'quantity' => $item->quantity,
                        'duration_hours' => $durationHours,
                        'billable_days' => $billableDays,
                        'unit_price' => $item->equipment->rental_price,
                        'total' => $item->price,
                    ];
                }
            }

            if ($totalCents <= 0) {
                throw ValidationException::withMessages([
                    'payment_method' => 'The walk-in total must be greater than zero.',
                ]);
            }

            $amountReceivedCents = $paymentMethod === 'cash'
                ? $this->toCents((string) $attributes['amount_received'])
                : $totalCents;

            if ($amountReceivedCents < $totalCents) {
                throw ValidationException::withMessages([
                    'amount_received' => 'The amount received must cover the entire walk-in total.',
                ]);
            }

            return [
                'reservation' => $reservation,
                'rental' => $rental,
                'receipt' => [
                    'created_at' => now()->toIso8601String(),
                    'customer' => [
                        'name' => $attributes['name'],
                        'phone' => $attributes['phone'],
                    ],
                    'items' => $receiptItems,
                    'total' => $this->formatCents($totalCents),
                    'payment' => [
                        'method' => $paymentMethod,
                        'reference_no' => $referenceNo,
                        'amount_received' => $this->formatCents($amountReceivedCents),
                        'change_due' => $this->formatCents(max(0, $amountReceivedCents - $totalCents)),
                    ],
                ],
            ];
        }, attempts: 3);
    }

    private function toCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function formatCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
}
