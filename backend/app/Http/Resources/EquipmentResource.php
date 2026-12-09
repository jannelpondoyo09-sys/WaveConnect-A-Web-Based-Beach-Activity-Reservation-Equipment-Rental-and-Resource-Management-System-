<?php

namespace App\Http\Resources;

use App\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

class EquipmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $canManageInventory = in_array(
            $request->user()?->role,
            [Role::Admin, Role::Staff],
            true,
        );
        $condition = match (true) {
            $this->quantity_damaged > 0 => 'damaged',
            $this->quantity_maintenance > 0 => 'under_maintenance',
            in_array($this->condition->value, ['good', 'fair'], true) => $this->condition->value,
            default => 'good',
        };
        $quantityRented = (int) ($this->resource->getAttribute('checked_out_quantity_rented')
            ?? DB::table('rental_items')
                ->join('rental_transactions', 'rental_transactions.id', '=', 'rental_items.rental_transaction_id')
                ->where('rental_items.equipment_id', $this->id)
                ->where('rental_transactions.status', 'checked_out')
                ->sum('rental_items.quantity'));
        $quantityAvailable = max(
            0,
            $this->quantity_total - $quantityRented - $this->quantity_damaged - $this->quantity_maintenance,
        );
        $stockStatus = $quantityAvailable > 0
            ? ($quantityAvailable <= $this->low_stock_threshold ? 'low_stock' : 'available')
            : ($this->quantity_maintenance > 0 ? 'under_maintenance' : 'out_of_stock');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category->value,
            'rental_price' => $this->rental_price,
            'status' => $stockStatus,
            'stock_status' => $stockStatus,
            'quantity_total' => $this->quantity_total,
            'quantity_available' => $quantityAvailable,
            'low_stock_threshold' => $this->low_stock_threshold,
            'is_available' => $quantityAvailable > 0,
            'is_active' => $this->is_active,
            'image_url' => $this->image_url,
            ...($canManageInventory ? [
                'condition' => $condition,
                'quantity_rented' => $quantityRented,
                'quantity_damaged' => $this->quantity_damaged,
                'quantity_maintenance' => $this->quantity_maintenance,
            ] : []),
        ];
    }
}
