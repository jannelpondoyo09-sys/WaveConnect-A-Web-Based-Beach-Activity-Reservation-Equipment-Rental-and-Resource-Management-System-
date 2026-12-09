<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queue_daily_counters', function (Blueprint $table) {
            $table->date('queue_date')->primary();
            $table->unsignedInteger('last_queue_number')->default(0);
        });

        Schema::table('queue_entries', function (Blueprint $table) {
            $table->unsignedInteger('estimated_wait_minutes')->default(0)->change();
            $table->index('called_at');
            $table->index('started_at');
            $table->index('completed_at');
        });

        foreach (DB::table('queue_entries')
            ->select('queue_date')
            ->selectRaw('MAX(queue_number) as last_queue_number')
            ->groupBy('queue_date')
            ->get() as $dailyQueue) {
            DB::table('queue_daily_counters')->insert([
                'queue_date' => $dailyQueue->queue_date,
                'last_queue_number' => $dailyQueue->last_queue_number,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('queue_entries', function (Blueprint $table) {
            $table->dropIndex(['called_at']);
            $table->dropIndex(['started_at']);
            $table->dropIndex(['completed_at']);
            $table->unsignedSmallInteger('estimated_wait_minutes')->default(0)->change();
        });

        Schema::dropIfExists('queue_daily_counters');
    }
};
