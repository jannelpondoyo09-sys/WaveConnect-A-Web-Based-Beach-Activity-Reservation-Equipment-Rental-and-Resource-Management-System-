<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWalkInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $paymentMethod = $this->input('payment_method');
        $hasActivity = $this->filled('activity_schedule_id');
        $hasEquipment = $this->filled('items');

        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'activity_schedule_id' => [
                'nullable',
                Rule::requiredIf(! $hasEquipment),
                'integer',
                'exists:activity_schedules,id',
            ],
            'participants' => [
                Rule::requiredIf($hasActivity),
                Rule::prohibitedIf(! $hasActivity),
                'integer',
                'min:1',
                'max:65535',
            ],
            'items' => [
                'nullable',
                Rule::requiredIf(! $hasActivity),
                'array',
                'min:1',
                'max:20',
            ],
            'items.*.equipment_id' => ['required', 'integer', 'distinct', 'exists:equipment,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'duration_hours' => [
                Rule::requiredIf($hasEquipment),
                Rule::prohibitedIf(! $hasEquipment),
                'integer',
                'min:1',
                'max:72',
            ],
            'payment_method' => ['required', Rule::in(['cash', 'gcash'])],
            'amount_received' => [
                Rule::requiredIf($paymentMethod === 'cash'),
                Rule::prohibitedIf($paymentMethod === 'gcash'),
                'nullable',
                'numeric',
                'min:0.01',
                'regex:/^\d+(\.\d{1,2})?$/',
                'max:99999999.99',
            ],
            'reference_no' => [
                Rule::requiredIf($paymentMethod === 'gcash'),
                Rule::prohibitedIf($paymentMethod === 'cash'),
                'nullable',
                'string',
                'max:100',
            ],
        ];
    }
}
