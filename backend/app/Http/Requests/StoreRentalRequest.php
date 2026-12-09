<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRentalRequest extends FormRequest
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
        $paymentMethods = ['gcash', 'maya', 'bank_transfer', 'counter'];
        if (config('rentals.demo_mode', false)) {
            $paymentMethods[] = 'demo';
        }

        return [
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.equipment_id' => ['required', 'integer', 'distinct', 'exists:equipment,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'due_at' => ['required', 'date', 'after:now'],
            'payment_method' => ['sometimes', 'string', Rule::in($paymentMethods)],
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
