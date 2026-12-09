<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutRentalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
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
