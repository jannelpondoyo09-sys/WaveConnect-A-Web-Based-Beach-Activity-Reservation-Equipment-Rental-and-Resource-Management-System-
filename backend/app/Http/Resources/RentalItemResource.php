<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RentalItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'equipment_id' => $this->equipment_id,
            'price' => $this->price,
            'quantity' => $this->quantity,
            'returned_good_qty' => $this->returned_good_qty,
            'returned_damaged_qty' => $this->returned_damaged_qty,
            'returned_maintenance_qty' => $this->returned_maintenance_qty,
            'return_condition' => $this->return_condition?->value,
            'damage_fee' => $this->damage_fee,
            'damage_notes' => $this->damage_notes,
            'equipment' => EquipmentResource::make($this->whenLoaded('equipment')),
        ];
    }
}
