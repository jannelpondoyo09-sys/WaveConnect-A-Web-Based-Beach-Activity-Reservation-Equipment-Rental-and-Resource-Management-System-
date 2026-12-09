<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('rental_transactions')
            ->orderBy('id')
            ->each(function (object $rental): void {
                $lateFeeCents = $this->toCents($rental->late_fee);
                $damageFeeCents = $this->toCents($rental->damage_fee);
                $additionalCents = $lateFeeCents + $damageFeeCents;
                $paidFeeCents = ($rental->late_fee_payment_status === 'paid' ? $lateFeeCents : 0)
                    + ($rental->damage_fee_payment_status === 'paid' ? $damageFeeCents : 0);
                $balanceCents = $rental->payment_status === 'refunded'
                    ? 0
                    : max(
                        0,
                        $this->toCents($rental->total_amount)
                            + $additionalCents
                            - $this->toCents($rental->paid_amount)
                            - $paidFeeCents,
                    );

                DB::table('rental_transactions')
                    ->where('id', $rental->id)
                    ->update([
                        'additional_charges_total' => $this->fromCents($additionalCents),
                        'balance_due' => $this->fromCents($balanceCents),
                    ]);
            });
    }

    private function toCents(string|int|float|null $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) ($amount ?? '0'), 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0', STR_PAD_LEFT);
    }

    private function fromCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
};
