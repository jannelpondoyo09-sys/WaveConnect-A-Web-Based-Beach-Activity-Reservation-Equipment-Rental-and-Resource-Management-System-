<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table): void {
            $table->unsignedInteger('quantity_total')->default(1);
            $table->unsignedInteger('quantity_rented')->default(0);
            $table->unsignedInteger('quantity_damaged')->default(0);
            $table->unsignedInteger('quantity_maintenance')->default(0);
            $table->unsignedInteger('low_stock_threshold')->default(2);
        });

        DB::table('equipment')->update([
            'quantity_rented' => DB::raw("CASE WHEN status = 'rented' THEN 1 ELSE 0 END"),
            'quantity_damaged' => DB::raw("CASE WHEN status = 'damaged' THEN 1 ELSE 0 END"),
            'quantity_maintenance' => DB::raw("CASE WHEN status = 'under_maintenance' THEN 1 ELSE 0 END"),
        ]);

        Schema::table('rental_items', function (Blueprint $table): void {
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('returned_good_qty')->default(0);
            $table->unsignedInteger('returned_damaged_qty')->default(0);
            $table->unsignedInteger('returned_maintenance_qty')->default(0);
        });

        DB::table('rental_items')
            ->join('rental_transactions', 'rental_transactions.id', '=', 'rental_items.rental_transaction_id')
            ->where('rental_transactions.status', 'returned')
            ->whereNotNull('rental_items.return_condition')
            ->select('rental_items.id', 'rental_items.return_condition')
            ->orderBy('rental_items.id')
            ->get()
            ->each(function (object $item): void {
                DB::table('rental_items')->where('id', $item->id)->update([
                    'returned_good_qty' => in_array($item->return_condition, ['good', 'fair'], true) ? 1 : 0,
                    'returned_damaged_qty' => $item->return_condition === 'damaged' ? 1 : 0,
                    'returned_maintenance_qty' => $item->return_condition === 'under_maintenance' ? 1 : 0,
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('rental_items', function (Blueprint $table): void {
            $table->dropColumn([
                'quantity',
                'returned_good_qty',
                'returned_damaged_qty',
                'returned_maintenance_qty',
            ]);
        });

        Schema::table('equipment', function (Blueprint $table): void {
            $table->dropColumn([
                'quantity_total',
                'quantity_rented',
                'quantity_damaged',
                'quantity_maintenance',
                'low_stock_threshold',
            ]);
        });
    }
};
