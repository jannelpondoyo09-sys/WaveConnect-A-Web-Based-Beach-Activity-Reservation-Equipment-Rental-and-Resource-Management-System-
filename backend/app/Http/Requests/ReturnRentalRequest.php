<?php

namespace App\Http\Requests;

use App\Enums\EquipmentCondition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReturnRentalRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (! is_array($items)) {
            return;
        }

        foreach ($items as $index => $item) {
            if (! is_array($item) || ! isset($item['return_condition'])) {
                continue;
            }

            $items[$index] += [
                'returned_good_qty' => in_array($item['return_condition'], ['good', 'fair'], true) ? 1 : 0,
                'returned_damaged_qty' => $item['return_condition'] === 'damaged' ? 1 : 0,
                'returned_maintenance_qty' => $item['return_condition'] === 'under_maintenance' ? 1 : 0,
            ];
        }

        $this->merge(['items' => $items]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.equipment_id' => ['required', 'integer', 'distinct', 'exists:equipment,id'],
            'items.*.returned_good_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'items.*.returned_damaged_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'items.*.returned_maintenance_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'items.*.return_condition' => ['sometimes', Rule::enum(EquipmentCondition::class)],
            'items.*.damage_fee' => ['sometimes', 'numeric', 'min:0', 'regex:/^(?:\d+(?:\.\d{0,2})?|\.\d{1,2})$/', 'max:99999999.99'],
            'items.*.damage_notes' => ['nullable', 'string', 'max:2000'],
            'late_fee' => ['sometimes', 'numeric', 'min:0', 'regex:/^(?:\d+(?:\.\d{0,2})?|\.\d{1,2})$/', 'max:99999999.99'],
            'payment_method' => ['required_with:amount_received', Rule::in(['cash', 'gcash', 'maya', 'bank_transfer', 'other'])],
            'amount_received' => ['required_with:payment_method', 'numeric', 'gt:0', 'regex:/^(?:\d+(?:\.\d{0,2})?|\.\d{1,2})$/', 'max:99999999.99'],
            'reference_no' => [
                'required_if:payment_method,gcash,maya,bank_transfer',
                'nullable',
                'string',
                'regex:/\A[A-Za-z0-9][A-Za-z0-9-]{5,99}\z/',
                Rule::unique('payments', 'reference_no'),
            ],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
