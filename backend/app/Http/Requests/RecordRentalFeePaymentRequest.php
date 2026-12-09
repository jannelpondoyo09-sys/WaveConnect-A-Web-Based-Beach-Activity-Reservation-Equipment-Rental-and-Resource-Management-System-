<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordRentalFeePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fee_type' => ['required', Rule::in(['late_fee', 'damage_fee'])],
            'payment_method' => ['required', Rule::in(['cash', 'gcash', 'other'])],
            'amount_received' => ['required', 'numeric', 'gt:0', 'regex:/^\d+(\.\d{1,2})?$/', 'max:99999999.99'],
        ];
    }
}
