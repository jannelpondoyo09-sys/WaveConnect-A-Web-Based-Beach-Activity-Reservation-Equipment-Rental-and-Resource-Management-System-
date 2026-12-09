<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RentalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'total_amount' => $this->total_amount,
            'payment_status' => $this->whenLoaded(
                'latestPayment',
                fn (): string => $this->latestPayment?->status === 'confirmed'
                    ? 'paid'
                    : ($this->latestPayment?->status ?? 'unpaid'),
            ),
            'has_payment_record' => $this->whenLoaded('latestPayment', fn (): bool => $this->latestPayment !== null),
            'latest_payment' => $this->whenLoaded('latestPayment', fn (): ?array => $this->latestPayment === null ? null : [
                'id' => $this->latestPayment->id,
                'amount' => $this->latestPayment->amount,
                'method' => $this->latestPayment->method,
                'reference_no' => $this->latestPayment->reference_no,
                'proof_url' => $this->latestPayment->proofUrl(),
                'status' => $this->latestPayment->status,
                'rejection_reason' => $this->latestPayment->rejection_reason,
                'created_at' => $this->latestPayment->created_at,
            ]),
            'payment_method' => $this->whenLoaded('latestPayment', fn (): ?string => $this->latestPayment?->method),
            'payment_reference' => $this->whenLoaded('latestPayment', fn (): ?string => $this->latestPayment?->reference_no),
            'paid_amount' => $this->paid_amount,
            'amount_paid_total' => $this->amountPaidTotal(),
            'paid_at' => $this->paid_at,
            'late_fee' => $this->late_fee,
            'late_fee_estimate' => $this->lateFeeEstimate(),
            'additional_charges_total' => $this->additional_charges_total,
            'balance_due' => $this->calculatedBalanceDue(),
            'late_fee_payment_status' => $this->late_fee_payment_status,
            'late_fee_paid_at' => $this->late_fee_paid_at,
            'damage_fee' => $this->damage_fee,
            'damage_fee_payment_status' => $this->damage_fee_payment_status,
            'damage_fee_paid_at' => $this->damage_fee_paid_at,
            'guest_name' => $this->guest_name,
            'guest_phone' => $this->guest_phone,
            'checked_out_at' => $this->checked_out_at,
            'due_at' => $this->due_at,
            'is_overdue' => $this->status->value === 'checked_out'
                && $this->due_at !== null
                && $this->due_at->isPast(),
            'returned_at' => $this->returned_at,
            'user' => UserResource::make($this->whenLoaded('user')),
            'handled_by' => $this->handled_by,
            'handler' => UserResource::make($this->whenLoaded('handler')),
            'items' => RentalItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at,
        ];
    }

    private function lateFeeEstimate(): string
    {
        if ($this->due_at === null || ! $this->due_at->isPast()) {
            return '0.00';
        }

        $lateSeconds = $this->due_at->diffInSeconds(now());
        $hours = (int) ceil($lateSeconds / 3600);
        $centsPerHour = (int) round((float) config('rentals.late_fee_per_hour', 50) * 100);
        $amountCents = $hours * $centsPerHour;

        return intdiv($amountCents, 100).'.'.str_pad((string) ($amountCents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function amountPaidTotal(): string
    {
        $cents = $this->toCents($this->paid_amount);

        if ($this->late_fee_payment_status === 'paid') {
            $cents += $this->toCents($this->late_fee);
        }

        if ($this->damage_fee_payment_status === 'paid') {
            $cents += $this->toCents($this->damage_fee);
        }

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function toCents(string|int|float|null $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) ($amount ?? '0'), 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0', STR_PAD_RIGHT);
    }
}
