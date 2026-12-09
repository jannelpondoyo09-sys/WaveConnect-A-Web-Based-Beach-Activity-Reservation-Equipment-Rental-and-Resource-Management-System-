<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('walk_in_name')->nullable();
            $table->string('walk_in_phone', 30)->nullable();
            $table->string('payment_reference', 100)->nullable();
        });

        Schema::table('rental_transactions', function (Blueprint $table): void {
            $table->string('payment_reference', 100)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (
            DB::table('reservations')->whereNull('user_id')->exists()
            || DB::table('rental_transactions')->whereNull('user_id')->whereNotNull('guest_name')->exists()
            || DB::table('reservations')->whereNotNull('payment_reference')->exists()
            || DB::table('rental_transactions')->whereNotNull('payment_reference')->exists()
        ) {
            throw new LogicException('Cannot reverse walk-in fields while guest transactions or payment references exist.');
        }

        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropColumn(['walk_in_name', 'walk_in_phone', 'payment_reference']);
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });

        Schema::table('rental_transactions', function (Blueprint $table): void {
            $table->dropColumn('payment_reference');
        });
    }
};
