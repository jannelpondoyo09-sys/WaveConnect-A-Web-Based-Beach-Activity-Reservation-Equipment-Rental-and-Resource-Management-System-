<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_transactions', function (Blueprint $table) {
            $table->string('payment_method', 20)->nullable()->after('payment_status');
            $table->decimal('paid_amount', 10, 2)->default(0)->after('payment_method');
            $table->timestamp('paid_at')->nullable()->after('paid_amount');
            $table->decimal('late_fee', 10, 2)->default(0)->after('returned_at');
        });
    }

    public function down(): void
    {
        Schema::table('rental_transactions', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'paid_amount', 'paid_at', 'late_fee']);
        });
    }
};
