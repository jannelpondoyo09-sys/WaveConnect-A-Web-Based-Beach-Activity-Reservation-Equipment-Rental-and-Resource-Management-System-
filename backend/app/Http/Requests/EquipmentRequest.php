<?php

namespace App\Http\Requests;

use App\Enums\EquipmentCategory;
use App\Models\Equipment;
use Illuminate\Foundation\Http\FormRequest;

class EquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $equipment = $this->route('equipment');

        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', \Illuminate\Validation\Rule::enum(EquipmentCategory::class)],
            'rental_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'quantity_total' => [$equipment instanceof Equipment ? 'sometimes' : 'required', 'integer', 'min:1', 'max:1000000'],
            'low_stock_threshold' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'condition' => ['sometimes', 'string', 'in:good,fair,damaged,under_maintenance'],
            'status' => ['sometimes', 'string', 'in:available,rented,damaged,under_maintenance'],
            'is_active' => ['sometimes', 'boolean'],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['sometimes', 'boolean', 'prohibited_with:image'],
        ];
    }
}
