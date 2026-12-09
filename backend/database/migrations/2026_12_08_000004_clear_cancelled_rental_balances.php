<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('rental_transactions')
            ->where('status', 'cancelled')
            ->update(['balance_due' => '0.00']);
    }

    public function down(): void {}
};
