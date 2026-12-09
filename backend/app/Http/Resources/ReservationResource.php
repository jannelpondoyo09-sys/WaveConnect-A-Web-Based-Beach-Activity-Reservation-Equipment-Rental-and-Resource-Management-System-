<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'participants' => $this->participants,
            'status' => $this->status->value,
            'notes' => $this->notes,
            'unit_price' => $this->unit_price,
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
            'paid_at' => $this->paid_at,
            'walk_in_name' => $this->walk_in_name,
            'walk_in_phone' => $this->walk_in_phone,
            'user' => UserResource::make($this->whenLoaded('user')),
            'schedule' => ActivityScheduleResource::make($this->whenLoaded('schedule')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
