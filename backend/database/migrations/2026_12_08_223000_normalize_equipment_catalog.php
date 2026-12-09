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
            $table->string('normalized_name')->nullable()->after('name');
            $table->string('code')->nullable()->change();
        });

        DB::transaction(function (): void {
            $groups = DB::table('equipment')->orderBy('id')->get()->groupBy(
                fn (object $item): string => $item->category.'|'.$this->normalizeName($item->name),
            );

            foreach ($groups as $group) {
                $canonical = $group->sortBy(fn (object $item): array => [
                    (int) (trim($item->name) !== $item->name),
                    (int) (preg_replace('/\s+/u', '', mb_strtolower($item->name)) !== mb_strtolower($item->name)),
                    (int) $item->id,
                ])->first();
                $ids = $group->pluck('id')->all();
                $rented = (int) DB::table('rental_items')
                    ->join('rental_transactions', 'rental_transactions.id', '=', 'rental_items.rental_transaction_id')
                    ->whereIn('rental_items.equipment_id', $ids)
                    ->where('rental_transactions.status', 'checked_out')
                    ->sum('rental_items.quantity');
                $quantityTotal = (int) $group->sum('quantity_total');
                $quantityDamaged = (int) $group->sum('quantity_damaged');
                $quantityMaintenance = (int) $group->sum('quantity_maintenance');

                if ($rented + $quantityDamaged + $quantityMaintenance > $quantityTotal) {
                    throw new LogicException("Merged equipment inventory for {$canonical->name} would have negative availability.");
                }

                $duplicateIds = array_values(array_diff($ids, [$canonical->id]));
                if ($duplicateIds !== []) {
                    DB::table('rental_items')->whereIn('equipment_id', $duplicateIds)
                        ->update(['equipment_id' => $canonical->id]);
                    DB::table('equipment')->whereIn('id', $duplicateIds)->delete();
                }

                DB::table('equipment')->where('id', $canonical->id)->update([
                    'name' => trim($canonical->name),
                    'normalized_name' => $this->normalizeName($canonical->name),
                    'quantity_total' => $quantityTotal,
                    'quantity_rented' => $rented,
                    'quantity_damaged' => $quantityDamaged,
                    'quantity_maintenance' => $quantityMaintenance,
                    'condition' => $canonical->condition === 'damaged'
                        && $quantityTotal - $rented - $quantityDamaged - $quantityMaintenance > 0
                        ? 'good'
                        : $canonical->condition,
                    'updated_at' => now(),
                ]);
            }

            $beginner = DB::table('equipment')
                ->where('category', 'surfboard')
                ->where('normalized_name', $this->normalizeName('Beginner Surfboard'))
                ->first();

            if ($beginner !== null) {
                $hasRentalHistory = DB::table('rental_items')
                    ->where('equipment_id', $beginner->id)
                    ->exists();

                if ($hasRentalHistory) {
                    DB::table('equipment')->where('id', $beginner->id)->update([
                        'is_active' => false,
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('equipment')->where('id', $beginner->id)->delete();
                }
            }
        });

        Schema::table('equipment', function (Blueprint $table): void {
            $table->string('normalized_name')->nullable(false)->change();
            $table->unique(['category', 'normalized_name'], 'equipment_category_normalized_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('equipment', function (Blueprint $table): void {
            $table->dropUnique('equipment_category_normalized_name_unique');
            $table->dropColumn('normalized_name');
        });
    }

    private function normalizeName(string $name): string
    {
        $normalized = preg_replace('/\s+/u', '', mb_strtolower(trim($name)));

        if (! is_string($normalized) || $normalized === '') {
            throw new LogicException('Equipment names must normalize to a non-empty value.');
        }

        return $normalized;
    }
};
