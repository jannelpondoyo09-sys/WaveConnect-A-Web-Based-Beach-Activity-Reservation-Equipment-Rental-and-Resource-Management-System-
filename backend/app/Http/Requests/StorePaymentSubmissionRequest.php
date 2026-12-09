<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $paymentMethods = ['gcash', 'maya', 'bank_transfer'];
        if (config('rentals.demo_mode', false)) {
            $paymentMethods[] = 'demo';
        }

        return [
            'payment_method' => ['required', 'string', Rule::in($paymentMethods)],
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
