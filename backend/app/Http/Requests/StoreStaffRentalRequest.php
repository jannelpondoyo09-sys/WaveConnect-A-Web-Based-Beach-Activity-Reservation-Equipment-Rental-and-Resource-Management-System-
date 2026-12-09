<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffRentalRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('items') && is_array($this->input('equipment_ids'))) {
            $this->merge([
                'items' => array_map(
                    fn ($equipmentId): array => ['equipment_id' => $equipmentId, 'quantity' => 1],
                    $this->input('equipment_ids'),
                ),
            ]);
        }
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
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'due_at' => ['required', 'date', 'after:now'],
            'customer_id' => [
                'nullable',
                'required_without:customer_name',
                Rule::prohibitedIf($this->filled('customer_name') || $this->filled('phone')),
                Rule::exists('users', 'id')->where('role', Role::Customer->value),
            ],
            'customer_name' => [
                'nullable',
                'required_without:customer_id',
                Rule::prohibitedIf($this->filled('customer_id')),
                'string',
                'max:255',
            ],
            'phone' => [
                'nullable',
                'required_without:customer_id',
                Rule::prohibitedIf($this->filled('customer_id')),
                'string',
                'max:30',
            ],
            'mark_as_paid' => ['sometimes', 'boolean'],
            'payment_method' => [
                Rule::requiredIf($this->boolean('mark_as_paid')),
                'nullable',
                Rule::in(['cash', 'gcash', 'maya', 'bank_transfer', 'other']),
            ],
            'amount_received' => [
                Rule::requiredIf($this->boolean('mark_as_paid')),
                'nullable',
                'numeric',
                'gt:0',
                'regex:/^\d+(\.\d{1,2})?$/',
                'max:99999999.99',
            ],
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
