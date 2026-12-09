<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->string('payment_status', 20)->default('unpaid')->index();
            $table->string('payment_method', 20)->nullable();
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
        });

        Schema::table('rental_transactions', function (Blueprint $table) {
            $table->decimal('damage_fee', 10, 2)->default(0);
            $table->string('late_fee_payment_status', 20)->default('unpaid');
            $table->string('late_fee_payment_method', 20)->nullable();
            $table->timestamp('late_fee_paid_at')->nullable();
            $table->string('damage_fee_payment_status', 20)->default('unpaid');
            $table->string('damage_fee_payment_method', 20)->nullable();
            $table->timestamp('damage_fee_paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
        });

        DB::table('reservations')
            ->join('activity_schedules', 'reservations.activity_schedule_id', '=', 'activity_schedules.id')
            ->join('activities', 'activity_schedules.activity_id', '=', 'activities.id')
            ->select('reservations.id', 'reservations.participants', 'activities.price')
            ->orderBy('reservations.id')
            ->each(function (object $reservation): void {
                [$whole, $fraction] = array_pad(explode('.', (string) $reservation->price, 2), 2, '0');
                $unitCents = ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0', STR_PAD_LEFT);
                $totalCents = $unitCents * (int) $reservation->participants;

                DB::table('reservations')
                    ->where('id', $reservation->id)
                    ->update([
                        'unit_price' => intdiv($unitCents, 100).'.'.str_pad((string) ($unitCents % 100), 2, '0', STR_PAD_LEFT),
                        'total_amount' => intdiv($totalCents, 100).'.'.str_pad((string) ($totalCents % 100), 2, '0', STR_PAD_LEFT),
                    ]);
            });

        DB::table('rental_transactions')
            ->where('payment_status', 'refunded')
            ->update(['refunded_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('rental_transactions', function (Blueprint $table) {
            $table->dropColumn([
                'damage_fee',
                'late_fee_payment_status',
                'late_fee_payment_method',
                'late_fee_paid_at',
                'damage_fee_payment_status',
                'damage_fee_payment_method',
                'damage_fee_paid_at',
                'refunded_at',
            ]);
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn([
                'total_amount',
                'unit_price',
                'payment_status',
                'payment_method',
                'paid_amount',
                'paid_at',
                'refunded_at',
            ]);
        });
    }
};
