<?php

namespace App\Models;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentCondition;
use App\Enums\EquipmentStockStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'name',
    'category',
    'rental_price',
    'condition',
    'status',
    'quantity_total',
    'quantity_rented',
    'quantity_damaged',
    'quantity_maintenance',
    'low_stock_threshold',
    'image_path',
    'is_active',
])]
class Equipment extends Model
{
    protected static function booted(): void
    {
        static::saving(function (Equipment $equipment): void {
            $equipment->normalized_name = self::normalizeName($equipment->name);
        });
    }

    public static function normalizeName(string $name): string
    {
        $normalized = preg_replace('/\s+/u', '', mb_strtolower(trim($name)));

        return is_string($normalized) ? $normalized : '';
    }

    public function scopeMatchingName(Builder $query, string $name, EquipmentCategory|string $category): Builder
    {
        return $query
            ->where('category', $category instanceof EquipmentCategory ? $category->value : $category)
            ->where('normalized_name', self::normalizeName($name));
    }

    protected function casts(): array
    {
        return [
            'category' => EquipmentCategory::class,
            'rental_price' => 'decimal:2',
            'condition' => EquipmentCondition::class,
            'quantity_total' => 'integer',
            'quantity_rented' => 'integer',
            'quantity_damaged' => 'integer',
            'quantity_maintenance' => 'integer',
            'low_stock_threshold' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (! filled($this->image_path)) {
                return null;
            }

            return str_starts_with($this->image_path, 'images/')
                ? asset($this->image_path)
                : Storage::disk('public')->url($this->image_path);
        });
    }

    protected function quantityAvailable(): Attribute
    {
        return Attribute::get(fn (): int => $this->quantity_total
            - $this->quantity_rented
            - $this->quantity_damaged
            - $this->quantity_maintenance);
    }

    protected function isAvailable(): Attribute
    {
        return Attribute::get(fn (): bool => $this->quantity_available > 0);
    }

    protected function stockStatus(): Attribute
    {
        return Attribute::get(function (): EquipmentStockStatus {
            if ($this->quantity_available > 0) {
                return $this->quantity_available <= $this->low_stock_threshold
                    ? EquipmentStockStatus::LowStock
                    : EquipmentStockStatus::Available;
            }

            return $this->quantity_maintenance > 0
                ? EquipmentStockStatus::UnderMaintenance
                : EquipmentStockStatus::OutOfStock;
        });
    }

    protected function status(): Attribute
    {
        return Attribute::get(fn (): EquipmentStockStatus => $this->stock_status);
    }

    public function rentalItems(): HasMany
    {
        return $this->hasMany(RentalItem::class);
    }
}
