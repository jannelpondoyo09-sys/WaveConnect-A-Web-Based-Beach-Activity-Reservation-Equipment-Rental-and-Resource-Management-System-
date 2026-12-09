<?php

namespace App\Repositories;

use App\Enums\EquipmentStockStatus;
use App\Enums\RentalStatus;
use App\Models\Equipment;
use App\Models\RentalItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class EquipmentRepository
{
    /**
     * @param  array{category?:string, status?:string, available_only?:bool, include_inactive?:bool, per_page?:int}  $filters
     */
    public function paginate(array $filters, bool $includeInactive = false): LengthAwarePaginator
    {
        return Equipment::query()
            ->withSum([
                'rentalItems as checked_out_quantity_rented' => fn (Builder $query) => $query->whereHas(
                    'rentalTransaction',
                    fn (Builder $rentals) => $rentals->where('status', RentalStatus::CheckedOut->value),
                ),
            ], 'quantity')
            ->when(! $includeInactive, fn (Builder $query) => $query->where('is_active', true))
            ->when(isset($filters['category']), fn (Builder $query) => $query->where('category', $filters['category']))
            ->when(isset($filters['status']), function (Builder $query) use ($filters): void {
                $available = '(quantity_total - quantity_rented - quantity_damaged - quantity_maintenance)';
                $query->where(function (Builder $statusQuery) use ($filters, $available): void {
                    match ($filters['status']) {
                        EquipmentStockStatus::Available->value => $statusQuery->whereRaw($available.' > low_stock_threshold'),
                        EquipmentStockStatus::LowStock->value => $statusQuery->whereRaw($available.' > 0 AND '.$available.' <= low_stock_threshold'),
                        EquipmentStockStatus::OutOfStock->value => $statusQuery->whereRaw($available.' = 0 AND quantity_maintenance = 0'),
                        EquipmentStockStatus::UnderMaintenance->value => $statusQuery->whereRaw($available.' = 0 AND quantity_maintenance > 0'),
                    };
                });
            })
            ->when(
                $filters['available_only'] ?? false,
                fn (Builder $query) => $query->whereRaw(
                    '(quantity_total - quantity_rented - quantity_damaged - quantity_maintenance) > 0',
                ),
            )
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 15);
    }

    public function find(int $equipmentId): Equipment
    {
        return Equipment::query()
            ->withSum([
                'rentalItems as checked_out_quantity_rented' => fn (Builder $query) => $query->whereHas(
                    'rentalTransaction',
                    fn (Builder $rentals) => $rentals->where('status', RentalStatus::CheckedOut->value),
                ),
            ], 'quantity')
            ->findOrFail($equipmentId);
    }

    public function findForUpdate(int $equipmentId): Equipment
    {
        return Equipment::query()->lockForUpdate()->findOrFail($equipmentId);
    }

    /**
     * @param  list<int>  $equipmentIds
     * @return Collection<int, Equipment>
     */
    public function lockMany(array $equipmentIds): Collection
    {
        $equipment = Equipment::query()
            ->whereKey($equipmentIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($equipment->count() !== count($equipmentIds)) {
            throw (new ModelNotFoundException)->setModel(Equipment::class, $equipmentIds);
        }

        return $equipment;
    }

    public function hasActiveRental(int $equipmentId, ?int $exceptRentalId = null): bool
    {
        $query = RentalItem::query()
            ->where('equipment_id', $equipmentId)
            ->whereHas('rentalTransaction', fn (Builder $rentals) => $rentals->whereIn('status', [
                RentalStatus::Requested->value,
                RentalStatus::CheckedOut->value,
            ]));

        if ($exceptRentalId !== null) {
            $query->where('rental_transaction_id', '!=', $exceptRentalId);
        }

        return $query->lockForUpdate()->first() !== null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Equipment
    {
        $equipment = Equipment::query()->create($attributes);

        return $this->find($equipment->id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Equipment $equipment, array $attributes): Equipment
    {
        $equipment->update($attributes);

        return $this->find($equipment->id);
    }

    public function delete(Equipment $equipment): void
    {
        $equipment->delete();
    }
}
