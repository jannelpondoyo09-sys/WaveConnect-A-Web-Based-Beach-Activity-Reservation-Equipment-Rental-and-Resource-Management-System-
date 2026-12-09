<?php

namespace App\Models;

use App\Enums\EquipmentCondition;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'rental_transaction_id',
    'equipment_id',
    'price',
    'quantity',
    'returned_good_qty',
    'returned_damaged_qty',
    'returned_maintenance_qty',
    'return_condition',
    'damage_fee',
    'damage_notes',
])]
class RentalItem extends Model
{
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'damage_fee' => 'decimal:2',
            'return_condition' => EquipmentCondition::class,
            'quantity' => 'integer',
            'returned_good_qty' => 'integer',
            'returned_damaged_qty' => 'integer',
            'returned_maintenance_qty' => 'integer',
        ];
    }

    public function rentalTransaction(): BelongsTo
    {
        return $this->belongsTo(RentalTransaction::class);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }
}
