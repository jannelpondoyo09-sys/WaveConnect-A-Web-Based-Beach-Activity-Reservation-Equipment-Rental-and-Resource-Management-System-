<?php

namespace App\Http\Requests;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentStockStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EquipmentIndexRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['available_only', 'include_inactive'] as $field) {
            $value = $this->input($field);
            if (in_array($value, [true, false, 1, 0, 'true', 'false', '1', '0'], true)) {
                $this->merge([$field => filter_var($value, FILTER_VALIDATE_BOOLEAN)]);
            }
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category' => ['sometimes', Rule::enum(EquipmentCategory::class)],
            'status' => ['sometimes', Rule::enum(EquipmentStockStatus::class)],
            'available_only' => ['sometimes', 'boolean'],
            'include_inactive' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
