<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_items', function (Blueprint $table) {
            $table->decimal('damage_fee', 10, 2)->default(0);
            $table->text('damage_notes')->nullable();
        });

        Schema::table('rental_transactions', function (Blueprint $table) {
            $table->decimal('additional_charges_total', 10, 2)->default(0);
            $table->decimal('balance_due', 10, 2)->default(0);
        });

        DB::table('rental_transactions')
            ->where('damage_fee', '>', 0)
            ->orderBy('id')
            ->each(function (object $rental): void {
                $item = DB::table('rental_items')
                    ->where('rental_transaction_id', $rental->id)
                    ->whereIn('return_condition', ['damaged', 'under_maintenance'])
                    ->orderBy('id')
                    ->first();

                if ($item !== null) {
                    DB::table('rental_items')
                        ->where('id', $item->id)
                        ->update(['damage_fee' => $rental->damage_fee]);
                }
            });

        DB::table('rental_transactions')
            ->orderBy('id')
            ->each(function (object $rental): void {
                $lateFeeCents = $this->toCents($rental->late_fee);
                $damageFeeCents = $this->toCents($rental->damage_fee);
                $additionalCents = $lateFeeCents + $damageFeeCents;
                $balanceCents = $rental->payment_status === 'refunded'
                    ? 0
                    : max(0, $this->toCents($rental->total_amount) + $additionalCents - $this->toCents($rental->paid_amount));

                DB::table('rental_transactions')
                    ->where('id', $rental->id)
                    ->update([
                        'additional_charges_total' => $this->fromCents($additionalCents),
                        'balance_due' => $this->fromCents($balanceCents),
                    ]);
            });
    }

    public function down(): void
    {
        Schema::table('rental_transactions', function (Blueprint $table) {
            $table->dropColumn(['additional_charges_total', 'balance_due']);
        });

        Schema::table('rental_items', function (Blueprint $table) {
            $table->dropColumn(['damage_fee', 'damage_notes']);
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
