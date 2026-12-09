<?php

namespace App\Models;

use App\Enums\RentalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

#[Fillable([
    'user_id',
    'guest_name',
    'guest_phone',
    'handled_by',
    'status',
    'total_amount',
    'payment_status',
    'payment_method',
    'payment_reference',
    'paid_amount',
    'paid_at',
    'late_fee',
    'late_fee_payment_status',
    'late_fee_payment_method',
    'late_fee_paid_at',
    'damage_fee',
    'damage_fee_payment_status',
    'damage_fee_payment_method',
    'damage_fee_paid_at',
    'additional_charges_total',
    'balance_due',
    'checked_out_at',
    'due_at',
    'returned_at',
])]
class RentalTransaction extends Model
{
    protected function casts(): array
    {
        return [
            'status' => RentalStatus::class,
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'late_fee' => 'decimal:2',
            'damage_fee' => 'decimal:2',
            'additional_charges_total' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'checked_out_at' => 'datetime',
            'due_at' => 'datetime',
            'returned_at' => 'datetime',
            'paid_at' => 'datetime',
            'late_fee_paid_at' => 'datetime',
            'damage_fee_paid_at' => 'datetime',
        ];
    }

    public function calculatedBalanceDue(): string
    {
        $chargesCents = $this->toCents($this->total_amount) + $this->toCents($this->additional_charges_total);
        $paidCents = $this->toCents($this->paid_amount);

        if ($this->late_fee_payment_status === 'paid') {
            $paidCents += $this->toCents($this->late_fee);
        }
        if ($this->damage_fee_payment_status === 'paid') {
            $paidCents += $this->toCents($this->damage_fee);
        }

        return $this->fromCents(max(0, $chargesCents - $paidCents));
    }

    private function toCents(string|int|float|null $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) ($amount ?? '0'), 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0', STR_PAD_RIGHT);
    }

    private function fromCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RentalItem::class);
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function latestPayment(): MorphOne
    {
        return $this->morphOne(Payment::class, 'payable')->latestOfMany();
    }
}
